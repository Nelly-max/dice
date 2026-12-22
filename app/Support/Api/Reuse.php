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
        // a closure scoped to the controller's class may call its private methods;
        // it takes the controller as an argument, so no $this in this static method
        $caller = \Closure::bind(
            static fn (object $obj, array $a) => $obj->{$method}(...$a),
            null,
            get_class($target)
        );

        return $caller($target, $args);
    }
}
