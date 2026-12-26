<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\LegalDocument;
use App\Models\LegalAcceptance;
use App\Models\User;

final readonly class RecordLegalAcceptance
{
    public function __construct(private LoadLegalPage $pages) {}

    /**
     * One row per document, with the version the file holds now. The version
     * never comes from a request, so a form cannot claim an older one.
     */
    public function handle(User $user): void
    {
        foreach (LegalDocument::cases() as $document) {
            LegalAcceptance::query()->create([
                'user_id' => $user->id,
                'document' => $document,
                'version' => $this->pages->handle($document)->version,
                'accepted_at' => now(),
            ]);
        }
    }
}
