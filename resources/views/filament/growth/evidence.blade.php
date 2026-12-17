<div>
    @include('filament.growth.partials.styles')

    @if ($evidence === [])
        <p class="gr-muted">Nu există dovezi înregistrate pentru acest prospect.</p>
    @else
        <div class="gr-scroll">
            <table class="gr-table">
                <thead>
                    <tr><th>Tip</th><th>Informație</th><th>Sursă</th><th>Verificat la</th></tr>
                </thead>
                <tbody>
                    @foreach ($evidence as $item)
                        @php
                            $type = (string) ($item['type'] ?? '');
                            $typeKey = 'growth.evidence.types.'.$type;
                            $url = (string) ($item['source_url'] ?? '');
                            $isLink = (bool) preg_match('#^https?://#i', $url);
                            $verified = $item['verified_at'] ?? null;
                        @endphp
                        <tr>
                            <td>{{ \Illuminate\Support\Facades\Lang::has($typeKey) ? __($typeKey) : $type }}</td>
                            <td>
                                @if (filled($item['label'] ?? null))<span class="gr-muted">{{ $item['label'] }}</span><br>@endif
                                {{ is_scalar($item['value'] ?? null) ? $item['value'] : '' }}
                            </td>
                            <td>
                                @if ($isLink)
                                    <a class="gr-link" href="{{ $url }}" target="_blank" rel="noopener noreferrer nofollow">{{ \Illuminate\Support\Str::limit($url, 70) }}</a>
                                @elseif ($url !== '')
                                    {{ $url }}
                                @else
                                    –
                                @endif
                            </td>
                            <td>
                                @if ($verified)
                                    {{ rescue(fn () => \Illuminate\Support\Carbon::parse($verified)->timezone(config('app.timezone'))->format('d.m.Y H:i'), '–', false) }}
                                @else
                                    –
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
