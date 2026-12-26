<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\StreamedResponse;

const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

/**
 * @param  TestResponse<StreamedResponse>  $response
 * @return list<list<string>>
 */
function xlsxRowsOf(TestResponse $response): array
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx-read-');

    file_put_contents($path, $response->streamedContent());

    $reader = new Reader;
    $reader->open($path);

    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map(strval(...), $row->toArray());
        }
    }

    $reader->close();
    File::delete($path);

    return $rows;
}

function exportFiles(): int
{
    return count(glob(sys_get_temp_dir().'/export-*.xlsx') ?: []);
}

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create(['name' => 'Aaron Owner']);

    User::factory()->forOrganization($this->organization, 'Member')->create([
        'name' => '=HYPERLINK("x")',
        'email' => 'formula@example.com',
    ]);
    User::factory()->forOrganization($this->organization, 'Member')->create([
        'name' => 'Beth Member',
        'email' => 'beth@example.com',
    ]);

    $other = Organization::factory()->create();
    User::factory()->forOrganization($other, 'Member')->create(['name' => 'Foreign Person']);
});

it('exports the member list as xlsx with headings, rows, a filename and an audit entry', function (): void {
    $before = exportFiles();

    $response = $this->actingAs($this->owner)
        ->get('/settings/members', ['Accept' => XLSX_MIME])
        ->assertOk();

    expect($response->headers->get('content-type'))->toContain(XLSX_MIME)
        ->and($response->headers->get('content-disposition'))->toContain('organization-members.xlsx');

    $rows = xlsxRowsOf($response);
    $flat = collect($rows)->flatten()->all();

    expect($rows[0])->toContain('Name')
        ->and($flat)->toContain('Aaron Owner', 'Beth Member', '=HYPERLINK("x")')
        ->and($flat)->not->toContain('Foreign Person')
        ->and(exportFiles())->toBe($before);

    $entry = Activity::withoutOrganizationScope()
        ->where('organization_id', $this->organization->id)
        ->where('event', 'exported')
        ->latest('id')
        ->first();

    expect($entry->properties['format'])->toBe('xlsx');
});

it('applies the same search to the xlsx as to the screen', function (): void {
    $rows = xlsxRowsOf(
        $this->actingAs($this->owner)
            ->get('/settings/members?q=Beth', ['Accept' => XLSX_MIME]),
    );

    $flat = collect($rows)->flatten()->all();

    expect($flat)->toContain('Beth Member')
        ->and($flat)->not->toContain('Aaron Owner');
});

it('records csv as the format of a csv export', function (): void {
    $this->actingAs($this->owner)->get('/settings/members', ['Accept' => 'text/csv'])->assertOk();

    $entry = Activity::withoutOrganizationScope()
        ->where('organization_id', $this->organization->id)
        ->where('event', 'exported')
        ->latest('id')
        ->first();

    expect($entry->properties['format'])->toBe('csv');
});

it('renders the page when the request accepts neither spreadsheet type', function (): void {
    $this->actingAs($this->owner)
        ->get('/settings/members', ['Accept' => 'text/html'])
        ->assertOk()
        ->assertHeaderMissing('content-disposition');
});

it('exports an admin list as xlsx and audits it', function (): void {
    $admin = User::factory()->superAdmin()->create();

    $response = $this->actingAs($admin)
        ->get(route('admin.pages', ['page' => 'users']), ['Accept' => XLSX_MIME])
        ->assertOk();

    expect(xlsxRowsOf($response))->not->toBeEmpty()
        ->and(Activity::withoutOrganizationScope()
            ->where('log_name', 'admin')
            ->where('event', 'exported')
            ->exists())->toBeTrue();
});
