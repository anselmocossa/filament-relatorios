<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\Automatica;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\QueryBuilder\Constraints\BooleanConstraint;
use Filament\QueryBuilder\Constraints\Constraint;
use Filament\QueryBuilder\Constraints\DateConstraint;
use Filament\QueryBuilder\Constraints\NumberConstraint;
use Filament\QueryBuilder\Constraints\SelectConstraint;
use Filament\QueryBuilder\Constraints\TextConstraint;
use Filament\Relatorios\Acesso;
use Filament\Relatorios\Motor\DecideOAcesso;
use Filament\Relatorios\Motor\DefinicaoDeDominio;
use Filament\Relatorios\Motor\DTO\ColunaDeData;
use Filament\Relatorios\Motor\DTO\DimensaoDeRelatorio;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;
use Filament\Relatorios\Motor\TemModelo;
use Filament\Relatorios\Sql\Dialecto;
use Filament\Resources\Resource;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Um ecra do painel como fonte de dados: as colunas da lista do ecra viram
 * categorias, medidas e datas; a consulta e a do ecra (getEloquentQuery) mais
 * a empresa; ve-a quem pode abrir o ecra.
 *
 * O motor nao sabe que ela e automatica: e uma DefinicaoDeDominio como as
 * declaradas.
 */
final class FonteAutomatica implements DecideOAcesso, DefinicaoDeDominio, TemModelo
{
    public const PREFIXO = 'auto:';

    /** Onde ficam os ecras que nao estao num grupo do menu. */
    public const SEM_GRUPO = 'Outros ecrãs';

    private const UNIDADES = [
        'dia' => ['day', 'dia'],
        'semana' => ['week', 'semana'],
        'mes' => ['month', 'mês'],
        'ano' => ['year', 'ano'],
    ];

    /**
     * @param  class-string<resource>  $recurso
     * @param  list<ColunaDoEcra>  $colunas
     */
    public function __construct(
        private readonly string $recurso,
        private readonly array $colunas,
        private readonly bool $isolada = false,
    ) {}

    /** @return class-string<resource> */
    public function recurso(): string
    {
        return $this->recurso;
    }

    /** @return list<ColunaDoEcra> */
    public function colunas(): array
    {
        return $this->colunas;
    }

    public function chave(): string
    {
        return self::chaveDe($this->recurso);
    }

    /** @param  class-string<resource>  $recurso */
    public static function chaveDe(string $recurso): string
    {
        return self::PREFIXO.$recurso::getSlug();
    }

    public function rotulo(): string
    {
        return self::texto($this->recurso::getNavigationLabel());
    }

    public function descricao(): string
    {
        return 'Os dados do ecrã «'.$this->rotulo().'», com as colunas que a lista mostra.';
    }

    /** O grupo do menu onde o ecra esta, para o passo da fonte do assistente. */
    public function grupo(): ?string
    {
        $grupo = $this->recurso::getNavigationGroup();

        return match (true) {
            $grupo === null => null,
            $grupo instanceof HasLabel => self::texto($grupo->getLabel()),
            $grupo instanceof BackedEnum => (string) $grupo->value,
            $grupo instanceof UnitEnum => $grupo->name,
            default => (string) $grupo,
        };
    }

    /** O grupo para mostrar: o do menu, ou o dos ecras sem grupo. */
    public function grupoParaMostrar(): string
    {
        return $this->grupo() ?? self::SEM_GRUPO;
    }

    /** O nome com o numero de colunas, como o assistente o mostra. */
    public function rotuloComColunas(): string
    {
        $total = count($this->colunas);

        return $this->rotulo().' · '.$total.($total === 1 ? ' coluna' : ' colunas');
    }

    public function icone(): string
    {
        $icone = $this->recurso::getNavigationIcon();

        if ($icone instanceof Heroicon) {
            return 'heroicon-'.$icone->value;
        }

        return is_string($icone) && $icone !== '' ? $icone : 'heroicon-o-table-cells';
    }

    public function modulo(): UnitEnum|string|null
    {
        return null;
    }

    /** Informativa: quem decide e o podeVer, pela regra do ecra. */
    public function permissao(): string
    {
        return 'ViewAny:'.class_basename($this->modelo());
    }

    /** @return class-string<Model> */
    public function modelo(): string
    {
        return $this->recurso::getModel();
    }

    /**
     * Ve a fonte quem pode abrir o ecra: o canViewAny do recurso, com a conta
     * posta no guarda do Filament enquanto se pergunta (nos trabalhos de
     * fundo nao ha sessao).
     */
    public function podeVer(?Authenticatable $quem): bool
    {
        if (! Acesso::eUtilizador($quem)) {
            return false;
        }

        if (Acesso::podeTudo($quem)) {
            return true;
        }

        $guarda = Filament::auth();
        $anterior = $guarda->hasUser() ? $guarda->user() : null;

        if ($anterior !== null && $anterior->getAuthIdentifier() === $quem->getAuthIdentifier()) {
            return $this->recurso::canViewAny();
        }

        $guarda->setUser($quem);

        try {
            return $this->recurso::canViewAny();
        } finally {
            $anterior !== null ? $guarda->setUser($anterior) : $guarda->forgetUser();
        }
    }

