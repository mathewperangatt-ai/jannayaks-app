<?php

namespace App\Filament\Resources\IntegrityIncidents;

use App\Filament\Resources\IntegrityIncidents\Pages\ManageIntegrityIncidents;
use App\Filament\Resources\IntegrityIncidents\Pages\ViewIntegrityIncident;
use App\Filament\Resources\IntegrityIncidents\Schemas\IntegrityIncidentInfolist;
use App\Filament\Resources\IntegrityIncidents\Tables\IntegrityIncidentsTable;
use App\Models\IntegrityIncident;
use App\Models\User;
use App\Security\PublishedProfileAuthorizer;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Integrity incident review facility — EXCLUSIVELY the Jannayaks Security
 * Administrator's. Every access path (navigation, index, view, resolution
 * action) is gated through PublishedProfileAuthorizer; ordinary editorial
 * staff, finance administrators and members can neither see nor act.
 *
 * Resolution is a REVIEW DECISION only: it never restores visibility,
 * publishes anything, or bypasses ProfileIntegrityService.
 */
class IntegrityIncidentResource extends Resource
{
    protected static ?string $model = IntegrityIncident::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = 'Security';

    protected static ?string $navigationLabel = 'Integrity incidents';

    protected static ?int $navigationSort = 11;

    protected static ?string $recordTitleAttribute = 'id';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]); // Incidents are never created or edited.
    }

    public static function infolist(Schema $schema): Schema
    {
        return IntegrityIncidentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return IntegrityIncidentsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageIntegrityIncidents::route('/'),
            'view' => ViewIntegrityIncident::route('/{record}'),
        ];
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(PublishedProfileAuthorizer::class)->authorizesIncidentManagement($user);
    }

    public static function canView(Model $record): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(PublishedProfileAuthorizer::class)->authorizesIncidentManagement($user);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false; // Review decisions only — incidents are never edited.
    }

    public static function canDelete(Model $record): bool
    {
        return false; // Evidence is never deleted.
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    /** Open-incident count badge for the Security Administrator's navigation. */
    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        return (string) IntegrityIncident::query()->where('status', 'open')->count();
    }

    /** Incidents are append-only evidence: no global scope alterations. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery();
    }
}
