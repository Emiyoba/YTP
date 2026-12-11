{{--
    End-of-mentorship summary (M7.5b §4.5, H28, D-161). Every value is escaped with {{ }}; no user HTML, no
    images, no remote resources, no scripts. Never private notes, unshared reflections or meeting links.
--}}
@php
    $mentorLine = 'Mentor: '.$s['mentor'].($s['organisation'] ? ' · through '.$s['organisation'] : '');
    $sessionsLine = $s['sessions_held'].' '.($s['sessions_held'] === 1 ? 'session' : 'sessions').' took place'
        .($s['sessions_held'] > 0 ? ': '.implode(', ', $s['session_dates']) : '').'.';
    $actionsLine = $s['actions_done'].' action '.($s['actions_done'] === 1 ? 'item was' : 'items were').' completed.';
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Mentorship summary</title>
<style>
    @page { margin: 18mm 16mm 20mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; line-height: 1.4; color: #1a1a1a; }
    h1 { font-size: 18pt; margin: 0 0 4pt 0; color: #0f5c7a; }
    h2 { font-size: 11pt; margin: 12pt 0 5pt 0; padding-bottom: 2pt; text-transform: uppercase; letter-spacing: 0.5pt; color: #0f5c7a; border-bottom: 1pt solid #0f5c7a; }
    .meta { color: #444; margin: 0 0 2pt 0; word-wrap: break-word; }
    ul { margin: 0 0 4pt 14pt; padding: 0; }
    li { margin: 0 0 2pt 0; word-wrap: break-word; }
    .note { margin-top: 16pt; padding: 6pt 8pt; border: 0.75pt solid #999; font-size: 9pt; color: #333; }
</style>
</head>
<body>
<h1>Mentorship summary</h1>
<p class="meta">Mentee: {{ $s['mentee'] }}</p>
<p class="meta">{{ $mentorLine }}</p>
<p class="meta">From {{ $s['started_at'] }} to {{ $s['ended_at'] }} ({{ $s['status'] }})</p>

<h2>Goals and milestones achieved</h2>
@forelse ($s['goals'] as $goal)
    <p><strong>{{ $goal['title'] }}</strong></p>
    @if (count($goal['achieved']) > 0)
        <ul>
            @foreach ($goal['achieved'] as $ms)
                <li>{{ $ms['title'] }}{{ $ms['on'] ? ' ('.$ms['on'].')' : '' }}</li>
            @endforeach
        </ul>
    @else
        <p class="meta">No milestones confirmed.</p>
    @endif
@empty
    <p class="meta">No goals were agreed.</p>
@endforelse

<h2>Sessions</h2>
<p>{{ $sessionsLine }}</p>
<p>{{ $actionsLine }}</p>

<p class="note">{{ $s['disclaimer'] }}</p>
</body>
</html>
