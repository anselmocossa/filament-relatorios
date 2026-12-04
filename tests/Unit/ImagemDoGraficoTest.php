<?php

declare(strict_types=1);

use Filament\Reports\Servicos\Graficos\ImagemDoGrafico;
use Filament\Reports\Servicos\Graficos\PaletaDosGraficos;

/** Se a cor aparece nas primeiras linhas da imagem, onde fica a legenda das series. */
function corNoTopo(string $png, array $rgb, int $linhas = 40): bool
{
    $imagem = imagecreatefromstring($png);

    for ($y = 0; $y < $linhas; $y++) {
        for ($x = 0; $x < imagesx($imagem); $x++) {
            $cor = imagecolorat($imagem, $x, $y);

            if ([($cor >> 16) & 0xFF, ($cor >> 8) & 0xFF, $cor & 0xFF] === $rgb) {
                return true;
            }
        }
    }

    return false;
}

it('com mais de uma serie o grafico do PDF leva a legenda por cima', function (string $tipo): void {
    // A segunda serie fica a zero, no fundo do grafico: a cor dela no topo so pode vir da legenda.
    $grafico = fn (array $series): array => ['tipo' => $tipo, 'rotulos' => ['2025', '2026'], 'series' => $series];
    $govuro = ['nome' => 'Govuro', 'valores' => [10, 20]];
    $inhassoro = ['nome' => 'Inhassoro', 'valores' => [0, 0]];
    $segunda = PaletaDosGraficos::rgb()[1];

    $duas = app(ImagemDoGrafico::class)->png($grafico([$govuro, $inhassoro]));
    $uma = app(ImagemDoGrafico::class)->png($grafico([$govuro]));

    expect($duas)->toBeString()
        ->and(corNoTopo($duas, $segunda))->toBeTrue()
        ->and(corNoTopo($uma, $segunda))->toBeFalse();
})->with(['linha', 'misto']);
