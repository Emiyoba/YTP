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
| DRAFT WORDING: to be reviewed by the product owner (and ideally a legal
| adviser) before it is relied on in production.
*/

return [

    'policies' => [
        // Version 2 (M3.7, D-102 item D7): names verified employers on YTP, invitations and the record
        // of profile views. Consents to version 1 ("employers that IAZ has verified") do not carry over.
        'employer_discovery' => [
            'version' => '2',
            'title' => 'Let verified employers on YTP find my profile',
            'text' => implode("\n\n", [
                'If you agree, people working for organisations that YTP has verified will be able to find your Talent Profile when they search for candidates on YTP, open it, and invite you to apply to their published opportunities.',
                'They will see the profile information you have entered: your name, career category, headline, biography, province and town, availability, career interests and preferred industries, education, experience, certifications, skills, languages, projects and links. It is shown as self-declared: employers make their own assessment.',
                'Your email address, uploaded CVs, supporting documents, referees and consent records are not shared by this choice. They are shared with an organisation only if you apply to one of its opportunities.',
                'Each time an organisation opens your profile, you will see its name and the date in My Talent Profile, Privacy. An invitation to apply is only an invitation: you decide whether to apply, and nothing more is shared unless you do. You can report an invitation that looks wrong.',
                'You can withdraw your agreement at any time in My Talent Profile, Privacy. Your profile then becomes private again straight away, and organisations can no longer find or open it.',
            ]),
        ],
    ],

];
