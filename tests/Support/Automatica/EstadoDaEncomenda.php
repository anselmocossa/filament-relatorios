<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support\Automatica;

use Filament\Support\Contracts\HasLabel;

enum EstadoDaEncomenda: string implements HasLabel
{
    case Nova = 'nova';
    case Paga = 'paga';
    case Cancelada = 'cancelada';

    public function getLabel(): string
    {
        return match ($this) {
            self::Nova => 'Nova',
            self::Paga => 'Paga',
            self::Cancelada => 'Cancelada',
        };
    }
}
