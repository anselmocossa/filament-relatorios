<?php

declare(strict_types=1);

namespace Filament\Reports;

use Filament\Reports\Console\CorrerAgendamentosDeRelatorios;
use Filament\Reports\Console\PodarCorridasDeRelatorios;
use Filament\Reports\Ligadores\CabecalhoDosDocumentos;
use Filament\Reports\Ligadores\Empresa;
use Filament\Reports\Ligadores\Ficheiros;
use Filament\Reports\Ligadores\Modulos;
use Filament\Reports\Ligadores\Omissao\CabecalhoSimples;
use Filament\Reports\Ligadores\Omissao\EmpresaUnica;
use Filament\Reports\Ligadores\Omissao\FicheirosNoDisco;
use Filament\Reports\Ligadores\Omissao\SemPeriodosProprios;
use Filament\Reports\Ligadores\Omissao\SemRegraDeAprovacao;
use Filament\Reports\Ligadores\Omissao\TodosOsModulos;
use Filament\Reports\Ligadores\Periodos;
use Filament\Reports\Ligadores\RegraDeAprovacao;
use Filament\Reports\Motor\Automatica\ClassificadorDeColunas;
use Filament\Reports\Motor\Automatica\DefinicoesDaFonte;
use Filament\Reports\Motor\Automatica\FontesAutomaticas;
use Filament\Reports\Motor\Automatica\LeitorDoRecurso;
use Filament\Reports\Servicos\Cabecalho\DefinicoesDoCabecalho;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class ReportsServiceProvider extends PackageServiceProvider
{
    public static string $name = 'reports';

    /** Contrato => omissao. O projecto troca-os em config('reports.ligadores'). */
    public const LIGADORES = [
        Empresa::class => EmpresaUnica::class,
        Modulos::class => TodosOsModulos::class,
        Ficheiros::class => FicheirosNoDisco::class,
        CabecalhoDosDocumentos::class => CabecalhoSimples::class,
        Periodos::class => SemPeriodosProprios::class,
        RegraDeAprovacao::class => SemRegraDeAprovacao::class,
    ];

    public function configurePackage(Package $package): void
    {
        // As migracoes so se publicam: um projecto que ja tem as tabelas (o
        // Escola) nao as corre outra vez.
        $package
            ->name(static::$name)
            ->hasConfigFile()
            ->hasViews(static::$name)
            ->hasMigrations([
                '2026_10_28_210000_criar_tabelas_dos_relatorios',
                '2026_12_01_120000_criar_definicoes_dos_relatorios',
                '2026_12_02_120000_acrescentar_cabecalho_as_definicoes_dos_relatorios',
            ])
            ->hasCommands([
                CorrerAgendamentosDeRelatorios::class,
                PodarCorridasDeRelatorios::class,
            ]);
    }

    public function packageRegistered(): void
    {
        foreach (self::LIGADORES as $contrato => $omissao) {
            $this->app->singleton($contrato, function ($app) use ($contrato, $omissao) {
                $classe = config('reports.ligadores.'.class_basename($contrato)) ?: $omissao;

                return $app->make($classe);
            });
        }

        // A fonte automatica le o esquema e monta as tabelas dos ecras: uma
        // vez por pedido (ou por trabalho na fila), nunca por chamada.
        $this->app->scoped(ClassificadorDeColunas::class);
        $this->app->scoped(LeitorDoRecurso::class);
        $this->app->scoped(DefinicoesDaFonte::class);
        $this->app->scoped(FontesAutomaticas::class);
        $this->app->scoped(DefinicoesDoCabecalho::class);
    }
}
