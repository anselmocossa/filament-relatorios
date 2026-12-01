<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** So para os testes: a tabela da fonte de teste «Vendas». */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendas', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id', 64);
            $table->string('loja', 40);
            $table->decimal('valor', 12, 2);
            $table->unsignedInteger('quantidade');
            $table->timestamp('vendida_em');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendas');
    }
};
