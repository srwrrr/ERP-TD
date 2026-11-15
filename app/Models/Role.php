<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Role extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'slug', 'description', 'is_system', 'is_default'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'is_default' => 'boolean'];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')->withPivot('data_scope');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
