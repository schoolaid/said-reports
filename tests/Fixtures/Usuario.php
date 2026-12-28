<?php

namespace Tests\Fixtures;

use Illuminate\Foundation\Auth\User;

/** La llave no es `id`, como en una de las apps. */
class Usuario extends User
{
    protected $table = 'usuarios';

    protected $primaryKey = 'usuarioid';

    protected $guarded = [];

    public function isAdmin(): bool
    {
        return (bool) $this->administra;
    }
}
