<?php

namespace App\Services\Gdpr;

use App\Models\Customer;
use App\Models\GdprRequest;
use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * GDPR access / portability export (art. 15 & 20): everything stored about a customer and/or an e-mail address.
 *
 * Produces `gdpr-exports/<id>/export.zip` on the PRIVATE disk containing:
 *   - date-personale.json  (machine readable, complete)
 *   - date-personale.html  (human readable)
 *   - date-personale.pdf   (same report, when dompdf can render it)
 * plus `meta.json` next to it (who / when / expiry – no personal data besides ids).
 *
 * Attachments are listed (name, type, size, date) but their files are not copied into the archive.
 * Internal-only material is excluded on purpose: staff notes, internal work-order notes, audit log, tokens.
 * Archives are downloaded through an authorised, audited controller and deleted after RETENTION_DAYS.
 */
class PersonalDataExporter
{
    public const DIRECTORY = 'gdpr-exports';

    public const RETENTION_DAYS = 7;

    public const DISK = 'private';

    public function __construct(protected PersonalDataLocator $locator) {}

    /**
     * Structured personal data (also the content of date-personale.json).
     *
     * @return array<string, mixed>
     */
    public function collect(?Customer $customer, ?string $email = null): array
    {
        if (! $customer && blank($email)) {
            throw new RuntimeException('A customer or an e-mail address is required.');
        }

        $data = $this->locator->locate($customer, $email);

        return [
            'generated_at' => now()->toIso8601String(),
            'controller' => array_filter([
                'name' => settings('company.legal_name') ?: settings('company.name'),
                'contact' => settings('gdpr.dpo_email') ?: settings('company.email'),
            ]),
            'subject' => [
                'customer_id' => $customer?->getKey(),
                'emails' => $data['emails'],
            ],
            'customer' => $customer ? $this->only($customer, [
                'id', 'type', 'first_name', 'last_name', 'company_name', 'cui', 'reg_com', 'email', 'phone', 'phone_alt',
                'address', 'city', 'county', 'postal_code', 'preferred_contact', 'marketing_consent', 'marketing_consent_at',
                'source', 'created_at', 'updated_at',
            ]) : null,
            'vehicles' => $data['vehicles']->map(fn ($v) => $this->only($v, ['id', 'make', 'model', 'year', 'plate', 'vin', 'color', 'fuel', 'engine', 'mileage', 'created_at']))->all(),
            'leads' => $data['leads']->map(fn ($l) => $this->only($l, [
                'reference', 'type', 'title', 'description', 'source', 'utm_source', 'utm_medium', 'utm_campaign', 'referrer', 'landing_page',
                'via_insurance', 'contact_name', 'contact_email', 'contact_phone', 'created_at', 'closed_at',
            ]))->all(),
            'form_submissions' => $data['form_submissions']->map(fn ($s) => $this->only($s, [
                'reference', 'form_key', 'payload', 'status', 'utm', 'referrer', 'landing_page', 'consent_processing_at', 'consent_marketing', 'created_at',
            ]))->all(),
            'quotes' => $data['quotes']->map(fn ($q) => $this->only($q, [
                'number', 'status', 'version', 'title', 'intro', 'terms', 'valid_until', 'currency', 'subtotal', 'discount_total', 'vat_rate', 'vat_total', 'total',
                'sent_at', 'viewed_at', 'accepted_at', 'accepted_name', 'accepted_ip', 'rejected_at', 'reject_reason', 'created_at',
            ]) + ['items' => $q->items->map(fn ($i) => $this->only($i, ['type', 'description', 'quantity', 'unit', 'unit_price', 'discount_percent', 'vat_rate', 'line_total']))->all()])->all(),
            'appointments' => $data['appointments']->map(fn ($a) => $this->only($a, ['title', 'description', 'starts_at', 'ends_at', 'status', 'created_at']))->all(),
            'work_orders' => $data['work_orders']->map(fn ($w) => $this->only($w, [
                'number', 'title', 'status', 'started_at', 'estimated_completion_at', 'completed_at', 'delivered_at', 'mileage_in', 'total_cost', 'customer_visible_notes', 'created_at',
            ]) + ['items' => $w->items->map(fn ($i) => $this->only($i, ['type', 'description', 'quantity', 'unit', 'unit_price', 'is_done']))->all()])->all(),
            'claims' => $data['claims']->map(fn ($c) => $this->only($c, [
                'number', 'insurance_type', 'insurer_name', 'insurer_claim_number', 'policy_number', 'event_date', 'event_description',
                'guilty_party_details', 'status', 'estimated_value', 'approved_value', 'created_at',
            ]))->all(),
            'communications' => $data['communications']->map(fn ($c) => $this->only($c, ['channel', 'direction', 'subject', 'body', 'occurred_at', 'created_at']))->all(),
            'attachments' => $data['attachments']->filter(fn ($a) => $a->deleted_at === null)->map(fn ($a) => $this->only($a, ['original_name', 'mime', 'size', 'category', 'uploaded_via', 'created_at']))->values()->all(),
            'consents' => $data['consents']->map(fn ($c) => $this->only($c, ['type', 'granted', 'policy_version', 'email', 'source', 'created_at']))->all(),
            'email_contacts' => $data['email_contacts']->map(fn ($c) => $this->only($c, [
                'email', 'name', 'company', 'status', 'consent_basis', 'consent_at', 'consent_source', 'unsubscribed_at', 'created_at',
            ]) + ['lists' => $c->lists->pluck('name')->all()])->all(),
            'email_suppressions' => $data['email_suppressions']->map(fn ($s) => $this->only($s, ['email', 'reason', 'source', 'created_at']))->all(),
            'ai_conversations' => $data['ai_conversations']->map(fn ($c) => $this->only($c, ['channel', 'status', 'visitor_name', 'visitor_email', 'visitor_phone', 'created_at']) + [
                'messages' => $c->messages->filter(fn ($m) => in_array($m->role?->value, ['user', 'assistant'], true))
                    ->map(fn ($m) => $this->only($m, ['role', 'content', 'created_at']))->values()->all(),
            ])->all(),
            'gdpr_requests' => $data['gdpr_requests']->map(fn ($r) => $this->only($r, ['reference', 'type', 'requester_name', 'email', 'details', 'status', 'verified_at', 'completed_at', 'created_at']))->all(),
        ];
    }

