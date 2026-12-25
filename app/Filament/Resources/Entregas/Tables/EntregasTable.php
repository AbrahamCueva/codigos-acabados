<?php

namespace App\Filament\Resources\Entregas\Tables;

use App\Enums\TipoTrabajador;
use App\Models\Devolucion;
use App\Models\Entrega;
use App\Models\Servicio;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class EntregasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('devoluciones'))
            ->defaultSort('fecha', 'desc')
            ->columns([
                TextColumn::make('codigo_snapshot')
                    ->label('Código')
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->placeholder('—'),

                TextColumn::make('trabajador_nombre_snapshot')
                    ->label('Trabajador')
                    ->description(fn (Entrega $record): ?string => $record->procedencia_snapshot)
                    ->searchable()
                    ->wrap()
                    ->placeholder('—'),

                TextColumn::make('estado')
                    ->label('Estado')
                    ->state(fn (Entrega $record) => $record->estado())
                    ->badge()
                    ->description(fn (Entrega $record): string => $record->cerrada_en
                        ? 'el ' . $record->cerrada_en->format('d/m/Y')
                        : self::diasAfuera($record)),

                TextColumn::make('fecha')
                    ->label('Entregado el')
                    ->date('d/m/Y')
                    ->sortable()
                    ->visibleFrom('md'),

                TextColumn::make('entregado')
                    ->label('Entregado')
                    ->state(fn (Entrega $record): string => Entrega::describirRollos(
                        $record->rollos_entregados,
                        $record->incompletos_entregados,
                    ))
                    ->visibleFrom('md'),

                TextColumn::make('devuelto')
                    ->label('Devuelto')
                    ->state(fn (Entrega $record): string => $record->devoluciones->isEmpty()
                        ? '—'
                        : Entrega::describirRollos(
                            (int) $record->devoluciones->sum('completos'),
                            (int) $record->devoluciones->sum('incompletos'),
                        ))
                    ->tooltip(fn (Entrega $record): ?string => $record->devoluciones
                        ->pluck('observacion')->filter()->implode(' | ') ?: null)
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('trabajador')
                    ->label('Trabajador')
                    ->relationship('trabajador', 'nombre')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('servicio')
                    ->label('Servicio')
                    ->options(fn (): array => Servicio::query()->orderBy('nombre')->pluck('nombre', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, $id) => $q->whereHas('trabajador', fn (Builder $t) => $t->where('servicio_id', $id)),
                    )),

                SelectFilter::make('tipo')
                    ->label('Tipo de trabajador')
                    ->options(TipoTrabajador::class)
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, $tipo) => $q->whereHas('trabajador', fn (Builder $t) => $t->where('tipo', $tipo)),
                    )),

                Filter::make('fecha')
                    ->label('Fecha')
                    ->schema([
                        DatePicker::make('desde')->label('Desde')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('hasta')->label('Hasta')->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['desde'] ?? null, fn (Builder $q, $fecha) => $q->whereDate('fecha', '>=', $fecha))
                        ->when($data['hasta'] ?? null, fn (Builder $q, $fecha) => $q->whereDate('fecha', '<=', $fecha))),
            ])
            ->recordActions([
                self::accionDevolver(),

                ActionGroup::make([
                    self::accionDeshacer(),

                    EditAction::make()
                        ->label('Corregir fecha')
                        ->visible(fn (): bool => auth()->user()?->can('entregas.update') ?? false),

                    DeleteAction::make()
                        ->visible(fn (Entrega $record): bool => $record->devoluciones->isEmpty()
                            && (auth()->user()?->can('entregas.delete') ?? false))
                        ->modalDescription('Úsalo solo si la entrega se registró por error. Los rollos vuelven al stock.'),
                ]),
            ]);
    }

    protected static function accionDevolver(): Action
    {
        return Action::make('devolver')
            ->label('Devolver')
            ->button()
            ->outlined()
            ->size('sm')
            ->labeledFrom('md')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('success')
            ->visible(fn (Entrega $record): bool => $record->cerrada_en === null
                && (auth()->user()?->can('entregas.create') ?? false))
            ->modalHeading(fn (Entrega $record): string => "Devolver código {$record->codigo_snapshot}")
            ->modalDescription(fn (Entrega $record): string => "{$record->trabajador_nombre_snapshot} tiene "
                . $record->rollosPorDevolver() . ' rollo(s) por devolver.')
            ->modalIcon(Heroicon::OutlinedArrowUturnLeft)
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Registrar devolución')
            ->schema([
                DatePicker::make('fecha')
                    ->label('Fecha')
                    ->required()
                    ->default(now())
                    ->minDate(fn (Entrega $record) => $record->fecha)
                    ->maxDate(now())
                    ->native(false)
                    ->displayFormat('d/m/Y'),

                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    TextInput::make('completos')
                        ->label('Completos')
                        ->integer()
                        ->minValue(0)
                        ->maxValue(fn (Entrega $record): int => $record->completosPorDevolver())
                        ->placeholder('Pon 0 si no hay')
                        ->required(),

                    TextInput::make('incompletos')
                        ->label('Incompletos')
                        ->helperText('Rollos ya empezados.')
                        ->integer()
                        ->minValue(0)
                        ->placeholder('Pon 0 si no hay')
                        ->required()
                        ->rule(fn (Entrega $record, Get $get): Closure => function (string $atributo, mixed $valor, Closure $fail) use ($record, $get): void {
                            $total = (int) $valor + (int) $get('completos');

                            if ($total > $record->rollosPorDevolver()) {
                                $fail('Entre completos e incompletos no puede pasar de ' . $record->rollosPorDevolver() . '.');
                            }

                            if ($total === 0 && ! $get('cierra')) {
                                $fail('Indica cuántos rollos devuelve.');
                            }
                        }),
                ]),

                Toggle::make('cierra')
                    ->label('Ya no le queda nada')
                    ->helperText('Lo que falte se toma como gastado. Apágalo si todavía tiene rollos por traer.')
                    ->default(true)
                    ->onColor('success'),

                Textarea::make('observacion')
                    ->label('Observación')
                    ->placeholder('Opcional')
                    ->rows(2)
                    ->maxLength(255),
            ])
            ->action(function (Entrega $record, array $data): void {
                abort_unless(auth()->user()?->can('entregas.create'), 403);

                self::ejecutar(
                    fn () => Devolucion::create([...$data, 'entrega_id' => $record->id]),
                    'Devolución registrada',
                );
            });
    }

    protected static function accionDeshacer(): Action
    {
        return Action::make('deshacer')
            ->label('Deshacer devolución')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->visible(fn (Entrega $record): bool => $record->devoluciones->isNotEmpty()
                && (auth()->user()?->can('entregas.delete') ?? false))
            ->requiresConfirmation()
            ->modalDescription('Se deshace la última devolución: los rollos salen del stock y la entrega queda pendiente otra vez.')
            ->action(function (Entrega $record): void {
                abort_unless(auth()->user()?->can('entregas.delete'), 403);

                self::ejecutar(
                    fn () => $record->devoluciones()->latest('id')->firstOrFail()->delete(),
                    'Devolución deshecha',
                );
            });
    }

    protected static function ejecutar(Closure $operacion, string $exito): void
    {
        try {
            $operacion();
            Notification::make()->title($exito)->success()->send();
        } catch (ValidationException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    protected static function diasAfuera(Entrega $entrega): string
    {
        $dias = (int) $entrega->fecha->diffInDays(today());

        return match ($dias) {
            0 => 'desde hoy',
            1 => 'hace 1 día',
            default => "hace {$dias} días",
        };
    }
}
