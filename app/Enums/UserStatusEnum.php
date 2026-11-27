<?php

namespace App\Enums;

enum UserStatusEnum: string
{
    case ACTIVE = 'active';
    case PENDING = 'pending';
    case INACTIVE = 'inactive';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return [
            self::ACTIVE->value,
            self::PENDING->value,
            self::INACTIVE->value,
        ];
    }

    public static function showUserStausClass(string $status): string
    {
        return match ($status) {
            self::ACTIVE->value => 'badge bg-green-lt',
            self::PENDING->value => 'badge bg-yellow-lt',
            self::INACTIVE->value => 'badge bg-orange-lt',
            default => 'badge bg-secondary-lt',
        };
    }
}
