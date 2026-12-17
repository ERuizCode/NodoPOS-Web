@extends('reports.layout')
@php
    use App\Support\Money;

    $t = $data['totals'];
    $qty = fn (int $thousandths) => rtrim(rtrim(number_format($thousandths / 1000, 3, '.', ''), '0'), '.');
    $percent = fn (int $bp) => number_format($bp / 100, 2).'%';
@endphp
@section('table')
    <table>
        <thead>
            <tr>
                <th>{{ __('reports.product') }}</th>
                <th class="right">{{ __('reports.quantity') }}</th>
                <th class="right">{{ __('reports.amount') }}</th>
                <th class="right">{{ __('reports.share') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['rows'] as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td class="right">{{ $qty($row['quantity']) }} {{ $row['unit'] ? __('units.'.$row['unit']) : '' }}</td>
                    <td class="right">{{ Money::format($row['amount_cents']) }}</td>
                    <td class="right">{{ $percent($row['share_bp']) }}</td>
                </tr>
            @endforeach
            <tr class="totals">
                <td colspan="2">{{ __('reports.totals') }}</td>
                <td class="right">{{ Money::format($t['amount_cents']) }}</td>
                <td class="right">{{ $percent($t['share_bp']) }}</td>
            </tr>
        </tbody>
    </table>
@endsection
