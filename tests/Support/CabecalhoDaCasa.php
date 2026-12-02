<?php

declare(strict_types=1);

namespace Filament\Reports\Tests\Support;

use Filament\Reports\Ligadores\CabecalhoDosDocumentos;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Um cabecalho do proprio projecto, como o do Escola: decide tudo no codigo. */
final class CabecalhoDaCasa implements CabecalhoDosDocumentos
{
    public function nome(string $empresa): string
    {
        return 'Casa & Filhos';
    }

    public function subtitulo(string $empresa): ?string
    {
        return 'Rua <A> & B';
    }

    public function logotipoParaPdf(): ?string
    {
        return null;
    }

    public function cabecalhoNoExcel(Worksheet $folha, string $empresa, string $titulo, string $colunaAoLado): string
    {
        $folha->setCellValue('A1', $this->nome($empresa));
        $folha->setCellValue('A2', $titulo);

        return 'A';
    }
}
