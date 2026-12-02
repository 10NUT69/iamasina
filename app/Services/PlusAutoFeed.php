<?php

namespace App\Services;

use App\Models\DealerFeedSource;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use JsonException;

class PlusAutoFeed
{
    public const STOCK_URL = 'https://api.plus-auto.ro/v1/ads';

    private const MEDIA_TYPE = 'application/vnd.api+json';
    private const COUNTIES = [
        'AB' => 'Alba', 'AG' => 'Argeș', 'AR' => 'Arad', 'B' => 'București', 'BC' => 'Bacău',
        'BH' => 'Bihor', 'BN' => 'Bistrița-Năsăud', 'BR' => 'Brăila', 'BT' => 'Botoșani', 'BV' => 'Brașov',
        'BZ' => 'Buzău', 'CJ' => 'Cluj', 'CL' => 'Călărași', 'CS' => 'Caraș-Severin', 'CT' => 'Constanța',
        'CV' => 'Covasna', 'DB' => 'Dâmbovița', 'DJ' => 'Dolj', 'GJ' => 'Gorj', 'GL' => 'Galați',
        'GR' => 'Giurgiu', 'HD' => 'Hunedoara', 'HR' => 'Harghita', 'IF' => 'Ilfov', 'IL' => 'Ialomița',
        'IS' => 'Iași', 'MH' => 'Mehedinți', 'MM' => 'Maramureș', 'MS' => 'Mureș', 'NT' => 'Neamț',
        'OT' => 'Olt', 'PH' => 'Prahova', 'SB' => 'Sibiu', 'SJ' => 'Sălaj', 'SM' => 'Satu Mare',
        'SV' => 'Suceava', 'TL' => 'Tulcea', 'TM' => 'Timiș', 'TR' => 'Teleorman',
        'VL' => 'Vâlcea', 'VN' => 'Vrancea', 'VS' => 'Vaslui',
    ];

    public function snapshot(?string $token, int $seconds): string
    {
        if (! $token) {
            throw new DealerFeedException('Introdu tokenul API Plus-Auto pentru această sursă.');
        }

        $deadline = microtime(true) + $seconds;
        $stock = $this->pages(self::STOCK_URL, 'ads', $token, $deadline);
        $active = [];
        $inactive = [];
        foreach ($stock as $id => $ad) {
            $row = ['id' => (string) $id, 'title' => $ad['title'] ?? ''];
            if ($this->isActive($ad)) {
                $active[$id] = $row;
            } else {
                $inactive[] = $row + ['status' => 'unavailable'];
            }
        }

        $rows = [];
        if ($active !== []) {
            $locations = $this->pages('https://api.plus-auto.ro/v1/dealer/locations', 'locations', $token, $deadline);
            foreach (array_chunk($active, 2, preserve_keys: true) as $batch) {
                $responses = Http::pool(function (Pool $pool) use ($batch, $token, $deadline) {
                    foreach ($batch as $id => $row) {
                        $url = self::STOCK_URL.'/'.$id;
                        $this->request($pool->as('ad-'.$id), $token, $deadline)->get($url, [
                            'include' => 'class,category,maker,model,parameters,location',
                        ]);
                        $this->request($pool->as('images-'.$id), $token, $deadline)->get($url.'/images');
                    }
                }, concurrency: 4);

                foreach ($batch as $id => $row) {
                    $ad = $this->payload($responses['ad-'.$id] ?? null)['data'] ?? null;
                    $attributes = $this->attributes($ad, 'ads', (string) $id);
                    if (! $this->isActive($attributes)) {
                        throw new DealerFeedException('Stocul Plus-Auto s-a schimbat în timpul verificării. Reîncearcă.');
                    }
                    $relations = $ad['relationships'] ?? [];
                    $class = $relations['class']['data']['id'] ?? null;
                    if (! is_string($class) || $class === '') {
                        throw new DealerFeedException('Plus-Auto a returnat un anunț fără clasă de vehicul.');
                    }
                    if ($class !== 'car') {
                        $inactive[] = $row + ['status' => 'unavailable'];
                        continue;
                    }
                    $photos = $this->photoUrls($this->payload($responses['images-'.$id] ?? null)['data'] ?? null);
                    $rows[] = $this->normalize($row['id'], $attributes, $relations, $locations, $photos);
                }
            }
        }

        $latest = $this->pages(self::STOCK_URL, 'ads', $token, $deadline);
        if (array_map($this->isActive(...), $latest) != array_map($this->isActive(...), $stock)) {
            throw new DealerFeedException('Stocul Plus-Auto s-a schimbat în timpul verificării. Reîncearcă.');
        }
        $snapshot = json_encode(['total' => count($stock), 'items' => [...$rows, ...$inactive]], JSON_THROW_ON_ERROR);
        if (strlen($snapshot) > 5 * 1024 * 1024) {
            throw new DealerFeedException('Inventarul Plus-Auto depășește limita de 5 MB.');
        }

        return $snapshot;
    }

