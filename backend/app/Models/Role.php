<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name'])]
class Role extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';
}
