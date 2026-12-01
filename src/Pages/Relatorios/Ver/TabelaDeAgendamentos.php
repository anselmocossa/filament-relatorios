<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Ver;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Models\AgendamentoDeRelatorio;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

/**
 * A seccao "Agendamentos" da pagina do relatorio: o envio periodico por
 * email. Visivel so a quem gere relatorios.
 *
 * A frequencia grava-se como um array (tipo, hora, dia), mas o formulario usa
 * campos ACHATADOS e monta e desmonta o array ao gravar e ao preencher, o
 * mesmo padrao do periodo no assistente.
 */
class TabelaDeAgendamentos extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public string $relatorio;

    /** @var view-string */
    protected string $view = 'filament-panels::resources.relation-manager';

    /** @var array<string, string> */
    private const FREQUENCIAS = [
        AgendamentoDeRelatorio::DIARIA => 'Diária',
        AgendamentoDeRelatorio::SEMANAL => 'Semanal',
        AgendamentoDeRelatorio::MENSAL => 'Mensal',
    ];

    /** @var array<int, string> */
    private const DIAS_DA_SEMANA = [
        0 => 'Domingo', 1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta',
        4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado',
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

    protected function empresa(): string
    {
        return app(Empresa::class)->id();
    }

    protected function consulta(): Builder
    {
        return AgendamentoDeRelatorio::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $this->empresa())
            ->where('relatorio_id', $this->relatorio);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->consulta())
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('resumo')
                    ->label('Quando')
                    ->state(fn (AgendamentoDeRelatorio $record): string => $this->resumo($record)),

                TextColumn::make('formato')
                    ->label('Formato')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => strtoupper($state))
                    ->color('gray'),

                TextColumn::make('destinatarios')
                    ->label('Para quem')
                    ->state(fn (AgendamentoDeRelatorio $record): string => implode(', ', (array) $record->destinatarios))
                    ->wrap()
                    ->limit(60),

                ToggleColumn::make('activo')
                    ->label('Activo')
                    ->disabled(fn (AgendamentoDeRelatorio $record): bool => $record->pausado_motivo !== null)
                    ->afterStateUpdated(function (AgendamentoDeRelatorio $record, bool $state): void {
                        if ($state) {
                            $record->update(['pausado_motivo' => null]);
                        }
                    }),

                TextColumn::make('pausado_motivo')
                    ->label('Porque parou')
                    ->color('danger')
                    ->placeholder('sem dados')
                    ->wrap()
                    ->toggleable(),

                TextColumn::make('ultima_corrida_em')
                    ->label('Última corrida')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('sem dados')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([
                $this->accaoDeFormulario('agendar', 'Agendar', criar: true),
            ])
            ->recordActions([
                $this->accaoDeFormulario('editar', 'Editar', criar: false),

                Action::make('apagar')
                    ->label('Apagar')
                    ->color('danger')
                    ->icon('heroicon-o-trash')
                    ->requiresConfirmation()
                    ->action(function (AgendamentoDeRelatorio $record): void {
                        $record->delete();
                        Notification::make()->title('Agendamento apagado')->success()->send();
                    }),
            ])
            ->emptyStateHeading('Sem agendamentos')
            ->emptyStateDescription('«Agendar» envia este relatório por email de tempos a tempos.')
            ->emptyStateIcon('heroicon-o-calendar-days');
    }

    protected function resumo(AgendamentoDeRelatorio $agendamento): string
    {
        $frequencia = (array) $agendamento->frequencia;
        $tipo = self::FREQUENCIAS[$frequencia['tipo'] ?? null] ?? 'sem dados';
        $hora = (string) ($frequencia['hora'] ?? '--:--');
        $dia = $frequencia['dia'] ?? null;

        return match ($frequencia['tipo'] ?? null) {
            AgendamentoDeRelatorio::SEMANAL => $tipo.', '.(self::DIAS_DA_SEMANA[$dia] ?? $dia).' às '.$hora,
            AgendamentoDeRelatorio::MENSAL => $tipo.', dia '.$dia.' às '.$hora,
            default => $tipo.' às '.$hora,
        };
    }

    protected function accaoDeFormulario(string $nome, string $rotulo, bool $criar): Action
    {
        $accao = Action::make($nome)
            ->label($rotulo)
            ->color($criar ? 'success' : 'gray')
            ->icon($criar ? 'heroicon-o-plus' : 'heroicon-o-pencil-square')
            ->schema($this->formulario())
            ->action(function (array $data, ?AgendamentoDeRelatorio $record) use ($criar): void {
                $this->gravar($data, $criar ? null : $record);
            });

        return $criar ? $accao : $accao->fillForm(fn (AgendamentoDeRelatorio $record): array => $this->preencher($record));
    }

    /** @return array<int, \Filament\Forms\Components\Component> */
    protected function formulario(): array
    {
        return [
            Select::make('frequencia_tipo')
                ->label('Frequência')
                ->options(self::FREQUENCIAS)
                ->default(AgendamentoDeRelatorio::SEMANAL)
                ->native(false)
                ->live()
                ->required(),

            TextInput::make('frequencia_hora')
                ->label('Hora (HH:mm)')
                ->placeholder('08:00')
                ->required()
                ->rule('regex:/^([01]\d|2[0-3]):[0-5]\d$/'),

            Select::make('frequencia_dia')
                ->label(fn (Get $get): string => $get('frequencia_tipo') === AgendamentoDeRelatorio::MENSAL ? 'Dia do mês' : 'Dia da semana')
                ->options(fn (Get $get): array => $get('frequencia_tipo') === AgendamentoDeRelatorio::MENSAL
                    ? collect(range(1, 28))->mapWithKeys(fn (int $d): array => [$d => (string) $d])->all()
                    : self::DIAS_DA_SEMANA)
                ->native(false)
                ->visible(fn (Get $get): bool => in_array($get('frequencia_tipo'), [AgendamentoDeRelatorio::SEMANAL, AgendamentoDeRelatorio::MENSAL], true))
                ->required(fn (Get $get): bool => in_array($get('frequencia_tipo'), [AgendamentoDeRelatorio::SEMANAL, AgendamentoDeRelatorio::MENSAL], true)),

            Select::make('formato')
                ->label('Formato')
                ->options([
                    AgendamentoDeRelatorio::PDF => 'PDF',
                    AgendamentoDeRelatorio::XLSX => 'Excel',
                ])
                ->default(AgendamentoDeRelatorio::PDF)
                ->native(false)
                ->required(),

            TagsInput::make('destinatarios')
                ->label('Para quem (email)')
                ->placeholder('Escreve o email e carrega Enter')
                ->required()
                ->rule('array')
                ->nestedRecursiveRules(['email'])
                ->helperText('Um ou mais emails válidos.'),

            Toggle::make('activo')
                ->label('Activo')
                ->default(true),
        ];
    }

    /** @return array<string, mixed> */
    protected function preencher(AgendamentoDeRelatorio $agendamento): array
    {
        $frequencia = (array) $agendamento->frequencia;

        return [
            'frequencia_tipo' => $frequencia['tipo'] ?? AgendamentoDeRelatorio::SEMANAL,
            'frequencia_hora' => $frequencia['hora'] ?? '08:00',
            'frequencia_dia' => $frequencia['dia'] ?? null,
            'formato' => $agendamento->formato,
            'destinatarios' => $agendamento->destinatarios,
            'activo' => $agendamento->activo,
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function gravar(array $data, ?AgendamentoDeRelatorio $agendamento): void
    {
        $tipo = (string) ($data['frequencia_tipo'] ?? AgendamentoDeRelatorio::SEMANAL);

        $frequencia = [
            'tipo' => $tipo,
            'hora' => (string) ($data['frequencia_hora'] ?? '08:00'),
            'dia' => $tipo === AgendamentoDeRelatorio::DIARIA ? null : (int) ($data['frequencia_dia'] ?? 1),
        ];

        $valores = [
            'tenant_id' => $this->empresa(),
            'relatorio_id' => $this->relatorio,
            'criado_por' => $agendamento?->criado_por ?? auth()->id(),
            'frequencia' => $frequencia,
            'formato' => (string) ($data['formato'] ?? AgendamentoDeRelatorio::PDF),
            'destinatarios' => array_values((array) ($data['destinatarios'] ?? [])),
            'activo' => (bool) ($data['activo'] ?? true),
        ];

        // Reactivar por aqui limpa o motivo da pausa: parar e automatico
        // (falha fechada), mas retomar e escolha de quem gere.
        if ($valores['activo']) {
            $valores['pausado_motivo'] = null;
        }

        if ($agendamento === null) {
            AgendamentoDeRelatorio::create($valores);
        } else {
            $agendamento->update($valores);
        }

        Notification::make()->title('Agendamento gravado')->success()->send();
    }
}
