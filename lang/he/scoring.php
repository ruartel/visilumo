<?php

return [
    'title' => 'ציון Visilumo',
    'categories' => [
        'search' => 'נראות בחיפוש',
        'profile_completeness' => 'שלמות הפרופיל',
        'website_technical' => 'בריאות האתר',
        'reputation' => 'מוניטין',
        'website_performance' => 'מהירות האתר',
        'info_consistency' => 'עקביות המידע',
    ],
    'coverage' => 'מבוסס על :coverage% מהנתונים שהציון משתמש בהם',
    'provisional' => 'זמני: אין מספיק נתונים לציון אמין',
    'provisional_short' => 'זמני',
    'no_data' => 'אין נתונים',
    'no_score' => 'עדיין אין ציון',
    'weight' => 'משקל :weight%',
    'version' => 'מודל :version · :date',
    'delta' => 'שינוי של :delta מאז הסריקה הקודמת',
    'not_comparable' => [
        'no_previous' => 'ציון ראשון',
        'version_changed' => 'לא הושווה: מודל הציון השתנה',
        'low_coverage' => 'לא הושווה: אין מספיק נתונים באחת הסריקות',
        'coverage_changed' => 'לא הושווה: היו זמינים נתונים שונים',
        'no_score' => 'לא הושווה',
    ],
    'explain' => 'איך זה מחושב?',
    'explain_text' => 'כל קטגוריה מקבלת ציון 0-100 מהנתונים שנאספו. נתונים חסרים אינם נספרים כאפס אלא מורידים את הכיסוי. הציון מודד את הנוכחות המקוונת שלך; הוא אינו גורם דירוג של גוגל.',
];
