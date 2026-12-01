<?php

declare(strict_types=1);

namespace Filament\Relatorios\Models;

use Filament\Relatorios\Acesso;
use Filament\Relatorios\Models\Concerns\DaEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma execucao do relatorio que deu ficheiro: PDF ou Excel, escrito na fila.
 *
 * A execucao ao vivo nao passa por aqui; isto e para o que se guarda, se
 * descarrega e se envia por email.
 */
class CorridaDeRelatorio extends Model
{
    use DaEmpresa;
    use HasUuids;

    public const NA_FILA = 'na_fila';

    public const A_CORRER = 'a_correr';

    public const CONCLUIDA = 'concluida';

    public const FALHADA = 'falhada';

    protected $table = 'corridas_relatorio';

    protected $fillable = [
        'tenant_id', 'relatorio_id', 'criado_por', 'estado', 'formato',
        'ficheiro', 'erro', 'opcoes', 'comecou_em', 'terminou_em',
    ];

    protected function casts(): array
    {
        return [
            'opcoes' => 'array',
            'comecou_em' => 'datetime',
            'terminou_em' => 'datetime',
        ];
    }

    public function relatorio(): BelongsTo
    {
        return $this->belongsTo(Relatorio::class, 'relatorio_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Acesso::modeloDoUtilizador(), 'criado_por');
    }

    public const PDF = 'pdf';

    public const XLSX = 'xlsx';

    public function terminou(): bool
    {
        return in_array($this->estado, [self::CONCLUIDA, self::FALHADA], true);
    }
}
