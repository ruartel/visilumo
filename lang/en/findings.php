<?php

return [
    'title' => 'Findings',
    'none' => 'No findings in this scan.',
    'severity' => [
        'critical' => 'Critical',
        'high' => 'High',
        'medium' => 'Medium',
        'low' => 'Low',
        'info' => 'Info',
    ],
    'effort' => [
        'low' => 'Quick fix',
        'medium' => 'Some effort',
        'high' => 'Larger project',
    ],
    'status' => [
        'open' => 'Open',
        'dismissed' => 'Dismissed',
        'resolved' => 'Resolved',
    ],
    'categories' => [
        'profile' => 'Business profile',
        'website' => 'Website',
        'conversion' => 'Conversion',
        'performance' => 'Speed',
        'search' => 'Search',
        'reputation' => 'Reputation',
        'consistency' => 'Consistency',
    ],
    'action' => 'What to do',
    'fix_here' => 'Fix this',
    'evidence' => 'Evidence',
    'mark_resolved' => 'Mark resolved',
    'dismiss' => 'Dismiss',
    'reopen' => 'Reopen',
    'updated' => 'Finding updated.',
    'disclaimer' => 'Findings are based on the data collected in this scan. Fixing them improves how complete and accessible your presence is; no one can guarantee a specific ranking.',
    'rules' => [
        'no_listing_linked' => [
            'title' => 'No business listing is linked',
            'description' => 'Visilumo could not compare your details with a public business listing because none is linked.',
            'action' => 'If your business is already on Google, search for it under "Find your business" and choose "This is my business". If it has no listing, create a Google Business Profile.',
        ],
        'listing_not_found' => [
            'title' => 'The linked listing was not found',
            'description' => 'The provider no longer returns the listing that was linked.',
            'action' => 'Check that the listing still exists and link it again.',
        ],
        'listing_incomplete' => [
            'title' => 'The business listing is missing details',
            'description' => ':count important listing fields are empty (for example phone, website, address, category or opening hours).',
            'action' => 'Complete the missing fields in your listing.',
        ],
        'business_profile_incomplete' => [
            'title' => 'Your Visilumo profile is incomplete',
            'description' => 'A description or list of services is missing, which limits keyword and competitor suggestions.',
            'action' => 'Add both a short description and your main services under "Edit business".',
        ],
        'no_website' => [
            'title' => 'No website',
            'description' => 'Without a website, website and speed checks cannot run and search results cannot link to you.',
            'action' => 'Consider a simple website with your services, phone and address.',
        ],
        'website_unreachable' => [
            'title' => 'The website did not load',
            'description' => 'The homepage returned an error or did not respond.',
            'action' => 'Ask your web provider to check that the site is online.',
        ],
        'no_https' => [
            'title' => 'The website does not use HTTPS',
            'description' => 'Browsers mark sites without HTTPS as not secure.',
            'action' => 'Install an SSL certificate and redirect to HTTPS.',
        ],
        'ssl_invalid' => [
            'title' => 'The SSL certificate is not valid',
            'description' => 'Visitors may see a security warning.',
            'action' => 'Renew or fix the certificate.',
        ],
        'not_indexable' => [
            'title' => 'Search engines are asked not to index the homepage',
            'description' => 'A noindex tag or robots.txt rule blocks the homepage.',
            'action' => 'Remove the noindex tag or the blocking robots.txt rule if it is not intentional.',
        ],
        'missing_title' => [
            'title' => 'The homepage has no title',
            'description' => 'The page title is what search results show first.',
            'action' => 'Add a title with your business name and main service.',
        ],
        'missing_meta_description' => [
            'title' => 'The homepage has no meta description',
            'description' => 'Search engines may show a random snippet instead.',
            'action' => 'Write a 1-2 sentence description of what you offer and where.',
        ],
        'missing_h1' => [
            'title' => 'The homepage has no main heading (H1)',
            'description' => 'A clear main heading helps visitors and search engines understand the page.',
            'action' => 'Add one H1 that says what you do.',
        ],
        'no_viewport' => [
            'title' => 'The website is not set up for mobile',
            'description' => 'No viewport tag was found, so phones may show a zoomed-out page.',
            'action' => 'Add a responsive viewport tag (ask your web developer).',
        ],
        'no_structured_data' => [
            'title' => 'No structured data found',
            'description' => 'Structured data (for example LocalBusiness) describes your business in a machine-readable way.',
            'action' => 'Add LocalBusiness structured data with your name, address and phone.',
        ],
        'no_sitemap' => [
            'title' => 'No sitemap found',
            'description' => 'A sitemap lists your pages for search engines.',
            'action' => 'Create sitemap.xml and reference it in robots.txt.',
        ],
        'broken_links' => [
            'title' => 'Broken internal links',
            'description' => 'Some links on your site lead to pages that return an error.',
            'action' => 'Fix or remove the broken links listed in the evidence.',
        ],
        'mixed_content' => [
            'title' => 'Insecure content on secure pages',
            'description' => 'Some images or scripts load over HTTP on HTTPS pages.',
            'action' => 'Load all resources over HTTPS.',
        ],
        'no_phone_on_website' => [
            'title' => 'No phone number on the website',
            'description' => 'Visitors who want to call cannot find a number on the crawled pages.',
            'action' => 'Show your phone number on every page, ideally as a tap-to-call link.',
        ],
        'no_click_to_call' => [
            'title' => 'The phone number is not clickable',
            'description' => 'Mobile visitors cannot call with one tap.',
            'action' => 'Wrap the number in a tel: link.',
        ],
        'no_whatsapp' => [
            'title' => 'No WhatsApp contact option',
            'description' => 'Many customers in Israel prefer WhatsApp.',
            'action' => 'Add a WhatsApp link (wa.me) if you use WhatsApp Business.',
        ],
        'no_contact_option' => [
            'title' => 'No contact page or form found',
            'description' => 'Visitors have no obvious way to leave details.',
            'action' => 'Add a contact page with a short form.',
        ],
        'no_call_to_action' => [
            'title' => 'No clear call to action',
            'description' => 'No button or link such as "Book", "Call" or "Get a quote" was found.',
            'action' => 'Add a clear action button near the top of the homepage.',
        ],
        'slow_mobile' => [
            'title' => 'The website is slow on mobile (:score/100)',
            'description' => 'PageSpeed lab test scored the mobile homepage :score out of 100.',
            'action' => 'Compress images and reduce heavy scripts; ask your web developer to review the PageSpeed report.',
        ],
        'improve_mobile_speed' => [
            'title' => 'Mobile speed can improve (:score/100)',
            'description' => 'The mobile homepage scored :score out of 100 in the PageSpeed lab test.',
            'action' => 'Review the largest images and third-party scripts.',
        ],
        'slow_for_real_users' => [
            'title' => 'Real visitors experience a slow site',
            'description' => 'Chrome field data for your site is rated slow.',
            'action' => 'Prioritize loading speed on mobile.',
        ],
        'brand_not_top3' => [
            'title' => 'Your business is not in the top 3 for its own name',
            'description' => 'People searching for your name may find other sites first.',
            'action' => 'Make sure your website and listing use your exact business name.',
        ],
        'low_search_visibility' => [
            'title' => 'Low visibility for your keywords',
            'description' => 'Your website appeared in the top 10 for :found of :checked keywords checked.',
            'action' => 'Create a page for each main service and area you serve.',
        ],
        'missing_from_local_pack' => [
            'title' => 'Missing from the map results',
            'description' => 'Map results were shown for :shown keywords; your business appeared in :present.',
            'action' => 'Complete your listing and keep name, address and phone consistent everywhere.',
        ],
        'low_rating' => [
            'title' => 'Average rating is below 4 (:rating)',
            'description' => 'Many customers filter out businesses below 4 stars.',
            'action' => 'Reply to reviews and ask satisfied customers to share feedback.',
        ],
        'few_reviews' => [
            'title' => 'Few reviews (:count)',
            'description' => 'A small number of reviews gives new customers little to go on.',
            'action' => 'Ask recent customers for a review after each job.',
        ],
        'inconsistent_phone' => [
            'title' => 'Phone number differs between your profile and listing',
            'description' => 'Different numbers confuse customers.',
            'action' => 'Use the same number everywhere.',
        ],
        'inconsistent_website' => [
            'title' => 'Website differs between your profile and listing',
            'description' => 'The listing links to a different website.',
            'action' => 'Update the website on your listing.',
        ],
        'inconsistent_name' => [
            'title' => 'Business name differs between your profile and listing',
            'description' => 'Different names make it harder to recognize your business.',
            'action' => 'Use the same name everywhere.',
        ],
    ],
];
