<?php

namespace App\Support;

use Illuminate\Support\Str;

final class VehicleSpecIcon
{
    public static function fuel(string $label): string
    {
        $fuel = mb_strtolower(trim($label));

        // A combined label such as "Benzină + electric" is still a hybrid.
        if (Str::contains($fuel, ['hibrid', 'hybrid', 'hev', 'plug-in', 'plug in'])
            || (str_contains($fuel, 'electric') && Str::contains($fuel, ['benzin', 'motorin', 'diesel', 'petrol']))) {
            return 'hybrid';
        }

        return str_contains($fuel, 'electric') || in_array($fuel, ['ev', 'bev'], true)
            ? 'electric'
            : 'fuel';
    }

    public static function gearbox(string $label): string
    {
        return Str::contains(mb_strtolower($label), ['automat', 'cvt', 'dsg']) ? 'automatic' : 'manual';
    }
}
