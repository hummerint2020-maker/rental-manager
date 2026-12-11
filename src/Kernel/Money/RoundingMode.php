<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Money;

enum RoundingMode: string
{
    case HalfUp = 'half_up';
    case HalfEven = 'half_even';
}
