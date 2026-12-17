@extends('reports.layout')
@php
    use App\Support\Money;
    use Illuminate\Support\Carbon;

    $t = $data['totals'];
    $date = fn (string $value) => Carbon::parse($value)->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
@endphp
@section('table')
    <table>
        <thead>
            <tr>
                <th>{{ __('reports.closed_at') }}</th>
                <th>{{ __('reports.register') }}</th>
                <th>{{ __('reports.cashier') }}</th>
                <th class="right">{{ __('reports.opening_float') }}</th>
                <th class="right">{{ __('reports.expected') }}</th>
                <th class="right">{{ __('reports.counted') }}</th>
                <th class="right">{{ __('reports.difference') }}</th>
                <th class="right">{{ __('reports.sales_total') }}</th>
                <th class="right">{{ __('reports.cash') }}</th>
                <th class="right">{{ __('reports.card') }}</th>
                <th class="right">{{ __('reports.transfer') }}</th>
                <th class="right">{{ __('reports.cash_in') }}</th>
                <th class="right">{{ __('reports.cash_out') }}</th>
                <th class="right">{{ __('reports.refunds') }}</th>
                <th class="right">{{ __('reports.credit_payments') }}</th>
                <th>{{ __('reports.notes') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['rows'] as $row)
                <tr>
                    <td>{{ $date($row['closed_at']) }}</td>
                    <td>{{ $row['store_code'] }} / {{ $row['register_code'] }}</td>
                    <td>{{ $row['cashier'] }}</td>
                    <td class="right">{{ Money::format($row['opening_float_cents']) }}</td>
                    <td class="right">{{ Money::format($row['expected_cash_cents']) }}</td>
                    <td class="right">{{ Money::format($row['counted_cash_cents']) }}</td>
                    <td class="right">{{ Money::format($row['difference_cents']) }}</td>
                    <td class="right">{{ Money::format($row['sales_total_cents']) }}</td>
                    <td class="right">{{ Money::format($row['cash_total_cents']) }}</td>
                    <td class="right">{{ Money::format($row['card_total_cents']) }}</td>
                    <td class="right">{{ Money::format($row['transfer_total_cents']) }}</td>
                    <td class="right">{{ Money::format($row['cash_in_cents']) }}</td>
                    <td class="right">{{ Money::format($row['cash_out_cents']) }}</td>
                    <td class="right">{{ Money::format($row['refunds_cents']) }}</td>
                    <td class="right">{{ Money::format($row['credit_payments_cents']) }}</td>
                    <td>{{ $row['notes'] }}</td>
                </tr>
            @endforeach
            <tr class="totals">
                <td colspan="3">{{ __('reports.totals') }}</td>
                <td class="right">{{ Money::format($t['opening_float_cents']) }}</td>
                <td class="right">{{ Money::format($t['expected_cash_cents']) }}</td>
                <td class="right">{{ Money::format($t['counted_cash_cents']) }}</td>
                <td class="right">{{ Money::format($t['difference_cents']) }}</td>
                <td class="right">{{ Money::format($t['sales_total_cents']) }}</td>
                <td class="right">{{ Money::format($t['cash_total_cents']) }}</td>
                <td class="right">{{ Money::format($t['card_total_cents']) }}</td>
                <td class="right">{{ Money::format($t['transfer_total_cents']) }}</td>
                <td class="right">{{ Money::format($t['cash_in_cents']) }}</td>
                <td class="right">{{ Money::format($t['cash_out_cents']) }}</td>
                <td class="right">{{ Money::format($t['refunds_cents']) }}</td>
                <td class="right">{{ Money::format($t['credit_payments_cents']) }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>
@endsection
