<?php

declare(strict_types=1);

namespace Filament\Relatorios;

use Filament\Relatorios\Console\CorrerAgendamentosDeRelatorios;
use Filament\Relatorios\Console\PodarCorridasDeRelatorios;
use Filament\Relatorios\Ligadores\CabecalhoDosDocumentos;
use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Ligadores\Ficheiros;
use Filament\Relatorios\Ligadores\Modulos;
use Filament\Relatorios\Ligadores\Omissao\CabecalhoSimples;
use Filament\Relatorios\Ligadores\Omissao\EmpresaUnica;
use Filament\Relatorios\Ligadores\Omissao\FicheirosNoDisco;
use Filament\Relatorios\Ligadores\Omissao\SemPeriodosProprios;
use Filament\Relatorios\Ligadores\Omissao\SemRegraDeAprovacao;
use Filament\Relatorios\Ligadores\Omissao\TodosOsModulos;
use Filament\Relatorios\Ligadores\Periodos;
use Filament\Relatorios\Ligadores\RegraDeAprovacao;
use Filament\Relatorios\Motor\Automatica\ClassificadorDeColunas;
use Filament\Relatorios\Motor\Automatica\DefinicoesDaFonte;
use Filament\Relatorios\Motor\Automatica\FontesAutomaticas;
use Filament\Relatorios\Motor\Automatica\LeitorDoRecurso;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RelatoriosServiceProvider extends PackageServiceProvider
{
    public static string $name = 'relatorios';

    /** Contrato => omissao. O projecto troca-os em config('relatorios.ligadores'). */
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
                $classe = config('relatorios.ligadores.'.class_basename($contrato)) ?: $omissao;

                return $app->make($classe);
            });
        }

        // A fonte automatica le o esquema e monta as tabelas dos ecras: uma
        // vez por pedido (ou por trabalho na fila), nunca por chamada.
        $this->app->scoped(ClassificadorDeColunas::class);
        $this->app->scoped(LeitorDoRecurso::class);
        $this->app->scoped(DefinicoesDaFonte::class);
        $this->app->scoped(FontesAutomaticas::class);
    }
}
