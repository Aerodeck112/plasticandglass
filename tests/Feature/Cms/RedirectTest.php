<?php

namespace Tests\Feature\Cms;

use App\Filament\Resources\Cms\RedirectResource\Pages\CreateRedirect;
use App\Filament\Resources\Cms\RedirectResource\Pages\EditRedirect;
use App\Filament\Resources\Cms\RedirectResource\Pages\ListRedirects;
use App\Filament\Resources\Cms\RedirectResource\RedirectImporter;
use App\Filament\Resources\Cms\RedirectResource\RedirectRules;
use App\Models\AuditLog;
use App\Models\Redirect;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

class RedirectTest extends CmsTestCase
{
    public static function badSources(): array
    {
        return [
            'empty' => [''],
            'home' => ['/'],
            'no leading slash' => ['veche'],
            'absolute url' => ['https://exemplu.ro/veche'],
            'protocol relative' => ['//exemplu.ro/veche'],
            'admin area' => ['/admin/login'],
            'whitespace' => ['/veche pagina'],
            'backslash' => ['/\\exemplu.ro'],
        ];
    }

    public static function badTargets(): array
    {
        return [
            'empty' => [''],
            'javascript' => ['javascript:alert(1)'],
            'javascript mixed case' => ['JaVaScRiPt:alert(1)'],
            'data' => ['data:text/html;base64,PHNjcmlwdD4='],
            'vbscript' => ['vbscript:msgbox(1)'],
            'protocol relative' => ['//evil.test/x'],
            'backslash trick' => ['/\\evil.test'],
            'ftp' => ['ftp://exemplu.ro/x'],
            'no scheme' => ['exemplu.ro/pagina'],
            'credentials' => ['https://user:pass@exemplu.ro/'],
            'control char' => ["/noua\npagina"],
            'no host' => ['https:///x'],
        ];
    }

    #[DataProvider('badSources')]
    public function test_source_path_must_be_a_relative_site_path(string $from): void
    {
        $this->assertNotNull(RedirectRules::validateFrom($from));
    }

    #[DataProvider('badTargets')]
    public function test_unsafe_targets_are_refused(string $to): void
    {
        $this->assertNotNull(RedirectRules::validateTo($to));
    }

    public function test_valid_sources_and_targets_are_accepted(): void
    {
        $this->assertNull(RedirectRules::validateFrom('/veche/pagina/'));
        $this->assertNull(RedirectRules::validateTo('/noua-pagina?x=1#y'));
        $this->assertNull(RedirectRules::validateTo('https://exemplu.ro/pagina'));
        $this->assertNull(RedirectRules::validateTo('http://exemplu.ro'));
    }

    public function test_loops_are_detected_directly_and_through_chains(): void
    {
        $this->assertTrue(RedirectRules::createsLoop('/a', '/a/'));

        Redirect::query()->create(['from_path' => '/b', 'to_url' => '/c', 'status_code' => 301]);
        Redirect::query()->create(['from_path' => '/c', 'to_url' => '/a', 'status_code' => 301]);

        $this->assertTrue(RedirectRules::createsLoop('/a', '/b'));
        $this->assertFalse(RedirectRules::createsLoop('/x', '/b'));
        $this->assertFalse(RedirectRules::createsLoop('/a', 'https://alt-site.test/a'));

        config(['app.url' => 'https://www.site-propriu.test']);
        $this->assertTrue(RedirectRules::createsLoop('/a', 'https://site-propriu.test/a'));
    }

