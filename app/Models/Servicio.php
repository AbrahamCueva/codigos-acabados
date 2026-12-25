<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Servicio extends Model
{
    use LogsActivity;

    protected $table = 'servicios';

    protected $fillable = ['nombre', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('servicios')
            ->logOnly(['nombre', 'activo'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(
                fn (string $evento): string => 'Servicio ' . $this->nombre . ' ' . match ($evento) {
                    'created' => 'registrado',
                    'updated' => 'modificado',
                    'deleted' => 'eliminado',
                    default => $evento,
                }
            );
    }

    public function trabajadores(): HasMany
    {
        return $this->hasMany(Trabajador::class);
    }
}
