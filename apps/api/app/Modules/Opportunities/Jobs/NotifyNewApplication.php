<?php

namespace App\Modules\Opportunities\Jobs;

use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Services\ApplicationNotices;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** M3.10.1 (D-134 T1): tells the organisation about a new application straight away. */
class NotifyNewApplication implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $applicationId) {}

    public function handle(ApplicationNotices $notices): void
    {
        $application = Application::find($this->applicationId);
        if ($application !== null && $application->anonymised_at === null) {
            $notices->received($application);
        }
    }
}
