<?php

namespace App\Exports;

use App\Models\Entrega;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CodigosExcel extends ExcelBase
{
    protected const NOMBRE = 'Códigos';

    protected const COLUMNAS = [
        'Código' => 11,
        'Stock total' => 14,
        'Completos' => 14,
        'Incompletos' => 14,
        'Situación' => 15,
        'Pertenece a' => 32,
        'Planta o servicio' => 30,
        'Trabajador activo' => 20,
        'Rollos en uso' => 16,
        'Entregas registradas' => 22,
        'Última entrega' => 17,
    ];

    protected static function preparar(Builder $consulta): Builder
    {
        return $consulta->with(['trabajador.servicio', 'entregas.devoluciones']);
    }

    /** @param \App\Models\Codigo $registro */
    protected static function fila(Model $registro): array
    {
        $total = $registro->stock + $registro->stock_incompletos;
        $trabajador = $registro->trabajador;

        // Rollos entregados que todavía no se devuelven ni se cerraron.
        $enUso = $registro->entregas
            ->whereNull('cerrada_en')
            ->sum(fn (Entrega $entrega): int => $entrega->rollosPorDevolver());

        return [
            self::codigo($registro->codigo),
            self::numero($total),
            self::numero($registro->stock),
            self::numero($registro->stock_incompletos),
            self::texto(match (true) {
                $total === 0 => 'Agotado',
                $total <= 2 => 'Stock bajo', // mismo límite que las alertas del Escritorio
                default => 'Disponible',
            }),
            self::texto($trabajador?->nombre ?? 'Libre'),
            self::texto($trabajador?->procedencia()),
            self::texto(match ($trabajador?->activo) {
                true => 'Sí',
                false => 'No',
                default => '',
            }),
            self::numero($enUso),
            self::numero($registro->entregas->count()),
            self::fecha($registro->entregas->max('fecha')),
        ];
    }
}
