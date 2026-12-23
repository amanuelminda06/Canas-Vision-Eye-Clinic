<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ClinicalVisit;
use App\Models\Patient;
use App\Models\PrescriptionForm;
use App\Models\Staff;
use App\Support\Audit;
use App\Support\Clinical\ClinicalQueries;
use App\Support\ClinicTime;
use App\Support\DoctorSignature;
use App\Support\Patients\PatientQueries;
use App\Support\Prescriptions\PrescriptionForms;
use App\Support\Prescriptions\PrescriptionFormValidation;
use App\Support\Roles;
use App\Support\Settings;
use App\Support\Storage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The patient forms: Rx Drugs (prescription paper), Glasses (eye
 * prescription card), Sick Leave (free text) and the Ocular Motility
 * Examination (screen-only, never printed).
 *
 * Opening a form never writes anything. The form's own Save button is the
 * only action that creates a `prescription_forms` record, links it to the
 * visit + patient and keeps the entered values in `form_data`. The printed
 * PDF is rendered from `form_data` and the doctor's staff record, never from
 * the visit note; the ocular motility form has no PDF and is viewable on the
 * visit only.
 *
 * Only a doctor may prescribe, and only under their own login: the prescriber
 * name, qualification and registration are snapshotted from their staff row,
 * and their uploaded signature is drawn on the form. A doctor without a
 * signature on file cannot save a form. The OWNER and linked doctors may view
 * all saved forms; RECEPTION may view and print printable PDF forms (eye card,
 * prescription paper, sick leave) but not the ocular-motility exam form. Every
 * create, view, print, edit and signature change is audited. Forms never reach
 * the public site, exports, SMS or campaigns.
 */
class PrescriptionFormController extends Controller
{
    /** GET /patients/{patient}/forms/{form} — the blank form (no write). */
    public function create(Request $request, string $patient, string $form): Response
    {
        $actor = $request->user();
        abort_unless($actor->isDoctor(), 403, 'Only a doctor can prescribe.');

        $patientModel = PatientQueries::find($patient);
        abort_if($patientModel === null, 404);

        if (! in_array($form, PrescriptionForm::types(), true)) {
            abort(404);
        }

        $visit = null;
        $visitId = (string) $request->query('visit', '');
        if ($visitId !== '') {
            $visit = ClinicalQueries::findVisit($visitId);
            abort_if($visit === null || (string) $visit->patient_id !== (string) $patientModel->id, 404);
        }

        $today = $this->todayClinicDate();
        $visitDate = $visit?->visit_date?->format('Y-m-d')
            ?? (string) $request->query('visitDate', $today);
        if ($visit !== null) {
            $this->abortIfVisitDayPassed($visit);
        } elseif ($this->isPastClinicDay($visitDate)) {
            abort(403, 'Past-visit forms cannot be filled.');
        }

        $values = $this->blankValues($patientModel, $form);
        $values['date'] = $visitDate;

        return response()->view('prescriptions.form', [
            'patient' => $patientModel,
            'formType' => $form,
            'values' => $values,
            'visit' => $visit,
            'visitDate' => $visitDate,
            'form' => null,
            'action' => route('prescriptions.store', ['patient' => $patientModel->id, 'form' => $form]),
            'staff' => $actor->isDoctor() ? $actor->staff : null,
            'signatureUrl' => $this->signatureUrl($actor->isDoctor() ? $actor->staff : null),
            'isEditing' => false,
            'readOnly' => false,
        ]);
    }

