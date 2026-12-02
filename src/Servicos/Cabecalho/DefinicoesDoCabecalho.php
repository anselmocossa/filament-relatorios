<?php

declare(strict_types=1);

namespace Filament\Reports\Servicos\Cabecalho;

use Filament\Reports\Ligadores\CabecalhoDosDocumentos;
use Filament\Reports\Ligadores\Empresa;
use Filament\Reports\Ligadores\Omissao\CabecalhoSimples;
use Filament\Reports\Ligadores\Omissao\EmpresaUnica;
use Filament\Reports\Models\DefinicaoDeRelatorios;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * O cabecalho dos documentos de cada empresa, como foi gravado no ecra
 * Definicoes dos relatorios (a coluna cabecalho de definicoes_de_relatorios).
 *
 * Quem decide o que sai e o ligador CabecalhoSimples, por esta ordem: o que a
 * empresa gravou, depois o que se passou ao plugin (config
 * reports.cabecalho), depois o nome da empresa e o logotipo do painel.
 *
 * Sem a coluna (um projecto que ainda nao correu a migracao) nao ha nada
 * gravado e o ecra nao mostra a seccao.
 */
final class DefinicoesDoCabecalho
{
    public const DO_SISTEMA = 'sistema';

    public const OUTRO = 'outro';

    public const NENHUM = 'nenhum';

    /** @var array<string, array{nome: ?string, subtitulo: ?string, logotipo: string, ficheiro: ?string}> */
    private array $lidos = [];

    private ?bool $haColuna = null;

    /** Se a seccao aparece no ecra: so com o cabecalho da omissao, que a le. */
    public function noEcra(): bool
    {
        return (bool) config('reports.cabecalho.no_ecra', true)
            && app(CabecalhoDosDocumentos::class) instanceof CabecalhoSimples
            && $this->temColuna();
    }

    /** @return array{nome: ?string, subtitulo: ?string, logotipo: string, ficheiro: ?string} */
    public function da(string $empresa): array
    {
        if (array_key_exists($empresa, $this->lidos)) {
            return $this->lidos[$empresa];
        }

        $gravado = $this->temColuna()
            ? (array) (DefinicaoDeRelatorios::query()->withoutGlobalScope('tenant')->where('tenant_id', $empresa)->first(['cabecalho'])?->cabecalho ?? [])
            : [];

        return $this->lidos[$empresa] = self::normalizar($gravado);
    }

    /**
     * Grava o cabecalho de uma empresa. Um ficheiro fora da pasta dela nunca
     * fica (o estado do formulario vem do browser); o logotipo que deixou de
     * servir apaga-se do disco.
     *
     * @param  array<string, mixed>  $dados
     */
    public function gravar(string $empresa, array $dados, ?Authenticatable $quem = null): void
    {
        $linha = DefinicaoDeRelatorios::query()->withoutGlobalScope('tenant')->firstOrNew(['tenant_id' => $empresa]);
        $anterior = self::normalizar((array) ($linha->cabecalho ?? []));
        $novo = self::normalizar($dados);

        if ($novo['ficheiro'] !== null && ! str_starts_with($novo['ficheiro'], $this->pasta($empresa).'/')) {
            $novo['ficheiro'] = null;
        }

        if ($novo['logotipo'] !== self::OUTRO) {
            $novo['ficheiro'] = null;
        }

        $linha->fill([
            'cabecalho' => $novo,
            'actualizado_por' => $quem?->getAuthIdentifier() ?? $linha->actualizado_por,
        ]);
        $linha->save();

        if ($anterior['ficheiro'] !== null && $anterior['ficheiro'] !== $novo['ficheiro']) {
            Storage::disk(self::disco())->delete($anterior['ficheiro']);
        }

        $this->lidos[$empresa] = $novo;
    }

    /** O logotipo que a empresa carregou, quando escolheu «Outro logótipo». */
    public function ficheiroDoLogotipo(string $empresa): ?Logotipo
    {
        $ficheiro = $this->da($empresa)['ficheiro'];

        if ($ficheiro === null || ! str_starts_with($ficheiro, $this->pasta($empresa).'/')) {
            return null;
        }

        return Logotipo::doDisco(self::disco(), $ficheiro);
    }

    /** O logotipo «do sistema»: o do plugin, ou o do painel. */
    public function logotipoDoSistema(): ?Logotipo
    {
        $configurado = config('reports.cabecalho.logotipo');

        if ($configurado === false) {
            return null;
        }

        return is_string($configurado) && $configurado !== ''
            ? Logotipo::doEndereco($configurado)
            : Logotipo::doPainel();
    }

    /** Onde ficam os logotipos carregados: o disco das exportacoes. */
    public static function disco(): string
    {
        return (string) (config('reports.disco') ?: config('filesystems.default'));
    }

    /** A pasta do logotipo de uma empresa, dentro da pasta das exportacoes. */
    public function pasta(string $empresa): string
    {
        return trim((string) config('reports.pasta', 'reports'), '/').'/'.$empresa.'/logotipo';
    }

    /** A empresa do pedido (ou do trabalho na fila). */
    public static function empresaActual(): string
    {
        return app(Empresa::class)->actual() ?? EmpresaUnica::ID;
    }

    public function esquecer(): void
    {
        $this->lidos = [];
        $this->haColuna = null;
    }

    /**
     * @param  array<array-key, mixed>  $dados
     * @return array{nome: ?string, subtitulo: ?string, logotipo: string, ficheiro: ?string}
     */
    private static function normalizar(array $dados): array
    {
        $nome = trim((string) ($dados['nome'] ?? ''));
        $logotipo = (string) ($dados['logotipo'] ?? self::DO_SISTEMA);
        $ficheiro = $dados['ficheiro'] ?? null;

        if (is_array($ficheiro)) {
            $ficheiro = reset($ficheiro) ?: null;
        }

        return [
            'nome' => $nome === '' ? null : mb_substr($nome, 0, 120),
            'subtitulo' => Subtitulo::paraGuardar(is_string($dados['subtitulo'] ?? null) ? $dados['subtitulo'] : null),
            'logotipo' => in_array($logotipo, [self::DO_SISTEMA, self::OUTRO, self::NENHUM], true) ? $logotipo : self::DO_SISTEMA,
            'ficheiro' => is_string($ficheiro) && $ficheiro !== '' ? $ficheiro : null,
        ];
    }

    private function temColuna(): bool
    {
        return $this->haColuna ??= Schema::hasTable('definicoes_de_relatorios')
            && Schema::hasColumn('definicoes_de_relatorios', 'cabecalho');
    }
}
