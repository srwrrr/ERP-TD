<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ItemSpecification extends Model
{
    public $timestamps = false;

    protected $fillable = ['item_id', 'group', 'label', 'value', 'position'];
}
