<?php

namespace App\Enums;

use App\Models\Attraction;
use App\Models\Business;
use App\Models\Event;

enum FavoriteTypeEnum: string
{
    case ATTRACTION = 'attraction';
    case BUSINESS = 'business';
    case EVENT = 'event';

    /**
     * Get the Eloquent model class for this favorite type.
     *
     * @return class-string<Attraction|Business|Event>
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::ATTRACTION => Attraction::class,
            self::BUSINESS => Business::class,
            self::EVENT => Event::class,
        };
    }

    /**
     * Get the database table name for this favorite type.
     */
    public function tableName(): string
    {
        return match ($this) {
            self::ATTRACTION => 'attractions',
            self::BUSINESS => 'businesses',
            self::EVENT => 'events',
        };
    }

    /**
     * Resolve a favorite type from an Eloquent model class name.
     */
    public static function fromModelClass(string $modelClass): ?self
    {
        return match ($modelClass) {
            Attraction::class => self::ATTRACTION,
            Business::class => self::BUSINESS,
            Event::class => self::EVENT,
            default => null,
        };
    }

    /**
     * Get all allowed API type values.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
