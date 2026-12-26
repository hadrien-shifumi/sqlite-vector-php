<?php

namespace Tests\Laravel\Fixtures;

use Illuminate\Database\Eloquent\Model;
use SqliteVector\Laravel\AsVector;

class LaravelVectorItem extends Model
{
    protected $table = 'laravel_vector_items';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['embedding' => AsVector::class];
    }
}
