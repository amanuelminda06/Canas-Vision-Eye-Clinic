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

    $v = $editing;

    $left = [
        'acuity'   => old('leftEyeVisualAcuity',   $v?->left_eye_visual_acuity   ?? ''),
        'iop'      => old('leftEyeIntraocularPressure', $v?->left_eye_intraocular_pressure ?? ''),
        'sphere'   => old('leftEyeSphere',   $v?->left_eye_sphere   ?? ''),
        'cylinder' => old('leftEyeCylinder', $v?->left_eye_cylinder ?? ''),
        'axis'     => old('leftEyeAxis',     $v?->left_eye_axis     ?? ''),
        'findings' => old('leftEyeFindings', $v?->left_eye_findings ?? ''),
        'drugs'    => old('leftEyeDrugs',    $v?->left_eye_drugs    ?? ''),
    ];

    $right = [
        'acuity'   => old('rightEyeVisualAcuity',   $v?->right_eye_visual_acuity   ?? ''),
        'iop'      => old('rightEyeIntraocularPressure', $v?->right_eye_intraocular_pressure ?? ''),
        'sphere'   => old('rightEyeSphere',   $v?->right_eye_sphere   ?? ''),
        'cylinder' => old('rightEyeCylinder', $v?->right_eye_cylinder ?? ''),
        'axis'     => old('rightEyeAxis',     $v?->right_eye_axis     ?? ''),
        'findings' => old('rightEyeFindings', $v?->right_eye_findings ?? ''),
        'drugs'    => old('rightEyeDrugs',    $v?->right_eye_drugs    ?? ''),
    ];

    $rxText = function (?string $sphere, ?string $cylinder, ?string $axis): ?string {
        $parts = array_filter([$sphere, $cylinder], fn ($v) => $v !== null && $v !== '');
        $text = implode('/', $parts);
        if ($axis !== null && $axis !== '') {
            $text .= '@'.$axis;
        }

        return $text !== '' ? $text : null;
    };

    $eyeRows = function ($visit) use ($rxText): array {
        return [
            ['label' => __('clinical.visualAcuity'), 'kind' => 'single',
             'left' => $visit->left_eye_visual_acuity, 'right' => $visit->right_eye_visual_acuity],
            ['label' => __('clinical.intraocularPressure'), 'kind' => 'single',
             'left' => $visit->left_eye_intraocular_pressure, 'right' => $visit->right_eye_intraocular_pressure],
            ['label' => __('clinical.rx'), 'kind' => 'rx',
             'left' => $rxText($visit->left_eye_sphere, $visit->left_eye_cylinder, $visit->left_eye_axis),
             'right' => $rxText($visit->right_eye_sphere, $visit->right_eye_cylinder, $visit->right_eye_axis)],
            ['label' => __('clinical.findings'), 'kind' => 'single',
             'left' => $visit->left_eye_findings, 'right' => $visit->right_eye_findings],
            ['label' => __('clinical.rxDrugs'), 'kind' => 'single',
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

                <table id="eye-exam-table" class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Label</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.leftEye') }}</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.rightEye') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        {{-- Visual acuity --}}
                        <tr>
                            <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ __('clinical.visualAcuity') }}</td>
                            <td class="px-3 py-2">
                                <input class="input-field" id="leftEye-acuity" name="leftEyeVisualAcuity" type="text" maxlength="32"
                                       value="{{ $left['acuity'] }}"
                                       aria-label="{{ __('clinical.leftEye') }} · {{ __('clinical.visualAcuity') }}"
                                       @if ($errors->has('leftEyeVisualAcuity')) aria-invalid="true" @endif>
                                @error('leftEyeVisualAcuity')
                                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                @enderror
                            </td>
                            <td class="px-3 py-2">
                                <input class="input-field" id="rightEye-acuity" name="rightEyeVisualAcuity" type="text" maxlength="32"
                                       value="{{ $right['acuity'] }}"
                                       aria-label="{{ __('clinical.rightEye') }} · {{ __('clinical.visualAcuity') }}"
                                       @if ($errors->has('rightEyeVisualAcuity')) aria-invalid="true" @endif>
                                @error('rightEyeVisualAcuity')
                                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                @enderror
                            </td>
                        </tr>

                        {{-- Intraocular pressure --}}
                        <tr>
                            <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ __('clinical.intraocularPressure') }}</td>
                            <td class="px-3 py-2">
                                <input class="input-field" id="leftEye-iop" name="leftEyeIntraocularPressure" type="text" maxlength="16"
                                       value="{{ $left['iop'] }}"
                                       aria-label="{{ __('clinical.leftEye') }} · {{ __('clinical.intraocularPressure') }}"
                                       @if ($errors->has('leftEyeIntraocularPressure')) aria-invalid="true" @endif>
                                @error('leftEyeIntraocularPressure')
                                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                @enderror
                            </td>
                            <td class="px-3 py-2">
                                <input class="input-field" id="rightEye-iop" name="rightEyeIntraocularPressure" type="text" maxlength="16"
                                       value="{{ $right['iop'] }}"
                                       aria-label="{{ __('clinical.rightEye') }} · {{ __('clinical.intraocularPressure') }}"
                                       @if ($errors->has('rightEyeIntraocularPressure')) aria-invalid="true" @endif>
                                @error('rightEyeIntraocularPressure')
                                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                @enderror
                            </td>
                        </tr>

                        {{-- Refraction: sphere / cylinder @ axis (side by side in one row) --}}
                        <tr>
                            <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ __('clinical.rx') }}</td>
                            <td class="px-3 py-2">
                                <div class="flex flex-col sm:flex-row gap-2 sm:items-baseline">
                                    <div class="flex flex-col gap-1">
                                        <label class="label block text-xs" for="leftEye-sphere">{{ __('clinical.sphere') }}</label>
                                        <input class="input-field" id="leftEye-sphere" name="leftEyeSphere" type="text" maxlength="16"
                                               value="{{ $left['sphere'] }}"
                                               aria-label="{{ __('clinical.leftEye') }} · {{ __('clinical.rx') }} · {{ __('clinical.sphere') }}"
                                               @if ($errors->has('leftEyeSphere')) aria-invalid="true" @endif>
                                        @error('leftEyeSphere')
                                            <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                        @enderror
                                    </div>
                                    <div class="flex flex-col gap-1">
                                        <label class="label block text-xs" for="leftEye-cylinder">{{ __('clinical.cylinder') }}</label>
                                        <input class="input-field" id="leftEye-cylinder" name="leftEyeCylinder" type="text" maxlength="16"
                                               value="{{ $left['cylinder'] }}"
                                               aria-label="{{ __('clinical.leftEye') }} · {{ __('clinical.rx') }} · {{ __('clinical.cylinder') }}"
                                               @if ($errors->has('leftEyeCylinder')) aria-invalid="true" @endif>
                                        @error('leftEyeCylinder')
                                            <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                        @enderror
                                    </div>
                                    <div class="flex flex-col gap-1">
                                        <label class="label block text-xs" for="leftEye-axis">{{ __('clinical.axis') }}</label>
                                        <input class="input-field" id="leftEye-axis" name="leftEyeAxis" type="text" maxlength="8"
                                               value="{{ $left['axis'] }}"
                                               aria-label="{{ __('clinical.leftEye') }} · {{ __('clinical.rx') }} · {{ __('clinical.axis') }}"
                                               @if ($errors->has('leftEyeAxis')) aria-invalid="true" @endif>
                                        @error('leftEyeAxis')
                                            <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                        @enderror
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex flex-col sm:flex-row gap-2 sm:items-baseline">
                                    <div class="flex flex-col gap-1">
                                        <label class="label block text-xs" for="rightEye-sphere">{{ __('clinical.sphere') }}</label>
                                        <input class="input-field" id="rightEye-sphere" name="rightEyeSphere" type="text" maxlength="16"
                                               value="{{ $right['sphere'] }}"
                                               aria-label="{{ __('clinical.rightEye') }} · {{ __('clinical.rx') }} · {{ __('clinical.sphere') }}"
                                               @if ($errors->has('rightEyeSphere')) aria-invalid="true" @endif>
                                        @error('rightEyeSphere')
                                            <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                        @enderror
                                    </div>
                                    <div class="flex flex-col gap-1">
                                        <label class="label block text-xs" for="rightEye-cylinder">{{ __('clinical.cylinder') }}</label>
                                        <input class="input-field" id="rightEye-cylinder" name="rightEyeCylinder" type="text" maxlength="16"
                                               value="{{ $right['cylinder'] }}"
                                               aria-label="{{ __('clinical.rightEye') }} · {{ __('clinical.rx') }} · {{ __('clinical.cylinder') }}"
                                               @if ($errors->has('rightEyeCylinder')) aria-invalid="true" @endif>
                                        @error('rightEyeCylinder')
                                            <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                        @enderror
                                    </div>
                                    <div class="flex flex-col gap-1">
                                        <label class="label block text-xs" for="rightEye-axis">{{ __('clinical.axis') }}</label>
                                        <input class="input-field" id="rightEye-axis" name="rightEyeAxis" type="text" maxlength="8"
                                               value="{{ $right['axis'] }}"
                                               aria-label="{{ __('clinical.rightEye') }} · {{ __('clinical.rx') }} · {{ __('clinical.axis') }}"
                                               @if ($errors->has('rightEyeAxis')) aria-invalid="true" @endif>
                                        @error('rightEyeAxis')
                                            <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                        @enderror
                                    </div>
                                </div>
                            </td>
                        </tr>

                        {{-- Diagnostic findings --}}
                        <tr>
                            <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ __('clinical.findings') }}</td>
                            <td class="px-3 py-2">
                                <textarea class="input-field min-h-16" id="leftEye-findings" name="leftEyeFindings" rows="2" maxlength="2000"
                                          aria-label="{{ __('clinical.leftEye') }} · {{ __('clinical.findings') }}"
                                          @if ($errors->has('leftEyeFindings')) aria-invalid="true" @endif>{{ $left['findings'] }}</textarea>
                                @error('leftEyeFindings')
                                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                @enderror
                            </td>
                            <td class="px-3 py-2">
                                <textarea class="input-field min-h-16" id="rightEye-findings" name="rightEyeFindings" rows="2" maxlength="2000"
                                          aria-label="{{ __('clinical.rightEye') }} · {{ __('clinical.findings') }}"
                                          @if ($errors->has('rightEyeFindings')) aria-invalid="true" @endif>{{ $right['findings'] }}</textarea>
                                @error('rightEyeFindings')
                                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                @enderror
                            </td>
                        </tr>

                        {{-- Rx drugs (last row) --}}
                        <tr>
                            <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ __('clinical.rxDrugs') }}</td>
                            <td class="px-3 py-2">
                                <textarea class="input-field min-h-16" id="leftEye-drugs" name="leftEyeDrugs" rows="2" maxlength="2000"
                                          aria-label="{{ __('clinical.leftEye') }} · {{ __('clinical.rxDrugs') }}"
                                          @if ($errors->has('leftEyeDrugs')) aria-invalid="true" @endif>{{ $left['drugs'] }}</textarea>
                                @error('leftEyeDrugs')
                                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                @enderror
                            </td>
                            <td class="px-3 py-2">
                                <textarea class="input-field min-h-16" id="rightEye-drugs" name="rightEyeDrugs" rows="2" maxlength="2000"
                                          aria-label="{{ __('clinical.rightEye') }} · {{ __('clinical.rxDrugs') }}"
                                          @if ($errors->has('rightEyeDrugs')) aria-invalid="true" @endif>{{ $right['drugs'] }}</textarea>
                                @error('rightEyeDrugs')
                                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                @enderror
                            </td>
                        </tr>
                    </tbody>
                </table>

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
                        foreach ($rows as $row) {
                            if ($row['left'] !== null && $row['left'] !== '' || $row['right'] !== null && $row['right'] !== '') {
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
                                       class="text-xs font-medium text-brand-700 hover:underline">{{ __('common.edit') }}</a>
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
                                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Label</th>
                                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.leftEye') }}</th>
                                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.rightEye') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($rows as $row)
                                            @if ($row['left'] !== null && $row['left'] !== '' || $row['right'] !== null && $row['right'] !== '')
                                                <tr>
                                                    <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ $row['label'] }}</td>
                                                    <td class="px-3 py-2 whitespace-pre-wrap text-slate-700">{{ $row['left'] ?? '—' }}</td>
                                                    <td class="px-3 py-2 whitespace-pre-wrap text-slate-700">{{ $row['right'] ?? '—' }}</td>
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

    <script>
    (function () {
        var table = document.getElementById('eye-exam-table');
        if (!table) return;

        var rows = [];
        table.querySelectorAll('tbody > tr').forEach(function (tr, r) {
            var cells = [];
            var cellElements = tr.querySelectorAll(':scope > td');
            cellElements.forEach(function (td, s) {
                if (s === 0) return; // skip the label cell
                var cellInputs = Array.from(td.querySelectorAll('input, textarea'));
                cells.push({ row: r, side: s - 1, inputs: cellInputs });
            });
            rows.push(cells);
        });

        var lastRow = rows.length - 1;

        function focusAt(row, side, idx) {
            var cell = rows[row] && rows[row][side];
            if (!cell) return;
            var i = Math.max(0, Math.min(idx, cell.inputs.length - 1));
            if (cell.inputs[i]) {
                cell.inputs[i].focus({ preventScroll: true });
            }
        }

        function currentPosition(target) {
            for (var r = 0; r < rows.length; r++) {
                for (var s = 0; s < rows[r].length; s++) {
                    var i = rows[r][s].inputs.indexOf(target);
                    if (i !== -1) {
                        return { row: r, side: s, idx: i };
                    }
                }
            }
            return null;
        }

        function shouldNavigate(target, key) {
            if (target.tagName === 'INPUT') return true;
            if (target.tagName === 'TEXTAREA') {
                var start = target.selectionStart ?? 0;
                var end = target.selectionEnd ?? 0;
                var len = target.value.length;
                if (key === 'ArrowLeft') return start === 0 && start === end;
                if (key === 'ArrowRight') return end === len && start === end;
                if (key === 'ArrowUp') return start === 0;
                if (key === 'ArrowDown') return end === len;
            }
            return true;
        }

        table.addEventListener('keydown', function (e) {
            if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) return;
            var target = e.target;
            if (!target || !target.closest('#eye-exam-table')) return;
            if (!shouldNavigate(target, e.key)) return;

            var cur = currentPosition(target);
            if (!cur) return;

            e.preventDefault();

            var cell = rows[cur.row][cur.side];
            var lastIdx = cell.inputs.length - 1;
            var nr = cur.row, ns = cur.side, ni = cur.idx;

            if (e.key === 'ArrowRight') {
                if (ni < lastIdx) {
                    ni++;
                } else if (ns === 0) {
                    ns = 1;
                    ni = 0;
                } else {
                    nr = nr < lastRow ? nr + 1 : 0;
                    ns = 0;
                    ni = 0;
                }
            } else if (e.key === 'ArrowLeft') {
                if (ni > 0) {
                    ni--;
                } else if (ns === 1) {
                    ns = 0;
                    ni = lastIdx;
                } else {
                    nr = nr > 0 ? nr - 1 : lastRow;
                    ns = 1;
                    ni = rows[nr][1].inputs.length - 1;
                }
            } else if (e.key === 'ArrowDown') {
                nr = nr < lastRow ? nr + 1 : 0;
                ni = Math.min(cur.idx, rows[nr][ns].inputs.length - 1);
            } else if (e.key === 'ArrowUp') {
                nr = nr > 0 ? nr - 1 : lastRow;
                ni = Math.min(cur.idx, rows[nr][ns].inputs.length - 1);
            }

            focusAt(nr, ns, ni);
        });
    })();
    </script>
@endsection
