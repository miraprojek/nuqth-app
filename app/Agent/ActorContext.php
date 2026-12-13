<?php

namespace App\Agent;

use Closure;

/**
 * Actor yang sedang menjalankan Action (diisi ActionRunner).
 *
 * Dipakai untuk mengisi created_by/updated_by dan menentukan cakupan unit
 * tanpa harus meneruskan Actor ke setiap model.
 */
final class ActorContext
{
    private static ?Actor $current = null;

    public static function current(): ?Actor
    {
        return self::$current;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Actor $actor, Closure $callback): mixed
    {
        $previous = self::$current;
        self::$current = $actor;

        try {
            return $callback();
        } finally {
            self::$current = $previous;
        }
    }
}
