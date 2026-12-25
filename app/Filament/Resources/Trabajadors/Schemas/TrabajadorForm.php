<?php

namespace App\Filament\Resources\Trabajadors\Schemas;

use App\Enums\GrupoPlanta;
use App\Enums\TipoTrabajador;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class TrabajadorForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Datos del trabajador')
                    ->description('Personal de planta o de servicio que recibe los códigos.')
                    ->icon(Heroicon::OutlinedUser)
                    ->columns(['default' => 1, 'md' => 2])
                    ->components([
                        TextInput::make('nombre')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255)
                            ->autofocus()
                            ->columnSpanFull(),

                        ToggleButtons::make('tipo')
                            ->label('Tipo')
                            ->options(TipoTrabajador::class)
                            ->default(TipoTrabajador::Planta->value)
                            ->inline()
                            ->grouped()
                            ->required()
                            ->live(),

                        ToggleButtons::make('grupo')
                            ->label('Grupo')
                            ->helperText('Es su grupo habitual; puede apoyar en el otro.')
                            ->options(GrupoPlanta::class)
                            ->inline()
                            ->grouped()
                            ->required()
                            ->visible(fn (Get $get): bool => self::esTipo($get, TipoTrabajador::Planta)),

                        Select::make('servicio_id')
                            ->label('Servicio')
                            ->relationship(
                                'servicio',
                                'nombre',
                                fn (Builder $query): Builder => $query->where('activo', true),
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            ->visible(fn (Get $get): bool => self::esTipo($get, TipoTrabajador::Servicio)),

                        Toggle::make('activo')
                            ->label('Activo')
                            ->helperText('Los trabajadores inactivos no aparecen al registrar entregas nuevas.')
                            ->default(true)
                            ->onColor('success'),
                    ]),
            ]);
    }

    protected static function esTipo(Get $get, TipoTrabajador $tipo): bool
    {
        return in_array($get('tipo'), [$tipo, $tipo->value], true);
    }
}