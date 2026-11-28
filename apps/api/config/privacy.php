<?php

/*
|--------------------------------------------------------------------------
| Consent policies (M2, D-040 / D-043)
|--------------------------------------------------------------------------
|
| Each purpose has a version and the exact text shown to the user. The text's
| SHA-256 is stored with every consent record, so the wording agreed to can
| be proven. Changing the wording materially means a new version; users who
| agreed to an older version are then asked again before it is relied on.
|
| DRAFT WORDING: to be reviewed by IAZ (and ideally its legal adviser) before
| launch.
*/

return [

    'policies' => [
        'employer_discovery' => [
            'version' => '1',
            'title' => 'Let verified employers find my profile',
            'text' => implode("\n\n", [
                'If you agree, employers that IAZ has verified will be able to find your Talent Profile when they search for candidates on the Youth Talent Portal.',
                'They will see the profile information you have entered: your name, career category, headline, biography, location, availability, career interests and preferred industries, and, when those sections open, your education, skills, experience and projects.',
                'Your email address, uploaded CVs and supporting documents are not shared by this choice. Any document is shared only if you choose to share it separately.',
                'Employer search is not available yet. It will start when Jobs and Internships opens on the portal. Until then, no employer can see your profile, even if you agree now.',
                'You can withdraw your agreement at any time in My Talent Profile, Privacy. Your profile then becomes private again straight away.',
            ]),
        ],
    ],

];
