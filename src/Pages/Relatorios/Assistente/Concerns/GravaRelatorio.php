<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Assistente\Concerns;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Relatorios\Enums\DisponibilidadeRelatorio;
use Filament\Relatorios\Enums\TipoRelatorio;
use Filament\Relatorios\Models\BlocoDeRelatorio;
use Filament\Relatorios\Models\Relatorio;
use Filament\Relatorios\Pages\Relatorios\AssistenteDeRelatorio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A gravacao: uma transaccao que substitui o relatorio e TODOS os blocos.
 * Apaga e recria os blocos em vez de comparar um a um, porque o id de um
 * bloco ainda nao e referido por mais nada; quando deixar de ser verdade,
 * muda-se aqui.
 */
trait GravaRelatorio
{
    protected function gravarRascunhoAction(): Action
    {
        return Action::make('gravar_rascunho')
            ->label('Gravar rascunho')
            ->color('gray')
            ->icon('heroicon-o-bookmark')
            ->action(fn () => $this->gravar(Relatorio::RASCUNHO, validarTudo: false));
    }

    protected function publicarAction(): Action
    {
        return Action::make('publicar')
            ->label('Publicar relatório')
            ->color('success')
            ->icon('heroicon-o-check-circle')
            ->action(fn () => $this->gravar(Relatorio::PUBLICADO, validarTudo: true));
    }

    /**
     * Com validarTudo a falso (rascunho) so se exige o nome: o resto valida-se
     * passo a passo ao navegar. Com validarTudo a verdade (publicar) corre o
     * formulario inteiro, incluindo passos que a pessoa nunca visitou.
     */
    protected function gravar(string $estado, bool $validarTudo): void
    {
        if ($validarTudo) {
            $this->form->validate();
        }

        $estadoDoForm = $this->form->getState();

        if (blank($estadoDoForm['nome'] ?? null)) {
            Notification::make()
                ->title('Dá um nome ao relatório antes de gravar')
                ->danger()
                ->send();

            return;
        }

        // "Pelo menos um bloco" so trava a PUBLICACAO: o rascunho existe para
        // nao se perder trabalho a meio. Verificacao a mao e nao minItems(1)
        // no esquema, que validaria sempre, mesmo sem validar o formulario.
        $blocos = $this->blocosComTipoResolvido($estadoDoForm);

        if ($estado === Relatorio::PUBLICADO && $blocos->isEmpty()) {
            Notification::make()
                ->title('Acrescenta pelo menos um bloco antes de publicar')
                ->danger()
                ->send();

            return;
        }

        $escola = $this->empresa();
        $quem = auth()->user();

        $relatorio = DB::transaction(function () use ($estadoDoForm, $estado, $escola, $quem): Relatorio {
            $blocos = $this->blocosComTipoResolvido($estadoDoForm);

            $dominios = $this->dominiosUsados($blocos->all());
            $misturados = count($dominios) > 1;

            $relatorio = $this->registo ?? new Relatorio;
            $relatorio->fill([
                'tenant_id' => $escola,
                'criado_por' => $relatorio->exists ? $relatorio->criado_por : $quem?->getAuthIdentifier(),
                'nome' => $estadoDoForm['nome'],
                'descricao' => $estadoDoForm['descricao'] ?? null,
                'tipo' => $estadoDoForm['tipo'] ?? TipoRelatorio::Painel->value,
                'disponibilidade' => $estadoDoForm['disponibilidade'] ?? DisponibilidadeRelatorio::Privado->value,
                'papeis_visiveis' => $this->papeisParaGravar($estadoDoForm),
                'estado' => $estado,
                // Dominios misturados: nenhum filtro de relatorio e coerente
                // entre dados diferentes. Fica vazio, que cada dominio ja
                // levou o seu para os filtros do bloco.
                'filtros' => $misturados ? [] : (array) ($estadoDoForm['filtros_relatorio'] ?? []),
                'datas' => $this->datasParaGravar((array) ($estadoDoForm['datas'] ?? []), $dominios),
            ]);
            $relatorio->save();

            $relatorio->blocos()->delete();

            foreach ($blocos->values() as $indice => $bloco) {
                $dominio = $bloco['dominio'] ?? null;

                BlocoDeRelatorio::create([
                    'tenant_id' => $escola,
                    'relatorio_id' => $relatorio->getKey(),
                    'ordem' => $indice,
                    'tipo' => $bloco['tipo'],
                    'dominio' => $dominio ?? '',
                    'titulo' => $bloco['titulo'] ?? null,
                    'config' => $this->configuracaoFinalDoBloco($bloco),
                    'filtros' => ($misturados && $dominio !== null)
                        ? (array) ($estadoDoForm['filtros_por_dominio'][$dominio] ?? [])
                        : [],
                    'colunas_do_detalhe' => $dominio !== null ? (array) ($estadoDoForm['detalhe_por_dominio'][$dominio] ?? []) : [],
                ]);
            }

            return $relatorio;
        });

        $this->registo = $relatorio->fresh('blocos');

        Notification::make()
            ->title($estado === Relatorio::RASCUNHO ? 'Rascunho gravado' : 'Relatório publicado')
            ->success()
            ->send();

        $this->redirect(AssistenteDeRelatorio::getUrl(['relatorio' => $relatorio->getKey()]));
    }

