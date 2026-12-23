@extends('layouts.app')

@section('title', $mode === 'edit' ? __('inventory.editItem') : __('inventory.registerItem'))

@php
    use App\Models\InventoryItem;
    use App\Support\Inventory\InventoryValidation;

    $old = fn (string $key, $default = '') => old($key, $default);
    $tv = fn (?string $key) => $key === null ? null : field_error($key);
@endphp

@section('content')
    <div class="mx-auto max-w-3xl space-y-5">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-xl font-semibold text-slate-900">
                {{ $mode === 'edit' ? __('inventory.editItem') : __('inventory.registerItem') }}
            </h1>
            <a href="{{ route('inventory.index') }}" class="btn-secondary">{{ __('inventory.backToList') }}</a>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-700">
                {{ __('common.validationError') }}
            </div>
        @endif

        <form method="POST" action="{{ $action }}" class="card space-y-4 p-4">
            @csrf

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="categoryId">{{ __('inventory.category') }} <span class="text-red-500">*</span></label>
                    <select class="input-field" id="categoryId" name="categoryId">
                        <option value="">{{ __('inventory.chooseCategory') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category['id'] }}" @selected($old('categoryId', $item->category_id ?? '') === $category['id'])>{{ $category['path'] }}</option>
                        @endforeach
                    </select>
                    @error('categoryId')<p class="mt-1 text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="name">{{ __('inventory.name') }} <span class="text-red-500">*</span></label>
                    <input class="input-field" id="name" name="name" maxlength="{{ InventoryValidation::MAX_NAME }}"
                           value="{{ $old('name', $item->name ?? '') }}" placeholder="{{ __('inventory.namePlaceholder') }}">
                    @error('name')<p class="mt-1 text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="itemCode">{{ __('inventory.itemCode') }} <span class="text-red-500">*</span></label>
                    <input class="input-field" id="itemCode" name="itemCode" maxlength="{{ InventoryValidation::MAX_CODE }}"
                           value="{{ $old('itemCode', $item->item_code ?? '') }}">
                    <p class="mt-1 text-xs text-slate-500">{{ __('inventory.itemCodeHint') }}</p>
                    @error('itemCode')<p class="mt-1 text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="brandName">{{ __('inventory.brand') }} <span class="text-red-500">*</span></label>
                    <input class="input-field" id="brandName" name="brandName" list="brand-options" autocomplete="off"
                           maxlength="{{ InventoryValidation::MAX_BRAND_TYPE }}"
                           value="{{ $old('brandName', $item->brand_name ?? '') }}">
                    <datalist id="brand-options">
                        @foreach ($brands as $brand)
                            <option value="{{ $brand->name }}">
                        @endforeach
                    </datalist>
                    <p class="mt-1 text-xs text-slate-500">{{ __('inventory.brandTypeHint') }}</p>
                    @error('brandName')<p class="mt-1 text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="typeName">{{ __('inventory.type') }} <span class="text-red-500">*</span></label>
                    <input class="input-field" id="typeName" name="typeName" list="type-options" autocomplete="off"
                           maxlength="{{ InventoryValidation::MAX_BRAND_TYPE }}"
                           value="{{ $old('typeName', $item->type_name ?? '') }}">
                    <datalist id="type-options">
                        @foreach ($types as $type)
                            <option value="{{ $type->name }}">
                        @endforeach
                    </datalist>
                    <p class="mt-1 text-xs text-slate-500">{{ __('inventory.brandTypeHint') }}</p>
                    @error('typeName')<p class="mt-1 text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="price">{{ __('inventory.price') }} <span class="text-red-500">*</span></label>
                    <input class="input-field" id="price" name="price" inputmode="decimal"
                           value="{{ $old('price', $item ? \App\Support\Money::toDecimalString($item->price) : '') }}">
                    @error('price')<p class="mt-1 text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
            </div>

            <div class="sm:w-1/2">
                <label class="label" for="quantity">{{ __('inventory.quantity') }} <span class="text-red-500">*</span></label>
                <input class="input-field" id="quantity" name="quantity" inputmode="numeric" min="0"
                       value="{{ $old('quantity', $item->quantity ?? '') }}">
                @error('quantity')<p class="mt-1 text-xs text-red-600">{{ $tv($message) }}</p>@enderror
            </div>

            <div class="flex items-center gap-2 pt-1">
                <button type="submit" class="btn-primary">
                    {{ $mode === 'edit' ? __('common.save') : __('inventory.registerItem') }}
                </button>
                <a href="{{ route('inventory.index') }}" class="btn-secondary">{{ __('common.cancel') }}</a>
            </div>
        </form>

        @if ($mode === 'edit')
            <section class="card space-y-3 p-4">
                <h2 class="text-sm font-semibold text-slate-800">{{ __('inventory.itemStatus') }}</h2>
                <p class="text-sm text-slate-600">
                    {{ __('inventory.currentStatus') }}:
                    <span class="font-medium">{{ __('inventory.status'.$item->status) }}</span>
                    @if ($item->status_reason)
                        — <span class="text-red-600">{{ $item->status_reason }}</span>
                    @endif
                </p>
                <p class="text-xs text-slate-500">{{ __('inventory.statusHint') }}</p>
                <form method="POST" action="{{ route('inventory.status', $item->id) }}" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="status">{{ __('inventory.newStatus') }}</label>
                            <select class="input-field" id="status" name="status">
                                @foreach (InventoryItem::STATUSES as $status)
                                    <option value="{{ $status }}" @selected(old('status', InventoryItem::STATUS_IN_STOCK) === $status)>{{ __('inventory.status'.$status) }}</option>
                                @endforeach
                            </select>
                            @error('status')<p class="mt-1 text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                        </div>
                        <div>
                            <label class="label" for="reason">{{ __('inventory.statusReason') }}</label>
                            <input class="input-field" id="reason" name="reason" maxlength="{{ InventoryValidation::MAX_REASON }}"
                                   value="{{ old('reason', '') }}" placeholder="{{ __('inventory.statusReasonPlaceholder') }}">
                            @error('reason')<p class="mt-1 text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                        </div>
                    </div>
                    <button type="submit" class="btn-secondary">{{ __('inventory.recordStatus') }}</button>
                </form>
            </section>
        @endif
    </div>
@endsection
