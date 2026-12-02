@extends('layouts.app')

@section('title', __('clinical.title'))

@php
    $sexLabel = function (?string $sex): string {
        return match ($sex) {
            'MALE' => __('patients.sexMale'),
            'FEMALE' => __('patients.sexFemale'),
            'OTHER' => __('patients.sexOther'),
            default => '—',
        };
    };
@endphp

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-slate-900">{{ __('clinical.title') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('clinical.listHint') }}</p>
            </div>
            <a href="{{ route('dashboard') }}" class="btn-secondary">{{ __('clinical.backToDashboard') }}</a>
        </div>

        <form method="GET" action="{{ route('clinical.index') }}" class="card flex flex-wrap items-end gap-3 p-4" role="search">
            <div class="min-w-64 flex-1">
                <label class="label" for="clinical-q">{{ __('clinical.searchLabel') }}</label>
                <input class="input-field" id="clinical-q" name="q" type="search" maxlength="100"
                       value="{{ $q }}" placeholder="{{ __('clinical.searchPlaceholder') }}">
            </div>
            <button type="submit" class="btn-primary">{{ __('common.search') }}</button>
            @if ($q !== '')
                <a href="{{ route('clinical.index') }}" class="btn-secondary">{{ __('common.clear') }}</a>
            @endif
        </form>

        <div class="card overflow-hidden p-0">
            @if ($rows->isEmpty())
                <p class="p-5 text-sm text-slate-500">{{ __('clinical.noPatients') }}</p>
            @else
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('patients.fullName') }}</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('patients.systemId') }}</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('patients.sex') }}</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('patients.age') }}</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.allergiesTitle') }}</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $row)
                            <tr>
                                <td class="px-4 py-2 font-medium text-slate-800">{{ $row->full_name }}</td>
                                <td class="px-4 py-2 font-mono text-slate-600">{{ $row->system_id ?? '—' }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ $sexLabel($row->sex) }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ patient_age_label($row->age, $row->age_months) }}</td>
                                <td class="px-4 py-2">
                                    @if (trim((string) ($row->clinicalProfile?->allergies ?? '')) !== '')
                                        <span class="inline-flex rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700">{{ __('clinical.allergyFlag') }}</span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2 text-right">
                                    <a href="{{ route('clinical.show', $row->id) }}" class="text-xs font-medium text-orange-700 hover:underline">{{ __('clinical.openRecord') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection
