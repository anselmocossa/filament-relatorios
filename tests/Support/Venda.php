<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support;

use Illuminate\Database\Eloquent\Model;

class Venda extends Model
{
    protected $table = 'vendas';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['vendida_em' => 'datetime', 'valor' => 'decimal:2'];
    }
}
