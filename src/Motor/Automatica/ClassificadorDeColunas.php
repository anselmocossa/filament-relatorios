<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\Automatica;

use BackedEnum;
use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Ligadores\Omissao\EmpresaUnica;
use Filament\Relatorios\Motor\DTO\RotuloDeRelacao;
use Filament\Support\Contracts\HasLabel;
use Filament\Tables\Columns\Column;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use ReflectionProperty;
use Throwable;

/**
 * Decide o que cada coluna do ecra pode ser no relatorio, pelo que o ecra faz
 * com ela (dinheiro, numero, etiqueta, data, pesquisa) e pelo tipo da coluna
 * na base. Falha fechada: uma coluna que nao se consegue ler fica de fora.
 *
 * Ficam de fora: as colunas que o ecra calcula (state), os atributos
 * escondidos do modelo ($hidden), as escondidas no config, as que a tabela
 * nao tem (acessores, contagens), os json e as relacoes que nao sejam
 * belongsTo de um nivel.
 */
final class ClassificadorDeColunas
{
    private const INTEIROS = ['int', 'int2', 'int4', 'int8', 'integer', 'bigint', 'smallint', 'tinyint', 'mediumint', 'serial', 'bigserial', 'smallserial'];

    private const DECIMAIS = ['numeric', 'decimal', 'float', 'float4', 'float8', 'double', 'double precision', 'real', 'money', 'smallmoney'];

    private const DATAS = ['date', 'datetime', 'datetime2', 'smalldatetime', 'datetimeoffset', 'timestamp', 'timestamptz'];

    private const BOOLEANOS = ['bool', 'boolean', 'bit'];

    private const TEXTOS = ['varchar', 'nvarchar', 'char', 'nchar', 'bpchar', 'character varying', 'character', 'text', 'ntext', 'mediumtext', 'longtext', 'tinytext', 'citext', 'string', 'enum'];

    private const IDENTIFICADORES = ['uuid', 'uniqueidentifier', 'ulid'];

    private const FORA = ['json', 'jsonb', 'bytea', 'blob', 'binary', 'varbinary', 'image', 'xml', 'geometry', 'geography'];

    private const CASTS_DE_DATA = ['date', 'datetime', 'immutable_date', 'immutable_datetime', 'timestamp'];

    private const CASTS_BOOLEANOS = ['bool', 'boolean'];

    /** @var array<string, array<string, string>> tipos das colunas por ligacao e tabela */
    private array $tipos = [];

    /** @param  list<string>  $escondidas */
    public function classificar(Column $coluna, Model $modelo, array $escondidas = []): ?ColunaDoEcra
    {
        $nome = $coluna->getName();

        if (in_array($nome, $escondidas, true) || $this->temEstadoProprio($coluna)) {
            return null;
        }

        $rotulo = $this->rotulo($coluna);

        if (str_contains($nome, '.')) {
            return $this->daRelacao($nome, $rotulo, $modelo);
        }

        if (! $this->eIdentificador($nome) || in_array($nome, $modelo->getHidden(), true)) {
            return null;
        }

        $tipo = $this->tipoNaBase($modelo, $nome);

        if ($tipo === null || in_array($tipo, self::FORA, true)) {
            return null;
        }

        $cast = $this->castDe($modelo, $nome);

        if (in_array($tipo, self::DATAS, true) || in_array($cast, self::CASTS_DE_DATA, true)) {
            return new ColunaDoEcra($nome, $rotulo, ColunaDoEcra::DATA, $nome, ColunaDoEcra::DATA);
        }

        if (in_array($tipo, self::BOOLEANOS, true) || in_array($cast, self::CASTS_BOOLEANOS, true) || $this->eColunaBooleana($coluna)) {
            return new ColunaDoEcra($nome, $rotulo, ColunaDoEcra::CATEGORIA, $nome, ColunaDoEcra::BOOLEANO, rotulosDosValores: [
                '1' => 'Sim', 'true' => 'Sim', '0' => 'Não', 'false' => 'Não', '' => 'Não',
            ]);
        }

        $rotulosDoEnum = $this->rotulosDoEnum($cast);

        if ($rotulosDoEnum !== null) {
            return new ColunaDoEcra($nome, $rotulo, ColunaDoEcra::CATEGORIA, $nome, ColunaDoEcra::LISTA, rotulosDosValores: $rotulosDoEnum);
        }

        if (in_array($tipo, self::DECIMAIS, true)) {
            return new ColunaDoEcra($nome, $rotulo, ColunaDoEcra::MEDIDA, $nome, ColunaDoEcra::NUMERO);
        }

        if (in_array($tipo, self::INTEIROS, true)) {
            // Um inteiro so e medida quando o ecra o trata como quantia; um
            // numero sem formato (codigo, chave, ano) fica no detalhe.
            $medida = ! $this->eChave($nome, $modelo) && $this->eQuantia($coluna);

            return new ColunaDoEcra($nome, $rotulo, $medida ? ColunaDoEcra::MEDIDA : ColunaDoEcra::DETALHE, $nome, ColunaDoEcra::NUMERO);
        }

        if (in_array($tipo, self::IDENTIFICADORES, true)) {
            return new ColunaDoEcra($nome, $rotulo, ColunaDoEcra::DETALHE, $nome, ColunaDoEcra::OUTRO);
        }

        if (in_array($tipo, self::TEXTOS, true)) {
            // Texto pesquisavel e unico por linha (codigo, nome, referencia):
            // agrupar por ele da uma linha por registo. Fica no detalhe, salvo
            // se o ecra o mostra como etiqueta.
            $papel = $this->eEtiqueta($coluna) || ! $coluna->isSearchable() ? ColunaDoEcra::CATEGORIA : ColunaDoEcra::DETALHE;

            return new ColunaDoEcra($nome, $rotulo, $papel, $nome, ColunaDoEcra::TEXTO);
        }

        return new ColunaDoEcra($nome, $rotulo, ColunaDoEcra::DETALHE, $nome, ColunaDoEcra::OUTRO);
    }

