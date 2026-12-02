<?php

namespace App\Support;

use App\Models\Customer;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * How values read on paper: Western digits in both languages, $1,250.00 and
 * dd/MM/yyyy, the same as <Money> and <DateDisplay> on screen.
 */
class PrintFormat
{
    /**
     * The most photos one area of a printed document shows.
     */
    public const int MAX_PHOTOS = 4;

    public static function money(?string $amount): string
    {
        $cents = Money::toCents($amount);
        $absolute = abs($cents);

        return sprintf('%s$%s.%02d', $cents < 0 ? '-' : '', number_format(intdiv($absolute, 100)), $absolute % 100);
    }

    public static function date(?CarbonInterface $date): string
    {
        return $date?->format('d/m/Y') ?? '';
    }

    /**
     * An ISO date from a snapshot ("2026-11-30") as 30/11/2026.
     */
    public static function isoDate(?string $date): string
    {
        return $date === null || $date === '' ? '' : CarbonImmutable::parse($date)->format('d/m/Y');
    }

    /**
     * The weekday of an ISO date in the print language ("Monday", "الاثنين").
     */
    public static function weekday(string $date): string
    {
        return CarbonImmutable::parse($date)->settings(['locale' => app()->getLocale()])->translatedFormat('l');
    }

    /**
     * Length and depth in centimetres: "280 × 95", or the one that is set.
     * Null when neither is. `withUnit` adds "cm" (in the current language).
     */
    public static function measurements(?int $length, ?int $depth, bool $withUnit = false): ?string
    {
        $values = array_filter([$length, $depth], fn (?int $value): bool => $value !== null && $value > 0);

        if ($values === []) {
            return null;
        }

        $text = implode(' × ', $values);

        return $withUnit ? $text.' '.__('print.cm') : $text;
    }

    /**
     * Area, street address and floor on one line.
     */
    public static function address(?Customer $customer): string
    {
        if ($customer === null) {
            return '';
        }

        $parts = array_filter([$customer->area->name, $customer->address]);

        if (filled($customer->floor)) {
            $parts[] = __('print.floor', ['floor' => $customer->floor]);
        }

        return implode(' - ', $parts);
    }

    /**
     * The photos to print, and how many didn't fit.
     *
     * @param  Collection<int, Media>  $media
     * @return array{urls: list<string>, more: int}
     */
    public static function photos(Collection $media): array
    {
        return [
            'urls' => array_values($media->take(self::MAX_PHOTOS)->map(
                fn (Media $photo): string => $photo->hasGeneratedConversion('thumb') ? $photo->getUrl('thumb') : $photo->getUrl(),
            )->all()),
            'more' => max(0, $media->count() - self::MAX_PHOTOS),
        ];
    }
}
