<?php

declare(strict_types=1);

use Filament\Relatorios\Pages\CentroDeRelatorios;
use Filament\Relatorios\Pages\Relatorios\AssistenteDeRelatorio;
use Filament\Relatorios\Pages\Relatorios\VerRelatorio;
use Filament\Relatorios\Tests\Support\Cenario;

it('o painel com o plugin mostra o centro, o assistente e o relatorio', function (): void {
    $quem = Cenario::conta();
    Cenario::vendas();
    $relatorio = Cenario::relatorio($quem);

    $this->actingAs($quem);

    $this->get(CentroDeRelatorios::getUrl())->assertOk()->assertSee('Vendas por loja');
    $this->get(AssistenteDeRelatorio::getUrl())->assertOk();
    $this->get(VerRelatorio::getUrl(['relatorio' => $relatorio->getKey()]))->assertOk()->assertSee('Valor por loja');
});

it('sem a permissao do centro da 403', function (): void {
    $quem = Cenario::conta(['ViewAny:Venda']);

    $this->actingAs($quem)->get(CentroDeRelatorios::getUrl())->assertForbidden();
});