    public function dimensoes(): array
    {
        $dimensoes = [];

        foreach ($this->dePapel(ColunaDoEcra::CATEGORIA) as $coluna) {
            $dimensoes[$coluna->chave()] = new DimensaoDeRelatorio(
                chave: $coluna->chave(),
                rotulo: $coluna->rotulo,
                coluna: $coluna->coluna,
                rotuloDeRelacao: $coluna->relacao,
                rotulosDosValores: $coluna->rotulosDosValores,
                rotuloVazio: $coluna->relacao !== null ? $coluna->relacao->rotuloVazio : 'Sem valor',
            );
        }

        $driver = $this->driver();

        foreach ($this->dePapel(ColunaDoEcra::DATA) as $coluna) {
            foreach (self::UNIDADES as $sufixo => [$unidade, $nome]) {
                $chave = $coluna->chave().'_'.$sufixo;
                $dimensoes[$chave] = new DimensaoDeRelatorio(
                    chave: $chave,
                    rotulo: "{$coluna->rotulo} ({$nome})",
                    coluna: $coluna->coluna,
                    tipo: DimensaoDeRelatorio::TEMPORAL,
                    expressaoDoSelect: Dialecto::truncarData($unidade, $coluna->coluna, $driver),
                );
            }
        }

        return $dimensoes;
    }

    public function metricas(): array
    {
        $metricas = [
            'contagem' => new MetricaDeRelatorio('contagem', 'Contagem', $this->instancia()->getKeyName(), [MetricaDeRelatorio::CONTAR]),
        ];

        foreach ($this->dePapel(ColunaDoEcra::MEDIDA) as $coluna) {
            $metricas[$coluna->chave()] ??= new MetricaDeRelatorio($coluna->chave(), $coluna->rotulo, $coluna->coluna, [
                MetricaDeRelatorio::SOMA,
                MetricaDeRelatorio::MEDIA,
                MetricaDeRelatorio::MINIMO,
                MetricaDeRelatorio::MAXIMO,
            ]);
        }

        return $metricas;
    }

    public function relacoes(): array
    {
        return [];
    }

    public function camposCalculaveis(): array
    {
        return array_keys($this->metricas());
    }

    public function colunasDeData(): array
    {
        $datas = [];

        foreach ($this->dePapel(ColunaDoEcra::DATA) as $coluna) {
            $datas[$coluna->chave()] = new ColunaDeData($coluna->chave(), $coluna->rotulo, $coluna->coluna);
        }

        return $datas;
    }

    public function colunasDoDetalhe(): array
    {
        $colunas = [];

        foreach ($this->colunas as $coluna) {
            $colunas[$coluna->nome] = $coluna->rotulo;
        }

        return $colunas;
    }

    /**
     * A consulta do ecra, sem ordem, sem select e sem relacoes carregadas (o
     * motor poe as suas), mais a empresa quando a tabela a tem.
     */
    public function consultaBase(string $tenantId): Builder
    {
        $consulta = $this->recurso::getEloquentQuery();
        $consulta->reorder();
        $consulta->setEagerLoads([]);
        $consulta->getQuery()->columns = null;

        if ($this->isolada) {
            $consulta->where($consulta->getModel()->qualifyColumn('tenant_id'), $tenantId);
        }

        return $consulta;
    }

    public function restricoes(): array
    {
        $restricoes = [];

        foreach ($this->colunas as $coluna) {
            $restricao = $this->restricaoDe($coluna);

            if ($restricao !== null) {
                $restricoes[] = $restricao;
            }
        }

        return $restricoes;
    }

    private function restricaoDe(ColunaDoEcra $coluna): ?Constraint
    {
        $chave = $coluna->chave();

        $restricao = match ($coluna->tipo) {
            ColunaDoEcra::NUMERO => NumberConstraint::make($chave),
            ColunaDoEcra::DATA => DateConstraint::make($chave),
            ColunaDoEcra::BOOLEANO => BooleanConstraint::make($chave),
            ColunaDoEcra::LISTA => SelectConstraint::make($chave)->options($coluna->rotulosDosValores ?? [])->multiple(),
            ColunaDoEcra::TEXTO, ColunaDoEcra::RELACAO => TextConstraint::make($chave),
            default => null,
        };

        if ($restricao === null) {
            return null;
        }

        $restricao->label($coluna->rotulo);

        if ($coluna->tipo === ColunaDoEcra::RELACAO) {
            [$relacao, $atributo] = explode('.', $coluna->nome, 2);

            return $restricao->relationship($relacao, $atributo);
        }

        return $restricao->attribute($coluna->coluna);
    }

    /** @return list<ColunaDoEcra> */
    private function dePapel(string $papel): array
    {
        return array_values(array_filter($this->colunas, fn (ColunaDoEcra $coluna): bool => $coluna->papel === $papel));
    }

    private function instancia(): Model
    {
        return app($this->modelo());
    }

    private function driver(): string
    {
        return Dialecto::driver($this->instancia()->getConnectionName());
    }

    private static function texto(string|Htmlable|null $texto): string
    {
        if ($texto instanceof Htmlable) {
            return trim(strip_tags($texto->toHtml()));
        }

        return trim((string) $texto);
    }
}
