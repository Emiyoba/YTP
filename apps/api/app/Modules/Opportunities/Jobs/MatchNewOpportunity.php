<?php

namespace App\Modules\Opportunities\Jobs;

use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Services\JobAlerts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * M3.10.2–M3.10.3 (D-134): tells people about a newly published posting straight away (saved-search
 * alerts and profile recommendations). Safe to run more than once: each posting is matched once. A
 * posting that opens later is matched by the five-minute sweep (`ytp:opportunity-matches`).
 */
class MatchNewOpportunity implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $postingId) {}

    public function handle(JobAlerts $alerts): void
    {
        $posting = Posting::find($this->postingId);
        if ($posting !== null) {
            $alerts->instant($posting);
        }
    }
}
