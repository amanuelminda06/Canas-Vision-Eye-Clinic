@extends('layouts.app')

@section('title', __('clinical.recordTitle'))

@php
    use App\Support\ClinicTime;
    use App\Support\Clinical\VisitEditPolicy;

    $sexLabel = match ($patient->sex) {
        'MALE' => __('patients.sexMale'),
        'FEMALE' => __('patients.sexFemale'),
        'OTHER' => __('patients.sexOther'),
        default => '—',
    };

    $visitDateValue = old('visitDate', $editing?->visit_date?->format('Y-m-d') ?? $today);

    $eyeRows = function ($visit) {
        return [
            __('clinical.visualAcuity') => [$visit->right_eye_visual_acuity, $visit->left_eye_visual_acuity],
            __('clinical.sphere') => [$visit->right_eye_sphere, $visit->left_eye_sphere],
            __('clinical.cylinder') => [$visit->right_eye_cylinder, $visit->left_eye_cylinder],
            __('clinical.axis') => [$visit->right_eye_axis, $visit->left_eye_axis],
            __('clinical.intraocularPressure') => [$visit->right_eye_intraocular_pressure, $visit->left_eye_intraocular_pressure],
            __('clinical.findings') => [$visit->right_eye_findings, $visit->left_eye_findings],
        ];
    };
