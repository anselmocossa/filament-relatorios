<?php

declare(strict_types=1);

namespace Filament\Reports\Ligadores\Omissao;

use Filament\Reports\Ligadores\CabecalhoDosDocumentos;
use Filament\Reports\Ligadores\Empresa;
use Filament\Reports\Servicos\Cabecalho\DefinicoesDoCabecalho;
use Filament\Reports\Servicos\Cabecalho\Logotipo;
use Filament\Reports\Servicos\Cabecalho\Subtitulo;
use Illuminate\Support\HtmlString;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * O cabecalho da omissao: o nome, o subtitulo e o logotipo que a empresa
 * gravou no ecra Definicoes dos relatorios; o que nao gravou vem do plugin
 * (config reports.cabecalho) e, por fim, do nome da empresa e do logotipo do
 * painel.
 */
final class CabecalhoSimples implements CabecalhoDosDocumentos
{
    public function __construct(private readonly Empresa $empresa) {}

    public function nome(string $empresa): string
    {
        return $this->definicoes()->da($empresa)['nome']
            ?? $this->nomeDoSistema($empresa);
    }

    /** O nome quando a empresa nao gravou nenhum: o do plugin ou o da empresa. */
    public function nomeDoSistema(string $empresa): string
    {
        $configurado = trim((string) config('reports.cabecalho.nome', ''));

        return $configurado !== '' ? $configurado : $this->empresa->nome($empresa);
    }

    public function subtitulo(string $empresa): ?HtmlString
    {
        return Subtitulo::paraPdf($this->textoDoSubtitulo($empresa));
    }

    public function logotipoParaPdf(): ?string
    {
        return $this->logotipo(DefinicoesDoCabecalho::empresaActual())?->paraPdf();
    }

    /** O logotipo que sai nos documentos da empresa, ou null sem nenhum. */
    public function logotipo(string $empresa): ?Logotipo
    {
        $definicoes = $this->definicoes();

        return match ($definicoes->da($empresa)['logotipo']) {
            DefinicoesDoCabecalho::NENHUM => null,
            DefinicoesDoCabecalho::OUTRO => $definicoes->ficheiroDoLogotipo($empresa) ?? $definicoes->logotipoDoSistema(),
            default => $definicoes->logotipoDoSistema(),
        };
    }

    /**
     * O logotipo em A1 (quando e PNG, JPG, GIF ou WebP) e, ao lado, o nome e o
     * titulo; por baixo, uma linha da folha por linha do subtitulo. As linhas
     * do subtitulo entram antes dos dados, que descem.
     */
    public function cabecalhoNoExcel(Worksheet $folha, string $empresa, string $titulo, string $colunaAoLado): string
    {
        $linhas = Subtitulo::linhas($this->textoDoSubtitulo($empresa));

        if ($linhas !== []) {
            $folha->insertNewRowBefore(3, count($linhas));
        }

        $larguraDoLogotipo = $this->desenharLogotipo($folha, $empresa);
        $coluna = $larguraDoLogotipo > 0 ? $colunaAoLado : 'A';
        $vizinha = chr(ord($coluna) + 1);

        $folha->setCellValueExplicit($coluna.'1', $this->nome($empresa), DataType::TYPE_STRING);
        $folha->setCellValueExplicit($coluna.'2', $titulo, DataType::TYPE_STRING);
        $estilo = $folha->getStyle($coluna.'1:'.$coluna.'2');
        $estilo->getFont()->setBold(true)->setSize(13);
        $estilo->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        foreach ($linhas as $indice => $linha) {
            $celula = $coluna.($indice + 3);
            $folha->getCell($celula)->setValue(Subtitulo::paraExcel($linha));
            // Juntada a vizinha, como o nome: o texto comprido nao alarga a coluna.
            $folha->mergeCells($celula.':'.$vizinha.($indice + 3));
        }

        if ($larguraDoLogotipo > 0) {
            $this->alargarParaOLogotipo($folha, $larguraDoLogotipo);
        }

        return $coluna;
    }

    private function textoDoSubtitulo(string $empresa): ?string
    {
        return $this->definicoes()->da($empresa)['subtitulo']
            ?? (is_string(config('reports.cabecalho.subtitulo')) ? config('reports.cabecalho.subtitulo') : null);
    }

    /** Poe o logotipo em A1. Devolve a largura em pixeis, 0 sem logotipo. */
    private function desenharLogotipo(Worksheet $folha, string $empresa): int
    {
        $desenho = $this->logotipo($empresa)?->paraExcel();

        if ($desenho === null) {
            return 0;
        }

        $desenho->setName('Logotipo');
        $desenho->setDescription($this->nome($empresa));
        $desenho->setHeight(48);

        // Um logotipo largo (so letras) fica mais baixo, nunca mais largo.
        if ($desenho->getWidth() > 200) {
            $desenho->setWidth(200);
        }

        $desenho->setCoordinates('A1');
        $desenho->setOffsetX(4);
        $desenho->setOffsetY(4);
        $desenho->setWorksheet($folha);

        $folha->getRowDimension(1)->setRowHeight(28);
        $folha->getRowDimension(2)->setRowHeight(28);

        return $desenho->getWidth() + 8;
    }

    /**
     * A coluna A ajusta-se ao texto dela; se o logotipo for mais largo, tapava
     * o nome ao lado. Entao a coluna fica com a largura do logotipo.
     */
    private function alargarParaOLogotipo(Worksheet $folha, int $pixeis): void
    {
        $dimensao = $folha->getColumnDimension('A');
        $folha->calculateColumnWidths();
        // Uma unidade de largura do Excel sao cerca de 7 pixeis na letra da omissao.
        $necessaria = (int) ceil($pixeis / 7) + 1;

        if ($dimensao->getWidth() < $necessaria) {
            $dimensao->setAutoSize(false)->setWidth($necessaria);
        }
    }

    /** Lido a cada chamada: o ligador vive o processo inteiro, as definicoes nao. */
    private function definicoes(): DefinicoesDoCabecalho
    {
        return app(DefinicoesDoCabecalho::class);
    }
}
