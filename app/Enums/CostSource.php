<?php

namespace App\Enums;

/**
 * Where a preform line's own cost came from.
 */
enum CostSource: string
{
    /** Filled from the catalog when the line was saved. */
    case Catalog = 'catalog';

    /** Filled afterwards from the catalog of that day, for lines older than costs. */
    case Estimated = 'estimated';

    /** Typed on the Profits page; saving the preform never changes it. */
    case Manual = 'manual';
}
