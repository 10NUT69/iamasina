<?php

namespace App\Services;

use App\Models\DealerFeedListing;
use App\Models\DealerFeedMappingNotice;
use App\Models\DealerFeedSource;
use App\Models\Service;
use App\Support\ServiceImageStorage;

class DealerFeedSimulation
{
    public function __construct(
        private DealerFeedCheck $checks,
        private DealerFeedPreview $preview,
        private DealerFeedTrialImport $listings,
        private DealerFeedChanges $changes,
    ) {}

    public function run(DealerFeedSource $source, bool $includePlan = false, bool $lockAds = false, ?string $downloaded = null): array
    {
        if ($source->dealer->user_type !== 'dealer' || $source->dealer->is_active === false) {
            throw new DealerFeedException('Sursa trebuie să aparțină unui dealer activ.');
        }
        $automatic = $downloaded !== null;
        if ($automatic && ! $source->hasConfirmedMapping()) {
            throw new DealerFeedException('Salvează maparea înainte de sincronizarea feedului.');
        }
        $run = $downloaded === null ? $this->checks->verifiedRun($source) : null;
        $entries = iterator_to_array($this->preview->entries(
            $downloaded ?? $this->checks->read($run), $source->mapping ?? [], $source->profile,
        ));
        $idCounts = array_count_values(array_column($entries, 'id'));
        $linked = $source->listings()->with([
            'service' => fn ($query) => $query->when($lockAds, fn ($ads) => $ads->lockForUpdate()),
            'trial:id,listing_id,status',
        ])->get()->keyBy('external_key');
        $hasPublishedMatch = $linked->contains(fn (DealerFeedListing $listing) =>
            $listing->import_status === 'published' && $listing->service?->user_id === $source->dealer_id
                && isset($idCounts[$listing->external_id]));
        if ($automatic && ($source->isPlusAuto() || $source->isWordPressUniversal()) && ! $hasPublishedMatch) {
            throw new DealerFeedException($source->isPlusAuto()
                ? 'Inventarul Plus-Auto nu conține niciun ID publicat pentru această sursă. Verifică asocierea în Admin.'
                : 'Feedul nu conține niciun ID publicat pentru această sursă. Verifică maparea ID-ului extern în Admin.');
        }

        $result = [
            'run_id' => $run?->id,
            'total' => count($entries),
            'new' => 0,
            'linked' => 0,
            'blocked' => 0,
            'has_published_match' => $hasPublishedMatch,
            'blocking_error' => null,
            'is_sync' => $source->runs()->where('import_status', 'prepared')->exists() || $linked->contains('import_status', 'published'),
            'changes' => [],
            'change_counts' => array_fill_keys(['new', 'updated', 'withdrawn', 'reactivated', 'unchanged', 'skipped', 'missing', 'galleries', 'deactivated_missing', 'trashed_missing'], 0),
            'missing' => [],
            'tracked_stock' => $linked->filter(fn ($listing) => $listing->service?->user_id === $source->dealer_id
                && ($this->isActive($listing->service) || $listing->awaitingFeedCleanup()))->count(),
            'unavailable_stock' => 0,
            'locations' => [],
            'branches' => [],
            'issues' => [],
            'model_mappings' => [],
        ];
        $digest = hash_init('sha256');
        hash_update($digest, json_encode([
            $source->id, $run?->id, $source->url, $source->profile, $source->mapping, $source->location_overrides,
        ], JSON_THROW_ON_ERROR));
        $plan = [];
        $seen = [];

        foreach ($entries as $index => $entry) {
            $id = $entry['id'];
            $errors = match (true) {
                $id === '' => ['Lipsește ID-ul extern.'],
                mb_strlen($id) > 191 => ['ID-ul extern depășește 191 de caractere.'],
                $idCounts[$id] > 1 => ['ID-ul extern apare de mai multe ori în fișier.'],
                default => [],
            };
            $onlyListingErrors = false;
            $warnings = [];
            $title = $entry['title'];
            $listing = null;
            $action = null;
            if ($errors === []) {
                $key = DealerFeedListing::externalKey($id);
                $seen[$key] = true;
                $listing = $linked->get($key);
                $service = $listing?->service;
                $awaitingCleanup = $listing?->awaitingFeedCleanup() ?? false;
                $returningFromFeed = $automatic && $awaitingCleanup;
                $availability = $this->changes->availability($entry['status']);
                if ($listing && $service?->user_id !== $source->dealer_id) {
                    $errors[] = 'Anunțul asociat acestui ID nu aparține dealerului.';
                } elseif ($listing && in_array($listing->trial?->status, ['queued', 'processing'], true)) {
                    $errors[] = 'O probă pentru acest ID este încă în curs.';
                } elseif ($service?->trashed() && ! $returningFromFeed) {
                    $action = 'skipped';
                    $warnings[] = $awaitingCleanup ? 'Anunț dezactivat de feed. Revenirea și mutarea în Coș se verifică automat.' : 'Anunțul este dezactivat sau în Coș.';
                } elseif ($service && ! $returningFromFeed && ! $this->isActive($service)
                    && ! ($service->status === 'pending' && $service->published_at === null)
                    && ! ($listing->feed_withdrawn && $service->status === 'expired')) {
                    $action = 'skipped';
                    $warnings[] = 'Anunțul este dezactivat sau respins.';
                } elseif ($availability === 'withdrawn') {
                    if ($returningFromFeed || $this->isActive($service)) {
                        // Include repeated withdrawals in the mass-drop check, even on cleanup day.
                        $result['unavailable_stock']++;
                        $action = $this->unavailableAction($listing, missing: false);
                    } else {
                        $action = $listing?->feed_withdrawn ? 'unchanged' : 'skipped';
                    }
                    if ($action === 'skipped') {
                        $warnings[] = 'Anunțul este indisponibil în feed.';
                    }
                } elseif ($availability !== 'active'
                    && ($listing?->feed_withdrawn || ($returningFromFeed && $entry['status'] !== ''))) {
                    // A feed without a status column can signal a return by ID alone.
                    $action = 'unchanged';
                }

                $attributes = [];
                $photos = [];
                $details = [];
                $gallery = false;
                $baseline = null;
                $modelMapping = null;
                if ($action === null && $errors === []) {
                    $review = $this->listings->prepareListing($source, $entry);
                    $attributes = $review['attributes'];
                    $photos = $review['photos'];
                    $errors = $review['errors'];
                    $onlyListingErrors = $review['only_listing_errors'] ?? false;
                    $warnings = $review['warnings'];
                    $title = $attributes['title'];
                    $modelMapping = $review['model_mapping'];
                    if (in_array($modelMapping['state'] ?? null, [DealerFeedMappingNotice::UNKNOWN_BRAND, DealerFeedMappingNotice::MISSING_OTHER_MODEL], true)) {
                        $action = 'skipped';
                        $warnings[] = 'Anunțul rămâne în afara importului până la completarea mapării.';
                        $warnings = [...$warnings, ...$errors];
                        $errors = [];
                    } else {
                        $this->addLocationChoice($result, $entry, $review, $key);
                        if ($review['photo_total'] > ServiceImageStorage::MAX_IMAGES) {
                            $warnings[] = 'Se vor lua în calcul doar primele '.ServiceImageStorage::MAX_IMAGES.' de poze.';
                        }
                        $action = 'new';
                        if ($service && ($service->status === 'active' || $listing->feed_withdrawn || $returningFromFeed)) {
                            $fallback = ($modelMapping['state'] ?? null) === DealerFeedMappingNotice::FALLBACK;
                            if ($fallback && $service->brand_id === $attributes['brand_id'] && $service->model_id !== null) {
                                $attributes['model_id'] = $service->model_id;
                            }
                            ['action' => $action, 'gallery' => $gallery, 'baseline' => $baseline, 'details' => $details] =
                                $this->changes->existing($listing, $attributes, $photos);
                        }
                    }
                }
                if ($errors === [] && $modelMapping) {
                    $result['model_mappings'][$modelMapping['mapping_key']] ??= $modelMapping;
                    if ($modelMapping['state'] !== DealerFeedMappingNotice::MAPPED) {
                        hash_update($digest, json_encode($modelMapping, JSON_THROW_ON_ERROR));
                    }
                }
                hash_update($digest, json_encode([
                    $id, $attributes, $photos, $availability, $action, $listing?->photo_fingerprint, $listing?->feed_withdrawn,
                    $service ? array_intersect_key($service->getRawOriginal(), $attributes + array_flip(['status', 'is_active', 'deleted_at', 'published_at', 'images'])) + ['id' => $service->id] : null,
                ], JSON_THROW_ON_ERROR));
                if ($errors === []) {
                    $result['change_counts'][$action]++;
                    $result['change_counts']['galleries'] += (int) $gallery;
                    if (in_array($action, ['updated', 'withdrawn', 'reactivated'], true)) {
                        $result['changes'][] = ['action' => $action, 'id' => $id, 'title' => $title ?: $service?->title, 'details' => $details];
                    }
                    if ($includePlan && $action !== 'skipped' && ($action !== 'unchanged' || $baseline !== null)) {
                        $plan[] = compact('id', 'attributes', 'photos', 'action', 'gallery', 'baseline', 'listing');
                    }
                }
            }

            if ($errors !== []) {
                $result['blocked']++;
                if (! $onlyListingErrors) {
                    $result['blocking_error'] ??= $errors[0];
                }
            } elseif ($action !== 'skipped') {
                $result[$listing ? 'linked' : 'new']++;
            }
            if ($errors !== [] || $warnings !== []) {
                $result['issues'][] = [
                    'row' => $index + 1,
                    'id' => $id,
                    'title' => $title,
                    'errors' => $errors,
                    'warnings' => $warnings,
                ];
            }
        }

        foreach ($linked as $key => $listing) {
            $active = $this->isActive($listing->service);
            $awaitingCleanup = $listing->awaitingFeedCleanup();
            if (isset($seen[$key]) || (! $active && ! $awaitingCleanup) || $listing->service->user_id !== $source->dealer_id
                || $listing->import_status !== 'published') {
                continue;
            }

            $id = $listing->external_id;
            $result['missing'][] = ['id' => $id, 'title' => $listing->service->title];
            $result['unavailable_stock']++;
            if (! $automatic) {
                continue;
            }
            $action = $this->unavailableAction($listing, missing: true);
            if ($action === 'unchanged') {
                continue;
            }
            $result['change_counts'][$action]++;
            if ($includePlan) {
                $plan[] = compact('id', 'listing', 'action');
            }
        }
        $result['change_counts']['missing'] = count($result['missing']);
        hash_update($digest, json_encode($result['missing'], JSON_THROW_ON_ERROR));
        $result['fingerprint'] = hash_final($digest);
        if ($includePlan) {
            $result['plan'] = $plan;
        }

        return $result;
    }

