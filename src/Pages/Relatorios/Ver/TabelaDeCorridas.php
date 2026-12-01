<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Ver;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Ligadores\Ficheiros;
use Filament\Relatorios\Models\CorridaDeRelatorio;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

/**
 * A seccao "Execuções" da pagina do relatorio: o mesmo padrao do monitor da
 * troca de dados, com sondagem de 5 segundos que se desliga sempre que uma
 * accao esta montada, para nao repor o pedido debaixo de quem esta a usar.
 */
class TabelaDeCorridas extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public string $relatorio;

    /** @var view-string */
    protected string $view = 'filament-panels::resources.relation-manager';

    /** @var array<string, string> */
    public const ESTADOS = [
        CorridaDeRelatorio::NA_FILA => 'Na fila',
        CorridaDeRelatorio::A_CORRER => 'A correr',
        CorridaDeRelatorio::CONCLUIDA => 'Concluída',
        CorridaDeRelatorio::FALHADA => 'Falhou',
    ];

    public function render(): View
    {
        return view($this->view);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public static function corDoEstado(string $estado): string
    {
        return match ($estado) {
            CorridaDeRelatorio::CONCLUIDA => 'success',
            CorridaDeRelatorio::A_CORRER, CorridaDeRelatorio::NA_FILA => 'info',
            CorridaDeRelatorio::FALHADA => 'danger',
            default => 'gray',
        };
    }

    public static function iconeDoEstado(string $estado): string
    {
        return match ($estado) {
            CorridaDeRelatorio::NA_FILA => 'heroicon-o-clock',
            CorridaDeRelatorio::A_CORRER => 'heroicon-o-arrow-path',
            CorridaDeRelatorio::CONCLUIDA => 'heroicon-o-check-circle',
            CorridaDeRelatorio::FALHADA => 'heroicon-o-x-circle',
            default => 'heroicon-o-clock',
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->consulta())
            ->poll(fn (): ?string => $this->getMountedActions() === [] ? '5s' : null)
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::ESTADOS[$state] ?? $state)
                    ->color(fn (string $state): string => self::corDoEstado($state))
                    ->icon(fn (string $state): string => self::iconeDoEstado($state)),

                TextColumn::make('formato')
                    ->label('Formato')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => strtoupper($state ?? 'sem dados'))
                    ->color('gray'),

                TextColumn::make('autor.name')
                    ->label('Lançada por')
                    ->placeholder('sem dados'),

                TextColumn::make('comecou_em')
                    ->label('Início')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('sem dados'),

                TextColumn::make('duracao')
                    ->label('Duração')
                    ->state(fn (CorridaDeRelatorio $record): string => self::duracao($record) ?? 'sem dados'),

                TextColumn::make('erro')
                    ->label('Erro')
                    ->color('danger')
                    ->placeholder('sem dados')
                    ->wrap()
                    ->toggleable(),
            ])
            ->recordActions([
                Action::make('descarregar')
                    ->label('Descarregar')
                    ->color('primary')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (CorridaDeRelatorio $record): bool => $record->estado === CorridaDeRelatorio::CONCLUIDA && filled($record->ficheiro))
                    ->action(fn (CorridaDeRelatorio $record) => $this->descarregar($record)),
            ])
            ->emptyStateHeading('Sem execuções ainda')
            ->emptyStateDescription('«Exportar», no cabeçalho, lança uma execução na fila.')
            ->emptyStateIcon('heroicon-o-queue-list');
    }

    protected function empresa(): string
    {
        return app(Empresa::class)->id();
    }

    protected function consulta(): Builder
    {
        return CorridaDeRelatorio::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $this->empresa())
            ->where('relatorio_id', $this->relatorio)
            ->with('autor');
    }

    public static function duracao(CorridaDeRelatorio $corrida): ?string
    {
        if ($corrida->comecou_em === null) {
            return null;
        }

        $fim = $corrida->terminou_em ?? now();
        $segundos = max(0, (int) round($corrida->comecou_em->diffInSeconds($fim)));

        if ($segundos < 60) {
            return "{$segundos} s";
        }

        $minutos = intdiv($segundos, 60);
        $resto = $segundos % 60;

        return $resto > 0 ? "{$minutos} min {$resto} s" : "{$minutos} min";
    }

    /** A escola confere-se aqui mesmo: caminho relativo, nunca URL assinada. */
    protected function descarregar(CorridaDeRelatorio $corrida): mixed
    {
        if ($corrida->ficheiro === null || (string) $corrida->tenant_id !== (string) $this->empresa()) {
            abort(403);
        }

        $disco = app(Ficheiros::class)->disco();

        if (! $disco->exists($corrida->ficheiro)) {
            Notification::make()->title('Ficheiro não encontrado')->danger()->send();

            return null;
        }

        $extensao = $corrida->formato ?? pathinfo($corrida->ficheiro, PATHINFO_EXTENSION);
        $nome = 'relatorio-'.$corrida->relatorio_id.'-'.$corrida->getKey().'.'.$extensao;

        return $disco->download($corrida->ficheiro, $nome);
    }
}
