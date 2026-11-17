<?php

use App\Support\Reglages;

if (! function_exists('reglage')) {
    /** Valeur d'un réglage du garage (table `settings`, sinon sa valeur par défaut). */
    function reglage(string $cle): mixed
    {
        return app(Reglages::class)->get($cle);
    }
}
