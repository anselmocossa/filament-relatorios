<?php

declare(strict_types=1);

namespace Filament\Relatorios\Models;

use Filament\Relatorios\Enums\TipoBlocoRelatorio;
use Filament\Relatorios\Models\Concerns\DaEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um bloco do quadro: a tabela, o grafico ou o numero que se ve.
 *
 * O `config` diz o que mostra (dimensao, metrica, colunas, tipo de grafico) e
 * os `filtros` sao os deste bloco, por cima dos do relatorio.
 *
 * @property TipoBlocoRelatorio $tipo
 * @property array<string, mixed>|null $config
 * @property array<string, mixed>|null $filtros
 */
class BlocoDeRelatorio extends Model
{
    use DaEmpresa;
    use HasUuids;

    protected $table = 'blocos_relatorio';

    protected $fillable = ['tenant_id', 'relatorio_id', 'ordem', 'tipo', 'dominio', 'titulo', 'config', 'filtros', 'colunas_do_detalhe'];

    protected function casts(): array
    {
        return [
            'tipo' => TipoBlocoRelatorio::class,
            'config' => 'array',
            'filtros' => 'array',
            'colunas_do_detalhe' => 'array',
            'ordem' => 'integer',
        ];
    }

    public function relatorio(): BelongsTo
    {
        return $this->belongsTo(Relatorio::class, 'relatorio_id');
    }
}
