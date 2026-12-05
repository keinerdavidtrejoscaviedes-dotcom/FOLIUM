<?php

namespace Modules\TalentoHumano\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * Estado (activo o no) de cada nivel jerárquico de Cargo::NIVELES.
 */
class NivelCargo extends Model
{
    protected $table = 'th_niveles';

    protected $fillable = ['clave', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    public function nombre(): string
    {
        return Cargo::NIVELES[$this->clave] ?? $this->clave;
    }

    public function cargos()
    {
        return $this->hasMany(Cargo::class, 'nivel', 'clave');
    }
}
