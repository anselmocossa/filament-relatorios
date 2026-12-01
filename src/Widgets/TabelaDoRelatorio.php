<?php

declare(strict_types=1);

namespace Filament\Relatorios\Widgets;

use Filament\Relatorios\Servicos\DesenhadorDeBlocos;
use Filament\Relatorios\Widgets\Concerns\ConstroiBlocoDesenhavel;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use RuntimeException;

/**
 * A tabela de um bloco. Fica com o TableWidget do Filament e nao com um
 * componente proprio: o Table::records() aceita dados fora do Eloquent em
 * qualquer anfitriao, e o motor devolve uma lista de arrays, nunca um
 * Builder. E o mesmo padrao da pre-visualizacao da troca de dados.
 *
 * Sem paginacao: o tecto vem do limite do BlocoDesenhavel (500 fora do
 * assistente, 50 dentro dele).
 */
class TabelaDoRelatorio extends BaseWidget
{
    use ConstroiBlocoDesenhavel;

    protected static bool $isLazy = true;

    protected int|string|array $columnSpan = 'full';

    /** @var array<string, mixed>|null */
    private ?array $desenhado = null;

    public function table(Table $table): Table
    {
        $payload = $this->payload();
        $colunas = $payload['columns'] ?? [];
        $categorias = array_fill_keys((array) ($payload['categorias'] ?? []), true);

        return $table
            ->heading($payload['heading'] ?? null)
            ->records(fn (): array => $payload['rows'] ?? [])
            ->paginated(false)
            ->columns(collect($colunas)
                ->map(fn (string $rotulo, string $chave): TextColumn => TextColumn::make($chave)
                    ->label($rotulo)
                    ->formatStateUsing(fn (mixed $state): string => self::celula($chave, $state, isset($categorias[$chave])))
                    ->alignEnd(fn (): bool => ! isset($categorias[$chave]) && self::colunaNumerica($chave, $payload['rows'] ?? []))
                    ->toggleable($this->configuracao === null))
                ->values()
                ->all())
            ->emptyStateHeading('Sem dados para esta configuração')
            ->emptyStateDescription('Muda o domínio, o agrupamento ou os filtros do bloco.')
            ->emptyStateIcon('heroicon-o-table-cells');
    }

    /**
     * Texto à esquerda. Um número, à direita. A amostra é a primeira célula
     * preenchida da coluna.
     *
     * @param  list<array<string, mixed>>  $linhas
     */
    private static function colunaNumerica(string $chave, array $linhas): bool
    {
        foreach ($linhas as $linha) {
            $valor = $linha[$chave] ?? null;

            if ($valor === null || $valor === '') {
                continue;
            }

            return is_numeric($valor);
        }

        return false;
    }

    /**
     * Uma medida numerica sai com espaco nos milhares e virgula decimal. Uma
     * categoria (ano, turma, numero de aluno) sai como vem.
     */
    public static function celula(string $chave, mixed $state, bool $categoria = false): string
    {
        if ($chave === 'dimensao' || $categoria) {
            return $state === null ? 'sem dados' : (string) $state;
        }

        if (! is_numeric($state)) {
            return (string) ($state ?? 'sem dados');
        }

        $valor = (float) $state;

        return floor($valor) === $valor
            ? number_format($valor, 0, ',', ' ')
            : number_format($valor, 2, ',', ' ');
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        if ($this->desenhado !== null) {
            return $this->desenhado;
        }

        $bloco = $this->blocoDesenhavel();

        if ($bloco === null) {
            return $this->desenhado = ['columns' => [], 'rows' => [], 'heading' => null];
        }

        try {
            return $this->desenhado = app(DesenhadorDeBlocos::class)->tabela($bloco);
        } catch (RuntimeException) {
            return $this->desenhado = ['columns' => [], 'rows' => [], 'heading' => null];
        }
    }
}
