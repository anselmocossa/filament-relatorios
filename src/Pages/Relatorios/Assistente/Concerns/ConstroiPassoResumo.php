<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Assistente\Concerns;

use Filament\Relatorios\Enums\DisponibilidadeRelatorio;
use Filament\Relatorios\Enums\TipoRelatorio;
use Filament\Relatorios\Textos;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;

/**
 * Passo 7, resumo. Quem ve e campo so no passo 1; aqui e so recapitulado em
 * leitura, para nao haver dois campos editaveis com a mesma chave em dois
 * passos do mesmo assistente.
 *
 * Gravar e publicar sao accoes do CABECALHO, nao o botao do proprio
 * assistente: nesta casa nao se mete HTML cru para submeter.
 */
trait ConstroiPassoResumo
{
    protected function passoResumo(): Step
    {
        return Step::make('Resumo')
            ->icon('heroicon-o-clipboard-document-check')
            ->schema(fn (Get $get): array => [
                Grid::make(1)->schema($this->linhasDoResumo($get)),
            ]);
    }

    /** @return list<Text> */
    private function linhasDoResumo(Get $get): array
    {
        $blocos = (array) ($get('blocos') ?? []);
        $dominios = $this->dominiosUsados($blocos);
        $nomes = collect($dominios)->map(fn (string $d): string => $this->dominioDe($d)?->rotulo() ?? $d)->implode(', ');

        $disponibilidade = $get('disponibilidade');
        $papeis = (array) ($get('papeis_visiveis') ?? []);

        $quemVe = match (true) {
            $disponibilidade === DisponibilidadeRelatorio::Papeis->value && $papeis !== [] => 'Os papéis escolhidos ('.count($papeis).'); quem o fez e quem gere vêem sempre',
            $disponibilidade === DisponibilidadeRelatorio::Papeis->value => 'Os papéis escolhidos (nenhum: vê quem tiver acesso aos dados usados)',
            $disponibilidade === DisponibilidadeRelatorio::Instituicao->value => 'A '.Textos::empresa().', quem tiver acesso aos dados usados',
            default => 'Só eu',
        };

        $tipo = match ($get('tipo')) {
            TipoRelatorio::Tabela->value => 'Tabela',
            TipoRelatorio::Grafico->value => 'Gráfico',
            TipoRelatorio::Historia->value => 'História',
            default => 'Painel',
        };

        $linhas = [
            'Nome: '.(string) ($get('nome') ?: '(por preencher)'),
            'Tipo: '.$tipo,
            'Blocos: '.count($blocos),
            'Dados: '.($nomes !== '' ? $nomes : 'sem dados'),
            'Quem vê: '.$quemVe,
        ];

        return collect($linhas)->map(fn (string $linha): Text => Text::make($linha))->all();
    }
}
