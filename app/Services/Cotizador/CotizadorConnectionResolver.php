<?php

namespace App\Services\Cotizador;

use Illuminate\Http\Request;

/** Resolves transactional data to this application's owned AFS database. */
class CotizadorConnectionResolver
{
    public function fromRequest(?Request $request = null): string
    {
        return 'mysql';
    }
}
