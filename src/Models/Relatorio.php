<?php

declare(strict_types=1);

namespace Filament\Relatorios\Models;

use Filament\Relatorios\Acesso;
use Filament\Relatorios\Enums\DisponibilidadeRelatorio;
use Filament\Relatorios\Enums\TipoRelatorio;
use Filament\Relatorios\Models\Concerns\DaEmpresa;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Um relatorio da escola: um quadro de blocos sobre os dominios de dados.
 *
 * E o molde do `reports` do store. O relatorio guarda o que e comum a todos os
 * blocos (os filtros e o periodo) e quem o pode ver; cada bloco guarda o que
 * mostra.
 *
 * @property string $id
 * @property TipoRelatorio $tipo
 * @property DisponibilidadeRelatorio $disponibilidade
 * @property array<string, mixed>|null $filtros
 * @property array<string, mixed>|null $datas
 * @property list<string>|null $papeis_visiveis
 */
class Relatorio extends Model
{
    use DaEmpresa;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'relatorios';

    protected $fillable = [
        'tenant_id', 'criado_por', 'nome', 'descricao', 'tipo',
        'disponibilidade', 'estado', 'filtros', 'datas', 'papeis_visiveis',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoRelatorio::class,
            'disponibilidade' => DisponibilidadeRelatorio::class,
            'filtros' => 'array',
            'datas' => 'array',
            'papeis_visiveis' => 'array',
        ];
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Acesso::modeloDoUtilizador(), 'criado_por');
    }

    /** Os blocos, pela ordem em que aparecem no quadro. */
    public function blocos(): HasMany
    {
        return $this->hasMany(BlocoDeRelatorio::class, 'relatorio_id')->orderBy('ordem');
    }

    /** As execucoes que deram ficheiro, da mais recente para a mais antiga. */
    public function corridas(): HasMany
    {
        return $this->hasMany(CorridaDeRelatorio::class, 'relatorio_id')->latest();
    }

    public function agendamentos(): HasMany
    {
        return $this->hasMany(AgendamentoDeRelatorio::class, 'relatorio_id');
    }

    public const RASCUNHO = 'rascunho';

    public const PUBLICADO = 'publicado';

    public function eRascunho(): bool
    {
        return $this->estado === self::RASCUNHO;
    }

    public function ePrivado(): bool
    {
        return $this->disponibilidade === DisponibilidadeRelatorio::Privado;
    }

    /** Da escola ou visivel para os papeis: as duas que nao sao privadas. */
    public function ePartilhado(): bool
    {
        return in_array($this->disponibilidade, self::disponibilidadesPartilhadas(), true);
    }

    /** @return list<DisponibilidadeRelatorio> */
    public static function disponibilidadesPartilhadas(): array
    {
        return [DisponibilidadeRelatorio::Instituicao, DisponibilidadeRelatorio::Papeis];
    }

    /**
     * So ha restricao por papel quando a disponibilidade e mesmo "Visivel
     * para os papeis" E ha papeis escolhidos: uma lista vazia nunca tranca
     * ninguem, e vale o mesmo que "Da escola".
     */
    public function temRestricaoDePapeis(): bool
    {
        return $this->disponibilidade === DisponibilidadeRelatorio::Papeis
            && $this->papeisVisiveisIds() !== [];
    }

    /** @return list<int> */
    public function papeisVisiveisIds(): array
    {
        return collect((array) ($this->papeis_visiveis ?? []))
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Se esta conta o pode ver, sem olhar aos dominios dos blocos: essa parte
     * decide-se bloco a bloco, no AutorizaLinhaDeRelatorio.
     *
     * Privado, so quem o fez. Partilhado, quem tiver um dos papeis escolhidos,
     * ou toda a gente quando nao se escolheu nenhum.
     */
    public function visivelPara(?Authenticatable $quem): bool
    {
        if ($quem === null) {
            return false;
        }

        if ($this->ePrivado()) {
            return (string) $this->criado_por === (string) $quem->getAuthIdentifier();
        }

        if (! $this->temRestricaoDePapeis()) {
            return true;
        }

        return array_intersect($this->papeisVisiveisIds(), Acesso::papeisDe($quem)) !== [];
    }
}
