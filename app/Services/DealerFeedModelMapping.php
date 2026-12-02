<?php

namespace App\Services;

use App\Models\CarBrand;
use App\Models\CarModel;
use App\Models\DealerFeedMappingNotice;
use App\Models\DealerFeedSource;

class DealerFeedModelMapping
{
    public const OTHER_MODEL = 'Alt model';

    public function otherModel(iterable $models): ?CarModel
    {
        $models = collect($models)->sortBy('id');
        $matches = $models->whereStrict('name', self::OTHER_MODEL);

        return $matches->firstWhere('slug', 'altul')
            ?? $matches->first()
            ?? $models->first(fn (CarModel $model) => in_array($model->slug, ['altul', 'altele', 'inny'], true));
    }

    public function describe(
        array $entry,
        string $title,
        ?CarBrand $brand,
        ?CarModel $model,
        bool $fallback,
    ): array {
        return [
            'mapping_key' => hash('sha256', json_encode([$entry['brand'], $entry['model']], JSON_THROW_ON_ERROR)),
            'state' => match (true) {
                ! $brand => DealerFeedMappingNotice::UNKNOWN_BRAND,
                $fallback && ! $model => DealerFeedMappingNotice::MISSING_OTHER_MODEL,
                $fallback => DealerFeedMappingNotice::FALLBACK,
                default => DealerFeedMappingNotice::MAPPED,
            },
            'brand_code' => $entry['brand'],
            'model_code' => $entry['model'],
            'local_brand' => $brand?->name,
            'local_model' => $model?->name,
            'external_id' => $entry['id'],
            'title' => mb_substr($title, 0, 90),
        ];
    }

    public function record(DealerFeedSource $source, array $mappings): void
    {
        if ($mappings === []) {
            return;
        }

        $now = now();
        $missing = [];
        $mapped = [];
        foreach ($mappings as $mapping) {
            if ($mapping['state'] === DealerFeedMappingNotice::MAPPED) {
                $mapped[] = $mapping['mapping_key'];
                continue;
            }
            $missing[$mapping['mapping_key']] = $mapping + [
                'source_id' => $source->id,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
                'resolved_at' => null,
            ];
        }
        foreach (array_chunk($missing, 250) as $chunk) {
            DealerFeedMappingNotice::query()->upsert($chunk, ['source_id', 'mapping_key'], [
                'state', 'local_brand', 'local_model', 'external_id', 'title', 'last_seen_at', 'resolved_at',
            ]);
        }
        foreach (array_chunk(array_diff($mapped, array_keys($missing)), 250) as $keys) {
            DealerFeedMappingNotice::query()->where('source_id', $source->id)
                ->whereIn('mapping_key', $keys)->whereNull('resolved_at')
                ->update(['resolved_at' => $now]);
        }
    }
}
