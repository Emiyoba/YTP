<?php

namespace App\Modules\Documents;

use App\Modules\Documents\Scanning\ClamAvScanner;
use Illuminate\Support\ServiceProvider;

/**
 * Private documents (M2 Stage 6, D-088). Checkpoint 6.1 registers the scanner.
 */
class DocumentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ClamAvScanner::class, fn () => ClamAvScanner::fromConfig(config('documents.scanner')));
    }
}
