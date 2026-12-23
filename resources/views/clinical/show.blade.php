@extends('layouts.app')

@section('title', __('clinical.recordTitle'))

@php
    use App\Support\ClinicTime;
    use App\Support\Clinical\VisitEditPolicy;
    use App\Models\PrescriptionForm;

    $sexLabel = match ($patient->sex) {
        'MALE' => __('patients.sexMale'),
        'FEMALE' => __('patients.sexFemale'),
        'OTHER' => __('patients.sexOther'),
        default => '—',
    };

    $visitDateValue = old('visitDate', $editing?->visit_date?->format('Y-m-d') ?? $today);
    $isDoctor = auth()->user()?->isDoctor() ?? false;

    $clinicDayPassed = static function (?string $date, mixed $createdAt) use ($today, $timezone): bool {
        if (is_string($date) && $date !== '' && $date < $today) {
            return true;
        }

        return $createdAt !== null && ClinicTime::clinicDateKey($createdAt, $timezone) < $today;
    };
    $topFormsLocked = $editing
        ? $clinicDayPassed($editing->visit_date?->format('Y-m-d'), $editing->created_at)
        : $clinicDayPassed(is_string($visitDateValue) ? $visitDateValue : null, null);

    $hpnValue = old('hpnYes', $profile?->hpn_yes === true ? 'yes' : ($profile?->hpn_yes === false ? 'no' : ''));
    $dmValue = old('dmYes', $profile?->dm_yes === true ? 'yes' : ($profile?->dm_yes === false ? 'no' : ''));

    // The form buttons are plain GET links: clicking one opens a blank
    // form and writes nothing. Only that form's own Save button persists it.
    $formTypes = [
        PrescriptionForm::TYPE_PRESCRIPTION_PAPER => __('prescription.paper'),
        PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD => __('prescription.eyeCard'),
        PrescriptionForm::TYPE_SICK_LEAVE => __('prescription.sickLeave'),
        PrescriptionForm::TYPE_OCULAR_MOTILITY => __('prescription.ocularMotility'),
    ];

    $extFields = [
        ['extLids', 'ext_lids'],
        ['extConjunctiva', 'ext_conjunctiva'],
        ['extCornea', 'ext_cornea'],
        ['extAc', 'ext_ac'],
        ['extPupil', 'ext_pupil'],
        ['extLens', 'ext_lens'],
    ];

    // Older visits (and the Excel importer) still use the per-eye columns.
    // Keep them visible so the port does not hide historical notes.
    $legacyEyeRows = static function ($visit): array {
        $rx = static function (?string $sphere, ?string $cylinder, ?string $axis): ?string {
            $parts = array_filter([$sphere, $cylinder], static fn ($v): bool => $v !== null && $v !== '');
            $text = implode('/', $parts);
            if ($axis !== null && $axis !== '') {
                $text .= '@'.$axis;
            }

            return $text !== '' ? $text : null;
        };

        return [
            ['label' => __('clinical.visualAcuity'),
             'left' => $visit->left_eye_visual_acuity, 'right' => $visit->right_eye_visual_acuity],
            ['label' => __('clinical.intraocularPressure'),
             'left' => $visit->left_eye_intraocular_pressure, 'right' => $visit->right_eye_intraocular_pressure],
            ['label' => __('clinical.rx'),
             'left' => $rx($visit->left_eye_sphere, $visit->left_eye_cylinder, $visit->left_eye_axis),
             'right' => $rx($visit->right_eye_sphere, $visit->right_eye_cylinder, $visit->right_eye_axis)],
            ['label' => __('clinical.findings'),
             'left' => $visit->left_eye_findings, 'right' => $visit->right_eye_findings],
            ['label' => __('clinical.rxDrugs'),
             'left' => $visit->left_eye_drugs, 'right' => $visit->right_eye_drugs],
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

        {{-- Medical history + allergies + Hx HPN/DM (profile) --}}
        <form method="POST" action="{{ route('clinical.profile.save', $patient->id) }}" class="card space-y-4 p-5">
            @csrf
            <div>
                <h2 class="text-sm font-semibold text-slate-800">{{ __('clinical.historyTitle') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('clinical.historyHint') }}</p>
            </div>
            <div>
                <label class="label" for="clinical-history">{{ __('clinical.medicalHistory') }}</label>
                <textarea class="input-field min-h-24" id="clinical-history" name="medicalHistory" rows="5" maxlength="5000" @disabled(! $isDoctor)>{{ old('medicalHistory', $profile?->medical_history ?? '') }}</textarea>
                @error('medicalHistory')
                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                @enderror
            </div>
            <div>
                <label class="label" for="clinical-allergies">{{ __('clinical.allergies') }}</label>
                <textarea class="input-field min-h-16" id="clinical-allergies" name="allergies" rows="3" maxlength="2000" @disabled(! $isDoctor)>{{ old('allergies', $profile?->allergies ?? '') }}</textarea>
                <p class="mt-1 text-xs text-slate-500">{{ __('clinical.allergiesHint') }}</p>
                @error('allergies')
                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <fieldset class="rounded-xl border border-slate-200 p-3">
                    <legend class="px-1 text-sm font-medium text-slate-800">{{ __('clinical.hpn') }}</legend>
                    <div class="flex items-center gap-4 text-sm">
                        <label class="flex items-center gap-2">
                            <input type="radio" name="hpnYes" value="yes" @checked($hpnValue === 'yes') @disabled(! $isDoctor)> {{ __('common.yes') }}
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="radio" name="hpnYes" value="no" @checked($hpnValue === 'no') @disabled(! $isDoctor)> {{ __('common.no') }}
                        </label>
                    </div>
                    <div id="clinical-hpn-details-wrap" class="@if ($hpnValue !== 'yes') hidden @endif">
                        <label class="label mt-3" for="clinical-hpn-details">{{ __('clinical.detailsIfYes') }}</label>
                        <textarea class="input-field min-h-12" id="clinical-hpn-details" name="hpnDetails" rows="2" maxlength="2000" @disabled(! $isDoctor)>{{ old('hpnDetails', $profile?->hpn_details ?? '') }}</textarea>
                        @error('hpnDetails')
                            <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                        @enderror
                    </div>
                </fieldset>

                <fieldset class="rounded-xl border border-slate-200 p-3">
                    <legend class="px-1 text-sm font-medium text-slate-800">{{ __('clinical.dm') }}</legend>
                    <div class="flex items-center gap-4 text-sm">
                        <label class="flex items-center gap-2">
                            <input type="radio" name="dmYes" value="yes" @checked($dmValue === 'yes') @disabled(! $isDoctor)> {{ __('common.yes') }}
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="radio" name="dmYes" value="no" @checked($dmValue === 'no') @disabled(! $isDoctor)> {{ __('common.no') }}
                        </label>
                    </div>
                    <div id="clinical-dm-details-wrap" class="@if ($dmValue !== 'yes') hidden @endif">
                        <label class="label mt-3" for="clinical-dm-details">{{ __('clinical.detailsIfYes') }}</label>
                        <textarea class="input-field min-h-12" id="clinical-dm-details" name="dmDetails" rows="2" maxlength="2000" @disabled(! $isDoctor)>{{ old('dmDetails', $profile?->dm_details ?? '') }}</textarea>
                        @error('dmDetails')
                            <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                        @enderror
                    </div>
                </fieldset>
            </div>

            @if ($isDoctor)
                <button type="submit" class="btn-primary">{{ __('clinical.saveProfile') }}</button>
            @endif
        </form>

        {{-- New / edit visit form --}}
        @if ($isDoctor)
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

            @if ($isDoctor && ! $topFormsLocked)
                <div class="space-y-2 border-b border-slate-200 pb-3">
                    <div class="flex flex-wrap gap-2">
                        @foreach ($formTypes as $type => $label)
                            @php
                                $query = $editing
                                    ? ['visit' => $editing->id]
                                    : ['visitDate' => $visitDateValue];
                            @endphp
                            <a href="{{ route('prescriptions.create', ['patient' => $patient->id, 'form' => $type] + $query) }}"
                               target="_blank" rel="noopener" class="btn-secondary btn-sm">
                                {{ $label }}
                            </a>
                        @endforeach
                    </div>
                    <p class="text-xs text-slate-500">{{ __('prescription.openFormHint') }}</p>
                </div>
            @endif

            <form method="POST"
                  action="{{ $editing ? route('clinical.visits.update', [$patient->id, $editing->id]) : route('clinical.visits.store', $patient->id) }}"
                  class="space-y-6">
                @csrf

                <div class="max-w-xs">
                    <label class="label" for="visit-date">{{ __('clinical.visitDate') }}</label>
                    <input class="input-field" id="visit-date" name="visitDate" type="date" max="{{ $today }}" value="{{ $visitDateValue }}">
                    @error('visitDate')
                        <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                    @enderror
                </div>

                {{-- 1. Clinical notes --}}
                <details class="rounded-xl border border-slate-200 p-4" @if ($errors->any()) open @endif>
                    <summary class="cursor-pointer text-sm font-semibold text-slate-800">{{ __('clinical.clinicalNotes') }}</summary>
                    <div class="mt-4 space-y-3">
                        <div>
                            <label class="label" for="visit-complaint">{{ __('clinical.chiefComplaint') }} (C/C)</label>
                            <textarea class="input-field min-h-16" id="visit-complaint" name="chiefComplaint" rows="2" maxlength="2000">{{ old('chiefComplaint', $editing?->chief_complaint ?? '') }}</textarea>
                            @error('chiefComplaint')<p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>@enderror
                        </div>

                        <details class="rounded-lg border border-slate-200 p-3" @if ($errors->hasAny(['extLidsOd','extLidsOs','extConjunctivaOd','extConjunctivaOs','extCorneaOd','extCorneaOs','extAcOd','extAcOs','extPupilOd','extPupilOs','extLensOd','extLensOs'])) open @endif>
                            <summary class="cursor-pointer text-sm font-medium text-slate-700">{{ __('clinical.externalExam') }}</summary>
                            <div class="mt-3 space-y-3">
                                <div class="grid grid-cols-2 gap-2 sm:grid-cols-[10rem_minmax(0,1fr)_minmax(0,1fr)] sm:items-end sm:gap-3">
                                    <span class="col-span-2 text-xs font-semibold uppercase tracking-wide text-slate-500 sm:col-span-1">{{ __('clinical.finding') }}</span>
                                    <span class="text-center text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.rightEye') }}</span>
                                    <span class="text-center text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.leftEye') }}</span>
                                </div>
                                @foreach ($extFields as [$base, $prefix])
                                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-[10rem_minmax(0,1fr)_minmax(0,1fr)] sm:items-center sm:gap-3">
                                        <span class="col-span-2 text-sm text-slate-700 sm:col-span-1">{{ __('clinical.'.$base) }}</span>
                                        <div class="min-w-0">
                                            <label class="sr-only" for="{{ $prefix }}-od">{{ __('clinical.'.$base) }} {{ __('clinical.rightEye') }}</label>
                                            <input class="input-field w-full" id="{{ $prefix }}-od" name="{{ $base }}Od" type="text" maxlength="255" value="{{ old($base.'Od', $editing?->{$prefix.'_od'} ?? '') }}">
                                            @error($base.'Od')<p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>@enderror
                                        </div>
                                        <div class="min-w-0">
                                            <label class="sr-only" for="{{ $prefix }}-os">{{ __('clinical.'.$base) }} {{ __('clinical.leftEye') }}</label>
                                            <input class="input-field w-full" id="{{ $prefix }}-os" name="{{ $base }}Os" type="text" maxlength="255" value="{{ old($base.'Os', $editing?->{$prefix.'_os'} ?? '') }}">
                                            @error($base.'Os')<p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>@enderror
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    </div>
                </details>

                {{-- 2. Refraction --}}
                <details class="rounded-xl border border-slate-200 p-4" @if ($errors->any()) open @endif>
                    <summary class="cursor-pointer text-sm font-semibold text-slate-800">{{ __('clinical.refraction') }}</summary>
                    <div class="mt-4 space-y-5">
                        <div>
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.vaUnaided') }}</h4>
                            <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="label" for="va-unaided-od">{{ __('clinical.rightEye') }}</label>
                                    <input class="input-field w-full" id="va-unaided-od" name="vaUnaidedOd" type="text" maxlength="32" value="{{ old('vaUnaidedOd', $editing?->va_unaided_od ?? '') }}">
                                </div>
                                <div>
                                    <label class="label" for="va-unaided-os">{{ __('clinical.leftEye') }}</label>
                                    <input class="input-field w-full" id="va-unaided-os" name="vaUnaidedOs" type="text" maxlength="32" value="{{ old('vaUnaidedOs', $editing?->va_unaided_os ?? '') }}">
                                </div>
                            </div>
                        </div>

                        @php
                            $triple = [
                                'lensometer' => ['clinical.lensometer', 'lensometer', 'lensometer'],
                                'ar' => ['clinical.ar', 'ar', 'ar'],
                            ];
                        @endphp
                        @foreach ($triple as $group => [$labelKey, $odBase, $osBase])
                            <div>
                                <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __($labelKey) }}</h4>
                                <div class="mt-2 grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    @foreach ([['od', __('clinical.rightEye')], ['os', __('clinical.leftEye')]] as [$eye, $eyeLabel])
                                        @php
                                            $nameBase = $group === 'ar' ? 'ar'.ucfirst($eye) : 'lensometer'.ucfirst($eye);
                                            $colBase = $group === 'ar' ? 'ar_'.$eye : 'lensometer_'.$eye;
                                        @endphp
                                        <div>
                                            <label class="label">{{ $eyeLabel }}</label>
                                            <div class="flex gap-1">
                                                <input class="input-field" name="{{ $nameBase }}Sphere" type="text" maxlength="16" placeholder="{{ __('clinical.sphere') }}" value="{{ old($nameBase.'Sphere', $editing?->{$colBase.'_sphere'} ?? '') }}">
                                                <input class="input-field" name="{{ $nameBase }}Cylinder" type="text" maxlength="16" placeholder="{{ __('clinical.cylinder') }}" value="{{ old($nameBase.'Cylinder', $editing?->{$colBase.'_cylinder'} ?? '') }}">
                                                <input class="input-field" name="{{ $nameBase }}Axis" type="text" maxlength="8" placeholder="{{ __('clinical.axis') }}" value="{{ old($nameBase.'Axis', $editing?->{$colBase.'_axis'} ?? '') }}">
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach

                        <div>
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.aidedVa') }}</h4>
                            <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="label" for="aided-va-od">{{ __('clinical.rightEye') }}</label>
                                    <input class="input-field w-full" id="aided-va-od" name="aidedVaOd" type="text" maxlength="32" value="{{ old('aidedVaOd', $editing?->aided_va_od ?? '') }}">
                                </div>
                                <div>
                                    <label class="label" for="aided-va-os">{{ __('clinical.leftEye') }}</label>
                                    <input class="input-field w-full" id="aided-va-os" name="aidedVaOs" type="text" maxlength="32" value="{{ old('aidedVaOs', $editing?->aided_va_os ?? '') }}">
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="label" for="pd-mm">{{ __('clinical.pdDistance') }}</label>
                                <input class="input-field w-full" id="pd-mm" name="pdMm" type="text" maxlength="32" value="{{ old('pdMm', $editing?->pd_mm ?? '') }}">
                            </div>
                            <div>
                                <label class="label" for="pd-near-mm">{{ __('clinical.pdNear') }}</label>
                                <input class="input-field w-full" id="pd-near-mm" name="pdNearMm" type="text" maxlength="32" value="{{ old('pdNearMm', $editing?->pd_near_mm ?? '') }}">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="label" for="add-od">{{ __('clinical.add') }} — {{ __('clinical.rightEye') }}</label>
                                <input class="input-field w-full" id="add-od" name="addOd" type="text" maxlength="32" value="{{ old('addOd', $editing?->add_od ?? '') }}">
                            </div>
                            <div>
                                <label class="label" for="add-os">{{ __('clinical.add') }} — {{ __('clinical.leftEye') }}</label>
                                <input class="input-field w-full" id="add-os" name="addOs" type="text" maxlength="32" value="{{ old('addOs', $editing?->add_os ?? '') }}">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="label" for="iop-od">{{ __('clinical.iop') }} — {{ __('clinical.rightEye') }}</label>
                                <input class="input-field w-full" id="iop-od" name="iopOd" type="text" maxlength="16" value="{{ old('iopOd', $editing?->iop_od ?? '') }}">
                            </div>
                            <div>
                                <label class="label" for="iop-os">{{ __('clinical.iop') }} — {{ __('clinical.leftEye') }}</label>
                                <input class="input-field w-full" id="iop-os" name="iopOs" type="text" maxlength="16" value="{{ old('iopOs', $editing?->iop_os ?? '') }}">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="label" for="fundus-od">{{ __('clinical.fundus') }} — {{ __('clinical.rightEye') }}</label>
                                <input class="input-field w-full" id="fundus-od" name="fundusOd" type="text" maxlength="255" value="{{ old('fundusOd', $editing?->fundus_od ?? '') }}">
                            </div>
                            <div>
                                <label class="label" for="fundus-os">{{ __('clinical.fundus') }} — {{ __('clinical.leftEye') }}</label>
                                <input class="input-field w-full" id="fundus-os" name="fundusOs" type="text" maxlength="255" value="{{ old('fundusOs', $editing?->fundus_os ?? '') }}">
                            </div>
                        </div>

                        <div>
                            <label class="label" for="assessment">{{ __('clinical.ass') }}</label>
                            <textarea class="input-field min-h-20" id="assessment" name="assessment" rows="3" maxlength="5000">{{ old('assessment', $editing?->assessment ?? '') }}</textarea>
                        </div>

                        <div>
                            <label class="label" for="notes">{{ __('clinical.visitNotes') }}</label>
                            <textarea class="input-field min-h-24" id="notes" name="notes" rows="4" maxlength="5000">{{ old('notes', $editing?->notes ?? '') }}</textarea>
                        </div>
                    </div>
                </details>

                <div>
                    <button type="submit" class="btn-primary">{{ __('clinical.saveVisit') }}</button>
                </div>
            </form>
        </div>
        @endif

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
                    @php $visitFormsLocked = $clinicDayPassed($visit->visit_date?->format('Y-m-d'), $visit->created_at); @endphp
                    <article id="visit-{{ $visit->id }}" class="card p-5">
                        <details class="group visit-details">
                            <summary class="flex cursor-pointer list-none flex-wrap items-start justify-between gap-3">
                                <div class="flex items-start gap-2">
                                    <span class="mt-0.5 text-sm text-brand-700 transition-transform group-open:rotate-180" aria-hidden="true">▼</span>
                                    <div>
                                        <h3 class="text-sm font-semibold text-slate-800">{{ ClinicTime::formatInTz($visit->visit_date, $timezone, ['dateStyle' => 'medium']) }}</h3>
                                        <p class="mt-1 text-xs text-slate-500">{{ __('clinical.author') }}: {{ $visit->author?->name ?? '—' }} · {{ ClinicTime::formatInTz($visit->created_at, $timezone) }}</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if ($isDoctor && $visit->can_edit)
                                        <a href="{{ route('clinical.show', $patient->id) }}?edit={{ $visit->id }}#visit-form" class="text-xs font-medium text-brand-700 hover:underline">{{ __('common.edit') }}</a>
                                    @elseif ($isDoctor)
                                        <span class="text-xs text-slate-400">{{ $visit->lock_reason === VisitEditPolicy::DAY_PASSED ? __('clinical.lockedDayPassed') : __('clinical.lockedNotAuthor') }}</span>
                                    @endif
                                </div>
                            </summary>
                            <div class="mt-3 space-y-2">
                                @if ($visit->chief_complaint)
                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('clinical.chiefComplaint') }} (C/C)</p>
                                        <p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ $visit->chief_complaint }}</p>
                                    </div>
                                @endif
                                @if ($visit->assessment)
                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('clinical.ass') }}</p>
                                        <p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ $visit->assessment }}</p>
                                    </div>
                                @endif
                                @if ($visit->notes)
                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('clinical.visitNotes') }}</p>
                                        <p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ $visit->notes }}</p>
                                    </div>
                                @endif

                                @php
                                    $legacyRows = $legacyEyeRows($visit);
                                    $hasLegacyEyeData = false;
                                    foreach ($legacyRows as $legacyRow) {
                                        if (($legacyRow['left'] !== null && $legacyRow['left'] !== '')
                                            || ($legacyRow['right'] !== null && $legacyRow['right'] !== '')) {
                                            $hasLegacyEyeData = true;
                                            break;
                                        }
                                    }
                                @endphp
                                @if ($hasLegacyEyeData)
                                    <div class="overflow-hidden rounded-lg border border-slate-200">
                                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                                            <thead class="bg-slate-50">
                                                <tr>
                                                    <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('common.label') }}</th>
                                                    <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.leftEye') }}</th>
                                                    <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.rightEye') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100">
                                                @foreach ($legacyRows as $legacyRow)
                                                    @if (($legacyRow['left'] !== null && $legacyRow['left'] !== '')
                                                        || ($legacyRow['right'] !== null && $legacyRow['right'] !== ''))
                                                        <tr>
                                                            <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ $legacyRow['label'] }}</td>
                                                            <td class="px-3 py-2 whitespace-pre-wrap text-slate-700">{{ $legacyRow['left'] ?? '—' }}</td>
                                                            <td class="px-3 py-2 whitespace-pre-wrap text-slate-700">{{ $legacyRow['right'] ?? '—' }}</td>
                                                        </tr>
                                                    @endif
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif

                                <div class="mt-3 border-t border-slate-200 pt-3">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('prescription.printableForms') }}</p>

                                    @if ($visit->prescriptionForms->isNotEmpty())
                                        <ul class="mt-2 space-y-2 text-sm">
                                            @foreach ($visit->prescriptionForms as $saved)
                                                <li class="flex flex-wrap items-center gap-2">
                                                    <span class="text-slate-600">
                                                        {{ match ($saved->form_type) {
                                                            PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD => __('prescription.eyeCard'),
                                                            PrescriptionForm::TYPE_SICK_LEAVE => __('prescription.sickLeave'),
                                                            PrescriptionForm::TYPE_OCULAR_MOTILITY => __('prescription.ocularMotility'),
                                                            default => __('prescription.paper'),
                                                        } }}
                                                    </span>
                                                    @if ($saved->prescriber_name)
                                                        <span class="text-xs text-slate-400">{{ $saved->prescriber_name }}</span>
                                                    @endif
                                                    <a href="{{ route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $saved->id]) }}"
                                                       target="_blank" rel="noopener" class="ml-auto text-xs font-medium text-brand-700 hover:underline">{{ __('prescription.view') }}</a>
                                                    @unless ($saved->form_type === PrescriptionForm::TYPE_OCULAR_MOTILITY)
                                                        <a href="{{ route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $saved->id]) }}?print=1"
                                                           target="_blank" rel="noopener" class="text-xs font-medium text-brand-700 hover:underline">{{ __('common.print') }}</a>
                                                    @endunless
                                                    @php $savedFormLocked = $clinicDayPassed($saved->visit?->visit_date?->format('Y-m-d'), $saved->created_at); @endphp
                                                    @if ($isDoctor && ! $savedFormLocked && (string) $saved->prescriber_user_id === (string) auth()->id())
                                                        <a href="{{ route('prescriptions.edit', ['patient' => $patient->id, 'prescription' => $saved->id]) }}"
                                                           class="text-xs font-medium text-slate-600 hover:underline">{{ __('common.edit') }}</a>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <p class="mt-2 text-xs text-slate-500">{{ __('prescription.noForms') }}</p>
                                    @endif

                                    @if ($isDoctor && ! $visitFormsLocked)
                                        <div class="mt-3 flex flex-wrap gap-2">
                                            @foreach ($formTypes as $type => $label)
                                                <a href="{{ route('prescriptions.create', ['patient' => $patient->id, 'form' => $type, 'visit' => $visit->id]) }}"
                                                   target="_blank" rel="noopener" class="btn-secondary btn-sm">
                                                    {{ $label }}
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </details>
                    </article>
                @endforeach
            @endif
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        // Hx of HPN / Hx of DM: the details box is only shown when "yes".
        [['hpnYes', 'clinical-hpn-details-wrap'], ['dmYes', 'clinical-dm-details-wrap']].forEach(function (pair) {
            var radios = document.querySelectorAll('input[name="' + pair[0] + '"]');
            var wrap = document.getElementById(pair[1]);
            if (!radios.length || !wrap) return;
            radios.forEach(function (radio) {
                radio.addEventListener('change', function () {
                    var checked = document.querySelector('input[name="' + pair[0] + '"]:checked');
                    wrap.classList.toggle('hidden', !checked || checked.value !== 'yes');
                });
            });
        });
    })();
</script>
@endpush
