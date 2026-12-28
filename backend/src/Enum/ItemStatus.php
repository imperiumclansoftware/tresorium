<?php

declare(strict_types=1);

namespace App\Enum;

enum ItemStatus: string
{
    case Owned = 'owned';
    case Wished = 'wished';
}
