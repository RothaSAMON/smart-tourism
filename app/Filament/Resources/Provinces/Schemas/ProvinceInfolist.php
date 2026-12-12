<?php

namespace App\Filament\Resources\Provinces\Schemas;

use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class ProvinceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                ImageEntry::make('image')
                    ->disk('public')
                    ->getStateUsing(fn ($record): ?string => $record->image && str_starts_with($record->image, 'images/')
                        ? asset($record->image)
                        : $record->image)
                    ->columnSpanFull(),
                TextEntry::make('name'),
                TextEntry::make('khmer_name')
                    ->label('Khmer Name')
                    ->placeholder('-'),
                TextEntry::make('capital')
                    ->label('Capital City')
                    ->placeholder('-'),
                TextEntry::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'inactive' => 'danger',
                        default => 'gray',
                    }),
                TextEntry::make('description')
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
            ]);
    }
}
