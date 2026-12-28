<?php

namespace Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;

/** Un usuario cuyo modelo lo oculta con un scope global. Va aparte para no tocar a `Usuario`. */
class UsuarioOculto extends Usuario
{
    protected static function booted(): void
    {
        static::addGlobalScope('oculto', fn (Builder $query) => $query->whereRaw('1 = 0'));
    }
}
