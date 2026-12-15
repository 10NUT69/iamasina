<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ListingHeading
{
    private const BUDGETS = [
        ':1000' => 'până la 1.000 €',
        ':2000' => 'până la 2.000 €',
        ':3000' => 'până la 3.000 €',
        ':4000' => 'până la 4.000 €',
        ':5000' => 'până la 5.000 €',
        ':7000' => 'până la 7.000 €',
        ':10000' => 'până la 10.000 €',
        ':15000' => 'până la 15.000 €',
        ':20000' => 'până la 20.000 €',
        ':25000' => 'până la 25.000 €',
        '3000:5000' => 'între 3.000 € și 5.000 €',
        '5000:10000' => 'între 5.000 € și 10.000 €',
        '10000:15000' => 'între 10.000 € și 15.000 €',
        '15000:20000' => 'între 15.000 € și 20.000 €',
        '20000:' => 'peste 20.000 €',
    ];

    public static function budgetLabel(Request $request): ?string
    {
        $query = $request->query();
        if (($query['ajax'] ?? null) === '1') {
            unset($query['ajax']);
        }
        $min = $query['pret_min'] ?? '';
        $max = $query['pret_max'] ?? '';

        if (!$request->routeIs('cars.index')
            || array_diff_key($query, ['pret_min' => true, 'pret_max' => true, 'page' => true])
            || !is_string($min) || !is_string($max)) {
            return null;
        }

        return self::BUDGETS[$min . ':' . $max] ?? null;
    }

    /** @return array{title: string, prefix: string, countLabel: string, detail: string} */
    public static function make(
        int $total,
        ?string $brand,
        ?string $model,
        ?string $county,
        ?string $locality,
        ?string $budget,
        string $sellerType,
    ): array {
        $car = Str::squish($brand . ' ' . $model);
        $county = Str::squish((string) $county);
        $locality = DealerLocation::localityName($locality, $county);
        $place = $locality ?: $county;
        $title = ($car ?: 'Mașini') . ' de vânzare';
        if ($place !== '') {
            $title .= ' în ' . $place;
        } elseif ($budget) {
            $title .= ' ' . $budget;
        }

        $carDetail = $car !== '' ? "cu $car " : '';
        if ($total === 0) {
            return [
                'title' => $title,
                'prefix' => 'Nu am găsit',
                'countLabel' => 'niciun anunț auto',
                'detail' => $carDetail . 'pentru filtrele selectate.',
            ];
        }

        $area = match (true) {
            $locality !== '' => DealerLocation::label($locality, $county),
            $county === 'București' => $county,
            $county !== '' => 'județul ' . $county,
            default => 'România',
        };
        if ($total === 1) {
            return [
                'title' => $title,
                'prefix' => 'Am găsit',
                'countLabel' => '1 anunț auto',
                'detail' => $carDetail . "din $area.",
            ];
        }

        $sellers = match ($sellerType) {
            'individual' => 'proprietari',
            'dealer' => 'parcuri auto',
            default => 'proprietari și parcuri auto',
        };
        $remainder = $total % 100;
        $unit = $remainder >= 20 || $remainder === 0 ? 'de anunțuri' : 'anunțuri';
        $subject = $car ?: 'mașini';

        return [
            'title' => $title,
            'prefix' => 'Am găsit',
            'countLabel' => number_format($total, 0, ',', '.') . " $unit auto",
            'detail' => "cu $subject second hand și noi de la $sellers din $area.",
        ];
    }
}