    /**
     * Build the archive. Returns its metadata (see meta.json), including `id` and `path`.
     *
     * @return array{id: string, path: string, disk: string, filename: string, customer_id: ?int, request_id: ?int, created_by: ?int, created_at: string, expires_at: string, size: int, has_pdf: bool}
     */
    public function export(?Customer $customer, ?string $email = null, ?User $actor = null, ?GdprRequest $request = null): array
    {
        $payload = $this->collect($customer, $email);

        $json = (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $html = view('filament.system.gdpr.export-report', ['data' => $payload, 'sections' => $this->sections($payload)])->render();
        $pdf = $this->renderPdf($html);

        $id = bin2hex(random_bytes(20));
        $disk = Storage::disk(self::DISK);
        $directory = self::DIRECTORY.'/'.$id;
        $disk->makeDirectory($directory);

        $zipPath = $disk->path($directory.'/export.zip');
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The export archive could not be created.');
        }

        $zip->addFromString('date-personale.json', $json);
        $zip->addFromString('date-personale.html', $html);

        if ($pdf !== null) {
            $zip->addFromString('date-personale.pdf', $pdf);
        }

        $zip->close();

        $meta = [
            'id' => $id,
            'path' => $directory.'/export.zip',
            'disk' => self::DISK,
            'filename' => 'date-personale-'.($request?->reference ?? ('client-'.($customer?->getKey() ?? 'email'))).'-'.now()->format('Ymd-His').'.zip',
            'customer_id' => $customer?->getKey(),
            'request_id' => $request?->getKey(),
            'created_by' => $actor?->getKey(),
            'created_at' => now()->toIso8601String(),
            'expires_at' => now()->addDays(self::RETENTION_DAYS)->toIso8601String(),
            'size' => (int) filesize($zipPath),
            'has_pdf' => $pdf !== null,
        ];

        $disk->put($directory.'/meta.json', (string) json_encode($meta, JSON_PRETTY_PRINT));

        audit('gdpr.export_created', $customer ?? $request, [
            'export' => $id,
            'request' => $request?->reference,
            'expires_at' => $meta['expires_at'],
        ]);

        return $meta;
    }

