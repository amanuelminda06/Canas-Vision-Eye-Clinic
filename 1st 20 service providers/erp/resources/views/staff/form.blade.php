@extends('layouts.app')

@section('title', $staff === null ? __('nav.staff') : __('nav.staff'))

@php
    $old = fn (string $key, $default = '') => old($key, $default);
    $tv = fn (?string $key) => $key === null ? null : field_error($key);
    $actor = auth()->user();
    $ownRecord = $staff !== null
        && $actor?->staff_id !== null
        && (string) $actor->staff_id === (string) $staff->id;
    $canManageSignature = $staff !== null && ($actor?->role === \App\Support\Roles::OWNER || $ownRecord);
@endphp

@section('content')
    <div class="mx-auto max-w-2xl space-y-5">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-xl font-semibold text-slate-900">{{ __('nav.staff') }}</h1>
            <a href="{{ route('staff.index') }}" class="btn-secondary">{{ __('common.back') }}</a>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-700">
                {{ __('common.validationError') }}
            </div>
        @endif

        <form method="POST" action="{{ $action }}" class="card space-y-4 p-5" enctype="multipart/form-data">
            @csrf

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="fullName">{{ __('common.name') }} <span class="text-red-500">*</span></label>
                    <input class="input-field" id="fullName" name="fullName" maxlength="100" value="{{ $old('fullName', $staff->full_name ?? '') }}">
                    @error('fullName')<p class="text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="jobTitle">{{ __('staff.jobTitle') }} <span class="text-red-500">*</span></label>
                    <input class="input-field" id="jobTitle" name="jobTitle" maxlength="100" value="{{ $old('jobTitle', $staff->job_title ?? '') }}">
                    @error('jobTitle')<p class="text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="specialty">{{ __('staff.specialty') }}</label>
                    <input class="input-field" id="specialty" name="specialty" maxlength="100" value="{{ $old('specialty', $staff->specialty ?? '') }}">
                    @error('specialty')<p class="text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="phone">{{ __('staff.phone') }}</label>
                    <input class="input-field" id="phone" name="phone" maxlength="32" value="{{ $old('phone', $staff->phone ?? '') }}" placeholder="09… or +251…">
                    @error('phone')<p class="text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="registration">{{ __('staff.registration') }}</label>
                    <input class="input-field" id="registration" name="registration" maxlength="64" value="{{ $old('registration', $staff->registration ?? '') }}">
                    @error('registration')<p class="text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="isDoctor" value="true" @checked($old('isDoctor', ($staff->is_doctor ?? false) ? 'true' : '') === 'true')>
                    {{ __('staff.isDoctor') }}
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="showOnWebsite" value="true" @checked($old('showOnWebsite', ($staff->show_on_website ?? false) ? 'true' : '') === 'true')>
                    {{ __('staff.showOnWebsite') }}
                </label>
            </div>

            <div>
                <label class="label" for="annualLeaveDays">{{ __('hr.balanceEntitlement') }}</label>
                <input class="input-field w-32" id="annualLeaveDays" name="annualLeaveDays" type="number" min="0"
                       value="{{ $old('annualLeaveDays', $staff->annual_leave_days ?? '') }}">
            </div>

            <div>
                <label class="label" for="photo">{{ __('staff.photo') }}</label>
                <input class="input-field" id="photo" name="photo" type="file" accept="image/png,image/jpeg,image/webp">
                @error('photo')<p class="text-xs text-red-600">{{ $tv($message) }}</p>@enderror
            </div>

            {{-- Signature for staff (used automatically on prescription forms). --}}
            @if ($staff !== null)
                <div class="space-y-2 rounded-xl border border-slate-200 p-3">
                    <p class="text-sm font-medium text-slate-800">{{ __('staff.signature') }}</p>
                    @if ($staff->signature_url)
                        <div class="flex items-center gap-3">
                            <img src="{{ $staff->signature_url }}" alt="{{ __('staff.signature') }}" class="h-16 rounded border border-slate-200 bg-white object-contain px-2">
                            <a href="{{ $staff->signature_url }}" target="_blank" rel="noopener" class="text-xs font-medium text-orange-700 hover:underline">{{ __('staff.signatureView') }}</a>
                        </div>
                    @else
                        <p class="text-xs text-slate-500">{{ __('staff.signatureNone') }}</p>
                    @endif

                    @if ($canManageSignature)
                        <div>
                            <label class="label" for="signature">{{ $staff->signature_url ? __('staff.signatureReplace') : __('staff.signatureUpload') }}</label>
                            <input class="input-field" id="signature" name="signature" type="file" accept="image/png,image/jpeg">
                            <p class="mt-1 text-xs text-slate-500">{{ __('staff.signatureHint') }}</p>
                            @error('signature')<p class="text-xs text-red-600">{{ $tv($message) }}</p>@enderror
                        </div>
                    @endif
                </div>
            @endif

            <div class="flex items-center gap-2">
                <button type="submit" class="btn-primary">{{ __('common.save') }}</button>
                <a href="{{ route('staff.index') }}" class="btn-secondary">{{ __('common.cancel') }}</a>
            </div>
        </form>

    </div>
@endsection
