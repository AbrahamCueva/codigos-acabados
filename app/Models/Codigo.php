<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Codigo extends Model
{
    use LogsActivity;

    protected $table = 'codigos';

    protected $fillable = [
        'codigo',
        'stock',
        'stock_incompletos',
    ];

    protected function casts(): array
    {
        return [
            'stock' => 'integer',
            'stock_incompletos' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Integridad: un código con entregas registradas no se elimina.
        static::deleting(function (Codigo $codigo): void {
            if ($codigo->tieneEntregas()) {
                throw new \RuntimeException(
                    'No se puede eliminar un código que tiene entregas registradas.'
                );
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('codigos')
            ->logOnly(['codigo', 'stock', 'stock_incompletos'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(
                fn (string $evento): string => 'Código ' . $this->codigo . ' ' . match ($evento) {
                    'created' => 'registrado',
                    'updated' => 'modificado',
                    'deleted' => 'eliminado',
                    default => $evento,
                }
            );
    }

    /** Dueña del código. */
    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class);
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