    /**
     * Metadata of an existing, not yet expired export (null otherwise).
     *
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        if (! preg_match('/^[a-f0-9]{40}$/', $id)) {
            return null;
        }

        $disk = Storage::disk(self::DISK);
        $raw = $disk->get(self::DIRECTORY.'/'.$id.'/meta.json');
        $meta = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($meta) || ($meta['id'] ?? null) !== $id || ! $disk->exists((string) ($meta['path'] ?? ''))) {
            return null;
        }

        if (Carbon::parse($meta['expires_at'])->isPast()) {
            return null;
        }

        return $meta;
    }

    /**
     * Not expired exports created for a GDPR request, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forRequest(GdprRequest $request): array
    {
        $found = [];

        foreach (Storage::disk(self::DISK)->directories(self::DIRECTORY) as $directory) {
            $meta = $this->find(basename($directory));

            if ($meta && (int) ($meta['request_id'] ?? 0) === (int) $request->getKey()) {
                $found[] = $meta;
            }
        }

        usort($found, fn (array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));

        return $found;
    }

    /**
     * Delete expired (or, with $all, every) export archive. Returns the number of deleted exports.
     */
    public function purgeExpired(bool $dryRun = false, bool $all = false): int
    {
        $disk = Storage::disk(self::DISK);
        $deleted = 0;

        foreach ($disk->directories(self::DIRECTORY) as $directory) {
            $raw = $disk->get($directory.'/meta.json');
            $meta = is_string($raw) ? json_decode($raw, true) : null;

            try {
                $expired = $all || ! is_array($meta) || empty($meta['expires_at']) || Carbon::parse($meta['expires_at'])->isPast();
            } catch (Throwable) {
                $expired = true;
            }

            if ($expired) {
                $deleted++;

                if (! $dryRun) {
                    $disk->deleteDirectory($directory);
                }
            }
        }

        return $deleted;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array{label: string, rows: array<int, array<string, mixed>>}>
     */
    protected function sections(array $payload): array
    {
        $sections = [];

        foreach ([
            'customer', 'vehicles', 'leads', 'form_submissions', 'quotes', 'appointments', 'work_orders', 'claims',
            'communications', 'attachments', 'consents', 'email_contacts', 'email_suppressions', 'ai_conversations', 'gdpr_requests',
        ] as $key) {
            $value = $payload[$key] ?? null;

            if ($value === null || $value === []) {
                continue;
            }

            $sections[$key] = [
                'label' => (string) __('system.gdpr.export.sections.'.$key),
                'rows' => $key === 'customer' ? [$value] : array_values($value),
            ];
        }

        return $sections;
    }

    protected function renderPdf(string $html): ?string
    {
        if (! class_exists(Dompdf::class)) {
            return null;
        }

        try {
            $options = new Options;
            $options->set('isRemoteEnabled', false);
            $options->set('isPhpEnabled', false);
            $options->set('defaultFont', 'DejaVu Sans');

            // Keep dompdf's scratch files out of vendor/ (may be read-only on shared hosting).
            $scratch = storage_path('framework/cache/dompdf');

            if (is_dir($scratch) || @mkdir($scratch, 0775, true)) {
                $options->setTempDir($scratch);
                $options->setFontCache($scratch);
            }

            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4');
            $dompdf->render();

            return $dompdf->output();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<string, mixed>
     */
    protected function only(Model $model, array $keys): array
    {
        $out = [];

        foreach ($keys as $key) {
            $value = $model->getAttribute($key);

            if ($value instanceof \BackedEnum) {
                $value = $value->value;
            } elseif ($value instanceof \DateTimeInterface) {
                $value = Carbon::instance($value)->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
            }

            $out[$key] = $value;
        }

        return $out;
    }
}
