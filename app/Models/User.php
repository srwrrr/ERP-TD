<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'role_id', 'status', 'has_full_access',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'has_full_access' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Slugs of every permission granted through the user's role (cached per request). */
    public function permissionSlugs(): array
    {
        return once(function () {
            if ($this->has_full_access) {
                return Permission::query()->pluck('slug')->all();
            }

            return $this->role?->permissions()->pluck('permissions.slug')->all() ?? [];
        });
    }

    public function hasPermission(string $slug): bool
    {
        return $this->has_full_access || in_array($slug, $this->permissionSlugs(), true);
    }

    /**
     * Warehouses this user may see. null = all warehouses.
     * BASELINE: the only data restriction is a per-user branch list (as in the existing ERP).
     *
     * @return array<int>|null
     */
    public function accessibleWarehouseIds(): ?array
    {
        if ($this->has_full_access) {
            return null;
        }

        return once(fn () => Warehouse::query()
            ->whereIn('branch_id', $this->branches()->pluck('branches.id'))
            ->pluck('id')->all());
    }
}
