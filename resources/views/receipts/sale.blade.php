@php
    use App\Models\Setting;
    use App\Support\Money;
    use Picqer\Barcode\BarcodeGeneratorPNG;

    $settings ??= Setting::values();

    $qty = fn (int $thousandths) => rtrim(rtrim(number_format($thousandths / 1000, 3, '.', ''), '0'), '.');
    $date = fn ($value) => $value->copy()->timezone(config('app.display_timezone'))->format('d/m/Y H:i');
    // Wholesale saving per line, from the regular price stored at the sale (null on older and synced sales).
    $wholesale = fn ($item) => $item->list_price_cents !== null && $item->list_price_cents > $item->unit_price_cents
        ? (int) round(($item->list_price_cents - $item->unit_price_cents) * $item->quantity / 1000)
        : 0;
    $savings = $sale->items->sum($wholesale) + $sale->discount_cents;
    $barcode = base64_encode((new BarcodeGeneratorPNG)->getBarcode($sale->receipt_number, BarcodeGeneratorPNG::TYPE_CODE_128, 1, 40));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $sale->receipt_number }}</title>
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
        .cancelled { border: 2px solid #000; text-align: center; font-size: 14pt; font-weight: bold; padding: 4pt; margin: 4pt 0; }
    </style>
</head>
<body>
    <div class="center">
        @if ($settings['business_name'])<div class="title">{{ $settings['business_name'] }}</div>@endif
        <div class="{{ $settings['business_name'] ? 'bold' : 'title' }}">{{ $sale->store->name }}</div>
        @if ($sale->store->address)<div>{{ $sale->store->address }}</div>@endif
        @if ($sale->store->phone)<div>{{ __('receipts.phone') }}: {{ $sale->store->phone }}</div>@endif
        @if ($sale->store->tax_id)<div>{{ __('receipts.tax_id') }}: {{ $sale->store->tax_id }}</div>@endif
        @if ($settings['receipt_header'])<div style="margin-top: 4pt;">{!! nl2br(e($settings['receipt_header'])) !!}</div>@endif
    </div>

    <div class="rule"></div>

    <div class="bold">{{ $sale->receipt_number }}</div>
    <div>{{ $date($sale->sold_at) }}</div>
    <div>{{ __('receipts.register') }}: {{ $sale->register->code }}</div>
    <div>{{ __('receipts.cashier') }}: {{ $sale->user->name }}</div>
    @if ($sale->customer)<div>{{ __('receipts.customer') }}: {{ $sale->customer->name }}</div>@endif

    @if ($sale->status === 'cancelled')
        <div class="cancelled">
            {{ __('receipts.cancelled') }}
            <div style="font-size: 8pt; font-weight: normal;">
                {{ $sale->cancelled_at ? $date($sale->cancelled_at) : '' }}<br>
                {{ $sale->cancellation_reason }}
            </div>
        </div>
    @endif

    <div class="rule"></div>

    <table>
        @foreach ($sale->items as $item)
            <tr><td colspan="2" class="bold">{{ $item->product_name }}</td></tr>
            <tr>
                <td>{{ $qty($item->quantity) }} {{ $item->product ? __('units.'.$item->product->unit) : '' }} x {{ Money::format($item->unit_price_cents) }}@if ($wholesale($item) > 0) <s>{{ Money::format($item->list_price_cents) }}</s>@endif</td>
                <td class="right">{{ Money::format($item->line_total_cents) }}</td>
            </tr>
            @if ($wholesale($item) > 0)
                <tr><td colspan="2">{{ __('receipts.wholesale') }}</td></tr>
            @endif
            @if ($item->discount_cents > 0)
                <tr>
                    <td>{{ __('receipts.discount') }}</td>
                    <td class="right">-{{ Money::format($item->discount_cents) }}</td>
                </tr>
            @endif
        @endforeach
    </table>

    <div class="rule"></div>

    <table>
        <tr><td>{{ __('receipts.subtotal_before_tax') }}</td><td class="right">{{ Money::format($sale->total_cents - $sale->tax_cents) }}</td></tr>
        <tr><td>{{ __('receipts.tax') }}</td><td class="right">{{ Money::format($sale->tax_cents) }}</td></tr>
        <tr class="total"><td>{{ __('receipts.total') }}</td><td class="right">{{ Money::format($sale->total_cents) }}</td></tr>
        @if ($savings > 0)
            <tr><td>{{ __('receipts.savings') }}</td><td class="right">{{ Money::format($savings) }}</td></tr>
        @endif
    </table>

    <div class="rule"></div>

    <div class="bold">{{ __('receipts.payment') }}</div>
    <table>
        @foreach ($sale->payments as $payment)
            <tr>
                <td>{{ __('payment_methods.'.$payment->method) }}</td>
                <td class="right">{{ Money::format($payment->amount_cents) }}</td>
            </tr>
            @if ($payment->tendered_cents !== null)
                <tr><td>{{ __('receipts.tendered') }}</td><td class="right">{{ Money::format($payment->tendered_cents) }}</td></tr>
                <tr><td>{{ __('receipts.change') }}</td><td class="right">{{ Money::format($payment->change_cents) }}</td></tr>
            @endif
            @if ($payment->reference)
                <tr><td colspan="2">{{ __('receipts.reference') }}: {{ $payment->reference }}</td></tr>
            @endif
        @endforeach
    </table>

    <div class="rule"></div>

    <div class="center">
        <div>{!! $settings['receipt_footer'] ? nl2br(e($settings['receipt_footer'])) : e(__('receipts.thanks')) !!}</div>
        <img src="data:image/png;base64,{{ $barcode }}" alt="{{ $sale->receipt_number }}" style="margin-top: 6pt; width: 180pt; height: 40pt;">
        <div>{{ $sale->receipt_number }}</div>
    </div>
</body>
</html>
