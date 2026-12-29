<?php

namespace App\Services;

use App\Jobs\DownloadDealerFeedTrialPhotos;
use App\Models\CarBrand;
use App\Models\Caroserie;
use App\Models\Category;
use App\Models\Combustibil;
use App\Models\County;
use App\Models\Culoare;
use App\Models\CuloareOpt;
use App\Models\CutieViteze;
use App\Models\DealerFeedListing;
use App\Models\DealerFeedSource;
use App\Models\DealerFeedTrial;
use App\Models\Locality;
use App\Models\NormaPoluare;
use App\Models\Service;
use App\Models\Tractiune;
use App\Support\ServiceImageStorage;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class DealerFeedTrialImport
{
    public function __construct(
        private DealerFeedCheck $checks,
        private DealerFeedPreview $preview,
        private DealerFeedModelMapping $modelMapping,
    ) {}

    public function review(DealerFeedSource $source, string $externalId, ?int $localityId = null): array
    {
        $run = $this->checks->verifiedRun($source);
        $entries = iterator_to_array($this->preview->entries($this->checks->read($run), $source->mapping ?? [], $source->profile));
        $matches = array_values(array_filter($entries, fn ($row) => $row['id'] === $externalId));
        if (count($matches) !== 1) {
            throw new DealerFeedException($matches === []
                ? 'ID-ul căutat nu apare în feed.'
                : 'ID-ul căutat apare de mai multe ori în feed.');
        }
        $entry = $matches[0];

        $review = $this->prepareListing($source, $entry, $localityId);

        return $review + [
            'run_id' => $run->id,
            'fingerprint' => hash('sha256', json_encode([$source->id, $run->id, $source->profile, $review['attributes'], $entry], JSON_THROW_ON_ERROR)),
        ];
    }

    public function prepareListing(
        DealerFeedSource $source,
        array $entry,
        ?int $localityId = null,
    ): array
    {
        $dealer = $source->dealer;
        $category = once(fn () => Category::query()->where('slug', 'autoturisme')->first());
        [$county, $locality] = $this->mappedLocation($entry);
        $needsLocation = ! $county || ! $locality;
        $branchLocation = null;
        $locationGroup = null;
        if ($needsLocation) {
            $branch = $entry['branch_code'] ?? '';
            if ($branch !== '') {
                $branchLocation = $this->selectedLocation($source->location_overrides[DealerFeedSource::branchLocationKey($branch)] ?? null)
                    ?? $this->configuredBranchLocation($source->domain(), $branch);
            } elseif ($source->isWordPressUniversal() && $entry['locality'] !== '') {
                $locationGroup = $this->locationGroup($entry['county'], $entry['locality']);
                $branchLocation = $this->selectedLocation($source->location_overrides[$locationGroup['key']] ?? null);
            }
            $choice = $localityId ?? ($source->location_overrides[DealerFeedListing::externalKey($entry['id'])] ?? null);
            $selected = $this->selectedLocation($choice) ?? $branchLocation;
            // Never replace a supplied (even unresolved) place, branch or explicit choice.
            if ($choice === null && $branch === '' && ($entry['branch_name'] ?? '') === ''
                && $entry['county'] === '' && $entry['locality'] === '') {
                $selected = $this->selectedLocation($source->location_overrides['default'] ?? null);
            }
            if ($selected?->county) {
                $county = $selected->county;
                $locality = $selected;
            }
        }
        $profile = config('dealer-feeds.profiles.'.$source->profile, []);
        $brands = once(fn () => CarBrand::query()->get(['id', 'name', 'slug']));
        $brand = $this->match($brands, $entry['brand'], 'name');
        if (! $brand) {
            $brandKey = $this->key($entry['brand']);
            $alias = $profile['brand_aliases'][$brandKey] ?? config('dealer-feeds.brand_aliases.'.$brandKey, '');
            $brand = $this->match($brands, $alias, 'name');
        }
        $models = $brand ? once(fn () => $brand->models()->get(['id', 'name', 'slug'])) : [];
        $model = $this->match($models, $entry['model'], 'name');
        if (! $model && $brand) {
            $brandKey = $this->key($brand->name);
            $modelKey = $this->key($entry['model']);
            $profileAlias = $profile['model_aliases'][$brandKey][$modelKey] ?? null;
            $alias = $profileAlias ?? config('dealer-feeds.model_aliases.'.$brandKey.'.'.$modelKey, '');
            $model = $this->match($models, $alias, 'name', preferExactName: $profileAlias !== null);
        }
        $modelFallback = $source->isPlusAuto() && $brand && ! $model;
        if ($modelFallback) {
            $model = $this->modelMapping->otherModel($models);
        }
        $title = $this->plainText($entry['title']);
        $description = $this->plainText($entry['description'], stripFeedMarkup: true);
        $year = $this->integer($entry['year'], 1886, now()->year + 1);
        $warnings = [];
        $errors = [];

        if ($modelFallback && $model) {
            $warnings[] = 'Modelul Plus-Auto „'.($entry['model'] ?: 'nespecificat').'” va fi încadrat la «Alt model» pentru '.$brand->name.'.';
        }
        if ($source->isPlusAuto() && $entry['status'] !== 'active') {
            $errors[] = 'Proba este disponibilă pentru autoturismele active din Plus-Auto.';
        }

        if ($dealer->user_type !== 'dealer' || $dealer->is_active === false) {
            $errors[] = 'Sursa trebuie să aparțină unui dealer activ.';
        }
        if (! $dealer->phone) {
            $errors[] = 'Completează telefonul în profilul dealerului.';
        }
        if (! $category) {
            $errors[] = 'Categoria Autoturisme nu există în iaAuto.';
        }
        // Only these per-car validation failures can be isolated during automatic sync.
        $listingErrors = [];
        if (! $county || ! $locality) {
            $listingErrors[] = 'Alege județul și localitatea.';
        }
        if ($modelFallback && ! $model) {
            $listingErrors[] = 'Marca '.$brand->name.' nu are o opțiune «Alt model» în catalog pentru codul „'.($entry['model'] ?: 'nespecificat').'”.';
        } elseif (! $brand || ! $model) {
            $listingErrors[] = $source->isPlusAuto()
                ? 'Marca sau modelul din Plus-Auto nu are o asociere unică în catalogul iaAuto ('.$entry['brand'].' / '.$entry['model'].').'
                : 'Marca și modelul din feed nu au o asociere unică în catalogul iaAuto.';
        }
        if ($year === null) {
            $listingErrors[] = 'Anul de fabricație valid este obligatoriu.';
        }
        $power = $this->integer(preg_replace('/\s*(?:cp|hp)$/i', '', $entry['power']), 1, 10000);
        if ($brand && $model) {
            $vehicle = $brand->name.' '.$model->name;
            $powerLabel = $power === null ? null : $power.' CP';
            if ($title === '') {
                $title = implode(' · ', array_filter([$vehicle, $powerLabel, $county?->name]));
                $warnings[] = 'Titlul a fost generat din datele disponibile.';
            }
            if ($description === '') {
                $description = $vehicle.($powerLabel ? ' cu '.$powerLabel : '').($county ? ', în zona '.$county->name : '').'.';
                $warnings[] = 'Descrierea a fost generată din datele disponibile.';
            }
        }
        if (mb_strlen($title) > 90 || mb_strlen($description) > 10000) {
            $warnings[] = 'Titlul sau descrierea va fi scurtată la limita iaAuto.';
        }

        $photos = $this->preview->photoUrls($entry['photos'], $source->profile);
        $price = str_replace(',', '.', $entry['price_eur']);
        $priceValue = preg_match('/\A\d{1,8}(?:\.\d{1,2})?\z/', $price) ? $price : null;
        $rawPriceType = trim($entry['price_type'] ?? '');
        $priceType = match (strtolower(Str::ascii($rawPriceType))) {
            'fixed', 'fix', 'pret fix', 'fixed price' => 'fixed',
            '', 'negotiable', 'negociabil', 'pret negociabil' => 'negotiable',
            default => null,
        };
        if ($priceType === null) {
            $warnings[] = 'Tipul prețului din feed nu este recunoscut. Se va folosi Negociabil.';
            $priceType = 'negotiable';
        }
        $mileage = $this->integer($entry['mileage'], 0, 9999999);
        $capacity = $this->integer($entry['engine_cc'], 100, 10000);
        // IAAUTO_WP_VALUES - păstrează cm³ valizi. CapacitateMotor poate folosi litri nominali.
        if ($capacity === null && $source->isWordPressUniversal()
            && DealerFeedFieldAliasCatalog::normalize((string) ($source->mapping['engine_cc'] ?? '')) === 'capacitatemotor') {
            $rawCc = trim((string) $entry['engine_cc']);
            $fuelKey = DealerFeedFieldAliasCatalog::normalize((string) ($entry['fuel'] ?? ''));
            if (in_array($fuelKey, ['electric', 'electrica', 'electricitate', 'bev', 'ev', 'fullelectric'], true)) {
                $entry['engine_cc'] = '';
            } elseif (in_array($fuelKey, ['benzina', 'diesel', 'motorina', 'petrol', 'gasoline', 'gpl', 'lpg', 'hybrid', 'hibrid'], true)
                && preg_match('/^([0-9])(?:[.,]([0-9]{1,3}))?\s*(?:l|litri)?$/iD', $rawCc, $ccParts)) {
                $nominalCc = (int) $ccParts[1] * 1000 + (int) str_pad($ccParts[2] ?? '', 3, '0');
                if ($nominalCc >= 500 && $nominalCc <= 9900) {
                    $capacity = $nominalCc;
                }
            }
        }
        foreach ([
            'Prețul' => [$entry['price_eur'], $priceValue],
            'Kilometrajul' => [$entry['mileage'], $mileage],
            'Cilindreea' => [$entry['engine_cc'], $capacity],
            'Puterea' => [$entry['power'], $power],
        ] as $label => [$original, $normalized]) {
            if ($original !== '' && $normalized === null) {
                $warnings[] = $label.' are o valoare nevalidă și va rămâne necompletat.';
            }
        }
        $currency = strtoupper($entry['currency']);
        if (! in_array($currency, ['EUR', 'RON'], true)) {
            if ($priceValue !== null) {
                $warnings[] = 'Moneda prețului nu a putut fi confirmată.';
            }
            $priceValue = null;
            $currency = 'EUR';
        }

        $attributes = [
            'user_id' => $dealer->id,
            'category_id' => $category?->id,
            'county_id' => $county?->id,
            'locality_id' => $locality?->id,
            'city' => $locality?->name,
            'latitude' => $locality?->latitude,
            'longitude' => $locality?->longitude,
            'phone' => $dealer->phone,
            'title' => mb_substr($title, 0, 90),
            'description' => mb_substr($description, 0, 10000),
            'brand_id' => $brand?->id,
            'model_id' => $model?->id,
            'an_fabricatie' => $year,
            'km' => $mileage,
            'price_value' => $priceValue,
            'price_type' => $priceType,
            'currency' => $currency,
            'capacitate_cilindrica' => $capacity,
            'putere' => $power,
        ];
        $lookup = [
            'body' => ['caroserie_id', Caroserie::class],
            'fuel' => ['combustibil_id', Combustibil::class],
            'transmission' => ['cutie_viteze_id', CutieViteze::class],
            'drive' => ['tractiune_id', Tractiune::class],
        ];
        $catalog = ['brand' => $brand?->name, 'model' => $model?->name, 'county' => $county?->name, 'locality' => $locality?->name];
        foreach ($lookup as $field => [$column, $class]) {
            $value = $entry[$field];
            $key = $this->key($value);
            $name = $profile['value_aliases'][$field][$key] ?? config('dealer-feeds.value_aliases.'.$field.'.'.$key, $value);
            $match = $value === '' ? null : $this->match(once(fn () => $class::all(['id', 'nume'])), $name, 'nume');
            $catalog[$field] = $match?->nume;
            $attributes[$column] = $match?->id;
            if ($value !== '' && ! $match) {
                $label = DealerFeedPreview::FIELDS[$field];
                $warnings[] = $label.($source->isPlusAuto() ? ' ('.$value.')' : '').' nu are o asociere unică și va rămâne necompletată.';
            }
        }
        $emission = $entry['emission_standard'] ?? '';
        if ($emission !== '') {
            $standard = $this->match(once(fn () => NormaPoluare::all(['id', 'nume', 'slug'])), $emission, 'nume');
            if ($standard) {
                $catalog['emission_standard'] = $standard->nume;
                $attributes['norma_poluare_id'] = $standard->id;
            } else {
                $warnings[] = 'Norma de poluare „'.$emission.'” nu are o asociere unică în catalog.';
            }
        }

        // Optional imported specifications must not erase a dealer's existing values
        // when a source does not supply or cannot unambiguously map them.
        $color = $entry['color'] ?? '';
        if ($color !== '') {
            $colors = once(fn () => Culoare::all(['id', 'nume']));
            $match = $this->match($colors, $color, 'nume');
            $finish = null;
            if (! $match && preg_match('/\A(.+?)\s+(metalizat[ăa]?|mat[ăa]?|perlat[ăa]?)\z/iu', $color, $parts)) {
                $match = $this->match($colors, $parts[1], 'nume');
                $finish = $this->key($parts[2]);
            }
            if ($match) {
                $attributes['culoare_id'] = $match->id;
                $catalog['color'] = $match->nume;
                if ($finish !== null) {
                    $finishKey = rtrim($finish, 'a');
                    $finishes = once(fn () => CuloareOpt::all(['id', 'nume']));
                    $matches = $finishes->filter(fn ($option) => rtrim($this->key($option->nume), 'a') === $finishKey);
                    if ($matches->count() === 1) {
                        $option = $matches->first();
                        $attributes['culoare_opt_id'] = $option->id;
                        $catalog['color'] .= ' / '.$option->nume;
                    } else {
                        $warnings[] = 'Finisajul culorii nu are o asociere unică în catalog.';
                    }
                }
            } else {
                $warnings[] = 'Culoarea nu are o asociere unică în catalog.';
            }
        }
        foreach (['doors' => ['numar_usi', 2, 6], 'seats' => ['numar_locuri', 1, 9]] as $field => [$column, $min, $max]) {
            $value = $entry[$field] ?? '';
            if ($value === '') {
                continue;
            }
            $number = $this->integer($value, $min, $max);
            if ($number !== null) {
                $attributes[$column] = $number;
                $catalog[$field] = $number;
            } else {
                $warnings[] = DealerFeedPreview::FIELDS[$field].' are o valoare nevalidă.';
            }
        }

        return [
            'values' => $entry,
            'model_mapping' => $source->isPlusAuto() ? $this->modelMapping->describe($entry, $title, $brand, $model, $modelFallback) : null,
            'catalog' => $catalog,
            'needs_location' => $needsLocation,
            'branch_location' => $branchLocation,
            'attributes' => $attributes,
            'warnings' => $warnings,
            'errors' => [...$errors, ...$listingErrors],
            'only_listing_errors' => $errors === [] && $listingErrors !== [],
            'locality' => $locality?->name,
            'photo_total' => count($photos),
            'photos' => array_slice($photos, 0, ServiceImageStorage::MAX_IMAGES),
        ] + ($locationGroup ? ['location_group' => $locationGroup] : []);
    }

    private function locationGroup(string $county, string $locality): array
    {
        $normalized = array_map(fn ($value) => Str::lower(Str::squish(Str::ascii($value))), [$county, $locality]);

        return [
            'key' => 'location:'.hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR)),
            'id' => $locality,
            'title' => Str::limit($county === '' ? $locality : $locality.' · '.$county, 140),
        ];
    }

    private function selectedLocation(?int $id): ?Locality
    {
        return $id ? once(fn () => Locality::query()->cities()->whereHas('county')->with('county')->find($id)) : null;
    }

    private function configuredBranchLocation(string $domain, string $branch): ?Locality
    {
        $location = config('dealer-feeds.branch_locations', [])[$domain][$branch] ?? null;
        if (! $location) {
            return null;
        }

        return once(fn () => Locality::query()->cities()->with('county')
            ->where('slug', $location['locality'])
            ->whereHas('county', fn ($county) => $county->where('slug', $location['county']))
            ->first());
    }

    private function mappedLocation(array $entry): array
    {
        $counties = once(fn () => County::all(['id', 'name', 'slug']));
        $county = $this->match($counties, $entry['county'], 'name');
        if (! $county || $entry['locality'] === '') {
            return [$county, null];
        }

        $countyId = $county->id;
        $localities = once(fn () => Locality::query()->cities()->where('county_id', $countyId)->get());

        return [$county, $this->match($localities, $entry['locality'], 'name')];
    }

    public function createTrial(DealerFeedSource $source, string $externalId, array $review): DealerFeedTrial
    {
        if ($review['errors'] !== []) {
            throw new DealerFeedException('Corectează erorile din previzualizare înainte să pornești proba.');
        }

        $trial = DB::transaction(function () use ($source, $externalId, $review) {
            $currentSource = DealerFeedSource::query()->lockForUpdate()->findOrFail($source->id);
            if (! $currentSource->hasConfirmedMapping()) {
                throw new DealerFeedException('Salvează maparea câmpurilor înainte să pornești proba.');
            }
            if ($currentSource->dealer_id !== $source->dealer_id || $currentSource->url !== $source->url
                || $currentSource->profile !== $source->profile || $currentSource->mapping !== $source->mapping
                || $currentSource->location_overrides !== $source->location_overrides
                || ($currentSource->last_check['run_id'] ?? null) !== $review['run_id']) {
                throw new DealerFeedException('Sursa a fost modificată. Verifică anunțul din nou.');
            }

            $externalKey = DealerFeedListing::externalKey($externalId);
            $listing = $currentSource->listings()->where('external_key', $externalKey)->first();
            if ($currentSource->runs()->where('import_status', 'queued')->exists()
                || in_array($listing?->import_status, ['waiting', 'processing'], true)) {
                throw new DealerFeedException('Există deja un import în curs pentru acest anunț.');
            }
            $trial = $listing?->trial;
            $service = $listing?->service;
            if ($trial && in_array($trial->status, ['queued', 'processing'], true)) {
                throw new DealerFeedException('Există deja o probă în curs pentru acest ID.');
            }
            if ($service && ($service->status !== 'pending' || $service->trashed() || $service->user_id !== $source->dealer_id)) {
                throw new DealerFeedException('Anunțul asociat a fost modificat în afara probei.');
            }
            $service ??= new Service(['status' => 'pending', 'images' => [], 'slug' => 'proba-feed-'.$source->id.'-'.substr($externalKey, 0, 24)]);
            $service->fill($review['attributes'])->forceFill([
                'city' => $review['attributes']['city'],
                'is_active' => false,
            ])->save();

            $listing ??= $currentSource->listings()->create([
                'service_id' => $service->id,
                'external_id' => $externalId,
                'external_key' => $externalKey,
            ]);
            $trial ??= new DealerFeedTrial();
            $trial->forceFill([
                'listing_id' => $listing->id,
                'run_id' => (string) Str::uuid(),
                'status' => $review['photos'] === [] ? 'complete' : 'queued',
                'photo_total' => $review['photo_total'],
                'photo_processed' => 0,
                'messages' => $review['warnings'],
            ])->save();
            if ($review['model_mapping']) {
                $this->modelMapping->record($currentSource, [$review['model_mapping']]);
            }

            return $trial;
        });

        if ($review['photos'] !== []) {
            try {
                $job = new DownloadDealerFeedTrialPhotos($trial->id, $trial->run_id, $source->photoDomain(), $review['photos']);
                Bus::dispatch($job->onQueue(config('queue.service_images_queue')));
            } catch (Throwable) {
                $trial->finish(0, [...$trial->messages, 'Nu s-a putut programa descărcarea pozelor.'], 'failed');
            }
        }

        return $trial;
    }

    private function match(iterable $entries, string $value, string $label, bool $preferExactName = false): mixed
    {
        $key = $this->key($value);
        if ($key === '') {
            return null;
        }
        $entries = collect($entries);
        if ($preferExactName) {
            $matches = $entries->whereStrict($label, $value);
            if ($matches->count() === 1) {
                return $matches->first();
            }
        }
        $matches = $entries->filter(fn ($entry) => $this->key($entry->{$label}) === $key || $this->key($entry->slug ?? '') === $key);

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function key(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($value)));
    }

    private function integer(string $value, int $minimum, int $maximum): ?int
    {
        if (! preg_match('/\A\d{1,8}\z/', $value)) {
            return null;
        }
        $number = (int) $value;

        return $number >= $minimum && $number <= $maximum ? $number : null;
    }

    private function plainText(string $value, bool $stripFeedMarkup = false): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $removedMarkup = false;
        if ($stripFeedMarkup && str_contains($value, '[')) {
            $attributes = <<<'REGEX'
(?:[^\[\]"']++|"[^"]*"|'[^']*')*
REGEX;
            // Blocks embedded by WPBakery can contain encoded HTML or JavaScript instead of description text.
            $cleaned = preg_replace('~\[(vc_raw_(?:html|js))\b'.$attributes.'\].*?(?:\[/\1\s*\]|\z)~is', "\n", $value) ?? $value;
            $removedMarkup = $cleaned !== $value;
            $value = $cleaned;
        }
        $value = preg_replace('~<(?:br\b[^>]*|/(?:p|div|li))>~i', "\n", $value);
        $value = strip_tags($value);

        if ($stripFeedMarkup && str_contains($value, '[')) {
            $cleaned = preg_replace('~\[(?:[^\[\]]++|(?R))*\]~', ' ', $value) ?? $value;
            $removedMarkup = $removedMarkup || $cleaned !== $value;
            $value = $cleaned;
        }
        if ($removedMarkup) {
            $value = preg_replace('/[ \t]{2,}/', ' ', $value);
            $value = preg_replace('/(?:[ \t]*\R){3,}/', "\n\n", $value);
        }

        return trim($value);
    }
}
