{{--
    Certificate or record of completion (M8.8 L7, D-253). Made on request from the stored record and never stored.
    Every value is escaped with {{ }}; the only image is the QR code, an SVG data URI made on the server.
--}}
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $c['title'] }}</title>
<style>
    @page { margin: 14mm; }
    body { font-family: "DejaVu Sans", sans-serif; color: #1a1a1a; font-size: 10pt; }
    .frame { border: 2pt solid #0f2d52; padding: 14mm 16mm; height: 150mm; position: relative; }
    .brand { font-size: 10pt; letter-spacing: 1pt; text-transform: uppercase; color: #0f2d52; margin: 0; }
    h1 { font-size: 26pt; color: #0f2d52; margin: 6mm 0 2mm 0; }
    .lead { font-size: 11pt; margin: 6mm 0 1mm 0; color: #333; }
    .name { font-size: 22pt; font-weight: bold; margin: 0 0 4mm 0; word-wrap: break-word; }
    .course { font-size: 15pt; font-weight: bold; margin: 0; word-wrap: break-word; }
    .meta { margin: 1mm 0; color: #333; }
    .foot { position: absolute; left: 16mm; right: 16mm; bottom: 12mm; }
    .foot td { vertical-align: bottom; font-size: 8.5pt; color: #333; }
    .ref { font-family: "DejaVu Sans Mono", monospace; font-size: 10pt; color: #1a1a1a; }
    .statement { margin-top: 3mm; padding: 2mm 3mm; border: 0.75pt solid #999; font-size: 8.5pt; }
</style>
</head>
<body>
<div class="frame">
    <p class="brand">Youth Talent Portal</p>
    <h1>{{ $c['title'] }}</h1>
    <p class="lead">This is to confirm that</p>
    <p class="name">{{ $c['holder_name'] }}</p>
    <p class="lead">{{ $c['kind'] === 'certificate' ? 'completed the course and passed its final quiz' : 'completed the course' }}</p>
    <p class="course">{{ $c['course_title'] }}</p>
    <p class="meta">Version {{ $c['version_no'] }} · Provided by {{ $c['provider_name'] }}</p>
    <p class="meta">Issued through Youth Talent Portal on {{ $c['issued_on'] }}</p>
    <table class="foot" width="100%">
        <tr>
            <td>
                <p class="meta">Reference: <span class="ref">{{ $c['reference'] }}</span></p>
                <p class="meta">Check it at {{ $c['verify_url'] }}</p>
                <p class="statement">{{ $c['statement'] }}</p>
            </td>
            <td width="34mm" align="right"><img src="{{ $c['qr'] }}" width="30mm" height="30mm" alt="QR code for the verification page"></td>
        </tr>
    </table>
</div>
</body>
</html>
