<?php

declare(strict_types=1);

namespace Filament\Reports\Ligadores;

use Illuminate\Contracts\Support\Htmlable;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** O cabecalho do PDF e do Excel: nome, linha de baixo e logotipo. */
interface CabecalhoDosDocumentos
{
    public function nome(string $empresa): string;

    /**
     * O que vai por baixo do nome (endereco, NUIT, dominio); null para nao
     * mostrar. Um texto sai como esta; um Htmlable sai como HTML (o da
     * omissao manda as linhas do editor, com negrito, italico e sublinhado).
     */
    public function subtitulo(string $empresa): string|Htmlable|null;

    /**
     * O logotipo para o dompdf (data URI ou caminho) da empresa actual; null
     * sem logotipo.
     */
    public function logotipoParaPdf(): ?string;

    /**
     * As duas primeiras linhas da folha de resumo do Excel: o nome da empresa
     * e o titulo. Devolve a coluna onde ficou o nome.
     */
    public function cabecalhoNoExcel(Worksheet $folha, string $empresa, string $titulo, string $colunaAoLado): string;
}
