<x-mail::message>
<p style="margin: 0 0 8px 0; font-size: 14px; color: #1275bb; font-weight: 500; text-transform: uppercase; letter-spacing: 1px;">
Relatório agendado
</p>

# {{ $relatorio->nome }}

O relatório agendado **{{ $relatorio->nome }}** foi gerado e segue em anexo.

@if($relatorio->descricao)
{{ $relatorio->descricao }}
@endif

<x-mail::panel>
<p style="margin: 0 0 4px 0; font-size: 12px; color: #888888; text-transform: uppercase; letter-spacing: 1px;">
Formato
</p>
<p style="margin: 0 0 16px 0; font-size: 16px; color: #0d0d0d;">
{{ strtoupper($corrida->formato ?? 'sem dados') }}
</p>

<p style="margin: 0 0 4px 0; font-size: 12px; color: #888888; text-transform: uppercase; letter-spacing: 1px;">
Gerado em
</p>
<p style="margin: 0; font-size: 16px; color: #0d0d0d;">
{{ \Filament\Relatorios\Tempo::em($corrida->terminou_em)?->format('d/m/Y H:i') ?? 'sem dados' }}
</p>
</x-mail::panel>

Este envio é automático: não é preciso responder a este email.

</x-mail::message>
