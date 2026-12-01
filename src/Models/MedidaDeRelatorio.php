<?php

declare(strict_types=1);

namespace Filament\Relatorios\Models;

use Filament\Relatorios\Models\Concerns\DaEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class MedidaDeRelatorio extends Model
{
    use DaEmpresa;
    use HasUuids;

    protected $table = 'medidas_de_relatorio';

    protected $fillable = ['tenant_id', 'fonte', 'nome', 'nome_normalizado', 'versao', 'formula'];

    public function rotulo(): string
    {
        return $this->nome.($this->versao > 1 ? ' · v'.$this->versao : '');
    }

    public function chaveDaMetrica(): string
    {
        return 'medida_'.str_replace('-', '', (string) $this->getKey());
    }
}
