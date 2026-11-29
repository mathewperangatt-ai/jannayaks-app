<?php

namespace App\Filament\Resources\IntegrityIncidents\Pages;

use App\Filament\Resources\IntegrityIncidents\IntegrityIncidentResource;
use App\Models\User;
use App\Security\PublishedProfileAuthorizer;
use Filament\Resources\Pages\ManageRecords;

class ManageIntegrityIncidents extends ManageRecords
{
    protected static string $resource = IntegrityIncidentResource::class;

    protected function getHeaderActions(): array
    {
        return []; // Incidents are detected by the integrity monitor — never created manually.
    }

    public function mount(): void
    {
        // Record authenticated denial attempts on the actual list page (not
        // on navigation evaluation). Unauthenticated users are redirected to
        // login by the panel middleware and have no identity to record.
        $user = auth()->user();
        if ($user instanceof User
            && ! app(PublishedProfileAuthorizer::class)->authorizesIncidentManagement($user)) {
            app(PublishedProfileAuthorizer::class)->recordIncidentAccessDenied($user, 'integrity.incident_list');
        }

        parent::mount();
    }
}
