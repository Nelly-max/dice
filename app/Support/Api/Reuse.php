<?php

namespace App\Support\Api;

/**
 * Call a website controller's own private helper (Gas and Water list building, Water search)
 * so the app shows exactly what the website shows, without copying those rules.
 * If a helper is renamed on the website, the matching API endpoint fails loudly (500 + log).
 */
class Reuse
{
    public static function call(object $target, string $method, ...$args)
    {
        return (fn () => $this->{$method}(...$args))->call($target);
    }
}
