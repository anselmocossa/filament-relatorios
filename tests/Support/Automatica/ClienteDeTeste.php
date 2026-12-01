<?php

declare(strict_types=1);

namespace Filament\Reports\Tests\Support\Automatica;

use Illuminate\Database\Eloquent\Model;

class ClienteDeTeste extends Model
{
    protected $table = 'clientes_de_teste';

    protected $guarded = [];
}
