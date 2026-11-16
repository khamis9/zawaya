<?php

namespace App\Concerns;

use App\Support\Phone;
use App\Support\SearchText;
use Illuminate\Database\Eloquent\Builder;

/**
 * Search a model by its normalized `search_name` and its normalized phone columns.
 *
 * "03 123 456", "03123456", "3123456" and "+961 3 123 456" all find the same record,
 * Arabic letter variants (أحمد / احمد) match each other, and so do Arabic and Western digits.
 * The words of a name can come in any order.
 */
trait SearchesByNameAndPhone
{
    /**
     * The phone columns searched by digits.
     *
     * @return list<string>
     */
    protected function searchablePhoneColumns(): array
    {
        return ['phone', 'phone_secondary'];
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $text = SearchText::normalize($term);

        if ($text === '') {
            return;
        }

        $term = SearchText::asciiDigits($term);
        $digits = (string) preg_replace('/\D+/u', '', $term);
        $phones = array_values(array_unique(array_filter([
            strlen($digits) >= 3 ? $digits : null,
            strlen($digits) >= 7 ? Phone::normalize($term) : null,
        ])));

        // Every word must appear, in any order: "haddad rami" finds "Rami Haddad".
        $words = SearchText::words($term);

        $query->where(function (Builder $query) use ($words, $phones): void {
            $query->where(function (Builder $name) use ($words): void {
                foreach ($words as $word) {
                    $name->where($this->qualifyColumn('search_name'), 'like', '%'.SearchText::escapeLike($word).'%');
                }
            });

            foreach ($phones as $phone) {
                foreach ($this->searchablePhoneColumns() as $column) {
                    $query->orWhere($this->qualifyColumn($column), 'like', '%'.SearchText::escapeLike(ltrim($phone, '+')).'%');
                }
            }
        });
    }
}
