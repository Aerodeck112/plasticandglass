<?php

namespace App\Services\Forms;

use App\Models\Page;
use App\Services\Forms\Security\FormTokens;
use App\Services\Forms\Spam\SpamGuard;
use App\Services\Forms\Uploads\TempUploadStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;

/**
 * Everything the generic Blade renderer (forms.partials.form) needs for one form instance.
 */
class FormPresenter
{
    public function __construct(
        protected FormRepository $forms,
        protected FormTokens $tokens,
        protected TempUploadStore $uploads,
        protected AttributionCapture $attribution,
        protected DuplicateGuard $duplicates,
    ) {}

    /**
     * @param  array{service?: ?string, heading?: bool, compact?: bool, id?: ?string}  $options
     * @return array<string, mixed>|null null when the form is unknown or switched off
     */
    public function present(string $key, array $options = []): ?array
    {
        $schema = $this->forms->find($key);

        if (! $schema) {
            return null;
        }

        /** @var Request $request */
        $request = request();
        $session = $request->hasSession() ? $request->session() : null;

        $this->attribution->remember($request);

        $isRepopulated = $session && $session->getOldInput('_form') === $key;
        $errors = $session?->get('errors');
        $bag = $errors instanceof ViewErrorBag ? $errors->getBag('form_'.$key) : new \Illuminate\Support\MessageBag;

        $values = [];

        foreach ($schema->valueFields() as $field) {
            $values[$field['name']] = $isRepopulated ? $session->getOldInput($field['name']) : null;
        }

        $files = [];

        if ($session && $schema->hasFiles()) {
            foreach ($schema->fileFields() as $field) {
                $files[$field['name']] = $this->uploads->for($session, $key, $field['name'])->map->toArray()->all();
            }
        }

        $firstInvalidStep = null;

        foreach ($schema->steps() as $index => $step) {
            foreach ($step['fields'] as $field) {
                if ($firstInvalidStep === null && $bag->has($field['name'])) {
                    $firstInvalidStep = $index;
                }
            }
        }

        $id = $options['id'] ?? 'form-'.$key;
        $service = isset($options['service']) && is_string($options['service']) && preg_match('/^[a-z0-9-]{1,120}$/', $options['service']) ? $options['service'] : null;
        $ocr = collect($schema->fields())->contains('type', 'ocr') && (bool) settings('forms.ocr_enabled', true);

        return [
            'schema' => $schema,
            'key' => $key,
            'id' => $id,
            'action' => route('forms.submit', ['form' => $key]),
            'values' => $values,
            'errors' => $bag,
            'files' => $files,
            'service' => $service,
            'compact' => (bool) ($options['compact'] ?? $schema->setting('compact', false)),
            'heading' => (bool) ($options['heading'] ?? true),
            'timeToken' => $this->tokens->issue($key),
            'tokenField' => SpamGuard::TOKEN,
            'honeypot' => SpamGuard::HONEYPOT,
            'draftToken' => $session && $schema->hasFiles() ? $this->uploads->draftToken($session) : null,
            'firstInvalidStep' => $firstInvalidStep,
            'notice' => $isRepopulated ? $session->get('forms.notice') : null,
            'privacyUrl' => $this->privacyUrl(),
            'consentNote' => (string) ($schema->setting('consent_note') ?: settings('gdpr.processing_notice') ?: settings('forms.consent_note') ?: __('forms.consent.note')),
            'ocr' => $ocr,
            'config' => [
                'key' => $key,
                'uploadUrl' => $schema->hasFiles() ? route('forms.uploads.store', ['form' => $key]) : null,
                'deleteUrl' => $schema->hasFiles() ? route('forms.uploads.destroy', ['form' => $key, 'upload' => '__ID__']) : null,
                'orderUrl' => $schema->hasFiles() ? route('forms.uploads.order', ['form' => $key]) : null,
                'plateCheckUrl' => $this->duplicates->blockingEnabled($schema) ? route('forms.plate-check', ['form' => $key]) : null,
                'ocr' => $ocr ? [
                    'base' => asset('vendor/tesseract'),
                    'messages' => __('forms.ocr'),
                ] : null,
                'image' => ['maxEdge' => 2000, 'quality' => 0.8],
                'messages' => __('forms.js'),
                'uploadMessages' => ['type' => __('forms.upload.type', ['types' => 'JPG, PNG, WebP, PDF']), 'too_large' => __('forms.upload.too_large'), 'too_many' => trans_choice('forms.upload.too_many', 2)],
                'removeLabel' => __('forms.buttons.remove'),
                'retryLabel' => __('forms.buttons.retry'),
                'validation' => __('forms.validation'),
            ],
        ];
    }

    /** Link to the published privacy policy page, if there is one (never a dead link). */
    public function privacyUrl(): ?string
    {
        try {
            $page = Page::query()->where('slug', 'politica-de-confidentialitate')->published()->first();
        } catch (\Throwable) {
            $page = null;
        }

        if (! $page) {
            return null;
        }

        return Route::has('site.page') ? route('site.page', ['slug' => $page->slug]) : url('/'.$page->slug);
    }
}
