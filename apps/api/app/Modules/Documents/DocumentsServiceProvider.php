<?php

namespace App\Modules\Documents;

use App\Modules\Documents\Console\ExpireFailedDocuments;
use App\Modules\Documents\Console\PurgeOrphanDocumentFiles;
use App\Modules\Documents\Console\RequeueStaleDocuments;
use App\Modules\Documents\Scanning\ClamAvScanner;
use App\Modules\Documents\Scanning\MalwareScanner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Private documents (M2 Stage 6, D-088): the scanner (6.1), the upload limiter and
 * the scheduled sweeps (6.2).
 */
class DocumentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ClamAvScanner::class, fn () => ClamAvScanner::fromConfig(config('documents.scanner')));
        $this->app->bind(MalwareScanner::class, ClamAvScanner::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([RequeueStaleDocuments::class, PurgeOrphanDocumentFiles::class, ExpireFailedDocuments::class]);
        }

        RateLimiter::for('documents-upload', fn (Request $r) => Limit::perMinute((int) config('documents.uploads_per_minute'))
            ->by('documents-upload:'.$r->user()?->id));
    }
}
