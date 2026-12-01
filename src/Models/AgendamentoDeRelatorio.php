<?php

declare(strict_types=1);

namespace Filament\Relatorios\Models;

use Filament\Relatorios\Acesso;
use Filament\Relatorios\Models\Concerns\DaEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O envio periodico de um relatorio: quando corre, em que formato e para quem.
 *
 * A frequencia e um preset (diaria, semanal num dia, mensal num dia), como no
 * store: nada de expressoes cron no ecra da escola.
 */
class AgendamentoDeRelatorio extends Model
{
    use DaEmpresa;
    use HasUuids;

    public const DIARIA = 'diaria';

    public const SEMANAL = 'semanal';

    public const MENSAL = 'mensal';

    public const PDF = 'pdf';

    public const XLSX = 'xlsx';

    protected $table = 'agendamentos_relatorio';

    protected $fillable = [
        'tenant_id', 'relatorio_id', 'criado_por', 'frequencia', 'formato',
        'destinatarios', 'activo', 'ultima_corrida_em', 'pausado_motivo',
    ];

    protected function casts(): array
    {
        return [
            'frequencia' => 'array',
            'destinatarios' => 'array',
            'activo' => 'boolean',
            'ultima_corrida_em' => 'datetime',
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
}
