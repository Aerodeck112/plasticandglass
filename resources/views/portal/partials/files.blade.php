@if ($files->isEmpty())
    <p class="pg-hint">{{ $empty }}</p>
@else
    <ul class="pg-portal__files">
        @foreach ($files as $file)
            <li>
                @if ($file->isImage())
                    <a href="{{ route('portal.documents.download', ['attachment' => $file->id, 'inline' => 1]) }}" target="_blank" rel="noopener">
                        <img src="{{ route('portal.documents.download', ['attachment' => $file->id, 'inline' => 1]) }}" alt="{{ $file->original_name }}" loading="lazy" width="160" height="120">
                    </a>
                @endif
                <span class="pg-portal__file-name">{{ $file->original_name }}</span>
                <span class="pg-hint">{{ $file->category_label }} · {{ __('portal.documents.added', ['date' => $file->created_at?->format('d.m.Y')]) }}</span>
                <a class="pg-btn pg-btn--quiet pg-btn--sm" href="{{ route('portal.documents.download', ['attachment' => $file->id]) }}">{{ __('portal.documents.download') }}</a>
            </li>
        @endforeach
    </ul>
@endif
