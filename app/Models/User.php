<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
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

    /**
     * Website moderators publish their own items without a second approver. This must be granted to the role
     * explicitly: full access does not imply it, so administrators keep the two-person rule.
     */
    public function canPublishDirectly(): bool
    {
        return once(fn () => (bool) $this->role?->permissions()->where('permissions.slug', 'item.items.publish-direct')->exists());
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

    public const SCOPES = ['own', 'branch', 'all'];

    /**
     * IMPROVEMENT I-1: how far this user's grant of a permission reaches: own | branch | all.
     * Full-access users are always 'all'; an ungranted or unknown slug falls back to the narrowest-but-useful 'branch'.
     */
    public function dataScope(string $slug): string
    {
        if ($this->has_full_access) {
            return 'all';
        }

        $map = once(fn () => $this->role_id
            ? DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                ->where('role_permissions.role_id', $this->role_id)->pluck('role_permissions.data_scope', 'permissions.slug')->all()
            : []);

        return $map[$slug] ?? 'branch';
    }

    /** Restrict a query to the records this user may see under the scope of $slug. */
    public function scopeQuery(Builder $query, string $slug, string $warehouseColumn = 'warehouse_id', string $ownerColumn = 'created_by'): Builder
    {
        return match ($this->dataScope($slug)) {
            'all' => $query,
            'own' => $query->where($ownerColumn, $this->id),
            default => $query->whereIn($warehouseColumn, $this->accessibleWarehouseIds() ?? []),
        };
    }

    /** Same rule as scopeQuery(), for a single record. */
    public function canAccessRecord(string $slug, ?int $warehouseId, ?int $ownerId): bool
    {
        return match ($this->dataScope($slug)) {
            'all' => true,
            'own' => $ownerId !== null && $ownerId === $this->id,
            default => $this->accessibleWarehouseIds() === null || in_array($warehouseId, $this->accessibleWarehouseIds(), true),
        };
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
