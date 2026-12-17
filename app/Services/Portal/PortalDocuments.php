<?php

namespace App\Services\Portal;

use App\Enums\AttachmentCategory;
use App\Enums\QuoteStatus;
use App\Enums\UploadedVia;
use App\Models\Attachment;
use App\Models\Claim;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\WorkOrder;
use App\Services\Forms\Uploads\FileSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * What a customer may see and download. Authorisation is always "does the record this file hangs on belong to
 * this customer AND is the file flagged customer-visible" – ids are never trusted on their own.
 *
 * Visible: attachments with `is_customer_visible = true` on the customer's own leads, quotes, work orders, claims
 * or customer record. Files uploaded by the customer in the portal are flagged visible; files sent through public
 * forms and everything staff upload stay hidden until staff mark them.
 */
class PortalDocuments
{
    /** Quote statuses a customer may see (drafts and cancelled quotes are internal). */
    public const VISIBLE_QUOTE_STATUSES = [QuoteStatus::Sent, QuoteStatus::Viewed, QuoteStatus::Accepted, QuoteStatus::Rejected, QuoteStatus::Expired];

    public function __construct(protected FileSanitizer $sanitizer) {}

    /**
     * @return Builder<Attachment>
     */
    public function query(Customer $customer): Builder
    {
        $id = $customer->getKey();
        $owned = fn (string $model) => fn (Builder $q) => $q
            ->where('attachable_type', (new $model)->getMorphClass())
            ->whereIn('attachable_id', $model::query()->where('customer_id', $id)->select('id'));

        return Attachment::query()
            ->where('is_customer_visible', true)
            ->where('category', '!=', AttachmentCategory::QuotePdf->value)
            ->where(function (Builder $q) use ($owned, $customer): void {
                $q->where($owned(Lead::class))
                    ->orWhere($owned(WorkOrder::class))
                    ->orWhere($owned(Claim::class))
                    ->orWhere(fn (Builder $q) => $q
                        ->where('attachable_type', (new Quote)->getMorphClass())
                        ->whereIn('attachable_id', $this->quotes($customer)->select('id')))
                    ->orWhere(fn (Builder $q) => $q->where('attachable_type', $customer->getMorphClass())->where('attachable_id', $customer->getKey()));
            });
    }

    public function find(Customer $customer, int $attachmentId): ?Attachment
    {
        return $this->query($customer)->whereKey($attachmentId)->first();
    }

    /**
     * @return Collection<int, Attachment>
     */
    public function for(Customer $customer, Model $owner): Collection
    {
        return $this->query($customer)
            ->where('attachable_type', $owner->getMorphClass())
            ->where('attachable_id', $owner->getKey())
            ->latest('id')->get();
    }

    /**
     * @return Builder<Quote>
     */
    public function quotes(Customer $customer): Builder
    {
        return Quote::query()
            ->where('customer_id', $customer->getKey())
            ->whereIn('status', array_map(fn (QuoteStatus $s) => $s->value, self::VISIBLE_QUOTE_STATUSES));
    }

    /**
     * Stores a file uploaded by the customer for one of their requests (sanitised, private disk, flagged visible).
     */
    public function storeUpload(Lead $lead, UploadedFile $file): Attachment
    {
        $clean = $this->sanitizer->sanitize($file, ['image', 'pdf'], 10 * 1024 * 1024);

        try {
            $path = trim((string) config('platform.paths.attachments', 'attachments'), '/').'/'.$lead->getMorphClass().'/'.$lead->getKey().'/'.bin2hex(random_bytes(16)).'.'.$clean->extension;
            $stream = fopen($clean->path, 'rb');
            $stored = $stream !== false && Storage::disk('private')->put($path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }

            if (! $stored) {
                throw new \App\Services\Forms\Uploads\UploadRejected(__('forms.upload.failed'));
            }

            $attachment = Attachment::query()->create([
                'attachable_type' => $lead->getMorphClass(),
                'attachable_id' => $lead->getKey(),
                'disk' => 'private',
                'path' => $path,
                'original_name' => $clean->originalName,
                'mime' => $clean->mime,
                'size' => $clean->size,
                'sha256' => $clean->sha256,
                'category' => $clean->isImage ? AttachmentCategory::PhotoDamage->value : AttachmentCategory::Document->value,
                'uploaded_via' => UploadedVia::Portal,
            ]);

            $attachment->forceFill(['is_customer_visible' => true])->save();

            return $attachment;
        } finally {
            @unlink($clean->path);
        }
    }
}
