<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class InventoryType extends Model
{
    use HasUlids;

    protected $table = 'inventory_types';

    protected $fillable = [
        'name',
    ];
}
