<?php

declare(strict_types=1);

namespace Maatwebsite\Excel\Concerns;

// O Excel 4 pede a interface Export em Excel::store(); o 3.1 nao a tem. Com
// ela declarada vazia no 3.1, o mesmo livro serve as duas versoes.
if (! interface_exists(Export::class)) {
    interface Export {}
}
