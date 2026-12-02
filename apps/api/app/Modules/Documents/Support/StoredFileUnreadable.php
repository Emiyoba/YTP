<?php

namespace App\Modules\Documents\Support;

use RuntimeException;

/**
 * A stored document file could not be read back from private storage (lost
 * object, storage error). Callers retry and finally mark the document failed;
 * this is never a clean result (D-038).
 *
 * The message is fixed and the storage error is deliberately not chained: its
 * message names the storage key, which embeds the owner's id, and would leak
 * into failed-job records and logs.
 */
final class StoredFileUnreadable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The stored document file could not be read.');
    }
}
