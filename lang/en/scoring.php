<?php

return [
    'title' => 'Visilumo Score',
    'categories' => [
        'search' => 'Search visibility',
        'profile_completeness' => 'Profile completeness',
        'website_technical' => 'Website health',
        'reputation' => 'Reputation',
        'website_performance' => 'Website speed',
        'info_consistency' => 'Information consistency',
    ],
    'coverage' => 'Based on :coverage% of the data the score uses',
    'provisional' => 'Provisional: not enough data for a reliable score',
    'provisional_short' => 'provisional',
    'no_data' => 'No data',
    'no_score' => 'No score yet',
    'weight' => 'Weight :weight%',
    'version' => 'Model :version · :date',
    'delta' => ':delta since the previous scan',
    'not_comparable' => [
        'no_previous' => 'First score',
        'version_changed' => 'Not compared: the scoring model changed',
        'low_coverage' => 'Not compared: not enough data in one of the scans',
        'coverage_changed' => 'Not compared: different data was available',
        'no_score' => 'Not compared',
    ],
    'explain' => 'How is this calculated?',
    'explain_text' => 'Each category scores 0-100 from the data collected. Missing data is left out instead of counting as zero, and lowers coverage instead. The score measures your online presence; it is not a Google ranking factor.',
];
