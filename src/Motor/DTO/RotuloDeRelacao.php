<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\DTO;

/**
 * Rotulo humano de uma dimensao que agrupa por chave estrangeira (a turma da
 * matricula, o curso, o encarregado): o valor cru e um UUID e nao se mostra
 * nem na legenda de um grafico nem na linha de uma tabela.
 *
 * O motor resolve o rotulo com uma SUBCONSULTA CORRELACIONADA no SELECT:
 * nunca um JOIN na consulta base (um dominio le um modelo so) e nunca uma
 * resolucao em ciclo PHP linha a linha (seria N+1). O GROUP BY continua pela
 * chave crua, para nunca fundir duas entidades com o mesmo nome; so a coluna
 * seleccionada muda de UUID para texto.
 *
 * `expressaoDoRotulo` e SQL fixo escrito por quem programa o dominio, nunca
 * composto a partir do pedido, e corre isolado dentro do FROM da propria
 * subconsulta: por isso usa nomes simples (`nome`, nunca `turmas.nome`).
 *
 * `porInstituicao` diz se a tabela tem `tenant_id` proprio; quando tem, o
 * motor acrescenta `AND {tabela}.tenant_id = ?` dentro da subconsulta. Nesta
 * casa tem-no quase tudo: o isolamento e explicito, nunca so pelo scope.
 */
final class RotuloDeRelacao
{
    public function __construct(
        public readonly string $tabela,
        public readonly string $chaveDoDono,
        public readonly string $expressaoDoRotulo,
        public readonly string $rotuloVazio,
        public readonly bool $porInstituicao = true,
    ) {}
}
