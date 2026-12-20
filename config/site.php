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
];
