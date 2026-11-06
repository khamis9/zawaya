<?php

namespace App\Concerns;

use App\Support\Phone;
use App\Support\SearchText;
use Illuminate\Database\Eloquent\Builder;

/**
 * Search a model by its normalized `search_name` and its normalized phone columns.
 *
 * "03 123 456", "03123456", "3123456" and "+961 3 123 456" all find the same record,
 * and Arabic letter variants (أحمد / احمد) match each other.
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

        $digits = (string) preg_replace('/\D+/', '', (string) $term);
        $phones = array_values(array_unique(array_filter([
            strlen($digits) >= 3 ? $digits : null,
            strlen($digits) >= 7 ? Phone::normalize($term) : null,
        ])));

        $query->where(function (Builder $query) use ($text, $phones): void {
            $query->where($this->qualifyColumn('search_name'), 'like', '%'.SearchText::escapeLike($text).'%');

            foreach ($phones as $phone) {
                foreach ($this->searchablePhoneColumns() as $column) {
                    $query->orWhere($this->qualifyColumn($column), 'like', '%'.SearchText::escapeLike(ltrim($phone, '+')).'%');
                }
            }
        });
    }
}
