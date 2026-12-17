<?php

namespace App\Services\Crm;

use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\Lead;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Change history of a record: audit log entries merged with stage / status changes, newest first.
 */
class Timeline
{
    /** @return Collection<int, array{at: ?\Illuminate\Support\Carbon, user: ?string, title: string, changes: array<int, string>}> */
    public static function for(Model $record, int $limit = 100): Collection
    {
        $entries = collect();

        $logs = AuditLog::query()->with('user')
            ->where('subject_type', $record->getMorphClass())->where('subject_id', $record->getKey())
            ->latest('id')->limit($limit)->get();

        foreach ($logs as $log) {
            $entries->push([
                'at' => $log->created_at,
                'user' => $log->user?->name,
                'title' => self::actionLabel($log->action),
                'changes' => self::changes($log),
            ]);
        }

        if ($record instanceof Lead) {
            foreach ($record->stageChanges()->with(['user'])->latest('id')->limit($limit)->get() as $change) {
                $stages ??= \App\Models\PipelineStage::query()->pluck('name', 'id');
                $entries->push([
                    'at' => $change->created_at,
                    'user' => $change->user?->name,
                    'title' => 'Etapă schimbată',
                    'changes' => [($stages[$change->from_stage_id] ?? '–').' → '.($stages[$change->to_stage_id] ?? '–')],
                ]);
            }
        }

        if ($record instanceof Claim || $record instanceof WorkOrder) {
            foreach ($record->statusChanges()->with('user')->latest('id')->limit($limit)->get() as $change) {
                $entries->push([
                    'at' => $change->created_at,
                    'user' => $change->user?->name,
                    'title' => 'Stare schimbată',
                    'changes' => array_values(array_filter([
                        ($change->from_status?->label() ?? '–').' → '.($change->to_status?->label() ?? '–'),
                        $change->note,
                    ])),
                ]);
            }
        }

        return $entries->sortByDesc(fn (array $entry) => $entry['at']?->getTimestamp() ?? 0)->values()->take($limit);
    }

    public static function actionLabel(string $action): string
    {
        $event = str($action)->afterLast('.')->toString();

        $known = [
            'created' => 'Creat',
            'updated' => 'Modificat',
            'trashed' => 'Șters (coș)',
            'deleted' => 'Șters definitiv',
            'restored' => 'Restaurat',
        ];

        $special = [
            'lead.converted_to_customer' => 'Convertit în client',
            'quote.sent' => 'Ofertă trimisă clientului',
            'quote.accepted_online' => 'Ofertă acceptată online',
            'quote.rejected_online' => 'Ofertă refuzată online',
            'quote.expired' => 'Ofertă expirată',
            'quote.version_created' => 'Versiune nouă a ofertei',
            'quote.converted_to_work_order' => 'Transformată în lucrare',
            'quote.discount_approved' => 'Discount aprobat',
            'claim.exported' => 'Dosar exportat (ZIP)',
            'claim.duplicate_override' => 'Salvat cu avertizare de duplicat confirmată',
            'communication.email_sent' => 'E-mail trimis din CRM',
            'work_order.pdf_generated' => 'Fișă de intervenție generată (PDF)',
            'appointment.conflict_override' => 'Programare salvată peste un conflict',
            'portal.token_issued' => 'Link de portal generat',
            'portal.token_revoked' => 'Link de portal revocat',
        ];

        return $special[$action] ?? $known[$event] ?? $action;
    }

    /** @return array<int, string> */
    protected static function changes(AuditLog $log): array
    {
        if (! str_ends_with($log->action, '.updated')) {
            return [];
        }

        $lines = [];
        foreach ((array) $log->new_values as $key => $new) {
            $old = $log->old_values[$key] ?? null;
            $lines[] = self::fieldLabel((string) $key).': '.self::scalar($old).' → '.self::scalar($new);
        }

        return $lines;
    }

    public static function fieldLabel(string $key): string
    {
        static $labels = [
            'title' => 'Titlu', 'description' => 'Descriere', 'assigned_to' => 'Responsabil (ID)', 'priority' => 'Prioritate',
            'estimated_value' => 'Valoare estimată', 'approved_value' => 'Valoare aprobată', 'due_at' => 'Termen', 'deadline_at' => 'Termen',
            'contacted_at' => 'Contactat la', 'closed_at' => 'Închis la', 'lost_reason' => 'Motiv pierdere', 'pipeline_stage_id' => 'Etapă (ID)',
            'customer_id' => 'Client (ID)', 'vehicle_id' => 'Autovehicul (ID)', 'service_id' => 'Serviciu (ID)', 'status' => 'Stare', 'type' => 'Tip',
            'contact_name' => 'Nume contact', 'contact_email' => 'E-mail contact', 'contact_phone' => 'Telefon contact', 'source' => 'Sursă',
            'via_insurance' => 'Prin asigurare', 'insurer_id' => 'Asigurător (ID)', 'insurer_name' => 'Asigurător', 'policy_number' => 'Nr. poliță',
            'insurer_claim_number' => 'Nr. dosar asigurător', 'event_date' => 'Data evenimentului', 'insurance_type' => 'Tip asigurare',
            'total' => 'Total', 'subtotal' => 'Subtotal', 'discount_total' => 'Discount', 'vat_rate' => 'Cotă TVA', 'vat_total' => 'TVA',
            'valid_until' => 'Valabilă până la', 'version' => 'Versiune', 'notes' => 'Observații', 'email' => 'E-mail', 'phone' => 'Telefon',
            'first_name' => 'Prenume', 'last_name' => 'Nume', 'company_name' => 'Denumire firmă', 'plate' => 'Nr. înmatriculare', 'vin' => 'VIN',
            'labor_cost' => 'Manoperă', 'materials_cost' => 'Materiale', 'total_cost' => 'Cost total',
        ];

        return $labels[$key] ?? $key;
    }

    protected static function scalar(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '–';
        }
        if (is_bool($value)) {
            return $value ? 'da' : 'nu';
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE) ?: '…';
        }

        return str((string) $value)->limit(80)->toString();
    }
}
