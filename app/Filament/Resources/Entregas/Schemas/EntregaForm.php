<?php

namespace App\Filament\Resources\Entregas\Schemas;

use App\Models\Codigo;
use App\Models\Trabajador;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class EntregaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('¿A quién se le entrega?')
                    ->description('Cada persona tiene un solo código. Si ya tiene uno, se elige solo.')
                    ->icon(Heroicon::OutlinedUser)
                    ->columns(['default' => 1, 'md' => 3])
                    ->components([
                        Select::make('trabajador_id')
                            ->label('Trabajador')
                            ->relationship(
                                name: 'trabajador',
                                titleAttribute: 'nombre',
                                modifyQueryUsing: fn (Builder $query, string $operation): Builder => $query
                                    ->with('servicio')
                                    ->when($operation === 'create', fn (Builder $q) => $q->where('activo', true)),
                            )
                            ->getOptionLabelFromRecordUsing(
                                fn (Trabajador $record): string => $record->nombre . ' · ' . $record->procedencia()
                            )
                            ->searchable(['nombre'])
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                $set('codigo_id', Codigo::query()->where('trabajador_id', $state ?? 0)->value('id'));
                                $set('rollos_entregados', null);
                                $set('incompletos_entregados', null);
                            })
                            ->disabledOn('edit'),

                        Select::make('codigo_id')
                            ->label('Código')
                            ->relationship(
                                name: 'codigo',
                                titleAttribute: 'codigo',
                                modifyQueryUsing: fn (Builder $query, Get $get, string $operation): Builder => $operation === 'create'
                                    ? self::codigosPermitidos($query, $get('trabajador_id'))
                                    : $query,
                            )
                            ->searchable(['codigo'])
                            ->preload()
                            ->required()
                            ->live()
                            ->helperText(fn (Get $get, string $operation): ?string => match (true) {
                                $operation === 'edit' => null,
                                blank($get('trabajador_id')) => 'Primero elige a la persona.',
                                self::codigo($get)?->trabajador_id !== null => 'Es su código asignado.',
                                default => 'Solo aparecen códigos libres. Quedará asignado a esta persona.',
                            })
                            ->disabled(fn (Get $get, string $operation): bool => $operation === 'edit' || blank($get('trabajador_id'))),

                        DatePicker::make('fecha')
                            ->label('Fecha')
                            ->required()
                            ->default(now())
                            ->maxDate(now())
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ]),

                Section::make('Rollos')
                    ->description('Para corregir cantidades, elimina la entrega y créala de nuevo.')
                    ->icon(Heroicon::OutlinedCube)
                    ->columns(['default' => 1, 'sm' => 2, 'md' => 3])
                    ->components([
                        self::cantidad('rollos_entregados', 'Completos', 'stock')
                            ->rule(
                                fn (Get $get) => function (string $atributo, mixed $valor, \Closure $fail) use ($get): void {
                                    if ((int) $valor + (int) $get('incompletos_entregados') < 1) {
                                        $fail('Entrega al menos un rollo, completo o incompleto.');
                                    }
                                }
                            ),

                        self::cantidad('incompletos_entregados', 'Incompletos', 'stock_incompletos'),

                        TextInput::make('rollos_restantes')
                            ->label('Quedan en stock')
                            ->helperText('Se calcula solo.')
                            ->placeholder('—')
                            ->disabled()
                            ->dehydrated(false),
                    ]),
            ]);
    }

    protected static function cantidad(string $campo, string $etiqueta, string $columnaStock): TextInput
    {
        return TextInput::make($campo)
            ->label($etiqueta)
            ->placeholder('0')
            ->helperText(fn (Get $get, string $operation): ?string => $operation === 'create' && self::codigo($get)
                ? 'Disponibles: ' . self::codigo($get)->{$columnaStock}
                : null)
            ->integer()
            ->required(false)
            ->dehydrateStateUsing(fn (mixed $state): int => (int) $state)
            ->minValue(0)
            ->maxValue(fn (Get $get, string $operation): ?int => $operation === 'create'
                ? self::codigo($get)?->{$columnaStock}
                : null)
            ->validationMessages(['max' => 'Solo hay :max disponible(s) de este código.'])
            ->live(debounce: 400)
            ->afterStateUpdated(fn (Get $get, Set $set) => self::calcularRestantes($get, $set))
            ->disabled(fn (Get $get, string $operation): bool => $operation === 'edit' || blank($get('codigo_id')));
    }

    /** Su código si ya tiene uno; si no, los códigos libres con rollos. */
    protected static function codigosPermitidos(Builder $query, mixed $trabajadorId): Builder
    {
        $tieneCodigo = Codigo::query()->where('trabajador_id', $trabajadorId ?? 0)->exists();

        return $tieneCodigo
            ? $query->where('trabajador_id', $trabajadorId)
            : $query->whereNull('trabajador_id')
                ->where(fn (Builder $q) => $q->where('stock', '>', 0)->orWhere('stock_incompletos', '>', 0));
    }

    protected static function codigo(Get $get): ?Codigo
    {
        return filled($get('codigo_id')) ? Codigo::find($get('codigo_id')) : null;
    }

    protected static function calcularRestantes(Get $get, Set $set): void
    {
        $codigo = self::codigo($get);
        $entregados = (int) $get('rollos_entregados') + (int) $get('incompletos_entregados');

        $restantes = $codigo && $entregados > 0
            ? $codigo->stock + $codigo->stock_incompletos - $entregados
            : null;

        $set('rollos_restantes', $restantes !== null && $restantes >= 0 ? $restantes : null);
    }
}
