<?php

namespace App\Services;

use App\Models\DealerFeedSource;
use App\Support\ServiceImageStorage;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Str;
use JsonException;
use stdClass;

class DealerFeedPreview
{
    public const FIELDS = [
        'id' => 'ID extern',
        'title' => 'Titlu',
        'description' => 'Descriere',
        'brand' => 'Marcă',
        'model' => 'Model',
        'year' => 'An fabricație',
        'mileage' => 'Kilometraj',
        'price_eur' => 'Preț',
        'price_type' => 'Tip preț',
        'currency' => 'Monedă',
        'body' => 'Caroserie',
        'fuel' => 'Combustibil',
        'transmission' => 'Transmisie',
        'drive' => 'Tracțiune',
        'engine_cc' => 'Cilindree',
        'power' => 'Putere',
        'emission_standard' => 'Normă de poluare',
        'color' => 'Culoare',
        'doors' => 'Număr uși',
        'seats' => 'Număr locuri',
        'county' => 'Județ',
        'locality' => 'Localitate',
        'status' => 'Stare în feed',
        'photos' => 'Fotografii',
    ];

    private const CHECKED_FIELDS = ['id', 'title', 'description', 'brand', 'model', 'year'];
    private const OPTIONAL_MAPPING_DEFAULTS = ['emission_standard' => '', 'color' => '', 'doors' => '', 'seats' => ''];

    public static function hasPinnedMapping(array $mapping): bool
    {
        return array_diff_key(self::FIELDS, $mapping + self::OPTIONAL_MAPPING_DEFAULTS) === [];
    }

    public function inspect(string $content, array $mapping, string $profileKey = DealerFeedSource::DEFAULT_PROFILE): array
    {
        $profile = $this->profile($profileKey);
        [$rows, $columns, $currency, $structure] = $this->parse($content, $profile);
        $suggested = $this->suggestMapping($columns, $profile);
        if (($profile['universal_xml'] ?? false) && self::hasPinnedMapping($mapping)) {
            $mapping += self::OPTIONAL_MAPPING_DEFAULTS;
        }
        $previewRows = $profileKey === DealerFeedSource::PLUS_AUTO_PROFILE
            ? array_filter($rows, fn ($row) => ($row['status'] ?? '') === 'active')
            : $rows;

        return [
            'columns' => $columns,
            'suggested' => $suggested,
            'item_count' => count($rows),
        ] + $this->summarize($previewRows, $mapping + $suggested, $profileKey, $profile, $currency)
            + ($profileKey === DealerFeedSource::PLUS_AUTO_PROFILE ? ['active_count' => count($previewRows)] : [])
            + ($structure === null ? [] : [
                'detected_format' => 'xml',
                'xml_structure' => $structure,
                'column_samples' => $this->columnSamples($rows),
            ]);
    }

    public function entries(string $content, array $mapping, string $profileKey): \Generator
    {
        $profile = $this->profile($profileKey);
        [$rows, $columns, $currency] = $this->parse($content, $profile);
        if ($rows === []) {
            throw new DealerFeedException('Feedul nu conține anunțuri.');
        }

        $universal = $profile['universal_xml'] ?? false;
        if ($universal) {
            $requiredColumns = array_diff_key($mapping, self::OPTIONAL_MAPPING_DEFAULTS);
            $missing = array_diff(array_filter($requiredColumns, fn ($column) => $column !== ''), $columns);
            if ($missing !== []) {
                throw new DealerFeedException('Câmpuri mapate lipsesc din XML: '.implode(', ', $missing).'. Verifică feedul și actualizează maparea.');
            }
        }
        if ($universal && self::hasPinnedMapping($mapping)) {
            $mapping += self::OPTIONAL_MAPPING_DEFAULTS;
        } else {
            $mapping += $this->suggestMapping($columns, $profile);
        }
        if ($mapping['id'] === '' || ! in_array($mapping['id'], $columns, true)) {
            throw new DealerFeedException('Mapează câmpul ID extern la o coloană din fișier.');
        }

        foreach ($rows as $row) {
            yield $this->values($row, $mapping, $profile, $currency);
        }
    }

    public function format(string $profileKey): string
    {
        return $this->profile($profileKey)['format'] ?? 'xml';
    }

    public function photoUrls(string|array $value, string $profileKey): array
    {
        $separator = $this->profile($profileKey)['photo_separator'];

        $urls = is_array($value) ? array_filter($value, 'is_string') : explode($separator, $value);

        return array_values(array_filter(array_map('trim', $urls), fn ($url) => $url !== ''));
    }

    private function profile(string $profileKey): array
    {
        $profile = config('dealer-feeds.profiles.'.$profileKey);
        if (! is_array($profile)) {
            throw new DealerFeedException('Modelul de import selectat nu este disponibil.');
        }

        return $profile;
    }

    private function parse(string $content, array $profile): array
    {
        if ($profile['universal_xml'] ?? false) {
            [$rows, $columns, $structure] = app(DealerFeedXml::class)->parse($content);

            return [$rows, $columns, $profile['default_currency'], $structure];
        }

        $result = ($profile['format'] ?? 'xml') === 'json'
            ? $this->parseJson($content, $profile)
            : $this->parseXml($content, $profile);

        return [...$result, null];
    }

