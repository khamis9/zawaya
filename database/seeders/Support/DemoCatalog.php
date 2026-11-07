<?php

namespace Database\Seeders\Support;

use App\Enums\LivingRoomSize;
use App\Enums\ProductCategory;

/**
 * Sample catalog for DemoSeeder: ~25 models in USD, some sold as a set only,
 * some by piece only, some both, and what stands on the showroom floor.
 */
final class DemoCatalog
{
    private const array SIZES = [LivingRoomSize::Large, LivingRoomSize::Medium, LivingRoomSize::Small, LivingRoomSize::Pouf, LivingRoomSize::ChaiseLongue];

    private const array LIVING_EN = ['3-seater sofa', '2-seater sofa', 'Armchair', 'Pouf', 'Chaise longue'];

    private const array LIVING_AR = ['كنبة كبيرة', 'كنبة وسط', 'كنبة صغيرة', 'بوف', 'شيزلونغ'];

    /**
     * @return list<array{name: string, category: ProductCategory, set: int|null, pieces: list<array{name: string, size: LivingRoomSize|null, retail: int}>, color: array{int, int, int}, description?: string, inactive?: bool}>
     */
    public static function models(): array
    {
        return [
            self::livingRoom('Milano', 3900, [1350, 1050, 650, 220, 950], [126, 141, 112], 'Linen-look fabric on a solid beech frame.'),
            self::livingRoom('Verona', 4600, [1600, 1250, 780, 260, 1100], [176, 126, 84]),
            self::livingRoom('ياسمين', 3200, [1100, 880, 540, 190, 820], [190, 170, 150], 'قماش مخمل ناعم، إطار خشب زان.', arabic: true),
            self::livingRoom('Capri', null, [1200, 950, 600, 200, 900], [96, 110, 128], 'Sold by piece: customers compose their own corner.'),
            self::livingRoom('Byblos', 5200, [1800, 1400, 850, 280, 1200], [140, 96, 80]),
            self::livingRoom('ليالي', 2900, [990, 790, 490, 170, 760], [88, 88, 90], arabic: true, inactive: true),

            self::pieces('Cedar Royal', ProductCategory::Bedrooms, 5400, ['Bed' => 1800, 'Wardrobe' => 2400, 'Commode' => 800, 'Mirror' => 280, 'Nightstand' => 240], [120, 86, 60]),
            self::pieces('Nordic', ProductCategory::Bedrooms, 3800, ['Bed' => 1300, 'Wardrobe' => 1700, 'Commode' => 560, 'Mirror' => 190, 'Nightstand' => 170], [196, 164, 122]),
            self::pieces('غرفة لؤلؤة', ProductCategory::Bedrooms, 4500, ['سرير' => 1500, 'خزانة' => 2000, 'كومود' => 700, 'مرآة' => 250, 'طاولة سرير' => 210], [214, 206, 192]),
            self::pieces('Siena', ProductCategory::Bedrooms, 4200, [], [150, 120, 100], 'Sold as a complete room only.'),
            self::pieces('Kids Bloom', ProductCategory::Bedrooms, null, ['Single bed' => 650, 'Wardrobe' => 900, 'Desk' => 380, 'Nightstand' => 150], [170, 190, 200]),

            self::pieces('Damask', ProductCategory::DiningRooms, 3600, ['Table' => 1500, 'Chair' => 210, 'Buffet' => 1300], [92, 64, 48], 'The set is a table for six, six chairs and the buffet.'),
            self::pieces('Oak Harvest', ProductCategory::DiningRooms, null, ['Table' => 1100, 'Chair' => 160, 'Bench' => 380], [180, 140, 96]),
            self::pieces('مائدة الأرز', ProductCategory::DiningRooms, 4200, ['طاولة' => 1800, 'كرسي' => 240, 'بوفيه' => 1400], [110, 80, 60]),
            self::pieces('Marble Luxe', ProductCategory::DiningRooms, 5800, [], [210, 205, 198]),

            self::pieces('Linea', ProductCategory::Kitchens, 6500, [], [236, 234, 228], 'Price for a standard 3.6 m kitchen; measured on site.'),
            self::pieces('مطبخ ريفي', ProductCategory::Kitchens, 7200, [], [150, 160, 130]),
            self::pieces('Urban Matte', ProductCategory::Kitchens, 8400, [], [70, 74, 78]),

            self::pieces('Orbit', ProductCategory::Tables, null, ['Coffee table' => 420, 'Side table' => 180], [60, 52, 46]),
            self::pieces('Nesting trio', ProductCategory::Tables, 360, [], [168, 128, 88]),
            self::pieces('Walnut console', ProductCategory::Tables, 520, [], [104, 72, 50]),
            self::pieces('طاولة وسط زجاج', ProductCategory::Tables, 390, [], [190, 196, 198]),

            self::pieces('Linen Sheer', ProductCategory::Curtains, 450, [], [232, 226, 214], 'Price per standard window, up to 3 m wide.'),
            self::pieces('Velvet Blackout', ProductCategory::Curtains, 680, [], [102, 60, 70]),

            self::pieces('Arched Mirror', ProductCategory::Other, 320, [], [184, 150, 90]),
        ];
    }

