<?php

declare(strict_types=1);

namespace Filament\Relatorios\Ligadores\Omissao;

use Filament\Relatorios\Ligadores\CabecalhoDosDocumentos;
use Filament\Relatorios\Ligadores\Empresa;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** O nome da empresa, sem logotipo. */
final class CabecalhoSimples implements CabecalhoDosDocumentos
{
    public function __construct(private readonly Empresa $empresa) {}

    public function nome(string $empresa): string
    {
        return $this->empresa->nome($empresa);
    }

    public function subtitulo(string $empresa): ?string
    {
        return null;
    }

    public function logotipoParaPdf(): ?string
    {
        return null;
    }

    public function cabecalhoNoExcel(Worksheet $folha, string $empresa, string $titulo, string $colunaAoLado): string
    {
        $folha->setCellValueExplicit('A1', $this->nome($empresa), DataType::TYPE_STRING);
        $folha->setCellValueExplicit('A2', $titulo, DataType::TYPE_STRING);
        $estilo = $folha->getStyle('A1:A2');
        $estilo->getFont()->setBold(true)->setSize(13);
        $estilo->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        return 'A';
    }
}