    private function parseJson(string $content, array $profile): array
    {
        try {
            $document = json_decode($content, false, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            throw new DealerFeedException('Răspunsul trebuie să fie un document JSON valid.');
        }
        if (! $document instanceof stdClass || ! is_array($document->{$profile['root']} ?? null)) {
            throw new DealerFeedException('Modelul '.$profile['label'].' așteaptă o listă de anunțuri în „'.$profile['root'].'”.');
        }

        $items = $document->{$profile['root']};
        $totalField = $profile['document_total'] ?? '';
        if (property_exists($document, $totalField) && ! in_array($document->{$totalField}, [count($items), (string) count($items)], true)) {
            throw new DealerFeedException('Numărul de anunțuri din lista JSON diferă de totalul declarat.');
        }

        $rows = [];
        $columns = [];
        foreach ($items as $item) {
            if (! $item instanceof stdClass) {
                throw new DealerFeedException('Lista JSON trebuie să conțină obiecte, câte unul pentru fiecare anunț.');
            }
            $row = get_object_vars($item);
            foreach (array_keys($row) as $column) {
                if (is_string($column) && $column !== '') {
                    $columns[$column] = true;
                }
            }
            $rows[] = $row;
        }
        $currency = $document->{$profile['document_currency']} ?? $profile['default_currency'];
        $availableColumns = array_keys($columns);
        sort($availableColumns, SORT_NATURAL | SORT_FLAG_CASE);

        return [$rows, $availableColumns, is_string($currency) ? trim($currency) : ''];
    }

    private function parseXml(string $xml, array $profile): array
    {
        $document = new DOMDocument();
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        if (trim($xml) === '' || ! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $document->doctype !== null) {
            throw new DealerFeedException('Răspunsul trebuie să fie un document XML valid fără declarație DOCTYPE.');
        }

        $root = $document->documentElement;
        if ($root?->tagName !== $profile['root']) {
            throw new DealerFeedException('Modelul '.$profile['label'].' așteaptă XML cu structura '.$profile['root'].' → '.$profile['record'].'.');
        }

        $rows = [];
        $columns = [];
        foreach ($root->childNodes as $record) {
            if (! $record instanceof DOMElement) {
                continue;
            }
            if ($record->tagName !== $profile['record']) {
                throw new DealerFeedException('XML-ul conține elemente neașteptate în lista de anunțuri.');
            }
            $row = [];
            foreach ($record->childNodes as $element) {
                if ($element instanceof DOMElement && ! isset($row[$element->tagName])) {
                    $row[$element->tagName] = trim($element->textContent);
                    $columns[$element->tagName] = true;
                }
            }
            $rows[] = $row;
        }

        $availableColumns = array_keys($columns);
        sort($availableColumns, SORT_NATURAL | SORT_FLAG_CASE);
        return [$rows, $availableColumns, $profile['default_currency']];
    }

    private const WP_FALLBACK_COLUMNS = [
        'currency' => 'pretmoneda',
        'status' => 'disponibilitate',
        'photos' => 'imaginiimagine',
    ];

    private function suggestMapping(array $columns, array $profile): array
    {
        $defaults = $profile['columns'];
        $fieldAliases = config('dealer-feeds.field_aliases');
        $universal = $profile['universal_xml'] ?? false;
        $galleryAliases = $profile['gallery_aliases'] ?? [];
        if ($universal) {
            $fieldAliases = array_merge_recursive(
                $fieldAliases,
                $profile['field_aliases'],
                app(DealerFeedFieldAliasCatalog::class)->aliases(),
            );
        }
        $keys = array_combine($columns, array_map(fn (string $column) => $universal
            ? DealerFeedFieldAliasCatalog::normalize($column)
            : preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($column))), $columns));

        $suggested = [];
        foreach ($fieldAliases as $field => $aliases) {
            if (isset($defaults[$field]) && in_array($defaults[$field], $columns, true)) {
                $suggested[$field] = $defaults[$field];
                continue;
            }
            $candidates = array_keys(array_filter($keys, fn (string $key) => in_array($key, $aliases, true)));
            // Păstrează prioritatea și cazurile ambigue din configurație sau catalog.
            if ($universal && $candidates === [] && isset(self::WP_FALLBACK_COLUMNS[$field])) {
                $fallback = self::WP_FALLBACK_COLUMNS[$field];
                $matches = array_keys($keys, $fallback, true);
                if (count($matches) === 1 && ! in_array($fallback, array_merge(...array_values($fieldAliases)), true)) {
                    $candidates = $matches;
                }
            }
            $suggested[$field] = match (true) {
                count($candidates) === 1 => $candidates[0],
                $universal && $field === 'photos' => $this->preferredGallery($candidates, $galleryAliases),
                default => '',
            };
        }

