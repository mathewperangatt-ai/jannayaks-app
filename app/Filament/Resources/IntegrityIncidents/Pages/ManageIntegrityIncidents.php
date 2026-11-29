<?php

namespace App\Filament\Resources\IntegrityIncidents\Pages;

use App\Filament\Resources\IntegrityIncidents\IntegrityIncidentResource;
use Filament\Resources\Pages\ManageRecords;

class ManageIntegrityIncidents extends ManageRecords
{
    protected static string $resource = IntegrityIncidentResource::class;

    protected function getHeaderActions(): array
    {
        return []; // Incidents are detected by the integrity monitor — never created manually.
    }
}