    /** POST /patients/{patient}/forms/{form} — save the form (doctor only). */
    public function store(Request $request, string $patient, string $form): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isDoctor(), 403, 'Only a doctor can prescribe.');

        $patientModel = PatientQueries::find($patient);
        abort_if($patientModel === null, 404);

        if (! in_array($form, PrescriptionForm::types(), true)) {
            return back()->withErrors(['form' => 'invalid'])->withInput();
        }

        $staff = $actor->staff;
        abort_if($staff === null, 403, 'Link a staff profile with a signature before prescribing.');

        $validated = PrescriptionFormValidation::validate($form, $request->all());
        if ($validated['fields'] !== []) {
            return back()->withErrors($validated['fields'])->withInput();
        }

        $values = $validated['values'];

        // The form itself is the record. It can only be saved under a doctor's
        // own login when a signature is on file; check that before anything
        // is written so a rejected save never leaves a visit behind.
        if (! DoctorSignature::hasSignature($staff)) {
            return back()->withErrors(['signature' => 'required'])->withInput();
        }

        // A form may be opened from a saved visit or from the new-visit form.
        // In the latter case the visit date is used and, on the form's own
        // Save, the visit it belongs to is created (or reused) so the record
        // is always linked to a visit.
        $visit = $this->resolveVisit($request, $patientModel, $values, $validated['fields']);
        if ($validated['fields'] !== []) {
            return back()->withErrors($validated['fields'])->withInput();
        }

        $pdfKey = null;
        if ($form !== PrescriptionForm::TYPE_OCULAR_MOTILITY) {
            $pdf = $this->render($patientModel, $visit, $form, $values, $staff);
            $pdfKey = 'prescription-form-'.(string) Str::uuid().'.pdf';
            Storage::put($pdfKey, $pdf);
        }

        $record = PrescriptionForm::create([
            'patient_id' => $patientModel->id,
            'visit_id' => $visit->id,
            'form_type' => $form,
            'form_data' => $values,
            'pdf_key' => $pdfKey,
            'prescriber_user_id' => $actor->id,
            'prescriber_name' => $staff->full_name,
            'prescriber_qualification' => $staff->job_title,
            'prescriber_registration' => $staff->registration,
        ]);

        Audit::write(
            'PrescriptionForm',
            $record->id,
            'PRESCRIPTION_FORM_CREATED',
            null,
            $this->formSnapshot($record),
            $this->actor($request),
        );

        return $this->backToPatient($patientModel->id, $visit->id)->with('status', __('prescription.formSaved'));
    }

    /** GET /patients/{patient}/prescriptions/{prescription}/edit — reopen a saved form. */
    public function edit(Request $request, string $patient, string $prescription): Response
    {
        $actor = $request->user();
        abort_unless($actor->isDoctor(), 403, 'Only a doctor can prescribe.');

        $form = $this->findForm($patient, $prescription);
        abort_unless((string) $form->prescriber_user_id === (string) $actor->id, 403, 'Only the prescriber can edit this form.');
        $this->abortIfFormDayPassed($form);

        $patientModel = $form->patient;
        abort_if($patientModel === null, 404);

        $staff = $actor->staff;
        abort_if($staff === null, 403, 'Link a staff profile with a signature before prescribing.');

        $values = is_array($form->form_data) ? $form->form_data : $this->blankValues($patientModel, $form->form_type);
        $values['date'] = $values['date'] ?? $form->visit?->visit_date?->format('Y-m-d') ?? '';

        return response()->view('prescriptions.form', [
            'patient' => $patientModel,
            'formType' => $form->form_type,
            'values' => $values,
            'visit' => $form->visit,
            'visitDate' => $form->visit?->visit_date?->format('Y-m-d') ?? (string) ($values['date'] ?? ''),
            'form' => $form,
            'action' => route('prescriptions.update', ['patient' => $patientModel->id, 'prescription' => $form->id]),
            'staff' => $staff,
            'signatureUrl' => $this->signatureUrl($staff),
            'isEditing' => true,
            'readOnly' => false,
        ]);
    }

    /** POST /patients/{patient}/prescriptions/{prescription} — re-save a form. */
    public function update(Request $request, string $patient, string $prescription): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isDoctor(), 403, 'Only a doctor can prescribe.');

        $form = $this->findForm($patient, $prescription);
        abort_unless((string) $form->prescriber_user_id === (string) $actor->id, 403, 'Only the prescriber can edit this form.');
        $this->abortIfFormDayPassed($form);

        $staff = $actor->staff;
        abort_if($staff === null, 403, 'Link a staff profile with a signature before prescribing.');

        if (! DoctorSignature::hasSignature($staff)) {
            return back()->withErrors(['signature' => 'required'])->withInput();
        }

        $validated = PrescriptionFormValidation::validate($form->form_type, $request->all());
        if ($validated['fields'] !== []) {
            return back()->withErrors($validated['fields'])->withInput();
        }

        $values = $validated['values'];
        $visit = $form->visit;
        abort_if($visit === null, 404);

        $oldSnapshot = $this->formSnapshot($form);
        $oldKey = $form->pdf_key;

        $pdfKey = $oldKey;
        if ($form->form_type !== PrescriptionForm::TYPE_OCULAR_MOTILITY) {
            $pdf = $this->render($form->patient, $visit, $form->form_type, $values, $staff);
            $pdfKey = 'prescription-form-'.(string) Str::uuid().'.pdf';
            Storage::put($pdfKey, $pdf);
        }

        $form->fill([
            'form_data' => $values,
            'pdf_key' => $pdfKey,
            'prescriber_name' => $staff->full_name,
            'prescriber_qualification' => $staff->job_title,
            'prescriber_registration' => $staff->registration,
        ])->save();

        if ($oldKey !== null && $oldKey !== $pdfKey) {
            try {
                Storage::remove($oldKey);
            } catch (\Throwable) {
                // Best-effort: a missing old blob must not fail the update.
            }
        }

        Audit::write(
            'PrescriptionForm',
            $form->id,
            'PRESCRIPTION_FORM_UPDATED',
            $oldSnapshot,
            $this->formSnapshot($form->fresh()),
            $this->actor($request),
        );

        return $this->backToPatient($form->patient_id, $visit->id)->with('status', __('prescription.formSaved'));
    }

    /** GET /patients/{patient}/prescriptions/{prescription} — view / print a saved PDF. */
    public function show(Request $request, string $patient, string $prescription): Response
    {
        $actor = $request->user();

        $form = $this->findForm($patient, $prescription);

        $printable = $form->form_type !== PrescriptionForm::TYPE_OCULAR_MOTILITY;
        abort_unless($actor->canAccessClinical() || ($printable && $actor->role === Roles::RECEPTION), 403);

        if ($form->form_type === PrescriptionForm::TYPE_OCULAR_MOTILITY) {
            Audit::write(
                'PrescriptionForm',
                $form->id,
                'PRESCRIPTION_FORM_VIEWED',
                null,
                null,
                $this->actor($request),
            );

            $staff = $form->prescriber?->staff;
            $values = is_array($form->form_data) ? $form->form_data : [];

            return response()->view('prescriptions.form', [
                'patient' => $form->patient,
                'formType' => $form->form_type,
                'values' => $values,
                'visit' => $form->visit,
                'visitDate' => $form->visit?->visit_date?->format('Y-m-d') ?? (string) ($values['date'] ?? ''),
                'form' => $form,
                'action' => route('clinical.show', $form->patient_id),
                'staff' => $staff,
                'signatureUrl' => $this->signatureUrl($staff),
                'isEditing' => false,
                'readOnly' => true,
            ]);
        }

        $key = $form->pdf_key;
        try {
            $data = Storage::get($key);
        } catch (\InvalidArgumentException) {
            abort(404);
        }
        if ($data === null) {
            abort(404);
        }

        $action = $request->query('print') === '1' ? 'PRESCRIPTION_FORM_PRINTED' : 'PRESCRIPTION_FORM_VIEWED';
        Audit::write(
            'PrescriptionForm',
            $form->id,
            $action,
            null,
            null,
            $this->actor($request),
        );

        return response($data, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Content-Length' => (string) strlen($data),
            'Content-Disposition' => 'inline; filename="'.$this->filename($form->form_type).'"',
        ]);
    }

    /** GET /prescriptions/{prescription}/print — public printable PDF (sick leave + prescription paper only). */
    public function showPublic(Request $request, string $prescription): Response
    {
        $form = PrescriptionForm::with(['patient', 'visit'])->where('id', $prescription)->first();
        abort_if($form === null, 404);

        $allowed = [PrescriptionForm::TYPE_SICK_LEAVE, PrescriptionForm::TYPE_PRESCRIPTION_PAPER];
        abort_unless(in_array($form->form_type, $allowed, true), 403);

        $key = $form->pdf_key;
        try {
            $data = Storage::get($key);
        } catch (\InvalidArgumentException) {
            abort(404);
        }
        if ($data === null) {
            abort(404);
        }

        return response($data, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Content-Length' => (string) strlen($data),
            'Content-Disposition' => 'inline; filename="'.$this->filename($form->form_type).'"',
        ]);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function findForm(string $patient, string $prescription): PrescriptionForm
    {
        $form = PrescriptionForm::with(['patient', 'visit'])
            ->where('id', $prescription)
            ->where('patient_id', $patient)
            ->first();
        abort_if($form === null, 404);

        return $form;
    }

    /**
     * Find the visit the form belongs to. When the form was opened from the
     * new-visit panel there is no visit yet: reuse a visit on the same patient
     * and date, else create it with the doctor as author.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $fields
     */
    private function resolveVisit(Request $request, Patient $patient, array $values, array &$fields): ClinicalVisit
    {
        $visitId = (string) $request->input('visit', '');
        if ($visitId !== '') {
            $visit = ClinicalQueries::findVisit($visitId);
            if ($visit === null || (string) $visit->patient_id !== (string) $patient->id) {
                abort(404);
            }
            $this->abortIfVisitDayPassed($visit);

            return $visit;
        }

        $date = (string) ($values['date'] ?? $request->input('visitDate', ''));
        $today = $this->todayClinicDate();
        if (! $this->isValidDate($date) || $date > $today) {
            $fields['visitDate'] = 'invalidDate';

            return ClinicalVisit::make(['patient_id' => $patient->id]);
        }

        if ($this->isPastClinicDay($date)) {
            abort(403, 'Past-visit forms cannot be filled.');
        }

        $visit = ClinicalVisit::where('patient_id', $patient->id)
            ->whereDate('visit_date', $date)
            ->orderByDesc('created_at')
            ->first();

        if ($visit !== null) {
            $this->abortIfVisitDayPassed($visit);

            return $visit;
        }

        $visit = ClinicalVisit::create([
            'patient_id' => $patient->id,
            'author_id' => $request->user()->id,
            'visit_date' => $date,
        ]);

        Audit::write(
            'ClinicalVisit',
            $visit->id,
            'CLINICAL_VISIT_CREATED',
            null,
            [
                'patientId' => $visit->patient_id,
                'authorId' => $visit->author_id,
                'visitDate' => $visit->visit_date?->format('Y-m-d'),
                'source' => 'prescription_form',
            ],
            $this->actor($request),
        );

        return $visit;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function render(Patient $patient, ClinicalVisit $visit, string $formType, array $values, ?Staff $staff): string
    {
        $builder = new PrescriptionForms;
        $data = $this->formData($patient, $visit, $values, $staff);

        return match ($formType) {
            PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD => $builder->eyeCard($data),
            PrescriptionForm::TYPE_SICK_LEAVE => $builder->sickLeave($data),
            PrescriptionForm::TYPE_OCULAR_MOTILITY => '',
            default => $builder->prescriptionPaper($data),
        };
    }

    /**
     * The print payload: entered form values plus the clinic letterhead and
     * the prescriber snapshot. The visit is only used for its date.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function formData(Patient $patient, ClinicalVisit $visit, array $values, ?Staff $staff): array
    {
        $sexLabel = match ($patient->sex) {
            'MALE' => 'Male',
            'FEMALE' => 'Female',
            'OTHER' => 'Other',
            default => '—',
        };
        $age = $patient->age === null ? '—' : (string) $patient->age;

        $common = [
            'clinicNameEn' => trim((string) Settings::get('clinic_name', config('app.name', 'Canas Vision Eye Clinic'))),
            'clinicNameAm' => __t('prescription.clinicNameAm'),
            'clinicPhone' => trim((string) Settings::get('clinic_phone', '')),
            'clinicAddress' => trim((string) Settings::get('clinic_address', '')),
            'clinicWebsite' => trim((string) Settings::get('clinic_website', '')),
            'date' => (string) ($values['date'] ?? $visit->visit_date?->format('Y-m-d') ?? ''),
            'name' => (string) ($values['patientName'] ?? $patient->full_name),
            'cardNo' => (string) ($values['cardNo'] ?? $patient->system_id ?? ''),
            'age' => (string) ($values['age'] ?? $age),
            'sex' => (string) ($values['sex'] ?? $sexLabel),
            'prescribedBy' => $staff?->full_name ?? '',
            'prescriberName' => $staff?->full_name ?? '',
            'prescriberQualification' => $staff?->job_title ?? '',
            'prescriberRegistration' => $staff?->registration ?? '',
            'signatureImage' => DoctorSignature::bytesFor($staff),
        ];

        return array_merge($common, $values);
    }

    /**
     * The initial display values for a blank form. Patient demographics are
     * prefilled for the two prescription forms; the sick-leave certificate
     * starts empty because it never pulls patient or visit data.
     *
     * @return array<string, mixed>
     */
    private function blankValues(Patient $patient, string $formType): array
    {
        $sexLabel = match ($patient->sex) {
            'MALE' => 'Male',
            'FEMALE' => 'Female',
            'OTHER' => 'Other',
            default => '',
        };

        if ($formType === PrescriptionForm::TYPE_SICK_LEAVE) {
            return [
                'date' => now()->toDateString(),
                'patientName' => (string) $patient->full_name,
                'age' => $patient->age === null ? '' : (string) $patient->age,
                'sex' => $sexLabel,
                'cardNo' => (string) ($patient->system_id ?? ''),
                'diagnosis' => '',
                'fromDate' => '',
                'toDate' => '',
                'reason' => '',
                'text' => '',
            ];
        }

        if ($formType === PrescriptionForm::TYPE_OCULAR_MOTILITY) {
            return [];
        }

        $identity = [
            'patientName' => (string) $patient->full_name,
            'age' => $patient->age === null ? '' : (string) $patient->age,
            'sex' => $sexLabel,
            'cardNo' => (string) ($patient->system_id ?? ''),
        ];

        if ($formType === PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD) {
            return array_merge($identity, [
                'date' => '',
                'distancePd' => '',
                'nearPd' => '',
                'lensOptions' => [],
            ]);
        }

        return array_merge($identity, [
            'date' => '',
            'weight' => '',
            'inpatient' => false,
            'outpatient' => false,
            'start' => false,
            'refill' => false,
            'address' => '',
            'region' => '',
            'town' => '',
            'woreda' => '',
            'kebele' => '',
            'houseNo' => '',
            'telNo' => (string) ($patient->phone_e164 ?? ''),
            'diagnosis' => '',
            'treatments' => [],
        ]);
    }

    private function signatureUrl(?Staff $staff): ?string
    {
        return DoctorSignature::keyFromUrl($staff?->signature_url) === null
            ? null
            : $staff?->signature_url;
    }

    private function todayClinicDate(): string
    {
        return ClinicTime::clinicDateKey(ClinicTime::nowUtc(), Settings::timezone());
    }

    private function isPastClinicDay(?string $date): bool
    {
        return is_string($date) && $date !== '' && $date < $this->todayClinicDate();
    }

    private function formVisitDate(PrescriptionForm $form): string
    {
        $visitDate = $form->visit?->visit_date?->format('Y-m-d');
        if (is_string($visitDate) && $visitDate !== '') {
            return $visitDate;
        }

        $created = $form->created_at;
        if ($created === null) {
            return '';
        }

        return ClinicTime::clinicDateKey($created, Settings::timezone());
    }

    private function clinicDayOf(?\DateTimeInterface $instant): string
    {
        return $instant === null
            ? ''
            : ClinicTime::clinicDateKey($instant, Settings::timezone());
    }

    private function abortIfVisitDayPassed(ClinicalVisit $visit): void
    {
        if ($this->isPastClinicDay($visit->visit_date?->format('Y-m-d'))
            || $this->isPastClinicDay($this->clinicDayOf($visit->created_at))) {
            abort(403, 'Past-visit forms cannot be filled.');
        }
    }

    private function abortIfFormDayPassed(PrescriptionForm $form): void
    {
        if ($this->isPastClinicDay($this->formVisitDate($form))
            || $this->isPastClinicDay($this->clinicDayOf($form->created_at))) {
            abort(403, 'Past-visit forms cannot be filled.');
        }
    }

    private function isValidDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function formSnapshot(PrescriptionForm $form): array
    {
        return [
            'patientId' => $form->patient_id,
            'visitId' => $form->visit_id,
            'formType' => $form->form_type,
            'formData' => $form->form_data,
            'prescriberName' => $form->prescriber_name,
            'prescriberQualification' => $form->prescriber_qualification,
            'prescriberRegistration' => $form->prescriber_registration,
        ];
    }

    private function filename(string $formType): string
    {
        return match ($formType) {
            PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD => 'eye-prescription-card.pdf',
            PrescriptionForm::TYPE_SICK_LEAVE => 'sick-leave-certificate.pdf',
            default => 'prescription-paper.pdf',
        };
    }

    /**
     * @return array{id: string, name: string}
     */
    private function actor(Request $request): array
    {
        return ['id' => (string) $request->user()->id, 'name' => (string) $request->user()->name];
    }

    private function backToPatient(string $patientId, ?string $visitId = null): RedirectResponse
    {
        $url = "/patients/{$patientId}/clinical";
        if ($visitId !== null && $visitId !== '') {
            $url .= '#visit-'.$visitId;
        }

        return redirect($url);
    }
}
