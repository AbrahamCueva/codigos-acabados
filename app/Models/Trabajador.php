<?php

namespace App\Models;

use App\Enums\GrupoPlanta;
use App\Enums\TipoTrabajador;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Trabajador extends Model
{
    use LogsActivity;

    protected $table = 'trabajadores';

    protected $fillable = ['nombre', 'tipo', 'servicio_id', 'grupo', 'activo'];

    protected function casts(): array
    {
        return [
            'tipo' => TipoTrabajador::class,
            'grupo' => GrupoPlanta::class,
            'activo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // El servicio es solo para las de servicio y el grupo solo para las de planta.
        static::saving(function (Trabajador $trabajador): void {
            if ($trabajador->tipo === TipoTrabajador::Planta) {
                $trabajador->servicio_id = null;
            } else {
                $trabajador->grupo = null;
            }
        });

        // Integridad: un trabajador con entregas registradas no se elimina (se desactiva).
        static::deleting(fn(Trabajador $trabajador): bool => !$trabajador->tieneEntregas());
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('trabajadores')
            ->logOnly(['nombre', 'tipo', 'servicio.nombre', 'grupo', 'activo'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(
                fn(string $evento): string => 'Trabajador ' . $this->nombre . ' ' . match ($evento) {
                    'created' => 'registrado',
                    'updated' => 'modificado',
                    'deleted' => 'eliminado',
                    default => $evento,
                }
            );
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class);
    }

    /** Código que le pertenece. */
    public function codigo(): HasOne
    {
        return $this->hasOne(Codigo::class);
    }

    /** Ej.: "Planta · Japón" o "Servicio · Textiles Ríos". */
    public function procedencia(): string
    {
        $detalle = $this->tipo === TipoTrabajador::Planta
            ? $this->grupo?->getLabel()
            : $this->servicio?->nombre;

        return $this->tipo->getLabel() . ($detalle ? ' · ' . $detalle : '');
    }

    public function entregasPendientes(): HasMany
    {
        return $this->entregas()->whereNull('cerrada_en');
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(Entrega::class);
    }

    public function tieneEntregas(): bool
    {
        return $this->entregas()->exists();
    }
}