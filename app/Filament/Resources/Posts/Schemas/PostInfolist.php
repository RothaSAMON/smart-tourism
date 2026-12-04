<?php

namespace App\Filament\Resources\Posts\Schemas;

use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class PostInfolist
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
                TextEntry::make('user.name')
                    ->label('Author'),
                TextEntry::make('status')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'active' => 'success',
                        'hidden' => 'danger',
                        default => 'gray',
                    }),
                TextEntry::make('province.name')
                    ->label('Province')
                    ->placeholder('-'),
                TextEntry::make('attraction.name')
                    ->label('Attraction')
                    ->placeholder('-'),
                TextEntry::make('caption')
                    ->columnSpanFull(),
                TextEntry::make('hashtags')
                    ->badge()
                    ->placeholder('No hashtags')
                    ->columnSpanFull(),
                RepeatableEntry::make('comments')
                    ->label('Comments')
                    ->schema([
                        TextEntry::make('user.name')
                            ->label('User'),
                        TextEntry::make('body')
                            ->label('Comment'),
                        TextEntry::make('created_at')
                            ->label('Posted')
                            ->since(),
                    ])
                    ->columns(3)
                    ->placeholder('No comments yet')
                    ->columnSpanFull(),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
            ]);
    }
}
