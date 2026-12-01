<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Models\MedidaDeRelatorio;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;
use Filament\Relatorios\Motor\Excepcoes\FormulaInsegura;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class MedidasDosGraficos
{
    public function __construct(private readonly AvaliadorDeFormulas $avaliador) {}

    /** @return array<string, string> */
    public function campos(DefinicaoDeDominio $dominio): array
    {
        $campos = [];
        foreach ($dominio->metricas() as $metrica) {
            if ($metrica->coluna === $metrica->chave && $metrica->permite(MetricaDeRelatorio::MEDIA)) {
                $campos[$metrica->chave] = $metrica->rotulo;
            }
        }

        if (isset($dominio->dimensoes()['ano'])) {
            $campos['ano'] = $dominio->dimensoes()['ano']->rotulo;
        }

        return $campos;
    }

    /** @return array{formula: string, campos: list<string>} */
    public function preparar(DefinicaoDeDominio $dominio, string $texto): array
    {
        $campos = $this->campos($dominio);
        $usados = [];
        if (strlen($texto) > 1000 || ! ($dominio instanceof FonteDeLinhas)) {
            throw new FormulaInsegura('A fonte ou o tamanho da fórmula é inválido.');
        }

        $resto = preg_replace('/\[[^\[\]]+\]/', '', $texto);
        if (! preg_match('/\A[0-9., +*\/()\-\r\n\t×÷−]*\z/u', $resto)) {
            throw new FormulaInsegura('Usa campos entre colchetes, números, parênteses e os operadores +, -, * e /.');
        }

        $texto = strtr($texto, [',' => '.', '×' => '*', '÷' => '/', '−' => '-']);
        $formula = preg_replace_callback('/\[([^\[\]]+)\]/', function (array $partes) use ($campos, &$usados): string {
            $chave = trim($partes[1]);
            if (! isset($campos[$chave])) {
                throw new FormulaInsegura("Campo numérico desconhecido: {$chave}.");
            }
            $usados[$chave] = true;

            return $chave;
        }, $texto);

        if ($usados === []) {
            throw new FormulaInsegura('Insere pelo menos um campo numérico.');
        }

        $this->avaliador->validar($formula, array_keys($usados));

        return ['formula' => $formula, 'campos' => array_keys($usados)];
    }

    public function guardar(string $tenantId, DefinicaoDeDominio $dominio, string $nome, string $formula): MedidaDeRelatorio
    {
        $this->preparar($dominio, $formula);
        $nome = trim($nome);
        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new FormulaInsegura('Indica um nome para a medida até 120 caracteres.');
        }

        return DB::transaction(function () use ($tenantId, $dominio, $nome, $formula): MedidaDeRelatorio {
            app(Empresa::class)->trancar($tenantId);
            $normalizado = mb_strtolower($nome);
            $existentes = $this->consulta($tenantId, $dominio)
                ->where('nome_normalizado', $normalizado)
                ->orderByDesc('versao')
                ->get();

            return $existentes->firstWhere('formula', $formula) ?? MedidaDeRelatorio::query()->create([
                'tenant_id' => $tenantId,
                'fonte' => $dominio->chave(),
                'nome' => $nome,
                'nome_normalizado' => $normalizado,
                'versao' => ($existentes->first()?->versao ?? 0) + 1,
                'formula' => $formula,
            ]);
        });
    }

    /** @return Collection<string, MedidaDeRelatorio> */
    public function disponiveis(string $tenantId, DefinicaoDeDominio $dominio): Collection
    {
        return $this->consulta($tenantId, $dominio)->orderBy('nome')->orderBy('versao')->get()
            ->keyBy(fn (MedidaDeRelatorio $medida): string => $medida->chaveDaMetrica());
    }

    public function valor(array $linha, array $preparada): ?float
    {
        $valores = [];
        foreach ($preparada['campos'] as $campo) {
            if (! is_numeric($linha[$campo] ?? null)) {
                return null;
            }

            $valores[$campo] = $linha[$campo];
        }

        try {
            $valor = $this->avaliador->avaliar($preparada['formula'], $valores);

            return is_finite($valor) ? $valor : null;
        } catch (\ArithmeticError) {
            return null;
        }
    }

    private function consulta(string $tenantId, DefinicaoDeDominio $dominio): Builder
    {
        return MedidaDeRelatorio::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('fonte', $dominio->chave());
    }
}
