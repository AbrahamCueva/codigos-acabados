<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class EntregasExcel extends ExcelBase
{
    protected const NOMBRE = 'Entregas';

    protected const COLUMNAS = [
        'Fecha de entrega' => 18,
        'Código' => 11,
        'Trabajador' => 32,
        'Planta o servicio' => 30,
        'Completos entregados' => 23,
        'Incompletos entregados' => 25,
        'Estado' => 17,
        'Completos devueltos' => 22,
        'Incompletos devueltos' => 24,
        'Fecha de cierre' => 17,
        'Observaciones' => 45,
    ];

    protected static function preparar(Builder $consulta): Builder
    {
        return $consulta->with('devoluciones');
    }

    /** @param \App\Models\Entrega $registro */
    protected static function fila(Model $registro): array
    {
        return [
            self::fecha($registro->fecha),
            self::codigo($registro->codigo_snapshot),
            self::texto($registro->trabajador_nombre_snapshot),
            self::texto($registro->procedencia_snapshot),
            self::numero($registro->rollos_entregados),
            self::numero($registro->incompletos_entregados),
            self::texto($registro->estado()->getLabel()),
            self::numero((int) $registro->devoluciones->sum('completos')),
            self::numero((int) $registro->devoluciones->sum('incompletos')),
            self::fecha($registro->cerrada_en),
            self::texto($registro->devoluciones->pluck('observacion')->filter()->implode(' | ')),
        ];
    }
}
