<?php

declare(strict_types=1);

return [

    /*
    | As fontes de dados: classes que implementam
    | Filament\Reports\Motor\DefinicaoDeDominio. Cada uma declara as
    | dimensoes, as metricas, as relacoes e a consulta base, e aparece sozinha
    | no assistente.
    */

    'dominios' => [],

    /*
    | A fonte automatica: cada ecra (recurso) dos paineis com o plugin passa a
    | ser uma fonte de dados, com as colunas que a lista do ecra mostra, e so
    | a ve quem pode abrir o ecra. Uma fonte declarada com o mesmo modelo
    | ganha a automatica.
    |
    | Isto e o tecto do programador; a empresa escolhe dentro dele no ecra
    | Definicoes dos relatorios, sem nunca o passar.
    |
    |   ligada              false desliga tudo, para todas as empresas
    |   modelos.incluir     so estes modelos (ou recursos); vazio e todos os do
    |                       projecto (os ecras de pacotes, como o Shield, so
    |                       entram se o recurso estiver aqui)
    |   modelos.excluir     nunca estes modelos (ou recursos)
    |   colunas_escondidas  colunas que nunca saem: '*' em todos os modelos,
    |                       ou a classe do modelo => [colunas]
    */

    'fonte_automatica' => [
        'ligada' => true,
        'modelos' => [
            'incluir' => [],
            'excluir' => [],
        ],
        'colunas_escondidas' => [
            '*' => ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'],
        ],
    ],

    /*
    | Os ligadores: o que o centro pergunta ao projecto. Cada chave e o nome do
    | contrato em Filament\Reports\Ligadores; vazio usa a omissao do plugin.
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

    /*
    | O cabecalho do PDF e do Excel (ligador CabecalhoSimples). O que a empresa
    | grava no ecra Definicoes dos relatorios ganha a isto.
    |
    |   nome       vazio: o nome da empresa (ligador Empresa; numa so, app.name)
    |   subtitulo  texto (uma linha por quebra) ou HTML com <b>, <i> e <u>;
    |              ate 3 linhas
    |   logotipo   endereco ou caminho de uma imagem da pasta public;
    |              null: o logotipo do painel (brandLogo); false: sem logotipo
    |   no_ecra    false esconde a seccao do ecra Definicoes
    */

    'cabecalho' => [
        'nome' => null,
        'subtitulo' => null,
        'logotipo' => null,
        'no_ecra' => true,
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
        'definicoes' => 'View:DefinicoesDosRelatorios',
    ],

    /* O fuso das datas dos relatorios. Vazio: o app.timezone. */

    'fuso' => null,

    /* Onde ficam os PDF e os Excel exportados (ligador FicheirosNoDisco). */

    'disco' => null,

    'pasta' => 'reports',

    /* Palavras que mudam de projecto para projecto. */

    'textos' => [
        'empresa' => 'empresa',
    ],

    /* Quantas corridas se guardam por relatorio (as mais antigas sao podadas). */

    'corridas_guardadas' => 30,

    /* Tecto de linhas que um bloco de tabela mostra de uma vez. */

    'linhas_por_bloco' => 50,

    /*
    | Tecto de linhas de cada tabela no PDF (o Excel leva todas). O dompdf gasta
    | perto de meio megabyte por linha de uma tabela larga.
    */

    'linhas_no_pdf' => 250,

    /* A letra dos graficos do PDF (GD com FreeType). Vazio: a do dompdf. */

    'letra_dos_graficos' => null,

];
