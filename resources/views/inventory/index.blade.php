@extends('layouts.app')

@section('title', __('inventory.title'))

@php
    use App\Models\InventoryItem;

    $statusPill = function (string $status): string {
        return match ($status) {
            InventoryItem::STATUS_DAMAGED => 'bg-red-100 text-red-700',
            InventoryItem::STATUS_EXPIRED => 'bg-amber-100 text-amber-800',
            default => 'bg-emerald-100 text-emerald-700',
        };
    };
@endphp

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-semibold text-slate-900">{{ __('inventory.title') }}</h1>
            <div class="flex items-center gap-2">
                @if ($isOwner)
                    <a href="{{ route('inventory.analytics') }}" class="btn-secondary">{{ __('inventory.analytics') }}</a>
                    <a href="{{ route('inventory.lists') }}" class="btn-secondary">{{ __('inventory.lists') }}</a>
                @endif
                <a href="{{ route('inventory.create') }}" class="btn-primary">{{ __('inventory.registerItem') }}</a>
            </div>
        </div>

        <form method="get" action="{{ route('inventory.index') }}" class="card grid grid-cols-1 gap-2 p-3 sm:grid-cols-4">
            <div class="sm:col-span-2">
                <label class="label text-xs" for="q">{{ __('common.search') }}</label>
                <input class="input-field text-sm" id="q" name="q" type="search" maxlength="100"
                       value="{{ $filters['q'] }}" placeholder="{{ __('inventory.searchPlaceholder') }}">
            </div>
            <div>
                <label class="label text-xs" for="categoryId">{{ __('inventory.category') }}</label>
                <select class="input-field text-sm" id="categoryId" name="categoryId">
                    <option value="">{{ __('common.all') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category['id'] }}" @selected($filters['categoryId'] === $category['id'])>{{ $category['path'] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label text-xs" for="status">{{ __('common.status') }}</label>
                <select class="input-field text-sm" id="status" name="status">
                    <option value="" @selected($filters['status'] === '')>{{ __('common.all') }}</option>
                    @foreach (InventoryItem::STATUSES as $status)
                        <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ __('inventory.status'.$status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-2 sm:col-span-4">
                <button type="submit" class="btn-secondary px-3 py-1.5 text-sm">{{ __('common.filter') }}</button>
                <a href="{{ route('inventory.index') }}" class="pb-1 text-xs text-slate-500 hover:text-slate-800">{{ __('common.clear') }}</a>
            </div>
        </form>

        <div class="card overflow-hidden p-0">
            <table class="w-full text-sm">
                <thead class="border-b border-brand-100 bg-brand-50/60 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-3 py-2">{{ __('inventory.name') }}</th>
                        <th class="px-3 py-2">{{ __('inventory.itemCode') }}</th>
                        <th class="px-3 py-2">{{ __('inventory.category') }}</th>
                        <th class="px-3 py-2">{{ __('inventory.brand') }}</th>
                        <th class="px-3 py-2">{{ __('inventory.type') }}</th>
                        <th class="px-3 py-2 text-right">{{ __('inventory.price') }}</th>
                        <th class="px-3 py-2 text-right">{{ __('inventory.quantity') }}</th>
                        <th class="px-3 py-2">{{ __('common.status') }}</th>
                        <th class="px-3 py-2 text-right">{{ __('common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $item)
                        <tr class="border-b border-brand-50 last:border-0">
                            <td class="px-3 py-2">
                                <a href="{{ route('inventory.edit', $item->id) }}" class="font-medium text-brand-800 hover:underline">{{ $item->name }}</a>
                                @if ($item->status_reason)
                                    <span class="block text-xs text-red-600">{{ $item->status_reason }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">{{ $item->item_code }}</td>
                            <td class="px-3 py-2">{{ $categoryPaths[$item->category_id] ?? $item->category?->name }}</td>
                            <td class="px-3 py-2">{{ $item->brand_name }}</td>
                            <td class="px-3 py-2">{{ $item->type_name }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ format_money($item->price) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $item->quantity }}</td>
                            <td class="px-3 py-2">
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $statusPill($item->status) }}">{{ __('inventory.status'.$item->status) }}</span>
                            </td>
                            <td class="px-3 py-2 text-right">
                                <a href="{{ route('inventory.edit', $item->id) }}" class="text-brand-700 hover:underline">{{ __('common.edit') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-3 py-8 text-center text-slate-500">{{ __('common.noResults') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
