<?php

namespace App\Filament\Resources\Trabajadors\Tables;

use App\Enums\GrupoPlanta;
use App\Enums\TipoTrabajador;
use App\Models\Trabajador;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TrabajadorsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['servicio', 'codigo']))
            ->defaultSort('nombre')
            ->columns([
                TextColumn::make('nombre')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->description(fn (Trabajador $record): ?string => $record->grupo?->getLabel()
                        ?? $record->servicio?->nombre),

                TextColumn::make('codigo.codigo')
                    ->label('Código')
                    ->badge()
                    ->color('primary')
                    ->placeholder('—')
                    ->alignCenter(),

                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->sortable(),

                IconColumn::make('activo')
                    ->label('Activo')
                    ->boolean()
                    ->alignCenter(),

                TextColumn::make('entregas_count')
                    ->label('Entregas')
                    ->counts('entregas')
                    ->badge()
                    ->color('gray')
                    ->alignCenter()
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(TipoTrabajador::class),

                SelectFilter::make('servicio')
                    ->label('Servicio')
                    ->relationship('servicio', 'nombre')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('grupo')
                    ->label('Grupo de planta')
                    ->options(GrupoPlanta::class),

                TernaryFilter::make('activo')
                    ->label('Estado')
                    ->placeholder('Todos')
                    ->trueLabel('Solo activos')
                    ->falseLabel('Solo inactivos'),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (): bool => auth()->user()?->can('trabajadores.update') ?? false),
            ]);
    }
}
