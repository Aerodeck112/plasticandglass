<?php

namespace App\Services\Crm\DocumentExtraction;

use App\Enums\DocumentExtractionStatus;
use App\Models\Attachment;
use App\Models\Claim;
use App\Models\DocumentExtraction;
use App\Models\User;
use App\Models\Vehicle;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Workflow: start() creates a DocumentExtraction (pending → extracted / failed). The extracted values are only a
 * proposal; validate() – an explicit human action – is the ONLY place where values are copied to a vehicle / claim.
 */
class DocumentExtractionService
{
    public function __construct(protected ExtractorInterface $extractor) {}

    /** @return array<string, string> field key => Romanian label */
    public static function fields(): array
    {
        return [
            'plate' => __('crm.extraction.fields.plate'),
            'vin' => __('crm.extraction.fields.vin'),
            'make' => __('crm.extraction.fields.make'),
            'model' => __('crm.extraction.fields.model'),
            'year' => __('crm.extraction.fields.year'),
            'color' => __('crm.extraction.fields.color'),
            'fuel' => __('crm.extraction.fields.fuel'),
            'engine' => __('crm.extraction.fields.engine'),
        ];
    }

    public function isConfigured(): bool
    {
        return $this->extractor->isConfigured();
    }

    /**
     * @param  bool  $confirmedSend  the administrator explicitly confirmed sending the image to the AI provider
     */
    public function start(Attachment $attachment, bool $confirmedSend, ?User $by = null): DocumentExtraction
    {
        $extraction = DocumentExtraction::query()->create([
            'attachment_id' => $attachment->getKey(),
            'provider' => $this->extractor->name(),
            'status' => DocumentExtractionStatus::Pending,
        ]);

        if (! $this->extractor->isConfigured()) {
            // Nothing is sent anywhere; the employee can still type the values by hand in the validation form.
            $extraction->forceFill(['error' => __('crm.extraction.not_configured')])->save();
            audit('document_extraction.started', $attachment, ['extraction_id' => $extraction->getKey(), 'provider' => 'none']);

            return $extraction;
        }

        if (! $confirmedSend) {
            $extraction->delete();

            throw new DomainException(__('crm.extraction.confirm_required'));
        }

        audit('document_extraction.image_sent', $attachment, ['extraction_id' => $extraction->getKey(), 'provider' => $this->extractor->name()]);

        $result = $this->extractor->extract($attachment);

        $extraction->forceFill($result->ok
            ? ['status' => DocumentExtractionStatus::Extracted, 'extracted' => $result->fields, 'error' => null]
            : ['status' => DocumentExtractionStatus::Failed, 'error' => $result->error])->save();

        return $extraction;
    }

    /**
     * Human validation: stores the validated values and copies them to the vehicle (created for the claim when missing).
     *
     * @param  array<string, mixed>  $values
     */
    public function validate(DocumentExtraction $extraction, array $values, User $by, Claim|Vehicle|null $target = null): ?Vehicle
    {
        if ($extraction->status === DocumentExtractionStatus::Validated) {
            throw new DomainException(__('crm.extraction.already_validated'));
        }

        $clean = [];
        foreach (array_keys(self::fields()) as $key) {
            $value = $values[$key] ?? null;
            $clean[$key] = is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
        }

        return DB::transaction(function () use ($extraction, $clean, $by, $target): ?Vehicle {
            $extraction->forceFill([
                'status' => DocumentExtractionStatus::Validated,
                'validated' => $clean,
                'validated_by' => $by->getKey(),
                'validated_at' => now(),
            ])->save();

            $vehicle = $target instanceof Vehicle ? $target : $target?->vehicle;
            $data = array_filter($clean, fn (?string $value): bool => $value !== null);
            if (isset($data['year'])) {
                $data['year'] = (int) $data['year'] ?: null;
            }

            if ($target instanceof Claim && ! $vehicle && $data !== []) {
                $vehicle = Vehicle::query()->create($data + ['customer_id' => $target->customer_id]);
                $target->vehicle()->associate($vehicle);
                $target->save();
            } elseif ($vehicle && $data !== []) {
                $vehicle->fill($data)->save();
            }

            audit('document_extraction.validated', $extraction->attachment, [
                'extraction_id' => $extraction->getKey(),
                'vehicle_id' => $vehicle?->getKey(),
                'fields' => array_keys($data),
            ]);

            return $vehicle;
        });
    }

    public function reject(DocumentExtraction $extraction, User $by): void
    {
        $extraction->forceFill([
            'status' => DocumentExtractionStatus::Rejected,
            'validated_by' => $by->getKey(),
            'validated_at' => now(),
        ])->save();

        audit('document_extraction.rejected', $extraction->attachment, ['extraction_id' => $extraction->getKey()]);
    }
}