@endphp

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('clinical.recordTitle') }}</p>
                <h1 class="text-xl font-semibold text-slate-900">{{ $patient->full_name }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ __('patients.systemId') }}: <span class="font-mono">{{ $patient->system_id ?? '—' }}</span>
                    · {{ $sexLabel }}
                    · {{ patient_age_label($patient->age, $patient->age_months) }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('clinical.index') }}" class="btn-secondary">{{ __('clinical.backToPatients') }}</a>
            </div>
        </div>

        @include('clinical.partials.allergy-banner', ['allergies' => $profile?->allergies])

        {{-- Medical history + allergies --}}
        <form method="POST" action="{{ route('clinical.profile.save', $patient->id) }}" class="card space-y-4 p-5">
            @csrf
            <div>
                <h2 class="text-sm font-semibold text-slate-800">{{ __('clinical.historyTitle') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('clinical.historyHint') }}</p>
            </div>

            <div>
                <label class="label" for="clinical-history">{{ __('clinical.medicalHistory') }}</label>
                <textarea class="input-field min-h-24" id="clinical-history" name="medicalHistory" rows="5" maxlength="5000"
                          @if ($errors->has('medicalHistory')) aria-invalid="true" @endif>{{ old('medicalHistory', $profile?->medical_history ?? '') }}</textarea>
                @error('medicalHistory')
                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                @enderror
            </div>

            <div>
                <label class="label" for="clinical-allergies">{{ __('clinical.allergies') }}</label>
                <textarea class="input-field min-h-16" id="clinical-allergies" name="allergies" rows="3" maxlength="2000"
                          @if ($errors->has('allergies')) aria-invalid="true" @endif>{{ old('allergies', $profile?->allergies ?? '') }}</textarea>
                <p class="mt-1 text-xs text-slate-500">{{ __('clinical.allergiesHint') }}</p>
                @error('allergies')
                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                @enderror
            </div>

            <button type="submit" class="btn-primary">{{ __('clinical.saveProfile') }}</button>
        </form>

        {{-- New / same-day edit visit form --}}
        <div id="visit-form" class="card space-y-4 p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-slate-800">{{ $editing ? __('clinical.visitEdit') : __('clinical.visitNew') }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ __('clinical.sameDayHint') }}</p>
                </div>
                @if ($editing)
                    <a href="{{ route('clinical.show', $patient->id) }}" class="btn-secondary text-xs">{{ __('common.cancel') }}</a>
                @endif
            </div>

            <form method="POST"
                  action="{{ $editing ? route('clinical.visits.update', [$patient->id, $editing->id]) : route('clinical.visits.store', $patient->id) }}"
                  class="space-y-4">
                @csrf

                <div class="max-w-xs">
                    <label class="label" for="visit-date">{{ __('clinical.visitDate') }}</label>
                    <input class="input-field" id="visit-date" name="visitDate" type="date" max="{{ $today }}"
                           value="{{ $visitDateValue }}" @if ($errors->has('visitDate')) aria-invalid="true" @endif>
                    @error('visitDate')
                        <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                    @enderror
                </div>

                <div>
                    <label class="label" for="visit-complaint">{{ __('clinical.chiefComplaint') }}</label>
                    <textarea class="input-field min-h-16" id="visit-complaint" name="chiefComplaint" rows="2" maxlength="2000"
                              @if ($errors->has('chiefComplaint')) aria-invalid="true" @endif>{{ old('chiefComplaint', $editing?->chief_complaint ?? '') }}</textarea>
                    @error('chiefComplaint')
                        <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                    @enderror
                </div>

                <div>
                    <label class="label" for="visit-notes">{{ __('clinical.visitNotes') }}</label>
                    <textarea class="input-field min-h-24" id="visit-notes" name="notes" rows="4" maxlength="5000"
                              @if ($errors->has('notes')) aria-invalid="true" @endif>{{ old('notes', $editing?->notes ?? '') }}</textarea>
                    @error('notes')
                        <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                    @enderror
                </div>

                <div>
                    <h3 class="text-sm font-semibold text-slate-800">{{ __('clinical.eyeExamTitle') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ __('clinical.eyeExamHint') }}</p>
                </div>

                <div class="grid gap-5 md:grid-cols-2">
                    @foreach (['right' => __('clinical.rightEye'), 'left' => __('clinical.leftEye')] as $side => $sideLabel)
                        @php
                            $prefix = $side.'Eye';
                            $column = $side === 'right' ? 'right_eye_' : 'left_eye_';
                        @endphp
                        <fieldset class="rounded-xl border border-slate-200 p-4">
                            <legend class="px-1 text-sm font-semibold text-slate-700">{{ $sideLabel }}</legend>
                            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="label" for="{{ $prefix }}-acuity">{{ __('clinical.visualAcuity') }}</label>
                                    <input class="input-field" id="{{ $prefix }}-acuity" name="{{ $prefix }}VisualAcuity" type="text" maxlength="32"
                                           value="{{ old($prefix.'VisualAcuity', $editing?->{$column.'visual_acuity'} ?? '') }}">
                                </div>
                                <div>
                                    <label class="label" for="{{ $prefix }}-iop">{{ __('clinical.intraocularPressure') }}</label>
                                    <input class="input-field" id="{{ $prefix }}-iop" name="{{ $prefix }}IntraocularPressure" type="text" maxlength="16"
                                           value="{{ old($prefix.'IntraocularPressure', $editing?->{$column.'intraocular_pressure'} ?? '') }}">
                                </div>
                                <div>
                                    <label class="label" for="{{ $prefix }}-sphere">{{ __('clinical.sphere') }}</label>
                                    <input class="input-field" id="{{ $prefix }}-sphere" name="{{ $prefix }}Sphere" type="text" maxlength="16"
                                           value="{{ old($prefix.'Sphere', $editing?->{$column.'sphere'} ?? '') }}">
                                </div>
                                <div>
                                    <label class="label" for="{{ $prefix }}-cylinder">{{ __('clinical.cylinder') }}</label>
                                    <input class="input-field" id="{{ $prefix }}-cylinder" name="{{ $prefix }}Cylinder" type="text" maxlength="16"
                                           value="{{ old($prefix.'Cylinder', $editing?->{$column.'cylinder'} ?? '') }}">
                                </div>
                                <div>
                                    <label class="label" for="{{ $prefix }}-axis">{{ __('clinical.axis') }}</label>
                                    <input class="input-field" id="{{ $prefix }}-axis" name="{{ $prefix }}Axis" type="text" maxlength="8"
                                           value="{{ old($prefix.'Axis', $editing?->{$column.'axis'} ?? '') }}">
                                </div>
                            </div>
                            <div class="mt-3">
                                <label class="label" for="{{ $prefix }}-findings">{{ __('clinical.findings') }}</label>
                                <textarea class="input-field min-h-16" id="{{ $prefix }}-findings" name="{{ $prefix }}Findings" rows="2" maxlength="2000"
                                          @if ($errors->has($prefix.'Findings')) aria-invalid="true" @endif>{{ old($prefix.'Findings', $editing?->{$column.'findings'} ?? '') }}</textarea>
                                @error($prefix.'Findings')
                                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                @enderror
                            </div>
                        </fieldset>
                    @endforeach
                </div>

                <button type="submit" class="btn-primary">{{ $editing ? __('common.save') : __('clinical.saveVisit') }}</button>
            </form>
        </div>

        {{-- Visit history --}}
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-slate-800">{{ __('clinical.visitsTitle') }}</h2>
                <span class="text-xs text-slate-500">{{ __('clinical.visitsCount', ['count' => $visits->count()]) }}</span>
            </div>

            @if ($visits->isEmpty())
                <div class="card p-5 text-sm text-slate-500">{{ __('clinical.noVisits') }}</div>
            @else
                @foreach ($visits as $visit)
                    @php
                        $rows = $eyeRows($visit);
                        $hasEyeData = false;
                        foreach ($rows as $pair) {
                            if (($pair[0] ?? null) !== null || ($pair[1] ?? null) !== null) {
                                $hasEyeData = true;
                                break;
                            }
                        }
                    @endphp
                    <article id="visit-{{ $visit->id }}" class="card space-y-3 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-semibold text-slate-800">
                                    {{ ClinicTime::formatInTz($visit->visit_date, $timezone, ['dateStyle' => 'medium']) }}
                                </h3>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ __('clinical.author') }}: {{ $visit->author?->name ?? '—' }}
                                    · {{ ClinicTime::formatInTz($visit->created_at, $timezone) }}
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                @if ($visit->can_edit)
                                    <a href="{{ route('clinical.show', $patient->id) }}?edit={{ $visit->id }}#visit-form"
                                       class="text-xs font-medium text-orange-700 hover:underline">{{ __('common.edit') }}</a>
                                @else
                                    <span class="text-xs text-slate-400">
                                        {{ $visit->lock_reason === VisitEditPolicy::DAY_PASSED ? __('clinical.lockedDayPassed') : __('clinical.lockedNotAuthor') }}
                                    </span>
                                @endif
                            </div>
                        </div>

                        @if ($visit->chief_complaint)
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('clinical.chiefComplaint') }}</p>
                                <p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ $visit->chief_complaint }}</p>
                            </div>
                        @endif

                        @if ($visit->notes)
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('clinical.visitNotes') }}</p>
                                <p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ $visit->notes }}</p>
                            </div>
                        @endif

                        @if ($hasEyeData)
                            <div class="overflow-hidden rounded-lg border border-slate-200">
                                <table class="min-w-full divide-y divide-slate-200 text-sm">
                                    <thead class="bg-slate-50">
                                        <tr>
                                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.eyeExamTitle') }}</th>
                                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.rightEye') }}</th>
                                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.leftEye') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($rows as $label => $pair)
                                            @if (($pair[0] ?? null) !== null || ($pair[1] ?? null) !== null)
                                                <tr>
                                                    <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ $label }}</td>
                                                    <td class="px-3 py-2 whitespace-pre-wrap text-slate-700">{{ $pair[0] ?: '—' }}</td>
                                                    <td class="px-3 py-2 whitespace-pre-wrap text-slate-700">{{ $pair[1] ?: '—' }}</td>
                                                </tr>
                                            @endif
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </article>
                @endforeach
            @endif
        </div>
    </div>
@endsection
