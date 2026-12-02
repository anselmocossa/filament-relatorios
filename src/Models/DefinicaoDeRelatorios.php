<?php

declare(strict_types=1);

namespace Filament\Reports\Models;

use Filament\Reports\Models\Concerns\DaEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * As escolhas de uma empresa sobre a fonte automatica e o cabecalho dos
 * documentos. Uma linha por empresa; sem linha, vale o config.
 *
 * @property bool $fonte_automatica
 * @property list<string>|null $fontes_desligadas chaves das fontes (auto:slug) que a empresa desligou
 * @property array<string, list<string>>|null $colunas_escondidas chave da fonte => colunas do ecra
 * @property array{nome?: string|null, subtitulo?: string|null, logotipo?: string, ficheiro?: string|null}|null $cabecalho o cabecalho do PDF e do Excel
 */
final class DefinicaoDeRelatorios extends Model
{
    use DaEmpresa;
    use HasUuids;

    protected $table = 'definicoes_de_relatorios';

    protected $fillable = ['tenant_id', 'fonte_automatica', 'fontes_desligadas', 'colunas_escondidas', 'cabecalho', 'actualizado_por'];

    protected function casts(): array
    {
        return [
            'fonte_automatica' => 'boolean',
            'fontes_desligadas' => 'array',
            'colunas_escondidas' => 'array',
            'cabecalho' => 'array',
        ];
    }
}
