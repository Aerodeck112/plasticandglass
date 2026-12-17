<?php

namespace App\Services\Crm\DocumentExtraction;

use App\Models\Attachment;
use App\Services\Ai\AiManager;
use Illuminate\Support\Facades\Storage;

/**
 * Vision extraction through the application's AiManager (limits, cost logging and provider choice live there).
 * The image is passed in `$options['images']` as [['media_type' => ..., 'data' => base64]] (AiManager contract).
 * Available only when AI is configured AND the `document_extraction` feature is switched on.
 */
class AiVisionExtractor implements ExtractorInterface
{
    public const FEATURE = 'document_extraction';

    public function __construct(protected AiManager $ai) {}

    public function name(): string
    {
        return 'ai_vision';
    }

    public function isConfigured(): bool
    {
        return method_exists($this->ai, 'isAvailable') ? $this->ai->isAvailable(self::FEATURE) : $this->ai->isConfigured();
    }

    public function extract(Attachment $attachment): ExtractionResult
    {
        if (! $attachment->isImage() || ! $attachment->existsOnDisk()) {
            return ExtractionResult::failure(__('crm.extraction.image_required'));
        }

        $bytes = (string) Storage::disk($attachment->disk ?: 'private')->get($attachment->path);
        $keys = implode(', ', array_keys(DocumentExtractionService::fields()));

        $system = 'Ești un asistent care extrage date dintr-un certificat de înmatriculare (talon) românesc. '
            .'Răspunde EXCLUSIV cu un obiect JSON având cheile: '.$keys.'. '
            .'Folosește null pentru orice valoare pe care nu o poți citi cu certitudine. Nu inventa valori.';
        $user = 'Extrage datele din imaginea atașată a talonului.';

        $result = $this->ai->generate(self::FEATURE, $system, $user, [
            'images' => [['media_type' => (string) $attachment->mime, 'data' => base64_encode($bytes)]],
            'json_schema' => [
                'type' => 'object',
                'properties' => array_fill_keys(array_keys(DocumentExtractionService::fields()), ['type' => ['string', 'null']]),
                'required' => array_keys(DocumentExtractionService::fields()),
                'additionalProperties' => false,
            ],
            'max_tokens' => 600,
        ]);

        if (! $result->ok || blank($result->text)) {
            return ExtractionResult::failure($result->error ?: __('crm.extraction.failed'));
        }

        $fields = self::parse((string) $result->text);

        return $fields === null
            ? ExtractionResult::failure(__('crm.extraction.unreadable'))
            : ExtractionResult::success($fields);
    }

    /**
     * Tolerant JSON parsing of a model answer; keeps only the known keys with scalar values.
     *
     * @return array<string, ?string>|null
     */
    public static function parse(string $text): ?array
    {
        if (! preg_match('/\{.*\}/s', $text, $match)) {
            return null;
        }

        $data = json_decode($match[0], true);
        if (! is_array($data)) {
            return null;
        }

        $fields = [];
        foreach (array_keys(DocumentExtractionService::fields()) as $key) {
            $value = $data[$key] ?? null;
            $fields[$key] = is_scalar($value) && trim((string) $value) !== '' ? mb_substr(trim((string) $value), 0, 120) : null;
        }

        return $fields;
    }
}
