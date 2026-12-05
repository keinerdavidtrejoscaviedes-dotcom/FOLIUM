<?php

namespace Modules\TalentoHumano\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Área funcional de SENA Empresa.
 */
class Area extends Model
{
    use SoftDeletes;

    protected $table = 'th_areas';

    protected $fillable = ['nombre', 'descripcion', 'activa'];

    protected $casts = ['activa' => 'boolean'];

    /**
     * Áreas que se ofrecen al crear cargos o plantillas; opcionalmente se conserva la que ya tiene el registro que se edita.
     */
    public function scopeDisponibles($query, ?int $conservar = null)
    {
        return $query->where(fn ($q) => $q->where('activa', true)->when($conservar, fn ($q2) => $q2->orWhere('id', $conservar)));
    }

    public function cargos()
    {
        return $this->hasMany(Cargo::class);
    }
}
