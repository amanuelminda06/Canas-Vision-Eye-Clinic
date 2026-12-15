@extends('layouts.app')

@section('title', __('inventory.analyticsTitle'))

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-semibold text-slate-900">{{ __('inventory.analyticsTitle') }}</h1>
            <a href="{{ route('inventory.index') }}" class="btn-secondary">{{ __('common.back') }}</a>
        </div>

        <form method="get" action="{{ route('inventory.analytics') }}" class="card grid grid-cols-1 gap-2 p-3 sm:grid-cols-4">
            <div>
                <label class="label text-xs" for="from">{{ __('sales.from') }}</label>
                <input class="input-field text-sm" id="from" name="from" type="date" value="{{ $from }}">
            </div>
            <div>
                <label class="label text-xs" for="to">{{ __('sales.to') }}</label>
                <input class="input-field text-sm" id="to" name="to" type="date" value="{{ $to }}">
            </div>
            <div class="flex items-end gap-2 sm:col-span-2">
                <button type="submit" class="btn-secondary px-3 py-1.5 text-sm">{{ __('common.filter') }}</button>
                <a href="{{ route('inventory.analytics') }}" class="pb-1 text-xs text-slate-500 hover:text-slate-800">{{ __('common.clear') }}</a>
            </div>
        </form>

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            <section class="card overflow-hidden p-0">
                <h2 class="border-b border-brand-100 px-4 py-3 text-sm font-semibold text-slate-800">{{ __('inventory.byType') }}</h2>
                <table class="w-full text-sm">
                    <thead class="border-b border-brand-100 bg-brand-50/60 text-left text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-3 py-2">{{ __('inventory.type') }}</th>
                            <th class="px-3 py-2 text-right">{{ __('inventory.itemsSold') }}</th>
                            <th class="px-3 py-2 text-right">{{ __('inventory.salesValue') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($byType as $row)
                            <tr class="border-b border-brand-50 last:border-0">
                                <td class="px-3 py-2 font-medium">{{ $row['key'] }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ $row['items'] }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ format_money($row['total']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-8 text-center text-slate-500">{{ __('common.empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>

            <section class="card overflow-hidden p-0">
                <h2 class="border-b border-brand-100 px-4 py-3 text-sm font-semibold text-slate-800">{{ __('inventory.byBrand') }}</h2>
                <table class="w-full text-sm">
                    <thead class="border-b border-brand-100 bg-brand-50/60 text-left text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-3 py-2">{{ __('inventory.brand') }}</th>
                            <th class="px-3 py-2 text-right">{{ __('inventory.itemsSold') }}</th>
                            <th class="px-3 py-2 text-right">{{ __('inventory.salesValue') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($byBrand as $row)
                            <tr class="border-b border-brand-50 last:border-0">
                                <td class="px-3 py-2 font-medium">{{ $row['key'] }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ $row['items'] }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ format_money($row['total']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-8 text-center text-slate-500">{{ __('common.empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
        </div>
    </div>
@endsection
