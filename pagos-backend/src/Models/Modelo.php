<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

abstract class Modelo extends Model
{
    protected $primaryKey = 'ID';
    public $timestamps = false;
    protected $guarded = [];
}
