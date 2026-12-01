<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support\Automatica;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Encomenda extends Model
{
    protected $table = 'encomendas';

    protected $guarded = [];

    protected $hidden = ['segredo'];

    protected function casts(): array
    {
        return [
            'estado' => EstadoDaEncomenda::class,
            'total' => 'decimal:2',
            'urgente' => 'boolean',
            'feita_em' => 'datetime',
        ];
    }

    /** @return BelongsTo<ClienteDeTeste, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(ClienteDeTeste::class, 'cliente_id');
    }
}
