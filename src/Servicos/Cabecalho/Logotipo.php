<?php

declare(strict_types=1);

namespace Filament\Reports\Servicos\Cabecalho;

use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use Throwable;

/**
 * Uma imagem de logotipo ja lida: o conteudo e o tipo. Vem do ficheiro que a
 * empresa carregou, do caminho posto no plugin ou do logotipo do painel
 * (brandLogo).
 *
 * O PDF aceita PNG, JPG, GIF, WebP e SVG. O Excel nao desenha SVG: com um
 * logotipo SVG a folha sai so com o nome.
 */
final class Logotipo
{
    /** Um logotipo maior do que isto nao se le (nem para o PDF). */
    public const TAMANHO_MAXIMO = 2 * 1024 * 1024;

    private const RASTER = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private function __construct(
        public readonly string $conteudo,
        public readonly string $tipo,
    ) {}

    public static function doConteudo(string $conteudo): ?self
    {
        if ($conteudo === '' || strlen($conteudo) > self::TAMANHO_MAXIMO) {
            return null;
        }

        $imagem = @getimagesizefromstring($conteudo);

        if ($imagem !== false && in_array($imagem['mime'], self::RASTER, true)) {
            return new self($conteudo, $imagem['mime']);
        }

        if (preg_match('/<svg[\s>]/i', substr($conteudo, 0, 4096)) === 1) {
            return new self($conteudo, 'image/svg+xml');
        }

        return null;
    }

    public static function doFicheiro(string $caminho): ?self
    {
        if (! is_file($caminho) || ! is_readable($caminho) || filesize($caminho) > self::TAMANHO_MAXIMO) {
            return null;
        }

        return self::doConteudo((string) file_get_contents($caminho));
    }

    public static function doDisco(string $disco, string $caminho): ?self
    {
        try {
            $armazem = Storage::disk($disco);

            if (! $armazem->exists($caminho) || $armazem->size($caminho) > self::TAMANHO_MAXIMO) {
                return null;
            }

            return self::doConteudo((string) $armazem->get($caminho));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Um logotipo dado como no brandLogo do Filament: um endereco do proprio
     * site (http://.../images/logo.svg ou /images/logo.svg, lido da pasta
     * public), um caminho no disco ou um data URI. Enderecos de outros sites
     * nao se vao buscar.
     */
    public static function doEndereco(string $endereco): ?self
    {
        $endereco = trim($endereco);

        if ($endereco === '') {
            return null;
        }

        if (str_starts_with($endereco, 'data:')) {
            return self::doDataUri($endereco);
        }

        if (! preg_match('#^https?://#i', $endereco) && is_file($endereco)) {
            return self::doFicheiro($endereco);
        }

        $caminho = rawurldecode((string) parse_url($endereco, PHP_URL_PATH));

        if ($caminho === '' || str_contains($caminho, '..')) {
            return null;
        }

        foreach (self::candidatosNaPastaPublica($caminho) as $candidato) {
            if (is_file($candidato)) {
                return self::doFicheiro($candidato);
            }
        }

        return null;
    }

    /**
     * O logotipo do painel que tem o plugin (o do modo claro: o papel e
     * branco). Fora de um pedido (fila, comandos) vale o primeiro painel com
     * o plugin.
     */
    public static function doPainel(): ?self
    {
        try {
            $logotipo = self::painel()?->getBrandLogo();
        } catch (Throwable) {
            return null;
        }

        return is_string($logotipo) ? self::doEndereco($logotipo) : null;
    }

    public function ehSvg(): bool
    {
        return $this->tipo === 'image/svg+xml';
    }

    public function paraPdf(): string
    {
        return 'data:'.$this->tipo.';base64,'.base64_encode($this->conteudo);
    }

    /** Para o Excel, ou null quando e SVG (o Excel nao o desenha). */
    public function paraExcel(): ?MemoryDrawing
    {
        if ($this->ehSvg()) {
            return null;
        }

        try {
            return MemoryDrawing::fromString($this->conteudo);
        } catch (Throwable) {
            return null;
        }
    }

    private static function painel(): ?Panel
    {
        $actual = Filament::getCurrentPanel();

        if ($actual?->hasPlugin('reports')) {
            return $actual;
        }

        foreach (Filament::getPanels() as $painel) {
            if ($painel->hasPlugin('reports')) {
                return $painel;
            }
        }

        return $actual;
    }

    private static function doDataUri(string $uri): ?self
    {
        if (preg_match('#^data:[^;,]+(;base64)?,(.*)$#s', $uri, $partes) !== 1) {
            return null;
        }

        $conteudo = $partes[1] === ';base64' ? base64_decode($partes[2], true) : rawurldecode($partes[2]);

        return $conteudo === false ? null : self::doConteudo($conteudo);
    }

    /**
     * O caminho do endereco dentro da pasta public, com e sem o prefixo do
     * site (um projecto servido em /sub tem enderecos /sub/images/...).
     *
     * @return list<string>
     */
    private static function candidatosNaPastaPublica(string $caminho): array
    {
        $candidatos = [public_path(ltrim($caminho, '/'))];
        $prefixo = trim((string) parse_url(url('/'), PHP_URL_PATH), '/');

        if ($prefixo !== '' && str_starts_with(ltrim($caminho, '/'), $prefixo.'/')) {
            $candidatos[] = public_path(substr(ltrim($caminho, '/'), strlen($prefixo) + 1));
        }

        return $candidatos;
    }
}
