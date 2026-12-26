<?php

declare(strict_types=1);

use App\Actions\ExportResource;
use App\Models\AiAuditLog;
use App\Models\Organization;
use App\Support\OrganizationContext;
use App\Support\ResourceQuery;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Resources\Filters\AuditLogResource;

it('gives an unsorted export the primary key as its order, so chunks cannot repeat or skip a row', function (): void {
    $organization = Organization::factory()->create();
    resolve(OrganizationContext::class)->set($organization);
    AiAuditLog::factory()->count(3)->create(['organization_id' => $organization->id]);

    $statements = [];
    DB::listen(function ($query) use (&$statements): void {
        $statements[] = $query->sql;
    });

    ob_start();
    resolve(ExportResource::class)
        ->handle(new AuditLogResource, ResourceQuery::forTerm('', 50), null)
        ->sendContent();
    $csv = (string) ob_get_clean();

    expect(mb_substr_count($csv, "\n"))->toBe(4)
        ->and(collect($statements)->contains(fn (string $sql): bool => str_contains($sql, 'order by "ai_audit_logs"."id"')))->toBeTrue();
});
