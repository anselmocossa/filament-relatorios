<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Assistente\Concerns;

use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Relatorios\Enums\DisponibilidadeRelatorio;
use Filament\Relatorios\Enums\TipoRelatorio;
use Filament\Relatorios\Textos;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Spatie\Permission\Models\Role;

/**
 * Passo 1, informacao geral: nome, descricao, tipo e quem ve. A
 * disponibilidade volta a aparecer no passo do resumo, mas so como leitura,
 * nunca como segundo campo com a mesma chave.
 *
 * Quem ve tem TRES opcoes, e so a terceira mostra a lista de papeis. Lista
 * vazia vale o mesmo que "da escola": vazio nunca tranca ninguem.
 */
trait ConstroiPassoGeral
{
    protected function passoInformacaoGeral(): Step
    {
        return Step::make('Informação geral')
            ->icon('heroicon-o-information-circle')
            ->schema([
                TextInput::make('nome')
                    ->label('Nome')
                    ->required()
                    ->maxLength(120)
                    ->placeholder('Alunos por sexo'),

                Textarea::make('descricao')
                    ->label('Descrição')
                    ->rows(2)
                    ->maxLength(500),

                Select::make('tipo')
                    ->label('Tipo')
                    ->options([
                        TipoRelatorio::Tabela->value => 'Tabela',
                        TipoRelatorio::Grafico->value => 'Gráfico',
                        TipoRelatorio::Painel->value => 'Painel (vários blocos)',
                        TipoRelatorio::Historia->value => 'História (blocos com texto)',
                    ])
                    ->default(TipoRelatorio::Painel->value)
                    ->native(false)
                    ->live()
                    ->required()
                    ->helperText('Tabela e Gráfico fazem um relatório de um bloco só. Painel e História levam vários.')
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                        $this->aplicarTipoDoRelatorioAosBlocos($get, $set, $state);
                    }),

                Radio::make('disponibilidade')
                    ->label('Quem vê')
                    ->options([
                        DisponibilidadeRelatorio::Privado->value => 'Só eu',
                        DisponibilidadeRelatorio::Instituicao->value => 'A '.Textos::empresa().', quem tiver acesso aos dados usados',
                        DisponibilidadeRelatorio::Papeis->value => 'Os papéis que eu escolher',
                    ])
                    ->default(DisponibilidadeRelatorio::Privado->value)
                    ->inline()
                    ->live()
                    ->required(),

                Select::make('papeis_visiveis')
                    ->label('Visível para os papéis')
                    ->options(fn (): array => $this->opcoesDePapeis())
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->native(false)
                    ->visible(fn (Get $get): bool => $get('disponibilidade') === DisponibilidadeRelatorio::Papeis->value)
                    ->helperText('Vazio: vê quem tiver acesso aos dados usados.'),
            ]);
    }

    /** @return array<int, string> */
    protected function opcoesDePapeis(): array
    {
        return Role::query()
            ->where('name', '!=', 'super_admin')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
