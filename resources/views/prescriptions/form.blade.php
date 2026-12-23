@extends('layouts.app')

@php
    use App\Models\PrescriptionForm;
    use App\Support\Prescriptions\PrescriptionForms;
    use App\Support\Prescriptions\PrescriptionFormValidation;

    $isEyeCard = $formType === PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD;
    $isSickLeave = $formType === PrescriptionForm::TYPE_SICK_LEAVE;
    $isOcular = $formType === PrescriptionForm::TYPE_OCULAR_MOTILITY;
    $isPaper = $formType === PrescriptionForm::TYPE_PRESCRIPTION_PAPER;
    $readOnly = $readOnly ?? false;

    $title = match ($formType) {
        PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD => __('prescription.eyeCard'),
        PrescriptionForm::TYPE_SICK_LEAVE => __('prescription.sickLeave'),
        PrescriptionForm::TYPE_OCULAR_MOTILITY => __('prescription.ocularMotility'),
        default => __('prescription.paper'),
    };

    $v = fn (string $key, mixed $default = '') => old($key, $values[$key] ?? $default);
    $cb = fn (string $key): bool => (bool) old($key, $values[$key] ?? false);
    $tv = fn (?string $key) => $key === null ? null : field_error($key);

    $treatmentRows = old('treatments', $values['treatments'] ?? []);
    if (! is_array($treatmentRows) || $treatmentRows === []) {
        $treatmentRows = [['drugName' => '', 'strength' => '', 'dosageForm' => '', 'dose' => '', 'duration' => '', 'quantity' => '']];
    }

    $lensRows = PrescriptionForms::LENS_OPTIONS;
    $selectedLenses = old('lensOptions', $values['lensOptions'] ?? []);
    $selectedLenses = is_array($selectedLenses) ? $selectedLenses : [];

    $treatmentSpecs = [
        ['drugName', PrescriptionFormValidation::MAX_DRUG_NAME_CHARS, __('prescription.drugName')],
        ['strength', PrescriptionFormValidation::MAX_STRENGTH_CHARS, __('prescription.strength')],
        ['dosageForm', PrescriptionFormValidation::MAX_DOSAGE_FORM_CHARS, __('prescription.dosageForm')],
        ['dose', PrescriptionFormValidation::MAX_DOSE_CHARS, __('prescription.dose')],
        ['duration', PrescriptionFormValidation::MAX_DURATION_CHARS, __('prescription.duration')],
        ['quantity', PrescriptionFormValidation::MAX_QUANTITY_CHARS, __('prescription.quantity')],
    ];

    // A 0-180 protractor drawn over the grid, matching the printed card.
    $protractor = static function (string $label): string {
        $cx = 120.0;
        $cy = 118.0;
        $radius = 96.0;
        $ticks = '';
        $numbers = '';

        for ($deg = 0; $deg <= 180; $deg += 5) {
            $theta = deg2rad((float) $deg);
            $inner = $deg % 10 === 0 ? 82.0 : 87.0;
            $x1 = $cx + $inner * cos($theta);
            $y1 = $cy - $inner * sin($theta);
            $x2 = $cx + $radius * cos($theta);
            $y2 = $cy - $radius * sin($theta);
            $ticks .= sprintf(
                '<line x1="%.2f" y1="%.2f" x2="%.2f" y2="%.2f" stroke="#000000" stroke-width="%s"/>',
                $x1, $y1, $x2, $y2, $deg % 10 === 0 ? '1.4' : '0.7',
            );

            if ($deg % 10 === 0) {
                $tx = $cx + 70.0 * cos($theta);
                $ty = $cy - 70.0 * sin($theta) + 3.0;
                $numbers .= sprintf(
                    '<text x="%.2f" y="%.2f" text-anchor="middle" font-size="7.5" fill="#000000">%d</text>',
                    $tx, $ty, $deg,
                );
            }
        }

        return '<svg viewBox="0 0 240 130" role="img" aria-label="'.e($label).'" class="mx-auto w-56 max-w-full">'
            .'<path d="M 24 118 A 96 96 0 0 1 216 118" fill="none" stroke="#000000" stroke-width="1.6"/>'
            .'<line x1="18" y1="118" x2="222" y2="118" stroke="#000000" stroke-width="1.6"/>'
            .$ticks
            .$numbers
            .'</svg>';
    };
@endphp

@section('title', $title)

