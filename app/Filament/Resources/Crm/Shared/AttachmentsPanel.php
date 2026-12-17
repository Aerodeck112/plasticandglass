<?php

namespace App\Filament\Resources\Crm\Shared;

use App\Enums\AttachmentCategory;
use App\Models\Attachment;
use App\Models\Claim;
use App\Models\ClaimDocumentType;
use App\Services\Crm\AttachmentAccess;
use App\Services\Crm\AttachmentService;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Photos & documents of a CRM record (lead, customer, vehicle, quote, claim, work order).
 *
 * - uploads go to the private disk as Attachment rows (file input + a second input with `capture` for phone cameras);
 * - thumbnails / downloads are only reachable through the authorised routes in routes/crm.php;
 * - for claims it also renders the checklist of required documents (Claim::requiredDocumentTypes()).
 */
class AttachmentsPanel extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $ownerType;

    #[Locked]
    public int $ownerId;

    /** Restrict the panel to these categories (empty = all standard categories). */
    #[Locked]
    public array $only = [];

    #[Locked]
    public bool $checklist = false;

    #[Locked]
    public ?string $heading = null;

    /** Listing + download only (used for generated documents such as quote PDFs). */
    #[Locked]
    public bool $readOnly = false;

    /** @var array<int, TemporaryUploadedFile> */
    public array $files = [];

    public string $category = 'other';

    /** @param array<int, string> $only */
    public function mount(Model $record, array $only = [], bool $checklist = false, ?string $heading = null, bool $readOnly = false): void
    {
        abort_unless(AttachmentAccess::canViewOwner(auth()->user(), $record), 403);

        $this->ownerType = $record->getMorphClass();
        $this->ownerId = (int) $record->getKey();
        $this->only = array_values($only);
        $this->checklist = $checklist && $record instanceof Claim;
        $this->heading = $heading;
        $this->readOnly = $readOnly;
        $this->category = (string) (array_key_first($this->categories()) ?? 'other');
    }

    public function owner(): Model
    {
        $class = Relation::getMorphedModel($this->ownerType);
        abort_if($class === null, 404);

        return $class::query()->findOrFail($this->ownerId);
    }

    /** @return array<string, string> */
    public function categories(): array
    {
        $categories = collect(AttachmentCategory::cases())
            ->reject(fn (AttachmentCategory $c): bool => $c === AttachmentCategory::QuotePdf)
            ->mapWithKeys(fn (AttachmentCategory $c): array => [$c->value => $c->label()]);

        if ($this->ownerType === 'claim') {
            // Claim documents use the configurable document type keys as category.
            $categories = ClaimDocumentType::query()->active()->ordered()->pluck('name', 'key')->union($categories);
        }

        if ($this->only !== [] && ! $this->readOnly) {
            $categories = $categories->only($this->only);
        }

        return $categories->all();
    }

    public function selectCategory(string $category): void
    {
        if (array_key_exists($category, $this->categories())) {
            $this->category = $category;
        }
    }

    public function save(AttachmentService $service): void
    {
        $owner = $this->owner();
        abort_unless(! $this->readOnly && AttachmentAccess::canManage(auth()->user(), $owner), 403);

        $this->validate([
            'category' => ['required', 'string', 'in:'.implode(',', array_keys($this->categories()))],
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => AttachmentService::rules(),
        ], attributes: ['files' => 'fișiere', 'files.*' => 'fișier', 'category' => 'categorie']);

        foreach ($this->files as $file) {
            $service->store($owner, $file, $this->category, by: auth()->user());
        }

        $this->files = [];
        Notification::make()->title(__('crm.attachments.uploaded'))->success()->send();
    }

    public function delete(int $attachmentId, AttachmentService $service): void
    {
        $owner = $this->owner();
        abort_unless(! $this->readOnly && AttachmentAccess::canManage(auth()->user(), $owner), 403);

        // Ownership: the attachment must belong to this very record.
        $attachment = $owner->attachments()->whereKey($attachmentId)->firstOrFail();
        $service->delete($attachment);

        Notification::make()->title(__('crm.attachments.deleted'))->success()->send();
    }

    public function render(): View
    {
        $owner = $this->owner();
        abort_unless(AttachmentAccess::canViewOwner(auth()->user(), $owner), 403);

        $categories = $this->categories();
        $attachments = $owner->attachments()
            ->when($this->only !== [], fn ($q) => $q->whereIn('category', $this->only))
            ->with('uploader')->latest('id')->get();

        $labels = $categories + collect(AttachmentCategory::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();

        return view('filament.crm.attachments-panel', [
            'attachments' => $attachments,
            'categories' => $categories,
            'labels' => $labels,
            'canManage' => ! $this->readOnly && AttachmentAccess::canManage(auth()->user(), $owner),
            'required' => $this->checklist ? $owner->requiredDocumentTypes() : collect(),
            'present' => $attachments->pluck('category')->unique()->all(),
        ]);
    }
}
