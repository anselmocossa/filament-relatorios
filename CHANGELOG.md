# Changelog

As mudanças do `filament-relatorios`, no formato [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/).

## [0.2.0] - 2026-12-01

A fonte automática: os ecrãs do painel servem de fonte aos relatórios, sem escrever código.

### Adicionado
- Cada recurso do painel com página de lista é uma fonte (`auto:` mais o slug do recurso), com as
  colunas que a lista mostra: datas (dia, semana, mês e ano), medidas (soma, média, mínimo e
  máximo), categorias (texto, booleano, enum, relação `pertence a`) e o detalhe. Há sempre a
  Contagem. Vê a fonte quem pode abrir o ecrã (`canViewAny` do recurso).
- Ficam de fora: colunas calculadas no ecrã, atributos `$hidden`, json e binários, recursos de
  pacotes (salvo em `incluir`) e os ecrãs cuja tabela não se monta (com o motivo no log).
- Uma fonte declarada à mão ganha à automática do mesmo modelo (contrato opcional `TemModelo`).
- Isolamento: com empresas e uma tabela com `tenant_id`, a consulta e os rótulos das relações
  filtram pela empresa pedida de forma explícita.
- Config `fonte_automatica`: ligar ou desligar, `modelos.incluir` e `modelos.excluir`,
  `colunas_escondidas` (para todos os modelos e por modelo). É o tecto: o administrador nunca o
  passa.
- Ecrã «Definições dos relatórios» (botão no centro, permissão `View:DefinicoesDosRelatorios`):
  por empresa, ligar ou desligar tudo, os ecrãs que entram e as colunas escondidas, pela ordem do
  menu.
- O passo da fonte do assistente agrupa as fontes: «Fontes da casa» e depois os grupos do menu,
  com o número de colunas.
- Um relatório cuja fonte foi desligada fica na lista com o aviso, sem Abrir, Editar nem
  Duplicar; os agendamentos não correm, guardam o motivo e retomam quando a fonte volta.
- Migração `definicoes_de_relatorios`; `blocos_relatorio.dominio` passa a 80 caracteres.

- SQL Server: a subconsulta do rótulo de uma relação usa `TOP 1` (`Dialecto::umValor`) e a média
  de inteiros não sai truncada (`Dialecto::media`). Testado à unidade; a prova numa base SQL Server
  fica para a Gasnac.
- Os testes correm também em SQL Server com `RELATORIOS_TEST_DRIVER=sqlsrv`.

### Mudado
- Só Filament 5 (`filament/filament: ^5.0`): nenhum projecto da casa usa o 4 e o ecrã das
  definições usa componentes do 5.

### Corrigido
- A secção «Coluna de data por tipo de dados» do assistente aparecia vazia quando nenhuma fonte
  tinha mais do que uma data.

## [0.1.1] - 2026-12-01

Ensaio num segundo projecto (o demo do Filament: SQLite, Filament 5.6, Laravel 12).

### Adicionado
- `Dialecto::truncarData()` também em SQLite (dia, semana a começar à segunda, mês e ano).

### Corrigido
- O assistente dava erro 500 no Filament 5.6: o `maxRules()` e o `maxNestingDepth()` dos filtros só
  existem nas versões mais novas. Passam por `Compat\ArvoreDeRegras`, e o motor continua a recusar
  árvores acima dos mesmos limites.
- Uma tabela de uma fonte simples (sem várias categorias) perdia a categoria ao gravar: a
  pré-visualização mostrava-a e o relatório saía com uma linha só. Retirar a coluna da categoria
  também a tira mesmo.
- Na página do relatório, depois de duas exportações seguidas, as Execuções apareciam duas vezes,
  os Agendamentos desapareciam e o botão Exportar deixava de abrir: as tabelas embutidas passam a
  ter chave própria.
- Os exemplos do assistente vinham do Escola («Alunos por sexo», «capacidade - turmas», «em cada
  turma»): passam a usar os campos da fonte escolhida.

## [0.1.0] - 2026-12-01

### Adicionado
- O centro de relatórios do Escola passa a pacote: centro, assistente, página do relatório,
  recurso dos relatórios guardados, widgets, motor de consulta, exportação PDF e Excel,
  agendamentos por email e poda das corridas.
- Ligadores para o que muda de projecto para projecto (empresa, módulos, ficheiros, cabeçalho dos
  documentos, períodos, regra de aprovação), cada um com uma omissão que funciona sem configurar.
- `Dialecto::truncarData()` para agrupar datas em Postgres e em SQL Server.
- Uma migração publicável e portável com as cinco tabelas.
- Funciona com o Excel 3.1 e o 4.

### Corrigido
- O Excel exportado ia para o disco por omissão e não para o disco das exportações.
- A medida «Aprovação» oferecia-se sem regra para a calcular.
- O «Lugar» das tabelas não tinha interruptor no assistente: passa a secção «Lugar» com
  «Mostrar o lugar», a medida e o grupo onde recomeça (a coluna Lugar fica em primeiro).
- O ano e as outras categorias saíam com espaço de milhares («2 026»): uma categoria sai como vem.
- A descrição comprida enchia a lista do centro: corta aos 80 caracteres e fica inteira na dica.
- O gestor de colunas das tabelas de pré-visualização do assistente enchia a consola com
  «column is not defined»: na pré-visualização as colunas escolhem-se no formulário e a tabela
  sai sem gestor; no relatório gravado o gestor fica.
