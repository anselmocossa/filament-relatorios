@once
    <style>
        /* As cores sao as do painel (primary e gray do Filament), nunca uma paleta propria. */
        .rel-editor {
            --rel-border: var(--gray-200, #e5e7eb);
            --rel-muted: var(--gray-500, #6b7280);
            --rel-active: var(--primary-600, #2563eb);
            --rel-bg: #fff;
            --rel-subtle: var(--gray-50, #f9fafb);
            --rel-selected: color-mix(in oklab, var(--primary-500, #3b82f6) 10%, transparent);
            background: var(--rel-bg);
            border: 1px solid var(--rel-border);
            border-radius: 15px;
            overflow: hidden;
        }
        .dark .rel-editor {
            --rel-border: color-mix(in oklab, #fff 10%, transparent);
            --rel-muted: var(--gray-400, #9ca3af);
            --rel-active: var(--primary-400, #60a5fa);
            --rel-bg: var(--gray-900, #111827);
            --rel-subtle: color-mix(in oklab, #fff 3%, transparent);
            --rel-selected: color-mix(in oklab, var(--primary-400, #60a5fa) 15%, transparent);
        }
        .rel-editor-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 1rem 1.2rem;
            border-bottom: 1px solid var(--rel-border);
        }
        .rel-editor-header h3 { font-size: 1.2rem; font-weight: 650; }
        .rel-editor small, .rel-editor p { color: var(--rel-muted); }
        .rel-editor-panes {
            display: grid;
            grid-template-columns: minmax(9rem, .72fr) minmax(0, 1fr) minmax(0, 1.25fr);
        }
        .rel-editor-pane { display: flex; flex-direction: column; gap: .55rem; height: 360px; min-width: 0; padding: 1rem; }
        .rel-editor-pane:first-child { background: var(--rel-subtle); }
        .rel-editor-pane + .rel-editor-pane { border-inline-start: 1px solid var(--rel-border); }
        .rel-editor-pane h4 { font-weight: 650; }
        .rel-editor-scroll { min-height: 0; overflow: auto; overscroll-behavior: contain; }
        .rel-editor-list { min-width: 100%; width: max-content; }
        .rel-editor-list li + li { margin-block-start: .18rem; }
        .rel-editor-list .rel-editor-group { color: var(--rel-muted); font-size: .72rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; padding: .55rem .5rem .15rem; }
        .rel-editor-list .rel-editor-group:first-child { padding-block-start: .1rem; }
        .rel-editor button, .rel-editor input[type="search"] {
            border: 1px solid var(--rel-border);
            border-radius: 7px;
            padding: .42rem .62rem;
        }
        .rel-editor button { font-weight: 600; }
        .rel-editor button:disabled { opacity: .45; cursor: default; }
        .rel-editor button:focus-visible, .rel-editor input:focus-visible, .rel-editor-scroll:focus-visible {
            outline: 2px solid var(--rel-active);
            outline-offset: -2px;
        }
        .rel-editor .rel-table { width: 100%; border-color: transparent; text-align: start; }
        .rel-editor .rel-table[aria-pressed="true"] { color: var(--rel-active); background: var(--rel-selected); border-color: var(--rel-border); }
        .rel-editor-row { display: flex; gap: .6rem; align-items: center; padding: .45rem .5rem; border-bottom: 1px solid var(--rel-border); }
        .rel-editor-row span { flex: 1; }
        .rel-editor-row input { accent-color: var(--rel-active); width: 1rem; height: 1rem; }
        .rel-editor-row button { padding: .2rem .5rem; }
        .rel-editor-empty { border: 1px dashed var(--rel-border); border-radius: 7px; padding: .85rem; }
        @media (max-width: 760px) {
            .rel-editor-panes { grid-template-columns: 1fr; }
            .rel-editor-pane { height: auto; max-height: 360px; }
            .rel-editor-pane + .rel-editor-pane { border-inline-start: none; border-top: 1px solid var(--rel-border); }
        }
    </style>
@endonce

<div class="rel-editor" wire:key="rel-fonte-{{ $caminho }}-{{ $fonte ?? 'vazia' }}"
    x-data="{
        campos: @js($campos),
        variasDimensoes: @js($variasDimensoes),
        caminho: @js($caminho),
        pesquisa: '',
        get dimensoes() {
            return this.variasDimensoes
                ? Object.values($wire.$get(this.caminho + '.dimensoes') ?? {})
                : [$wire.$get(this.caminho + '.dimensao')].filter(Boolean);
        },
        get metricas() {
            return Object.values($wire.$get(this.caminho + '.colunas') ?? {});
        },
        get camposDeLinha() {
            return Object.values($wire.$get(this.caminho + '.campos_de_linha') ?? {});
        },
        get filtrados() {
            const texto = this.pesquisa.trim().toLocaleLowerCase();
            return this.campos.filter(campo => campo.nome.toLocaleLowerCase().includes(texto));
        },
        seleccionado(campo) {
            if (campo.tipo === 'linha') return this.camposDeLinha.includes(campo.chave);
            return (campo.tipo === 'dimensao' ? this.dimensoes : this.metricas).includes(campo.chave);
        },
        async marcar(campos, marcado) {
            let dimensoes = [...this.dimensoes];
            let metricas = [...this.metricas];
            let camposDeLinha = [...this.camposDeLinha];
            for (const campo of campos) {
                if (campo.tipo === 'linha') {
                    if (marcado) camposDeLinha.push(campo.chave);
                    else camposDeLinha = camposDeLinha.filter(chave => chave !== campo.chave);
                } else if (campo.tipo === 'dimensao') {
                    if (!marcado) dimensoes = dimensoes.filter(chave => chave !== campo.chave);
                    else if (this.variasDimensoes) dimensoes.push(campo.chave);
                    else if (campos.length === 1 || !dimensoes.length) dimensoes = [campo.chave];
                } else if (marcado) metricas.push(campo.chave);
                else metricas = metricas.filter(chave => chave !== campo.chave);
            }
            await $wire.seleccionarCamposDoEditor(this.caminho, dimensoes, metricas, camposDeLinha);
        },
        async limpar() {
            await $wire.seleccionarCamposDoEditor(this.caminho, [], []);
        },
    }">
    <div class="rel-editor-header">
        <div>
            <h3>Fonte e colunas</h3>
            @if ($descricao)
                <p>{{ $descricao }}</p>
            @endif
        </div>
        <button type="button" wire:loading.attr="disabled"
            x-on:click="limpar()"
            @disabled($dimensoes === [] && $metricas === [] && $camposDeLinha === [])>
            Limpar selecção
        </button>
    </div>

    <div class="rel-editor-panes">
        <section class="rel-editor-pane" aria-label="Tabelas">
            <h4>Tabelas</h4>
            <nav class="rel-editor-scroll" tabindex="0" aria-label="Navegar pelas tabelas">
                <ul class="rel-editor-list">
                    @foreach (($gruposDeTabelas ?? $tabelas) as $grupo => $opcoes)
                        @if (is_array($opcoes))
                            <li class="rel-editor-group" role="presentation">{{ $grupo }}</li>
                        @endif
                        @foreach ((is_array($opcoes) ? $opcoes : [$grupo => $opcoes]) as $chave => $rotulo)
                            <li>
                                <button type="button" class="rel-table" aria-pressed="{{ $chave === $fonte ? 'true' : 'false' }}"
                                    wire:loading.attr="disabled" wire:click="seleccionarFonteDoEditor(@js($caminho), @js($chave))">
                                    {{ $rotulo }}
                                </button>
                            </li>
                        @endforeach
                    @endforeach
                </ul>
            </nav>
        </section>

        <section class="rel-editor-pane" aria-label="Campos disponíveis">
            <h4>Campos disponíveis</h4>
            @if ($fonte)
                <input type="search" aria-label="Pesquisar campos" placeholder="Pesquisar campos" x-model="pesquisa">
                <label class="rel-editor-row">
                    <input type="checkbox" wire:loading.attr="disabled" :disabled="!filtrados.length"
                        :checked="filtrados.length > 0 && filtrados.every(campo => seleccionado(campo))"
                        x-effect="$el.indeterminate = filtrados.some(campo => seleccionado(campo)) && !filtrados.every(campo => seleccionado(campo))"
                        x-on:change="marcar(filtrados, $event.target.checked)">
                    <span>Seleccionar todos</span>
                </label>
                <div class="rel-editor-scroll" tabindex="0" role="region" aria-label="Lista de campos disponíveis">
                    <div class="rel-editor-list">
                        <template x-for="campo in filtrados" :key="campo.tipo + ':' + campo.chave">
                            <label class="rel-editor-row">
                                <input type="checkbox" wire:loading.attr="disabled" :checked="seleccionado(campo)"
                                    x-on:change="marcar([campo], $event.target.checked)">
                                <span x-text="campo.nome"></span>
                            </label>
                        </template>
                        <p x-show="!filtrados.length">Nenhum campo encontrado.</p>
                    </div>
                </div>
            @else
                <p>Selecciona uma tabela.</p>
            @endif
        </section>

        <section class="rel-editor-pane" aria-label="Colunas no relatório">
            <h4>Colunas no relatório @if ($ordem !== []) <small>({{ count($ordem) }})</small> @endif</h4>
            @if ($ordem === [])
                <p class="rel-editor-empty">Marca um campo para o mostrar no relatório.</p>
            @else
                <div class="rel-editor-scroll" tabindex="0" role="region" aria-label="Lista de colunas no relatório">
                    <ul class="rel-editor-list">
                        @foreach ($ordem as $chave)
                            @php($campo = collect($campos)->first(fn (array $campo): bool => ($campo['tipo'] === 'linha' ? 'linha_'.$campo['chave'] : $campo['chave']) === $chave || ($chave === 'dimensao' && in_array($campo['chave'], $dimensoes, true))))
                            <li class="rel-editor-row" wire:key="rel-coluna-{{ $caminho }}-{{ $chave }}">
                                <span>{{ $seleccionadas[$chave] }} <small>{{ $campo ? ($tabelas[$fonte] ?? '') : '' }}</small></span>
                                @if ($campo && (in_array($campo['chave'], $dimensoes, true) || in_array($campo['chave'], $metricas, true) || in_array($campo['chave'], $camposDeLinha, true)))
                                    <button type="button" aria-label="Remover {{ $seleccionadas[$chave] }}"
                                        wire:loading.attr="disabled" x-on:click="marcar([@js($campo)], false)">×</button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    </div>
</div>
