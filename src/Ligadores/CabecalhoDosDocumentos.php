<?php

declare(strict_types=1);

namespace Filament\Relatorios\Ligadores;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** O cabecalho do PDF e do Excel: nome, linha de baixo e logotipo. */
interface CabecalhoDosDocumentos
{
    public function nome(string $empresa): string;

    /** A linha por baixo do nome (endereco, dominio); null para nao mostrar. */
    public function subtitulo(string $empresa): ?string;

    /** O logotipo para o dompdf (data URI ou caminho); null sem logotipo. */
    public function logotipoParaPdf(): ?string;

    /**
     * As duas primeiras linhas da folha de resumo do Excel: o nome da empresa
     * e o titulo. Devolve a coluna onde ficou o nome.
     */
    public function cabecalhoNoExcel(Worksheet $folha, string $empresa, string $titulo, string $colunaAoLado): string;
}
