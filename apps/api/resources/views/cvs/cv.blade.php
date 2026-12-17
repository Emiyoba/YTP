{{--
    CV PDF template (M2 Stage 7, D-090, D-094): Classic and Modern, single column, no photos.
    Every value is escaped with {{ }}; no user HTML is ever rendered. No images, no remote
    resources, no scripts. Fonts are DejaVu (bundled with dompdf) for wide Unicode coverage.
--}}
@php
    $modern = ($cv['template'] ?? 'classic') === 'modern';
    $accent = $modern ? '#0f5c7a' : '#111111';
    $period = function (?string $start, ?string $end, bool $current = false): string {
        $fmt = fn (?string $m) => $m ? \Illuminate\Support\Carbon::createFromFormat('Y-m', $m)->format('M Y') : null;
        $from = $fmt($start);
        $to = $current ? 'Present' : $fmt($end);
        return trim(implode(' – ', array_filter([$from, $to])));
    };
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $cv['contact']['name'] ?? 'CV' }}</title>
<style>
    @page { margin: 18mm 16mm 20mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; line-height: 1.4; color: #1a1a1a; }
    h1 { font-size: 20pt; margin: 0 0 2pt 0; color: {{ $accent }}; word-wrap: break-word; }
    .headline { font-size: 11pt; margin: 0 0 4pt 0; color: #333; }
    .contact { font-size: 9pt; color: #444; margin-bottom: 10pt; word-wrap: break-word; }
    h2 {
        font-size: 11pt; margin: 12pt 0 5pt 0; padding-bottom: 2pt;
        text-transform: uppercase; letter-spacing: 0.5pt; color: {{ $accent }};
        border-bottom: {{ $modern ? '1.5pt solid '.$accent : '0.75pt solid #111' }};
        page-break-after: avoid;
    }
    .summary { margin: 0 0 4pt 0; white-space: pre-line; }
    .item { margin: 0 0 7pt 0; page-break-inside: avoid; }
    .item-title { font-weight: bold; word-wrap: break-word; }
    .meta { color: #555; font-size: 9pt; }
    .text { margin-top: 2pt; white-space: pre-line; word-wrap: break-word; }
    .inline-list { margin: 0; }
    .url { color: #333; font-size: 9pt; word-wrap: break-word; }
</style>
</head>
<body>
    <h1>{{ $cv['contact']['name'] ?? '' }}</h1>
    @if (! empty($cv['headline']))
        <p class="headline">{{ $cv['headline'] }}</p>
    @endif
    @php($contact = array_filter([$cv['contact']['email'] ?? null, $cv['contact']['phone'] ?? null, $cv['contact']['location'] ?? null]))
    @if ($contact !== [])
        <div class="contact">{{ implode('  ·  ', $contact) }}</div>
    @endif

    @if (! empty($cv['summary']))
        <h2>Profile</h2>
        <p class="summary">{{ $cv['summary'] }}</p>
    @endif

    @foreach ($cv['sections'] as $section)
        <h2>{{ $section['title'] }}</h2>
        @if (! empty($section['on_request']))
            <p class="summary">References available on request.</p>
        @endif
        @foreach ($section['items'] as $item)
            @switch($section['key'])
                @case('experience')
                    <div class="item">
                        <div class="item-title">{{ $item['title'] }}@if (! empty($item['organisation'])), {{ $item['organisation'] }}@endif</div>
                        <div class="meta">{{ implode(' · ', array_filter([$item['type'] ?? null, $item['location'] ?? null, $period($item['start'] ?? null, $item['end'] ?? null, (bool) ($item['current'] ?? false))])) }}</div>
                        @if (! empty($item['description']))<div class="text">{{ $item['description'] }}</div>@endif
                    </div>
                    @break
                @case('education')
                    <div class="item">
                        <div class="item-title">{{ $item['qualification'] }}@if (! empty($item['field_of_study'])) in {{ $item['field_of_study'] }}@endif</div>
                        <div class="meta">{{ implode(' · ', array_filter([$item['institution'] ?? null, $item['location'] ?? null, $period($item['start'] ?? null, $item['end'] ?? null), $item['status'] ?? null])) }}</div>
                        @if (! empty($item['grade']))<div class="meta">Result: {{ $item['grade'] }}</div>@endif
                        @if (! empty($item['description']))<div class="text">{{ $item['description'] }}</div>@endif
                    </div>
                    @break
                @case('certifications')
                    <div class="item">
                        <div class="item-title">{{ $item['name'] }}</div>
                        <div class="meta">{{ implode(' · ', array_filter([$item['issuer'] ?? null, $item['issued_on'] ? 'Issued '.$period($item['issued_on'], null) : null, $item['expires_on'] ? 'Expires '.$period($item['expires_on'], null) : null, $item['credential_id'] ? 'ID '.$item['credential_id'] : null, ! empty($item['issued_through_ytp']) ? 'Issued through YTP, verifiable' : null])) }}</div>
                        @if (! empty($item['credential_url']))<div class="url">{{ $item['credential_url'] }}</div>@endif
                    </div>
                    @break
                @case('skills')
                    <div class="item"><span class="item-title">{{ $item['name'] }}</span>@if (! empty($item['proficiency'])) <span class="meta">— {{ implode(', ', array_filter([$item['proficiency'], $item['experience'] ?? null])) }}</span>@endif</div>
                    @break
                @case('languages')
                    <div class="item"><span class="item-title">{{ $item['name'] }}</span> <span class="meta">— {{ $item['level'] }}</span></div>
                    @break
                @case('projects')
                    <div class="item">
                        <div class="item-title">{{ $item['title'] }}</div>
                        <div class="meta">{{ implode(' · ', array_filter([$item['type'] ?? null, $item['role'] ?? null, $period($item['start'] ?? null, $item['end'] ?? null)])) }}</div>
                        @if (! empty($item['description']))<div class="text">{{ $item['description'] }}</div>@endif
                        @if (! empty($item['url']))<div class="url">{{ $item['url'] }}</div>@endif
                    </div>
                    @break
                @case('referees')
                    <div class="item">
                        <div class="item-title">{{ $item['name'] }}</div>
                        <div class="meta">{{ implode(' · ', array_filter([$item['job_title'] ?? null, $item['organisation'] ?? null, $item['relationship'] ?? null])) }}</div>
                        <div class="meta">{{ implode('  ·  ', array_filter([$item['phone'] ?? null, $item['email'] ?? null])) }}</div>
                    </div>
                    @break
                @case('links')
                    <div class="item"><span class="item-title">{{ $item['label'] }}</span> <span class="meta">({{ $item['kind'] }})</span> <span class="url">{{ $item['url'] }}</span></div>
                    @break
            @endswitch
        @endforeach
    @endforeach
</body>
</html>
