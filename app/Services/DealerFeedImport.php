<?php

namespace App\Services;

use App\Jobs\DownloadDealerFeedPhotos;
use App\Jobs\ImportDealerFeed;
use App\Models\DealerFeedListing;
use App\Models\DealerFeedRun;
use App\Models\DealerFeedSource;
use App\Models\Service;
use App\Support\ServiceImageStorage;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DealerFeedImport
{
    public function __construct(
        private DealerFeedSimulation $simulation,
        private DealerFeedModelMapping $modelMapping,
    ) {}

    public function queue(DealerFeedSource $source, int $runId, string $fingerprint): void
    {
        DB::transaction(function () use ($source, $runId, $fingerprint) {
            $source = DealerFeedSource::query()->lockForUpdate()->findOrFail($source->id);
            if ($source->hasWorkInProgress()) {
                throw new DealerFeedException('Există deja un import în curs pentru această sursă.');
            }

            $run = $source->runs()->whereNull('import_status')->find($runId);
            if (! $run) {
                throw new DealerFeedException('Descarcă și verifică din nou feedul înainte de confirmare.');
            }
            $report = $this->confirmedPlan($source, $runId, $fingerprint);
            $run->forceFill([
                'import_status' => 'queued',
                'import_error' => null,
                'sync_summary' => $report['is_sync'] ? $report['change_counts'] : null,
            ])->save();
            Bus::dispatch((new ImportDealerFeed($source->id, $runId, $fingerprint))->onConnection('dealer_feeds'));
        });
    }

    public function prepare(int $sourceId, int $runId, string $fingerprint): void
    {
        DB::transaction(function () use ($sourceId, $runId, $fingerprint) {
            $source = DealerFeedSource::query()->lockForUpdate()->find($sourceId);
            $run = $source?->runs()->find($runId);
            if ($run?->import_status !== 'queued') {
                return;
            }

            $report = $this->confirmedPlan($source, $runId, $fingerprint, lockAds: true);
            $this->modelMapping->record($source, $report['model_mappings']);
            if (! $this->hasChanges($report)) {
                $this->applyBaselines($report);
                app(DealerFeedCheck::class)->discardFile($run, $source, deleteRun: true);
                return;
            }
            $this->apply($source, $run, $report);
            app(DealerFeedCheck::class)->discardFile($run, $source);
        });
    }

    public function synchronize(DealerFeedSource $before, string $downloaded): array
    {
        return DB::transaction(function () use ($before, $downloaded) {
            $source = DealerFeedSource::query()->forAutomaticSync()->lockForUpdate()->find($before->id);
            if (! $source || ! $source->matchesFeedSettings($before)) {
                return ['state' => 'skipped', 'reason' => 'Sursa s-a schimbat în timpul verificării.'];
            }
            if ($source->hasWorkInProgress()) {
                return ['state' => 'skipped', 'reason' => 'O altă lucrare a început în timpul verificării.'];
            }

            $report = $this->simulation->run($source, includePlan: true, lockAds: true, downloaded: $downloaded);
            $stock = $report['tracked_stock'];
            $summary = ['total' => $report['total'], 'blocked' => $report['blocked']];
            if ($report['blocking_error'] !== null) {
                return ['state' => 'blocked', 'reason' => $report['blocking_error']] + $summary;
            }
            if (($stock >= 4 || $source->isWordPressUniversal()) && $report['unavailable_stock'] * 2 > $stock) {
                return ['state' => 'blocked', 'reason' => 'Peste jumătate din stoc lipsește sau apare indisponibil.'] + $summary;
            }
            if ($report['blocked']) {
                if (! $report['has_published_match'] || $report['blocked'] === $report['total']) {
                    return ['state' => 'blocked', 'reason' => ! $report['has_published_match']
                        ? 'Niciun ID publicat nu se regăsește în feed.'
                        : $report['issues'][0]['errors'][0]] + $summary;
                }
                $this->deferRemovals($report);
                $summary['reason'] = collect($report['issues'])->pluck('errors')->flatten()->unique()->take(3)->implode(' ');
            }
            $summary['counts'] = $report['change_counts'];
            $this->modelMapping->record($source, $report['model_mappings']);
            if (! $this->hasChanges($report)) {
                $this->applyBaselines($report);
                return ['state' => $report['blocked'] ? 'partial' : 'unchanged'] + $summary;
            }

            $run = $source->runs()->create([
                'profile' => $source->profile,
                'status' => 'verified',
                'result' => [
                    'item_count' => $report['total'],
                    'dealer_name' => $source->dealer->company_name ?: $source->dealer->name,
                    'source_name' => $source->name,
                    'automatic' => true,
                ],
            ]);
            $run->sync_summary = $report['change_counts'];
            $this->apply($source, $run, $report);

            return ['state' => $report['blocked'] ? 'partial' : 'applied', 'run_id' => $run->id] + $summary;
        });
    }

    private function deferRemovals(array &$report): void
    {
        // An incomplete feed cannot confirm a withdrawal or the end of the grace period.
        $removals = ['withdrawn', 'deactivated_missing', 'trashed_missing'];
        $report['plan'] = array_filter($report['plan'], fn ($row) => ! in_array($row['action'], $removals, true));
        $counts = &$report['change_counts'];
        $counts['blocked'] = $report['blocked'];
        $counts['deferred'] = 0;
        foreach ($removals as $key) {
            $counts['deferred'] += $counts[$key];
            $counts[$key] = 0;
        }
    }

    private function hasChanges(array $report): bool
    {
        $counts = $report['change_counts'];
        return $counts['new'] + $counts['updated'] + $counts['withdrawn'] + $counts['reactivated']
            + $counts['deactivated_missing'] + $counts['trashed_missing'] > 0;
    }

    private function applyBaselines(array $report): void
    {
        foreach ($report['plan'] as $row) {
            $row['listing']->forceFill(['photo_fingerprint' => $row['baseline']])->save();
        }
    }

    private function apply(DealerFeedSource $source, DealerFeedRun $run, array $report): void
    {
        foreach ($report['plan'] as $row) {
            $key = DealerFeedListing::externalKey($row['id']);
            $listing = $row['listing'];
            $service = $listing?->service;
            $missingTransition = in_array($row['action'], ['reactivated', 'trashed_missing'], true)
                && $listing?->awaitingFeedCleanup();
            if ($listing && (! $service || ($service->trashed() && ! $missingTransition) || $service->user_id !== $source->dealer_id)) {
                throw new DealerFeedException('Un anunț asociat s-a schimbat. Repetă simularea.');
            }
            if ($row['action'] !== 'new') {
                $this->applyExisting($listing, $service, $row, $source, $run);
                continue;
            }
            if ($service && ($service->status !== 'pending' || $service->published_at !== null)) {
                throw new DealerFeedException('Un anunț asociat a fost dezactivat. Repetă simularea.');
            }

            $service ??= new Service([
                'status' => 'pending',
                'images' => [],
                'slug' => Str::limit(Str::slug($row['attributes']['title']), 100, '').'-'.Str::lower(Str::random(12)),
            ]);
            $service->fill($row['attributes'])->forceFill(['city' => $row['attributes']['city'], 'is_active' => false])->save();
            $listing ??= $source->listings()->create([
                'service_id' => $service->id,
                'external_id' => $row['id'],
                'external_key' => $key,
            ]);
            $listing->forceFill([
                'import_run_id' => $run->id,
                'import_status' => 'waiting',
                'import_error' => null,
                'photo_fingerprint' => DealerFeedListing::photoFingerprint($row['photos']),
            ])->save();
            if ($row['photos'] === []) {
                $listing->publishImport($service);
                continue;
            }

            $this->queuePhotos($listing, $run, $source, $row['photos']);
        }
        $run->forceFill([
            'import_status' => 'prepared',
            'import_unchanged' => $report['change_counts']['unchanged'],
            'sync_summary' => $run->sync_summary !== null ? $report['change_counts'] : null,
        ])->save();
    }

    private function applyExisting(DealerFeedListing $listing, Service $service, array $row, DealerFeedSource $source, DealerFeedRun $run): void
    {
        if (in_array($row['action'], ['deactivated_missing', 'withdrawn'], true)) {
            $service->forceFill([
                'status' => Service::STATUS_DEACTIVATED,
                'is_active' => false,
                'images' => $service->images ?? [],
            ])->save();
            $service->delete();
            $listing->forceFill([
                'feed_withdrawn' => $row['action'] === 'withdrawn',
                'feed_missing_since' => $service->deleted_at,
            ])->save();

            return;
        }

        if ($row['action'] === 'trashed_missing') {
            $images = $service->images;
            $service->forceFill(['status' => 'expired', 'is_active' => false, 'images' => null])->save();
            $service->delete();
            $listing->forceFill(['feed_withdrawn' => false, 'feed_missing_since' => null])->save();
            DB::afterCommit(fn () => ServiceImageStorage::deleteServiceImages($images));

            return;
        }

        if (in_array($row['action'], ['updated', 'reactivated'], true)) {
            $service->fill($row['attributes'])->forceFill(['city' => $row['attributes']['city']]);
            if ($row['action'] === 'reactivated') {
                $service->forceFill(['status' => 'active', 'is_active' => true]);
                $listing->feed_withdrawn = false;
                $listing->feed_missing_since = null;
                if ($service->trashed()) {
                    $service->restore();
                }
            }
            if ($service->isDirty()) {
                $service->save();
            }
        }

        if ($row['baseline'] !== null) {
            $listing->photo_fingerprint = $row['baseline'];
        }
        if ($row['gallery']) {
            $listing->sync_gallery = [
                'run_id' => $run->id,
                'status' => 'waiting',
                'fingerprint' => DealerFeedListing::photoFingerprint($row['photos']),
                'expected_images' => DealerFeedListing::photoFingerprint($service->images ?? []),
            ];
        }
        if ($listing->isDirty()) {
            $listing->save();
        }
        if ($row['gallery']) {
            $this->queuePhotos($listing, $run, $source, $row['photos'], updatesGallery: true);
        }
    }

    private function queuePhotos(DealerFeedListing $listing, DealerFeedRun $run, DealerFeedSource $source, array $photos, bool $updatesGallery = false): void
    {
        $job = new DownloadDealerFeedPhotos($listing->id, $run->id, $source->photoDomain(), $photos);
        $job->updatesGallery = $updatesGallery;
        Bus::dispatch($job->onConnection('dealer_feeds')->onQueue('dealer-import-photos'));
    }

    private function confirmedPlan(DealerFeedSource $source, int $runId, string $fingerprint, bool $lockAds = false): array
    {
        if (! $source->hasConfirmedMapping()) {
            throw new DealerFeedException('Salvează maparea câmpurilor înainte să confirmi importul.');
        }
        $report = $this->simulation->run($source, includePlan: true, lockAds: $lockAds);
        if ($report['run_id'] !== $runId || $report['blocked'] || ! hash_equals($report['fingerprint'], $fingerprint)) {
            throw new DealerFeedException('Datele importului s-au schimbat sau au blocaje. Repetă simularea.');
        }

        return $report;
    }
}
