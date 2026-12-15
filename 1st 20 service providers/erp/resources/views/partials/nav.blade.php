@php
    use App\Support\Nav;
    $moduleSubtitles = [
        'pms' => 'Patient management system',
        'cdm' => 'Clinical data management',
        'hrm' => 'Human resource management',
        'ims' => 'Inventory management system',
        'mms' => 'Message management system',
        'cms' => 'Clinic management system',
    ];
@endphp
@foreach ($modules as $module)
    <div class="mb-3">
        @if ($module['labelKey'])
            <details class="group mb-1" title="{{ __('nav.expand') }}/{{ __('nav.collapse') }}">
                <summary class="flex cursor-pointer list-none items-start justify-between rounded-lg px-2 py-1 text-xs font-bold uppercase tracking-wide text-slate-400 hover:text-slate-600">
                    <span class="leading-tight">
                        {{ __($module['labelKey']) }}
                        @if (isset($moduleSubtitles[$module['key']]))
                            <span class="block normal-case font-normal tracking-normal text-[10px] text-slate-400">{{ $moduleSubtitles[$module['key']] }}</span>
                        @endif
                    </span>
                    <span class="transition-transform group-open:rotate-90 mt-0.5" aria-hidden="true">›</span>
                </summary>
                <div class="mt-1 space-y-0.5">
                    @include('partials.nav-items', ['items' => $module['items'], 'messageCount' => $messageCount, 'requestCount' => $requestCount])
                </div>
            </details>
        @else
            <div class="space-y-0.5">
                @include('partials.nav-items', ['items' => $module['items'], 'messageCount' => $messageCount, 'requestCount' => $requestCount])
            </div>
        @endif
    </div>
@endforeach
