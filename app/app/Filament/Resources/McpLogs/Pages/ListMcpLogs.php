<?php

namespace App\Filament\Resources\McpLogs\Pages;

use App\Filament\Resources\McpLogs\McpLogResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMcpLogs extends ListRecords
{
    protected static string $resource = McpLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            
        ];
    }
}
