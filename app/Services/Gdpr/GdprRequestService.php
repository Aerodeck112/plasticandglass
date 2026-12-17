<?php

namespace App\Services\Gdpr;

use App\Enums\GdprRequestStatus;
use App\Enums\GdprRequestType;
use App\Mail\System\GdprRequestNotificationMail;
use App\Mail\System\GdprResolutionMail;
use App\Mail\System\GdprVerificationMail;
use App\Models\GdprRequest;
use App\Models\User;
use App\Services\System\NotificationRouter;
use App\Support\Tokens;
use DomainException;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Workflow of a data subject request:  new → verifying → in_progress → completed | rejected.
 *
 *  - `create()` stores the request (public form or back-office),
 *  - `sendVerification()` e-mails a single-use link (only the sha256 hash is stored) → status `verifying`,
 *  - `verify()` consumes the token → status `in_progress`, links the customer, notifies the GDPR handlers,
 *  - `complete()` / `reject()` record the resolution and (optionally) inform the requester.
 */
class GdprRequestService
{
    /** Verification links are valid for this many days after they were (re)sent. */
    public const VERIFY_VALID_DAYS = 7;

    public const NOTIFICATION_EVENT = 'gdpr.request';

    public function __construct(
        protected PersonalDataLocator $locator,
        protected NotificationRouter $router,
    ) {}

    /**
     * @param  array{type: GdprRequestType|string, email: string, requester_name?: ?string, details?: ?string}  $data
     */
    public function create(array $data): GdprRequest
    {
        $email = mb_strtolower(trim($data['email']));

        return GdprRequest::query()->create([
            'type' => $data['type'] instanceof GdprRequestType ? $data['type'] : GdprRequestType::from($data['type']),
            'email' => $email,
            'requester_name' => $data['requester_name'] ?? null,
            'details' => $data['details'] ?? null,
            'status' => GdprRequestStatus::New,
            'customer_id' => $this->locator->customerForEmail($email)?->getKey(),
        ]);
    }

    /**
     * (Re)issue the verification token and e-mail the link. Returns false when the e-mail could not be sent.
     */
    public function sendVerification(GdprRequest $request): bool
    {
        if ($request->verified_at !== null) {
            throw new DomainException(__('system.gdpr.errors.already_verified'));
        }

        if (in_array($request->status, [GdprRequestStatus::Completed, GdprRequestStatus::Rejected], true)) {
            throw new DomainException(__('system.gdpr.errors.closed'));
        }

        $plain = Tokens::generate();

        // Tokens are short-lived: the issue time is carried by updated_at of this write.
        $request->forceFill([
            'verify_token_hash' => Tokens::hash($plain),
            'status' => GdprRequestStatus::Verifying,
        ])->save();
        $request->touch();

        $url = route('gdpr.verify', ['reference' => $request->reference, 'token' => $plain]);

        try {
            Mail::mailer('transactional')->to($request->email)->send(new GdprVerificationMail($request, $url));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    /**
     * Consume a verification token. Returns the request on success, null when the token is invalid / expired.
     */
    public function verify(string $reference, string $token): ?GdprRequest
    {
        $request = GdprRequest::query()->where('reference', $reference)->first();

        if (! $request || $request->verified_at !== null || ! Tokens::verify($token, $request->verify_token_hash)) {
            return null;
        }

        if ($request->status !== GdprRequestStatus::Verifying || $request->updated_at?->lt(now()->subDays(self::VERIFY_VALID_DAYS))) {
            return null;
        }

        $request->forceFill([
            'verify_token_hash' => null,
            'verified_at' => now(),
            'status' => GdprRequestStatus::InProgress,
            'customer_id' => $request->customer_id ?: $this->locator->customerForEmail($request->email)?->getKey(),
        ])->save();

        audit('gdpr.request_verified', $request, ['method' => 'email_link']);

        $this->notifyHandlers($request);

        return $request;
    }

    /**
     * Back-office confirmation of identity by other means (phone call, in person, signed letter …).
     */
    public function markVerifiedManually(GdprRequest $request, User $by, string $method): void
    {
        $this->assertOpen($request);

        $request->forceFill([
            'verify_token_hash' => null,
            'verified_at' => now(),
            'status' => GdprRequestStatus::InProgress,
            'handled_by' => $request->handled_by ?: $by->getKey(),
            'customer_id' => $request->customer_id ?: $this->locator->customerForEmail($request->email)?->getKey(),
        ])->save();

        audit('gdpr.request_verified', $request, ['method' => 'manual', 'details' => $method]);
    }

    public function complete(GdprRequest $request, User $by, string $resolution, bool $notifyRequester = true, ?string $notifyEmail = null): void
    {
        $this->close($request, $by, GdprRequestStatus::Completed, $resolution, $notifyRequester, $notifyEmail);
    }

    public function reject(GdprRequest $request, User $by, string $resolution, bool $notifyRequester = true): void
    {
        $this->close($request, $by, GdprRequestStatus::Rejected, $resolution, $notifyRequester, null);
    }

    public function assertOpen(GdprRequest $request): void
    {
        if (in_array($request->status, [GdprRequestStatus::Completed, GdprRequestStatus::Rejected], true)) {
            throw new DomainException(__('system.gdpr.errors.closed'));
        }
    }

    public function assertVerified(GdprRequest $request): void
    {
        $this->assertOpen($request);

        if ($request->verified_at === null) {
            throw new DomainException(__('system.gdpr.errors.not_verified'));
        }
    }

    /**
     * Database notification + e-mail (reference only, no personal data) to the users configured for `gdpr.request`.
     */
    public function notifyHandlers(GdprRequest $request): void
    {
        try {
            $url = \App\Filament\Resources\System\GdprRequestResource::getUrl('view', ['record' => $request], panel: 'admin');
        } catch (Throwable) {
            $url = url('/admin');
        }

        $recipients = $this->router->recipientsFor(self::NOTIFICATION_EVENT)
            ->filter(fn (User $user): bool => $user->can('gdpr.view') || $user->can('gdpr.process'));

        foreach ($recipients as $user) {
            try {
                Notification::make()
                    ->title(__('system.gdpr.notifications.verified_title', ['reference' => $request->reference]))
                    ->body(__('system.gdpr.notifications.verified_body', ['type' => $request->type->label(), 'due' => $request->due_at?->format('d.m.Y')]))
                    ->icon('heroicon-o-shield-check')
                    ->warning()
                    ->sendToDatabase($user);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $emails = $recipients->pluck('email')->merge($this->router->extraEmailsFor(self::NOTIFICATION_EVENT))->filter()->unique()->values();

        foreach ($emails as $email) {
            try {
                Mail::mailer('transactional')->to($email)->send(new GdprRequestNotificationMail($request, $url));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    protected function close(GdprRequest $request, User $by, GdprRequestStatus $status, string $resolution, bool $notifyRequester, ?string $notifyEmail): void
    {
        $this->assertOpen($request);

        if (blank($resolution)) {
            throw new DomainException(__('system.gdpr.errors.resolution_required'));
        }

        $request->forceFill([
            'status' => $status,
            'resolution_notes' => $resolution,
            'completed_at' => now(),
            'handled_by' => $by->getKey(),
            'verify_token_hash' => null,
        ])->save();

        audit($status === GdprRequestStatus::Completed ? 'gdpr.request_completed' : 'gdpr.request_rejected', $request);

        $to = $notifyEmail ?: $request->email;

        if ($notifyRequester && filled($to) && ! str_ends_with((string) $to, '@anonimizat.invalid')) {
            try {
                Mail::mailer('transactional')->to($to)->send(new GdprResolutionMail($request));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
