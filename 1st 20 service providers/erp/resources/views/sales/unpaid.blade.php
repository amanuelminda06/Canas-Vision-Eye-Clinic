@extends('layouts.app')

@section('title', 'Unpaid lines')

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between">
        <h1 class="text-xl font-semibold text-slate-900">Unpaid lines</h1>
        <a href="{{ route('sales.index') }}" class="btn-secondary">Back to sales</a>
    </div>
    @if (session('actionError'))
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ __('sales.'.session('actionError')) }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ __('common.validationError') }}</div>
    @endif
    <div class="card overflow-x-auto p-0">
        <table class="w-full text-sm">
            <thead class="border-b border-brand-100 bg-brand-50/60 text-left text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-2">Patient</th>
                    <th class="px-3 py-2">Sale date</th>
                    <th class="px-3 py-2">Description</th>
                    <th class="px-3 py-2 text-right">Line total</th>
                    <th class="px-3 py-2 text-right">Paid</th>
                    <th class="px-3 py-2 text-right">Balance</th>
                    <th class="px-3 py-2">Settle</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($lines as $line)
                    <tr class="border-b border-brand-50 last:border-0">
                        <td class="px-3 py-2">{{ $line['patientName'] }}</td>
                        <td class="px-3 py-2 text-xs text-slate-500">{{ $line['saleDate']?->toDateTimeString() ?? '' }}</td>
                        <td class="px-3 py-2">{{ $line['description'] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ format_money($line['lineTotal']) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ format_money($line['paidAmount']) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ format_money($line['balance']) }}</td>
                        <td class="px-3 py-2">
                            <form method="POST" action="{{ route('sales.lines.pay', [$line['saleId'], $line['lineId']]) }}" class="flex items-center gap-1">
                                @csrf
                                <input type="number" step="0.01" min="0.01" max="{{ $line['balance'] }}" name="amount" class="input-field w-24 text-xs" placeholder="Amount" required>
                                <button type="submit" class="btn-secondary text-xs">Settle</button>
                            </form>
                        </td>
                        <td class="px-3 py-2"><a href="{{ route('sales.show', $line['saleId']) }}" class="text-brand-700 hover:underline">Open sale</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-8 text-center text-slate-500">No unpaid lines.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
