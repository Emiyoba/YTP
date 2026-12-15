<?php

use App\Modules\Credits\CreditsServiceProvider;
use App\Modules\Cvs\CvsServiceProvider;
use App\Modules\Documents\DocumentsServiceProvider;
use App\Modules\Entitlements\EntitlementsServiceProvider;
use App\Modules\Finance\FinanceServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Learning\LearningServiceProvider;
use App\Modules\Mentorship\MentorshipServiceProvider;
use App\Modules\Opportunities\OpportunitiesServiceProvider;
use App\Modules\Payments\PaymentsServiceProvider;
use App\Modules\Registry\RegistryServiceProvider;
use App\Modules\Talent\TalentServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    TalentServiceProvider::class,
    DocumentsServiceProvider::class,
    CvsServiceProvider::class,
    RegistryServiceProvider::class,
    OpportunitiesServiceProvider::class,
    PaymentsServiceProvider::class,
    CreditsServiceProvider::class,
    FinanceServiceProvider::class,
    EntitlementsServiceProvider::class,
    MentorshipServiceProvider::class,
    LearningServiceProvider::class,
];
