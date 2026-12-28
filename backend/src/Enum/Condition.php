<?php

declare(strict_types=1);

namespace App\Enum;

enum Condition: string
{
    case New = 'new';
    case VeryGood = 'very_good';
    case Good = 'good';
    case Worn = 'worn';
    case Damaged = 'damaged';
}
