<?php

namespace App\Filament\Resources\Servicios;

use App\Filament\Resources\Servicios\Pages\ManageServicios;
use App\Models\Servicio;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ServicioResource extends Resource
{
    protected static ?string $model = Servicio::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Acabados';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'servicio';

    protected static ?string $pluralModelLabel = 'servicios';

    // Usa los mismos permisos que Trabajadores.
    public static function canViewAny(): bool
    {
        return auth()->user()?->can('trabajadores.viewAny') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('trabajadores.create') ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->can('trabajadores.update') ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return (auth()->user()?->can('trabajadores.delete') ?? false)
            && ! $record->trabajadores()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('nombre')
                    ->label('Nombre del servicio')
                    ->prefixIcon(Heroicon::OutlinedBuildingStorefront)
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),

                Toggle::make('activo')
                    ->label('Activo')
                    ->helperText('Los servicios inactivos no aparecen al registrar trabajadoras.')
                    ->default(true)
                    ->onColor('success'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nombre')
            ->columns([
                TextColumn::make('nombre')
                    ->label('Servicio')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),

                TextColumn::make('trabajadores_count')
                    ->label('Clasificadoras')
                    ->counts('trabajadores')
                    ->badge()
                    ->color('gray')
                    ->alignCenter(),

                IconColumn::make('activo')
                    ->label('Activo')
                    ->boolean()
                    ->alignCenter(),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('md'),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageServicios::route('/')];
    }
}
