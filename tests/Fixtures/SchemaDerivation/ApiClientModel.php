<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\SchemaDerivation;

use Illuminate\Database\Eloquent\Model;
use OpenApi\Attributes as OA;

#[OA\Schema]
class ApiClientModel extends Model
{
    protected $fillable = ['name', 'secret'];

    protected $hidden = ['secret'];

    protected $casts = [
        'is_active' => 'boolean',
        'settings' => 'array',
        'role' => ApiClientRole::class,
    ];
}
