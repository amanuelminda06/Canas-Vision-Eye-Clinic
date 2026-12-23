<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class InventoryBrand extends Model
{
    use HasUlids;

    protected $table = 'inventory_brands';

    protected $fillable = [
        'name',
    ];
}