@section('content')
    <div class="mx-auto max-w-5xl space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('prescription.title') }}</p>
                <h1 class="text-xl font-semibold text-slate-900">{{ $title }}</h1>
                @unless ($isSickLeave)
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $patient->full_name }}
                        @if ($patient->system_id)
                            · <span class="font-mono">{{ $patient->system_id }}</span>
                        @endif
                    </p>
                @endunless
            </div>
            <a href="{{ route('clinical.show', $patient->id) }}" class="btn-secondary">{{ __('common.back') }}</a>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-700">
                {{ __('common.validationError') }}
            </div>
        @endif

        @if ($signatureUrl === null && ! $isSickLeave)
            <div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-800">
                {{ __('prescription.noSignature') }}
            </div>
        @elseif ($signatureUrl === null && $isSickLeave)
            <div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-800">
                {{ __('prescription.noSignature') }}
            </div>
        @endif

        <form method="POST" action="{{ $action }}" class="card space-y-5 p-5">
            @csrf

            @if ($visit !== null && ! $isSickLeave)
                <input type="hidden" name="visit" value="{{ $visit->id }}">
            @endif
            <input type="hidden" name="visitDate" value="{{ $visitDate }}">

            @unless ($readOnly)
                <p class="text-xs text-slate-500">{{ __('prescription.openFormHint') }}</p>
            @endunless

            @if ($isPaper)
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label class="label" for="form-date">{{ __('prescription.date') }}</label>
                        <input class="input-field" id="form-date" name="date" type="date" value="{{ $v('date') }}" required>
                        @error('date')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label" for="form-patient-name">{{ __('prescription.patientName') }}</label>
                        <input class="input-field" id="form-patient-name" name="patientName" type="text" maxlength="{{ PrescriptionFormValidation::MAX_NAME_CHARS }}" value="{{ $v('patientName') }}" required>
                        @error('patientName')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="form-age">{{ __('prescription.age') }}</label>
                        <input class="input-field" id="form-age" name="age" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('age') }}">
                    </div>
                    <div>
                        <label class="label" for="form-sex">{{ __('prescription.sex') }}</label>
                        <input class="input-field" id="form-sex" name="sex" type="text" maxlength="16" value="{{ $v('sex') }}">
                    </div>
                    <div>
                        <label class="label" for="form-weight">{{ __('prescription.weight') }}</label>
                        <input class="input-field" id="form-weight" name="weight" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('weight') }}">
                    </div>
                    <div>
                        <label class="label" for="form-card-no">{{ __('prescription.cardNo') }}</label>
                        <input class="input-field" id="form-card-no" name="cardNo" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('cardNo') }}">
                    </div>
                </div>

                <div class="flex flex-wrap gap-5 text-sm text-slate-700">
                    <label class="flex items-center gap-2"><input type="checkbox" name="inpatient" value="1" @checked($cb('inpatient'))> {{ __('prescription.inpatient') }}</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="outpatient" value="1" @checked($cb('outpatient'))> {{ __('prescription.outpatient') }}</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="start" value="1" @checked($cb('start'))> {{ __('prescription.start') }}</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="refill" value="1" @checked($cb('refill'))> {{ __('prescription.refill') }}</label>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="sm:col-span-3">
                        <label class="label" for="form-address">{{ __('prescription.address') }}</label>
                        <input class="input-field" id="form-address" name="address" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('address') }}">
                    </div>
                    <div>
                        <label class="label" for="form-region">{{ __('prescription.region') }}</label>
                        <input class="input-field" id="form-region" name="region" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('region') }}">
                    </div>
                    <div>
                        <label class="label" for="form-town">{{ __('prescription.town') }}</label>
                        <input class="input-field" id="form-town" name="town" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('town') }}">
                    </div>
                    <div>
                        <label class="label" for="form-woreda">{{ __('prescription.woreda') }}</label>
                        <input class="input-field" id="form-woreda" name="woreda" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('woreda') }}">
                    </div>
                    <div>
                        <label class="label" for="form-kebele">{{ __('prescription.kebele') }}</label>
                        <input class="input-field" id="form-kebele" name="kebele" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('kebele') }}">
                    </div>
                    <div>
                        <label class="label" for="form-house-no">{{ __('prescription.houseNo') }}</label>
                        <input class="input-field" id="form-house-no" name="houseNo" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('houseNo') }}">
                    </div>
                    <div>
                        <label class="label" for="form-tel-no">{{ __('prescription.telNo') }}</label>
                        <input class="input-field" id="form-tel-no" name="telNo" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('telNo') }}">
                    </div>
                </div>

                <div>
                    <label class="label" for="form-diagnosis">{{ __('prescription.diagnosis') }}</label>
                    <textarea class="input-field min-h-16" id="form-diagnosis" name="diagnosis" rows="2" maxlength="{{ PrescriptionFormValidation::MAX_DIAGNOSIS_CHARS }}">{{ $v('diagnosis') }}</textarea>
                </div>

                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.treatmentGiven') }}</h2>
                        <button type="button" class="btn-secondary btn-sm" data-add-treatment>{{ __('prescription.addTreatment') }}</button>
                    </div>
                    @error('treatments')<p class="text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror

                    <div class="space-y-3" data-treatment-rows>
                        @foreach ($treatmentRows as $index => $row)
                            <div class="rounded-lg border border-slate-200 p-3" data-treatment-row>
                                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach ($treatmentSpecs as [$field, $maxChars, $fieldLabel])
                                        <div>
                                            <label class="label" for="treatment-{{ $index }}-{{ $field }}">{{ $fieldLabel }}</label>
                                            <input class="input-field w-full" id="treatment-{{ $index }}-{{ $field }}" name="treatments[{{ $index }}][{{ $field }}]" type="text" maxlength="{{ $maxChars }}" value="{{ is_array($row) ? ($row[$field] ?? '') : '' }}">
                                        </div>
                                    @endforeach
                                </div>
                                <div class="mt-2 text-right">
                                    <button type="button" class="text-xs font-medium text-red-600 hover:underline" data-remove-treatment>{{ __('prescription.removeTreatment') }}</button>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <template id="treatment-row-template">
                        <div class="rounded-lg border border-slate-200 p-3" data-treatment-row>
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($treatmentSpecs as [$field, $maxChars, $fieldLabel])
                                    <div>
                                        <label class="label" for="treatment-__INDEX__-{{ $field }}">{{ $fieldLabel }}</label>
                                        <input class="input-field w-full" id="treatment-__INDEX__-{{ $field }}" name="treatments[__INDEX__][{{ $field }}]" type="text" maxlength="{{ $maxChars }}" value="">
                                    </div>
                                @endforeach
                            </div>
                            <div class="mt-2 text-right">
                                <button type="button" class="text-xs font-medium text-red-600 hover:underline" data-remove-treatment>{{ __('prescription.removeTreatment') }}</button>
                            </div>
                        </div>
                    </template>
                </div>
            @endif

            @if ($isEyeCard)
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label class="label" for="form-date">{{ __('prescription.date') }}</label>
                        <input class="input-field" id="form-date" name="date" type="date" value="{{ $v('date') }}" required>
                        @error('date')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="form-card-no">{{ __('prescription.cardNo') }}</label>
                        <input class="input-field" id="form-card-no" name="cardNo" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('cardNo') }}">
                    </div>
                    <div>
                        <label class="label" for="form-patient-name">{{ __('prescription.patientName') }}</label>
                        <input class="input-field" id="form-patient-name" name="patientName" type="text" maxlength="{{ PrescriptionFormValidation::MAX_NAME_CHARS }}" value="{{ $v('patientName') }}" required>
                        @error('patientName')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="form-age">{{ __('prescription.age') }}</label>
                        <input class="input-field" id="form-age" name="age" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('age') }}">
                    </div>
                    <div>
                        <label class="label" for="form-sex">{{ __('prescription.sex') }}</label>
                        <input class="input-field" id="form-sex" name="sex" type="text" maxlength="16" value="{{ $v('sex') }}">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="rounded-xl border border-slate-200 p-3">
                        <p class="text-center text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.rightEye') }}</p>
                        {!! $protractor(__('clinical.rightEye')) !!}
                    </div>
                    <div class="rounded-xl border border-slate-200 p-3">
                        <p class="text-center text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.leftEye') }}</p>
                        {!! $protractor(__('clinical.leftEye')) !!}
                    </div>
                </div>

                <div class="space-y-4">
                    @foreach ([['od', __('clinical.rightEye')], ['os', __('clinical.leftEye')]] as [$eye, $eyeLabel])
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200 text-sm">
                                <thead class="bg-slate-50">
                                    <tr>
                                        <th class="px-2 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $eyeLabel }}</th>
                                        <th class="px-2 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('prescription.vision') }}</th>
                                        <th class="px-2 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('prescription.sph') }}</th>
                                        <th class="px-2 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('prescription.cyl') }}</th>
                                        <th class="px-2 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('prescription.axis') }}</th>
                                        <th class="px-2 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('prescription.va') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ([['Distant', __('prescription.distant')], ['Close', __('prescription.close')]] as [$row, $rowLabel])
                                        <tr>
                                            <td class="px-2 py-2 text-slate-700">{{ $rowLabel }}</td>
                                            @foreach ([['Vision', 32], ['Sph', 16], ['Cyl', 16], ['Axis', 16], ['Va', 16]] as [$measure, $max])
                                                @php $name = $eye.$row.$measure; @endphp
                                                <td class="px-2 py-2">
                                                    <label class="sr-only" for="eye-{{ $name }}">{{ $eyeLabel }} {{ $rowLabel }} {{ $measure }}</label>
                                                    <input class="input-field w-24" id="eye-{{ $name }}" name="{{ $name }}" type="text" maxlength="{{ $max }}" value="{{ $v($name) }}">
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endforeach
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="form-distance-pd">{{ __('prescription.distancePd') }}</label>
                        <input class="input-field" id="form-distance-pd" name="distancePd" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('distancePd') }}">
                    </div>
                    <div>
                        <label class="label" for="form-near-pd">{{ __('prescription.nearPd') }}</label>
                        <input class="input-field" id="form-near-pd" name="nearPd" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('nearPd') }}">
                    </div>
                </div>

                <div>
                    <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.lens') }}</h2>
                    <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                        @foreach ($lensRows as $lensRow)
                            @foreach ($lensRow as $lens)
                                @php
                                    $isChecked = in_array($lens, $selectedLenses, true)
                                        || ($lens === 'Blue Cut' && in_array('Blue Block Lens', $selectedLenses, true));
                                @endphp
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="checkbox" name="lensOptions[]" value="{{ $lens }}" @checked($isChecked)>
                                    <span>{{ $lens }}</span>
                                </label>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($isOcular)
                <fieldset @disabled($readOnly) class="space-y-6">
                    <p class="text-xs text-slate-500">{{ __('prescription.ocularPrintNote') }}</p>

                    {{-- 2. History --}}
                    <div class="space-y-3">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularHistory') }}</h2>
                        @foreach ([['cc', 'prescription.ocularCc'], ['hpi', 'prescription.ocularHpi']] as [$field, $labelKey])
                            <div>
                                <label class="label" for="ocular-{{ $field }}">{{ __($labelKey) }}</label>
                                <textarea class="input-field min-h-16" id="ocular-{{ $field }}" name="{{ $field }}" rows="2" maxlength="{{ PrescriptionFormValidation::MAX_DIAGNOSIS_CHARS }}">{{ $v($field) }}</textarea>
                            </div>
                        @endforeach
                        <div>
                            <label class="label" for="ocular-bwTerm">{{ __('prescription.ocularBwTerm') }}</label>
                            <input class="input-field" id="ocular-bwTerm" name="bwTerm" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('bwTerm') }}">
                        </div>
                        @foreach ([['allergies', 'clinical.allergies'], ['meds', 'prescription.ocularMeds'], ['amblyopiaTx', 'prescription.ocularAmblyopiaTx']] as [$field, $labelKey])
                            <div>
                                <label class="label" for="ocular-{{ $field }}">{{ __($labelKey) }}</label>
                                <textarea class="input-field min-h-16" id="ocular-{{ $field }}" name="{{ $field }}" rows="2" maxlength="{{ PrescriptionFormValidation::MAX_DIAGNOSIS_CHARS }}">{{ $v($field) }}</textarea>
                            </div>
                        @endforeach
                        <div>
                            <label class="label" for="ocular-md">{{ __('prescription.ocularMd') }}</label>
                            <input class="input-field" id="ocular-md" name="md" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('md') }}">
                        </div>
                        @foreach ([['ccSecond', 'prescription.ocularCc'], ['hpiSecond', 'prescription.ocularHpi']] as [$field, $labelKey])
                            <div>
                                <label class="label" for="ocular-{{ $field }}">{{ __($labelKey) }}</label>
                                <textarea class="input-field min-h-16" id="ocular-{{ $field }}" name="{{ $field }}" rows="2" maxlength="{{ PrescriptionFormValidation::MAX_DIAGNOSIS_CHARS }}">{{ $v($field) }}</textarea>
                            </div>
                        @endforeach
                    </div>

                    {{-- 3. Background --}}
                    <div class="space-y-3">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularBackground') }}</h2>
                        <div>
                            <label class="label" for="ocular-age">{{ __('prescription.age') }}</label>
                            <input class="input-field max-w-xs" id="ocular-age" name="age" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('age') }}">
                        </div>
                        <div>
                            <p class="label">{{ __('prescription.ocularRos') }}</p>
                            <div class="flex flex-wrap items-center gap-4 text-sm text-slate-700">
                                <label class="flex items-center gap-2"><input type="checkbox" name="rosHa" value="1" @checked($cb('rosHa'))> {{ __('prescription.ocularHa') }}</label>
                                <label class="flex items-center gap-2"><input type="checkbox" name="rosNv" value="1" @checked($cb('rosNv'))> {{ __('prescription.ocularNv') }}</label>
                                <label class="flex items-center gap-2"><input type="checkbox" name="rosPlusMinus" value="1" @checked($cb('rosPlusMinus'))> {{ __('prescription.ocularRosPlusMinus') }}</label>
                                <label class="flex items-center gap-2"><input type="checkbox" name="rosSeeHpPaper" value="1" @checked($cb('rosSeeHpPaper'))> {{ __('prescription.ocularSeeHpPaper') }}</label>
                                <label class="flex items-center gap-2">{{ __('prescription.ocularDated') }}
                                    <input class="input-field w-36" id="ocular-rosDated" name="rosDated" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('rosDated') }}">
                                </label>
                            </div>
                        </div>
                        <div>
                            <label class="label" for="ocular-ctMri">{{ __('prescription.ocularCtMri') }}</label>
                            <input class="input-field" id="ocular-ctMri" name="ctMri" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('ctMri') }}">
                        </div>
                        @foreach ([['pmh', 'prescription.ocularPmh'], ['sh', 'prescription.ocularSh'], ['fh', 'prescription.ocularFh']] as [$field, $labelKey])
                            <div>
                                <label class="label" for="ocular-{{ $field }}">{{ __($labelKey) }}</label>
                                <textarea class="input-field min-h-16" id="ocular-{{ $field }}" name="{{ $field }}" rows="2" maxlength="{{ PrescriptionFormValidation::MAX_DIAGNOSIS_CHARS }}">{{ $v($field) }}</textarea>
                            </div>
                        @endforeach
                        <div>
                            <label class="label" for="ocular-refPcp">{{ __('prescription.ocularRefPcp') }}</label>
                            <input class="input-field" id="ocular-refPcp" name="refPcp" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('refPcp') }}">
                        </div>
                    </div>

                    {{-- 4. Glasses --}}
                    <div class="space-y-3">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularGlasses') }}</h2>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('prescription.ocularRead') }}</p>
                        @foreach ([['readRe', 'prescription.ocularRe'], ['readLe', 'prescription.ocularLe']] as [$prefix, $eyeKey])
                            <div>
                                <p class="label">{{ __($eyeKey) }}</p>
                                <div class="flex flex-wrap gap-2">
                                    <label class="text-xs text-slate-500">{{ __('clinical.sphere') }} <input class="input-field w-24" id="ocular-{{ $prefix }}Sphere" name="{{ $prefix }}Sphere" type="text" maxlength="16" value="{{ $v($prefix.'Sphere') }}"></label>
                                    <label class="text-xs text-slate-500">{{ __('clinical.cylinder') }} <input class="input-field w-24" id="ocular-{{ $prefix }}Cylinder" name="{{ $prefix }}Cylinder" type="text" maxlength="16" value="{{ $v($prefix.'Cylinder') }}"></label>
                                    <label class="text-xs text-slate-500">{{ __('clinical.axis') }} <input class="input-field w-24" id="ocular-{{ $prefix }}Axis" name="{{ $prefix }}Axis" type="text" maxlength="8" value="{{ $v($prefix.'Axis') }}"></label>
                                </div>
                            </div>
                        @endforeach
                        <div>
                            <label class="label" for="ocular-glassesAdd">{{ __('clinical.add') }}</label>
                            <input class="input-field max-w-xs" id="ocular-glassesAdd" name="glassesAdd" type="text" maxlength="{{ PrescriptionFormValidation::MAX_STRENGTH_CHARS }}" value="{{ $v('glassesAdd') }}">
                        </div>
                        @foreach ([['copiedRe', 'copiedLe', 'prescription.ocularCopied'], ['prismRe', 'prismLe', 'prescription.ocularPrism']] as [$reField, $leField, $labelKey])
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="label" for="ocular-{{ $reField }}">{{ __($labelKey) }} {{ __('prescription.ocularRe') }}</label>
                                    <input class="input-field" id="ocular-{{ $reField }}" name="{{ $reField }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v($reField) }}">
                                </div>
                                <div>
                                    <label class="label" for="ocular-{{ $leField }}">{{ __($labelKey) }} {{ __('prescription.ocularLe') }}</label>
                                    <input class="input-field" id="ocular-{{ $leField }}" name="{{ $leField }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v($leField) }}">
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- 5. Vision --}}
                    <div class="space-y-3">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularVision') }}</h2>
                        @foreach ([
                            ['prescription.ocularSnellen', [['visionSnellenRe', 'ocularRe'], ['visionSnellenLe', 'ocularLe']]],
                            ['prescription.ocularCrowded', [['visionCrowdedRe', 'ocularRe'], ['visionCrowdedLe', 'ocularLe']]],
                            ['prescription.ocularSc', [['visionScHotvRe', 'ocularHotvRe'], ['visionScHotvLe', 'ocularHotvLe'], ['visionScHotvBe', 'ocularHotvBe']]],
                            ['prescription.ocularSc', [['visionScAllenRe', 'ocularAllenRe'], ['visionScAllenLe', 'ocularAllenLe'], ['visionScAllenBe', 'ocularAllenBe']]],
                            ['prescription.ocularVisionCc', [['visionCcRe', 'ocularRe'], ['visionCcLe', 'ocularLe'], ['visionCcBe', 'ocularBe']]],
                            ['prescription.ocularNear', [['visionNearRe', 'ocularRe'], ['visionNearLe', 'ocularLe'], ['visionNearBe', 'ocularBe']]],
                        ] as [$groupKey, $fields])
                            <div>
                                <p class="label">
                                    @if ($groupKey === 'prescription.ocularSc')
                                        {{ __('prescription.ocularSc') }}:
                                        @foreach ($fields as [$fieldName])
                                            @if (str_contains($fieldName, 'Hotv')) {{ __('prescription.ocularHotv') }} @else {{ __('prescription.ocularAllen') }} @endif
                                            @break
                                        @endforeach
                                    @else
                                        {{ __($groupKey) }}
                                    @endif
                                </p>
                                <div class="flex flex-wrap gap-3">
                                    @foreach ($fields as [$fieldName, $eyeKey])
                                        @php $eyeLabelKey = str_ends_with($eyeKey, 'Re') || str_ends_with($eyeKey, 'Le') || str_ends_with($eyeKey, 'Be') ? 'prescription.ocular'.substr($eyeKey, -2) : 'prescription.'.$eyeKey; @endphp
                                        <label class="text-xs text-slate-500">
                                            @if ($groupKey === 'prescription.ocularNear') J @endif{{ __($eyeLabelKey) }}
                                            <input class="input-field w-24" id="ocular-{{ $fieldName }}" name="{{ $fieldName }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_STRENGTH_CHARS }}" value="{{ $v($fieldName) }}">
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                        <div>
                            <p class="label">{{ __('prescription.ocularFixFollow') }}</p>
                            @foreach ([['fixFollowRe', 'prescription.ocularRe'], ['fixFollowLe', 'prescription.ocularLe']] as [$field, $eyeKey])
                                <div class="mt-1 flex flex-wrap items-center gap-3 text-sm text-slate-700">
                                    <span class="font-medium">{{ __($eyeKey) }}</span>
                                    @foreach ([['GOOD', 'prescription.ocularGood'], ['FAIR', 'prescription.ocularFair'], ['NO', 'prescription.ocularNo']] as [$option, $optionKey])
                                        <label class="flex items-center gap-1"><input type="radio" name="{{ $field }}" value="{{ $option }}" @checked($v($field) === $option)> {{ __($optionKey) }}</label>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 6. Stereo and 7. W4D --}}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularStereo') }}</h2>
                            <div class="flex flex-wrap items-center gap-3 text-sm text-slate-700">
                                <span class="font-medium">{{ __('prescription.ocularFly') }}</span>
                                @foreach (['+', '-'] as $option)
                                    <label class="flex items-center gap-1"><input type="radio" name="stereoFly" value="{{ $option }}" @checked($v('stereoFly') === $option)> {{ $option }}</label>
                                @endforeach
                            </div>
                            <div>
                                <label class="label" for="ocular-stereoAnim">{{ __('prescription.ocularAnim') }} (/3)</label>
                                <input class="input-field max-w-xs" id="ocular-stereoAnim" name="stereoAnim" type="text" maxlength="{{ PrescriptionFormValidation::MAX_STRENGTH_CHARS }}" value="{{ $v('stereoAnim') }}">
                            </div>
                            <div>
                                <label class="label" for="ocular-stereoDots">{{ __('prescription.ocularDots') }} (/9)</label>
                                <input class="input-field max-w-xs" id="ocular-stereoDots" name="stereoDots" type="text" maxlength="{{ PrescriptionFormValidation::MAX_STRENGTH_CHARS }}" value="{{ $v('stereoDots') }}">
                            </div>
                        </div>
                        <div class="space-y-2">
                            <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularW4d') }}</h2>
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('prescription.ocularColorPlates') }}</p>
                            @foreach ([['w4dColorPlatesRe', 'prescription.ocularRe'], ['w4dColorPlatesLe', 'prescription.ocularLe']] as [$field, $eyeKey])
                                <div>
                                    <label class="label" for="ocular-{{ $field }}">{{ __($eyeKey) }}</label>
                                    <input class="input-field" id="ocular-{{ $field }}" name="{{ $field }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v($field) }}">
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 8. Fixation --}}
                    <div class="space-y-2">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularFixation') }}</h2>
                        <div class="flex flex-wrap gap-4 text-sm text-slate-700">
                            <label class="flex items-center gap-2"><input type="checkbox" name="fixationBoth" value="1" @checked($cb('fixationBoth'))> {{ __('prescription.ocularBoth') }}</label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="fixationRe" value="1" @checked($cb('fixationRe'))> {{ __('prescription.ocularRe') }}</label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="fixationLe" value="1" @checked($cb('fixationLe'))> {{ __('prescription.ocularLe') }}</label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="fixationAlt" value="1" @checked($cb('fixationAlt'))> {{ __('prescription.ocularAlt') }}</label>
                        </div>
                        <div>
                            <label class="label" for="ocular-headPosition">{{ __('prescription.ocularHeadPosition') }}</label>
                            <input class="input-field" id="ocular-headPosition" name="headPosition" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('headPosition') }}">
                        </div>
                    </div>

                    {{-- 9. IOP --}}
                    <div class="space-y-2">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('clinical.intraocularPressure') }}</h2>
                        @foreach ([['iopTonoApplRe', 'iopTonoApplLe', 'prescription.ocularTonoAppl'], ['iopICareRe', 'iopICareLe', 'prescription.ocularICare']] as [$reField, $leField, $labelKey])
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="label" for="ocular-{{ $reField }}">{{ __($labelKey) }} {{ __('prescription.ocularRe') }}</label>
                                    <input class="input-field" id="ocular-{{ $reField }}" name="{{ $reField }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_STRENGTH_CHARS }}" value="{{ $v($reField) }}">
                                </div>
                                <div>
                                    <label class="label" for="ocular-{{ $leField }}">{{ __($labelKey) }} {{ __('prescription.ocularLe') }}</label>
                                    <input class="input-field" id="ocular-{{ $leField }}" name="{{ $leField }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_STRENGTH_CHARS }}" value="{{ $v($leField) }}">
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- 10. Pupils --}}
                    <div class="space-y-2">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularPupils') }}</h2>
                        @foreach ([['pupilsApplRe', 'pupilsApplLe', 'prescription.ocularAppl'], ['pupilsSizeRe', 'pupilsSizeLe', 'prescription.ocularSize']] as [$reField, $leField, $labelKey])
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="label" for="ocular-{{ $reField }}">{{ __($labelKey) }} {{ __('prescription.ocularRe') }}</label>
                                    <input class="input-field" id="ocular-{{ $reField }}" name="{{ $reField }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_STRENGTH_CHARS }}" value="{{ $v($reField) }}">
                                </div>
                                <div>
                                    <label class="label" for="ocular-{{ $leField }}">{{ __($labelKey) }} {{ __('prescription.ocularLe') }}</label>
                                    <input class="input-field" id="ocular-{{ $leField }}" name="{{ $leField }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_STRENGTH_CHARS }}" value="{{ $v($leField) }}">
                                </div>
                            </div>
                        @endforeach
                        <div>
                            <label class="label" for="ocular-pupilsDk">{{ __('prescription.ocularDk') }}</label>
                            <input class="input-field max-w-xs" id="ocular-pupilsDk" name="pupilsDk" type="text" maxlength="{{ PrescriptionFormValidation::MAX_STRENGTH_CHARS }}" value="{{ $v('pupilsDk') }}">
                        </div>
                        <div class="flex flex-wrap items-center gap-3 text-sm text-slate-700">
                            <span class="font-medium">{{ __('prescription.ocularRapd') }}</span>
                            @foreach ([['NO', 'prescription.ocularNo'], ['RE', 'prescription.ocularRe'], ['LE', 'prescription.ocularLe']] as [$option, $optionKey])
                                <label class="flex items-center gap-1"><input type="radio" name="rapd" value="{{ $option }}" @checked($v('rapd') === $option)> {{ __($optionKey) }}</label>
                            @endforeach
                        </div>
                    </div>

                    {{-- 11. Nystagmus and 12. A&O x3 --}}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularNystagmus') }}</h2>
                            <div class="flex flex-wrap items-center gap-3 text-sm text-slate-700">
                                @foreach ([['Y', 'prescription.ocularY'], ['N', 'prescription.ocularN']] as [$option, $optionKey])
                                    <label class="flex items-center gap-1"><input type="radio" name="nystagmus" value="{{ $option }}" @checked($v('nystagmus') === $option)> {{ __($optionKey) }}</label>
                                @endforeach
                            </div>
                            @foreach ([['jerk', 'prescription.ocularJerk'], ['searching', 'prescription.ocularSearching'], ['pendular', 'prescription.ocularPendular']] as [$field, $labelKey])
                                <div>
                                    <label class="label" for="ocular-{{ $field }}">{{ __($labelKey) }}</label>
                                    <input class="input-field" id="ocular-{{ $field }}" name="{{ $field }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v($field) }}">
                                </div>
                            @endforeach
                        </div>
                        <div class="space-y-2">
                            <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularAoX3') }}</h2>
                            <div class="flex flex-wrap items-center gap-3 text-sm text-slate-700">
                                @foreach ([['Y', 'prescription.ocularY'], ['N', 'prescription.ocularN']] as [$option, $optionKey])
                                    <label class="flex items-center gap-1"><input type="radio" name="aox3" value="{{ $option }}" @checked($v('aox3') === $option)> {{ __($optionKey) }}</label>
                                @endforeach
                            </div>
                            <div>
                                <label class="label" for="ocular-mood">{{ __('prescription.ocularMood') }}</label>
                                <input class="input-field" id="ocular-mood" name="mood" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('mood') }}">
                            </div>
                        </div>
                    </div>

                    {{-- 13. SLE --}}
                    <div class="space-y-2">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularSle') }} ({{ __('prescription.ocularRe') }} / {{ __('prescription.ocularLe') }})</h2>
                        @foreach ([
                            ['sleLlRe', 'sleLlLe', 'prescription.ocularLlPtosis'],
                            ['sleCRe', 'sleCLe', 'prescription.ocularCWhiteQuiet'],
                            ['sleKRe', 'sleKLe', 'prescription.ocularKClearKp'],
                            ['sleAcRe', 'sleAcLe', 'prescription.ocularAcDeepQuiet'],
                            ['sleIRe', 'sleILe', 'prescription.ocularIRoundReactive'],
                            ['sleLRe', 'sleLLe', 'prescription.ocularLClear'],
                        ] as [$reField, $leField, $labelKey])
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-[12rem_1fr_1fr] sm:items-end">
                                <span class="text-sm text-slate-700">{{ __($labelKey) }}</span>
                                <div>
                                    <label class="label" for="ocular-{{ $reField }}">{{ __('prescription.ocularRe') }}</label>
                                    <input class="input-field w-full" id="ocular-{{ $reField }}" name="{{ $reField }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v($reField) }}">
                                </div>
                                <div>
                                    <label class="label" for="ocular-{{ $leField }}">{{ __('prescription.ocularLe') }}</label>
                                    <input class="input-field w-full" id="ocular-{{ $leField }}" name="{{ $leField }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v($leField) }}">
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- 14. External --}}
                    <div class="space-y-2">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularExternal') }}</h2>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            @foreach ([['externalRe', 'prescription.ocularRe'], ['externalLe', 'prescription.ocularLe']] as [$field, $eyeKey])
                                <div>
                                    <label class="label" for="ocular-{{ $field }}">{{ __($eyeKey) }}</label>
                                    <input class="input-field" id="ocular-{{ $field }}" name="{{ $field }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v($field) }}">
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 15. Versions (H diagram, markable) --}}
                    <div class="space-y-2">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularVersions') }}</h2>
                        <div class="rounded-lg border border-slate-200 bg-white p-3">
                            @unless($readOnly)
                                <p class="mb-2 text-xs text-slate-500">{{ __('prescription.ocularDiagramHint') }}</p>
                            @endunless
                            <div class="flex justify-center">
                                <div class="ocular-diagram relative inline-block" data-diagram="versionsDiagram" data-readonly="{{ $readOnly ? '1' : '0' }}">
                                    <svg viewBox="0 0 240 160" width="240" height="160" class="block select-none" aria-label="{{ __('prescription.ocularVersions') }}" role="img">
                                        <rect x="0.5" y="0.5" width="239" height="159" fill="none" stroke="#cbd5e1" stroke-width="1"/>
                                        {{-- The H of the versions (9 gaze positions) --}}
                                        <line x1="50" y1="30" x2="50" y2="130" stroke="#334155" stroke-width="1.5"/>
                                        <line x1="190" y1="30" x2="190" y2="130" stroke="#334155" stroke-width="1.5"/>
                                        <line x1="50" y1="80" x2="190" y2="80" stroke="#334155" stroke-width="1.5"/>
                                        {{-- position dots --}}
                                        @foreach ([[50,30],[120,30],[190,30],[50,80],[120,80],[190,80],[50,130],[120,130],[190,130]] as [$dx,$dy])
                                            <circle cx="{{ $dx }}" cy="{{ $dy }}" r="2.5" fill="#64748b"/>
                                        @endforeach
                                    </svg>
                                    <div class="ocular-diagram-marks pointer-events-none absolute inset-0"></div>
                                    <input type="hidden" name="versionsDiagram" value="{{ $v('versionsDiagram') }}">
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 16. Motility --}}
                    <div class="space-y-2">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularMotilityHeading') }}</h2>
                        <div class="grid grid-cols-1 gap-4 lg:grid-cols-[1fr_auto] lg:items-start">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                @foreach ([
                                    ['motilityDistCc', 'prescription.ocularDistCc'],
                                    ['motilityDistSc', 'prescription.ocularDistSc'],
                                    ['motilityNearCc', 'prescription.ocularNearCc'],
                                    ['motilityNearSc', 'prescription.ocularNearSc'],
                                    ['motilityNearCcAdd', 'prescription.ocularNearCcAdd'],
                                ] as [$field, $labelKey])
                                    <div>
                                        <label class="label" for="ocular-{{ $field }}">{{ __($labelKey) }}</label>
                                        <input class="input-field w-full" id="ocular-{{ $field }}" name="{{ $field }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v($field) }}">
                                    </div>
                                @endforeach
                            </div>
                            <div class="rounded-lg border border-slate-200 bg-white p-3">
                                @unless($readOnly)
                                <p class="mb-2 text-xs text-slate-500">{{ __('prescription.ocularDiagramHint') }}</p>
                            @endunless
                                <div class="flex justify-center">
                                    <div class="ocular-diagram relative inline-block" data-diagram="motilityDiagram" data-readonly="{{ $readOnly ? '1' : '0' }}">
                                        <svg viewBox="0 0 220 170" width="220" height="170" class="block select-none" aria-label="{{ __('prescription.ocularMotilityHeading') }}" role="img">
                                            <rect x="0.5" y="0.5" width="219" height="169" fill="none" stroke="#cbd5e1" stroke-width="1"/>
                                            {{-- 3x3 motility grid --}}
                                            <line x1="50" y1="35" x2="170" y2="35" stroke="#334155" stroke-width="1"/>
                                            <line x1="50" y1="75" x2="170" y2="75" stroke="#334155" stroke-width="1"/>
                                            <line x1="50" y1="115" x2="170" y2="115" stroke="#334155" stroke-width="1"/>
                                            <line x1="50" y1="35" x2="50" y2="115" stroke="#334155" stroke-width="1"/>
                                            <line x1="110" y1="35" x2="110" y2="115" stroke="#334155" stroke-width="1"/>
                                            <line x1="170" y1="35" x2="170" y2="115" stroke="#334155" stroke-width="1"/>
                                            {{-- two curved arrows as drawn on the form --}}
                                            <path d="M 35 140 C 70 150, 150 150, 185 140" fill="none" stroke="#334155" stroke-width="1.2"/>
                                            <polyline points="40,136 35,140 41,144" fill="none" stroke="#334155" stroke-width="1.2"/>
                                            <polyline points="179,144 185,140 180,136" fill="none" stroke="#334155" stroke-width="1.2"/>
                                            <path d="M 35 20 C 70 10, 150 10, 185 20" fill="none" stroke="#334155" stroke-width="1.2"/>
                                            <polyline points="40,24 35,20 41,16" fill="none" stroke="#334155" stroke-width="1.2"/>
                                            <polyline points="179,16 185,20 180,24" fill="none" stroke="#334155" stroke-width="1.2"/>
                                        </svg>
                                        <div class="ocular-diagram-marks pointer-events-none absolute inset-0"></div>
                                        <input type="hidden" name="motilityDiagram" value="{{ $v('motilityDiagram') }}">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 17. NPA / NPC / Converg / DMR / Near / Pattern --}}
                    <div class="space-y-3">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            @foreach ([
                                ['npa', 'prescription.ocularNpa'],
                                ['npc', 'prescription.ocularNpc'],
                                ['convergDist', 'prescription.ocularConvergDist'],
                                ['dmr', 'prescription.ocularDmr'],
                            ] as [$field, $labelKey])
                                <div>
                                    <label class="label" for="ocular-{{ $field }}">{{ __($labelKey) }}</label>
                                    <input class="input-field w-full" id="ocular-{{ $field }}" name="{{ $field }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v($field) }}">
                                </div>
                            @endforeach
                        </div>
                        <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="sensorimotor" value="1" @checked($cb('sensorimotor'))> {{ __('prescription.ocularSensorimotor') }}</label>
                        <div>
                            <label class="label" for="ocular-near">{{ __('prescription.ocularNearPt') }}</label>
                            <input class="input-field max-w-xs" id="ocular-near" name="near" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('near') }}">
                        </div>
                        <div class="flex flex-wrap items-center gap-3 text-sm text-slate-700">
                            <span class="font-medium">{{ __('prescription.ocularPattern') }}</span>
                            @foreach (['A', 'V', 'X'] as $option)
                                <label class="flex items-center gap-1"><input type="radio" name="pattern" value="{{ $option }}" @checked($v('pattern') === $option)> {{ $option }}</label>
                            @endforeach
                        </div>
                        <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="nearExamUnremarkable" value="1" @checked($cb('nearExamUnremarkable'))> {{ __('prescription.ocularNearExamUnremarkable') }}</label>
                    </div>

                    {{-- 18. Fundus --}}
                    <div class="space-y-2">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('clinical.fundus') }}</h2>
                        <div class="grid grid-cols-1 gap-4 lg:grid-cols-[1fr_auto] lg:items-start">
                            <div class="space-y-2">
                                @foreach ([
                                    ['onRe', 'onLe', 'prescription.ocularOn', 'prescription.ocularSharpBordersPallor'],
                                    ['retinaRe', 'retinaLe', 'prescription.ocularRetina', 'prescription.ocularFlat'],
                                    ['cdRe', 'cdLe', 'prescription.ocularCd', null],
                                ] as [$reField, $leField, $labelKey, $hintKey])
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="label" for="ocular-{{ $reField }}">{{ __($labelKey) }} {{ __('prescription.ocularRe') }}@if ($hintKey) ({{ __($hintKey) }}) @endif</label>
                                            <input class="input-field" id="ocular-{{ $reField }}" name="{{ $reField }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v($reField) }}">
                                        </div>
                                        <div>
                                            <label class="label" for="ocular-{{ $leField }}">{{ __($labelKey) }} {{ __('prescription.ocularLe') }}@if ($hintKey) ({{ __($hintKey) }}) @endif</label>
                                            <input class="input-field" id="ocular-{{ $leField }}" name="{{ $leField }}" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v($leField) }}">
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="rounded-lg border border-slate-200 bg-white p-3">
                                @unless($readOnly)
                                <p class="mb-2 text-xs text-slate-500">{{ __('prescription.ocularDiagramHint') }}</p>
                            @endunless
                                <div class="flex flex-wrap justify-center gap-6">
                                    @foreach ([['fundusReDiagram', 'RE'], ['fundusLeDiagram', 'LE']] as [$diagramField, $eyeLabel])
                                        <div class="text-center">
                                            <p class="mb-1 text-xs font-semibold text-slate-600">{{ $eyeLabel }}</p>
                                            <div class="ocular-diagram relative inline-block" data-diagram="{{ $diagramField }}" data-readonly="{{ $readOnly ? '1' : '0' }}">
                                                <svg viewBox="0 0 150 150" width="150" height="150" class="block select-none" aria-label="{{ __('clinical.fundus') }} {{ $eyeLabel }}" role="img">
                                                    <circle cx="75" cy="75" r="62" fill="none" stroke="#334155" stroke-width="1.2"/>
                                                    {{-- central dot as drawn on the form --}}
                                                    <circle cx="75" cy="75" r="2.5" fill="#000000"/>
                                                </svg>
                                                <div class="ocular-diagram-marks pointer-events-none absolute inset-0"></div>
                                                <input type="hidden" name="{{ $diagramField }}" value="{{ $v($diagramField) }}">
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 19. TIME --}}
                    <div class="space-y-2">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularTime') }}:</h2>
                        <div class="flex flex-wrap gap-4 text-sm text-slate-700">
                            <label class="flex items-center gap-2"><input type="checkbox" name="timeC1" value="1" @checked($cb('timeC1'))> {{ __('prescription.ocularC1') }}</label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="timeM1" value="1" @checked($cb('timeM1'))> {{ __('prescription.ocularM1') }}</label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="timeN25" value="1" @checked($cb('timeN25'))> {{ __('prescription.ocularN25') }}</label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="timeCm" value="1" @checked($cb('timeCm'))> {{ __('prescription.ocularCm') }}</label>
                        </div>
                    </div>

                    {{-- 20. Prism --}}
                    <div class="space-y-2">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('prescription.ocularPrism') }}</h2>
                        @foreach ([['examPrismRe', 'prescription.ocularRe'], ['examPrismLe', 'prescription.ocularLe']] as [$prefix, $eyeKey])
                            <div>
                                <p class="label">{{ __($eyeKey) }}</p>
                                <div class="flex flex-wrap gap-2">
                                    <label class="text-xs text-slate-500">+ <input class="input-field w-24" id="ocular-{{ $prefix }}Plus" name="{{ $prefix }}Plus" type="text" maxlength="16" value="{{ $v($prefix.'Plus') }}"></label>
                                    <label class="text-xs text-slate-500">x <input class="input-field w-24" id="ocular-{{ $prefix }}X" name="{{ $prefix }}X" type="text" maxlength="16" value="{{ $v($prefix.'X') }}"></label>
                                    <label class="text-xs text-slate-500">{{ __('prescription.ocularDegrees') }} <input class="input-field w-24" id="ocular-{{ $prefix }}Degrees" name="{{ $prefix }}Degrees" type="text" maxlength="16" value="{{ $v($prefix.'Degrees') }}"></label>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- 21. Impression and Plan, 22. F/U --}}
                    <div class="space-y-3">
                        <div>
                            <label class="label" for="ocular-impression">{{ __('prescription.ocularImpression') }}</label>
                            <textarea class="input-field min-h-20" id="ocular-impression" name="impression" rows="3" maxlength="5000">{{ $v('impression') }}</textarea>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_14rem] sm:items-start">
                            <div>
                                <label class="label" for="ocular-plan">{{ __('prescription.ocularPlan') }}</label>
                                <textarea class="input-field min-h-20" id="ocular-plan" name="plan" rows="3" maxlength="5000">{{ $v('plan') }}</textarea>
                            </div>
                            <div>
                                <label class="label" for="ocular-cvf">{{ __('prescription.ocularCvf') }}</label>
                                <input class="input-field" id="ocular-cvf" name="cvf" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('cvf') }}">
                                <div class="mt-3">
                                    <label class="label" for="ocular-fu">{{ __('prescription.ocularFu') }}</label>
                                    <input class="input-field" id="ocular-fu" name="fu" type="text" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('fu') }}">
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 23. Photos, OCT, VF --}}
                    <div class="flex flex-wrap gap-5 text-sm text-slate-700">
                        <label class="flex items-center gap-2"><input type="checkbox" name="photos" value="1" @checked($cb('photos'))> {{ __('prescription.ocularPhotos') }}</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="oct" value="1" @checked($cb('oct'))> {{ __('prescription.ocularOct') }}</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="vf" value="1" @checked($cb('vf'))> {{ __('prescription.ocularVf') }}</label>
                    </div>

                    {{-- 24. Attestations --}}
                    <div class="space-y-3 text-sm text-slate-700">
                        <p>
                            {{ __('prescription.ocularAttestScribedA') }}
                            <input class="input-field mx-1 inline w-44" id="ocular-scribedBy" name="scribedBy" type="text" aria-label="{{ __('prescription.ocularScribedBy') }}" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('scribedBy') }}">
                            {{ __('prescription.ocularAttestScribedB') }}
                            <input class="input-field mx-1 inline w-44" id="ocular-scribedForDr" name="scribedForDr" type="text" aria-label="{{ __('prescription.ocularScribedFor') }}" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('scribedForDr') }}">
                            {{ __('prescription.ocularAttestScribedC') }}
                        </p>
                        <p>
                            {{ __('prescription.ocularAttestExaminedA') }}
                            <input class="input-field mx-1 inline w-44" id="ocular-examinedDr" name="examinedDr" type="text" aria-label="{{ __('prescription.ocularDoctor') }}" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('examinedDr') }}">
                            {{ __('prescription.ocularAttestExaminedB') }}
                            <input class="input-field mx-1 inline w-44" id="ocular-impressionByDr" name="impressionByDr" type="text" aria-label="{{ __('prescription.ocularImpressionBy') }}" maxlength="{{ PrescriptionFormValidation::MAX_FIELD_CHARS }}" value="{{ $v('impressionByDr') }}">{{ __('prescription.ocularAttestExaminedC') }}
                        </p>
                        <p>{{ __('prescription.ocularAttestFamily') }}</p>
                    </div>

                    {{-- 25. Date (signature from the prescriber block below) --}}
                    <div class="max-w-xs">
                        <label class="label" for="ocular-date">{{ __('prescription.date') }}</label>
                        <input class="input-field" id="ocular-date" name="date" type="date" value="{{ $v('date') }}" required>
                        @error('date')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                </fieldset>
            @endif

            @if ($isSickLeave)
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label class="label" for="form-date">{{ __('prescription.date') }}</label>
                        <input class="input-field" id="form-date" name="date" type="date" value="{{ $v('date') }}">
                        @error('date')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="form-card-no">{{ __('prescription.cardNo') }}</label>
                        <input class="input-field" id="form-card-no" name="cardNo" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('cardNo') }}">
                        @error('cardNo')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div class="md:col-span-2">
                        <label class="label" for="form-patient-name">{{ __('prescription.patientName') }}</label>
                        <input class="input-field" id="form-patient-name" name="patientName" type="text" maxlength="{{ PrescriptionFormValidation::MAX_NAME_CHARS }}" value="{{ $v('patientName') }}">
                        @error('patientName')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="form-age">{{ __('prescription.age') }}</label>
                        <input class="input-field" id="form-age" name="age" type="text" maxlength="{{ PrescriptionFormValidation::MAX_SHORT_CHARS }}" value="{{ $v('age') }}">
                        @error('age')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="form-sex">{{ __('prescription.sex') }}</label>
                        <input class="input-field" id="form-sex" name="sex" type="text" maxlength="16" value="{{ $v('sex') }}">
                        @error('sex')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div class="md:col-span-2">
                        <label class="label" for="form-diagnosis">{{ __('prescription.diagnosis') }}</label>
                        <input class="input-field" id="form-diagnosis" name="diagnosis" type="text" maxlength="{{ PrescriptionFormValidation::MAX_DIAGNOSIS_CHARS }}" value="{{ $v('diagnosis') }}" required>
                        @error('diagnosis')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="form-from-date">{{ __('prescription.fromDate') }}</label>
                        <input class="input-field" id="form-from-date" name="fromDate" type="date" value="{{ $v('fromDate') }}" required>
                        @error('fromDate')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="form-to-date">{{ __('prescription.toDate') }}</label>
                        <input class="input-field" id="form-to-date" name="toDate" type="date" value="{{ $v('toDate') }}" required>
                        @error('toDate')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                    <div class="md:col-span-2">
                        <label class="label" for="form-reason">{{ __('prescription.reason') }}</label>
                        <textarea class="input-field min-h-28" id="form-reason" name="reason" rows="4" maxlength="{{ PrescriptionFormValidation::MAX_TEXT_CHARS }}" required>{{ $v('reason') !== '' ? $v('reason') : $v('text') }}</textarea>
                        @error('reason')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
                    </div>
                </div>
            @endif

            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                    {{ $isSickLeave ? __('prescription.certifiedBy') : __('prescription.prescribedBy') }}
                </p>
                <p class="mt-1 text-sm font-medium text-slate-800">{{ $staff?->full_name ?? '—' }}</p>
                @if ($staff?->job_title)
                    <p class="text-xs text-slate-500">{{ $staff->job_title }}</p>
                @endif
                @if ($staff?->registration)
                    <p class="text-xs text-slate-500">{{ __('staff.registration') }}: {{ $staff->registration }}</p>
                @endif

                <div class="mt-2 flex items-center gap-3">
                    @if ($signatureUrl !== null)
                        <img src="{{ $signatureUrl }}" alt="{{ __('prescription.signature') }}" class="h-16 rounded border border-slate-200 bg-white object-contain px-2">
                        <span class="text-xs text-slate-500">{{ $isSickLeave ? __('prescription.signature') : __('prescription.sign') }}</span>
                    @else
                        <span class="text-xs font-medium text-amber-700">{{ __('prescription.noSignature') }}</span>
                    @endif
                </div>
                @error('signature')<p class="mt-1 text-xs font-medium text-red-600">{{ $tv($message) }}</p>@enderror
            </div>

            <div class="flex items-center gap-2">
                @unless ($readOnly)
                    <button type="submit" class="btn-primary">{{ __('common.save') }}</button>
                    <a href="{{ route('clinical.show', $patient->id) }}" class="btn-secondary">{{ __('common.cancel') }}</a>
                @else
                    <a href="{{ route('clinical.show', $patient->id) }}" class="btn-secondary">{{ __('common.back') }}</a>
                @endunless
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    @if ($isOcular)
        <script>
            (function () {
                document.querySelectorAll('[data-diagram]').forEach(function (wrap) {
                    var input = wrap.querySelector('input[type="hidden"]');
                    var marksLayer = wrap.querySelector('.ocular-diagram-marks');
                    var svg = wrap.querySelector('svg');
                    var readOnly = wrap.getAttribute('data-readonly') === '1';
                    if (!input || !marksLayer || !svg) return;

                    var marks = [];
                    try {
                        var parsed = JSON.parse(input.value || '[]');
                        if (Array.isArray(parsed)) {
                            marks = parsed.filter(function (p) {
                                return p && typeof p.x === 'number' && typeof p.y === 'number'
                                    && isFinite(p.x) && isFinite(p.y);
                            }).map(function (p) {
                                return { x: p.x, y: p.y };
                            });
                        }
                    } catch (e) {
                        marks = [];
                    }

                    function render() {
                        marksLayer.innerHTML = '';
                        marks.forEach(function (p, idx) {
                            var dot = document.createElement('span');
                            dot.style.position = 'absolute';
                            dot.style.left = p.x + '%';
                            dot.style.top = p.y + '%';
                            dot.style.width = '10px';
                            dot.style.height = '10px';
                            dot.style.marginLeft = '-5px';
                            dot.style.marginTop = '-5px';
                            dot.style.borderRadius = '9999px';
                            dot.style.background = '#dc2626';
                            dot.style.border = '1px solid #fff';
                            dot.style.boxShadow = '0 0 0 1px #dc2626';
                            dot.style.pointerEvents = readOnly ? 'none' : 'auto';
                            dot.style.cursor = readOnly ? 'default' : 'pointer';
                            if (!readOnly) {
                                dot.title = 'Remove';
                                dot.addEventListener('click', function (ev) {
                                    ev.stopPropagation();
                                    marks.splice(idx, 1);
                                    sync();
                                });
                            }
                            marksLayer.appendChild(dot);
                        });
                    }

                    function sync() {
                        input.value = marks.length ? JSON.stringify(marks) : '';
                        render();
                    }

                    if (!readOnly) {
                        wrap.style.cursor = 'crosshair';
                        wrap.addEventListener('click', function (ev) {
                            if (ev.target !== svg && !svg.contains(ev.target) && ev.target !== wrap && ev.target !== marksLayer) {
                                return;
                            }
                            var rect = wrap.getBoundingClientRect();
                            if (!rect.width || !rect.height) return;
                            var x = ((ev.clientX - rect.left) / rect.width) * 100;
                            var y = ((ev.clientY - rect.top) / rect.height) * 100;
                            x = Math.max(0, Math.min(100, Math.round(x * 100) / 100));
                            y = Math.max(0, Math.min(100, Math.round(y * 100) / 100));
                            marks.push({ x: x, y: y });
                            sync();
                        });
                    }

                    render();
                });
            })();
        </script>
    @endif
    @if ($isPaper)
        <script>
            (function () {
                var wrap = document.querySelector('[data-treatment-rows]');
                var template = document.getElementById('treatment-row-template');
                var add = document.querySelector('[data-add-treatment]');
                if (!wrap || !template || !add) return;

                var nextIndex = wrap.querySelectorAll('[data-treatment-row]').length;

                add.addEventListener('click', function () {
                    wrap.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(nextIndex)));
                    nextIndex += 1;
                });

                wrap.addEventListener('click', function (event) {
                    var remove = event.target.closest('[data-remove-treatment]');
                    if (!remove) return;
                    var row = remove.closest('[data-treatment-row]');
                    if (row) row.remove();
                });
            })();
        </script>
    @endif
@endpush
