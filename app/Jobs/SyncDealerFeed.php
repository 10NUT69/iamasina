<?php

namespace App\Jobs;

use App\Models\DealerFeedSource;
use App\Services\DealerFeedDownload;
use App\Services\DealerFeedException;
use App\Services\DealerFeedImport;
use App\Services\DealerFeedQueuePriority;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

class SyncDealerFeed implements ShouldQueue, ShouldBeUnique
{
    use InteractsWithQueue, Queueable;

    public int $timeout = 180;
    public int $uniqueFor = 43200;
    public int $tries = 0;
    public int $expiresAt;

    public function __construct(public int $sourceId)
    {
        $this->expiresAt = now()->addHours(11)->timestamp;
    }

    public function uniqueId(): string
    {
        return (string) $this->sourceId;
    }

    public function handle(DealerFeedDownload $download, DealerFeedImport $import, DealerFeedQueuePriority $priority): void
    {
        if (now()->timestamp >= $this->expiresAt) {
            $this->record(['state' => 'skipped', 'reason' => 'A expirat intervalul de 11 ore alocat acestei verificări.']);
            return;
        }
        $source = DealerFeedSource::query()->forAutomaticSync()->find($this->sourceId);
        if (! $source) {
            $this->record(['state' => 'skipped', 'reason' => 'Sursa nu mai este eligibilă pentru sincronizare automată.']);
            return;
        }
        $busy = $source->hasWorkInProgress();
        if ($busy || $priority->userWorkPending()) {
            $this->record(['state' => 'deferred', 'reason' => $busy
                ? 'Există un import sau o procesare de fotografii în curs pentru sursă.'
                : 'Fotografiile încărcate de utilizatori au prioritate.']);
            $this->release(300);
            return;
        }

        try {
            $result = $import->synchronize($source, $download->fetchSource($source, automatic: true));
        } catch (DealerFeedException $exception) {
            $result = ['state' => 'blocked', 'reason' => $exception->getMessage()];
        } catch (Throwable $exception) {
            $this->record(['state' => 'error', 'reason' => 'Eroare internă. Verifică jurnalul aplicației.']);
            throw $exception;
        }
        $this->record($result);
    }

    public function failed(?Throwable $exception): void
    {
        $this->record(['state' => 'error', 'reason' => 'Workerul nu a terminat verificarea. Verifică jurnalul aplicației.']);
    }

    private function record(array $result): void
    {
        // Keep the manual snapshot, settings timestamps and successful run history independent.
        if (isset($result['reason'])) {
            $reason = $result['reason'];
            $result['reason'] = preg_match('~://|[?&]\w+=|bearer\s~i', $reason)
                ? 'Verifică adresa și configurarea feedului.'
                : mb_substr($reason, 0, 360);
        }
        $result['at'] = now()->toIso8601String();
        // Report a failed status write without retrying already committed inventory work.
        rescue(fn () => DealerFeedSource::query()->whereKey($this->sourceId)->toBase()->update([
            'last_automatic_sync' => json_encode($result, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
        ]));
    }
}
