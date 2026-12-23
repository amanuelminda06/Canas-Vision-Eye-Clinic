@extends('layouts.app')

@section('title', __('inventory.listsTitle'))

@php
    $tv = fn (?string $key) => $key === null ? null : field_error($key);
@endphp

@section('content')
    <div class="mx-auto max-w-4xl space-y-5">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-xl font-semibold text-slate-900">{{ __('inventory.listsTitle') }}</h1>
            <a href="{{ route('inventory.index') }}" class="btn-secondary">{{ __('common.back') }}</a>
        </div>

        <p class="text-sm text-slate-600">{{ __('inventory.listsHint') }}</p>

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-700">
                {{ __('common.validationError') }}
            </div>
        @endif

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            <section class="card space-y-3 p-4">
                <h2 class="text-sm font-semibold text-slate-800">{{ __('inventory.brands') }}</h2>
                <form method="POST" action="{{ route('inventory.brands.store') }}" class="flex gap-2">
                    @csrf
                    <input class="input-field" name="name" maxlength="120" value="{{ old('name', '') }}"
                           placeholder="{{ __('inventory.newBrandPlaceholder') }}">
                    <button type="submit" class="btn-primary shrink-0">{{ __('inventory.add') }}</button>
                </form>
                <ul class="divide-y divide-brand-50">
                    @forelse ($brands as $brand)
                        <li class="flex items-center justify-between gap-2 py-2">
                            <span class="text-sm font-medium text-slate-800">{{ $brand->name }}</span>
                            <form method="POST" action="{{ route('inventory.brands.rename', $brand->id) }}" class="flex gap-2">
                                @csrf
                                <input class="input-field text-sm" name="name" maxlength="120" value="{{ $brand->name }}" aria-label="{{ __('inventory.rename') }}">
                                <button type="submit" class="btn-secondary shrink-0 px-2 py-1 text-xs">{{ __('inventory.rename') }}</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-4 text-center text-sm text-slate-500">{{ __('common.empty') }}</li>
                    @endforelse
                </ul>
            </section>

            <section class="card space-y-3 p-4">
                <h2 class="text-sm font-semibold text-slate-800">{{ __('inventory.types') }}</h2>
                <form method="POST" action="{{ route('inventory.types.store') }}" class="flex gap-2">
                    @csrf
                    <input class="input-field" name="name" maxlength="120" value="{{ old('name', '') }}"
                           placeholder="{{ __('inventory.newTypePlaceholder') }}">
                    <button type="submit" class="btn-primary shrink-0">{{ __('inventory.add') }}</button>
                </form>
                <ul class="divide-y divide-brand-50">
                    @forelse ($types as $type)
                        <li class="flex items-center justify-between gap-2 py-2">
                            <span class="text-sm font-medium text-slate-800">{{ $type->name }}</span>
                            <form method="POST" action="{{ route('inventory.types.rename', $type->id) }}" class="flex gap-2">
                                @csrf
                                <input class="input-field text-sm" name="name" maxlength="120" value="{{ $type->name }}" aria-label="{{ __('inventory.rename') }}">
                                <button type="submit" class="btn-secondary shrink-0 px-2 py-1 text-xs">{{ __('inventory.rename') }}</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-4 text-center text-sm text-slate-500">{{ __('common.empty') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <section class="card space-y-3 p-4">
            <h2 class="text-sm font-semibold text-slate-800">{{ __('inventory.categories') }}</h2>
            <form method="POST" action="{{ route('inventory.categories.store') }}" class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                @csrf
                <div>
                    <label class="label text-xs" for="categoryName">{{ __('inventory.name') }}</label>
                    <input class="input-field" id="categoryName" name="name" maxlength="120" value="{{ old('name', '') }}">
                    @error('name')<p class="mt-1 text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
                <div>
                    <label class="label text-xs" for="parentId">{{ __('inventory.parentCategory') }}</label>
                    <select class="input-field" id="parentId" name="parentId">
                        <option value="">{{ __('inventory.noParent') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category['id'] }}" @selected(old('parentId', '') === $category['id'])>{{ $category['path'] }}</option>
                        @endforeach
                    </select>
                    @error('parentId')<p class="mt-1 text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn-primary">{{ __('inventory.addCategory') }}</button>
                </div>
            </form>
            <ul class="divide-y divide-brand-50">
                @foreach ($categories as $category)
                    <li class="py-2 text-sm text-slate-800">{{ $category['path'] }}</li>
                @endforeach
            </ul>
        </section>
    </div>
@endsection
