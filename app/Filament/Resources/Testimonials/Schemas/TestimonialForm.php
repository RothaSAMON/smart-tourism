<?php

namespace App\Filament\Resources\Testimonials\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class TestimonialForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('address')
                    ->placeholder('e.g. Phnom Penh, Cambodia')
                    ->maxLength(255),
                Select::make('rating')
                    ->label('Rate Star')
                    ->options([
                        5 => '5 Stars (★★★★★)',
                        4 => '4 Stars (★★★★☆)',
                        3 => '3 Stars (★★★☆☆)',
                        2 => '2 Stars (★★☆☆☆)',
                        1 => '1 Star (★☆☆☆☆)',
                    ])
                    ->default(5)
                    ->required(),
                Select::make('status')
                    ->options([
                        'active' => 'Active',
                        'inactive' => 'Inactive',
                    ])
                    ->default('active')
                    ->disabled(fn (): bool => ! Auth::user()?->canEditStatus())
                    ->dehydrated(fn (string $operation): bool => $operation === 'create' || (bool) Auth::user()?->canEditStatus())
                    ->required(),
                FileUpload::make('photo')
                    ->image()
                    ->avatar()
                    ->disk('public')
                    ->directory('testimonials')
                    ->visibility('public')
                    ->nullable()
                    ->columnSpanFull(),
                Textarea::make('description')
                    ->rows(4)
                    ->required()
                    ->columnSpanFull(),
            ]);
    }
}
