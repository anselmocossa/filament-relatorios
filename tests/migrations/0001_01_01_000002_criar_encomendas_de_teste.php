<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** So para os testes da fonte automatica: clientes e encomendas, com um ecra cada. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes_de_teste', function (Blueprint $table): void {
            $table->id();
            $table->string('nome', 80);
            $table->string('nuit', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('encomendas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cliente_id')->nullable();
            $table->string('codigo', 20);
            $table->string('estado', 20);
            $table->string('canal', 20)->nullable();
            $table->decimal('total', 12, 2)->default(0);
            $table->unsignedInteger('quantidade')->default(0);
            $table->unsignedInteger('numero')->default(0);
            $table->boolean('urgente')->default(false);
            $table->string('segredo', 40)->nullable();
            $table->string('notas', 200)->nullable();
            $table->timestamp('feita_em')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('encomendas');
        Schema::dropIfExists('clientes_de_teste');
    }
};
