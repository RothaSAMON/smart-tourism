<?php

namespace App\Filament\Resources\Testimonials\Schemas;

use App\Models\Testimonial;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class TestimonialInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                ImageEntry::make('photo')
                    ->disk('public')
                    ->circular()
                    ->getStateUsing(fn (Testimonial $record): ?string => $record->photo && str_starts_with($record->photo, 'images/')
                        ? asset($record->photo)
                        : $record->photo),
                TextEntry::make('name'),
                TextEntry::make('address')
                    ->placeholder('-'),
                TextEntry::make('rating')
                    ->label('Rate Star')
                    ->formatStateUsing(fn (int $state): string => str_repeat('★', $state).str_repeat('☆', max(0, 5 - $state))." ({$state}/5)"),
                TextEntry::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'inactive' => 'danger',
                        default => 'gray',
                    }),
                TextEntry::make('description')
                    ->columnSpanFull(),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
            ]);
    }
}
