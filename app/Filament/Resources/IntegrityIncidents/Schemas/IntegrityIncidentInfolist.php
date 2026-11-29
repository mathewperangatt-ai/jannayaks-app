<?php

namespace App\Filament\Resources\IntegrityIncidents\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class IntegrityIncidentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('id')->label('Incident ID'),
            TextEntry::make('type')->badge()
                ->formatStateUsing(fn (string $state): string => ucfirst(str_replace('_', ' ', $state))),
            TextEntry::make('status')->badge()
                ->color(fn (string $state): string => $state === 'open' ? 'warning' : 'success'),
            TextEntry::make('mode')->label('Detection mode')->badge(),
            TextEntry::make('profile.slug')->label('Profile slug'),
            TextEntry::make('run_id')->label('Detection run'),
            TextEntry::make('detected_at')->label('Detected at')->dateTime(),
            TextEntry::make('detection_reason')->columnSpanFull(),
            TextEntry::make('expected_state')->label('Expected (known-good) state')
                ->columnSpanFull()
                ->formatStateUsing(fn ($state): string => is_string($state) ? $state : json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            TextEntry::make('observed_state')->label('Observed (live) state')
                ->columnSpanFull()
                ->formatStateUsing(fn ($state): string => is_string($state) ? $state : json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            TextEntry::make('detection_fingerprint')->label('Detection fingerprint')->copyable(),
            TextEntry::make('signature')->label('Evidence signature')->copyable()->placeholder('unsigned (legacy)'),
            TextEntry::make('enforced_at')->label('Enforced (profile suspended) at')->dateTime()->placeholder('Not enforced'),
            TextEntry::make('correlated_event_ids')->label('Correlated audit events')->badge()
                ->formatStateUsing(fn ($state): string => is_array($state) ? implode(', ', $state) : (string) $state)
                ->placeholder('None'),
            TextEntry::make('resolution_note')->label('Resolution note')->columnSpanFull()->placeholder('Not resolved'),
            TextEntry::make('resolver.name')->label('Resolved by'),
            TextEntry::make('resolved_at')->label('Resolved at')->dateTime()->placeholder('Not resolved'),
        ]);
    }
}
