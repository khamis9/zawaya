<?php

namespace Database\Seeders\Support;

use App\Enums\ProductCategory;
use GdImage;
use RuntimeException;

/**
 * Draws simple placeholder product photos with GD (no downloads): a warm wall,
 * a floor, and a furniture silhouette for the category in the given colour.
 */
class DemoPhotos
{
    private const int WIDTH = 1600;

    private const int HEIGHT = 1200;

    /**
     * Wall tones, picked by variant.
     *
     * @var list<array{int, int, int}>
     */
    private const array WALLS = [
        [244, 237, 226], [236, 228, 214], [233, 236, 228], [242, 232, 225], [238, 233, 222], [229, 233, 236],
    ];

    /**
     * Write a JPEG to a temporary file and return its path.
     *
     * @param  array{int, int, int}  $color  the furniture colour
     */
    public static function make(ProductCategory $category, array $color, int $variant = 0): string
    {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);

        if ($image === false) {
            throw new RuntimeException('GD could not create an image.');
        }

        $wall = self::WALLS[$variant % count(self::WALLS)];
        imagefilledrectangle($image, 0, 0, self::WIDTH, self::HEIGHT, self::color($image, $wall));
        imagefilledrectangle($image, 0, 880, self::WIDTH, self::HEIGHT, self::color($image, self::shade($wall, -28)));
        imagefilledrectangle($image, 0, 872, self::WIDTH, 880, self::color($image, self::shade($wall, -45)));

        $main = self::color($image, $color);
        $dark = self::color($image, self::shade($color, -40));
        $light = self::color($image, self::shade($color, 30));
        $wood = self::color($image, [120, 84, 52]);

        match ($category) {
            ProductCategory::LivingRooms => self::sofa($image, $main, $dark, $light, $wood),
            ProductCategory::Bedrooms => self::bed($image, $main, $dark, $light, $wood),
            ProductCategory::DiningRooms => self::dining($image, $main, $dark, $wood),
            ProductCategory::Kitchens => self::kitchen($image, $main, $dark, $light),
            ProductCategory::Tables => self::coffeeTable($image, $main, $dark, $wood),
            ProductCategory::Curtains => self::curtains($image, $main, $dark, $light, $wall),
            ProductCategory::Other => self::console($image, $main, $dark, $wood),
        };

        $path = tempnam(sys_get_temp_dir(), 'zawaya-demo-').'.jpg';
        imagejpeg($image, $path, 86);

