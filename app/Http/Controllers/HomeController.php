<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GroupDocPages;
use App\Actions\GroupFeatureSections;
use App\Actions\LoadDocPages;
use App\Actions\LoadFeatureSections;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

final readonly class HomeController
{
    private const int DOCS_PER_SECTION = 4;

    public function __invoke(
        LoadFeatureSections $features,
        LoadDocPages $docs,
        GroupFeatureSections $featureGroups,
        GroupDocPages $docSections,
    ): Response {
        return Inertia::render('welcome', [
            'featureGroups' => $featureGroups->handle($features->handle()),
            'docSections' => $docSections->handle($docs->handle(), self::DOCS_PER_SECTION),
            'canRegister' => Route::has('register'),
        ]);
    }
}
