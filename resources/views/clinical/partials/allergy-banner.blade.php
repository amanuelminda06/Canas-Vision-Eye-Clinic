@php
    $allergyText = trim((string) ($allergies ?? ''));
@endphp

@if ($allergyText !== '')
    <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4">
        <div class="flex items-start gap-3">
            <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-red-600 text-sm font-bold text-white" aria-hidden="true">!</span>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-red-800">{{ __('clinical.allergyBannerTitle') }}</p>
                <p class="mt-1 whitespace-pre-wrap text-sm text-red-700">{{ $allergyText }}</p>
            </div>
        </div>
    </div>
@endif
