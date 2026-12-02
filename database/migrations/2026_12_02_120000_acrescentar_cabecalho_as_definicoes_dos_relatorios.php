<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O cabecalho dos documentos de cada empresa (nome, subtitulo e logotipo do
 * PDF e do Excel), gravado no ecra Definicoes dos relatorios.
 *
 * Portavel: Postgres, SQL Server e SQLite. JSON simples (no SQL Server fica
 * nvarchar(max)).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('definicoes_de_relatorios', function (Blueprint $table): void {
            $table->json('cabecalho')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('definicoes_de_relatorios', function (Blueprint $table): void {
            $table->dropColumn('cabecalho');
        });
    }
};