    /**
     * What stands on the showroom floor: model name, what is displayed (null
     * for the full set, or piece name => quantity), colour, status, days ago,
     * and the colour of its own photo (null: the model photo is shown).
     *
     * @return list<array{model: string, pieces: array<string, int>|null, color: string, status: string, days: int, changed?: int, photo: array{int, int, int}|null, notes?: string}>
     */
    public static function displayItems(): array
    {
        return [
            ['model' => 'Milano', 'pieces' => null, 'color' => 'Sage green', 'status' => 'on_display', 'days' => 40, 'photo' => [118, 136, 104]],
            ['model' => 'Verona', 'pieces' => ['3-seater sofa' => 1, 'Armchair' => 2], 'color' => 'Caramel', 'status' => 'on_display', 'days' => 25, 'photo' => [184, 132, 86]],
            ['model' => 'Cedar Royal', 'pieces' => null, 'color' => 'Walnut', 'status' => 'on_display', 'days' => 90, 'photo' => null],
            ['model' => 'Nordic', 'pieces' => ['Bed' => 1, 'Nightstand' => 2], 'color' => 'Light oak', 'status' => 'on_display', 'days' => 14, 'photo' => null],
            ['model' => 'Damask', 'pieces' => null, 'color' => 'Dark walnut', 'status' => 'on_display', 'days' => 60, 'photo' => [80, 56, 42], 'notes' => 'Six chairs on the floor.'],
            ['model' => 'Linea', 'pieces' => null, 'color' => 'Matte white', 'status' => 'on_display', 'days' => 120, 'photo' => null],
            ['model' => 'Orbit', 'pieces' => ['Coffee table' => 1, 'Side table' => 2], 'color' => 'Walnut and black', 'status' => 'on_display', 'days' => 7, 'photo' => null],
            ['model' => 'Byblos', 'pieces' => null, 'color' => 'Terracotta', 'status' => 'sold', 'days' => 70, 'changed' => 3, 'photo' => [150, 92, 72]],
            ['model' => 'ياسمين', 'pieces' => null, 'color' => 'بيج', 'status' => 'sold', 'days' => 50, 'changed' => 12, 'photo' => null],
            ['model' => 'Arched Mirror', 'pieces' => null, 'color' => 'Brass', 'status' => 'removed', 'days' => 80, 'changed' => 20, 'photo' => null, 'notes' => 'Frame scratched; back to the warehouse.'],
        ];
    }

    /**
     * @param  list<int>  $prices  large, medium, small, pouf, chaise longue
     * @param  array{int, int, int}  $color
     * @return array{name: string, category: ProductCategory, set: int|null, pieces: list<array{name: string, size: LivingRoomSize|null, retail: int}>, color: array{int, int, int}, description?: string, inactive?: bool}
     */
    private static function livingRoom(string $name, ?int $set, array $prices, array $color, ?string $description = null, bool $arabic = false, bool $inactive = false): array
    {
        $names = $arabic ? self::LIVING_AR : self::LIVING_EN;
        $pieces = [];

        foreach (self::SIZES as $index => $size) {
            $pieces[] = ['name' => $names[$index], 'size' => $size, 'retail' => $prices[$index]];
        }

        return array_filter([
            'name' => $name,
            'category' => ProductCategory::LivingRooms,
            'set' => $set,
            'pieces' => $pieces,
            'color' => $color,
            'description' => $description,
            'inactive' => $inactive,
        ], fn (mixed $value): bool => $value !== null) + ['set' => null];
    }

    /**
     * @param  array<string, int>  $pieces  name => retail price
     * @param  array{int, int, int}  $color
     * @return array{name: string, category: ProductCategory, set: int|null, pieces: list<array{name: string, size: LivingRoomSize|null, retail: int}>, color: array{int, int, int}, description?: string, inactive?: bool}
     */
    private static function pieces(string $name, ProductCategory $category, ?int $set, array $pieces, array $color, ?string $description = null): array
    {
        $list = [];

        foreach ($pieces as $pieceName => $retail) {
            $list[] = ['name' => (string) $pieceName, 'size' => null, 'retail' => $retail];
        }

        return array_filter([
            'name' => $name,
            'category' => $category,
            'set' => $set,
            'pieces' => $list,
            'color' => $color,
            'description' => $description,
        ], fn (mixed $value): bool => $value !== null) + ['set' => null];
    }
}
