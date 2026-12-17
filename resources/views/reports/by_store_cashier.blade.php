@extends('reports.layout')
@php
    use App\Support\Money;

    $t = $data['totals'];
@endphp
@section('table')
    <table>
        <thead>
            <tr>
                <th>{{ __('reports.store') }}</th>
                <th>{{ __('reports.cashier') }}</th>
                <th class="right">{{ __('reports.tickets') }}</th>
                <th class="right">{{ __('reports.total') }}</th>
                <th class="right">{{ __('reports.average') }}</th>
                <th class="right">{{ __('reports.cash') }}</th>
                <th class="right">{{ __('reports.card') }}</th>
                <th class="right">{{ __('reports.transfer') }}</th>
                <th class="right">{{ __('reports.credit') }}</th>
                <th class="right">{{ __('reports.returns_amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['rows'] as $row)
                <tr>
                    <td>{{ $row['store_code'] }} - {{ $row['store_name'] }}</td>
                    <td>{{ $row['cashier'] }}</td>
                    <td class="right">{{ $row['tickets'] }}</td>
                    <td class="right">{{ Money::format($row['total_cents']) }}</td>
                    <td class="right">{{ Money::format($row['average_cents']) }}</td>
                    <td class="right">{{ Money::format($row['cash_cents']) }}</td>
                    <td class="right">{{ Money::format($row['card_cents']) }}</td>
                    <td class="right">{{ Money::format($row['transfer_cents']) }}</td>
                    <td class="right">{{ Money::format($row['credit_cents']) }}</td>
                    <td class="right">{{ Money::format($row['returns_cents']) }}</td>
                </tr>
            @endforeach
            <tr class="totals">
                <td colspan="2">{{ __('reports.totals') }}</td>
                <td class="right">{{ $t['tickets'] }}</td>
                <td class="right">{{ Money::format($t['total_cents']) }}</td>
                <td class="right">{{ Money::format($t['average_cents']) }}</td>
                <td class="right">{{ Money::format($t['cash_cents']) }}</td>
                <td class="right">{{ Money::format($t['card_cents']) }}</td>
                <td class="right">{{ Money::format($t['transfer_cents']) }}</td>
                <td class="right">{{ Money::format($t['credit_cents']) }}</td>
                <td class="right">{{ Money::format($t['returns_cents']) }}</td>
            </tr>
        </tbody>
    </table>
@endsection
