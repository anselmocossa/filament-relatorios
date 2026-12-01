# filament-relatorios

Centro de relatórios para painéis Filament 5, Laravel 11 a 13, Postgres e SQL Server (e SQLite, para ensaios).

O utilizador monta relatórios num assistente: blocos de tabela, gráfico, número e texto sobre as
fontes de dados que o projecto declara. Vê-os no painel, exporta-os em PDF e Excel e agenda o envio
por email. Nasceu no centro de relatórios do Escola e é o mesmo código.

## Instalar

```bash
composer require anselmocossa/filament-relatorios
php artisan vendor:publish --tag=relatorios-config
php artisan vendor:publish --tag=relatorios-migrations
php artisan migrate
```

No painel:

```php
use Filament\Relatorios\RelatoriosPlugin;

$panel->plugin(RelatoriosPlugin::make());
```

Os comandos `relatorios:correr-agendamentos` (de 5 em 5 minutos) e `relatorios:podar-corridas`
(uma vez por dia) entram no agendador do projecto.

## Fontes de dados

Cada fonte é uma classe que implementa `Filament\Relatorios\Motor\DefinicaoDeDominio`: chave,
rótulo, permissão, dimensões, métricas, colunas de data, colunas do detalhe, filtros e a consulta
base para uma empresa. Regista-se em `config/relatorios.php`, chave `dominios`. Para datas
agrupadas por dia, semana, mês ou ano, usar `Filament\Relatorios\Sql\Dialecto::truncarData()`, que
escreve o SQL certo para Postgres, para SQL Server e para SQLite.

## Fonte automática

Sem declarar nada, cada recurso do painel com página de lista é uma fonte: as colunas que a lista
mostra viram categorias, medidas, datas e detalhe, com os rótulos do ecrã, e só vê a fonte quem
pode abrir o ecrã. A consulta é a do recurso (`getEloquentQuery()`); com empresas, filtra pela
empresa pedida. Uma fonte declarada do mesmo modelo ganha à automática.

Não entram as colunas que o ecrã calcula, os atributos `$hidden`, json e binários, nem os recursos
que vêm de pacotes. O programador põe o tecto em `config/relatorios.php`:

```php
'fonte_automatica' => [
    'ligada' => true,
    'modelos' => [
        'incluir' => [],   // vazio: todos os recursos do painel
        'excluir' => [],   // modelos ou recursos que nunca entram
    ],
    'colunas_escondidas' => [
        '*' => ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'],
        // App\Models\Cliente::class => ['nuit'],
    ],
],
```

Dentro do tecto, o administrador escolhe no ecrã **Definições dos relatórios** (botão no centro,
permissão `View:DefinicoesDosRelatorios`), por empresa: ligar ou desligar tudo, os ecrãs que
entram e as colunas que ficam de fora. Um relatório cuja fonte foi desligada fica na lista com o
aviso e não executa; volta quando a fonte se liga de novo.

## Ligadores

O que o centro pergunta ao projecto. Cada um tem uma omissão; troca-se em `relatorios.ligadores`.

| Ligador | Para quê | Omissão |
|---|---|---|
| `Empresa` | empresa actual e isolamento dos registos | uma empresa só (`EmpresaUnica`) |
| `Modulos` | se o módulo de uma fonte está ligado | todos ligados |
| `Ficheiros` | disco e pasta das exportações | `relatorios.disco`, pasta por empresa |
| `CabecalhoDosDocumentos` | nome, subtítulo e logotipo no PDF e no Excel | o nome da aplicação |
| `Periodos` | períodos próprios (ex.: ano lectivo) | nenhum além dos fixos |
| `RegraDeAprovacao` | a medida «Aprovação» | não há (a medida não se oferece) |

## Permissões

`View:CentroDeRelatorios` para abrir o centro, `Gerir:Relatorio` para gerir os relatórios dos
outros e `View:DefinicoesDosRelatorios` para as definições; o papel de
`relatorios.permissoes.pode_tudo` vê tudo. Cada fonte declarada pede a sua permissão; uma fonte
automática segue o ecrã.
Os nomes mudam-se em `relatorios.permissoes`.

## Testes

Correm em Postgres, numa base própria (`relatorios_plugin_test`, ou `RELATORIOS_TEST_DB`):

```bash
createdb relatorios_plugin_test
composer test
```
