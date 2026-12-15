@php
    $treatmentFieldSpecs = [
        ['drugName', \App\Support\Clinical\ClinicalValidation::MAX_DRUG_NAME_CHARS],
        ['strength', \App\Support\Clinical\ClinicalValidation::MAX_STRENGTH_CHARS],
        ['dosageForm', \App\Support\Clinical\ClinicalValidation::MAX_DOSAGE_FORM_CHARS],
        ['dose', \App\Support\Clinical\ClinicalValidation::MAX_DOSE_CHARS],
        ['duration', \App\Support\Clinical\ClinicalValidation::MAX_DURATION_CHARS],
        ['quantity', \App\Support\Clinical\ClinicalValidation::MAX_QUANTITY_CHARS],
    ];
@endphp
<div class="rounded-lg border border-slate-200 p-3" data-treatment-row>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($treatmentFieldSpecs as [$field, $maxChars])
            <div>
                <label class="label" for="treatment-{{ $index }}-{{ $field }}">{{ __('clinical.'.$field) }}</label>
                <input class="input-field w-full" id="treatment-{{ $index }}-{{ $field }}" name="treatments[{{ $index }}][{{ $field }}]" type="text" maxlength="{{ $maxChars }}" value="{{ $treatmentRow[$field] ?? '' }}">
            </div>
        @endforeach
    </div>
    <div class="mt-2 text-right">
        <button type="button" class="text-xs font-medium text-red-600 hover:underline" data-remove-treatment>{{ __('clinical.removeTreatment') }}</button>
    </div>
</div>
