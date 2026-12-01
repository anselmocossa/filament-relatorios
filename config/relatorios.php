<?php

declare(strict_types=1);

return [

    /*
    | As fontes de dados: classes que implementam
    | Filament\Relatorios\Motor\DefinicaoDeDominio. Cada uma declara as
    | dimensoes, as metricas, as relacoes e a consulta base, e aparece sozinha
    | no assistente.
    */

    'dominios' => [],

    /*
    | Os ligadores: o que o centro pergunta ao projecto. Cada chave e o nome do
    | contrato em Filament\Relatorios\Ligadores; vazio usa a omissao do plugin.
    |
    |   Empresa                 empresa actual e isolamento (omissao: empresa unica)
    |   Modulos                 se o modulo de uma fonte esta ligado (omissao: todos)
    |   Ficheiros               disco e pasta das exportacoes
    |   CabecalhoDosDocumentos  nome, subtitulo e logotipo no PDF e no Excel
    |   Periodos                periodos proprios do projecto (ex.: ano lectivo)
    |   RegraDeAprovacao        a medida «Aprovacao» (omissao: nao ha)
    */

    'ligadores' => [
        'Empresa' => null,
        'Modulos' => null,
        'Ficheiros' => null,
        'CabecalhoDosDocumentos' => null,
        'Periodos' => null,
        'RegraDeAprovacao' => null,
    ],

    /* O id da empresa quando o projecto so tem uma. */

    'empresa_unica' => '00000000-0000-0000-0000-000000000000',

    /* O modelo dos utilizadores (autor, destinatarios). Vazio: o do auth. */

    'utilizador' => null,

    /*
    | As permissoes do centro. pode_tudo e o papel que ve e gere tudo.
    */

    'permissoes' => [
        'pode_tudo' => 'super_admin',
        'ver_centro' => 'View:CentroDeRelatorios',
        'gerir' => 'Gerir:Relatorio',
    ],

    /* O fuso das datas dos relatorios. Vazio: o app.timezone. */

    'fuso' => null,

    /* Onde ficam os PDF e os Excel exportados (ligador FicheirosNoDisco). */

    'disco' => null,

    'pasta' => 'relatorios',

    /* Palavras que mudam de projecto para projecto. */

    'textos' => [
        'empresa' => 'empresa',
    ],

    /* Quantas corridas se guardam por relatorio (as mais antigas sao podadas). */

    'corridas_guardadas' => 30,

    /* Tecto de linhas que um bloco de tabela mostra de uma vez. */

    'linhas_por_bloco' => 50,

    /* A letra dos graficos do PDF (GD com FreeType). Vazio: a do dompdf. */

    'letra_dos_graficos' => null,

];
