<?php

declare(strict_types=1);

namespace Filament\Reports\Tests\Support;

use Filament\Reports\Enums\DisponibilidadeRelatorio;
use Filament\Reports\Enums\TipoBlocoRelatorio;
use Filament\Reports\Enums\TipoRelatorio;
use Filament\Reports\Ligadores\Omissao\EmpresaUnica;
use Filament\Reports\Models\BlocoDeRelatorio;
use Filament\Reports\Models\Relatorio;
use Filament\Reports\Motor\RegistoDeDominios;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** O palco dos testes: a fonte de vendas, uma conta com permissoes e um relatorio. */
final class Cenario
{
    /** @param  list<string>  $permissoes */
    public static function conta(array $permissoes = ['ViewAny:Venda', 'View:CentroDeRelatorios', 'Gerir:Relatorio']): Utilizador
    {
        config()->set('reports.dominios', [VendasDominio::class]);
        app(RegistoDeDominios::class)->esquecer();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $quem = Utilizador::query()->create(['name' => 'Ana', 'email' => 'ana@exemplo.test']);

        foreach ($permissoes as $permissao) {
            Permission::findOrCreate($permissao);
            $quem->givePermissionTo($permissao);
        }

        return $quem;
    }

    public static function vendas(): void
    {
        foreach ([['Baixa', 100, 2], ['Baixa', 50, 1], ['Matola', 70, 4]] as [$loja, $valor, $quantidade]) {
            Venda::query()->create([
                'tenant_id' => EmpresaUnica::ID,
                'loja' => $loja,
                'valor' => $valor,
                'quantidade' => $quantidade,
                'vendida_em' => '2026-11-10 10:00',
            ]);
        }
    }

    public static function relatorio(Utilizador $quem): Relatorio
    {
        $relatorio = Relatorio::query()->create([
            'criado_por' => $quem->getKey(),
            'nome' => 'Vendas por loja',
            'tipo' => TipoRelatorio::Painel,
            'disponibilidade' => DisponibilidadeRelatorio::Instituicao,
            'estado' => Relatorio::PUBLICADO,
        ]);

        BlocoDeRelatorio::query()->create([
            'relatorio_id' => $relatorio->getKey(),
            'ordem' => 0,
            'tipo' => TipoBlocoRelatorio::Grafico,
            'dominio' => 'vendas',
            'titulo' => 'Valor por loja',
            'config' => ['dimensao' => 'loja', 'metrica' => 'valor', 'conta' => 'soma', 'feitio' => 'coluna'],
        ]);

        return $relatorio->fresh('blocos');
    }
}
