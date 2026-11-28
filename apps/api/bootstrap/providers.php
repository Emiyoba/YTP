<?php

use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Talent\TalentServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    TalentServiceProvider::class,
];