        return $suggested;
    }

    private function preferredGallery(array $candidates, array $galleryAliases): string
    {
        $galleries = [];
        foreach ($candidates as $column) {
            $key = DealerFeedFieldAliasCatalog::normalize($column);
            if (in_array($key, $galleryAliases, true)) {
                $galleries[] = $column;
            } elseif (! in_array($key, ['imageurl', 'images', 'photos', 'gallery'], true)) {
                return '';
            }
        }

        return count($galleries) === 1 ? $galleries[0] : '';
    }

    private function values(array $row, array $mapping, array $profile, string $defaultCurrency): array
    {
        $values = [];
        foreach ($mapping as $field => $column) {
            $value = $row[$column] ?? '';
            if (array_key_exists($field, self::OPTIONAL_MAPPING_DEFAULTS) && $value === '') {
                continue;
            }
            $values[$field] = match (true) {
                $field === 'photos' && is_array($value) => $value,
                is_string($value), is_int($value) => trim((string) $value),
                $field !== 'id' && is_float($value) => (string) $value,
                $field === 'price_type' => json_encode($value, JSON_THROW_ON_ERROR),
                default => '',
            };
        }
        if ($values['currency'] === '') {
            $values['currency'] = $defaultCurrency;
        }

        if ($profile['universal_xml'] ?? false) {
            $this->resolveUniversalValues($values, $row, $mapping, $profile);
        }

        foreach (['branch_code', 'branch_name'] as $field) {
            $value = $row[$profile[$field] ?? ''] ?? '';
            $values[$field] = is_string($value) ? trim($value) : '';
        }

        return $values;
    }

    private function resolveUniversalValues(array &$values, array $row, array $mapping, array $profile): void
    {
        if ($values['currency'] === '') {
            $values['currency'] = match (DealerFeedFieldAliasCatalog::normalize($mapping['price_eur'])) {
                'pretineuro', 'priceeur' => 'EUR',
                'priceinron', 'priceron', 'pretinlei' => 'RON',
                default => '',
            };
        }

        $mileageUnit = $row['mileage_unit'] ?? '';
        $unitKey = is_string($mileageUnit) ? DealerFeedFieldAliasCatalog::normalize($mileageUnit) : '';
        if ($values['mileage'] !== '' && $mileageUnit !== ''
            && ! in_array($unitKey, ['km', 'kilometer', 'kilometers', 'kilometru', 'kilometri'], true)) {
            // A declared non-kilometre unit must not be interpreted as kilometres.
            $values['mileage'] .= ' '.(is_string($mileageUnit) ? $mileageUnit : '(unitate ambiguă)');
        }

        if (in_array(DealerFeedFieldAliasCatalog::normalize($mapping['photos']), $profile['gallery_aliases'], true)
            && $this->photoUrls($values['photos'], DealerFeedSource::WORDPRESS_UNIVERSAL_PROFILE) === []) {
            $cover = array_filter($row, fn (string $column) => DealerFeedFieldAliasCatalog::normalize($column) === 'imageurl', ARRAY_FILTER_USE_KEY);
            $url = count($cover) === 1 ? reset($cover) : null;
            if (is_string($url)) {
                $values['photos'] = $url;
            }
        }
    }

    private function columnSamples(array $rows): array
    {
        $samples = [];
        foreach ($rows as $row) {
            foreach ($row as $column => $value) {
                if (count($samples[$column] ?? []) === 3) {
                    continue;
                }
                foreach ((array) $value as $example) {
                    $text = Str::limit(trim(strip_tags($example)), 100);
                    if ($text === '' || in_array($text, $samples[$column] ?? [], true)) {
                        continue;
                    }
                    $samples[$column][] = $text;
                    if (count($samples[$column]) === 3) {
                        break;
                    }
                }
            }
        }

        return $samples;
    }

    private function summarize(array $rows, array $mapping, string $profileKey, array $profile, string $defaultCurrency): array
    {
        $missing = array_fill_keys(self::CHECKED_FIELDS, 0);
        $ids = [];
        $duplicates = 0;
        $overPhotoLimit = 0;
        $sample = [];

        foreach ($rows as $row) {
            $values = $this->values($row, $mapping, $profile, $defaultCurrency);
            foreach ($missing as $field => $count) {
                if ($values[$field] === '') {
                    $missing[$field]++;
                }
            }
            $id = $values['id'];
            if ($id !== '') {
                $duplicates += isset($ids[$id]) ? 1 : 0;
                $ids[$id] = true;
            }

            $photos = $this->photoUrls($values['photos'], $profileKey);
            $overPhotoLimit += count($photos) > ServiceImageStorage::MAX_IMAGES ? 1 : 0;

            if (count($sample) < 5) {
                $item = [];
                foreach ($values as $field => $value) {
                    $item[$field] = $field === 'photos'
                        ? count($photos)
                        : Str::limit(trim(strip_tags($value)), 150);
                }
                $sample[] = $item;
            }
        }

        return [
            'missing' => array_filter($missing),
            'duplicate_ids' => $duplicates,
            'over_photo_limit' => $overPhotoLimit,
            'sample' => $sample,
        ];
    }
}