    /**
     * Se a tabela do modelo tem a coluna da empresa e o projecto tem mais do
     * que uma: as consultas e as relacoes filtram por ela de forma explicita.
     */
    public function isolada(Model $modelo): bool
    {
        return ! app(Empresa::class) instanceof EmpresaUnica
            && $this->tipoNaBase($modelo, 'tenant_id') !== null;
    }

    /** O tipo da coluna na base (nome curto, minusculas), ou null se a tabela nao a tem. */
    public function tipoNaBase(Model $modelo, string $coluna): ?string
    {
        $ligacao = $modelo->getConnectionName() ?? config('database.default');
        $tabela = $modelo->getTable();
        $chave = $ligacao.'|'.$tabela;

        if (! isset($this->tipos[$chave])) {
            $this->tipos[$chave] = [];

            foreach (Schema::connection($ligacao)->getColumns($tabela) as $lida) {
                $this->tipos[$chave][strtolower((string) $lida['name'])] = strtolower((string) ($lida['type_name'] ?? $lida['type'] ?? ''));
            }
        }

        return $this->tipos[$chave][strtolower($coluna)] ?? null;
    }

    private function daRelacao(string $nome, string $rotulo, Model $modelo): ?ColunaDoEcra
    {
        [$relacao, $atributo] = explode('.', $nome, 2);

        if (! $this->eIdentificador($relacao) || ! $this->eIdentificador($atributo) || ! method_exists($modelo, $relacao)) {
            return null;
        }

        try {
            $ligacao = $modelo->{$relacao}();
        } catch (Throwable) {
            return null;
        }

        if (! $ligacao instanceof BelongsTo) {
            return null;
        }

        $relacionado = $ligacao->getRelated();
        $chaveEstrangeira = $ligacao->getForeignKeyName();
        $chaveDoDono = $ligacao->getOwnerKeyName();

        if (in_array($atributo, $relacionado->getHidden(), true)
            || ! $this->eIdentificador($chaveEstrangeira)
            || ! $this->eIdentificador($chaveDoDono)
            || $this->tipoNaBase($relacionado, $atributo) === null
            || $this->tipoNaBase($modelo, $chaveEstrangeira) === null) {
            return null;
        }

        return new ColunaDoEcra($nome, $rotulo, ColunaDoEcra::CATEGORIA, $chaveEstrangeira, ColunaDoEcra::RELACAO, new RotuloDeRelacao(
            tabela: $relacionado->getTable(),
            chaveDoDono: $chaveDoDono,
            expressaoDoRotulo: $atributo,
            rotuloVazio: 'Sem '.mb_strtolower($rotulo),
            porInstituicao: $this->isolada($relacionado),
        ));
    }

    /** O ecra calcula o valor (state, getStateUsing): nao ha coluna na base que o tenha. */
    private function temEstadoProprio(Column $coluna): bool
    {
        if (! property_exists($coluna, 'getStateUsing')) {
            return false;
        }

        return (new ReflectionProperty($coluna, 'getStateUsing'))->getValue($coluna) !== null;
    }

    private function rotulo(Column $coluna): string
    {
        $rotulo = $coluna->getLabel();

        if ($rotulo instanceof Htmlable) {
            $rotulo = strip_tags($rotulo->toHtml());
        }

        return trim((string) $rotulo) !== '' ? trim((string) $rotulo) : $coluna->getName();
    }

    private function castDe(Model $modelo, string $coluna): ?string
    {
        $cast = $modelo->getCasts()[$coluna] ?? null;

        if (! is_string($cast)) {
            return null;
        }

        return enum_exists($cast) ? $cast : strtolower(explode(':', $cast, 2)[0]);
    }

    /** @return array<string, string>|null */
    private function rotulosDoEnum(?string $cast): ?array
    {
        if ($cast === null || ! enum_exists($cast) || ! is_subclass_of($cast, BackedEnum::class)) {
            return null;
        }

        $rotulos = [];

        foreach ($cast::cases() as $caso) {
            $rotulo = $caso instanceof HasLabel ? $caso->getLabel() : null;

            if ($rotulo instanceof Htmlable) {
                $rotulo = strip_tags($rotulo->toHtml());
            }

            $rotulos[(string) $caso->value] = filled($rotulo) ? (string) $rotulo : (string) $caso->value;
        }

        return $rotulos;
    }

    private function eColunaBooleana(Column $coluna): bool
    {
        if (! method_exists($coluna, 'isBoolean')) {
            return false;
        }

        try {
            return (bool) $coluna->isBoolean();
        } catch (Throwable) {
            return false;
        }
    }

    private function eEtiqueta(Column $coluna): bool
    {
        return method_exists($coluna, 'isBadge') && $coluna->isBadge();
    }

    private function eQuantia(Column $coluna): bool
    {
        if (method_exists($coluna, 'isMoney') && ($coluna->isMoney() || $coluna->isNumeric())) {
            return true;
        }

        try {
            return $coluna->getSummarizers() !== [];
        } catch (Throwable) {
            return false;
        }
    }

    private function eChave(string $coluna, Model $modelo): bool
    {
        return $coluna === $modelo->getKeyName() || str_ends_with($coluna, '_id');
    }

    /** Nomes que vao ao SQL: so identificadores simples, nunca outra coisa. */
    private function eIdentificador(string $nome): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $nome) === 1;
    }
}
