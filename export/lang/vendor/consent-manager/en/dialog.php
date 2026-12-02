<?php

return [
    'basic_headline' => 'We value your privacy',
    'basic_body' => 'We use cookies and similar technologies to enhance your browsing experience, analyze site traffic, and personalize content. You can customize your preferences at any time.',
    'customize_button_label' => 'Customize',
    'reject_button_label' => 'Reject All',
    'accept_button_label' => 'Accept All',
    'advanced_headline' => 'Cookie Preferences',
    'advanced_body' => 'Manage your cookie consent preferences.',
    'advanced_show_accept_reject' => true,
    'advanced_accept_button_label' => 'Accept All',
    'advanced_reject_button_label' => 'Reject All',
    'advanced_save_button_label' => 'Save Preferences',
    'required_label' => 'Required',
    'show_services' => 'Show services',
    'hide_services' => 'Hide services',

    // The categories shown in the cookie preferences. The key is the category
    // handle from content/consent-manager.yaml.
    'categories' => [
        'necessary' => [
            'name' => 'Necessary',
            'description' => 'These cookies are required for the website to work. They handle basic things like navigation and security, and they cannot be turned off.',
        ],
        'functional' => [
            'name' => 'Functional',
            'description' => 'These cookies remember your choices and settings so the website can give you a better and more personal experience.',
        ],
        'analytics' => [
            'name' => 'Statistics',
            'description' => 'These cookies help us understand how the website is used so we can keep improving it. The data is anonymous.',
        ],
        'marketing' => [
            'name' => 'Marketing',
            'description' => 'These cookies are used to show you relevant ads and to measure how well our advertising works.',
        ],
    ],

    // Integration service descriptions
    'integrations' => [
        'google_tag' => [
            'name' => 'Google Tag',
            'description' => 'Tracks website usage and performance metrics for Google Analytics, Ads, and other Google services.',
        ],
        'meta_pixel' => [
            'name' => 'Facebook Pixel',
            'description' => 'Tracks conversions and user behavior for Facebook advertising campaigns.',
        ],
        'linkedin_insight' => [
            'name' => 'LinkedIn Insight',
            'description' => 'Tracks website visits and conversions for LinkedIn advertising.',
        ],
    ],
];
