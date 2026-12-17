<?php

namespace Tests\Feature\Gdpr;

use App\Models\AuditLog;
use App\Models\GdprRequest;
use App\Services\Gdpr\PersonalDataExporter;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class ExporterTest extends GdprTestCase
{
    public function test_collect_contains_every_data_set_of_the_subject(): void
    {
        $customer = $this->buildSubject();

        $data = app(PersonalDataExporter::class)->collect($customer, $customer->email);

        foreach (['customer', 'vehicles', 'leads', 'form_submissions', 'quotes', 'appointments', 'work_orders', 'claims', 'communications',
            'attachments', 'consents', 'email_contacts', 'email_suppressions', 'ai_conversations', 'gdpr_requests'] as $section) {
            $this->assertArrayHasKey($section, $data, $section);
        }

        $this->assertSame('Zamfirescu', $data['customer']['last_name']);
        $this->assertSame('ortansa.zamfirescu@example.test', $data['customer']['email']);
        $this->assertSame('B987ZQX', $data['vehicles'][0]['plate']); // plates are stored normalised
        $this->assertSame('WVWZZZ1JZXW987654', $data['vehicles'][0]['vin']);
        $this->assertCount(1, $data['leads']);
        $this->assertCount(2, $data['form_submissions']); // linked + found by e-mail in payload
        $this->assertCount(1, $data['quotes']);
        $this->assertNotEmpty($data['quotes'][0]['items']);
        $this->assertCount(1, $data['claims']);
        $this->assertCount(1, $data['work_orders']);
        $this->assertCount(1, $data['appointments']);
        $this->assertCount(1, $data['communications']);
        $this->assertSame('talon Ortansa Zamfirescu.pdf', $data['attachments'][0]['original_name']);
        $this->assertCount(1, $data['consents']);
        $this->assertCount(1, $data['email_contacts']);
        $this->assertCount(1, $data['email_suppressions']);
        $this->assertCount(1, $data['ai_conversations']);
        $this->assertStringContainsString('Ortansa Zamfirescu', $data['ai_conversations'][0]['messages'][0]['content']);

        // Internal-only material and other people are not part of the subject's export.
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Negruzzi', $json);
        $this->assertStringNotContainsString('tel. 0744555010', $json); // work order internal_notes
        $this->assertStringNotContainsString('token_hash', $json);
        $this->assertStringNotContainsString('ip_hash', $json);
    }

    public function test_export_builds_a_private_zip_with_json_html_and_pdf(): void
    {
        $customer = $this->buildSubject();
        $request = GdprRequest::factory()->create(['email' => $customer->email, 'customer_id' => $customer->id]);
        $exporter = app(PersonalDataExporter::class);

        $meta = $exporter->export($customer, $customer->email, $this->admin, $request);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{40}$/', $meta['id']);
        $this->assertSame('private', $meta['disk']);
        $this->assertStringStartsWith('gdpr-exports/', $meta['path']);
        Storage::disk('private')->assertExists($meta['path']);
        $this->assertStringNotContainsString(public_path(), Storage::disk('private')->path($meta['path']));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('private')->path($meta['path'])));
        $json = $zip->getFromName('date-personale.json');
        $html = $zip->getFromName('date-personale.html');
        $pdf = $zip->getFromName('date-personale.pdf');
        $zip->close();

        $decoded = json_decode((string) $json, true);
        $this->assertSame('Zamfirescu', $decoded['customer']['last_name']);
        $this->assertStringContainsString('Date personale – raport de acces', (string) $html);
        $this->assertStringContainsString('Zamfirescu', (string) $html);
        $this->assertStringContainsString('Vehicule', (string) $html);
        $this->assertStringNotContainsString('system.gdpr.', (string) $html);
        $this->assertTrue($meta['has_pdf']);
        $this->assertStringStartsWith('%PDF', (string) $pdf);

        $this->assertSame($meta['id'], $exporter->find($meta['id'])['id']);
        $this->assertCount(1, $exporter->forRequest($request));
        $this->assertNull($exporter->find('../../etc/passwd'));
        $this->assertNull($exporter->find(str_repeat('a', 40)));
        $this->assertTrue(AuditLog::query()->where('action', 'gdpr.export_created')->exists());
    }

    public function test_download_requires_gdpr_process_and_is_audited(): void
    {
        $customer = $this->buildSubject();
        $meta = app(PersonalDataExporter::class)->export($customer, $customer->email, $this->admin);
        $url = route('gdpr.exports.download', ['export' => $meta['id']]);

        $this->get($url)->assertStatus(403);
        $this->actingAs($this->limited)->get($url)->assertForbidden();
        $this->actingAs($this->userWithRole('service-manager'))->get($url)->assertForbidden(); // gdpr.view only
        $this->actingAs($this->userWithRole('admin', ['is_active' => false]))->get($url)->assertForbidden();

        $response = $this->actingAs($this->admin)->get($url);
        $response->assertOk();
        $response->assertHeader('content-type', 'application/zip');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('cache-control'));
        $this->assertTrue(AuditLog::query()->where('action', 'gdpr.export_downloaded')->where('user_id', $this->admin->id)->exists());

        $this->actingAs($this->admin)->get(route('gdpr.exports.download', ['export' => str_repeat('b', 40)]))->assertNotFound();
    }

    public function test_expired_exports_are_not_served_and_are_purged(): void
    {
        $customer = $this->buildSubject();
        $exporter = app(PersonalDataExporter::class);
        $old = $exporter->export($customer, null, $this->admin);
        $fresh = $exporter->export($customer, null, $this->admin);
        $disk = Storage::disk('private');

        // Age the first archive past its retention (its expiry is stored in the meta.json sidecar).
        $metaPath = dirname($old['path']).'/meta.json';
        $meta = json_decode((string) $disk->get($metaPath), true);
        $meta['expires_at'] = now()->subMinute()->toIso8601String();
        $disk->put($metaPath, (string) json_encode($meta));

        $this->assertNull($exporter->find($old['id']));
        $this->assertNotNull($exporter->find($fresh['id']));

        $this->assertSame(1, $exporter->purgeExpired(dryRun: true));
        $disk->assertExists($old['path']);

        $this->assertSame(1, $exporter->purgeExpired());
        $disk->assertMissing($old['path']);
        $disk->assertExists($fresh['path']);
        $this->actingAs($this->admin)->get(route('gdpr.exports.download', ['export' => $old['id']]))->assertNotFound();

        $this->artisan('gdpr:purge-exports', ['--all' => true])->assertSuccessful();
        $disk->assertMissing($fresh['path']);
    }

    public function test_exports_expire_after_the_retention_period(): void
    {
        $customer = $this->buildSubject();
        $exporter = app(PersonalDataExporter::class);
        $meta = $exporter->export($customer, null, $this->admin);

        $this->travel(PersonalDataExporter::RETENTION_DAYS - 1)->days();
        $this->assertNotNull($exporter->find($meta['id']));

        $this->travel(2)->days();
        $this->assertNull($exporter->find($meta['id']));
    }

    public function test_export_by_email_only_works_without_a_customer_record(): void
    {
        $this->buildSubject();
        \App\Models\FormSubmission::factory()->create(['lead_id' => null, 'customer_id' => null, 'payload' => ['email' => 'altcineva@example.test', 'mesaj' => 'Salut']]);

        $data = app(PersonalDataExporter::class)->collect(null, 'altcineva@example.test');

        $this->assertNull($data['customer']);
        $this->assertCount(1, $data['form_submissions']);
        $this->assertSame([], $data['leads']);
        $this->assertStringNotContainsString('Zamfirescu', json_encode($data));
    }
}
