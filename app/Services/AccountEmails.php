<?php

namespace App\Services;

use App\Models\EmailNotificationLog as Email;
use App\Models\Service;
use App\Models\User;
use App\Notifications\MissingServiceImagesReminder;
use App\Notifications\ServicePublishedConfirmation;
use App\Support\ServiceImageStorage;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class AccountEmails
{
    private const RETRY_MINUTES = [5, 15, 60];

    public function verification(User $user): bool
    {
        return DB::transaction(function () use ($user) {
            $current = User::whereKey($user->id)->lockForUpdate()->first();
            if (!$current?->is_active || $current->hasVerifiedEmail() || $current->email !== $user->email) {
                return false;
            }

            $previous = $current->emailNotificationLogs()->where('notification_type', Email::TYPE_VERIFICATION);
            if ((clone $previous)->where('reserved_at', '>', now()->subMinute())
                ->where('recipient_hash', $this->recipient($current))->exists()) {
                return false;
            }
            $previous->where('status', Email::STATUS_PENDING)->update(['status' => Email::STATUS_CANCELLED]);
            $this->reserve($current, Email::TYPE_VERIFICATION);

            return true;
        }, 3);
    }

    // Called only by the manual create action. Never infer new publications from renewals or feed sync.
    public function publication(Service $listing): void
    {
        DB::transaction(function () use ($listing) {
            $user = User::whereKey($listing->user_id)->lockForUpdate()->first();
            if (!$user?->is_active || !$user->email) {
                return;
            }

            $now = now();
            $status = $user->hasVerifiedEmail() ? Email::STATUS_PENDING : Email::STATUS_WAITING;
            $batch = $user->emailNotificationLogs()
                ->where('notification_type', Email::TYPE_PUBLICATION)
                ->where('recipient_hash', $this->recipient($user))
                ->where('attempts', 0)
                ->where(function ($query) use ($now) {
                    $query->where('status', Email::STATUS_WAITING)
                        ->orWhere(fn ($q) => $q->where('status', Email::STATUS_PENDING)->where('scheduled_at', '>', $now));
                })
                ->latest('id')->lockForUpdate()->first();

            if (!$batch) {
                $this->reserve($user, Email::TYPE_PUBLICATION, [
                    'status' => $status, 'scheduled_at' => $now->copy()->addMinutes(30),
                    'service_ids' => [$listing->id], 'service_count' => 1,
                ]);
                return;
            }

            $ids = array_unique([...$batch->service_ids, $listing->id]);
            $batch->update([
                'service_ids' => array_values($ids), 'service_count' => count($ids),
                'period_end' => $now, 'status' => $status,
                'scheduled_at' => $now->copy()->addMinutes(30)->min($batch->period_start->copy()->addHours(2)),
            ]);
        }, 3);
    }

    public function reminder(User $user, array $ids, Carbon $day): Email
    {
        return $this->reserve($user, Email::TYPE_MISSING_SERVICE_IMAGES, [
            'batch_key' => 'daily',
            'period_date' => $day->toDateString(),
            'period_start' => $day,
            'period_end' => $day->copy()->endOfDay(),
            'service_ids' => $ids,
            'service_count' => count($ids),
        ]);
    }

    public function coveredIds(User $user): array
    {
        $logs = $user->emailNotificationLogs()->where(function ($query) {
            $query->where(fn ($q) => $q->where('notification_type', Email::TYPE_MISSING_SERVICE_IMAGES)
                ->where('status', Email::STATUS_SENT))
                ->orWhere(fn ($q) => $q->where('notification_type', Email::TYPE_PUBLICATION)
                    ->where(fn ($states) => $states->where('sent_at', '>=', now()->subHours(6))
                        ->orWhereIn('status', [Email::STATUS_WAITING, Email::STATUS_PENDING, Email::STATUS_SENDING])));
        })->get(['notification_type', 'status', 'service_ids', 'missing_image_ids']);

        return $logs->flatMap(function (Email $log) {
            if ($log->notification_type === Email::TYPE_PUBLICATION && $log->status === Email::STATUS_SENT) {
                return $log->missing_image_ids ?? [];
            }

            return $log->service_ids ?? [];
        })->all();
    }

    private function recipient(User $user): string
    {
        return hash('sha256', $user->email);
    }

    private function reserve(User $user, string $type, array $fields = []): Email
    {
        return $user->emailNotificationLogs()->create($fields + [
            'notification_type' => $type,
            'batch_key' => (string) Str::uuid(),
            'recipient_hash' => $this->recipient($user),
            'period_date' => today()->toDateString(),
            'period_start' => now(),
            'period_end' => now(),
            'status' => Email::STATUS_PENDING,
            'reserved_at' => now(),
            'scheduled_at' => now(),
        ]);
    }

    public function sendDue(): int
    {
        Email::where('status', Email::STATUS_WAITING)
            ->whereHas('user', fn ($query) => $query->whereNotNull('email_verified_at'))
            ->update(['status' => Email::STATUS_PENDING]);
        Email::where('status', Email::STATUS_WAITING)->where('period_end', '<', now()->subHours(24))
            ->update(['status' => Email::STATUS_CANCELLED]);

        // A killed process may have handed its message to SMTP. Flag it for inspection, not automatic replay.
        Email::where('status', Email::STATUS_SENDING)->where('attempted_at', '<', now()->subMinutes(30))
            ->update(['status' => Email::STATUS_FAILED, 'failed_at' => now(), 'error_message' => 'Delivery outcome unknown']);

        $sent = 0;
        $ids = Email::where('status', Email::STATUS_PENDING)->where('scheduled_at', '<=', now())
            ->orderByRaw('CASE WHEN notification_type = ? THEN 0 ELSE 1 END', [Email::TYPE_VERIFICATION])
            ->orderBy('scheduled_at')->orderBy('id')->limit(200)->pluck('id');
        foreach ($ids as $id) {
            if ($this->deliver($id)) {
                $sent++;
            }
        }

        return $sent;
    }

    private function deliver(int $id): bool
    {
        $email = DB::transaction(function () use ($id) {
            $row = Email::whereKey($id)->where('status', Email::STATUS_PENDING)
                ->where('scheduled_at', '<=', now())->lockForUpdate()->first();
            if ($row) {
                $row->update(['status' => Email::STATUS_SENDING, 'attempted_at' => now(), 'attempts' => $row->attempts + 1]);
            }

            return $row;
        }, 3);
        if (!$email) {
            return false;
        }

        try {
            $user = $email->user;
            $notice = $user?->is_active && $user->email && $this->recipient($user) === $email->recipient_hash
                ? $this->notification($user, $email) : null;
            if (!$notice) {
                $email->update(['status' => Email::STATUS_CANCELLED]);
                return false;
            }
            $user->notify($notice);
        } catch (Throwable $exception) {
            $delay = self::RETRY_MINUTES[$email->attempts - 1] ?? null;
            $email->update([
                'status' => $delay ? Email::STATUS_PENDING : Email::STATUS_FAILED,
                'scheduled_at' => $delay ? now()->addMinutes($delay) : null,
                'failed_at' => now(),
                'error_message' => $exception::class.' ('.$exception->getCode().')',
            ]);

            return false;
        }

        $email->update(['status' => Email::STATUS_SENT, 'sent_at' => now(), 'failed_at' => null, 'error_message' => null]);

        return true;
    }

    private function notification(User $user, Email $email): ?Notification
    {
        if ($email->notification_type === Email::TYPE_VERIFICATION) {
            return $user->hasVerifiedEmail() ? null : new VerifyEmail();
        }

        if (!$user->hasVerifiedEmail()) {
            return null;
        }

        $listings = $user->services()->whereKey($email->service_ids)
            ->with(['brandRel', 'modelRel'])->orderBy('published_at')->orderBy('id');
        if ($email->notification_type === Email::TYPE_PUBLICATION) {
            $services = $listings->manualForEmail()
                ->where('published_at', '>=', $user->email_verified_at->copy()->subHours(24))
                ->with(['county', 'locality'])->get();
            if ($services->isNotEmpty()) {
                $email->update([
                    'service_ids' => $services->modelKeys(), 'service_count' => $services->count(),
                    'missing_image_ids' => $services->filter(fn ($s) => !ServiceImageStorage::listingImages($s->images))->modelKeys(),
                ]);
                return new ServicePublishedConfirmation($services);
            }
        }

        if ($email->notification_type === Email::TYPE_MISSING_SERVICE_IMAGES) {
            $services = $listings->missingPhotosForEmail($email->period_start, $email->period_end)
                ->get()->except($this->coveredIds($user));
            if ($services->isNotEmpty()) {
                $email->update(['service_ids' => $services->modelKeys(), 'service_count' => $services->count()]);
                return new MissingServiceImagesReminder($services, $email->period_start);
            }
        }

        return null;
    }
}
