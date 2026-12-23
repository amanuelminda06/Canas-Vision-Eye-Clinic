<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\ClinicalVisit;
use App\Models\MessageTask;
use App\Models\Patient;
use App\Models\PrescriptionForm;
use App\Models\Staff;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\ClinicTime;
use App\Support\DoctorSignature;
use App\Support\Roles;
use App\Support\Settings;
use App\Support\Shell\ShellValidation;
use App\Support\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesPatients;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * The three patient forms: Rx Drugs (prescription paper), Glasses (eye card)
 * and Sick Leave (free text).
 *
 * Opening a form writes nothing. Only that form's own Save creates a record,
 * linked to the patient and a visit, with the entered values in `form_data`
 * and a PDF built from them. Only a doctor with a signature on file may save;
 * only the prescriber may edit. OWNER and linked doctors may view and print
 * saved forms; RECEPTION is denied clinical records and only sees the allergy
 * banner on the ordinary patient page.
 */
class PrescriptionFormsTest extends TestCase
{
    use CreatesPatients;
    use CreatesUsers;
    use RefreshDatabase;

    private function jpegBytes(): string
    {
        return (string) file_get_contents(public_path('images/hero.jpg'));
    }

    private function attachSignature(Staff $staff): void
    {
        $key = DoctorSignature::KEY_PREFIX.(string) Str::uuid().'.jpg';
        Storage::put($key, $this->jpegBytes());
        $staff->forceFill(['signature_url' => DoctorSignature::urlForKey($key)])->save();
    }

    /**
     * @return array{staff: Staff, user: User}
     */
    private function doctor(array $overrides = [], bool $withSignature = true): array
    {
        $staff = Staff::factory()->doctor(false)->create(array_merge([
            'full_name' => 'Dr. Abebe Kebede',
            'job_title' => 'Ophthalmologist',
            'registration' => 'REG-1234',
            'phone' => '+251911223344',
        ], $overrides));

        if ($withSignature) {
            $this->attachSignature($staff);
        }

        $user = $this->createUser([
            'name' => $staff->full_name,
            'role' => Roles::STAFF,
            'staff_id' => $staff->id,
        ]);

        return ['staff' => $staff, 'user' => $user];
    }

    private function visitFor(Patient $patient, array $overrides = []): ClinicalVisit
    {
        return ClinicalVisit::create(array_merge([
            'patient_id' => $patient->id,
            'author_id' => $this->createUser(['role' => Roles::OWNER])->id,
            'visit_date' => $this->today(),
            'chief_complaint' => 'Blurred vision',
        ], $overrides));
    }

    private function today(): string
    {
        return ClinicTime::clinicDateKey(ClinicTime::nowUtc(), Settings::timezone());
    }

    private function backdateVisit(ClinicalVisit $visit): void
    {
        $visit->forceFill([
            'visit_date' => ClinicTime::dateKeyAdd($this->today(), -1),
            'created_at' => now()->subDay(),
        ])->save();
    }

    private function createUrl(Patient $patient, string $type, array $query = []): string
    {
        return route('prescriptions.create', ['patient' => $patient->id, 'form' => $type] + $query);
    }

    private function storeUrl(Patient $patient, string $type): string
    {
        return route('prescriptions.store', ['patient' => $patient->id, 'form' => $type]);
    }

