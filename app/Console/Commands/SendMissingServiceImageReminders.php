<?php

namespace App\Console\Commands;

use App\Models\EmailNotificationLog;
use App\Models\User;
use App\Services\AccountEmails;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Throwable;

class SendMissingServiceImageReminders extends Command
{
    protected $signature = 'services:send-missing-image-reminders
        {--date= : Data publicarii verificate, in format YYYY-MM-DD. Implicit este ziua de ieri.}
        {--dry-run : Afiseaza ce s-ar trimite, fara emailuri si fara loguri.}';

    protected $description = 'Programează câte un email pentru anunțurile fără fotografii publicate ieri.';

    public function handle(AccountEmails $emails): int
    {
        $day = $this->resolvePeriodStart();
        if (!$day) {
            return self::FAILURE;
        }
        $end = $day->copy()->endOfDay();
        $dryRun = (bool) $this->option('dry-run');
        $users = User::query()
            ->select(['id', 'email'])
            ->where('is_active', true)->whereNotNull('email_verified_at')->where('email', '!=', '')
            ->whereDoesntHave('emailNotificationLogs', fn (Builder $q) => $q
                ->where('notification_type', EmailNotificationLog::TYPE_MISSING_SERVICE_IMAGES)
                ->where('period_date', $day->toDateString()))
            ->whereHas('services', fn ($q) => $q->missingPhotosForEmail($day, $end))
            ->with(['services' => fn ($q) => $q->missingPhotosForEmail($day, $end)->select('id', 'user_id')])
            ->lazyById(200);

        $accounts = $listings = $failed = 0;
        foreach ($users as $user) {
            $ids = array_values(array_diff($user->services->modelKeys(), $emails->coveredIds($user)));
            if (!$ids) {
                continue;
            }

            if ($dryRun) {
                $this->line("DRY RUN: user #{$user->id}, ".count($ids).' anunțuri.');
            } else {
                try {
                    $emails->reminder($user, $ids, $day);
                } catch (UniqueConstraintViolationException) {
                    // Another scheduler already reserved this user's daily reminder.
                    continue;
                } catch (Throwable $e) {
                    report($e);
                    $failed++;
                    continue;
                }
            }
            $accounts++;
            $listings += count($ids);
        }

        $this->info(sprintf('Missing image reminders %s for %s: %d users, %d services, %d failed.',
            $dryRun ? 'DRY RUN' : 'scheduled', $day->toDateString(), $accounts, $listings, $failed));

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function resolvePeriodStart(): ?Carbon
    {
        $timezone = config('app.timezone', 'Europe/Bucharest');
        $date = $this->option('date');

        if (! $date) {
            return Carbon::now($timezone)->subDay()->startOfDay();
        }

        if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $this->error('Optiunea --date trebuie sa fie in format YYYY-MM-DD.');

            return null;
        }

        try {
            $periodStart = Carbon::createFromFormat('Y-m-d H:i:s', $date.' 00:00:00', $timezone);
        } catch (Throwable) {
            $this->error('Optiunea --date trebuie sa fie o data calendaristica valida.');

            return null;
        }

        if (! $periodStart || $periodStart->toDateString() !== $date) {
            $this->error('Optiunea --date trebuie sa fie o data calendaristica valida.');

            return null;
        }

        return $periodStart->startOfDay();
    }
}
