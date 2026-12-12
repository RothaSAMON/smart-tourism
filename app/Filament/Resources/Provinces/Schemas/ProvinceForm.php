<?php

namespace App\Filament\Resources\Provinces\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class ProvinceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('khmer_name')
                    ->label('Khmer Name')
                    ->placeholder('e.g. សៀមរាប')
                    ->maxLength(255),
                TextInput::make('capital')
                    ->label('Capital City')
                    ->placeholder('e.g. Siem Reap')
                    ->maxLength(255),
                Select::make('status')
                    ->options([
                        'active' => 'Active',
                        'inactive' => 'Inactive',
                    ])
                    ->default('active')
                    ->disabled(fn (): bool => ! Auth::user()?->canEditStatus())
                    ->dehydrated(fn (string $operation): bool => $operation === 'create' || (bool) Auth::user()?->canEditStatus())
                    ->required(),
                FileUpload::make('image')
                    ->image()
                    ->disk('public')
                    ->directory('provinces')
                    ->nullable()
                    ->columnSpanFull(),
                Textarea::make('description')
                    ->rows(4)
                    ->nullable()
                    ->columnSpanFull(),
            ]);
    }
}
