<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Public site content
    |--------------------------------------------------------------------------
    |
    | The blog is a folder of Markdown files and the changelog is one file, both
    | in the repository. There is no CMS: a post is a pull request.
    |
    */

    'blog_path' => base_path('content/blog'),

    'legal_path' => base_path('content/legal'),

    'changelog_path' => base_path('CHANGELOG.md'),

    /*
    |--------------------------------------------------------------------------
    | Features and developer docs
    |--------------------------------------------------------------------------
    |
    | Both are rendered from the markdown the repository already keeps, so the
    | public pages cannot drift from the docs.
    |
    */

    'features_path' => base_path('FEATURES.md'),

    'docs_path' => base_path('wiki'),

    'setup_path' => base_path('SETUP.md'),

    'repository_url' => 'https://github.com/cogneiss/starter',

    /*
    |--------------------------------------------------------------------------
    | Contextual help
    |--------------------------------------------------------------------------
    |
    | A route name, or a name prefix, mapped to the docs page that explains the
    | screen. The longest match wins and a screen with no entry shows no help
    | button. A test checks every entry against the pages the docs site serves.
    |
    */

    'help_topics' => [
        'dashboard' => ['section' => 'features', 'page' => 'interface'],
        'assistant' => ['section' => 'domains', 'page' => 'ai-assistant'],
        'organization' => ['section' => 'features', 'page' => 'organizations'],
        'organization-member' => ['section' => 'features', 'page' => 'organizations'],
        'organization-invitation' => ['section' => 'features', 'page' => 'organizations'],
        'user-profile' => ['section' => 'features', 'page' => 'account-settings'],
        'password' => ['section' => 'features', 'page' => 'account-settings'],
        'appearance' => ['section' => 'features', 'page' => 'account-settings'],
        'user-notification-preference' => ['section' => 'features', 'page' => 'account-settings'],
        'two-factor' => ['section' => 'features', 'page' => 'authentication'],
        'passkey' => ['section' => 'features', 'page' => 'authentication'],
        'browser-session' => ['section' => 'features', 'page' => 'authentication'],
        'api-token' => ['section' => 'operations', 'page' => 'ops-api-tokens'],
        'webhook' => ['section' => 'operations', 'page' => 'ops-webhooks'],
        'audit-log' => ['section' => 'operations', 'page' => 'ops-audit-log'],
        'admin' => ['section' => 'operations', 'page' => 'ops-admin-area'],
        'search' => ['section' => 'domains', 'page' => 'ux-search-and-palette'],
        'saved-search' => ['section' => 'domains', 'page' => 'ux-filters-and-saved-searches'],
        'import' => ['section' => 'domains', 'page' => 'ux-import-and-uploads'],
        'onboarding' => ['section' => 'domains', 'page' => 'ux-onboarding'],
    ],
];
