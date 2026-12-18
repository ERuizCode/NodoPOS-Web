@php
    use App\Models\Setting;
    use App\Support\Money;

    $settings ??= Setting::values();

    $qty = fn (int $thousandths) => rtrim(rtrim(number_format($thousandths / 1000, 3, '.', ''), '0'), '.');
    $date = fn ($value) => $value->copy()->timezone(config('app.display_timezone'))->format('d/m/Y H:i');
    $taxGroups = $saleReturn->items->groupBy(fn ($item) => $item->saleItem->tax_rate)->sortKeys();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $saleReturn->sale->receipt_number }}</title>
    <style>
        @page { margin: 8pt; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; color: #000; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1pt 0; }
        .right { text-align: right; }
        .center { text-align: center; }
        .bold { font-weight: bold; }
        .rule { border-top: 1px dashed #000; margin: 4pt 0; }
        .title { font-size: 11pt; font-weight: bold; }
        .total { font-size: 11pt; font-weight: bold; }
    </style>
</head>
<body>
    <div class="center">
        @if ($settings['business_name'])<div class="title">{{ $settings['business_name'] }}</div>@endif
        <div class="{{ $settings['business_name'] ? 'bold' : 'title' }}">{{ $saleReturn->store->name }}</div>
        @if ($saleReturn->store->address)<div>{{ $saleReturn->store->address }}</div>@endif
        @if ($saleReturn->store->phone)<div>{{ __('receipts.phone') }}: {{ $saleReturn->store->phone }}</div>@endif
        @if ($saleReturn->store->tax_id)<div>{{ __('receipts.tax_id') }}: {{ $saleReturn->store->tax_id }}</div>@endif
        @if ($settings['receipt_header'])<div style="margin-top: 4pt;">{!! nl2br(e($settings['receipt_header'])) !!}</div>@endif
    </div>

    <div class="rule"></div>

    <div class="bold">{{ __('receipts.return_title') }}</div>
    <div>{{ $date($saleReturn->returned_at) }}</div>
    <div>{{ __('receipts.original_receipt') }}: {{ $saleReturn->sale->receipt_number }}</div>
    <div>{{ __('receipts.register') }}: {{ $saleReturn->register->code }}</div>
    <div>{{ __('receipts.cashier') }}: {{ $saleReturn->user->name }}</div>

    <div class="rule"></div>

    <table>
        @foreach ($saleReturn->items as $item)
            <tr><td colspan="2" class="bold">{{ $item->saleItem->product_name }}</td></tr>
            <tr>
                <td>{{ $qty($item->quantity) }} x {{ Money::format($item->saleItem->unit_price_cents) }}</td>
                <td class="right">{{ Money::format($item->total_cents) }}</td>
            </tr>
        @endforeach
    </table>

    <div class="rule"></div>

    <table>
        <tr class="total"><td>{{ __('receipts.refund_total') }}</td><td class="right">{{ Money::format($saleReturn->total_cents) }}</td></tr>
        @if ($saleReturn->credit_cents > 0)
            <tr><td>{{ __('receipts.refund_to_credit') }}</td><td class="right">{{ Money::format($saleReturn->credit_cents) }}</td></tr>
        @endif
    </table>

    <div class="rule"></div>

    <div class="bold">{{ __('receipts.tax_included') }}</div>
    <table>
        @foreach ($taxGroups as $rate => $group)
            <tr>
                @if ((int) $rate === 0)
                    <td>{{ __('receipts.exempt') }}</td>
                    <td class="right">{{ Money::format((int) $group->sum('total_cents')) }}</td>
                @else
                    <td>{{ rtrim(rtrim(number_format($rate / 100, 2, '.', ''), '0'), '.') }}%</td>
                    <td class="right">{{ Money::format((int) $group->sum('tax_cents')) }}</td>
                @endif
            </tr>
        @endforeach
    </table>

    <div class="rule"></div>

    <div><span class="bold">{{ __('receipts.reason') }}:</span> {{ $saleReturn->reason }}</div>

    <div class="rule"></div>

    @if ($settings['receipt_footer'])<div class="center">{!! nl2br(e($settings['receipt_footer'])) !!}</div>@endif
</body>
</html>
