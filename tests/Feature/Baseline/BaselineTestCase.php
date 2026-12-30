<?php

namespace Tests\Feature\Baseline;

use App\Models\Branch;
use App\Models\Item;
use App\Models\Role;
use App\Models\Stock;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Database\Seeders\AclSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Seeds roles/permissions/branches/users once per test and offers small helpers. */
abstract class BaselineTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AclSeeder::class);
    }

    protected function userWithRole(string $roleSlug, array $branchCodes = []): User
    {
        $user = User::factory()->create([
            'role_id' => Role::where('slug', $roleSlug)->value('id'), 'status' => 'active',
        ]);
        $user->branches()->sync(Branch::whereIn('code', $branchCodes)->pluck('id'));

        return $user;
    }

    protected function warehouseIn(string $branchCode, string $code): Warehouse
    {
        return Warehouse::create([
            'code' => $code, 'name' => "Warehouse {$code}", 'branch_id' => Branch::where('code', $branchCode)->value('id'),
        ]);
    }

    protected function item(string $sku = 'T-1', array $attrs = []): Item
    {
        return Item::create([...[
            'name' => "Test item {$sku}", 'sku' => $sku, 'slug' => strtolower($sku),
            'selling_price' => 1000, 'purchasing_price' => 700,
        ], ...$attrs]);
    }

    protected function stock(Warehouse $w, Item $i, int $qty): Stock
    {
        return app(StockService::class)->change($w->id, $i->id, null, $qty, 'opening');
    }

    protected function onHand(Warehouse $w, Item $i): int
    {
        return (int) Stock::where(['warehouse_id' => $w->id, 'item_id' => $i->id])->value('quantity');
    }
}