    private function pages(string $url, string $type, string $token, float $deadline): array
    {
        $items = [];
        $page = 1;
        $lastPage = $total = $perPage = null;
        do {
            try {
                $query = ['page[number]' => $page, 'page[size]' => 100];
                if ($type === 'ads') {
                    $query['sort'] = 'id';
                    $query['filter[class]'] = 'car';
                }
                $response = $this->request(Http::withOptions([]), $token, $deadline)->get($url, $query);
            } catch (ConnectionException) {
                throw new DealerFeedException('Nu s-a putut conecta la API-ul Plus-Auto.');
            }
            $payload = $this->payload($response);
            $meta = $payload['meta'] ?? [];
            $data = $payload['data'] ?? null;
            $lastPage ??= $meta['lastPage'] ?? null;
            $perPage ??= $meta['perPage'] ?? null;
            $total ??= $meta['total'] ?? null;
            if (! is_int($total) || $total < 0 || ! is_int($perPage) || $perPage < 1
                || $lastPage !== max(1, (int) ceil($total / $perPage))
                || ($meta['currentPage'] ?? null) !== $page || ($meta['total'] ?? null) !== $total
                || ($meta['perPage'] ?? null) !== $perPage || ($meta['lastPage'] ?? null) !== $lastPage
                || ! is_array($data) || ! array_is_list($data)
                || count($data) !== min($perPage, $total - (($page - 1) * $perPage))) {
                throw new DealerFeedException('Paginarea API Plus-Auto este incompletă sau inventarul s-a schimbat.');
            }

            foreach ($data as $item) {
                $id = $item['id'] ?? null;
                if ((! is_int($id) && ! is_string($id)) || ! preg_match('/\A[1-9][0-9]{0,18}\z/', (string) $id)
                    || isset($items[$id])) {
                    throw new DealerFeedException('Plus-Auto a returnat un ID lipsă, nevalid sau duplicat.');
                }
                $items[$id] = $this->attributes($item, $type, (string) $id);
            }
        } while (++$page <= $lastPage);

        return $items;
    }

    private function request(PendingRequest $request, string $token, float $deadline): PendingRequest
    {
        $seconds = min(7, $deadline - microtime(true));
        if ($seconds <= 0) {
            throw new DealerFeedException('Verificarea Plus-Auto a depășit timpul alocat. Reîncearcă.');
        }

        return $request->withToken($token)->accept(self::MEDIA_TYPE)->contentType(self::MEDIA_TYPE)
            ->withoutRedirecting()->connectTimeout(min(3, $seconds))->timeout($seconds)
            ->retry(3, static fn (int $attempt) => $attempt === 1 ? 300 : 800, static function ($exception, PendingRequest $pending) use ($deadline) {
                $remaining = $deadline - microtime(true) - 0.8;
                if ($remaining <= 0 || ! ($exception instanceof ConnectionException
                    || ($exception instanceof RequestException && in_array($exception->response->status(), [500, 502, 503, 504], true)))) {
                    return false;
                }
                $pending->timeout(min(7, $remaining));

                return true;
            }, throw: false)
            ->withOptions(['progress' => static function ($total, $received) {
                if (max($total, $received) > 2 * 1024 * 1024) {
                    throw new DealerFeedException('Răspunsul API Plus-Auto depășește limita de 2 MB.');
                }
            }]);
    }

