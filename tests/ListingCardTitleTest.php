<?php

use App\Support\ListingCardTitle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ListingCardTitleTest extends TestCase
{
    #[DataProvider('titles')]
    public function test_card_title_formatting(string $title, string $expected): void
    {
        $this->assertSame($expected, ListingCardTitle::format($title));
    }

    public static function titles(): array
    {
        return [
            ['Vw Sharan/2.0tdi/Automat/Xenon/Navi', 'Vw Sharan 2.0tdi Automat Xenon Navi'],
            ['BMW 320d\\Automat\\Piele', 'BMW 320d Automat Piele'],
            ['Audi A4|S-line|Quattro', 'Audi A4 S-line Quattro'],
            ['Ford Focus///Diesel || Automat***Încălzire', 'Ford Focus Diesel Automat Încălzire'],
            ['Dacia /Logan|  1.5', 'Dacia Logan 1.5'],
            ['Mercedes-Benz C-Class 2.0 / AMG | 4MATIC', 'Mercedes-Benz C-Class 2.0 / AMG | 4MATIC'],
            ['Nissan X-Trail 4*4', 'Nissan X-Trail 4*4'],
            ['///', '///'],
        ];
    }
}
