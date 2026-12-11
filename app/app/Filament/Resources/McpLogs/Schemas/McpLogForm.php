<?php

namespace App\Filament\Resources\McpLogs\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class McpLogForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('tool')
                    ->required(),
                Textarea::make('arguments')
                    ->columnSpanFull(),
                Toggle::make('ok')
                    ->required(),
                Textarea::make('message')
                    ->columnSpanFull(),
                TextInput::make('client'),
                TextInput::make('ip'),
            ]);
    }
}