    private function payload(mixed $response): array
    {
        if ($response instanceof DealerFeedException) {
            throw $response;
        }
        if (! $response instanceof Response) {
            throw new DealerFeedException('Nu s-a putut conecta la API-ul Plus-Auto.');
        }
        if (! $response->ok()) {
            $message = match ($response->status()) {
                401, 403 => 'Acces refuzat de Plus-Auto. Verifică sau înlocuiește tokenul API.',
                429 => 'Plus-Auto a limitat temporar numărul de cereri. Reîncearcă mai târziu.',
                default => 'API-ul Plus-Auto a răspuns cu HTTP '.$response->status().'.',
            };
            throw new DealerFeedException($message);
        }

        try {
            $payload = json_decode($response->body(), true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            throw new DealerFeedException('Răspunsul Plus-Auto nu este JSON valid.');
        }
        if (! is_array($payload) || ! isset($payload['data']) || isset($payload['errors'])) {
            throw new DealerFeedException('Răspunsul API Plus-Auto nu conține datele așteptate.');
        }

        return $payload;
    }

    private function attributes(mixed $item, string $type, string $id): array
    {
        if (($item['type'] ?? null) !== $type || (string) ($item['id'] ?? '') !== $id
            || ! is_array($item['attributes'] ?? null)) {
            throw new DealerFeedException('Răspunsul API Plus-Auto conține o înregistrare incompletă.');
        }

        return $item['attributes'];
    }

    private function isActive(array $ad): bool
    {
        return match ($ad['status'] ?? null) {
            1, '1' => true,
            0, '0' => false,
            default => throw new DealerFeedException('Plus-Auto a returnat o stare nevalidă pentru un anunț.'),
        };
    }

    private function photoUrls(mixed $images): array
    {
        if (! is_array($images) || ! array_is_list($images) || $images === []) {
            throw new DealerFeedException('Un autoturism activ Plus-Auto are galeria incompletă.');
        }
        $domain = config('dealer-feeds.profiles.'.DealerFeedSource::PLUS_AUTO_PROFILE.'.photo_domain');
        $ordered = [];
        foreach ($images as $image) {
            $url = $image['attributes']['url'] ?? null;
            $parts = is_string($url) ? parse_url($url) : false;
            $order = $image['attributes']['displayorder'] ?? null;
            if (($image['type'] ?? null) !== 'images'
                || ($parts['scheme'] ?? null) !== 'https' || strtolower($parts['host'] ?? '') !== $domain
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
                || (! is_int($order) && !(is_string($order) && ctype_digit($order))) || (int) $order < 1
                || isset($ordered[(int) $order])) {
                throw new DealerFeedException('Galeria Plus-Auto conține o adresă sau o poziție de fotografie nevalidă.');
            }
            $ordered[(int) $order] = $url;
        }
        ksort($ordered);

        return array_values($ordered);
    }

    private function normalize(string $id, array $ad, array $relations, array $locations, array $photos): array
    {
        $parameters = [];
        foreach ($relations['parameters']['data'] ?? [] as $parameter) {
            $parameters[$parameter['id']] = $parameter['values'][0] ?? '';
        }
        $branch = $relations['location']['data']['id'] ?? '';
        $location = $locations[$branch] ?? [];
        $region = $location['region_code'] ?? '';
        $category = $relations['category']['data']['id'] ?? '';
        $fuel = $parameters['fuel'] ?? '';
        $gearbox = $parameters['gearbox'] ?? '';
        $drive = $parameters['drive'] ?? $parameters['drive-type'] ?? '';
        $description = $ad['description'] ?? '';
        if (in_array($ad['saleType'] ?? null, [0, '0'], true)) {
            $description = "Disponibil la comandă.\n\n".$description;
        }

        return [
            'id' => $id,
            'status' => 'active',
            'title' => $ad['title'] ?? '',
            'description' => $description,
            'brand' => $relations['maker']['data']['id'] ?? '',
            'model' => $relations['model']['data']['id'] ?? '',
            'year' => $ad['manufactureYear'] ?? '',
            'mileage' => $ad['rollingKm'] ?? '',
            // Ads Show returns the public EUR amount for both priceType values.
            'price' => $ad['price'] ?? '',
            'body' => match ($category) {
                'offroad' => 'SUV', 'saloon', 'sedan' => 'Sedan', 'estate', 'station_wagon' => 'Break',
                'small_car', 'hatchback' => 'Hatchback', 'cabriolet', 'convertible' => 'Cabriolet',
                'sports_car', 'coupe' => 'Coupe', 'van', 'minivan' => 'Monovolum', default => $category,
            },
            'fuel' => match ($fuel) {
                'petrol', 'gasoline' => 'Benzina', 'diesel' => 'Motorina',
                'hybrid_petrol', 'hybrid_diesel' => 'Hibrid', 'electricity' => 'Electric',
                'liquefied_petroleum_gas', 'lpg' => 'GPL', default => $fuel,
            },
            'transmission' => match ($gearbox) {
                'automatic_gear' => 'Automata', 'manual_gear' => 'Manuala', default => $gearbox,
            },
            'drive' => $drive,
            'engine_cc' => $ad['capacity'] ?? '',
            'power' => $ad['power'] ?? '',
            'branch_id' => (string) $branch,
            'branch_name' => $location['name'] ?? '',
            'county' => ($location['country_code'] ?? null) === 'RO' ? (self::COUNTIES[$region] ?? '') : '',
            'locality' => $location['locality'] ?? '',
            'photos' => $photos,
        ];
    }
}
