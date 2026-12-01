<?php

declare(strict_types=1);

use Filament\Relatorios\Widgets\TabelaDoRelatorio;

it('uma categoria com algarismos sai como vem: o ano 2026 nao vira 2 026', function (): void {
    expect(TabelaDoRelatorio::celula('ano', '2026', categoria: true))->toBe('2026')
        ->and(TabelaDoRelatorio::celula('numero', 20260017, categoria: true))->toBe('20260017');
});

it('uma medida sai com espaco nos milhares e virgula decimal', function (): void {
    expect(TabelaDoRelatorio::celula('valor', '2026'))->toBe('2 026')
        ->and(TabelaDoRelatorio::celula('media', 11.987))->toBe('11,99')
        ->and(TabelaDoRelatorio::celula('media', null))->toBe('sem dados');
});
