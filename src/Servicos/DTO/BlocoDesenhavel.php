<?php

declare(strict_types=1);

namespace Filament\Relatorios\Servicos\DTO;

use Filament\Relatorios\Models\BlocoDeRelatorio;

/**
 * Poe as DUAS origens de um bloco na mesma forma: um bloco ja gravado (a
 * pagina do relatorio) ou a configuracao ainda por gravar (o assistente, a
 * pre-visualizar enquanto se constroi). O DesenhadorDeBlocos desenha sem
 * saber qual das duas deu origem aos dados.
 *
 * A forma do array aceite por deConfiguracao(), que e tambem o formato da
 * `configuracao` que os widgets recebem:
 *
 * [
 *     'dominio' => string,                       // obrigatorio
 *     'tipo' => 'grafico'|'tabela'|'numero',     // obrigatorio
 *     'titulo' => ?string,
 *     'config' => array,                          // como em BlocoDeRelatorio::$config
 *     'filtros' => list<array{type,data}>,
 *     'filtros_relatorio' => list<array{type,data}>,
 *     'datas' => array{periodo?: string, de?: string, ate?: string, colunas?: array<string,string>},
 *     'limite' => int,                            // omisso: 50
 * ]
 */
final class BlocoDesenhavel
{
    /**
     * @param  array<string, mixed>  $config
     * @param  list<array{type: string, data: array<string, mixed>}>  $filtrosDoBloco
     * @param  list<array{type: string, data: array<string, mixed>}>  $filtrosDoRelatorio
     * @param  array<string, mixed>  $datas
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $dominio,
        public readonly string $tipo,
        public readonly ?string $titulo,
        public readonly array $config,
        public readonly array $filtrosDoBloco,
        public readonly array $filtrosDoRelatorio,
        public readonly array $datas,
        public readonly int $limite,
    ) {}

    /**
     * Bloco ja gravado, com o relatorio carregado: a cascata dos filtros vem
     * do relatorio dono. Tecto generoso, porque nao e pre-visualizacao.
     */
    public static function doModelo(BlocoDeRelatorio $bloco, int $limite = 500): self
    {
        $bloco->loadMissing('relatorio');

        return new self(
            tenantId: $bloco->tenant_id,
            dominio: $bloco->dominio,
            tipo: $bloco->tipo->value,
            titulo: $bloco->titulo,
            config: $bloco->config ?? [],
            filtrosDoBloco: $bloco->filtros ?? [],
            filtrosDoRelatorio: $bloco->relatorio?->filtros ?? [],
            datas: $bloco->relatorio?->datas ?? [],
            limite: $limite,
        );
    }

    /**
     * Assistente: nada esta gravado, o proprio array traz tudo. Tecto
     * apertado por omissao, que a pre-visualizacao corre a cada tecla.
     *
     * @param  array<string, mixed>  $configuracao
     */
    public static function deConfiguracao(string $tenantId, array $configuracao): self
    {
        return new self(
            tenantId: $tenantId,
            dominio: (string) ($configuracao['dominio'] ?? ''),
            tipo: (string) ($configuracao['tipo'] ?? ''),
            titulo: $configuracao['titulo'] ?? null,
            config: (array) ($configuracao['config'] ?? []),
            filtrosDoBloco: (array) ($configuracao['filtros'] ?? []),
            filtrosDoRelatorio: (array) ($configuracao['filtros_relatorio'] ?? []),
            datas: (array) ($configuracao['datas'] ?? []),
            limite: (int) ($configuracao['limite'] ?? 50),
        );
    }
}
