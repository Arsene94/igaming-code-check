<?php

namespace App\Enums;

enum ActivityType: string
{
    case CLEANING = 'cleaning';
    case DELIVERY = 'delivery';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }
}
