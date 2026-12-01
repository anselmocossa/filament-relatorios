<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests;

use Barryvdh\DomPDF\ServiceProvider as DomPdfServiceProvider;
use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Relatorios\RelatoriosServiceProvider;
use Filament\Relatorios\Tests\Support\Utilizador;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\LivewireServiceProvider;
use Maatwebsite\Excel\ExcelServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Spatie\Permission\PermissionServiceProvider;

/**
 * Os testes correm em Postgres (base propria, RELATORIOS_TEST_DB), ou em SQL
 * Server com RELATORIOS_TEST_DRIVER=sqlsrv; nunca em SQLite: o SQLite esconde
 * erros que o Postgres da.
 */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        // A ordem conta: o Filament\Support tem de vir antes do Livewire.
        return [
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            SchemasServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            LivewireServiceProvider::class,
            PermissionServiceProvider::class,
            DomPdfServiceProvider::class,
            ExcelServiceProvider::class,
            RelatoriosServiceProvider::class,
            TestPanelProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('app.name', 'Empresa de Teste');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', self::ligacaoDeTeste());
        $app['config']->set('permission.testing', true);
        $app['config']->set('auth.defaults.guard', 'web');
        $app['config']->set('auth.guards.web', ['driver' => 'session', 'provider' => 'users']);
        $app['config']->set('auth.providers.users', ['driver' => 'eloquent', 'model' => Utilizador::class]);
    }

    /**
     * Postgres por omissao; RELATORIOS_TEST_DRIVER=sqlsrv corre a mesma
     * bateria em SQL Server (as credenciais vem do ambiente, nunca de um
     * ficheiro).
     *
     * @return array<string, mixed>
     */
    private static function ligacaoDeTeste(): array
    {
        $comum = [
            'host' => env('RELATORIOS_TEST_HOST', '127.0.0.1'),
            'database' => env('RELATORIOS_TEST_DB', 'relatorios_plugin_test'),
            'password' => env('RELATORIOS_TEST_PASSWORD', ''),
            'prefix' => '',
        ];

        if (env('RELATORIOS_TEST_DRIVER') === 'sqlsrv') {
            return $comum + [
                'driver' => 'sqlsrv',
                'port' => env('RELATORIOS_TEST_PORT', '1433'),
                'username' => env('RELATORIOS_TEST_USER', 'sa'),
                'charset' => 'utf8',
                'trust_server_certificate' => true,
            ];
        }

        return $comum + [
            'driver' => 'pgsql',
            'port' => env('RELATORIOS_TEST_PORT', '5432'),
            'username' => env('RELATORIOS_TEST_USER', get_current_user()),
            'charset' => 'utf8',
            'search_path' => 'public',
            'sslmode' => 'prefer',
        ];
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/migrations');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
