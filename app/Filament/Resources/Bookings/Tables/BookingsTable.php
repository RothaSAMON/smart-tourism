<?php

namespace App\Filament\Resources\Bookings\Tables;

use App\Models\Booking;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class BookingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->label('Customer')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('contact_phone')
                    ->label('Phone')
                    ->state(fn (Booking $record): string => $record->contact_phone ?? $record->user?->phone ?? '-')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('business.name')
                    ->label('Business')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('booking_date')
                    ->date()
                    ->sortable(),
                TextColumn::make('people')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('total_price')
                    ->money('USD')
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'confirmed' => 'success',
                        'pending' => 'warning',
                        'cancelled' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'confirmed' => 'Confirmed',
                        'cancelled' => 'Cancelled',
                    ]),
                SelectFilter::make('business')
                    ->relationship('business', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                Action::make('confirm')
                    ->label('Confirm')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(function (Booking $record): bool {
                        $user = Auth::user();

                        if (! $user || $record->status !== 'pending') {
                            return false;
                        }

                        return $user->isDeveloperRole()
                            || $user->isAdminRole()
                            || $record->business?->user_id === $user->id;
                    })
                    ->schema([
                        TextInput::make('total_price')
                            ->label('Agreed Price (USD)')
                            ->numeric()
                            ->prefix('$')
                            ->minValue(0)
                            ->default(fn (Booking $record): float => (float) $record->total_price),
                        Textarea::make('owner_notes')
                            ->label('Confirmation Notes')
                            ->rows(3),
                    ])
                    ->action(function (array $data, Booking $record): void {
                        $record->update([
                            'status' => 'confirmed',
                            'total_price' => $data['total_price'] ?? $record->total_price,
                            'owner_notes' => $data['owner_notes'] ?? $record->owner_notes,
                            'confirmed_at' => now(),
                            'cancelled_at' => null,
                        ]);

                        Notification::make()
                            ->title('Booking confirmed')
                            ->success()
                            ->send();
                    }),
                Action::make('cancel')
                    ->label('Cancel')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Booking $record): bool => $record->status !== 'cancelled')
                    ->action(function (Booking $record): void {
                        $record->update([
                            'status' => 'cancelled',
                            'cancelled_at' => now(),
                        ]);

                        Notification::make()
                            ->title('Booking cancelled')
                            ->warning()
                            ->send();
                    }),
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
