<div>
    @include('filament.crm.partials.styles')

    <x-filament::section :heading="$heading ?? __('crm.attachments.title')">
        @if ($this->checklist)
            <div style="margin-bottom: 1rem;">
                <div class="crm-between" style="margin-bottom: .5rem;">
                    <strong>{{ __('crm.attachments.checklist') }}</strong>
                    @php $missingCount = $required->reject(fn ($type) => in_array($type->key, $present, true))->count(); @endphp
                    @if ($missingCount === 0)
                        <span class="crm-ok">{{ __('crm.attachments.all_present') }}</span>
                    @else
                        <span class="crm-miss">{{ __('crm.attachments.missing_count', ['count' => $missingCount]) }}</span>
                    @endif
                </div>
                <ul class="crm-checklist">
                    @foreach ($required as $type)
                        @php $has = in_array($type->key, $present, true); @endphp
                        <li wire:key="doc-{{ $type->key }}">
                            <span>
                                <span class="{{ $has ? 'crm-ok' : 'crm-miss' }}">{{ $has ? '✓' : '✗' }}</span>
                                {{ $type->name }}
                                <span class="crm-muted">– {{ $has ? __('crm.attachments.present') : __('crm.attachments.missing') }}</span>
                            </span>
                            @if ($canManage)
                                <button type="button" class="crm-link" style="background:none;border:0;cursor:pointer;" wire:click="selectCategory('{{ $type->key }}')">
                                    {{ __('crm.attachments.upload_for') }}
                                </button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($canManage)
            <form wire:submit="save" style="margin-bottom: 1rem;">
                <div class="crm-row">
                    <label>
                        <span class="crm-muted">{{ __('crm.attachments.category') }}</span><br>
                        <select wire:model="category" class="crm-select">
                            @foreach ($categories as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="crm-filebtn">
                        {{ __('crm.attachments.upload') }}
                        <input type="file" wire:model="files" multiple accept="image/*,application/pdf,.doc,.docx,.xls,.xlsx,.txt">
                    </label>
                    {{-- Phone camera: `capture` opens the rear camera directly on mobile browsers. --}}
                    <label class="crm-filebtn">
                        {{ __('crm.attachments.take_photo') }}
                        <input type="file" wire:model="files" accept="image/*" capture="environment">
                    </label>
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="files,save" :disabled="count($files) === 0">
                        {{ __('crm.attachments.save') }}
                    </x-filament::button>
                </div>
                <div class="crm-muted" style="margin-top:.375rem;">
                    <span wire:loading wire:target="files">{{ __('crm.attachments.uploading') }}</span>
                    @if (count($files) > 0)
                        <span wire:loading.remove wire:target="files">{{ __('crm.attachments.selected', ['count' => count($files)]) }}</span>
                    @else
                        <span wire:loading.remove wire:target="files">{{ __('crm.attachments.hint') }}</span>
                    @endif
                </div>
                @error('files') <div class="crm-error">{{ $message }}</div> @enderror
                @error('files.*') <div class="crm-error">{{ $message }}</div> @enderror
                @error('category') <div class="crm-error">{{ $message }}</div> @enderror
            </form>
        @endif

        @if ($attachments->isEmpty())
            <p class="crm-muted">{{ __('crm.attachments.empty') }}</p>
        @else
            <div class="crm-grid">
                @foreach ($attachments as $attachment)
                    <div class="crm-card" wire:key="att-{{ $attachment->id }}">
                        <a href="{{ route('crm.attachments.download', $attachment) }}" target="_blank" rel="noopener">
                            @if ($attachment->isImage())
                                <img class="crm-thumb" loading="lazy" alt="{{ $attachment->original_name }}"
                                     src="{{ route('crm.attachments.thumbnail', $attachment) }}">
                            @else
                                <span class="crm-file-icon">{{ strtoupper(pathinfo($attachment->original_name, PATHINFO_EXTENSION) ?: 'FIȘIER') }}</span>
                            @endif
                        </a>
                        <span class="crm-name" title="{{ $attachment->original_name }}">{{ $attachment->original_name }}</span>
                        <span class="crm-muted">{{ $labels[$attachment->category] ?? $attachment->category }}</span><br>
                        <span class="crm-muted">{{ $attachment->created_at?->format('d.m.Y H:i') }}@if ($attachment->uploader) · {{ $attachment->uploader->name }}@endif</span>
                        @if ($attachment->category !== \App\Enums\AttachmentCategory::QuotePdf->value && ($canShare || $attachment->is_customer_visible))
                            <div class="crm-between" style="margin-top:.375rem;">
                                <span class="{{ $attachment->is_customer_visible ? 'crm-ok' : 'crm-muted' }}">
                                    {{ $attachment->is_customer_visible ? __('crm.attachments.visible_to_customer') : __('crm.attachments.hidden_from_customer') }}
                                </span>
                                @if ($canShare)
                                    <button type="button" class="crm-link" style="background:none;border:0;cursor:pointer;padding:0;"
                                            wire:click="toggleCustomerVisible({{ $attachment->id }})" wire:loading.attr="disabled"
                                            aria-pressed="{{ $attachment->is_customer_visible ? 'true' : 'false' }}">
                                        {{ $attachment->is_customer_visible ? __('crm.attachments.hide_from_customer') : __('crm.attachments.show_to_customer') }}
                                    </button>
                                @endif
                            </div>
                        @endif
                        <div class="crm-between" style="margin-top:.375rem;">
                            <a class="crm-link" href="{{ route('crm.attachments.download', ['attachment' => $attachment, 'download' => 1]) }}">{{ __('crm.attachments.download') }}</a>
                            @if ($canManage)
                                <button type="button" class="crm-danger" wire:click="delete({{ $attachment->id }})"
                                        wire:confirm="{{ __('crm.attachments.delete_confirm') }}">{{ __('crm.attachments.delete') }}</button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</div>
