<?php

namespace App\Services\Gdpr;

use App\Models\Customer;
use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * GDPR erasure by anonymisation (art. 17), in place.
 *
 * Kept (legal / operational retention): the rows themselves with their reference numbers, dates, statuses,
 * amounts, line items, vehicle make / model / year, lead source + UTM (statistics).
 * Removed or replaced: names, e-mail addresses, phone numbers, postal address, company identifiers, plates, VIN,
 * free text written by / about the person, form payloads, AI conversations, e-mail marketing contact,
 * portal tokens, attachment files (and their rows), audit-log values of the affected records and database
 * notifications that mention the person.
 *
 * Refuses while the customer has open work orders / claims unless forced by a `gdpr.process` holder with a reason.
 * The whole database part runs in one transaction; files are deleted only after it commits.
 */
class Anonymizer
{
    public const PLACEHOLDER = '[anonimizat]';

    public function __construct(protected PersonalDataLocator $locator) {}

    /**
     * Open work orders / claims that block anonymisation.
     *
     * @return array<int, string>
     */
    public function blockers(Customer $customer): array
    {
        return array_merge(
            $customer->workOrders()->open()->pluck('number')->map(fn ($n) => __('system.gdpr.blockers.work_order', ['number' => $n]))->all(),
            $customer->claims()->open()->pluck('number')->map(fn ($n) => __('system.gdpr.blockers.claim', ['number' => $n]))->all(),
        );
    }

