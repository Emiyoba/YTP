<?php

namespace App\Modules\Documents\Scanning;

use RuntimeException;

/**
 * The scanner could not give a definitive verdict: unreachable, timed out,
 * refused the stream, or answered with something unrecognised. Callers retry
 * and finally mark the document failed; this is never a clean result (D-038).
 * Messages never contain file names, contents or credentials.
 */
final class ScannerUnavailable extends RuntimeException {}
