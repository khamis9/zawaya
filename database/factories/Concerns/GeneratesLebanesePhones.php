<?php

namespace Database\Factories\Concerns;

trait GeneratesLebanesePhones
{
    /**
     * A random Lebanese mobile number in stored form (e.g. "71123456").
     */
    protected function lebaneseMobile(): string
    {
        return fake()->randomElement(['03', '70', '71', '76', '78', '79', '81']).fake()->numerify('######');
    }
}
