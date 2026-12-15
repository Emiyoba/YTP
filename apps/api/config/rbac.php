<?php

/*
|--------------------------------------------------------------------------
| Roles, permissions and workspaces (M1, DECISIONS_LOG D-020 / D-021 / D-030)
|--------------------------------------------------------------------------
|
| Single source of truth. Database\Seeders\RbacSeeder syncs these into the
| `roles` and `permissions` tables (idempotent). Change access here, never by
| editing rows by hand.
|
| How a role is obtained (D-030):
|   self_registrable  granted immediately when chosen at registration (youth, client)
|   requestable       the user submits a role request; it grants nothing until an
|                     YTP administrator with role_requests.review approves it
|                     (employer, mentor, training_partner)
|   neither           assigned only by an authorised administrator (staff roles)
|
| rank: higher = more privileged. A user can only manage users whose highest
| rank is lower than their own. Non-staff roles can be assigned by anyone with
| roles.assign who outranks them; staff roles (workspace "admin") only by
| super_admin. See App\Modules\Identity\Policies\UserPolicy.
*/

return [

    'workspaces' => [
        'talent' => 'Talent',
        'employer' => 'Employer',
        'client' => 'Client',
        'mentor' => 'Mentor',
        'partner' => 'Training Partner',
        'admin' => 'YTP Administration',
    ],

    'permissions' => [
        'workspace.talent.access' => 'Open the Talent workspace',
        'workspace.employer.access' => 'Open the Employer workspace',
        'workspace.client.access' => 'Open the Client workspace',
        'workspace.mentor.access' => 'Open the Mentor workspace',
        'workspace.partner.access' => 'Open the Training Partner workspace',
        'workspace.admin.access' => 'Open the YTP Administration workspace',
        'users.view' => 'View user accounts and their roles',
        'users.manage' => 'Suspend and reactivate user accounts',
        'roles.assign' => 'Assign and remove roles below your own rank',
        'role_requests.review' => 'Approve or reject requests for Employer, Mentor and Training Partner roles',
        'audit.view' => 'View the audit log (privacy and consent events excluded)',
        'talent.profile.manage' => 'Create and manage your own Talent Profile',
        'skills.catalogue.manage' => 'Maintain the skills catalogue: categories, skills, aliases, replacements and the anonymous review of custom terms (D-071)',
        'content.moderate' => 'Restrict exact custom wordings, decide appeals and request redactions (checkpoint 4.3, D-075)',
        'moderation.redaction.approve' => 'Approve or reject a redaction requested by someone else (two-person control, D-077)',
        'privacy.records.view' => 'View privacy and consent events in the audit log (reserved; held by no role by default)',
        // M2 Stage 8 (D-034, D-042, D-089, D-091, D-098): registry governance. Held by no existing role by default.
        'talent.registry.view' => 'Search the talent registry and open profiles, with a recorded reason each time (D-098)',
        'talent.registry.documents.view' => 'Open clean supporting documents of young people from the registry, with a recorded reason each time (D-098)',
        'registry.audit.view' => 'View the registry access log, including which staff account made each access (D-098)',
        // M3.2 (D-102 item D8, D-104): organisation verification. Gives no access to the talent registry or young people's documents.
        'organisations.verify' => 'Review organisation evidence and decide verification (no access to the talent registry)',
        // M3.6 (D-110): opportunity moderation. YTP Administrator and Super Administrator.
        'opportunities.moderate' => 'Review reports on opportunities, hide or remove postings, suspend organisations and decide appeals',
        // M4.5 (D-115 F7, D-121): finance. YTP Finance Officer and Super Administrator. Refunds, awards and
        // adjustments are requested by one person and approved by another, whatever the rank.
        'payments.view_all' => 'Search all payments and see their history (never provider payloads)',
        'payments.refund' => 'Request refunds of payment errors and record provider reversals',
        'credits.view_all' => 'See any person\'s credit balance and history',
        'credits.adjust' => 'Request manual credit adjustments',
        'credits.award' => 'Request credit awards (free credits for an approved programme)',
        'finance.approve' => 'Approve or reject a refund, award or adjustment requested by someone else',
        'finance.reconcile' => 'Run reconciliation, see its findings and resolve them with a note',
        // M4.8 (D-124): packages and prices, approved by a second person with finance.approve.
        'credits.prices.manage' => 'Propose new credit packages and price changes, and take a package off sale in an emergency',
        // M5a (D-139): allowances. Approving a grant or an agreement needs finance.approve and a second person.
        'entitlements.view' => 'See the feature catalogue, partner agreements, grants, requests for more from organisations and the usage report',
        'entitlements.grants.manage' => 'Request grants and partner agreements, add or remove organisations, revoke grants, ask to cancel agreements and decline requests',
        // M7.2 (M7_1_DESIGN §3, D-146).
        'mentorship.mentor' => 'Create and manage your own mentor profile and availability (M7)',
        'mentorship.settings.manage' => 'Maintain mentorship settings: the mentoring topics catalogue (M7)',
        // M7.9a (M7_9_PLAN T5, D-199): safeguarding only for named staff (the Mentorship Safeguarding Officer role).
        'mentorship.safeguarding' => 'Open the mentorship safeguarding queue and, during an open report, the reported mentorship\'s messages and shared content (never private notes)',
        'mentorship.moderate' => 'Act on mentorship reports (warn, hide profiles, materials and programmes, suspend or end mentorships) and decide appeals',
        // M7.9b (M7_9_PLAN T5, T14, D-202): counts, states and check-in answers; never relationship content.
        'mentorship.monitor' => 'See mentorship monitoring: counts, flagged and quiet mentorships, check-in answers and feedback averages (never messages or notes)',
        // M8 Learning Centre (M8_1_DESIGN §3, D-214). Learners need no permission (R1).
        'learning.provide' => 'Have your own trainer provider record and author its courses, which YTP still reviews (M8)',
        'learning.review' => 'Review submitted course versions: approve, request changes or reject (never for your own organisation) (M8)',
        'learning.moderate' => 'Act on learning reports (hide items, unpublish or suspend courses, suspend providers) and decide appeals (M8)',
        'learning.providers.manage' => 'Approve, refuse, suspend or reinstate learning providers; maintain course categories and video hosts (M8)',
        'learning.certificates.manage' => 'Revoke and reissue learning certificates and records, with a reason (M8)',
        'learning.monitor' => 'See the staff learning dashboard: counts and states only, never learner-level data (M8)',
    ],

    'roles' => [
        'youth' => [
            'name' => 'Youth',
            'description' => 'Young person building a profile and finding opportunities',
            'workspace' => 'talent',
            'rank' => 10,
            'self_registrable' => true,
            'requestable' => false,
            'permissions' => ['workspace.talent.access', 'talent.profile.manage'],
        ],
        'client' => [
            'name' => 'Client',
            'description' => 'Buys services from young professionals',
            'workspace' => 'client',
            'rank' => 10,
            'self_registrable' => true,
            'requestable' => false,
            'permissions' => ['workspace.client.access'],
        ],
        'employer' => [
            'name' => 'Employer',
            'description' => 'Organisation posting jobs and internships',
            'workspace' => 'employer',
            'rank' => 10,
            'self_registrable' => false,
            'requestable' => true,
            'permissions' => ['workspace.employer.access'],
        ],
        'mentor' => [
            'name' => 'Mentor',
            'description' => 'Offers guidance and mentorship sessions',
            'workspace' => 'mentor',
            'rank' => 10,
            'self_registrable' => false,
            'requestable' => true,
            'permissions' => ['workspace.mentor.access', 'mentorship.mentor'],
        ],
        'training_partner' => [
            'name' => 'Training Partner',
            // M8 (X3, D-214): an individual trainer; organisations provide courses through learning keys.
            'description' => 'Individual trainer offering courses on YTP',
            'workspace' => 'partner',
            'rank' => 10,
            'self_registrable' => false,
            'requestable' => true,
            'permissions' => ['workspace.partner.access', 'learning.provide'],
        ],
        'iaz_staff' => [
            'name' => 'YTP Staff',
            'description' => 'YTP team member: reads administration, verifies organisations and reviews role applications (D-102)',
            'workspace' => 'admin',
            'rank' => 50,
            'self_registrable' => false,
            'requestable' => false,
            'permissions' => ['workspace.admin.access', 'users.view', 'audit.view', 'role_requests.review', 'organisations.verify', 'mentorship.monitor', 'learning.monitor'],
        ],
        // D-071: catalogue maintenance only. No access to users, profiles, documents or CVs.
        // A staff-workspace role, so only a super administrator can assign or revoke it.
        'iaz_catalogue_editor' => [
            'name' => 'YTP Catalogue Editor',
            'description' => 'Maintains the skills catalogue and reviews anonymous custom-term summaries',
            'workspace' => 'admin',
            'rank' => 50,
            'self_registrable' => false,
            'requestable' => false,
            'permissions' => ['workspace.admin.access', 'skills.catalogue.manage'],
        ],
        // D-089, D-098: registry roles. Staff-workspace roles, so only a super administrator assigns or removes
        // them, never to themselves. Every registry access needs a reason and is shown to the young person.
        'registry_officer' => [
            'name' => 'Registry Officer',
            'description' => 'Searches the talent registry and opens profiles, giving a reason each time',
            'workspace' => 'admin',
            'rank' => 50,
            'self_registrable' => false,
            'requestable' => false,
            'permissions' => ['workspace.admin.access', 'talent.registry.view'],
        ],
        'verification_officer' => [
            'name' => 'Verification Officer',
            'description' => 'Opens profiles and clean supporting documents to verify them, giving a reason each time',
            'workspace' => 'admin',
            'rank' => 50,
            'self_registrable' => false,
            'requestable' => false,
            'permissions' => ['workspace.admin.access', 'talent.registry.view', 'talent.registry.documents.view'],
        ],
        // M4.5 (D-115 F7, D-121): finance only. No access to users, profiles, documents or the registry.
        // A staff-workspace role, so only a super administrator assigns or removes it.
        'finance_officer' => [
            'name' => 'YTP Finance Officer',
            'description' => 'Views payments and credits, requests refunds, awards and adjustments, proposes package and price changes, approves other people\'s requests and runs reconciliation',
            'workspace' => 'admin',
            'rank' => 50,
            'self_registrable' => false,
            'requestable' => false,
            'permissions' => ['workspace.admin.access', 'payments.view_all', 'payments.refund', 'credits.view_all', 'credits.adjust', 'credits.award', 'finance.approve', 'finance.reconcile', 'credits.prices.manage', 'entitlements.view', 'entitlements.grants.manage'],
        ],
        // M7.9a (M7_9_PLAN T5, D-199): named safeguarding staff. A staff-workspace role, so only a super administrator
        // assigns or removes it. No access to users, profiles, documents or finance.
        'mentorship_safeguarding_officer' => [
            'name' => 'Mentorship Safeguarding Officer',
            'description' => 'Handles mentorship reports: reads a reported mentorship\'s messages and shared content while the report is open (each view recorded), and moderates',
            'workspace' => 'admin',
            'rank' => 50,
            'self_registrable' => false,
            'requestable' => false,
            'permissions' => ['workspace.admin.access', 'mentorship.safeguarding', 'mentorship.moderate'],
        ],
        // M8 (M8_1_DESIGN §3, Z2, D-214): named course reviewers. A staff-workspace role, so only a super administrator
        // assigns or removes it. Administrators do not review by default.
        'learning_reviewer' => [
            'name' => 'Learning Reviewer',
            'description' => 'Reviews submitted courses before they are published: approves, asks for changes or rejects (never for their own organisation)',
            'workspace' => 'admin',
            'rank' => 50,
            'self_registrable' => false,
            'requestable' => false,
            'permissions' => ['workspace.admin.access', 'learning.review'],
        ],
        'iaz_admin' => [
            'name' => 'YTP Administrator',
            'description' => 'Manages user accounts, non-staff roles and role requests',
            'workspace' => 'admin',
            'rank' => 80,
            'self_registrable' => false,
            'requestable' => false,
            'permissions' => ['workspace.admin.access', 'users.view', 'users.manage', 'roles.assign', 'role_requests.review', 'audit.view', 'skills.catalogue.manage', 'content.moderate', 'organisations.verify', 'opportunities.moderate', 'entitlements.view', 'mentorship.settings.manage', 'mentorship.moderate', 'mentorship.monitor', 'learning.moderate', 'learning.providers.manage', 'learning.certificates.manage', 'learning.monitor'],
        ],
        'super_admin' => [
            'name' => 'Super Administrator',
            'description' => 'Full platform control, including staff and admin roles',
            'workspace' => 'admin',
            'rank' => 100,
            'self_registrable' => false,
            'requestable' => false,
            'permissions' => ['workspace.admin.access', 'users.view', 'users.manage', 'roles.assign', 'role_requests.review', 'audit.view', 'skills.catalogue.manage', 'content.moderate', 'moderation.redaction.approve', 'registry.audit.view', 'organisations.verify', 'opportunities.moderate', 'payments.view_all', 'payments.refund', 'credits.view_all', 'credits.adjust', 'credits.award', 'finance.approve', 'finance.reconcile', 'credits.prices.manage', 'entitlements.view', 'entitlements.grants.manage', 'mentorship.settings.manage', 'mentorship.moderate', 'mentorship.monitor', 'learning.moderate', 'learning.providers.manage', 'learning.certificates.manage', 'learning.monitor'],
        ],
    ],

];
