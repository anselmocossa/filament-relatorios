<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * As escolhas de cada empresa sobre a fonte automatica (ligada, ecras
 * desligados, colunas escondidas), e a chave da fonte nos blocos com espaco
 * para as chaves dos ecras (auto:slug).
 *
 * Portavel: Postgres, SQL Server e SQLite. JSON simples (no SQL Server fica
 * nvarchar(max)).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('definicoes_de_relatorios', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tenant_id', 64)->unique();
            $table->boolean('fonte_automatica')->default(true);
            $table->json('fontes_desligadas')->nullable();
            $table->json('colunas_escondidas')->nullable();
            $table->unsignedBigInteger('actualizado_por')->nullable();
            $table->timestamps();
        });

        Schema::table('blocos_relatorio', function (Blueprint $table): void {
            $table->string('dominio', 80)->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('definicoes_de_relatorios');
    }
};
