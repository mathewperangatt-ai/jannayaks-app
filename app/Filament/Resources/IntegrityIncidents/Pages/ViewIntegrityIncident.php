<?php

namespace App\Filament\Resources\IntegrityIncidents\Pages;

use App\Filament\Resources\IntegrityIncidents\IntegrityIncidentResource;
use App\Models\IntegrityIncident;
use App\Models\User;
use App\Security\PublishedProfileAuthorizer;
use App\Services\IntegrityIncidentResolutionService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

class ViewIntegrityIncident extends ViewRecord
{
    protected static string $resource = IntegrityIncidentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->incidentResolveAction(),
        ];
    }

    public function mount(int|string $record): void
    {
        // Record authenticated denial attempts on the actual detail page.
        $user = auth()->user();
        if ($user instanceof User
            && ! app(PublishedProfileAuthorizer::class)->authorizesIncidentManagement($user)) {
            app(PublishedProfileAuthorizer::class)->recordIncidentAccessDenied($user, 'integrity.incident_view');
        }

        parent::mount($record);
    }

    /**
     * The review decision. Delegates entirely to
     * IntegrityIncidentResolutionService (authorisation, note requirements,
     * transaction, audit trail) — evidence is preserved and nothing else
     * changes: no visibility restoration, no publication, no baseline work.
     */
    protected function incidentResolveAction(): Action
    {
        return Action::make('resolveIncident')
            ->label('Resolve incident')
            ->color('success')
            ->icon('heroicon-o-check-badge')
            ->requiresConfirmation()
            ->modalHeading('Resolve integrity incident')
            ->modalDescription(
                'Resolution records your review decision. It does NOT restore profile visibility, publish anything, or alter the evidence. '
                .'Visibility restoration remains a separate decision through the authorised restoration workflow.',
            )
            ->visible(fn (?Model $record): bool => $record instanceof IntegrityIncident
                && $record->status === IntegrityIncident::STATUS_OPEN
                && auth()->user()?->isSecurityAdmin() === true)
            ->form([
                Textarea::make('resolution_note')
                    ->label('Resolution note — describe the review and decision')
                    ->required()
                    ->minLength(10)
                    ->maxLength(2000)
                    ->rows(4)
                    ->columnSpanFull(),
                Toggle::make('confirm_reviewed')
                    ->label('I confirm I have examined the before/after evidence and made this decision deliberately.')
                    ->required(),
            ])
            ->action(function (IntegrityIncident $record, array $data): void {
                app(IntegrityIncidentResolutionService::class)->resolve(
                    $record,
                    auth()->user(),
                    (string) ($data['resolution_note'] ?? ''),
                    confirmed: (bool) ($data['confirm_reviewed'] ?? false),
                );
            });
    }
}