        return $path;
    }

    private static function sofa(GdImage $image, int $main, int $dark, int $light, int $wood): void
    {
        self::roundedRect($image, 330, 430, 1270, 700, 60, $dark);   // backrest
        self::roundedRect($image, 280, 600, 1320, 820, 50, $main);   // seat base
        self::roundedRect($image, 250, 520, 400, 820, 60, $dark);    // arm
        self::roundedRect($image, 1200, 520, 1350, 820, 60, $dark);  // arm
        self::roundedRect($image, 420, 560, 790, 680, 40, $light);   // cushion
        self::roundedRect($image, 810, 560, 1180, 680, 40, $light);  // cushion
        imagefilledrectangle($image, 320, 820, 345, 880, $wood);
        imagefilledrectangle($image, 1255, 820, 1280, 880, $wood);
    }

    private static function bed(GdImage $image, int $main, int $dark, int $light, int $wood): void
    {
        self::roundedRect($image, 420, 300, 1180, 700, 40, $dark);   // headboard
        self::roundedRect($image, 380, 620, 1220, 830, 30, $main);   // base
        self::roundedRect($image, 400, 560, 1200, 680, 30, $light);  // mattress
        self::roundedRect($image, 470, 500, 760, 600, 40, self::lighten($image, $light)); // pillow
        self::roundedRect($image, 840, 500, 1130, 600, 40, self::lighten($image, $light)); // pillow
        foreach ([[160, 340], [1260, 1440]] as [$left, $right]) {
            imagefilledrectangle($image, $left, 650, $right, 860, $wood);   // nightstand
            imagefilledrectangle($image, $left + 20, 740, $right - 20, 748, $dark);
        }
    }

    private static function dining(GdImage $image, int $main, int $dark, int $wood): void
    {
        imagefilledrectangle($image, 420, 560, 1180, 600, $wood);    // table top
        imagefilledrectangle($image, 460, 600, 490, 870, $wood);
        imagefilledrectangle($image, 1110, 600, 1140, 870, $wood);
        foreach ([260, 1210] as $x) {
            self::roundedRect($image, $x, 420, $x + 130, 640, 30, $main); // chair back
            imagefilledrectangle($image, $x, 640, $x + 130, 680, $dark);   // seat
            imagefilledrectangle($image, $x + 10, 680, $x + 25, 870, $dark);
            imagefilledrectangle($image, $x + 105, 680, $x + 120, 870, $dark);
        }
    }

    private static function kitchen(GdImage $image, int $main, int $dark, int $light): void
    {
        imagefilledrectangle($image, 200, 560, 1400, 860, $main);    // base cabinets
        imagefilledrectangle($image, 190, 535, 1410, 565, $dark);    // counter
        imagefilledrectangle($image, 200, 170, 1400, 400, $light);   // wall cabinets
        for ($x = 200; $x < 1400; $x += 300) {
            imageline($image, $x, 560, $x, 860, $dark);
            imageline($image, $x, 170, $x, 400, $dark);
            imagefilledrectangle($image, $x + 130, 600, $x + 170, 610, $dark); // handle
        }
    }

    private static function coffeeTable(GdImage $image, int $main, int $dark, int $wood): void
    {
        imagefilledellipse($image, 800, 640, 760, 150, $wood);       // top
        imagefilledellipse($image, 800, 625, 740, 130, $main);
        imagefilledrectangle($image, 560, 650, 590, 860, $dark);
        imagefilledrectangle($image, 1010, 650, 1040, 860, $dark);
        imagefilledellipse($image, 300, 700, 260, 70, $main);        // side table
        imagefilledrectangle($image, 290, 705, 310, 860, $dark);
    }

    /**
     * @param  array{int, int, int}  $wall
     */
    private static function curtains(GdImage $image, int $main, int $dark, int $light, array $wall): void
    {
        imagefilledrectangle($image, 480, 160, 1120, 800, self::color($image, [214, 228, 236])); // window
        imagefilledrectangle($image, 795, 160, 805, 800, self::color($image, self::shade($wall, -20)));
        imagefilledrectangle($image, 360, 120, 1240, 140, $dark);    // rail
        foreach ([[360, 560], [1040, 1240]] as [$left, $right]) {
            imagefilledpolygon($image, [$left, 140, $right, 140, $right + 30, 870, $left - 30, 870], $main);
            for ($x = $left + 40; $x < $right; $x += 50) {
                imageline($image, $x, 150, $x + 10, 860, $light);
            }
        }
    }

    private static function console(GdImage $image, int $main, int $dark, int $wood): void
    {
        imagefilledellipse($image, 800, 400, 420, 460, $dark);       // mirror frame
        imagefilledellipse($image, 800, 400, 380, 420, self::color($image, [222, 230, 233]));
        imagefilledrectangle($image, 480, 680, 1120, 720, $wood);    // console top
        imagefilledrectangle($image, 510, 720, 540, 870, $main);
        imagefilledrectangle($image, 1060, 720, 1090, 870, $main);
    }

    private static function roundedRect(GdImage $image, int $x1, int $y1, int $x2, int $y2, int $radius, int $color): void
    {
        imagefilledrectangle($image, $x1 + $radius, $y1, $x2 - $radius, $y2, $color);
        imagefilledrectangle($image, $x1, $y1 + $radius, $x2, $y2 - $radius, $color);
        foreach ([[$x1 + $radius, $y1 + $radius], [$x2 - $radius, $y1 + $radius], [$x1 + $radius, $y2 - $radius], [$x2 - $radius, $y2 - $radius]] as [$cx, $cy]) {
            imagefilledellipse($image, $cx, $cy, $radius * 2, $radius * 2, $color);
        }
    }

    /**
     * @param  array{int, int, int}  $rgb
     */
    private static function color(GdImage $image, array $rgb): int
    {
        return (int) imagecolorallocate($image, ...array_map(fn (int $value): int => max(0, min(255, $value)), $rgb));
    }

    private static function lighten(GdImage $image, int $color): int
    {
        $rgb = imagecolorsforindex($image, $color);

        return self::color($image, self::shade([$rgb['red'], $rgb['green'], $rgb['blue']], 25));
    }

    /**
     * @param  array{int, int, int}  $rgb
     * @return array{int, int, int}
     */
    private static function shade(array $rgb, int $amount): array
    {
        return [
            max(0, min(255, $rgb[0] + $amount)),
            max(0, min(255, $rgb[1] + $amount)),
            max(0, min(255, $rgb[2] + $amount)),
        ];
    }
}
