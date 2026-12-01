<?php

declare(strict_types=1);

namespace Filament\Reports\Mail;

use Filament\Reports\Ligadores\Ficheiros;
use Filament\Reports\Models\CorridaDeRelatorio;
use Filament\Reports\Models\Relatorio;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * O envio periodico de um relatorio agendado. O anexo e o ficheiro que a
 * corrida ja gerou: esta classe nunca gera nada, so embrulha o que esta no
 * disco.
 */
final class RelatorioAgendado extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly Relatorio $relatorio,
        public readonly CorridaDeRelatorio $corrida,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Relatório agendado: '.$this->relatorio->nome);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'reports::emails.agendado',
            with: [
                'relatorio' => $this->relatorio,
                'corrida' => $this->corrida,
            ],
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        if ($this->corrida->ficheiro === null) {
            return [];
        }

        $disco = app(Ficheiros::class)->disco();

        if (! $disco->exists($this->corrida->ficheiro)) {
            return [];
        }

        $extensao = $this->corrida->formato ?? pathinfo($this->corrida->ficheiro, PATHINFO_EXTENSION);
        $nome = 'relatorio-'.Str::slug($this->relatorio->nome).'.'.$extensao;

        return [
            Attachment::fromStorageDisk((string) config('filesystems.default'), $this->corrida->ficheiro)->as($nome),
        ];
    }
}
