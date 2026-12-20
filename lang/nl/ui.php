<?php

declare(strict_types=1);

/**
 * The Dutch counterpart of lang/en/ui.php. Every key the default locale defines
 * is defined here too, and no key exists here that the default lacks — a second
 * locale is only useful if it is complete.
 */
return [
    'language' => 'Taal',

    'locale' => [
        'en' => 'English',
        'nl' => 'Nederlands',
    ],

    'impersonation' => [
        'banner' => 'Je bekijkt dit account als :name.',
        'banner_unknown' => 'Je bekijkt dit account.',
        'region' => 'Meekijken',
        'stop' => 'Stop met meekijken',
    ],

    'announcements' => [
        'region' => 'Mededelingen',
        'dismiss' => 'Mededeling sluiten',
        'title' => 'Mededelingen',
        'description' => 'Banners die leden in de app zien',
        'new' => 'Nieuwe mededeling',
        'edit' => 'Bewerken',
        'save' => 'Opslaan',
        'cancel' => 'Annuleren',
        'delete' => 'Verwijderen',
        'title_field' => 'Titel',
        'body_field' => 'Bericht',
        'level_field' => 'Niveau',
        'starts_field' => 'Begint',
        'ends_field' => 'Eindigt (optioneel)',
        'audience_field' => 'Doelgroep',
        'audience_all' => 'Alle organisaties',
        'level_info' => 'Info',
        'level_warning' => 'Waarschuwing',
    ],

    'platform_settings' => [
        'title' => 'Platforminstellingen',
        'saved' => 'Platforminstellingen opgeslagen.',
        'signup_mode' => 'Aanmeldmodus',
        'signup_open' => 'Open: iedereen kan zich registreren',
        'signup_invite_only' => 'Alleen op uitnodiging: een openstaande uitnodiging is vereist',
        'signup_waitlist' => 'Wachtlijst: mensen komen op een wachtlijst tot ze worden toegelaten',
        'ai_kill_switch' => 'AI platformbreed uitgeschakeld',
        'ai_kill_switch_help' => 'Zet de AI-laag voor elke organisatie uit totdat dit weer wordt aangezet.',
        'save' => 'Instellingen opslaan',
        'nav' => 'Instellingen',
    ],

    'credits' => [
        'starter' => 'Startkrediet',
        'grant_title' => 'AI-krediet toekennen',
        'grant_new' => 'AI-krediet toekennen',
        'organization_choose' => 'Kies een organisatie',
        'organization_search' => 'Zoek organisaties op naam',
        'organization_none' => 'Geen organisatie komt overeen met die zoekopdracht.',
        'organization_field' => 'Organisatie',
        'amount_field' => 'Bedrag (micro, 1.000.000 is één dollar)',
        'reason_field' => 'Reden',
        'grant_submit' => 'Krediet toekennen',
        'cancel' => 'Annuleren',
        'granted' => 'AI-krediet toegekend.',
    ],

    'ai_draft' => [
        'button' => 'Opstellen met AI',
        'working' => 'Bezig met opstellen…',
        'done' => 'Concept ingevoegd. Controleer het voor je opslaat.',
        'failed' => 'Het concept is mislukt. Probeer het zo opnieuw.',
    ],

    'dashboard' => [
        'activity' => [
            'title' => 'Activiteit',
            'description' => 'API-verzoeken per dag in de afgelopen 30 dagen',
            'summary' => 'verzoeken in de afgelopen 30 dagen',
            'empty' => 'Geen API-verzoeken in de afgelopen 30 dagen',
            'requests' => 'Verzoeken',
        ],
    ],

    'assistant' => [
        'title' => 'Assistent',
        'new' => 'Nieuw gesprek',
        'recent' => 'Recente gesprekken',
        'empty_title' => 'Nog geen gesprekken',
        'empty_body' => 'Stel de assistent een vraag over je organisatie. Hij leest je gegevens en stelt wijzigingen voor die jij bevestigt.',
        'placeholder' => 'Stel een vraag over je organisatie',
        'send' => 'Versturen',
        'sending' => 'Aan het nadenken…',
        'you' => 'Jij',
        'assistant' => 'Assistent',
        'ai_label' => 'Door AI gegenereerd',
        'intro' => 'Stel een vraag om te beginnen. De assistent wijzigt nooit iets zonder jouw bevestiging.',
        'failed' => 'De assistent kon niet antwoorden. Je bericht is niet kwijt, probeer het opnieuw.',
        'quota' => 'Je organisatie heeft de AI-ruimte voor nu opgebruikt. Die wordt zo weer aangevuld.',
        'back' => 'Alle gesprekken',
    ],

    'nav' => [
        'assistant' => 'Assistent',
        'admin' => 'Beheer',
        'dashboard' => 'Overzicht',
        'documentation' => 'Documentatie',
        'repository' => 'Repository',
    ],

    'help' => [
        'title' => 'Help',
        'open' => 'Help voor deze pagina openen',
        'description' => 'Help voor deze pagina',
        'loading' => 'Help laden',
        'failed' => 'De help kon niet worden geladen.',
        'full_page' => 'Open de volledige pagina',
    ],

    'site' => [
        'nav' => 'Site',
        'home' => 'Home',
        'blog' => 'Blog',
        'changelog' => 'Wijzigingslog',
        'welcome_title' => 'Laravel-starterkit',
        'welcome_description' => 'Een Laravel- en React-starterkit met organisaties, een API, webhooks en een ingebouwde AI-laag.',
        'blog_description' => 'Nieuws en notities van het team.',
        'blog_empty' => 'Nog geen berichten.',
        'blog_back' => 'Alle berichten',
        'blog_by' => 'Door',
        'changelog_description' => 'Wat er in elke release is veranderd.',
        'brand' => 'Cogneiss Starter',
        'hero_eyebrow' => 'Laravel 13 · Inertia 3 · React 19',
        'hero_title' => 'Start je SaaS met het zware werk al gedaan.',
        'hero_body' => 'Organisaties, passkeys, een getypeerde API met webhooks, een beheerdersgedeelte en een AI-laag die wijzigingen voorstelt in plaats van ze door te voeren. Elk onderdeel is getest en op types gecontroleerd, en de controles houden een slechte commit tegen voordat die binnenkomt.',
        'cta_docs' => 'Aan de slag',
        'cta_features' => 'Bekijk de functies',
        'cta_github' => 'Bekijk op GitHub',
        'cta_docs_all' => 'Alle documentatie',
        'terminal_note' => '# model, migratie, policy, controller, pagina en tests in één opdracht',
        'value_tenancy_title' => 'Organisaties vanaf dag één',
        'value_tenancy_body' => 'Elk record hoort bij een organisatie, en een query zonder gekoppelde organisatie geeft een fout in plaats van data te lekken. Uitnodigingen, rollen, opschorting en een organisatiewisselaar zitten erbij.',
        'value_auth_title' => 'Inloggen zoals mensen het willen',
        'value_auth_body' => 'Passkeys, magische links, Google en GitHub, tweestapsverificatie met herstelcodes, browsersessies en inloggeschiedenis. Elke route respecteert tweestapsverificatie.',
        'value_types_title' => 'Getypeerd van begin tot eind',
        'value_types_body' => 'PHPStan op maximaal niveau, 100% typedekking en getypeerde Inertia-payloads, zodat een hernoemd veld de build breekt in plaats van undefined te tonen.',
        'value_agents_title' => 'Gebouwd voor samenwerking met AI-agents',
        'value_agents_body' => 'Regels per pad, skills en een wiki voor coderende agents, plus een MCP-server en assistent die vrij lezen en pas schrijven nadat een persoon bevestigt.',
        'all_features_title' => 'Alles wat erin zit',
        'all_features_body' => 'Elk onderdeel heeft een eigen pagina met alle details.',
        'docs_band_title' => 'Documentatie voor ontwikkelaars',
        'docs_band_body' => 'Installatie, architectuur en een pagina voor elk subsysteem, opgebouwd uit dezelfde bestanden waartegen de code wordt gecontroleerd.',
        'closing_title' => 'Clone het en begin aan je product.',
        'closing_body' => 'MIT-licentie. Eén opdracht om te installeren, één opdracht per nieuw model.',
        'features_title' => 'Functies',
        'features_description' => 'Alles wat de starterkit bevat, per onderdeel.',
        'docs_title' => 'Documentatie',
        'docs_description' => 'Hoe je de starterkit installeert, uitbreidt en beheert.',
        'docs_nav' => 'Documentatie',
        'docs_source' => 'Bekijk de bron op GitHub',
        'docs_section_getting_started' => 'Aan de slag',
        'docs_section_features' => 'Functies',
        'docs_section_architecture' => 'Architectuur',
        'docs_section_domains' => 'Domeinen',
        'docs_section_operations' => 'Beheer',
        'docs_section_decisions' => 'Beslissingen',
        'features_named' => 'Functies in dit gebied',
        'features_previous' => 'Vorige',
        'features_next' => 'Volgende',
        'footer_license' => 'MIT-licentie',
        'nav_login' => 'Inloggen',
        'nav_dashboard' => 'Dashboard',
        'nav_register' => 'Registreren',
        'github' => 'GitHub',
        'features' => 'Functies',
        'docs' => 'Documentatie',
        'setup_title' => 'Installatie',
        'section_titles' => [
            'not-included' => 'Bewust weggelaten',
        ],
    ],

    'member_remove' => [
        'button' => 'Verwijderen',
        'title' => 'Dit lid verwijderen?',
        'description' => 'Het lid verliest direct de toegang tot de organisatie. Dit kan niet ongedaan worden gemaakt.',
        'confirm' => 'Verwijderen',
        'cancel' => 'Annuleren',
    ],

    'reserved_slug' => [
        'message' => 'Deze naam is gereserveerd. Kies een andere naam.',
    ],

    'membership_lifecycle' => [
        'password' => 'Wachtwoord',
        'cancel' => 'Annuleren',
        'leave' => [
            'button' => 'Organisatie verlaten',
            'title' => 'Deze organisatie verlaten?',
            'description' => 'Je verliest direct de toegang. Voer je wachtwoord in om te bevestigen. De laatste eigenaar en een persoonlijke organisatie kunnen niet worden verlaten.',
            'confirm' => 'Verlaten',
        ],
        'transfer' => [
            'button' => 'Eigenaar maken',
            'title' => 'Eigenaar maken:',
            'description' => 'Dit lid wordt eigenaar en jij wordt beheerder. Voer je wachtwoord in om te bevestigen.',
            'confirm' => 'Eigenaarschap overdragen',
        ],
    ],
];