    /**
     * @return array<string, int> number of affected records per data set
     */
    public function anonymize(Customer $customer, ?User $actor = null, bool $force = false, ?string $reason = null): array
    {
        if ($customer->isAnonymized()) {
            throw new AnonymizationBlockedException(__('system.gdpr.errors.already_anonymized'));
        }

        $blockers = $this->blockers($customer);

        if ($blockers !== []) {
            if (! $force) {
                throw new AnonymizationBlockedException(__('system.gdpr.errors.open_records'), $blockers);
            }

            if (! $actor || ! $actor->can('gdpr.process')) {
                throw new AnonymizationBlockedException(__('system.gdpr.errors.force_not_allowed'), $blockers);
            }

            if (blank($reason)) {
                throw new AnonymizationBlockedException(__('system.gdpr.errors.force_reason_required'), $blockers);
            }
        }

        $data = $this->locator->locate($customer);
        $needles = $this->needles($customer, $data);
        $files = $data['attachments']->map(fn ($a) => ['disk' => $a->disk ?: 'private', 'path' => $a->path])->all();

        $counts = DB::transaction(fn (): array => Auditable::withoutAuditing(fn (): array => $this->scrub($customer, $data, $needles)));

        $deletedFiles = 0;

        foreach ($files as $file) {
            try {
                if (filled($file['path']) && Storage::disk($file['disk'])->exists($file['path'])) {
                    Storage::disk($file['disk'])->delete($file['path']);
                    $deletedFiles++;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        $counts['files_deleted'] = $deletedFiles;

        // Manual audit entry (the only trace): who, when, why, how much – never the erased values.
        Audit::log('gdpr.customer_anonymized', $customer, array_filter([
            'counts' => $counts,
            'forced' => $blockers !== [] ? true : null,
            'reason' => $blockers !== [] ? $reason : null,
            'open_records' => $blockers !== [] ? count($blockers) : null,
        ], fn ($v) => $v !== null));

        return $counts;
    }

    /**
     * Strings that identify the person and must not survive anywhere in the located records.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    public function needles(Customer $customer, array $data): array
    {
        $candidates = [
            $customer->email, $customer->phone, $customer->phone_alt,
            $customer->first_name, $customer->last_name, $customer->company_name,
            trim($customer->first_name.' '.$customer->last_name), trim($customer->last_name.' '.$customer->first_name),
            $customer->address, $customer->cui, $customer->reg_com,
        ];

        foreach ($data['vehicles'] as $vehicle) {
            $candidates[] = $vehicle->plate;
            $candidates[] = $vehicle->vin;
        }

        foreach ($data['leads'] as $lead) {
            array_push($candidates, $lead->contact_name, $lead->contact_email, $lead->contact_phone);
        }

        foreach ($data['phones'] as $phone) {
            // Common spellings of the same number: digits only, national (07…) and international (+40 / 0040) forms.
            $digits = preg_replace('/\D+/', '', $phone) ?? '';
            $candidates[] = $digits;

            if (str_starts_with($digits, '40') && strlen($digits) > 9) {
                array_push($candidates, '0'.substr($digits, 2), '+'.$digits, '00'.$digits);
            } elseif (str_starts_with($digits, '0') && strlen($digits) >= 9) {
                array_push($candidates, '+4'.$digits, '4'.$digits, '004'.$digits);
            }
        }

        $needles = [];

        foreach ($candidates as $candidate) {
            $candidate = trim((string) $candidate);

            // Very short fragments would mangle unrelated words.
            if (mb_strlen($candidate) >= 3) {
                $needles[mb_strtolower($candidate)] = $candidate;
            }
        }

        // Longest first, so "Ion Popescu" is replaced before "Ion".
        usort($needles, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return array_values($needles);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $needles
     * @return array<string, int>
     */
    protected function scrub(Customer $customer, array $data, array $needles): array
    {
        $counts = [];
        $clean = fn (mixed $value): mixed => $this->redact($value, $needles);

        // --- children first -------------------------------------------------------------------

        foreach ($data['vehicles'] as $vehicle) {
            $this->write($vehicle, ['plate' => null, 'vin' => null, 'notes' => null]);
        }
        $counts['vehicles'] = $data['vehicles']->count();

        foreach ($data['leads'] as $lead) {
            $this->write($lead, [
                'title' => $clean($lead->title),
                'description' => null,
                'contact_name' => null,
                'contact_email' => null,
                'contact_phone' => null,
                'source_detail' => $clean($lead->source_detail),
                'referrer' => null,
                'lost_reason' => $clean($lead->lost_reason),
            ]);
        }
        $counts['leads'] = $data['leads']->count();

        foreach ($data['form_submissions'] as $submission) {
            $this->write($submission, [
                'payload' => json_encode(['anonymized' => true]),
                'user_agent' => null,
                'referrer' => null,
                'ip_hash' => null,
            ]);
        }
        $counts['form_submissions'] = $data['form_submissions']->count();

        foreach ($data['quotes'] as $quote) {
            $this->write($quote, [
                'title' => $clean($quote->title),
                'intro' => $clean($quote->intro),
                'terms' => $clean($quote->terms),
                'accepted_name' => $quote->accepted_name !== null ? self::PLACEHOLDER : null,
                'accepted_ip' => null,
                'reject_reason' => $clean($quote->reject_reason),
                'public_token_hash' => null,
            ]);

            foreach ($quote->items as $item) {
                $this->write($item, ['description' => $clean($item->description)]);
            }

            foreach ($quote->versions as $version) {
                $snapshot = $this->redact($version->snapshot, $needles);

                if (is_array($snapshot) && isset($snapshot['quote']) && is_array($snapshot['quote'])) {
                    foreach (['accepted_name', 'accepted_ip'] as $key) {
                        if (! empty($snapshot['quote'][$key])) {
                            $snapshot['quote'][$key] = null;
                        }
                    }
                }

                $this->write($version, ['snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE)]);
            }
        }
        $counts['quotes'] = $data['quotes']->count();

        foreach ($data['claims'] as $claim) {
            $this->write($claim, [
                'policy_number' => null,
                'event_description' => $claim->event_description !== null ? self::PLACEHOLDER : null,
                'guilty_party_details' => $claim->guilty_party_details !== null ? self::PLACEHOLDER : null,
                'notes' => $clean($claim->notes),
            ]);

            DB::table('claim_status_changes')->where('claim_id', $claim->getKey())->whereNotNull('note')
                ->orderBy('id')->get(['id', 'note'])
                ->each(fn ($row) => DB::table('claim_status_changes')->where('id', $row->id)->update(['note' => $clean($row->note)]));
        }
        $counts['claims'] = $data['claims']->count();

        foreach ($data['work_orders'] as $workOrder) {
            $this->write($workOrder, [
                'title' => $clean($workOrder->title),
                'customer_visible_notes' => $clean($workOrder->customer_visible_notes),
                'internal_notes' => $clean($workOrder->internal_notes),
            ]);

            foreach ($workOrder->items as $item) {
                $this->write($item, ['description' => $clean($item->description)]);
            }

            DB::table('work_order_status_changes')->where('work_order_id', $workOrder->getKey())->whereNotNull('note')
                ->orderBy('id')->get(['id', 'note'])
                ->each(fn ($row) => DB::table('work_order_status_changes')->where('id', $row->id)->update(['note' => $clean($row->note)]));
        }
        $counts['work_orders'] = $data['work_orders']->count();

        foreach ($data['appointments'] as $appointment) {
            $this->write($appointment, [
                'title' => $clean($appointment->title),
                'description' => $clean($appointment->description),
            ]);
        }
        $counts['appointments'] = $data['appointments']->count();

        foreach ($data['communications'] as $communication) {
            $this->write($communication, ['subject' => self::PLACEHOLDER, 'body' => null, 'meta' => null]);
        }
        $counts['communications'] = $data['communications']->count();

        foreach ($data['notes'] as $note) {
            $this->write($note, ['body' => self::PLACEHOLDER]);
        }
        $counts['notes'] = $data['notes']->count();

        foreach ($data['tasks'] as $task) {
            $this->write($task, ['title' => $clean($task->title), 'description' => $clean($task->description)]);
        }
        $counts['tasks'] = $data['tasks']->count();

        // --- records that only exist because of the person: removed ------------------------------

        $attachmentIds = $data['attachments']->modelKeys();

        if ($attachmentIds !== []) {
            DB::table('document_extractions')->whereIn('attachment_id', $attachmentIds)->delete();
            DB::table('attachments')->whereIn('id', $attachmentIds)->delete();
        }
        $counts['attachments'] = count($attachmentIds);

        $conversationIds = $data['ai_conversations']->modelKeys();

        if ($conversationIds !== []) {
            DB::table('ai_messages')->whereIn('conversation_id', $conversationIds)->delete();
            DB::table('ai_conversations')->whereIn('id', $conversationIds)->delete();
        }
        $counts['ai_conversations'] = count($conversationIds);

        $contactIds = $data['email_contacts']->modelKeys();

        if ($contactIds !== []) {
            DB::table('email_sends')->whereIn('contact_id', $contactIds)->delete();
            DB::table('email_contact_list')->whereIn('email_contact_id', $contactIds)->delete();
            DB::table('email_contacts')->whereIn('id', $contactIds)->delete();
        }
        $counts['email_contacts'] = count($contactIds);

        if ($data['emails'] !== []) {
            DB::table('email_sends')->whereIn('email', $data['emails'])->delete();
            DB::table('email_suppressions')->whereIn('email', $data['emails'])->delete();
        }

        $counts['portal_tokens'] = DB::table('portal_tokens')->where('customer_id', $customer->getKey())->delete();

        // --- proofs / registers: kept without identifiers ------------------------------------------

        foreach ($data['consents'] as $consent) {
            $this->write($consent, ['email' => null, 'user_agent' => null, 'ip_hash' => null]);
        }
        $counts['consents'] = $data['consents']->count();

        foreach ($data['gdpr_requests'] as $request) {
            $this->write($request, [
                'requester_name' => self::PLACEHOLDER,
                'email' => 'anonimizat-'.$request->getKey().'@anonimizat.invalid',
                'details' => null,
                'verify_token_hash' => null,
                'resolution_notes' => $clean($request->resolution_notes),
            ]);
        }
        $counts['gdpr_requests'] = $data['gdpr_requests']->count();

        foreach ($data['prospects'] as $prospect) {
            $this->write($prospect, [
                'customer_id' => null,
                'general_email' => in_array(mb_strtolower((string) $prospect->general_email), $data['emails'], true) ? null : $prospect->general_email,
                'phone' => in_array((string) $prospect->phone, $data['phones'], true) ? null : $prospect->phone,
                'notes' => $clean($prospect->notes),
            ]);
        }

        // --- audit trail of the affected records: keep who/when/what action, drop the values -----

        foreach ($data['audit_logs'] as $log) {
            DB::table('audit_logs')->where('id', $log->getKey())->update([
                'old_values' => null,
                'new_values' => null,
                'meta' => json_encode(['anonymized' => true]),
            ]);
        }
        $counts['audit_logs'] = $data['audit_logs']->count();

        $counts['notifications'] = $this->purgeNotifications($customer, $data);

        // --- the customer itself ------------------------------------------------------------------

        $this->write($customer, [
            'first_name' => 'Anonimizat',
            'last_name' => null,
            'company_name' => null,
            'cui' => null,
            'reg_com' => null,
            'email' => null,
            'phone' => null,
            'phone_alt' => null,
            'address' => null,
            'city' => null,
            'postal_code' => null,
            'preferred_contact' => null,
            'marketing_consent' => false,
            'marketing_consent_at' => null,
            'notes' => null,
            'is_active' => false,
            'anonymized_at' => now(),
        ]);

        $customer->refresh();

        return $counts;
    }

    /**
     * Database notifications that mention the person (name / e-mail / phone / plate in the JSON payload) are deleted.
     *
     * @param  array<string, mixed>  $data
     */
    protected function purgeNotifications(Customer $customer, array $data): int
    {
        if (! Schema::hasTable('notifications')) {
            return 0;
        }

        $strong = array_filter(array_merge(
            $data['emails'],
            $data['phones'],
            [trim($customer->first_name.' '.$customer->last_name), $customer->company_name],
            $data['vehicles']->pluck('plate')->all(),
            $data['vehicles']->pluck('vin')->all(),
        ), fn ($v) => mb_strlen(trim((string) $v)) >= 5);

        if ($strong === []) {
            return 0;
        }

        $ids = [];

        DB::table('notifications')->orderBy('created_at')->select(['id', 'data'])->chunk(500, function ($rows) use (&$ids, $strong): void {
            foreach ($rows as $row) {
                $decoded = json_decode((string) $row->data, true);
                $haystack = mb_strtolower(is_array($decoded) ? (string) json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $row->data);

                foreach ($strong as $needle) {
                    if (str_contains($haystack, mb_strtolower(trim((string) $needle)))) {
                        $ids[] = $row->id;
                        break;
                    }
                }
            }
        });

        return $ids === [] ? 0 : DB::table('notifications')->whereIn('id', $ids)->delete();
    }

    /**
     * Raw update (no model events, no mutators, no audit) of exactly the given columns.
     *
     * @param  array<string, mixed>  $values
     */
    protected function write(Model $model, array $values): void
    {
        if ($model->usesTimestamps() && $model->getUpdatedAtColumn()) {
            $values[$model->getUpdatedAtColumn()] = now();
        }

        DB::table($model->getTable())->where($model->getKeyName(), $model->getKey())->update($values);
    }

    /**
     * Replace every needle (case-insensitive) inside a string or, recursively, inside an array.
     *
     * @param  array<int, string>  $needles
     */
    public function redact(mixed $value, array $needles): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($item) => $this->redact($item, $needles), $value);
        }

        if (! is_string($value) || $value === '' || $needles === []) {
            return $value;
        }

        $pattern = $this->pattern($needles);

        return $pattern === null ? $value : (preg_replace($pattern, self::PLACEHOLDER, $value) ?? self::PLACEHOLDER);
    }

    /**
     * One alternation of all needles (longest first), matched as whole "words". Phone numbers, plates and VINs
     * also match when written with spaces, dots or dashes between the characters ("B 123 ABC", "0722 123 456").
     *
     * @param  array<int, string>  $needles
     */
    protected function pattern(array $needles): ?string
    {
        $parts = [];

        foreach ($needles as $needle) {
            $compact = preg_replace('/[\s.\-]+/', '', $needle) ?? $needle;
            $isCode = preg_match('/^\+?[0-9]{7,}$/', $compact) === 1
                || (preg_match('/^[A-Za-z0-9]{5,20}$/', $compact) === 1 && preg_match('/[0-9]/', $compact) === 1 && preg_match('/[A-Za-z]/', $compact) === 1);

            $parts[] = $isCode
                ? implode('[\s.\-]*', array_map(fn (string $char): string => preg_quote($char, '/'), mb_str_split($compact)))
                : preg_quote($needle, '/');
        }

        return $parts === [] ? null : '/(?<![\p{L}\p{N}])(?:'.implode('|', $parts).')(?![\p{L}\p{N}])/iu';
    }
}
