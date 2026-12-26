<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('temp-uploads');

    $organization = Organization::factory()->create();

    $this->actingAs(User::factory()->forOrganization($organization)->create());

    $this->csv = tempnam(sys_get_temp_dir(), 'import').'.csv';
    file_put_contents($this->csv, "email,role\nnew@example.com,Member\n");
});

afterEach(function (): void {
    File::delete($this->csv);
});

/**
 * A scripted drop of the given files onto the zone, as a browser would send it.
 *
 * @param  list<array{name: string, type: string}>  $files
 */
function dropScript(array $files): string
{
    $json = json_encode($files, JSON_THROW_ON_ERROR);

    return <<<JS
        (() => {
            const transfer = new DataTransfer();
            for (const f of {$json}) {
                transfer.items.add(new File(['email,role\\n'], f.name, { type: f.type }));
            }
            document.querySelector('[data-test="file-drop-zone"] label').dispatchEvent(
                new DragEvent('drop', { dataTransfer: transfer, bubbles: true, cancelable: true }),
            );
        })()
        JS;
}

it('shows the chosen file, clears it, and uploads after choosing again', function (): void {
    $page = visit('/settings/imports/organization-invitations')
        ->wait(1)
        ->assertNoAccessibilityIssues(level: 3)
        ->assertPresent('button[type="submit"][disabled]')
        ->attach('#file', $this->csv)
        ->assertSee(basename($this->csv))
        ->assertSee('B')
        ->assertMissing('button[type="submit"][disabled]')
        ->click('[data-test="file-drop-clear"]')
        ->assertPresent('button[type="submit"][disabled]')
        ->attach('#file', $this->csv)
        ->click('button[type="submit"]');

    $page->wait(2)
        ->assertPathContains('/settings/imports/batches/')
        ->assertNoConsoleLogs();
});

it('takes a dropped csv and refuses two files or a png', function (): void {
    $page = visit('/settings/imports/organization-invitations')->wait(1);

    $page->script(dropScript([['name' => 'people.csv', 'type' => 'text/csv']]));
    $page->assertSee('people.csv');

    $page->click('[data-test="file-drop-clear"]');

    $page->script(dropScript([
        ['name' => 'a.csv', 'type' => 'text/csv'],
        ['name' => 'b.csv', 'type' => 'text/csv'],
    ]));
    $page->assertSee('Drop one file at a time.')
        ->assertDontSee('a.csv');

    $page->script(dropScript([['name' => 'logo.png', 'type' => 'image/png']]));
    $page->assertSee('That file type is not accepted here.')
        ->assertNoConsoleLogs();
});
