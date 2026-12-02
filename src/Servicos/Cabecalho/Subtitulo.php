<?php

declare(strict_types=1);

namespace Filament\Reports\Servicos\Cabecalho;

use DOMDocument;
use Illuminate\Support\HtmlString;
use PhpOffice\PhpSpreadsheet\Helper\Html;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\RichText\Run;
use PhpOffice\PhpSpreadsheet\Style\Color;

/**
 * O subtitulo do cabecalho (endereco, NUIT, contacto): ate tres linhas, cada
 * uma com negrito, italico e sublinhado e mais nada. Vem do editor do ecra
 * (um <p> por linha) ou do plugin (texto com uma linha por quebra).
 *
 * Tudo o que nao e uma destas tres marcas sai ao limpar: imagens, ligacoes,
 * estilos e atributos. O dompdf vai buscar imagens a enderecos externos, por
 * isso nada do que a empresa escreve pode trazer uma.
 */
final class Subtitulo
{
    public const MAXIMO_DE_LINHAS = 3;

    private const MARCAS = ['b', 'strong', 'i', 'em', 'u'];

    /**
     * As linhas com texto, ja limpas, em HTML.
     *
     * @return list<string>
     */
    public static function linhas(?string $texto): array
    {
        $texto = trim((string) $texto);

        if ($texto === '') {
            return [];
        }

        if (! str_contains($texto, '<')) {
            return self::comTexto(array_map(
                fn (string $linha): string => e(trim($linha)),
                preg_split('/\R/u', $texto) ?: [],
            ));
        }

        $texto = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $texto);
        // Cada bloco e cada quebra fecham uma linha.
        $texto = (string) preg_replace('#<br\s*/?>|</(p|div|h[1-6]|li|blockquote|pre)\s*>#i', "\n", $texto);
        $texto = strip_tags($texto, self::MARCAS);
        $texto = (string) preg_replace('#<(/?)(b|strong|i|em|u)\b[^>]*>#i', '<$1$2>', $texto);

        return self::comTexto(array_map(self::equilibrar(...), explode("\n", $texto)));
    }

    /** O que se grava: um <p> por linha, ou null sem texto. */
    public static function paraGuardar(?string $texto): ?string
    {
        $linhas = self::linhas($texto);

        return $linhas === [] ? null : '<p>'.implode('</p><p>', $linhas).'</p>';
    }

    /** Para o PDF: as linhas separadas por <br>, ou null sem texto. */
    public static function paraPdf(?string $texto): ?HtmlString
    {
        $linhas = self::linhas($texto);

        return $linhas === [] ? null : new HtmlString(implode('<br>', $linhas));
    }

    /** Uma linha numa celula do Excel, com o negrito, o italico e o sublinhado. */
    public static function paraExcel(string $linha): RichText
    {
        $texto = (new Html)->toRichTextObject($linha);

        foreach ($texto->getRichTextElements() as $parte) {
            if ($parte instanceof Run) {
                $parte->getFont()?->setSize(10)->setColor(new Color('FF555555'));
            }
        }

        return $texto;
    }

    /**
     * Fecha as marcas que ficaram abertas no fim da linha (um <br> dentro de
     * um negrito parte-o em duas), para nao passarem as linhas seguintes.
     */
    private static function equilibrar(string $linha): string
    {
        $linha = trim($linha);

        if (! str_contains($linha, '<')) {
            return $linha;
        }

        $documento = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="utf-8"?><div>'.$linha.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        $raiz = $documento->getElementsByTagName('div')->item(0);

        if ($raiz === null) {
            return e(strip_tags($linha));
        }

        $html = '';

        foreach ($raiz->childNodes as $filho) {
            $html .= $documento->saveHTML($filho);
        }

        return trim($html);
    }

    /**
     * @param  list<string>  $linhas
     * @return list<string>
     */
    private static function comTexto(array $linhas): array
    {
        return array_values(array_filter(
            $linhas,
            fn (string $linha): bool => trim(html_entity_decode(strip_tags($linha), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\u{00A0}") !== '',
        ));
    }
}
