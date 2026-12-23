<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ClinicalVisit;
use App\Models\PatientClinicalProfile;
use App\Support\Audit;
use App\Support\Clinical\ClinicalQueries;
use App\Support\Clinical\ClinicalValidation;
use App\Support\Clinical\VisitEditPolicy;
use App\Support\ClinicTime;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ClinicalRecordController extends Controller
{
    public function index(Request $request): Response
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $this->logView('list', 'CLINICAL_PATIENT_LIST_VIEW', $request);

        return response()->view('clinical.index', [
            'rows' => ClinicalQueries::listPatients($q),
            'q' => $q,
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $patient = ClinicalQueries::findPatient($id);
        abort_if($patient === null, 404);

        $this->logView($patient->id, 'CLINICAL_RECORD_VIEW', $request);

        $timezone = Settings::timezone();
        $today = ClinicTime::clinicDateKey(ClinicTime::nowUtc(), $timezone);
        $actorId = (string) $request->user()->id;

        $visits = ClinicalQueries::listVisits($patient->id);
        foreach ($visits as $visit) {
            $reason = VisitEditPolicy::lockReason(
                $actorId,
                (string) $visit->author_id,
                ClinicTime::clinicDateKey($visit->created_at, $timezone),
                $today,
            );
            $visit->setAttribute('can_edit', $reason === null);
            $visit->setAttribute('lock_reason', $reason);
        }

        $editing = null;
        $editId = (string) $request->query('edit', '');
        if ($editId !== '') {
            $editing = $visits->firstWhere('id', $editId);
            abort_if($editing === null, 404);
            abort_unless((bool) $editing->can_edit, 403, 'This clinical note is locked.');
        }

        return response()->view('clinical.show', [
            'patient' => $patient,
            'profile' => $patient->clinicalProfile,
            'visits' => $visits,
            'editing' => $editing,
            'timezone' => $timezone,
            'today' => $today,
        ]);
    }

    public function saveProfile(Request $request, string $id): RedirectResponse
    {
        $this->ensureCanFillClinicalData($request);

        $patient = ClinicalQueries::findPatient($id);
        abort_if($patient === null, 404);

        $validated = ClinicalValidation::profile([
            'medicalHistory' => (string) $request->input('medicalHistory', ''),
            'allergies' => (string) $request->input('allergies', ''),
            'hpnYes' => (string) $request->input('hpnYes', ''),
            'hpnDetails' => (string) $request->input('hpnDetails', ''),
            'dmYes' => (string) $request->input('dmYes', ''),
            'dmDetails' => (string) $request->input('dmDetails', ''),
        ]);

        if ($validated['fields'] !== []) {
            return $this->backToRecord($id)->withErrors($validated['fields'])->withInput();
        }

        $values = $validated['values'];
        $profile = $patient->clinicalProfile;
        $before = $profile === null ? null : $this->profileSnapshot($profile);

        if ($profile === null) {
            $profile = PatientClinicalProfile::create([
                'patient_id' => $patient->id,
                'medical_history' => $values['medicalHistory'],
                'allergies' => $values['allergies'],
                'hpn_yes' => $values['hpnYes'],
                'hpn_details' => $values['hpnDetails'],
                'dm_yes' => $values['dmYes'],
                'dm_details' => $values['dmDetails'],
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
        } else {
            $profile->fill([
                'medical_history' => $values['medicalHistory'],
                'allergies' => $values['allergies'],
                'hpn_yes' => $values['hpnYes'],
                'hpn_details' => $values['hpnDetails'],
                'dm_yes' => $values['dmYes'],
                'dm_details' => $values['dmDetails'],
                'updated_by' => $request->user()->id,
            ])->save();
        }

        $action = $before === null ? 'CLINICAL_PROFILE_CREATED' : 'CLINICAL_PROFILE_UPDATED';
        Audit::write(
            'PatientClinicalProfile',
            $profile->id,
            $action,
            $before,
            $this->profileSnapshot($profile->fresh()),
            $this->actor($request),
        );

        return $this->backToRecord($id);
    }

    public function storeVisit(Request $request, string $id): RedirectResponse
    {
        $this->ensureCanFillClinicalData($request);

        $patient = ClinicalQueries::findPatient($id);
        abort_if($patient === null, 404);

        $validated = ClinicalValidation::visit(
            $this->visitInput($request),
            ClinicTime::clinicDateKey(ClinicTime::nowUtc(), Settings::timezone()),
        );

        if ($validated['fields'] !== []) {
            return $this->backToRecord($id)->withErrors($validated['fields'])->withInput();
        }

        $visit = ClinicalVisit::create(array_merge($validated['values'], [
            'patient_id' => $patient->id,
            'author_id' => $request->user()->id,
        ]));

        Audit::write(
            'ClinicalVisit',
            $visit->id,
            'CLINICAL_VISIT_CREATED',
            null,
            $this->visitSnapshot($visit->fresh()),
            $this->actor($request),
        );

        return $this->backToRecord($id);
    }

    public function updateVisit(Request $request, string $id, string $visitId): RedirectResponse
    {
        $this->ensureCanFillClinicalData($request);

        $patient = ClinicalQueries::findPatient($id);
        abort_if($patient === null, 404);

        $visit = ClinicalQueries::findVisit($visitId);
        abort_if($visit === null, 404);
        if ($visit->patient_id !== $patient->id) {
            abort(403, 'This action is not allowed for your role.');
        }

        $timezone = Settings::timezone();
        $today = ClinicTime::clinicDateKey(ClinicTime::nowUtc(), $timezone);
        $reason = VisitEditPolicy::lockReason(
            (string) $request->user()->id,
            (string) $visit->author_id,
            ClinicTime::clinicDateKey($visit->created_at, $timezone),
            $today,
        );
        if ($reason !== null) {
            abort(403, 'This clinical note is locked.');
        }

        $validated = ClinicalValidation::visit($this->visitInput($request), $today);
        if ($validated['fields'] !== []) {
            return $this->backToRecord($id)->withErrors($validated['fields'])->withInput();
        }

        $before = $this->visitSnapshot($visit);
        $visit->fill($validated['values'])->save();

        Audit::write(
            'ClinicalVisit',
            $visit->id,
            'CLINICAL_VISIT_UPDATED',
            $before,
            $this->visitSnapshot($visit->fresh()),
            $this->actor($request),
        );

        return $this->backToRecord($id);
    }

    private function ensureCanFillClinicalData(Request $request): void
    {
        abort_unless($request->user()?->isDoctor() ?? false, 403, 'Only a doctor can fill clinical data.');
    }

    private function visitInput(Request $request): array
    {
        $keys = [
            'visitDate', 'chiefComplaint',
            'vaUnaidedOd', 'vaUnaidedOs',
            'lensometerOdSphere', 'lensometerOdCylinder', 'lensometerOdAxis',
            'lensometerOsSphere', 'lensometerOsCylinder', 'lensometerOsAxis',
            'arOdSphere', 'arOdCylinder', 'arOdAxis',
            'arOsSphere', 'arOsCylinder', 'arOsAxis',
            'aidedVaOd', 'aidedVaOs',
            'pdMm', 'pdNearMm',
            'addOd', 'addOs',
            'iopOd', 'iopOs',
            'fundusOd', 'fundusOs',
            'extLidsOd', 'extLidsOs', 'extConjunctivaOd', 'extConjunctivaOs',
            'extCorneaOd', 'extCorneaOs', 'extAcOd', 'extAcOs',
            'extPupilOd', 'extPupilOs', 'extLensOd', 'extLensOs',
            'assessment', 'notes',
        ];

        // Legacy right/left-eye inputs stay writable for old records and
        // callers, but are omitted when absent so they are never cleared by a
        // save from the new form.
        $legacyKeys = [
            'rightEyeVisualAcuity', 'rightEyeSphere', 'rightEyeCylinder',
            'rightEyeAxis', 'rightEyeIntraocularPressure', 'rightEyeFindings', 'rightEyeDrugs',
            'leftEyeVisualAcuity', 'leftEyeSphere', 'leftEyeCylinder',
            'leftEyeAxis', 'leftEyeIntraocularPressure', 'leftEyeFindings', 'leftEyeDrugs',
        ];

        $input = [];
        foreach ($keys as $key) {
            $input[$key] = (string) $request->input($key, '');
        }
        foreach ($legacyKeys as $key) {
            if ($request->has($key)) {
                $input[$key] = (string) $request->input($key, '');
            }
        }

        return $input;
    }

    private function profileSnapshot(PatientClinicalProfile $profile): array
    {
        return [
            'patientId' => $profile->patient_id,
            'medicalHistory' => $profile->medical_history,
            'allergies' => $profile->allergies,
            'hpnYes' => $profile->hpn_yes,
            'hpnDetails' => $profile->hpn_details,
            'dmYes' => $profile->dm_yes,
            'dmDetails' => $profile->dm_details,
        ];
    }

    private function visitSnapshot(ClinicalVisit $visit): array
    {
        return [
            'patientId' => $visit->patient_id,
            'authorId' => $visit->author_id,
            'visitDate' => $visit->visit_date?->format('Y-m-d'),
            'chiefComplaint' => $visit->chief_complaint,
            'vaUnaidedOd' => $visit->va_unaided_od,
            'vaUnaidedOs' => $visit->va_unaided_os,
            'lensometerOdSphere' => $visit->lensometer_od_sphere,
            'lensometerOdCylinder' => $visit->lensometer_od_cylinder,
            'lensometerOdAxis' => $visit->lensometer_od_axis,
            'lensometerOsSphere' => $visit->lensometer_os_sphere,
            'lensometerOsCylinder' => $visit->lensometer_os_cylinder,
            'lensometerOsAxis' => $visit->lensometer_os_axis,
            'arOdSphere' => $visit->ar_od_sphere,
            'arOdCylinder' => $visit->ar_od_cylinder,
            'arOdAxis' => $visit->ar_od_axis,
            'arOsSphere' => $visit->ar_os_sphere,
            'arOsCylinder' => $visit->ar_os_cylinder,
            'arOsAxis' => $visit->ar_os_axis,
            'aidedVaOd' => $visit->aided_va_od,
            'aidedVaOs' => $visit->aided_va_os,
            'pdMm' => $visit->pd_mm,
            'pdNearMm' => $visit->pd_near_mm,
            'addOd' => $visit->add_od,
            'addOs' => $visit->add_os,
            'iopOd' => $visit->iop_od,
            'iopOs' => $visit->iop_os,
            'fundusOd' => $visit->fundus_od,
            'fundusOs' => $visit->fundus_os,
            'extLidsOd' => $visit->ext_lids_od,
            'extLidsOs' => $visit->ext_lids_os,
            'extConjunctivaOd' => $visit->ext_conjunctiva_od,
            'extConjunctivaOs' => $visit->ext_conjunctiva_os,
            'extCorneaOd' => $visit->ext_cornea_od,
            'extCorneaOs' => $visit->ext_cornea_os,
            'extAcOd' => $visit->ext_ac_od,
            'extAcOs' => $visit->ext_ac_os,
            'extPupilOd' => $visit->ext_pupil_od,
            'extPupilOs' => $visit->ext_pupil_os,
            'extLensOd' => $visit->ext_lens_od,
            'extLensOs' => $visit->ext_lens_os,
            'assessment' => $visit->assessment,
            'notes' => $visit->notes,
            'rightEyeVisualAcuity' => $visit->right_eye_visual_acuity,
            'rightEyeSphere' => $visit->right_eye_sphere,
            'rightEyeCylinder' => $visit->right_eye_cylinder,
            'rightEyeAxis' => $visit->right_eye_axis,
            'rightEyeIntraocularPressure' => $visit->right_eye_intraocular_pressure,
            'rightEyeFindings' => $visit->right_eye_findings,
            'rightEyeDrugs' => $visit->right_eye_drugs,
            'leftEyeVisualAcuity' => $visit->left_eye_visual_acuity,
            'leftEyeSphere' => $visit->left_eye_sphere,
            'leftEyeCylinder' => $visit->left_eye_cylinder,
            'leftEyeAxis' => $visit->left_eye_axis,
            'leftEyeIntraocularPressure' => $visit->left_eye_intraocular_pressure,
            'leftEyeFindings' => $visit->left_eye_findings,
            'leftEyeDrugs' => $visit->left_eye_drugs,
        ];
    }

    private function actor(Request $request): array
    {
        return ['id' => (string) $request->user()->id, 'name' => (string) $request->user()->name];
    }

    private function logView(string $entityId, string $action, Request $request): void
    {
        Audit::write('ClinicalRecord', $entityId, $action, null, null, $this->actor($request));
    }

    private function backToRecord(string $patientId): RedirectResponse
    {
        return redirect("/patients/{$patientId}/clinical");
    }
}
