<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: "DejaVu Sans", Sarabun, sans-serif; font-size: 12px; color: #1f2937; margin: 24px; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        h2 { font-size: 15px; margin: 28px 0 8px; }
        p { margin: 0; color: #4b5563; }
        table { width: 100%; border-collapse: collapse; }
        td { border-bottom: 1px solid #d1d5db; padding: 7px 4px; }
        td.value { text-align: right; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p>{{ $from->toDateString() }} to {{ $to->toDateString() }}, generated {{ now()->format('Y-m-d H:i T') }}</p>
    @foreach ($sections as $heading => $rows)
        <h2>{{ $heading }}</h2>
        @if ($rows)
            <table>
                @foreach ($rows as $label => $value)
                    <tr><td>{{ $label }}</td><td class="value">{{ $value }}</td></tr>
                @endforeach
            </table>
        @else
            <p>Nothing in this period.</p>
        @endif
    @endforeach
</body>
</html>
