<?php

namespace App\Support\GuardedCommands;

use App\Support\DatabaseSafety;
use Illuminate\Database\Console\Migrations\ResetCommand as Base;

/** The framework command, refusing to start unless DatabaseSafety allows its target (D-073). */
final class GuardedResetCommand extends Base
{
    public function handle()
    {
        DatabaseSafety::assertAllowed($this->laravel, $this->input->getOption('database'));

        return parent::handle();
    }
}