    /**
     * @return array<string, mixed>
     */
    private function paperPayload(array $overrides = []): array
    {
        return array_merge([
            'date' => '2026-12-10',
            'patientName' => 'Form Paper Patient',
            'age' => '34',
            'sex' => 'Male',
            'weight' => '70',
            'cardNo' => 'E-0001',
            'inpatient' => '1',
            'outpatient' => '1',
            'start' => '1',
            'refill' => '1',
            'address' => 'Kaliti',
            'region' => 'Addis Ababa',
            'town' => 'Addis Ababa',
            'woreda' => 'W01',
            'kebele' => 'K02',
            'houseNo' => 'H123',
            'telNo' => '+251911000000',
            'diagnosis' => 'Refractive error',
            'treatments' => [
                [
                    'drugName' => 'Timolol',
                    'strength' => '0.5%',
                    'dosageForm' => 'eye drops',
                    'dose' => '1 drop twice daily',
                    'duration' => '4 weeks',
                    'quantity' => '1 bottle',
                ],
            ],
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function eyePayload(array $overrides = []): array
    {
        return array_merge([
            'date' => '2026-12-10',
            'cardNo' => 'E-0002',
            'patientName' => 'Form Eye Patient',
            'age' => '29',
            'sex' => 'Female',
            'odDistantVision' => '6/12',
            'odDistantSph' => '-1.00',
            'odDistantCyl' => '-0.50',
            'odDistantAxis' => '180',
            'odDistantVa' => '6/6',
            'osDistantVision' => '6/9',
            'osDistantSph' => '-1.25',
            'osDistantCyl' => '-0.75',
            'osDistantAxis' => '170',
            'osDistantVa' => '6/6',
            'odCloseVision' => 'J2',
            'odCloseSph' => '+1.00',
            'osCloseVision' => 'J3',
            'osCloseSph' => '+1.25',
            'distancePd' => '62',
            'nearPd' => '60',
            'lensOptions' => ['Plastic', 'NotALens', 'Progressive'],
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function sickPayload(array $overrides = []): array
    {
        return array_merge([
            'date' => '2026-12-10',
            'patientName' => 'Sick Leave Patient',
            'age' => '30',
            'sex' => 'Female',
            'cardNo' => 'CARD-1',
            'diagnosis' => 'Acute conjunctivitis',
            'fromDate' => '2026-12-10',
            'toDate' => '2026-12-12',
            'reason' => 'The patient is advised to rest for three days.',
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function staffPayload(Staff $staff, array $overrides = []): array
    {
        return array_merge([
            'fullName' => $staff->full_name,
            'jobTitle' => $staff->job_title,
            'specialty' => (string) $staff->specialty,
            'registration' => (string) $staff->registration,
            'phone' => (string) ($staff->phone ?? '+251911223344'),
            'isDoctor' => $staff->is_doctor ? 'true' : '',
            'showOnWebsite' => $staff->show_on_website ? 'true' : '',
            'annualLeaveDays' => '20',
        ], $overrides);
    }

    // ------------------------------------------------------------------
    // Opening a form never writes
    // ------------------------------------------------------------------

    public function test_opening_each_form_writes_nothing(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient(['full_name' => 'Opened But Not Saved']);

        foreach (PrescriptionForm::types() as $type) {
            $this->actingAs($doctor['user'])
                ->get($this->createUrl($patient, $type))
                ->assertOk()
                ->assertSee(__('prescription.openFormHint'));
        }

        $this->assertSame(0, PrescriptionForm::count());
        $this->assertSame(0, ClinicalVisit::count());
        $this->assertSame(0, AuditLog::query()
            ->whereIn('action', ['PRESCRIPTION_FORM_CREATED', 'CLINICAL_VISIT_CREATED'])
            ->count());
        $this->assertSame(0, StoredFile::query()
            ->where('key', 'like', 'prescription-form-%')
            ->count());
    }

    public function test_the_sick_leave_form_prefills_basic_info_and_shows_structured_fields(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient(['full_name' => 'Sick Leave Patient', 'sex' => 'FEMALE']);
        $visit = $this->visitFor($patient);

        $html = (string) $this->actingAs($doctor['user'])
            ->get($this->createUrl($patient, PrescriptionForm::TYPE_SICK_LEAVE, ['visit' => $visit->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Sick Leave Patient', $html);
        $this->assertStringContainsString('name="patientName"', $html);
        $this->assertStringContainsString('name="diagnosis"', $html);
        $this->assertStringContainsString('name="fromDate"', $html);
        $this->assertStringContainsString('name="toDate"', $html);
        $this->assertStringContainsString('name="reason"', $html);
        $this->assertStringContainsString('name="date"', $html);
    }

    public function test_a_visit_from_another_patient_is_rejected_when_opening_a_form(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $otherPatient = $this->createPatient();
        $otherVisit = $this->visitFor($otherPatient);

        $this->actingAs($doctor['user'])
            ->get($this->createUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER, ['visit' => $otherVisit->id]))
            ->assertNotFound();
    }

    public function test_an_unknown_form_type_is_a_404(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        $this->actingAs($doctor['user'])
            ->get("/patients/{$patient->id}/forms/not_a_form")
            ->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Only a doctor may open/save
    // ------------------------------------------------------------------

    public function test_only_a_doctor_can_open_or_save_a_form(): void
    {
        $patient = $this->createPatient();
        $this->visitFor($patient);
        $reception = $this->createUser(['role' => Roles::RECEPTION]);
        $plainStaff = $this->createUser(['role' => Roles::STAFF]);
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $ownerDoctor = $this->doctor();
        $ownerDoctor['user']->forceFill(['role' => Roles::OWNER])->save();
        $doctor = $this->doctor();

        // The clinical middleware turns these roles away before the controller.
        foreach ([$reception, $plainStaff] as $user) {
            $this->actingAs($user)
                ->get($this->createUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER))
                ->assertForbidden();
            $this->actingAs($user)
                ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload())
                ->assertForbidden();
        }

        // The OWNER has full doctor access.
        $this->actingAs($owner)
            ->get($this->createUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER))
            ->assertOk();
        $this->actingAs($owner)
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload())
            ->assertForbidden(); // no linked staff/signature

        $this->actingAs($ownerDoctor['user'])
            ->get($this->createUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER))
            ->assertOk();

        $this->actingAs($doctor['user'])
            ->get($this->createUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER))
            ->assertOk();

        $this->assertSame(0, PrescriptionForm::count());
        $this->assertSame(1, ClinicalVisit::count());
    }

    public function test_a_doctor_without_a_signature_cannot_save_anything(): void
    {
        $doctor = $this->doctor([], false);
        $patient = $this->createPatient();
        $today = $this->today();

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload([
                'date' => $today,
                'visitDate' => $today,
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('signature');

        $this->assertSame(0, PrescriptionForm::count());
        // The signature check runs before the visit is resolved.
        $this->assertSame(0, ClinicalVisit::count());
    }

    // ------------------------------------------------------------------
    // Saving each form
    // ------------------------------------------------------------------

    public function test_a_doctor_saves_the_prescription_paper_linked_to_the_visit(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload([
                'visit' => $visit->id,
            ]))
            ->assertSessionHas('status')
            ->assertRedirect("/patients/{$patient->id}/clinical#visit-{$visit->id}");

        $form = PrescriptionForm::sole();
        $this->assertSame($patient->id, $form->patient_id);
        $this->assertSame($visit->id, $form->visit_id);
        $this->assertSame(PrescriptionForm::TYPE_PRESCRIPTION_PAPER, $form->form_type);
        $this->assertSame($doctor['staff']->full_name, $form->prescriber_name);
        $this->assertSame($doctor['staff']->job_title, $form->prescriber_qualification);
        $this->assertSame($doctor['staff']->registration, $form->prescriber_registration);
        $this->assertSame($doctor['user']->id, $form->prescriber_user_id);

        $this->assertSame('Form Paper Patient', $form->form_data['patientName']);
        $this->assertSame('Refractive error', $form->form_data['diagnosis']);
        $this->assertSame('Timolol', $form->form_data['treatments'][0]['drugName']);

        $this->assertNotNull($form->pdf_key);
        $this->assertTrue(Storage::exists($form->pdf_key));
        $pdf = (string) Storage::get($form->pdf_key);
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('PRESCRIPTION PAPER', $pdf);
        $this->assertStringContainsString('Form Paper Patient', $pdf);
        $this->assertStringContainsString('Refractive error', $pdf);
        $this->assertStringContainsString('Timolol', $pdf);

        $log = AuditLog::where('action', 'PRESCRIPTION_FORM_CREATED')->sole();
        $this->assertSame('PrescriptionForm', $log->entity);
        $this->assertSame($form->id, $log->entity_id);
        $this->assertSame($doctor['user']->id, $log->user_id);
        $this->assertSame(PrescriptionForm::TYPE_PRESCRIPTION_PAPER, $log->new_json['formType']);
        $this->assertSame('Refractive error', $log->new_json['formData']['diagnosis']);
    }

    public function test_a_doctor_saves_the_glasses_card_with_its_eye_table_lenses_and_pds(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD), $this->eyePayload([
                'visit' => $visit->id,
            ]))
            ->assertSessionHas('status');

        $form = PrescriptionForm::sole();
        $this->assertSame(PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD, $form->form_type);
        $this->assertSame('-1.00', $form->form_data['odDistantSph']);
        $this->assertSame('180', $form->form_data['odDistantAxis']);
        $this->assertSame('62', $form->form_data['distancePd']);
        $this->assertSame('60', $form->form_data['nearPd']);
        // Only canonical lens options are stored.
        $this->assertSame(['Plastic', 'Progressive'], $form->form_data['lensOptions']);

        $pdf = (string) Storage::get($form->pdf_key);
        $this->assertStringContainsString('RIGHT EYE', $pdf);
        $this->assertStringContainsString('LEFT EYE', $pdf);
        $this->assertStringContainsString('DISTANT', $pdf);
        $this->assertStringContainsString('CLOSE', $pdf);
        $this->assertStringContainsString('Form Eye Patient', $pdf);
        $this->assertStringContainsString('Plastic', $pdf);
        $this->assertStringContainsString('Progressive', $pdf);
        $this->assertStringContainsString('DISTANCE PD', $pdf);
        $this->assertStringContainsString('NEAR PD', $pdf);
    }

    public function test_a_doctor_saves_the_sick_leave_form(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient(['full_name' => 'Sick Leave Secret Patient']);
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_SICK_LEAVE), $this->sickPayload([
                'visit' => $visit->id,
                'patientName' => 'Sick Leave Secret Patient',
            ]))
            ->assertSessionHas('status');

        $form = PrescriptionForm::sole();
        $this->assertSame(PrescriptionForm::TYPE_SICK_LEAVE, $form->form_type);
        $this->assertSame('Acute conjunctivitis', $form->form_data['diagnosis']);
        $this->assertSame('2026-12-10', $form->form_data['fromDate']);
        $this->assertSame('2026-12-12', $form->form_data['toDate']);
        $this->assertSame('The patient is advised to rest for three days.', $form->form_data['reason']);

        $pdf = (string) Storage::get($form->pdf_key);
        $this->assertStringContainsString('MEDICAL CERTIFICATE', $pdf);
        $this->assertStringContainsString('advised', $pdf);
        $this->assertStringContainsString('rest', $pdf);
        $this->assertStringContainsString($doctor['staff']->full_name, $pdf);
        $this->assertStringContainsString($doctor['staff']->registration, $pdf);
        $this->assertStringContainsString('Sick Leave Secret Patient', $pdf);
        $this->assertStringContainsString('Acute conjunctivitis', $pdf);
    }

    // ------------------------------------------------------------------
    // New-visit resolution
    // ------------------------------------------------------------------

    public function test_saving_a_form_without_a_visit_creates_and_links_one(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $today = $this->today();

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload([
                'date' => $today,
                'visitDate' => $today,
            ]))
            ->assertSessionHas('status');

        $visit = ClinicalVisit::sole();
        $this->assertSame($patient->id, $visit->patient_id);
        $this->assertSame($doctor['user']->id, $visit->author_id);
        $this->assertSame($today, $visit->visit_date->format('Y-m-d'));

        $form = PrescriptionForm::sole();
        $this->assertSame($visit->id, $form->visit_id);

        $log = AuditLog::where('action', 'CLINICAL_VISIT_CREATED')->sole();
        $this->assertSame('prescription_form', $log->new_json['source']);
        $this->assertSame($doctor['user']->id, $log->new_json['authorId']);
    }

    public function test_saving_a_form_for_the_same_day_reuses_an_existing_visit(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $today = $this->today();
        $visit = $this->visitFor($patient, ['visit_date' => $today]);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload([
                'date' => $today,
                'visitDate' => $today,
            ]))
            ->assertSessionHas('status');

        $this->assertSame(1, ClinicalVisit::count());
        $this->assertSame($visit->id, PrescriptionForm::sole()->visit_id);
        $this->assertSame(0, AuditLog::where('action', 'CLINICAL_VISIT_CREATED')->count());
    }

    public function test_a_future_form_date_writes_nothing(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $tomorrow = ClinicTime::dateKeyAdd($this->today(), 1);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload([
                'date' => $tomorrow,
                'visitDate' => $tomorrow,
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('visitDate');

        $this->assertSame(0, PrescriptionForm::count());
        $this->assertSame(0, ClinicalVisit::count());
    }

    // ------------------------------------------------------------------
    // Edit / update
    // ------------------------------------------------------------------

    public function test_the_prescriber_rewrites_a_form_and_replaces_its_pdf(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload([
                'visit' => $visit->id,
            ]));

        $form = PrescriptionForm::sole();
        $oldKey = (string) $form->pdf_key;

        $this->actingAs($doctor['user'])
            ->get(route('prescriptions.edit', ['patient' => $patient->id, 'prescription' => $form->id]))
            ->assertOk()
            ->assertSee('Refractive error');

        $this->actingAs($doctor['user'])
            ->post(route('prescriptions.update', ['patient' => $patient->id, 'prescription' => $form->id]), $this->paperPayload([
                'diagnosis' => 'Myopia, corrected',
                'treatments' => [
                    ['drugName' => 'Artificial tears', 'dose' => '1 drop as needed'],
                ],
            ]))
            ->assertSessionHas('status');

        $form->refresh();
        $this->assertSame('Myopia, corrected', $form->form_data['diagnosis']);
        $this->assertSame('Artificial tears', $form->form_data['treatments'][0]['drugName']);
        $this->assertNotSame($oldKey, $form->pdf_key);
        $this->assertFalse(Storage::exists($oldKey));
        $this->assertTrue(Storage::exists($form->pdf_key));

        $pdf = (string) Storage::get($form->pdf_key);
        $this->assertStringContainsString('Myopia, corrected', $pdf);
        // The PDF writer emits each word as its own run, so match word by word.
        $this->assertStringContainsString('Artificial', $pdf);
        $this->assertStringContainsString('tears', $pdf);

        $log = AuditLog::where('action', 'PRESCRIPTION_FORM_UPDATED')->sole();
        $this->assertSame($form->id, $log->entity_id);
        $this->assertSame('Refractive error', $log->old_json['formData']['diagnosis']);
        $this->assertSame('Myopia, corrected', $log->new_json['formData']['diagnosis']);
    }

    public function test_only_the_prescriber_can_edit_a_saved_form(): void
    {
        $author = $this->doctor();
        $other = $this->doctor();
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($author['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload([
                'visit' => $visit->id,
            ]));

        $form = PrescriptionForm::sole();
        $editUrl = route('prescriptions.edit', ['patient' => $patient->id, 'prescription' => $form->id]);
        $updateUrl = route('prescriptions.update', ['patient' => $patient->id, 'prescription' => $form->id]);

        $this->actingAs($other['user'])->get($editUrl)->assertForbidden();
        $this->actingAs($other['user'])
            ->post($updateUrl, $this->paperPayload(['diagnosis' => 'Hijacked']))
            ->assertForbidden();

        // The OWNER may read clinical records, but may not prescribe or edit.
        $this->actingAs($owner)->get($editUrl)->assertForbidden();
        $this->actingAs($owner)
            ->post($updateUrl, $this->paperPayload(['diagnosis' => 'Hijacked']))
            ->assertForbidden();

        // A form cannot be edited through another patient's URL.
        $otherPatient = $this->createPatient();
        $this->actingAs($author['user'])
            ->get(route('prescriptions.edit', ['patient' => $otherPatient->id, 'prescription' => $form->id]))
            ->assertNotFound();

        $this->assertSame('Refractive error', $form->fresh()->form_data['diagnosis']);
    }

    // ------------------------------------------------------------------
    // Day-passed lock: past-visit forms are final and cannot be filled
    // ------------------------------------------------------------------

    public function test_a_past_visit_cannot_be_used_to_fill_a_new_form(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);
        $this->backdateVisit($visit);

        $this->actingAs($doctor['user'])
            ->get($this->createUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER, ['visit' => $visit->id]))
            ->assertForbidden();
        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload([
                'visit' => $visit->id,
            ]))
            ->assertForbidden();

        $this->assertSame(0, PrescriptionForm::count());
    }

    public function test_a_new_form_with_a_past_visit_date_cannot_be_filled(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $yesterday = ClinicTime::dateKeyAdd($this->today(), -1);

        $this->actingAs($doctor['user'])
            ->get($this->createUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER, ['visitDate' => $yesterday]))
            ->assertForbidden();
        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload([
                'date' => $yesterday,
                'visitDate' => $yesterday,
            ]))
            ->assertForbidden();

        $this->assertSame(0, PrescriptionForm::count());
        $this->assertSame(0, ClinicalVisit::count());
    }

    public function test_a_saved_form_cannot_be_edited_after_its_day_passes_but_can_still_be_viewed_and_printed(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload([
                'visit' => $visit->id,
            ]));

        $form = PrescriptionForm::sole();
        $oldKey = (string) $form->pdf_key;

        $this->backdateVisit($visit);
        $form->forceFill(['created_at' => now()->subDay()])->save();

        $editUrl = route('prescriptions.edit', ['patient' => $patient->id, 'prescription' => $form->id]);
        $showUrl = route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]);

        $this->actingAs($doctor['user'])->get($editUrl)->assertForbidden();
        $this->actingAs($doctor['user'])
            ->post(route('prescriptions.update', ['patient' => $patient->id, 'prescription' => $form->id]), $this->paperPayload([
                'diagnosis' => 'Rewritten after the day passed',
            ]))
            ->assertForbidden();

        $form->refresh();
        $this->assertSame('Refractive error', $form->form_data['diagnosis']);
        $this->assertSame($oldKey, $form->pdf_key);
        $this->assertSame(0, AuditLog::where('action', 'PRESCRIPTION_FORM_UPDATED')->count());

        // The final PDF is still viewable and printable.
        $this->actingAs($doctor['user'])->get($showUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($doctor['user'])->get($showUrl.'?print=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(1, AuditLog::where('action', 'PRESCRIPTION_FORM_PRINTED')->count());

        // The visit page keeps View/Print but hides Edit and new-form links.
        $html = (string) $this->actingAs($doctor['user'])
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString($showUrl, $html);
        $this->assertStringNotContainsString($editUrl, $html);
        $this->assertStringNotContainsString(
            $this->createUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER, ['visit' => $visit->id]),
            $html,
        );
    }

    // ------------------------------------------------------------------
    // View / print saved forms
    // ------------------------------------------------------------------

    public function test_the_owner_doctors_and_reception_can_view_and_print_printable_pdf_forms(): void
    {
        $author = $this->doctor();
        $other = $this->doctor();
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $reception = $this->createUser(['role' => Roles::RECEPTION]);
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($author['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD), $this->eyePayload([
                'visit' => $visit->id,
            ]));

        $form = PrescriptionForm::sole();
        $showUrl = route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]);

        $this->actingAs($reception)->get($showUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($reception)->get($showUrl.'?print=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($owner)->get($showUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($owner)->get($showUrl.'?print=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($other['user'])->get($showUrl)->assertOk();
        $this->actingAs($author['user'])->get($showUrl)->assertOk();

        $this->assertSame(4, AuditLog::where('action', 'PRESCRIPTION_FORM_VIEWED')->count());
        $this->assertSame(2, AuditLog::where('action', 'PRESCRIPTION_FORM_PRINTED')->count());
    }

    public function test_reception_cannot_view_ocular_motility_form(): void
    {
        $author = $this->doctor();
        $reception = $this->createUser(['role' => Roles::RECEPTION]);
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($author['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_OCULAR_MOTILITY), [
                'visit' => $visit->id,
                'date' => '2026-12-10',
            ]);

        $form = PrescriptionForm::sole();

        $this->actingAs($reception)
            ->get(route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]))
            ->assertForbidden();
    }

    public function test_plain_staff_cannot_view_a_saved_form(): void
    {
        $author = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($author['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_SICK_LEAVE), $this->sickPayload([
                'visit' => $visit->id,
            ]));

        $form = PrescriptionForm::sole();
        $plainStaff = $this->createUser(['role' => Roles::STAFF]);

        $this->actingAs($plainStaff)
            ->get(route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]))
            ->assertForbidden();
    }

    public function test_a_saved_form_cannot_be_viewed_through_another_patient(): void
    {
        $author = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($author['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_SICK_LEAVE), $this->sickPayload([
                'visit' => $visit->id,
            ]));

        $form = PrescriptionForm::sole();
        $otherPatient = $this->createPatient();
        $other = $this->doctor();

        $this->actingAs($other['user'])
            ->get(route('prescriptions.show', ['patient' => $otherPatient->id, 'prescription' => $form->id]))
            ->assertNotFound();
    }

    public function test_saved_forms_are_listed_on_the_patient_record_under_the_visit_date(): void
    {
        $author = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        foreach ([PrescriptionForm::TYPE_PRESCRIPTION_PAPER, PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD] as $type) {
            $payload = $type === PrescriptionForm::TYPE_PRESCRIPTION_PAPER
                ? $this->paperPayload(['visit' => $visit->id])
                : $this->eyePayload(['visit' => $visit->id]);

            $this->actingAs($author['user'])->post($this->storeUrl($patient, $type), $payload);
        }

        $forms = PrescriptionForm::orderBy('form_type')->get();
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $reception = $this->createUser(['role' => Roles::RECEPTION]);

        $response = $this->actingAs($owner)
            ->get("/patients/{$patient->id}")
            ->assertOk()
            ->assertSee(__('prescription.printableForms'))
            ->assertSee(__('prescription.paper'))
            ->assertSee(__('prescription.eyeCard'))
            ->assertSee(__('prescription.view'));

        foreach ($forms as $form) {
            $showUrl = route('prescriptions.show', [
                'patient' => $patient->id,
                'prescription' => $form->id,
            ]);
            $response->assertSee($showUrl);
            // The OWNER may view/print but never prescribe or edit.
            $response->assertDontSee(route('prescriptions.edit', [
                'patient' => $patient->id,
                'prescription' => $form->id,
            ]));

            // Reception can view/print printable PDF forms from the patient
            // record, but never sees edit controls.
            $receptionResponse = $this->actingAs($reception)
                ->get("/patients/{$patient->id}")
                ->assertOk()
                ->assertSee(__('prescription.printableForms'))
                ->assertSee($showUrl);
            $receptionResponse->assertDontSee(route('prescriptions.edit', [
                'patient' => $patient->id,
                'prescription' => $form->id,
            ]));
        }
    }

    // ------------------------------------------------------------------
    // Doctor signature (HR)
    // ------------------------------------------------------------------

    public function test_a_doctor_uploads_their_own_signature_and_it_is_audited(): void
    {
        $doctor = $this->doctor([], false);

        $this->actingAs($doctor['user'])
            ->post("/staff/{$doctor['staff']->id}", $this->staffPayload($doctor['staff'], [
                'signature' => UploadedFile::fake()->createWithContent('signature.jpg', $this->jpegBytes()),
            ]))
            ->assertRedirect('/staff');

        $staff = $doctor['staff']->fresh();
        $this->assertNotNull($staff->signature_url);
        $this->assertStringStartsWith(DoctorSignature::URL_PREFIX.DoctorSignature::KEY_PREFIX, (string) $staff->signature_url);

        $key = DoctorSignature::keyFromUrl($staff->signature_url);
        $this->assertNotNull($key);
        $this->assertTrue(Storage::exists($key));

        $log = AuditLog::where('action', 'DOCTOR_SIGNATURE_UPLOADED')->sole();
        $this->assertSame('Staff', $log->entity);
        $this->assertSame($staff->id, $log->entity_id);
        $this->assertSame($doctor['user']->id, $log->user_id);
    }

    public function test_replacing_a_signature_removes_the_old_blob_and_audits(): void
    {
        $doctor = $this->doctor();
        $oldKey = (string) DoctorSignature::keyFromUrl($doctor['staff']->signature_url);
        $this->assertNotSame('', $oldKey);

        $this->actingAs($doctor['user'])
            ->post("/staff/{$doctor['staff']->id}", $this->staffPayload($doctor['staff'], [
                'signature' => UploadedFile::fake()->createWithContent('signature.jpg', $this->jpegBytes()),
            ]))
            ->assertRedirect('/staff');

        $staff = $doctor['staff']->fresh();
        $newKey = (string) DoctorSignature::keyFromUrl($staff->signature_url);
        $this->assertNotSame($oldKey, $newKey);
        $this->assertFalse(Storage::exists($oldKey));
        $this->assertTrue(Storage::exists($newKey));

        $log = AuditLog::where('action', 'DOCTOR_SIGNATURE_REPLACED')->sole();
        $this->assertSame($staff->id, $log->entity_id);
        $this->assertSame(DoctorSignature::urlForKey($oldKey), $log->old_json['signatureUrl']);
    }

    public function test_only_the_owner_or_the_staff_member_may_upload_their_signature(): void
    {
        $doctor = $this->doctor([], false);
        $otherDoctor = $this->doctor();
        $owner = $this->createUser(['role' => Roles::OWNER]);

        // The OWNER may manage a staff record's signature from HRM.
        $this->actingAs($owner)
            ->post("/staff/{$doctor['staff']->id}", $this->staffPayload($doctor['staff'], [
                'signature' => UploadedFile::fake()->createWithContent('signature.jpg', $this->jpegBytes()),
            ]))
            ->assertRedirect('/staff');
        $this->assertNotNull($doctor['staff']->fresh()->signature_url);

        // A doctor/staff member may not set a colleague's signature.
        $target = $this->doctor([], false);
        $this->actingAs($otherDoctor['user'])
            ->post("/staff/{$target['staff']->id}", $this->staffPayload($target['staff'], [
                'signature' => UploadedFile::fake()->createWithContent('signature.jpg', $this->jpegBytes()),
            ]))
            ->assertForbidden();
        $this->assertNull($target['staff']->fresh()->signature_url);
    }

    public function test_a_signature_must_be_png_or_jpg(): void
    {
        $doctor = $this->doctor([], false);

        $this->actingAs($doctor['user'])
            ->post("/staff/{$doctor['staff']->id}", $this->staffPayload($doctor['staff'], [
                'signature' => UploadedFile::fake()->createWithContent('signature.txt', str_repeat('a', 100)),
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('signature');

        $this->assertNull($doctor['staff']->fresh()->signature_url);
        $this->assertSame(0, AuditLog::where('action', 'DOCTOR_SIGNATURE_UPLOADED')->count());
    }

    public function test_a_signature_over_one_megabyte_is_rejected(): void
    {
        $result = ShellValidation::staffForm([
            'fullName' => 'Dr. Oversized',
            'jobTitle' => 'Ophthalmologist',
            'phone' => '+251911223344',
            'isDoctor' => 'true',
            'showOnWebsite' => '',
        ], null, [
            'mimeType' => 'image/jpeg',
            'size' => DoctorSignature::MAX_BYTES + 1,
        ]);

        $this->assertSame('signatureTooLarge', $result['fields']['signature']);
        $this->assertNull($result['values']);
    }

    public function test_a_signature_is_served_to_authorized_staff_and_owner(): void
    {
        $doctor = $this->doctor();
        $otherDoctor = $this->doctor();
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $plainStaff = $this->createUser(['role' => Roles::STAFF]);
        $staff = $doctor['staff']->fresh();
        $url = (string) $staff->signature_url;

        $this->actingAs($doctor['user'])->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($owner)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($otherDoctor['user'])->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($plainStaff)->get($url)->assertForbidden();

        $this->actingAs($owner)
            ->get('/staff-signatures/doctor-signature-does-not-exist.png')
            ->assertNotFound();
        $this->actingAs($owner)
            ->get('/staff-signatures/not-a-signature.png')
            ->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Isolation: exports, public site and campaigns
    // ------------------------------------------------------------------

    public function test_saved_form_content_never_appears_in_the_patient_export_or_public_site(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $doctor = $this->doctor();
        $patient = $this->createPatient(['full_name' => 'Form Export Boundary Patient'], $owner);
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient, PrescriptionForm::TYPE_PRESCRIPTION_PAPER), $this->paperPayload([
                'visit' => $visit->id,
                'diagnosis' => 'Export secret form diagnosis',
                'treatments' => [
                    ['drugName' => 'Export Secret Drug', 'dose' => '1 drop daily'],
                ],
            ]));

        $body = $this->actingAs($owner)
            ->get('/patients/export?format=csv')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Form Export Boundary Patient', $body);
        $this->assertStringNotContainsString('Export secret form diagnosis', $body);
        $this->assertStringNotContainsString('Export Secret Drug', $body);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Form Export Boundary Patient')
            ->assertDontSee('Export secret form diagnosis')
            ->assertDontSee('Export Secret Drug');
    }

    public function test_a_campaign_body_cannot_mention_a_prescription(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);

        $this->actingAs($owner)
            ->post('/messages/campaigns', [
                'title' => 'Unsafe prescription campaign',
                'body' => 'Your prescription is ready, {patientName}.',
                'languageMode' => 'PATIENT',
                'deliveryMode' => 'INDIVIDUAL',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('body');

        $this->assertSame(0, Campaign::count());
        $this->assertSame(0, MessageTask::count());
    }
}
