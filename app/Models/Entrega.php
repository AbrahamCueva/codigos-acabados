<?php

namespace App\Models;

use App\Enums\EstadoEntrega;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Contracts\Activity as ActivityContract;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Entrega extends Model
{
    use LogsActivity;

    protected $table = 'entregas';

    protected $fillable = [
        'fecha',
        'codigo_id',
        'trabajador_id',
        'rollos_entregados', // rollos completos
        'incompletos_entregados',
        'rollos_restantes',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'cerrada_en' => 'date',
            'rollos_entregados' => 'integer',
            'incompletos_entregados' => 'integer',
            'rollos_restantes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Entrega $entrega): void {
            $completos = $entrega->rollos_entregados = (int) $entrega->rollos_entregados;
            $incompletos = $entrega->incompletos_entregados = (int) $entrega->incompletos_entregados;

            if ($completos < 0 || $incompletos < 0 || $completos + $incompletos < 1) {
                self::error('rollos_entregados', 'Entrega al menos un rollo, completo o incompleto.');
            }

            // Bloquear trabajador y código para evitar entregas simultáneas.
            $trabajador = Trabajador::query()->lockForUpdate()->find($entrega->trabajador_id);
            $codigo = Codigo::query()->lockForUpdate()->find($entrega->codigo_id);

            if (! $trabajador) {
                self::error('trabajador_id', 'El trabajador seleccionado no existe.');
            }

            if (! $trabajador->activo) {
                self::error('trabajador_id', 'No se pueden registrar entregas a trabajadores inactivos.');
            }

            if (! $codigo) {
                self::error('codigo_id', 'El código seleccionado no existe.');
            }

            // Una persona, un código.
            if ($codigo->trabajador_id && $codigo->trabajador_id !== $trabajador->id) {
                self::error('codigo_id', "El código {$codigo->codigo} pertenece a {$codigo->trabajador->nombre}.");
            }

            $propio = $trabajador->codigo;

            if ($propio && $propio->id !== $codigo->id) {
                self::error('codigo_id', "{$trabajador->nombre} ya tiene asignado el código {$propio->codigo}.");
            }

            if ($codigo->stock < $completos) {
                self::error('rollos_entregados', "Solo hay {$codigo->stock} rollo(s) completo(s) de este código.");
            }

            if ($codigo->stock_incompletos < $incompletos) {
                self::error('incompletos_entregados', "Solo hay {$codigo->stock_incompletos} rollo(s) incompleto(s) de este código.");
            }

            $codigo->trabajador_id = $trabajador->id;
            $codigo->stock -= $completos;
            $codigo->stock_incompletos -= $incompletos;
            $codigo->save();

            // Fotografías históricas.
            $entrega->codigo_snapshot = $codigo->codigo;
            $entrega->trabajador_nombre_snapshot = $trabajador->nombre;
            $entrega->procedencia_snapshot = $trabajador->procedencia();
            $entrega->rollos_restantes = $codigo->stock + $codigo->stock_incompletos;
        });

        // En una entrega registrada solo se puede corregir la fecha.
        static::updating(function (Entrega $entrega): void {
            if ($entrega->isDirty([
                'codigo_id',
                'trabajador_id',
                'rollos_entregados',
                'incompletos_entregados',
                'rollos_restantes',
            ])) {
                self::error('fecha', 'Solo puedes corregir la fecha. Para lo demás, elimina la entrega y créala nuevamente.');
            }

            if (
                $entrega->isDirty('fecha')
                && $entrega->devoluciones()->whereDate('fecha', '<', $entrega->fecha)->exists()
            ) {
                self::error('fecha', 'La entrega no puede ser posterior a su devolución.');
            }
        });
    }

    protected static function error(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages(["data.{$campo}" => $mensaje]);
    }

    public function save(array $options = []): bool
    {
        return DB::transaction(fn (): bool => parent::save($options));
    }

    /**
     * Elimina una entrega registrada por error y devuelve sus rollos al stock.
     */
    public function delete(): ?bool
    {
        return DB::transaction(function (): ?bool {
            $codigo = Codigo::query()->lockForUpdate()->findOrFail($this->codigo_id);

            if ($this->devoluciones()->exists()) {
                self::error('codigo_id', 'Esta entrega tiene devoluciones. Deshazlas antes de eliminarla.');
            }

            $eliminada = parent::delete();

            $codigo->stock += $this->rollos_entregados;
            $codigo->stock_incompletos += $this->incompletos_entregados;

            // Si era su única entrega, el código vuelve a quedar libre.
            if (! $codigo->tieneEntregas()) {
                $codigo->trabajador_id = null;
            }

            $codigo->save();

            return $eliminada;
        });
    }

    public function codigo(): BelongsTo
    {
        return $this->belongsTo(Codigo::class);
    }

    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class);
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(Devolucion::class);
    }

    public function estado(): EstadoEntrega
    {
        return match (true) {
            $this->cerrada_en !== null => EstadoEntrega::Devuelta,
            $this->devoluciones->isNotEmpty() => EstadoEntrega::Parcial,
            default => EstadoEntrega::Pendiente,
        };
    }

    public function completosPorDevolver(): int
    {
        return $this->rollos_entregados - (int) $this->devoluciones->sum('completos');
    }

    public function rollosPorDevolver(): int
    {
        return $this->rollos_entregados + $this->incompletos_entregados
            - (int) $this->devoluciones->sum(fn (Devolucion $d): int => $d->completos + $d->incompletos);
    }

    /** Ej.: "2 completos · 1 incompleto". */
    public static function describirRollos(int $completos, int $incompletos): string
    {
        return collect([
            $completos ? $completos . ($completos === 1 ? ' completo' : ' completos') : null,
            $incompletos ? $incompletos . ($incompletos === 1 ? ' incompleto' : ' incompletos') : null,
        ])->filter()->implode(' · ') ?: 'Ninguno';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('entregas')
            ->logOnly([
                'fecha',
                'codigo_id',
                'trabajador_id',
                'rollos_entregados',
                'incompletos_entregados',
                'rollos_restantes',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(
                fn (string $evento): string => sprintf(
                    'Entrega %s: código %s, trabajador %s, %s',
                    match ($evento) {
                        'created' => 'registrada',
                        'updated' => 'modificada',
                        'deleted' => 'eliminada',
                        default => $evento,
                    },
                    $this->codigo_snapshot ?? $this->codigo?->codigo ?? '—',
                    $this->trabajador_nombre_snapshot ?? $this->trabajador?->nombre ?? '—',
                    self::describirRollos($this->rollos_entregados, $this->incompletos_entregados),
                )
            );
    }

    /**
     * Guarda los nombres relacionados en el historial de actividades.
     */
    public function beforeActivityLogged(ActivityContract $activity, string $eventName): void
    {
        $cambios = $activity->attribute_changes?->toArray() ?? [];
        $snapshot = [];

        foreach (['attributes', 'old'] as $lado) {
            $valores = $cambios[$lado] ?? [];

            if (array_key_exists('codigo_id', $valores)) {
                $snapshot[$lado]['codigo'] = Codigo::query()->whereKey($valores['codigo_id'])->value('codigo');
            }

            if (array_key_exists('trabajador_id', $valores)) {
                $snapshot[$lado]['trabajador'] = Trabajador::query()->whereKey($valores['trabajador_id'])->value('nombre');
            }
        }

        $activity->properties = collect($activity->properties ?? [])->put('snapshot', $snapshot);
    }
}
