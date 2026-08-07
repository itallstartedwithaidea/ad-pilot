<?php

namespace App\Filament\Resources\AIReportResource\Pages;

use App\Filament\Resources\AIReportResource;
use Filament\Resources\Pages\ListRecords;

class ListAIReports extends ListRecords
{
    protected static string $resource = AIReportResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
