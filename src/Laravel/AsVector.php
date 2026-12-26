<?php

declare(strict_types=1);

namespace SqliteVector\Laravel;

use Illuminate\Contracts\Database\Eloquent\Castable;

class AsVector implements Castable
{
    public static function castUsing(array $arguments): string
    {
        return VectorCast::class;
    }
}
