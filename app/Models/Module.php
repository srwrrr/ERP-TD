<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Module extends Model
{
    protected $fillable = ['name', 'slug', 'icon', 'url', 'sort_order'];

    public function subModules(): HasMany
    {
        return $this->hasMany(SubModule::class)->orderBy('sort_order');
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(Permission::class);
    }
}
