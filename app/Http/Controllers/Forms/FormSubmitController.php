<?php

namespace App\Http\Controllers\Forms;

use App\Enums\FormSubmissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Forms\SubmitFormRequest;
use App\Models\FormSubmission;
use App\Services\Crm\LeadIntakeService;
use App\Services\Forms\AttributionCapture;
use App\Services\Forms\DuplicateGuard;
use App\Services\Forms\FormSchema;
use App\Services\Forms\Normalizer;
use App\Services\Forms\Security\FormTokens;
use App\Services\Forms\Spam\SpamGuard;
use App\Services\Forms\Uploads\TempUploadStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\MessageBag;
use Throwable;

class FormSubmitController extends Controller
{
    public const PER_CONTACT_PER_HOUR = 5;

    public function __construct(
        protected LeadIntakeService $intake,
        protected SpamGuard $spam,
        protected FormTokens $tokens,
        protected DuplicateGuard $duplicates,
        protected TempUploadStore $uploads,
        protected AttributionCapture $attribution,
    ) {}

    public function store(SubmitFormRequest $request): RedirectResponse
    {
        $schema = $request->schema();
        $data = $request->validated();
        $mapped = $this->intake->map($schema, $data);

        // Per-contact limit on top of the per-IP route throttle.
        $contactKey = 'forms:contact:'.sha1($schema->key.'|'.($mapped['email'] ?: $mapped['phone'] ?: $request->ip()));

        if (RateLimiter::tooManyAttempts($contactKey, self::PER_CONTACT_PER_HOUR)) {
            return $this->back($request, $schema, ['_form' => __('forms.errors.rate_limited')]);
        }

        $assessment = $this->spam->assess($request, $schema, $data);
        $tokenId = $assessment['token_id'];

        // Idempotency: the same rendered form can create one request only (double click, refresh, back button).
        if ($tokenId && ! $this->tokens->claim($tokenId)) {
            if ($reference = $this->tokens->result($tokenId)) {
                $this->remember($request, $schema, $reference);
            }

            return redirect()->route('forms.thanks');
        }

        $context = $this->context($request, $schema, $assessment);

        try {
            if ($this->spam->isSpam($assessment['score'])) {
                $submission = $this->intake->storeWithoutLead($schema, $data, $context, FormSubmissionStatus::Spam);
                $this->uploads->clear($request->session(), $schema->key);

                return $this->finish($request, $schema, $submission, $tokenId);
            }

            if ($this->duplicates->blockingEnabled($schema) && ($existing = $this->duplicates->blockingLead($mapped['plate']))) {
                $this->intake->storeWithoutLead(
                    $schema, $data, $context, FormSubmissionStatus::Archived,
                    __('forms.intake.blocked_duplicate', ['plate' => $mapped['plate'], 'reference' => $existing->reference, 'days' => $this->duplicates->windowDays()]),
                    $existing,
                );

                if ($tokenId) {
                    $this->tokens->release($tokenId);
                }

                $request->session()->flash('forms.notice', ['type' => 'duplicate_plate']);
                $field = $schema->fieldFor('plate')['name'] ?? '_form';

                return $this->back($request, $schema, [$field => __('forms.duplicate.field')]);
            }

            RateLimiter::hit($contactKey, 3600);

            $result = $this->intake->handle($schema, $data, $request->uploads(), $context);

            return $this->finish($request, $schema, $result->submission, $tokenId);
        } catch (Throwable $e) {
            if ($tokenId) {
                $this->tokens->release($tokenId);
            }

            report($e);

            return $this->back($request, $schema, ['_form' => __('forms.errors.server')]);
        }
    }

    /**
     * Early, throttled hint for the quote form: does an open request already exist for this plate?
     * Answers yes/no only – never who, when or which request.
     */
    public function plateCheck(Request $request, string $form): JsonResponse
    {
        $schema = app(\App\Services\Forms\FormRepository::class)->findOrFail($form);
        $plate = Normalizer::plate((string) $request->input('plate'));

        $duplicate = $this->duplicates->blockingEnabled($schema)
            && Normalizer::isPlausiblePlate($plate)
            && $this->duplicates->blockingLead($plate) !== null;

        return response()->json(['duplicate' => $duplicate])->header('Cache-Control', 'no-store');
    }

    /**
     * @param  array{score: int, reasons: array<int, string>, token_id: ?string}  $assessment
     * @return array<string, mixed>
     */
    protected function context(Request $request, FormSchema $schema, array $assessment): array
    {
        $attribution = $this->attribution->resolve($request);
        $referer = (string) $request->headers->get('referer');
        $page = parse_url($referer, PHP_URL_HOST) === $request->getHost() ? (string) parse_url($referer, PHP_URL_PATH) : null;
        $service = $request->input('_service');

        return [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'utm' => $attribution['utm'],
            'referrer' => $attribution['referrer'],
            'landing_page' => $attribution['landing_page'],
            'spam_score' => $assessment['score'],
            'spam_reasons' => $assessment['reasons'],
            'service_slug' => is_string($service) && preg_match('/^[a-z0-9-]{1,120}$/', $service) ? $service : null,
            'page' => $page !== null && $page !== '' ? mb_substr($page, 0, 200) : null,
        ];
    }

    protected function finish(Request $request, FormSchema $schema, FormSubmission $submission, ?string $tokenId): RedirectResponse
    {
        if ($tokenId) {
            $this->tokens->complete($tokenId, $submission->reference);
        }

        $this->remember($request, $schema, $submission->reference);

        return redirect()->route('forms.thanks');
    }

    protected function remember(Request $request, FormSchema $schema, string $reference): void
    {
        $request->session()->put('forms.thanks', [
            'reference' => $reference,
            'form' => $schema->key,
            'form_name' => $schema->name,
            'message' => $schema->successMessage ?: __('forms.thanks.default_message'),
            // Analytics payload: event name + form key only – never personal data.
            'track' => ['name' => (string) $schema->setting('track_event', 'generate_lead'), 'params' => ['form_key' => $schema->key, 'lead_type' => (string) $schema->setting('lead_type', 'other')]],
            'tracked' => false,
        ]);
    }

    /**
     * @param  array<string, string>  $errors
     */
    protected function back(Request $request, FormSchema $schema, array $errors): RedirectResponse
    {
        $url = strtok(url()->previous(), '#').'#form-'.$schema->key;

        return redirect()->to($url)
            ->withInput(array_merge($request->except(['_token', SpamGuard::TOKEN, SpamGuard::HONEYPOT, ...array_column($schema->fileFields(), 'name')]), ['_form' => $schema->key]))
            ->withErrors(new MessageBag($errors), 'form_'.$schema->key);
    }
}
