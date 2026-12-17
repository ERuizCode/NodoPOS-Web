@extends('reports.layout')
@php
    use App\Support\Money;

    $t = $data['totals'];
    $rows = array_reverse($data['rows']);
@endphp
@section('table')
    <table>
        <thead>
            <tr>
                <th>{{ __('reports.date') }}</th>
                <th class="right">{{ __('reports.tickets') }}</th>
                <th class="right">{{ __('reports.subtotal') }}</th>
                <th class="right">{{ __('reports.discount') }}</th>
                <th class="right">{{ __('reports.tax') }}</th>
                <th class="right">{{ __('reports.total') }}</th>
                <th class="right">{{ __('reports.cancelled') }}</th>
                <th class="right">{{ __('reports.cancelled_amount') }}</th>
                <th class="right">{{ __('reports.returns_count') }}</th>
                <th class="right">{{ __('reports.returns_amount') }}</th>
                <th class="right">{{ __('reports.net') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td class="right">{{ $row['tickets'] }}</td>
                    <td class="right">{{ Money::format($row['subtotal_cents']) }}</td>
                    <td class="right">{{ Money::format($row['discount_cents']) }}</td>
                    <td class="right">{{ Money::format($row['tax_cents']) }}</td>
                    <td class="right">{{ Money::format($row['total_cents']) }}</td>
                    <td class="right">{{ $row['cancelled_count'] }}</td>
                    <td class="right">{{ Money::format($row['cancelled_cents']) }}</td>
                    <td class="right">{{ $row['returns_count'] }}</td>
                    <td class="right">{{ Money::format($row['returns_cents']) }}</td>
                    <td class="right">{{ Money::format($row['net_cents']) }}</td>
                </tr>
            @endforeach
            <tr class="totals">
                <td>{{ __('reports.totals') }}</td>
                <td class="right">{{ $t['tickets'] }}</td>
                <td class="right">{{ Money::format($t['subtotal_cents']) }}</td>
                <td class="right">{{ Money::format($t['discount_cents']) }}</td>
                <td class="right">{{ Money::format($t['tax_cents']) }}</td>
                <td class="right">{{ Money::format($t['total_cents']) }}</td>
                <td class="right">{{ $t['cancelled_count'] }}</td>
                <td class="right">{{ Money::format($t['cancelled_cents']) }}</td>
                <td class="right">{{ $t['returns_count'] }}</td>
                <td class="right">{{ Money::format($t['returns_cents']) }}</td>
                <td class="right">{{ Money::format($t['net_cents']) }}</td>
            </tr>
        </tbody>
    </table>
@endsection
