<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalPolicy extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['threshold' => 'decimal:2'];
    }
}
