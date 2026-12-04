<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <title>{{ $relatorio['nome'] }}</title>
    <style>
        @page { margin: 30px 40px; }
        body {
            font-family: 'DejaVu Sans', 'Helvetica', Arial, sans-serif;
            font-size: 9pt;
            line-height: 1.4;
            color: #1a1a1a;
            margin: 0;
        }

        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; padding: 0; }
        .text-right { text-align: right; }

        .empresa { font-size: 8.5pt; line-height: 1.45; color: #555; }
        .empresa .nome { display: block; font-size: 12pt; color: #1a1a1a; font-weight: bold; margin-bottom: 3px; }
        .doc h1 { font-size: 15pt; margin: 0 0 3px; font-weight: bold; }
        .doc .meta { font-size: 8.5pt; color: #666; margin-top: 2px; }

        .rule { border: 0; border-top: 2px solid #1a1a1a; margin: 16px 0; }

        .descricao { font-size: 9pt; color: #444; margin-bottom: 16px; }

        .bloco { margin-bottom: 18px; }
        /* Um bloco curto nao se parte entre paginas; uma tabela comprida pode. */
        .bloco.inteiro { page-break-inside: avoid; }
        .bloco h2 { font-size: 11pt; margin: 0 0 4px; }
        .bloco h3 { font-size: 10pt; margin: 0 0 4px; }
        .bloco .nota { font-size: 8pt; color: #888; font-style: italic; margin: 0 0 6px; }
        .bloco .texto { font-size: 9pt; white-space: pre-line; }
        .grafico { width: 100%; margin: 2px 0 2px; }

        table.indicadores { border-collapse: separate; border-spacing: 6px 0; margin-bottom: 18px; }
        td.indicador { width: 33%; border: 1px solid #e5e5e5; padding: 8px 10px; }
        td.indicador.vazio { border: 0; }
        .indicador .rotulo { font-size: 7.5pt; text-transform: uppercase; letter-spacing: .06em; color: #777; }
        .indicador .valor { font-size: 15pt; font-weight: bold; margin-top: 2px; }

        h2.seccao { font-size: 12pt; margin: 0 0 12px; padding-bottom: 4px; border-bottom: 1px solid #ececec; }
        .nova-pagina { page-break-before: always; }

        table.dados th {
            font-size: 7.5pt; text-transform: uppercase; letter-spacing: .06em; color: #777;
            font-weight: normal; text-align: left; padding: 0 5px 5px 0; border-bottom: 1px solid #1a1a1a;
        }
        table.dados td { padding: 4px 5px 4px 0; border-bottom: 1px solid #ececec; font-size: 8.5pt; }

        .foot { margin-top: 22px; border-top: 1px solid #ececec; padding-top: 10px; font-size: 7.5pt; color: #888; text-align: center; }
    </style>
</head>
<body>

<table>
    <tr>
        <td width="60%" class="empresa">
            @if ($empresa['logotipo'])
                <img src="{{ $empresa['logotipo'] }}" alt="Logótipo"
                     style="max-height: 32pt; max-width: 120pt; vertical-align: middle;">
            @endif
            <span class="nome">{{ $empresa['nome'] }}</span>
            @if ($empresa['subtitulo'])
                {{ $empresa['subtitulo'] }}
            @endif
        </td>
        <td width="40%" class="doc text-right">
            <h1>{{ $relatorio['nome'] }}</h1>
            <div class="meta">Gerado em {{ $relatorio['gerado_em'] }}</div>
            @if (filled($relatorio['autor']))
                <div class="meta">Autor: {{ $relatorio['autor'] }}</div>
            @endif
        </td>
    </tr>
</table>

<hr class="rule">

@if($relatorio['descricao'])
    <div class="descricao">{{ $relatorio['descricao'] }}</div>
@endif

@php
    // Primeiro o que se le de relance: numeros, textos e graficos, seguidos;
    // depois, noutra pagina, as tabelas, primeiro os valores de cada grafico e
    // a seguir os blocos de tabela. Nada de uma pagina por bloco: uma tabela de
    // uma linha deixava o resto da folha em branco.
    $todos = collect($blocos);
    $tipo = fn (array $b): ?string => $b['tipo'] ?? null;
    $numeros = $todos->filter(fn (array $b): bool => $tipo($b) === 'numero')->values();
    $visuais = $todos->filter(fn (array $b): bool => in_array($tipo($b), ['texto', 'grafico'], true))->values();
    $tabelas = $todos->filter(fn (array $b): bool => $tipo($b) === 'grafico' && ($b['rows'] ?? []) !== [])
        ->concat($todos->filter(fn (array $b): bool => $tipo($b) === 'tabela'))
        ->values();
    $temGraficos = $todos->contains(fn (array $b): bool => ! empty($b['imagem']));
    $numero = fn (mixed $v): string => (is_float($v) || (is_int($v) && ! is_bool($v)))
        ? (floor((float) $v) === (float) $v ? number_format((float) $v, 0, ',', ' ') : number_format((float) $v, 2, ',', ' '))
        : (string) ($v ?? 'sem dados');
@endphp

@if($numeros->isNotEmpty())
    <table class="indicadores">
        @foreach($numeros->chunk(3) as $fila)
            <tr>
                @foreach($fila as $indicador)
                    <td class="indicador">
                        <div class="rotulo">{{ $indicador['titulo'] ?? 'Indicador' }}</div>
                        <div class="valor">{{ $numero($indicador['rows'][0]['valor'] ?? 0) }}</div>
                    </td>
                @endforeach
                @for($i = $fila->count(); $i < 3; $i++)
                    <td class="indicador vazio"></td>
                @endfor
            </tr>
        @endforeach
    </table>
@endif

@foreach($visuais as $bloco)
    <div class="bloco inteiro">
        <h2>{{ $bloco['titulo'] ?? 'Bloco' }}</h2>

        @if(($bloco['tipo'] ?? null) === 'texto')
            <div class="texto">{{ $bloco['texto'] ?? '' }}</div>
        @elseif(! empty($bloco['imagem']))
            <img src="{{ $bloco['imagem'] }}" class="grafico">
        @elseif(! empty($bloco['sem_dados']))
            <p class="nota">Sem dados no período.</p>
        @else
            <p class="nota">Gráfico indisponível: os valores estão nas tabelas.</p>
        @endif
    </div>
@endforeach

@if($tabelas->isNotEmpty())
    <div class="{{ $temGraficos ? 'nova-pagina' : '' }}">
        <h2 class="seccao">Tabelas</h2>

        @foreach($tabelas as $bloco)
            @php $linhas = $bloco['rows'] ?? []; @endphp
            <div class="bloco {{ count($linhas) <= 15 ? 'inteiro' : '' }}">
                <h3>{{ $bloco['titulo'] ?? 'Bloco' }}</h3>

                @if(($bloco['tipo'] ?? null) === 'grafico')
                    <p class="nota">Valores do gráfico</p>
                @endif

                @if($bloco['cortado'] ?? false)
                    <p class="nota">Primeiras {{ $numero(count($linhas)) }} linhas. A lista completa está na exportação em Excel.</p>
                @endif

                <table class="dados">
                    <thead>
                        <tr>
                            @foreach(($bloco['columns'] ?? []) as $rotulo)
                                <th>{{ $rotulo }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($linhas as $linha)
                            <tr>
                                @foreach(array_keys($bloco['columns'] ?? []) as $chave)
                                    <td>{{ $numero($linha[$chave] ?? null) }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ max(count($bloco['columns'] ?? []), 1) }}">Sem dados.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endforeach
    </div>
@endif

@if($todos->isEmpty())
    <p>Este relatório não tem blocos.</p>
@endif

<div class="foot">
    Processado por computador. {{ config('app.name') }}.
</div>

</body>
</html>
