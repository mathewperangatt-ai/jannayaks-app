<?php

namespace App\Filament\Resources\IntegrityIncidents\Tables;

use App\Models\IntegrityIncident;
use App\Services\IntegrityIncidentResolutionService;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class IntegrityIncidentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('type')->badge()->sortable()
                    ->formatStateUsing(fn (string $state): string => str_replace('_', ' ', $state)),
                TextColumn::make('profile.slug')->label('Profile slug')->searchable()->sortable(),
                TextColumn::make('mode')->badge()->sortable(),
                TextColumn::make('status')->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'open' => 'warning',
                        'resolved' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('enforced_at')->label('Enforced')->dateTime()->placeholder('—'),
                TextColumn::make('detected_at')->label('Detected')->dateTime()->sortable(),
                TextColumn::make('resolved_at')->label('Resolved')->dateTime()->sortable()->placeholder('—'),
                TextColumn::make('detection_reason')->limit(60)->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('detected_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(['open' => 'Open', 'resolved' => 'Resolved']),
                SelectFilter::make('type')
                    ->options([
                        'photograph_reference' => 'Photograph reference',
                        'photograph_object' => 'Photograph object',
                        'editorial' => 'Editorial',
                        'identity' => 'Identity',
                        'public_offices' => 'Public offices',
                        'video_links' => 'Video links',
                        'missing_snapshot' => 'Missing snapshot',
                        'snapshot_signature' => 'Snapshot signature',
                    ]),
                SelectFilter::make('enforcement')
                    ->label('Enforcement')
                    ->options([
                        'enforced' => 'Enforced (profile suspended)',
                        'not_enforced' => 'Not enforced',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'enforced' => $query->whereNotNull('enforced_at'),
                            'not_enforced' => $query->whereNull('enforced_at'),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                \Filament\Actions\ViewAction::make(),
            ]);
    }
}
