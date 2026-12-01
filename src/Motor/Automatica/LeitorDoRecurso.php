<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\Automatica;

use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use ReflectionMethod;
use RuntimeException;
use Throwable;

/**
 * Le as colunas da lista de um ecra pela propria pagina de lista: a tabela e
 * montada como o Filament a monta (recurso mais pagina), e cada coluna passa
 * pelo classificador. Um ecra cuja tabela nao se monta fora do pedido fica de
 * fora e o motivo fica registado.
 */
final class LeitorDoRecurso
{
    /** @var array<class-string<resource>, string> */
    private array $falhas = [];

    public function __construct(private readonly ClassificadorDeColunas $classificador) {}

    /**
     * As colunas do ecra, pela ordem do ecra. Null quando o ecra nao se le.
     *
     * @param  class-string<resource>  $recurso
     * @param  list<string>  $escondidas
     * @return list<ColunaDoEcra>|null
     */
    public function colunas(string $recurso, array $escondidas = []): ?array
    {
        try {
            $tabela = $this->tabelaDe($recurso);
            /** @var Model $modelo */
            $modelo = app($recurso::getModel());
            $lidas = [];

            foreach ($tabela->getColumns() as $coluna) {
                if ($this->escondida($coluna)) {
                    continue;
                }

                $lida = $this->classificador->classificar($coluna, $modelo, $escondidas);

                if ($lida !== null) {
                    $lidas[] = $lida;
                }
            }

            return $lidas;
        } catch (Throwable $erro) {
            $this->falhas[$recurso] = $erro->getMessage();
            Log::warning("Relatorios: o ecra {$recurso} ficou fora da fonte automatica.", ['motivo' => $erro->getMessage()]);

            return null;
        }
    }

    /** @return array<class-string<resource>, string> os ecras que nao se leram e porque */
    public function falhas(): array
    {
        return $this->falhas;
    }

    /** @param  class-string<resource>  $recurso */
    public function paginaDeLista(string $recurso): ?string
    {
        $registo = $recurso::getPages()['index'] ?? null;

        if ($registo === null) {
            return null;
        }

        $pagina = $registo->getPage();

        return is_subclass_of($pagina, ListRecords::class) ? $pagina : null;
    }

    /** @param  class-string<resource>  $recurso */
    private function tabelaDe(string $recurso): Table
    {
        $pagina = $this->paginaDeLista($recurso);

        if ($pagina === null) {
            throw new RuntimeException('O ecrã não tem página de lista.');
        }

        /** @var ListRecords $instancia */
        $instancia = app($pagina);
        $montar = new ReflectionMethod($instancia, 'makeTable');

        return $instancia->table($montar->invoke($instancia));
    }

    /** Escondida no ecra (hidden, visible) para quem pede; na duvida, de fora. */
    private function escondida(mixed $coluna): bool
    {
        try {
            return $coluna->isHidden();
        } catch (Throwable) {
            return true;
        }
    }
}
