<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** So para os testes: os utilizadores e os papeis do Spatie. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });

        $permissoes = require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub';
        $permissoes->up();
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
