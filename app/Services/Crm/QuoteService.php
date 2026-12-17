<?php

namespace App\Services\Crm;

use App\Enums\AttachmentCategory;
use App\Enums\CommunicationChannel;
use App\Enums\CommunicationDirection;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderStatus;
use App\Mail\Crm\QuoteMail;
use App\Models\Attachment;
use App\Models\Communication;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\Crm\CrmAlertNotification;
use App\Services\Crm\Support\CrmMail;
use App\Support\Money;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Quote business rules: totals, discount approval, versioning, PDF, sending, online acceptance, expiry, conversion.
 */
class QuoteService
{
    public function __construct(protected PdfRenderer $pdf, protected AttachmentService $attachments) {}

    /** Configured discount threshold (%) above which `quotes.approve_discount` is required; null = no limit configured. */
    public static function maxDiscountPercent(): ?float
    {
        $value = settings('crm.max_discount_percent');

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * Highest effective discount (%) of a quote: the largest line discount or the global discount relative to the subtotal.
     *
     * @param  iterable<int|string, array<string, mixed>|object>  $items
     */
    public static function highestDiscountPercent(iterable $items, int|float|string|null $globalDiscount = 0): float
    {
        $max = 0.0;
        $rows = [];

        foreach ($items as $item) {
            $row = is_array($item) ? $item : $item->toArray();
            $rows[] = $row;
            $max = max($max, self::number($row['discount_percent'] ?? 0));
        }

        $totals = Money::totals(array_map(fn (array $row): array => [
            'quantity' => self::clean($row['quantity'] ?? 1),
            'unit_price' => self::clean($row['unit_price'] ?? 0),
            'discount_percent' => self::clean($row['discount_percent'] ?? 0),
        ], $rows), self::clean($globalDiscount));

        $subtotal = (float) $totals['subtotal'];
        if ($subtotal > 0) {
            $max = max($max, round((float) $totals['discount_total'] / $subtotal * 100, 2));
        }

        return $max;
    }

    /** @param iterable<int|string, array<string, mixed>|object> $items */
    public static function discountNeedsApproval(iterable $items, int|float|string|null $globalDiscount = 0): bool
    {
        $limit = self::maxDiscountPercent();

        return $limit !== null && self::highestDiscountPercent($items, $globalDiscount) > $limit;
    }

    public static function userMayApplyDiscount(?User $user, iterable $items, int|float|string|null $globalDiscount = 0): bool
    {
        return ! self::discountNeedsApproval($items, $globalDiscount) || ($user?->can('quotes.approve_discount') ?? false);
    }

    /**
     * Live totals for the builder (never assumes a VAT rate: with no rate the VAT is reported as missing).
     *
     * @param  iterable<int|string, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public static function previewTotals(iterable $items, int|float|string|null $globalDiscount, int|float|string|null $vatRate): array
    {
        $rows = [];
        foreach ($items as $key => $item) {
            $rows[$key] = [
                'quantity' => self::clean($item['quantity'] ?? 1),
                'unit_price' => self::clean($item['unit_price'] ?? 0),
                'discount_percent' => self::clean($item['discount_percent'] ?? 0),
                'vat_rate' => is_numeric($item['vat_rate'] ?? null) ? $item['vat_rate'] : null,
            ];
        }

        $hasRate = is_numeric($vatRate);
        $totals = Money::totals($rows, self::clean($globalDiscount), $hasRate ? $vatRate : null);
        $totals['vat_rate_missing'] = ! $hasRate && collect($rows)->contains(fn (array $row): bool => $row['vat_rate'] === null);

        return $totals;
    }

    public function recalculate(Quote $quote): Quote
    {
        $quote->unsetRelation('items');
        $quote->recalculate();

        return $quote;
    }

    /**
     * Called after a quote was edited in the builder: recalculates and, when the quote had already been sent,
     * opens a new version and snapshots it.
     */
    public function afterEdit(Quote $quote, ?User $by = null): Quote
    {
        return DB::transaction(function () use ($quote, $by): Quote {
            if ($quote->sent_at !== null) {
                $quote->version = (int) $quote->version + 1;
            }

            $this->recalculate($quote);

            if ($quote->sent_at !== null) {
                $quote->snapshot($by);
                audit('quote.version_created', $quote, ['version' => $quote->version]);
            }

            return $quote;
        });
    }

    public function generatePdf(Quote $quote, ?User $by = null): Attachment
    {
        $quote->loadMissing(['customer', 'vehicle', 'lead']);
        $items = $quote->items()->get();
        $totals = Money::totals($items, $quote->discount_total, $quote->vat_rate);

        $bytes = $this->pdf->render('pdf.quote', [
            'quote' => $quote,
            'items' => $items,
            'totals' => $totals,
            'company' => PdfRenderer::company(),
        ]);

        return $this->attachments->storeContents(
            $quote, $bytes, 'Oferta-'.$quote->number.'-v'.$quote->version.'.pdf', 'application/pdf', AttachmentCategory::QuotePdf->value, by: $by,
        );
    }

    public function latestPdf(Quote $quote): ?Attachment
    {
        return $quote->attachments()->where('category', AttachmentCategory::QuotePdf->value)->latest('id')->first();
    }

    /**
     * Sends the quote by e-mail (queued) with the PDF and a fresh public link; snapshots the sent version.
     *
     * @return string the plain public URL (shown once to the employee)
     */
    public function send(Quote $quote, ?string $email = null, ?User $by = null, ?string $message = null): string
    {
        $email = $email ?: $quote->customer?->email ?: $quote->lead?->contact_email;

        if (blank($email)) {
            throw new DomainException(__('crm.quotes.errors.no_email'));
        }
        if (in_array($quote->status, [QuoteStatus::Accepted, QuoteStatus::Rejected, QuoteStatus::Cancelled], true)) {
            throw new DomainException(__('crm.quotes.errors.closed'));
        }
        if ($quote->items()->count() === 0) {
            throw new DomainException(__('crm.quotes.errors.no_items'));
        }
        if ($quote->vat_rate === null && $quote->items()->whereNull('vat_rate')->exists()) {
            throw new DomainException(__('crm.quotes.errors.no_vat_rate'));
        }
        if (! self::userMayApplyDiscount($by ?? auth()->user(), $quote->items()->get(), $quote->discount_total)) {
            throw new DomainException(__('crm.quotes.errors.discount_approval', ['percent' => self::maxDiscountPercent()]));
        }

        [$url, $pdf] = DB::transaction(function () use ($quote, $by): array {
            $this->recalculate($quote);
            $token = $quote->issuePublicToken();
            $quote->forceFill([
                'status' => QuoteStatus::Sent,
                'sent_at' => now(),
                'viewed_at' => null,
            ])->save();
            $quote->snapshot($by);

            return [route('crm.quote.public', ['token' => $token]), $this->generatePdf($quote, $by)];
        });

        CrmMail::mailer()->to($email)->queue(new QuoteMail($quote, $url, $pdf->getKey(), $message));

        Communication::query()->create([
            'related_type' => $quote->getMorphClass(),
            'related_id' => $quote->getKey(),
            'customer_id' => $quote->customer_id,
            'channel' => CommunicationChannel::Email,
            'direction' => CommunicationDirection::Out,
            'subject' => __('crm.mail.quote.subject', ['number' => $quote->number, 'company' => CrmMail::companyName()]),
            'body' => $message,
            'user_id' => $by?->getKey() ?? auth()->id(),
            'meta' => ['to' => $email, 'quote_version' => $quote->version, 'attachment_id' => $pdf->getKey()],
            'occurred_at' => now(),
        ]);

        audit('quote.sent', $quote, ['to' => $email, 'version' => $quote->version]);
        $this->moveLead($quote, 'quote_sent', $by);

        return $url;
    }

    public function markViewed(Quote $quote): void
    {
        if ($quote->status === QuoteStatus::Sent && ! $quote->isExpired()) {
            $quote->forceFill(['status' => QuoteStatus::Viewed, 'viewed_at' => now()])->save();
        }
    }

    public function accept(Quote $quote, string $name, ?string $ip): bool
    {
        // Atomic guard: only a quote that is still awaiting an answer can be accepted (prevents double acceptance).
        $updated = Quote::query()->whereKey($quote->getKey())
            ->whereIn('status', [QuoteStatus::Sent->value, QuoteStatus::Viewed->value])
            ->whereNull('accepted_at')
            ->update([
                'status' => QuoteStatus::Accepted->value,
                'accepted_at' => now(),
                'accepted_ip' => $ip,
                'accepted_name' => $name,
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            return false;
        }

        $quote->refresh();
        audit('quote.accepted_online', $quote, ['accepted_name' => $name, 'version' => $quote->version]);
        $this->moveLead($quote, 'quote_accepted');
        $this->notifyOwner($quote, __('crm.notifications.quote_accepted_title', ['number' => $quote->number]), $name, 'success');

        return true;
    }

    public function reject(Quote $quote, ?string $reason): bool
    {
        $updated = Quote::query()->whereKey($quote->getKey())
            ->whereIn('status', [QuoteStatus::Sent->value, QuoteStatus::Viewed->value])
            ->update([
                'status' => QuoteStatus::Rejected->value,
                'rejected_at' => now(),
                'reject_reason' => filled($reason) ? mb_substr((string) $reason, 0, 500) : null,
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            return false;
        }

        $quote->refresh();
        audit('quote.rejected_online', $quote, ['version' => $quote->version]);
        $this->notifyOwner($quote, __('crm.notifications.quote_rejected_title', ['number' => $quote->number]), $quote->reject_reason, 'danger');

        return true;
    }

    /** Marks sent / viewed quotes whose validity date has passed as expired. Returns the number of expired quotes. */
    public function expireOverdue(): int
    {
        $count = 0;

        Quote::query()
            ->whereIn('status', [QuoteStatus::Sent->value, QuoteStatus::Viewed->value])
            ->whereNotNull('valid_until')
            ->whereDate('valid_until', '<', now()->toDateString())
            ->chunkById(100, function ($quotes) use (&$count): void {
                foreach ($quotes as $quote) {
                    $quote->forceFill(['status' => QuoteStatus::Expired])->save();
                    audit('quote.expired', $quote);
                    $count++;
                }
            });

        return $count;
    }

    /** Converts an accepted quote into a work order (items copied). Returns the existing work order when already converted. */
    public function convertToWorkOrder(Quote $quote, ?User $by = null): WorkOrder
    {
        if ($quote->status !== QuoteStatus::Accepted) {
            throw new DomainException(__('crm.quotes.errors.not_accepted'));
        }

        if ($existing = $quote->workOrders()->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($quote, $by): WorkOrder {
            $workOrder = WorkOrder::query()->create([
                'quote_id' => $quote->getKey(),
                'lead_id' => $quote->lead_id,
                'claim_id' => $quote->claim_id,
                'customer_id' => $quote->customer_id,
                'vehicle_id' => $quote->vehicle_id,
                'title' => $quote->title ?: __('crm.work_orders.from_quote', ['number' => $quote->number]),
                'status' => WorkOrderStatus::Open,
                'assigned_to' => $quote->lead?->assigned_to,
            ]);

            foreach ($quote->items()->get() as $item) {
                $workOrder->items()->create([
                    'type' => $item->type,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'unit_cost' => 0,
                    // price after the line discount, VAT-exclusive
                    'unit_price' => Money::lineTotal(1, $item->unit_price, $item->discount_percent),
                    'sort_order' => $item->sort_order,
                ]);
            }

            app(WorkOrderService::class)->recalculateCosts($workOrder);
            audit('quote.converted_to_work_order', $quote, ['work_order_id' => $workOrder->getKey()]);
            $this->moveLead($quote, 'in_progress', $by);

            return $workOrder;
        });
    }

    protected function moveLead(Quote $quote, string $stageKey, ?User $by = null): void
    {
        $lead = $quote->lead;
        $stage = PipelineStage::findByKey($stageKey);

        if ($lead && $stage && ! $lead->isClosed()) {
            $lead->moveToStage($stage, $by);
        }
    }

    protected function notifyOwner(Quote $quote, string $title, ?string $body, string $color): void
    {
        $owner = $quote->lead?->assignee ?: $quote->creator;

        $owner?->notify(new CrmAlertNotification(
            title: $title,
            body: $body,
            url: \App\Filament\Resources\Crm\Quotes\QuoteResource::getUrl('view', ['record' => $quote], panel: 'admin'),
            icon: 'heroicon-o-document-check',
            color: $color,
            kind: 'quote_answer',
        ));
    }

    protected static function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    protected static function clean(mixed $value): string|int|float
    {
        return is_numeric($value) ? $value : 0;
    }
}
