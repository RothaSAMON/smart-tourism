<?php

namespace App\Filament\Resources\Posts\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class PostForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('user_id')
                    ->relationship('user', 'name')
                    ->label('Author')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('status')
                    ->options([
                        'active' => 'Active',
                        'hidden' => 'Hidden',
                    ])
                    ->default('active')
                    ->disabled(fn (): bool => ! Auth::user()?->canEditStatus())
                    ->dehydrated(fn (string $operation): bool => $operation === 'create' || (bool) Auth::user()?->canEditStatus())
                    ->required(),
                Select::make('province_id')
                    ->relationship('province', 'name')
                    ->label('Province')
                    ->searchable()
                    ->preload()
                    ->nullable(),
                Select::make('attraction_id')
                    ->relationship('attraction', 'name')
                    ->label('Attraction')
                    ->searchable()
                    ->preload()
                    ->nullable(),
                Textarea::make('caption')
                    ->rows(4)
                    ->required()
                    ->columnSpanFull(),
                TagsInput::make('hashtags')
                    ->placeholder('Add hashtag (e.g. AngkorWat)')
                    ->columnSpanFull(),
                FileUpload::make('images')
                    ->image()
                    ->multiple()
                    ->reorderable()
                    ->disk('public')
                    ->directory('posts')
                    ->maxFiles(10)
                    ->columnSpanFull(),
            ]);
    }
}
