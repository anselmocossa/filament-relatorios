<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support;

use Illuminate\Foundation\Auth\User;
use Spatie\Permission\Traits\HasRoles;

class Utilizador extends User
{
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];
}
