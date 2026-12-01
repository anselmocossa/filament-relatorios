<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * As cinco tabelas do centro de relatorios, numa so migracao.
 *
 * Portavel: corre em Postgres e em SQL Server. A empresa e uma coluna de texto
 * sem chave estrangeira (cada projecto tem a sua tabela de empresas, ou nenhuma:
 * nesse caso fica o id da empresa unica). O autor tambem nao tem chave
 * estrangeira, porque a tabela dos utilizadores e do projecto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('relatorios', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tenant_id', 64)->index();
            $table->unsignedBigInteger('criado_por')->nullable()->index();
            $table->string('nome', 120);
            $table->text('descricao')->nullable();
            $table->string('tipo', 20)->default('tabela');
            $table->string('disponibilidade', 20)->default('privado');
            $table->string('estado', 20)->default('rascunho');
            $table->jsonb('filtros')->nullable();
            $table->jsonb('datas')->nullable();
            $table->jsonb('papeis_visiveis')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['tenant_id', 'disponibilidade']);
        });

        Schema::create('blocos_relatorio', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tenant_id', 64);
            $table->foreignUuid('relatorio_id')->constrained('relatorios')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordem')->default(1);
            $table->string('tipo', 20);
            $table->string('dominio', 40);
            $table->string('titulo', 120)->nullable();
            $table->jsonb('config')->nullable();
            $table->jsonb('filtros')->nullable();
            $table->jsonb('colunas_do_detalhe')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'relatorio_id', 'ordem']);
        });

        Schema::create('corridas_relatorio', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tenant_id', 64);
            $table->foreignUuid('relatorio_id')->constrained('relatorios')->cascadeOnDelete();
            $table->unsignedBigInteger('criado_por')->nullable();
            $table->string('estado', 20)->default('na_fila');
            $table->string('formato', 10)->default('pdf');
            $table->string('ficheiro')->nullable();
            $table->text('erro')->nullable();
            $table->jsonb('opcoes')->nullable();
            $table->timestamp('comecou_em')->nullable();
            $table->timestamp('terminou_em')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'relatorio_id', 'created_at']);
        });

        Schema::create('agendamentos_relatorio', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tenant_id', 64);
            $table->foreignUuid('relatorio_id')->constrained('relatorios')->cascadeOnDelete();
            $table->unsignedBigInteger('criado_por')->nullable();
            $table->jsonb('frequencia');
            $table->string('formato', 10)->default('pdf');
            $table->jsonb('destinatarios');
            $table->boolean('activo')->default(true);
            $table->timestamp('ultima_corrida_em')->nullable();
            $table->string('pausado_motivo')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'activo']);
        });

        Schema::create('medidas_de_relatorio', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tenant_id', 64);
            $table->string('fonte', 80);
            $table->string('nome', 120);
            $table->string('nome_normalizado', 160);
            $table->unsignedInteger('versao');
            $table->text('formula');
            $table->timestamps();
            $table->unique(['tenant_id', 'fonte', 'nome_normalizado', 'versao'], 'medidas_relatorio_empresa_fonte_nome_versao');
        });

        $this->restricoes();
    }

    public function down(): void
    {
        Schema::dropIfExists('medidas_de_relatorio');
        Schema::dropIfExists('agendamentos_relatorio');
        Schema::dropIfExists('corridas_relatorio');
        Schema::dropIfExists('blocos_relatorio');
        Schema::dropIfExists('relatorios');
    }

    /**
     * Os valores fechados ficam tambem na base, onde ela o sabe fazer com
     * ALTER TABLE (Postgres e SQL Server). Noutras (SQLite dos testes de um
     * projecto) fica so a validacao dos enums no codigo.
     */
    private function restricoes(): void
    {
        if (! in_array(DB::getDriverName(), ['pgsql', 'sqlsrv'], true)) {
            return;
        }

        $valores = [
            ['relatorios', 'relatorios_tipo_valido', 'tipo', ['tabela', 'grafico', 'painel', 'historia']],
            ['relatorios', 'relatorios_disponibilidade_valida', 'disponibilidade', ['privado', 'instituicao', 'papeis']],
            ['relatorios', 'relatorios_estado_valido', 'estado', ['rascunho', 'publicado']],
            ['blocos_relatorio', 'blocos_relatorio_tipo_valido', 'tipo', ['tabela', 'grafico', 'numero', 'texto']],
            ['corridas_relatorio', 'corridas_relatorio_estado_valido', 'estado', ['na_fila', 'a_correr', 'concluida', 'falhada']],
            ['corridas_relatorio', 'corridas_relatorio_formato_valido', 'formato', ['pdf', 'xlsx']],
            ['agendamentos_relatorio', 'agendamentos_relatorio_formato_valido', 'formato', ['pdf', 'xlsx']],
        ];

        foreach ($valores as [$tabela, $nome, $coluna, $lista]) {
            $em = implode(', ', array_map(fn (string $v): string => "'{$v}'", $lista));
            DB::statement("ALTER TABLE {$tabela} ADD CONSTRAINT {$nome} CHECK ({$coluna} IN ({$em}))");
        }
    }
};
