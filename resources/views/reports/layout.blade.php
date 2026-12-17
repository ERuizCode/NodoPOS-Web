<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 28pt; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; color: #000; }
        h1 { font-size: 14pt; margin: 0 0 2pt; }
        .app { font-size: 9pt; color: #555; }
        .meta { margin: 6pt 0 10pt; line-height: 1.5; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { border-bottom: 1px solid #ccc; padding: 3pt 4pt; text-align: left; vertical-align: top; }
        th { background: #eee; font-weight: bold; }
        .right { text-align: right; }
        tfoot td, .totals td { font-weight: bold; border-top: 2px solid #000; }
    </style>
</head>
<body>
    <div class="app">{{ config('app.name') }}</div>
    <h1>{{ $title }}</h1>
    <div class="meta">
        {{ __('reports.store') }}: {{ $storeLabel }}<br>
        {{ __('reports.range') }}: {{ $from }} &ndash; {{ $to }}<br>
        {{ __('reports.generated_at') }}: {{ $generatedAt }} &middot; {{ __('reports.generated_by') }}: {{ $userName }}
    </div>
    @yield('table')
</body>
</html>
