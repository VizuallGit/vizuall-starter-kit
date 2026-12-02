<?php

return [
    'basic_headline' => 'Vi respekterer dit privatliv',
    'basic_body' => 'Vi bruger cookies til at få hjemmesiden til at fungere og til at forbedre din oplevelse. Du kan selv vælge, hvad du vil sige ja til, og ændre dit valg når som helst.',
    'customize_button_label' => 'Tilpas',
    'reject_button_label' => 'Afvis alle',
    'accept_button_label' => 'Accepter alle',
    'advanced_headline' => 'Cookieindstillinger',
    'advanced_body' => 'Her kan du vælge, hvilke cookies du vil tillade.',
    'advanced_show_accept_reject' => true,
    'advanced_accept_button_label' => 'Accepter alle',
    'advanced_reject_button_label' => 'Afvis alle',
    'advanced_save_button_label' => 'Gem valg',
    'required_label' => 'Påkrævet',
    'show_services' => 'Vis tjenester',
    'hide_services' => 'Skjul tjenester',

    // Kategorierne i cookieindstillingerne. Nøglen er kategoriens handle
    // fra content/consent-manager.yaml.
    'categories' => [
        'necessary' => [
            'name' => 'Nødvendige',
            'description' => 'Disse cookies er nødvendige for, at hjemmesiden fungerer. De sørger for helt basale ting som navigation og sikkerhed, og de kan ikke fravælges.',
        ],
        'functional' => [
            'name' => 'Funktionelle',
            'description' => 'Disse cookies husker dine valg og indstillinger, så hjemmesiden kan give dig en bedre og mere personlig oplevelse.',
        ],
        'analytics' => [
            'name' => 'Statistik',
            'description' => 'Disse cookies hjælper os med at forstå, hvordan hjemmesiden bliver brugt, så vi løbende kan gøre den bedre. Oplysningerne er anonyme.',
        ],
        'marketing' => [
            'name' => 'Marketing',
            'description' => 'Disse cookies bruges til at vise dig annoncer, der er relevante for dig, og til at måle, hvor godt vores annoncer virker.',
        ],
    ],

    // Beskrivelser af de indbyggede integrationer
    'integrations' => [
        'google_tag' => [
            'name' => 'Google Tag',
            'description' => 'Måler brugen af hjemmesiden til Google Analytics, Google Ads og andre Google-tjenester.',
        ],
        'meta_pixel' => [
            'name' => 'Facebook Pixel',
            'description' => 'Måler konverteringer og adfærd til brug for annoncering på Facebook og Instagram.',
        ],
        'linkedin_insight' => [
            'name' => 'LinkedIn Insight',
            'description' => 'Måler besøg og konverteringer til brug for annoncering på LinkedIn.',
        ],
    ],
];
