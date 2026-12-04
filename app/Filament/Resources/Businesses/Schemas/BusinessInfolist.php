<?php

namespace App\Filament\Resources\Businesses\Schemas;

use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class BusinessInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                ImageEntry::make('images')
                    ->disk('public')
                    ->getStateUsing(fn ($record): array => array_map(
                        fn (string $path): string => str_starts_with($path, 'images/') ? asset($path) : $path,
                        is_array($record->images) ? $record->images : []
                    ))
                    ->columnSpanFull(),
                TextEntry::make('name'),
                TextEntry::make('user.name')
                    ->label('Owner'),
                TextEntry::make('province.name')
                    ->label('Province')
                    ->placeholder('-'),
                TextEntry::make('category'),
                TextEntry::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'pending' => 'warning',
                        'inactive' => 'danger',
                        default => 'gray',
                    }),
                TextEntry::make('address')
                    ->columnSpanFull(),
                TextEntry::make('latitude')
                    ->placeholder('-'),
                TextEntry::make('longitude')
                    ->placeholder('-'),
                TextEntry::make('phone'),
                TextEntry::make('website')
                    ->url(fn (?string $state): ?string => $state, shouldOpenInNewTab: true),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
            ]);
    }
}