    public function test_create_edit_and_validation_in_the_admin_form(): void
    {
        $this->asEditorWithSeo();

        Livewire::test(CreateRedirect::class)
            ->fillForm(['from_path' => '/veche/', 'to_url' => 'javascript:alert(1)', 'status_code' => 301])
            ->call('create')
            ->assertHasFormErrors(['to_url']);

        Livewire::test(CreateRedirect::class)
            ->fillForm(['from_path' => 'https://exemplu.ro/veche', 'to_url' => '/noua', 'status_code' => 301])
            ->call('create')
            ->assertHasFormErrors(['from_path']);

        Livewire::test(CreateRedirect::class)
            ->fillForm(['from_path' => '/veche/', 'to_url' => '/veche', 'status_code' => 301])
            ->call('create')
            ->assertHasFormErrors(['to_url']);

        $this->assertSame(0, Redirect::query()->count());

        Livewire::test(CreateRedirect::class)
            ->fillForm(['from_path' => '/veche/', 'to_url' => '/noua', 'status_code' => 302, 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $redirect = Redirect::query()->sole();
        $this->assertSame('/veche', $redirect->from_path);
        $this->assertSame('/noua', $redirect->to_url);
        $this->assertSame(302, $redirect->status_code);

        // Unique source.
        Livewire::test(CreateRedirect::class)
            ->fillForm(['from_path' => '/veche', 'to_url' => '/alta', 'status_code' => 301])
            ->call('create')
            ->assertHasFormErrors(['from_path']);

        // Chain loop on edit: /noua -> /veche would loop with the existing /veche -> /noua.
        $other = Redirect::query()->create(['from_path' => '/noua', 'to_url' => '/altundeva', 'status_code' => 301]);
        Livewire::test(EditRedirect::class, ['record' => $other->getRouteKey()])
            ->fillForm(['to_url' => '/veche'])
            ->call('save')
            ->assertHasFormErrors(['to_url']);

        Livewire::test(EditRedirect::class, ['record' => $redirect->getRouteKey()])
            ->fillForm(['to_url' => 'https://exemplu.ro/pagina', 'status_code' => 301])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('https://exemplu.ro/pagina', $redirect->refresh()->to_url);
    }

    public function test_hit_counter_is_listed_and_can_be_reset(): void
    {
        $redirect = Redirect::query()->create(['from_path' => '/veche', 'to_url' => '/noua', 'status_code' => 301]);
        $redirect->registerHit();
        $redirect->registerHit();
        $this->assertSame(2, $redirect->refresh()->hits);

        $this->asEditorWithSeo();

        Livewire::test(ListRedirects::class)
            ->assertCanSeeTableRecords([$redirect])
            ->assertTableColumnStateSet('hits', 2, $redirect)
            ->callTableAction('resetHits', $redirect);

        $this->assertSame(0, $redirect->refresh()->hits);
        $this->assertNull($redirect->last_hit_at);
    }

    public function test_csv_import_validates_every_row(): void
    {
        Redirect::query()->create(['from_path' => '/existent', 'to_url' => '/vechi-tinta', 'status_code' => 302, 'hits' => 7]);
        Redirect::query()->create(['from_path' => '/lant-b', 'to_url' => '/lant-a', 'status_code' => 301]);

        $csv = implode("\n", [
            "\xEF\xBB\xBFfrom_path,to_url,status_code",
            '/ok-1/,/tinta-1,301',
            '/ok-2,https://exemplu.ro/pagina,302',
            '/existent,/tinta-noua,301',
            'fara-slash,/tinta,301',
            'https://exemplu.ro/veche,/tinta,301',
            '/js,javascript:alert(1),301',
            '/data,"data:text/html,<script>alert(1)</script>",301',
            '/proto,//evil.test,301',
            '/bucla,/bucla/,301',
            '/lant-a,/lant-b,301',
            '/p1,/p2,301',
            '/p2,/p1,301',
            '/ok-1,/alta-tinta,301',
            '/fara-tip,/x,410',
            '/admin/x,/y,301',
            ',,',
        ]);

        $result = (new RedirectImporter)->importString($csv);

        // /ok-1, /ok-2 and /p2 (once /p1 -> /p2 is refused as a loop, /p2 -> /p1 is no longer one).
        $this->assertSame(3, $result['created'], implode(' | ', $result['errors']));
        $this->assertSame(1, $result['updated']);
        $this->assertSame(2, $result['skipped']); // same-path row and the 410 row
        $this->assertCount(9, $result['errors'], implode(' | ', $result['errors']));

        $this->assertSame('/tinta-1', Redirect::findForPath('/ok-1')?->to_url);
        $this->assertSame(302, Redirect::findForPath('/ok-2')?->status_code);

        $existing = Redirect::findForPath('/existent');
        $this->assertSame('/tinta-noua', $existing->to_url);
        $this->assertSame(7, $existing->hits, 'Hit counters survive an import.');

        foreach (['/js', '/data', '/proto', '/bucla', '/lant-a', '/p1', '/fara-tip', '/admin/x'] as $path) {
            $this->assertNull(Redirect::query()->where('from_path', $path)->first(), "{$path} must not be imported.");
        }

        $this->assertSame(0, Redirect::query()->where('to_url', 'like', 'javascript%')->orWhere('to_url', 'like', 'data:%')->orWhere('to_url', 'like', '//%')->count());

        // Every error names its line.
        $this->assertStringContainsString('5', $result['errors'][0]);
    }

    public function test_csv_import_needs_a_known_header_and_accepts_semicolons(): void
    {
        $importer = new RedirectImporter;

        $bad = $importer->importString("a,b\n/x,/y");
        $this->assertSame(0, $bad['created']);
        $this->assertCount(1, $bad['errors']);

        $good = $importer->importString("old_path;proposed_new_path;redirect_type\n/veche/;/noua;301\n/;/;none (aceeași cale)");
        $this->assertSame(1, $good['created']);
        $this->assertSame(1, $good['skipped']);
        $this->assertSame([], $good['errors']);

        $missing = $importer->importFile('/nu/exista.csv');
        $this->assertCount(1, $missing['errors']);
    }

    public function test_csv_upload_action_imports_and_audits(): void
    {
        $this->asEditorWithSeo();

        Livewire::test(ListRedirects::class)
            ->callAction('importCsv', data: [
                'file' => UploadedFile::fake()->createWithContent('redirecturi.csv', "from_path,to_url,status_code\n/veche,/noua,301\n/rau,javascript:alert(1),301\n"),
            ])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertSame(1, Redirect::query()->count());
        $this->assertSame('/noua', Redirect::findForPath('/veche')?->to_url);

        $log = AuditLog::query()->where('action', 'redirects.imported')->latest('id')->first();
        $this->assertNotNull($log);
    }

    public function test_audit_map_import_action_loads_the_legacy_redirect_map(): void
    {
        $this->assertFileExists(RedirectImporter::auditMapPath());
        $this->asEditorWithSeo();

        Livewire::test(ListRedirects::class)
            ->assertActionVisible('importAuditMap')
            ->callAction('importAuditMap')
            ->assertNotified();

        $this->assertGreaterThan(10, Redirect::query()->count());
        $this->assertSame('/servicii', Redirect::findForPath('/parbrize-vopsitorie-tinichigerie/')?->to_url);
        $this->assertNull(Redirect::query()->where('from_path', '/')->first());

        foreach (Redirect::all() as $redirect) {
            $this->assertNull(RedirectRules::validateFrom($redirect->from_path), $redirect->from_path);
            $this->assertNull(RedirectRules::validateTo($redirect->to_url), $redirect->to_url);
            $this->assertFalse(RedirectRules::createsLoop($redirect->from_path, $redirect->to_url, $redirect->id), $redirect->from_path);
        }

        // Running it again only updates.
        $count = Redirect::query()->count();
        Livewire::test(ListRedirects::class)->callAction('importAuditMap');
        $this->assertSame($count, Redirect::query()->count());
    }

    public function test_import_actions_are_hidden_without_permission(): void
    {
        $viewer = $this->userWithRole('limited');
        $viewer->givePermissionTo('redirects.view');
        $this->actingAs($viewer);

        Livewire::test(ListRedirects::class)
            ->assertActionHidden('importCsv')
            ->assertActionHidden('importAuditMap');
    }

    protected function asEditorWithSeo(): void
    {
        $this->editor->givePermissionTo(['redirects.view', 'redirects.create', 'redirects.update', 'redirects.delete']);
        $this->asEditor();
    }
}
