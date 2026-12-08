<?php

namespace App\Filament\Resources\Bookings\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class BookingInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('user.name')
                    ->label('Customer'),
                TextEntry::make('contact_name')
                    ->label('Contact Name')
                    ->placeholder('-'),
                TextEntry::make('contact_phone')
                    ->label('Contact Phone')
                    ->copyable()
                    ->placeholder('-'),
                TextEntry::make('contact_email')
                    ->label('Contact Email')
                    ->copyable()
                    ->placeholder('-'),
                TextEntry::make('business.name')
                    ->label('Business'),
                TextEntry::make('booking_date')
                    ->date(),
                TextEntry::make('people'),
                TextEntry::make('total_price')
                    ->money('USD'),
                TextEntry::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'confirmed' => 'success',
                        'pending' => 'warning',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),
                TextEntry::make('notes')
                    ->label('Customer Notes')
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('owner_notes')
                    ->label('Business Owner Notes')
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('confirmed_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('cancelled_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
            ]);
    }
}
