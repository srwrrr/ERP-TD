<?php

namespace App\Console\Commands;

use App\Models\StockLedger;
use Illuminate\Console\Command;

class VerifyStockLedger extends Command
{
    protected $signature = 'stock:verify';

    protected $description = 'Check that stock quantities match the append-only stock ledger';

    public function handle(): int
    {
        $problems = StockLedger::discrepancies();

        if ($problems === []) {
            $this->info('Stock ledger is consistent with stock quantities.');

            return self::SUCCESS;
        }

        $this->error(count($problems).' discrepancies found:');
        $this->table(['problem', 'warehouse', 'item', 'variant', 'on hand', 'ledger'], array_map(fn ($p) => [
            $p['problem'], $p['warehouse_id'], $p['item_id'], $p['item_variant_id'] ?? '-', $p['on_hand'], $p['ledger_total'],
        ], $problems));

        return self::FAILURE;
    }
}