    private function unavailableAction(DealerFeedListing $listing, bool $missing): string
    {
        if (! $listing->awaitingFeedCleanup()) {
            return $missing ? 'deactivated_missing' : 'withdrawn';
        }

        $deadline = $listing->feed_missing_since->addDays(DealerFeedListing::MISSING_GRACE_DAYS);

        return $deadline->lte(now()) ? 'trashed_missing' : 'unchanged';
    }

    private function isActive(?Service $service): bool
    {
        return $service?->status === 'active' && $service->is_active && ! $service->trashed();
    }

    private function addLocationChoice(array &$result, array $entry, array $review, string $key): void
    {
        if (! $review['needs_location']) {
            return;
        }
        $group = $review['location_group'] ?? null;
        if ($entry['branch_code'] !== '' || $group) {
            $branch = $group['key'] ?? DealerFeedSource::branchLocationKey($entry['branch_code']);
            $result['branches'][$branch] ??= [
                'id' => $group['id'] ?? $entry['branch_code'],
                'title' => $group['title'] ?? ($entry['branch_name'] ?: $entry['branch_code']),
                'county_id' => $review['branch_location']?->county_id,
                'locality_id' => $review['branch_location']?->id,
                'count' => 0,
            ];
            $result['branches'][$branch]['count']++;

            return;
        }

        $result['locations'][$key] = [
            'id' => $entry['id'],
            'title' => $review['attributes']['title'],
            'county_id' => $review['attributes']['county_id'],
            'locality_id' => $review['attributes']['locality_id'],
        ];
    }
}