    /**
     * So se gravam papeis quando a disponibilidade e mesmo a terceira opcao;
     * qualquer outra grava uma lista vazia, nunca um valor antigo repescado do
     * estado do Livewire.
     *
     * @param  array<string, mixed>  $estado
     * @return list<int>
     */
    protected function papeisParaGravar(array $estado): array
    {
        if (($estado['disponibilidade'] ?? null) !== DisponibilidadeRelatorio::Papeis->value) {
            return [];
        }

        return array_values(array_map(
            fn (mixed $id): int => (int) $id,
            (array) ($estado['papeis_visiveis'] ?? []),
        ));
    }

    /**
     * @param  array<string, mixed>  $datas
     * @param  list<string>  $dominios
     * @return array<string, mixed>
     */
    protected function datasParaGravar(array $datas, array $dominios): array
    {
        $periodo = $datas['periodo'] ?? null;

        if (blank($periodo)) {
            return [];
        }

        $colunas = [];

        foreach ($dominios as $chave) {
            $dominio = $this->dominioDe($chave);

            if ($dominio === null) {
                continue;
            }

            $declaradas = array_keys($dominio->colunasDeData());
            $escolhida = $datas['colunas'][$chave] ?? ($declaradas[0] ?? null);

            if ($escolhida !== null) {
                $colunas[$chave] = $escolhida;
            }
        }

        return [
            'periodo' => $periodo,
            'de' => $datas['de'] ?? null,
            'ate' => $datas['ate'] ?? null,
            'colunas' => $colunas,
        ];
    }

    /**
     * Os blocos com o tipo sempre resolvido: cobre o caso do campo escondido
     * (relatorio de tipo simples) que por alguma razao nao desidratou.
     *
     * @param  array<string, mixed>  $estado
     * @return Collection<int, array<string, mixed>>
     */
    protected function blocosComTipoResolvido(array $estado): Collection
    {
        $tipoDoRelatorio = $estado['tipo'] ?? null;

        return collect((array) ($estado['blocos'] ?? []))
            ->filter(fn (mixed $bloco): bool => is_array($bloco))
            ->map(function (array $bloco) use ($tipoDoRelatorio): array {
                $bloco['tipo'] = $bloco['tipo'] ?? $this->tipoDeBlocoDoRelatorio($tipoDoRelatorio);

                return $bloco;
            })
            ->filter(fn (array $bloco): bool => filled($bloco['tipo'] ?? null))
            ->values();
    }
}
