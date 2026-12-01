<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\DTO;

use Filament\Relatorios\Ligadores\RegraDeAprovacao;

/**
 * Um campo agregavel de um dominio: a "metrica" do assistente (soma, media,
 * contagem, minimo, maximo), sempre sobre uma coluna real declarada.
 */
final class MetricaDeRelatorio
{
    public const SOMA = 'soma';

    public const MEDIA = 'media';

    public const CONTAR = 'contar';

    public const MINIMO = 'minimo';

    public const MAXIMO = 'maximo';

    /** Conta valores diferentes da coluna, nao as linhas. */
    public const CONTAR_DISTINTOS = 'contar_distintos';

    /** Parte dos valores numericos que chegam ao limiar, em percentagem. */
    public const PERCENTAGEM = 'percentagem';

    /** Media das medias de cada aluno. Serve a turma, nao a lista de notas. */
    public const MEDIA_DOS_ALUNOS = 'media_dos_alunos';

    /** Percentagem de alunos aprovados pela regra da frequencia sem exame. */
    public const APROVACAO = 'aprovacao';

    /** @var list<string> */
    public const TODAS = [self::SOMA, self::MEDIA, self::CONTAR, self::MINIMO, self::MAXIMO];

    /** @var array<string, string> */
    public const ROTULOS = [
        self::SOMA => 'Soma',
        self::MEDIA => 'Média',
        self::CONTAR => 'Contagem',
        self::MINIMO => 'Mínimo',
        self::MAXIMO => 'Máximo',
        self::CONTAR_DISTINTOS => 'Quantos diferentes',
        self::PERCENTAGEM => 'Percentagem',
        self::MEDIA_DOS_ALUNOS => 'Média dos alunos',
        self::APROVACAO => 'Aprovação',
    ];

    /**
     * @param  list<string>  $agregacoes
     * @param  int|null  $limiar  o minimo que conta na percentagem (notas de 10 ou mais)
     */
    public function __construct(
        public readonly string $chave,
        public readonly string $rotulo,
        public readonly string $coluna,
        public readonly array $agregacoes = self::TODAS,
        public readonly ?int $limiar = null,
    ) {}

    public function permite(string $agregacao): bool
    {
        return in_array($agregacao, $this->agregacoesActivas(), true);
    }

    /**
     * As agregacoes declaradas, menos a Aprovacao quando o projecto nao ligou
     * uma RegraDeAprovacao: sem regra nao ha como a calcular.
     *
     * @return list<string>
     */
    public function agregacoesActivas(): array
    {
        if (! in_array(self::APROVACAO, $this->agregacoes, true) || app(RegraDeAprovacao::class)->disponivel()) {
            return $this->agregacoes;
        }

        return array_values(array_diff($this->agregacoes, [self::APROVACAO]));
    }

    /** @return array<string, string> */
    public function opcoesDeAgregacao(): array
    {
        $opcoes = [];

        foreach ($this->agregacoesActivas() as $agregacao) {
            $opcoes[$agregacao] = self::ROTULOS[$agregacao] ?? $agregacao;
        }

        return $opcoes;
    }
}
