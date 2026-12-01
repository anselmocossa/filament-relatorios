<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\Excepcoes;

use RuntimeException;

/**
 * O motor recusa construir a consulta: dimensao, metrica ou coluna de data
 * nao declarada no dominio, conta nao permitida para a metrica, ou metrica
 * repetida no mesmo pedido. Nenhuma destas chaves chega a SQL: e isto que
 * impede SQL cru vindo de quem usa.
 */
final class ConsultaInvalida extends RuntimeException
{
    public static function dimensaoDesconhecida(string $chave): self
    {
        return new self("Dimensão não declarada: {$chave}.");
    }

    public static function metricaDesconhecida(string $chave): self
    {
        return new self("Métrica não declarada: {$chave}.");
    }

    public static function metricaRepetida(string $chave): self
    {
        return new self("Métrica repetida no mesmo pedido: {$chave}.");
    }

    public static function contaNaoPermitida(string $metrica, string $agregacao): self
    {
        return new self("A conta «{$agregacao}» não é permitida na métrica «{$metrica}».");
    }

    public static function contaDesconhecida(string $agregacao): self
    {
        return new self("Conta desconhecida: {$agregacao}.");
    }

    public static function colunaDeDataDesconhecida(string $chave): self
    {
        return new self("Coluna de data não declarada: {$chave}.");
    }

    public static function periodoDesconhecido(string $periodo): self
    {
        return new self("Período desconhecido: {$periodo}.");
    }
}
