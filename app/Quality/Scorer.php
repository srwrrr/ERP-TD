<?php

namespace App\Quality;

/** Same formula as CQARS: share of applicable checks that pass, 0–100; null when no rule applies. */
final class Scorer
{
    public static function score(int $passed, int $failed): ?float
    {
        $applicable = $passed + $failed;

        return $applicable === 0 ? null : round($passed / $applicable * 100, 2);
    }
}
