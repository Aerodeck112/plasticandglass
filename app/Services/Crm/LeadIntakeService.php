<?php

namespace App\Services\Crm;

use App\Enums\AppointmentStatus;
use App\Enums\CommunicationChannel;
use App\Enums\CommunicationDirection;
use App\Enums\ConsentBasis;
use App\Enums\ConsentType;
use App\Enums\CustomerType;
use App\Enums\EmailContactStatus;
use App\Enums\FormSubmissionStatus;
use App\Enums\LeadType;
use App\Enums\PreferredContact;
use App\Enums\Priority;
use App\Enums\UploadedVia;
use App\Events\LeadCreated;
use App\Mail\Forms\LeadConfirmationMail;
use App\Mail\Forms\NewLeadNotificationMail;
use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\Communication;
use App\Models\ConsentLog;
use App\Models\Customer;
use App\Models\EmailContact;
use App\Models\FormSubmission;
use App\Models\Lead;
use App\Models\PortalToken;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Forms\DuplicateGuard;
use App\Services\Forms\FormSchema;
use App\Services\Forms\FormValidator;
use App\Services\Forms\Normalizer;
use App\Services\Forms\Uploads\TempUpload;
use App\Services\Forms\Uploads\TempUploadStore;
use App\Services\Gdpr\ConsentRecorder;
use App\Services\System\NotificationRouter;
use App\Support\Tokens;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns a validated public form submission into CRM records, in one database transaction:
 *
 *   FormSubmission (PG-C-…) → Customer (matched or created) → Vehicle → Lead (PG-L-…) → Attachments (private disk)
 *   → [Appointment `requested`] → ConsentLogs → [EmailContact on marketing consent]
 *
 * and, after the commit: LeadCreated event, queued confirmation e-mail to the customer and notification to staff.
 *
 * Matching rules (documented in docs/internal/FORMS_REBUILD.md):
 *  - a customer is matched by e-mail first, then by phone. Existing customer data is NEVER overwritten by a public
 *    form: empty fields may be completed only for an e-mail match, every difference becomes a Communication note;
 *  - a phone-only match never gets a portal link in the confirmation e-mail and never has its e-mail changed
 *    (otherwise anybody who knows a phone number could take over that customer's portal);
 *  - a vehicle is matched for that customer by VIN, then by plate.
 */
class LeadIntakeService
{
    public function __construct(
        protected DuplicateGuard $duplicates,
        protected TempUploadStore $uploads,
    ) {}

    /**
     * @param  array<string, mixed>  $data  cleaned + validated values keyed by field name
     * @param  Collection<int, TempUpload>  $files
     * @param  array{ip?: ?string, user_agent?: ?string, utm?: array<string, string>, referrer?: ?string, landing_page?: ?string, spam_score?: int, spam_reasons?: array<int, string>, service_slug?: ?string, page?: ?string}  $context
     */
    public function handle(FormSchema $schema, array $data, Collection $files, array $context = []): LeadIntakeResult
    {
        $copied = [];

        try {
            $result = DB::transaction(function () use ($schema, $data, $files, $context, &$copied): LeadIntakeResult {
                $submission = $this->createSubmission($schema, $data, $context, FormSubmissionStatus::New);
                $mapped = $this->map($schema, $data);

                [$customer, $created, $matchedBy, $differences] = $this->resolveCustomer($mapped);
                $vehicle = $this->resolveVehicle($customer, $mapped);
                $service = $this->resolveService($schema, $data, $context['service_slug'] ?? null);
                $type = $this->leadType($schema, $data);

                $lead = Lead::query()->create([
                    'customer_id' => $customer->getKey(),
                    'vehicle_id' => $vehicle?->getKey(),
                    'service_id' => $service?->getKey(),
                    'type' => $type,
                    'title' => $this->title($type, $mapped, $vehicle),
                    'description' => $this->describe($schema, $data, $context),
                    'source' => 'website_form',
                    'source_detail' => $schema->key,
                    'utm_source' => $context['utm']['utm_source'] ?? null,
                    'utm_medium' => $context['utm']['utm_medium'] ?? null,
                    'utm_campaign' => $context['utm']['utm_campaign'] ?? null,
                    'utm_term' => $context['utm']['utm_term'] ?? null,
                    'utm_content' => $context['utm']['utm_content'] ?? null,
                    'referrer' => $submission->referrer,
                    'landing_page' => $submission->landing_page,
                    'priority' => $mapped['urgent'] ? Priority::Urgent : Priority::Normal,
                    'via_insurance' => $mapped['via_insurance'],
                    'contact_name' => $mapped['full_name'],
                    'contact_email' => $mapped['email'],
                    'contact_phone' => $mapped['phone'],
                ]);

                foreach ($files as $file) {
                    $copied[] = $this->attach($lead, $schema, $file);
                }

                $appointment = $schema->setting('creates_appointment') ? $this->createAppointment($lead, $mapped, $service) : null;

                if ($differences !== []) {
                    $this->noteDifferences($lead, $customer, $matchedBy, $differences);
                }

                $duplicateOf = $this->duplicates
                    ->similarLeads($mapped['plate'], $mapped['vin'], $mapped['email'], $lead->getKey())
                    ->pluck('reference')->all();

                if ($duplicateOf !== []) {
                    $lead->crmNotes()->create([
                        'body' => __('forms.intake.possible_duplicate', ['references' => implode(', ', $duplicateOf), 'days' => $this->duplicates->windowDays()]),
                        'is_pinned' => true,
                    ]);
                }

                $this->recordConsents($schema, $submission, $customer, $mapped);

                $payload = $submission->payload;
                $payload['_meta'] = array_merge($payload['_meta'] ?? [], array_filter([
                    'files' => $files->count(),
                    'customer_match' => $created ? 'created' : $matchedBy,
                    'possible_duplicate_of' => $duplicateOf ?: null,
                    'appointment_id' => $appointment?->getKey(),
                ]));

                $submission->forceFill([
                    'lead_id' => $lead->getKey(),
                    'customer_id' => $customer->getKey(),
                    'status' => FormSubmissionStatus::Processed,
                    'payload' => $payload,
                ])->save();

                audit('lead.created_from_form', $lead, ['form' => $schema->key, 'submission' => $submission->reference]);

                return new LeadIntakeResult($submission, $lead, $customer, false, $duplicateOf, $appointment, $created);
            });
        } catch (Throwable $e) {
            foreach ($copied as $path) {
                Storage::disk('private')->delete($path);
            }

            throw $e;
        }

        // Temp files are only removed once the attachments are safely committed.
        $files->each(fn (TempUpload $file) => $this->uploads->remove($file));

        $this->afterCommit($schema, $result, $data);

        return $result;
    }

    /**
     * Stores a submission that will not become a lead: spam (same success page for the sender) or a request refused
     * by the duplicate-plate rule (status archived, linked to the existing lead so staff can see the attempt).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    public function storeWithoutLead(FormSchema $schema, array $data, array $context, FormSubmissionStatus $status, ?string $note = null, ?Lead $relatedLead = null): FormSubmission
    {
        $submission = $this->createSubmission($schema, $data, $context, $status, $note);

        if ($relatedLead) {
            $submission->forceFill(['lead_id' => $relatedLead->getKey(), 'customer_id' => $relatedLead->customer_id])->save();

            $relatedLead->crmNotes()->create(['body' => $note.' ('.$submission->reference.')']);
        }

        return $submission;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function createSubmission(FormSchema $schema, array $data, array $context, FormSubmissionStatus $status, ?string $note = null): FormSubmission
    {
        $consentField = collect($schema->valueFields())->firstWhere('type', 'consent');
        $marketingField = collect($schema->valueFields())->firstWhere('type', 'marketing');
        $payload = $data;

        $payload['_meta'] = array_filter([
            'form_name' => $schema->name,
            'page' => $context['page'] ?? null,
            'service_slug' => $context['service_slug'] ?? null,
            'spam_reasons' => ($context['spam_reasons'] ?? []) ?: null,
            'note' => $note,
        ]);

        return FormSubmission::query()->create([
            'form_definition_id' => $schema->definition?->getKey(),
            'form_key' => $schema->key,
            'payload' => $payload,
            'status' => $status,
            'ip_hash' => Tokens::fingerprint($context['ip'] ?? null),
            'user_agent' => filled($context['user_agent'] ?? null) ? Str::limit((string) $context['user_agent'], 497, '...') : null,
            'utm' => ($context['utm'] ?? []) ?: null,
            'referrer' => filled($context['referrer'] ?? null) ? Str::limit((string) $context['referrer'], 497, '...') : null,
            'landing_page' => filled($context['landing_page'] ?? null) ? Str::limit((string) $context['landing_page'], 497, '...') : null,
            'consent_processing_at' => $consentField && ($data[$consentField['name']] ?? false) ? now() : null,
            'consent_marketing' => (bool) ($marketingField ? ($data[$marketingField['name']] ?? false) : false),
            'spam_score' => min(65535, (int) ($context['spam_score'] ?? 0)),
        ]);
    }

    /**
     * Semantic view of the submitted data (fields are addressed through their `map` role, so administrators may
     * rename or reorder fields without breaking the intake).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function map(FormSchema $schema, array $data): array
    {
        $value = function (string $role) use ($schema, $data): mixed {
            $field = $schema->fieldFor($role);

            return $field ? ($data[$field['name']] ?? null) : null;
        };
        $option = function (string $role, string $key) use ($schema, $data): mixed {
            $field = $schema->fieldFor($role);

            return $field ? ($schema->option($field['name'], $data[$field['name']] ?? null)[$key] ?? null) : null;
        };

        $first = Normalizer::text($value('first_name'));
        $last = Normalizer::text($value('last_name'));
        $single = Normalizer::text($value('name'));

        if ($single !== null && $first === null && $last === null) {
            $first = $single; // one free-text name field: order (nume/prenume) is unknown, so it is not split
        }

        $phone = Normalizer::phone((string) $value('phone'));
        $plate = Normalizer::plate($value('plate'));
        $vin = Normalizer::vin($value('vin'));
        $insuranceType = $value('insurance_type');

        return [
            'first_name' => $first,
            'last_name' => $last,
            'full_name' => trim(implode(' ', array_filter([$first, $last]))) ?: null,
            'email' => filled($value('email')) ? mb_strtolower((string) $value('email')) : null,
            'phone' => $phone,
            'company_name' => Normalizer::text($value('company_name')),
            'cui' => Normalizer::cui($value('cui')),
            'preferred_contact' => PreferredContact::tryFrom((string) $option('preferred_contact', 'contact')),
            'contact_time' => Normalizer::text($value('contact_time')),
            'plate' => Normalizer::isPlausiblePlate($plate) ? $plate : null,
            'vin' => Normalizer::isValidVin($vin) ? $vin : null,
            'make' => Normalizer::text($value('make')),
            'model' => Normalizer::text($value('model')),
            'year' => is_numeric($value('year')) ? (int) $value('year') : null,
            'urgent' => $value('urgent') === 'Da',
            'via_insurance' => $value('via_insurance') === 'Da' || $value('claim_open') === 'Da' || in_array($insuranceType, ['RCA', 'CASCO'], true),
            'preferred_date' => $value('preferred_date'),
        ];
    }

    /**
     * @param  array<string, mixed>  $mapped
     * @return array{0: Customer, 1: bool, 2: ?string, 3: array<string, array{0: mixed, 1: mixed}>}
     */
    protected function resolveCustomer(array $mapped): array
    {
        $matchedBy = null;
        $customer = null;

        if ($mapped['email']) {
            $customer = Customer::query()->whereNull('anonymized_at')->where('email', $mapped['email'])->orderBy('id')->first();
            $matchedBy = $customer ? 'email' : null;
        }

        if (! $customer && $mapped['phone']) {
            $variants = Normalizer::phoneVariants($mapped['phone']);
            $customer = Customer::query()->whereNull('anonymized_at')
                ->where(fn (Builder $q) => $q->whereIn('phone', $variants)->orWhereIn('phone_alt', $variants))
                ->orderBy('id')->first();
            $matchedBy = $customer ? 'phone' : null;
        }

        if (! $customer) {
            $customer = Customer::query()->create([
                'type' => $mapped['company_name'] ? CustomerType::Company : CustomerType::Person,
                'first_name' => $mapped['first_name'],
                'last_name' => $mapped['last_name'],
                'company_name' => $mapped['company_name'],
                'cui' => $mapped['cui'],
                'email' => $mapped['email'],
                'phone' => $mapped['phone'],
                'preferred_contact' => $mapped['preferred_contact'],
                'source' => 'website_form',
            ]);

            return [$customer, true, null, []];
        }

        $differences = [];
        $fill = [];
        $normalise = fn (mixed $v): string => mb_strtolower(trim((string) $v));

        foreach (['first_name', 'last_name', 'company_name', 'cui', 'email', 'phone'] as $attribute) {
            $submitted = $mapped[$attribute];

            if (blank($submitted)) {
                continue;
            }

            $current = $customer->getAttribute($attribute);
            $same = $attribute === 'phone'
                ? in_array((string) $current, Normalizer::phoneVariants($submitted), true) || in_array((string) $customer->phone_alt, Normalizer::phoneVariants($submitted), true)
                : $normalise($current) === $normalise($submitted);

            if ($same) {
                continue;
            }

            // Completing an EMPTY field is allowed for an e-mail match only; the e-mail itself is never set from a form.
            if (blank($current) && $matchedBy === 'email' && $attribute !== 'email') {
                $fill[$attribute] = $submitted;

                continue;
            }

            $differences[$attribute] = [$current, $submitted];
        }

        if ($fill !== []) {
            $customer->fill($fill)->save();
        }

        return [$customer, false, $matchedBy, $differences];
    }

    /**
     * @param  array<string, mixed>  $mapped
     */
    protected function resolveVehicle(Customer $customer, array $mapped): ?Vehicle
    {
        if (! $mapped['plate'] && ! $mapped['vin'] && ! $mapped['make'] && ! $mapped['model']) {
            return null;
        }

        $vehicle = null;

        if ($mapped['vin']) {
            $vehicle = $customer->vehicles()->where('vin', $mapped['vin'])->first();
        }

        if (! $vehicle && $mapped['plate']) {
            $vehicle = $customer->vehicles()->where('plate', $mapped['plate'])->first();
        }

        if (! $vehicle) {
            return $customer->vehicles()->create([
                'make' => $mapped['make'],
                'model' => $mapped['model'],
                'year' => $mapped['year'],
                'plate' => $mapped['plate'],
                'vin' => $mapped['vin'],
            ]);
        }

        // Complete missing details only; existing vehicle data is kept as it is.
        $fill = [];

        foreach (['make', 'model', 'year', 'plate', 'vin'] as $attribute) {
            if (blank($vehicle->getAttribute($attribute)) && filled($mapped[$attribute])) {
                $fill[$attribute] = $mapped[$attribute];
            }
        }

        if ($fill !== []) {
            $vehicle->fill($fill)->save();
        }

        return $vehicle;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function resolveService(FormSchema $schema, array $data, ?string $contextSlug = null): ?Service
    {
        $candidates = [];

        foreach (['service', 'services'] as $role) {
            $field = $schema->fieldFor($role);

            if (! $field) {
                continue;
            }

            foreach ((array) ($data[$field['name']] ?? []) as $value) {
                $option = $schema->option($field['name'], $value);
                $candidates = array_merge($candidates, array_map('strval', (array) ($option['service'] ?? [])));

                if ($candidates !== []) {
                    break 2; // the first selected service that maps to a Service wins
                }
            }
        }

        if ($candidates === [] && is_string($contextSlug) && preg_match('/^[a-z0-9-]{1,120}$/', $contextSlug)) {
            $candidates = [$contextSlug];
        }

        if ($candidates === []) {
            return null;
        }

        $services = Service::query()->whereIn('slug', $candidates)->get()->keyBy('slug');

        foreach ($candidates as $slug) {
            if ($services->has($slug)) {
                return $services->get($slug);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function leadType(FormSchema $schema, array $data): LeadType
    {
        $reason = $schema->fieldFor('reason');
        $fromOption = $reason ? ($schema->option($reason['name'], $data[$reason['name']] ?? null)['lead_type'] ?? null) : null;

        return LeadType::tryFrom((string) ($fromOption ?: $schema->setting('lead_type', 'other'))) ?? LeadType::Other;
    }

    /**
     * @param  array<string, mixed>  $mapped
     */
    protected function title(LeadType $type, array $mapped, ?Vehicle $vehicle): string
    {
        $parts = [__('forms.intake.title.'.$type->value)];
        $car = $vehicle ? trim(implode(' ', array_filter([$vehicle->make, $vehicle->model]))) : '';

        if ($car !== '') {
            $parts[] = $car;
        }

        if ($mapped['plate']) {
            $parts[] = $mapped['plate'];
        }

        if (count($parts) === 1 && ($mapped['company_name'] ?: $mapped['full_name'])) {
            $parts[] = $mapped['company_name'] ?: $mapped['full_name'];
        }

        return Str::limit(implode(' – ', $parts), 250, '…');
    }

    /**
     * Human-readable summary for the lead description (everything except contact data, consents and files).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    public function describe(FormSchema $schema, array $data, array $context = []): string
    {
        $lines = [];
        $skip = ['first_name', 'last_name', 'name', 'email', 'phone'];

        foreach ($schema->valueFields() as $field) {
            $value = $data[$field['name']] ?? null;

            if (in_array($field['type'], ['consent', 'marketing'], true) || in_array($field['map'] ?? null, $skip, true) || blank($value)) {
                continue;
            }

            if ($field['type'] === 'date') {
                try {
                    $value = Carbon::createFromFormat('Y-m-d', (string) $value)->format('d.m.Y');
                } catch (Throwable) {
                    // keep the raw value
                }
            }

            if (in_array($field['type'], ['select', 'radio', 'chips'], true)) {
                $value = implode(', ', array_map(fn ($v) => $schema->option($field['name'], $v)['label'] ?? (string) $v, (array) $value));
            }

            $lines[] = FormValidator::plainLabel($field).': '.(is_array($value) ? implode(', ', $value) : $value);
        }

        if (filled($context['page'] ?? null)) {
            $lines[] = __('forms.intake.sent_from').': '.$context['page'];
        }

        return implode("\n", $lines);
    }

    protected function attach(Lead $lead, FormSchema $schema, TempUpload $file): string
    {
        $disk = Storage::disk('private');
        $extension = pathinfo($file->path, PATHINFO_EXTENSION);
        $target = trim((string) config('platform.paths.attachments', 'attachments'), '/').'/'.$lead->getMorphClass().'/'.$lead->getKey().'/'.bin2hex(random_bytes(16)).'.'.$extension;

        if (! $disk->copy($file->path, $target)) {
            throw new \RuntimeException('Could not store the uploaded file.');
        }

        Attachment::query()->create([
            'attachable_type' => $lead->getMorphClass(),
            'attachable_id' => $lead->getKey(),
            'disk' => 'private',
            'path' => $target,
            'original_name' => $file->name,
            'mime' => $file->mime,
            'size' => $file->size,
            'sha256' => $file->sha256,
            'category' => (string) ($schema->field($file->field)['category'] ?? 'other'),
            'uploaded_via' => UploadedVia::Form,
        ]);

        return $target;
    }

    /**
     * @param  array<string, mixed>  $mapped
     */
    protected function createAppointment(Lead $lead, array $mapped, ?Service $service): ?Appointment
    {
        try {
            $date = Carbon::createFromFormat('Y-m-d', (string) $mapped['preferred_date'])->startOfDay();
        } catch (Throwable) {
            return null;
        }

        // The time window is a preference, not a slot: the hour only orders the request in the calendar.
        $hour = match (true) {
            str_contains((string) $mapped['contact_time'], '12–16') => 12,
            str_contains((string) $mapped['contact_time'], '16–19') => 16,
            default => 8,
        };

        return Appointment::query()->create([
            'customer_id' => $lead->customer_id,
            'vehicle_id' => $lead->vehicle_id,
            'lead_id' => $lead->getKey(),
            'service_id' => $service?->getKey(),
            'title' => Str::limit(__('forms.intake.appointment_title', ['name' => $mapped['full_name'] ?: $lead->reference]), 250, '…'),
            'description' => __('forms.intake.appointment_description', ['window' => $mapped['contact_time'] ?: '–', 'reference' => $lead->reference]),
            'starts_at' => $date->copy()->setTime($hour, 0),
            'status' => AppointmentStatus::Requested,
        ]);
    }

    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $differences
     */
    protected function noteDifferences(Lead $lead, Customer $customer, ?string $matchedBy, array $differences): void
    {
        $lines = [__('forms.intake.mismatch_intro', ['by' => __('forms.intake.matched_by.'.($matchedBy ?: 'email'))])];

        foreach ($differences as $attribute => [$current, $submitted]) {
            $lines[] = '• '.__('forms.intake.attributes.'.$attribute).': '.(filled($current) ? $current : '—').' → '.$submitted;
        }

        if ($matchedBy === 'phone') {
            $lines[] = __('forms.intake.mismatch_phone_only');
        }

        Communication::query()->create([
            'related_type' => $lead->getMorphClass(),
            'related_id' => $lead->getKey(),
            'customer_id' => $customer->getKey(),
            'channel' => CommunicationChannel::System,
            'direction' => CommunicationDirection::In,
            'subject' => __('forms.intake.mismatch_subject'),
            'body' => implode("\n", $lines),
            'occurred_at' => now(),
            'meta' => ['kind' => 'form_contact_mismatch', 'matched_by' => $matchedBy, 'fields' => array_keys($differences)],
        ]);
    }

    /**
     * The processing notice is always recorded on its own; marketing is a separate, optional, unticked checkbox.
     *
     * @param  array<string, mixed>  $mapped
     */
    protected function recordConsents(FormSchema $schema, FormSubmission $submission, Customer $customer, array $mapped): void
    {
        $source = 'form:'.$schema->key;
        $record = function (ConsentType $type, bool $granted) use ($customer, $mapped, $source, $submission): void {
            if (class_exists(ConsentRecorder::class)) {
                app(ConsentRecorder::class)->record($type, $granted, $customer, $mapped['email'], $source);

                return;
            }

            ConsentLog::query()->create([
                'subject_type' => $customer->getMorphClass(),
                'subject_id' => $customer->getKey(),
                'email' => $mapped['email'],
                'type' => $type,
                'granted' => $granted,
                'policy_version' => settings('gdpr.policy_version'),
                'ip_hash' => $submission->ip_hash,
                'user_agent' => $submission->user_agent,
                'source' => $source,
            ]);
        };

        if ($submission->consent_processing_at) {
            $record(ConsentType::ProcessingNotice, true);
        }

        if (! collect($schema->valueFields())->contains('type', 'marketing')) {
            return;
        }

        $record(ConsentType::Marketing, (bool) $submission->consent_marketing);

        if (! $submission->consent_marketing || ! $mapped['email']) {
            return;
        }

        $contact = EmailContact::query()->firstOrNew(['email' => $mapped['email']]);
        $contact->forceFill([
            'name' => $contact->name ?: $mapped['full_name'],
            'company' => $contact->company ?: $mapped['company_name'],
            'customer_id' => $contact->customer_id ?: $customer->getKey(),
            'status' => EmailContactStatus::Subscribed,
            'consent_basis' => ConsentBasis::Consent,
            'consent_at' => now(),
            'consent_source' => $source,
            'unsubscribed_at' => null,
        ])->save();

        // Consent is the customer's own explicit choice – the only customer field a public form may switch on.
        if (mb_strtolower((string) $customer->email) === $mapped['email'] && ! $customer->marketing_consent) {
            $customer->forceFill(['marketing_consent' => true, 'marketing_consent_at' => now()])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function afterCommit(FormSchema $schema, LeadIntakeResult $result, array $data): void
    {
        $lead = $result->lead;

        if (! $lead) {
            return;
        }

        try {
            if (class_exists(LeadCreated::class)) {
                // emailStaff: false – the richer staff e-mail (form name, duplicate warning) is queued below.
                event(new LeadCreated($lead, false));
            }
        } catch (Throwable $e) {
            report($e); // a failing listener must never lose the customer's request
        }

        try {
            if (filled($lead->contact_email)) {
                // A portal link is only e-mailed to the address already stored on the customer record.
                $portalUrl = null;

                if ($result->customer && mb_strtolower((string) $result->customer->email) === mb_strtolower((string) $lead->contact_email)) {
                    [, $plain] = PortalToken::issue($result->customer, 'portal_access', null, $lead);
                    $portalUrl = route('portal.access', ['token' => $plain]);
                }

                Mail::mailer('transactional')->to($lead->contact_email)->queue(
                    new LeadConfirmationMail($lead, $result->submission->reference, $schema->name, $this->summary($schema, $data), $portalUrl),
                );
            }

            foreach ($this->staffRecipients() as $email) {
                Mail::mailer('transactional')->to($email)->queue(new NewLeadNotificationMail($lead, $result->submission->reference, $schema->name, $result->duplicateOf));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Summary shown in the confirmation e-mail: what was requested, never contact data, VIN, documents or free text.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array{label: string, value: string}>
     */
    public function summary(FormSchema $schema, array $data): array
    {
        $rows = [];

        foreach ($schema->valueFields() as $field) {
            $value = $data[$field['name']] ?? null;
            $isChoice = in_array($field['type'], ['select', 'radio', 'chips'], true);
            $safe = $isChoice || $field['type'] === 'date' || in_array($field['map'] ?? null, ['make', 'model'], true);

            if (! $safe || blank($value)) {
                continue;
            }

            if ($field['type'] === 'date') {
                try {
                    $value = Carbon::createFromFormat('Y-m-d', (string) $value)->format('d.m.Y');
                } catch (Throwable) {
                    continue;
                }
            } elseif ($isChoice) {
                $value = implode(', ', array_map(fn ($v) => $schema->option($field['name'], $v)['label'] ?? (string) $v, (array) $value));
            }

            $rows[] = ['label' => FormValidator::plainLabel($field), 'value' => (string) $value];
        }

        return $rows;
    }

    /**
     * @return array<int, string>
     */
    public function staffRecipients(): array
    {
        if (class_exists(NotificationRouter::class)) {
            $router = app(NotificationRouter::class);
            $emails = $router->recipientsFor('lead.created')->pluck('email')->merge($router->extraEmailsFor('lead.created'));
        } else {
            $emails = User::query()->active()->permission('leads.view')->pluck('email');
        }

        foreach (preg_split('/[\s,;]+/', (string) settings('mail.notifications_to', '')) ?: [] as $extra) {
            $emails->push($extra);
        }

        return $emails
            ->map(fn ($email) => mb_strtolower(trim((string) $email)))
            ->filter(fn (string $email) => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()->values()->all();
    }
}
