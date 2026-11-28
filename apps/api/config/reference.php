<?php

/*
|--------------------------------------------------------------------------
| Reference data (M2, D-036 / D-037 / D-045)
|--------------------------------------------------------------------------
|
| Versioned in Git and synced by Database\Seeders\ReferenceDataSeeder
| (idempotent, run by `php artisan migrate --seed`).
|
| Rules:
|  - Slugs are stable identifiers: never rename or reuse a slug.
|  - Entries are never deleted once they may be referenced. Set
|    'status' => 'inactive' (temporarily hidden) or 'retired' (permanently
|    withdrawn). Both are hidden from selection; existing user data that
|    references them keeps working.
|  - Add new entries freely (IAZ can extend these lists).
|
| Districts are NOT listed here: they are imported only from an official
| dataset (ZamStats preferred, subject to IAZ confirmation) with its source
| and edition recorded. Until then the district field is hidden.
*/

return [

    // IAZ initial catalogue, approved 2026-11-28.
    'industries' => [
        'agriculture' => ['name' => 'Agriculture and agribusiness'],
        'mining' => ['name' => 'Mining and extractives'],
        'manufacturing' => ['name' => 'Manufacturing'],
        'construction' => ['name' => 'Construction and built environment'],
        'energy' => ['name' => 'Energy and utilities'],
        'ict' => ['name' => 'ICT and digital'],
        'finance' => ['name' => 'Finance, banking and insurance'],
        'health' => ['name' => 'Health and social care'],
        'education' => ['name' => 'Education and training'],
        'hospitality' => ['name' => 'Hospitality and tourism'],
        'retail' => ['name' => 'Retail and trade'],
        'transport' => ['name' => 'Transport and logistics'],
        'public-sector' => ['name' => 'Public sector and governance'],
        'ngo' => ['name' => 'NGOs and development'],
        'creative' => ['name' => 'Media, arts and creative industries'],
        'legal' => ['name' => 'Legal services'],
        'professional-services' => ['name' => 'Professional and business services'],
        'environment' => ['name' => 'Environment and natural resources'],
        'sports' => ['name' => 'Sports and recreation'],
    ],

    // Zambia's ten provinces.
    'provinces' => [
        'central' => ['name' => 'Central'],
        'copperbelt' => ['name' => 'Copperbelt'],
        'eastern' => ['name' => 'Eastern'],
        'luapula' => ['name' => 'Luapula'],
        'lusaka' => ['name' => 'Lusaka'],
        'muchinga' => ['name' => 'Muchinga'],
        'northern' => ['name' => 'Northern'],
        'north-western' => ['name' => 'North-Western'],
        'southern' => ['name' => 'Southern'],
        'western' => ['name' => 'Western'],
    ],

    // IAZ initial catalogue, approved 2026-11-28. Not an exhaustive list of
    // languages spoken in Zambia; IAZ extends it as needed.
    'languages' => [
        'english' => ['name' => 'English'],
        'bemba' => ['name' => 'Bemba'],
        'nyanja' => ['name' => 'Nyanja', 'alternative_names' => ['Chewa']],
        'tonga' => ['name' => 'Tonga'],
        'lozi' => ['name' => 'Lozi'],
        'kaonde' => ['name' => 'Kaonde'],
        'lunda' => ['name' => 'Lunda'],
        'luvale' => ['name' => 'Luvale'],
        'swahili' => ['name' => 'Swahili'],
        'french' => ['name' => 'French'],
        'portuguese' => ['name' => 'Portuguese'],
        'mandarin' => ['name' => 'Chinese (Mandarin)'],
    ],

    // ISO 3166-1 alpha-2 countries (D-049). Data, source URL and retrieval date
    // are recorded in the data file (UN Statistics Division M49 table, which
    // lists ISO alpha-2 codes; cross-checked against CLDR via PHP intl).
    // To retire a code without deleting it: 'status_overrides' => ['XX' => 'retired'].
    'countries' => [
        'data_file' => 'database/data/countries.json',
        'status_overrides' => [],
    ],

];
