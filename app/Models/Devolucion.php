<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Devolucion extends Model
{
    use LogsActivity;

    protected $table = 'devoluciones';

    protected $fillable = ['entrega_id', 'fecha', 'completos', 'incompletos', 'cierra', 'observacion'];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'completos' => 'integer',
            'incompletos' => 'integer',
            'cierra' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Devolucion $devolucion): void {
            $entrega = Entrega::query()->lockForUpdate()->findOrFail($devolucion->entrega_id);

            $completos = $devolucion->completos = (int) $devolucion->completos;
            $incompletos = $devolucion->incompletos = (int) $devolucion->incompletos;
            $devolucion->cierra = (bool) ($devolucion->cierra ?? true);
            $total = $completos + $incompletos;

            if ($entrega->cerrada_en) {
                self::error('Esta entrega ya está cerrada.');
            }

            if ($devolucion->fecha->lt($entrega->fecha) || $devolucion->fecha->isFuture()) {
                self::error('La fecha debe estar entre la fecha de la entrega y hoy.');
            }

            if ($completos < 0 || $incompletos < 0) {
                self::error('Las cantidades no pueden ser negativas.');
            }

            if ($completos > $entrega->completosPorDevolver()) {
                self::error('No puede devolver más rollos completos de los que recibió.');
            }

            if ($total > $entrega->rollosPorDevolver()) {
                self::error('No puede devolver más de ' . $entrega->rollosPorDevolver() . ' rollo(s).');
            }

            if ($total === 0 && ! $devolucion->cierra) {
                self::error('Indica cuántos rollos devuelve.');
            }

            // Si ya devolvió todo, la entrega se cierra sola.
            if ($total === $entrega->rollosPorDevolver()) {
                $devolucion->cierra = true;
            }
        });

        static::created(function (Devolucion $devolucion): void {
            $entrega = $devolucion->entrega;
            $codigo = Codigo::query()->lockForUpdate()->findOrFail($entrega->codigo_id);

            $codigo->stock += $devolucion->completos;
            $codigo->stock_incompletos += $devolucion->incompletos;
            $codigo->save();

            if ($devolucion->cierra) {
                $entrega->cerrada_en = $devolucion->fecha;
                $entrega->save();
            }
        });

        // Deshacer una devolución registrada por error.
        static::deleting(function (Devolucion $devolucion): void {
            $entrega = Entrega::query()->lockForUpdate()->findOrFail($devolucion->entrega_id);
            $codigo = Codigo::query()->lockForUpdate()->findOrFail($entrega->codigo_id);

            if ($entrega->devoluciones()->max('id') !== $devolucion->id) {
                self::error('Solo se puede deshacer la última devolución.');
            }

            if ($codigo->stock < $devolucion->completos || $codigo->stock_incompletos < $devolucion->incompletos) {
                self::error('No se puede deshacer: esos rollos ya se volvieron a entregar.');
            }

            $codigo->stock -= $devolucion->completos;
            $codigo->stock_incompletos -= $devolucion->incompletos;
            $codigo->save();

            $entrega->cerrada_en = null;
            $entrega->save();
        });
    }

    protected static function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['devolucion' => $mensaje]);
    }

    public function save(array $options = []): bool
    {
        return DB::transaction(fn (): bool => parent::save($options));
    }

    public function delete(): ?bool
    {
        return DB::transaction(fn (): ?bool => parent::delete());
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('devoluciones')
            ->logOnly(['fecha', 'completos', 'incompletos', 'cierra', 'observacion'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(
                fn (string $evento): string => sprintf(
                    'Devolución %s: código %s, %s',
                    $evento === 'deleted' ? 'deshecha' : 'registrada',
                    $this->entrega?->codigo_snapshot ?? '—',
                    $this->entrega?->trabajador_nombre_snapshot ?? '—',
                )
            );
    }

    public function entrega(): BelongsTo
    {
        return $this->belongsTo(Entrega::class);
    }
}
