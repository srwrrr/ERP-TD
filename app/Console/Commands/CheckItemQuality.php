<?php

namespace App\Console\Commands;

use App\Quality\QualityChecker;
use Illuminate\Console\Command;

/** Full Item Quality run over the catalogue; scheduled nightly (FR-Q3). */
class CheckItemQuality extends Command
{
    protected $signature = 'quality:check';

    protected $description = 'Run every active quality rule against every item, store scores and update issues';

    public function handle(QualityChecker $checker): int
    {
        $sum = $checker->checkAll();
        $this->table(['items', 'checks passed', 'checks failed', 'issues opened', 'issues closed', 'issues reopened'], [[
            $sum['items'], $sum['passed'], $sum['failed'], $sum['opened'], $sum['closed'], $sum['reopened'],
        ]]);

        return self::SUCCESS;
    }
}
