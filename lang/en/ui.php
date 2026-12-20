<?php

declare(strict_types=1);

/**
 * The strings the interface renders on the client.
 *
 * PHP translation files stay canonical: this array is what the request hands to
 * the page as a prop, so a string has one home and one spelling rather than one
 * in a Blade view, one in a component and one nobody remembers writing.
 */
return [
    'language' => 'Language',

    'locale' => [
        'en' => 'English',
        'nl' => 'Nederlands',
    ],

    'impersonation' => [
        'banner' => 'You are impersonating this account as :name.',
        'banner_unknown' => 'You are impersonating this account.',
        'region' => 'Impersonation',
        'stop' => 'Stop impersonating',
    ],

    'announcements' => [
        'region' => 'Announcements',
        'dismiss' => 'Dismiss announcement',
        'title' => 'Announcements',
        'description' => 'Banners shown to members inside the app',
        'new' => 'New announcement',
        'edit' => 'Edit',
        'save' => 'Save',
        'cancel' => 'Cancel',
        'delete' => 'Delete',
        'title_field' => 'Title',
        'body_field' => 'Message',
        'level_field' => 'Level',
        'starts_field' => 'Starts',
        'ends_field' => 'Ends (optional)',
        'audience_field' => 'Audience',
        'audience_all' => 'Every organization',
        'level_info' => 'Info',
        'level_warning' => 'Warning',
    ],

    'platform_settings' => [
        'title' => 'Platform settings',
        'saved' => 'Platform settings saved.',
        'signup_mode' => 'Signup mode',
        'signup_open' => 'Open: anyone can register',
        'signup_invite_only' => 'Invite only: a pending invitation is required',
        'signup_waitlist' => 'Waitlist: people join a waiting list until admitted',
        'ai_kill_switch' => 'AI disabled platform-wide',
        'ai_kill_switch_help' => 'Turns the AI layer off for every organization until switched back.',
        'save' => 'Save settings',
        'nav' => 'Settings',
    ],

    'credits' => [
        'starter' => 'Starter credit',
        'grant_title' => 'Grant AI credit',
        'grant_new' => 'Grant AI credit',
        'organization_choose' => 'Choose an organization',
        'organization_search' => 'Search organizations by name',
        'organization_none' => 'No organization matches that search.',
        'organization_field' => 'Organization',
        'amount_field' => 'Amount (micros, 1,000,000 is one dollar)',
        'reason_field' => 'Reason',
        'grant_submit' => 'Grant credit',
        'cancel' => 'Cancel',
        'granted' => 'AI credit granted.',
    ],

    'ai_draft' => [
        'button' => 'Draft with AI',
        'working' => 'Drafting…',
        'done' => 'Draft inserted. Review it before saving.',
        'failed' => 'The draft failed. Try again in a moment.',
    ],

    'dashboard' => [
        'activity' => [
            'title' => 'Activity',
            'description' => 'API requests per day over the last 30 days',
            'summary' => 'requests in the last 30 days',
            'empty' => 'No API requests in the last 30 days',
            'requests' => 'Requests',
        ],
    ],

    'assistant' => [
        'title' => 'Assistant',
        'new' => 'New conversation',
        'recent' => 'Recent conversations',
        'empty_title' => 'No conversations yet',
        'empty_body' => 'Ask the assistant about your organization. It reads your records and proposes changes for you to confirm.',
        'placeholder' => 'Ask about your organization',
        'send' => 'Send',
        'sending' => 'Thinking…',
        'you' => 'You',
        'assistant' => 'Assistant',
        'ai_label' => 'AI-generated',
        'intro' => 'Ask a question to start. The assistant never changes anything without your confirmation.',
        'failed' => 'The assistant could not answer. Your message was not lost, try sending it again.',
        'quota' => 'Your organization has used its AI allowance for now. It resets shortly.',
        'back' => 'All conversations',
    ],

    'nav' => [
        'assistant' => 'Assistant',
        'admin' => 'Admin',
        'dashboard' => 'Dashboard',
        'documentation' => 'Documentation',
        'repository' => 'Repository',
    ],

    'help' => [
        'title' => 'Help',
        'open' => 'Open help for this page',
        'description' => 'Help for this page',
        'loading' => 'Loading help',
        'failed' => 'Help could not be loaded.',
        'full_page' => 'Open the full page',
    ],

    'site' => [
        'nav' => 'Site',
        'home' => 'Home',
        'blog' => 'Blog',
        'changelog' => 'Changelog',
        'welcome_title' => 'Laravel starter kit',
        'welcome_description' => 'A Laravel and React starter kit with organizations, an API, webhooks and an AI layer built in.',
        'blog_description' => 'News and notes from the team.',
        'blog_empty' => 'No posts yet.',
        'blog_back' => 'All posts',
        'blog_by' => 'By',
        'changelog_description' => 'What changed in each release.',
        'brand' => 'Cogneiss Starter',
        'hero_eyebrow' => 'Laravel 13 · Inertia 3 · React 19',
        'hero_title' => 'Start your SaaS with the hard parts already built.',
        'hero_body' => 'Organizations, passkeys, a typed API with webhooks, an admin area and an AI layer that proposes changes instead of making them. Every piece is tested and type-checked, and the gates stop a bad commit before it lands.',
        'cta_docs' => 'Get started',
        'cta_features' => 'Browse features',
        'cta_github' => 'View on GitHub',
        'cta_docs_all' => 'All docs',
        'terminal_note' => '# model, migration, policy, controller, page and tests in one command',
        'value_tenancy_title' => 'Organizations from day one',
        'value_tenancy_body' => 'Every record belongs to an organization, and a query with no organization bound throws instead of leaking. Invitations, roles, suspension and an org switcher are included.',
        'value_auth_title' => 'Sign-in people actually use',
        'value_auth_body' => 'Passkeys, magic links, Google and GitHub, two-factor with recovery codes, browser sessions and login history. Every path respects two-factor.',
        'value_types_title' => 'Typed end to end',
        'value_types_body' => 'PHPStan at max, 100% type coverage, and typed Inertia payloads, so a renamed field breaks the build instead of rendering undefined.',
        'value_agents_title' => 'Built to work with AI agents',
        'value_agents_body' => 'Path-scoped rules, skills and a wiki for coding agents, plus an MCP server and assistant that read freely and only write after a person confirms.',
        'all_features_title' => 'Everything in the box',
        'all_features_body' => 'Each area has its own page with the full detail.',
        'docs_band_title' => 'Documentation for developers',
        'docs_band_body' => 'Setup, architecture and a page for every subsystem, generated from the same files the code is checked against.',
        'closing_title' => 'Clone it and start on your product.',
        'closing_body' => 'MIT licensed. One command to install, one command per new model.',
        'features_title' => 'Features',
        'features_description' => 'Everything that ships in the starter kit, area by area.',
        'docs_title' => 'Docs',
        'docs_description' => 'How to set up, extend and operate the starter kit.',
        'docs_nav' => 'Documentation',
        'docs_source' => 'View source on GitHub',
        'docs_section_getting_started' => 'Getting started',
        'docs_section_features' => 'Features',
        'docs_section_architecture' => 'Architecture',
        'docs_section_domains' => 'Domains',
        'docs_section_operations' => 'Operations',
        'docs_section_decisions' => 'Decisions',
        'features_named' => 'Features in this area',
        'features_previous' => 'Previous',
        'features_next' => 'Next',
        'footer_license' => 'MIT licensed',
        'nav_login' => 'Log in',
        'nav_dashboard' => 'Dashboard',
        'nav_register' => 'Register',
        'github' => 'GitHub',
        'features' => 'Features',
        'docs' => 'Docs',
        'setup_title' => 'Setup',
        'section_titles' => [
            'not-included' => 'Left out on purpose',
        ],
    ],

    'member_remove' => [
        'button' => 'Remove',
        'title' => 'Remove this member?',
        'description' => 'They lose access to the organization straight away. This cannot be undone.',
        'confirm' => 'Remove',
        'cancel' => 'Cancel',
    ],

    'reserved_slug' => [
        'message' => 'This name is reserved. Choose another one.',
    ],

    'membership_lifecycle' => [
        'password' => 'Password',
        'cancel' => 'Cancel',
        'leave' => [
            'button' => 'Leave organization',
            'title' => 'Leave this organization?',
            'description' => 'You lose access straight away. Enter your password to confirm. The last owner and a personal organization cannot be left.',
            'confirm' => 'Leave',
        ],
        'transfer' => [
            'button' => 'Make owner',
            'title' => 'Make owner:',
            'description' => 'They become the owner and you become an admin. Enter your password to confirm.',
            'confirm' => 'Transfer ownership',
        ],
    ],

    'organization_archive' => [
        'heading' => 'Archive organization',
        'summary' => 'Archiving hides the organization from every member. An owner can restore it within the retention window; after that its data is deleted for good.',
        'button' => 'Archive organization',
        'title' => 'Archive this organization?',
        'description' => 'Every member loses access straight away. An owner can restore it until the retention window ends, then it is deleted permanently.',
        'confirm' => 'Archive',
        'cancel' => 'Cancel',
        'view_archived' => 'View archived organizations',
        'archived_title' => 'Archived organizations',
        'archived_summary' => 'Organizations you own that were archived and can still be restored.',
        'empty' => 'No archived organizations.',
        'restorable_until' => 'Restorable until',
        'restore' => 'Restore',
    ],
];
