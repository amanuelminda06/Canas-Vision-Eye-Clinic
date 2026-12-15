@extends('layouts.app')

@section('title', __('reports.title'))

@section('content')
    <div class="space-y-5">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-xl font-semibold text-slate-900">{{ __('reports.title') }}</h1>
            <a href="{{ route('dashboard') }}" class="btn-secondary">{{ __('clinical.backToDashboard') }}</a>
        </div>

        <p class="text-sm text-slate-500">{{ __('reports.hint') }}</p>

        <form method="get" action="{{ route('reports.export') }}" class="card space-y-4 p-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="space-y-1 text-sm">
                    <span class="font-medium text-slate-700">{{ __('reports.form.section') }}</span>
                    <select class="input-field text-sm" name="section">
                        @foreach ($sections as $key)
                            <option value="{{ $key }}" @selected($section === $key)>{{ __('reports.section.'.$key) }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="space-y-1 text-sm">
                    <span class="font-medium text-slate-700">{{ __('reports.form.type') }}</span>
                    <select class="input-field text-sm" name="type">
                        @foreach ($types as $key)
                            <option value="{{ $key }}" @selected($type === $key)>{{ __('reports.form.'.$key) }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="space-y-1 text-sm">
                    <span class="font-medium text-slate-700">{{ __('reports.form.dateFrom') }}</span>
                    <input class="input-field text-sm" type="date" name="dateFrom" value="{{ $dateFrom }}">
                </label>

                <label class="space-y-1 text-sm">
                    <span class="font-medium text-slate-700">{{ __('reports.form.dateTo') }}</span>
                    <input class="input-field text-sm" type="date" name="dateTo" value="{{ $dateTo }}">
                </label>
            </div>

            <div>
                <button type="submit" class="btn-primary">{{ __('reports.form.generate') }}</button>
            </div>
        </form>
    </div>
@endsection