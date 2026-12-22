<?php

use App\Support\VehicleSpecIcon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Blade;

final class VehicleSpecIconTest extends TestCase
{
    public function test_fuel_and_transmission_labels_select_known_symbols(): void
    {
        foreach ([
            'Benzină' => 'fuel', 'Motorina' => 'fuel', 'GPL' => 'fuel', '-' => 'fuel',
            'Hibrid' => 'hybrid', 'Plug-in Hybrid' => 'hybrid', 'PHEV' => 'hybrid',
            'Benzină + Electric' => 'hybrid', 'Diesel Electric' => 'hybrid',
            'Electric' => 'electric', 'ELECTRICĂ' => 'electric', 'BEV' => 'electric',
        ] as $label => $expected) {
            $this->assertSame($expected, VehicleSpecIcon::fuel($label), $label);
        }

        foreach (['Manuală' => 'manual', 'Manuala' => 'manual', 'Automată' => 'automatic',
            'Automata' => 'automatic', 'CVT' => 'automatic', 'DSG' => 'automatic'] as $label => $expected) {
            $this->assertSame($expected, VehicleSpecIcon::gearbox($label), $label);
        }
    }

    public function test_card_fragments_reference_one_shared_sprite(): void
    {
        config(['session.driver' => 'array']);
        $service = new class extends Model {};
        $service->setRawAttributes(['id' => 1, 'title' => 'Test', 'public_url' => '/test']);
        $service->setRelation('combustibil', (object) ['nume' => 'Hibrid']);
        $service->setRelation('cutieViteze', (object) ['nume' => 'Automată']);

        $sprite = Blade::render(<<<'BLADE'
            @include('services.partials.vehicle-spec-sprite')
            @include('services.partials.vehicle-spec-sprite')
            BLADE);
        $this->assertSame(7, substr_count($sprite, '<symbol '));
        foreach (['year', 'km', 'fuel', 'hybrid', 'electric', 'manual', 'automatic'] as $icon) {
            $this->assertSame(1, substr_count($sprite, 'id="ia-'.$icon.'"'));
        }

        foreach (['home', 'horizontal'] as $variant) {
            $html = view("services.partials.service_cards_$variant", ['services' => [$service]])->render();
            $this->assertStringNotContainsString('<symbol', $html);
            foreach (['year', 'km', 'hybrid', 'automatic'] as $icon) {
                $this->assertStringContainsString('href="#ia-'.$icon.'"', $html);
            }
        }
    }
}
