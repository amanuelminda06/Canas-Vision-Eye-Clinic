<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClinicalVisit;
use App\Models\Patient;
use App\Models\PrescriptionForm;
use App\Models\Staff;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\ClinicTime;
use App\Support\DoctorSignature;
use App\Support\Roles;
use App\Support\Settings;
use App\Support\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesPatients;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OcularMotilityFormTest extends TestCase
{
    use CreatesPatients;
    use CreatesUsers;
    use RefreshDatabase;

    private function attachSignature(Staff $staff): void
    {
        $key = DoctorSignature::KEY_PREFIX.(string) Str::uuid().'.jpg';
        Storage::put($key, (string) file_get_contents(public_path('images/hero.jpg')));
        $staff->forceFill(['signature_url' => DoctorSignature::urlForKey($key)])->save();
    }

    /**
     * @return array{staff: Staff, user: User}
     */
    private function doctor(array $overrides = []): array
    {
        $staff = Staff::factory()->doctor(false)->create(array_merge([
            'full_name' => 'Dr. Abebe Kebede',
            'job_title' => 'Ophthalmologist',
            'registration' => 'REG-1234',
            'phone' => '+251911223344',
        ], $overrides));
        $this->attachSignature($staff);

        $user = $this->createUser([
            'name' => $staff->full_name,
            'role' => Roles::STAFF,
            'staff_id' => $staff->id,
        ]);

        return ['staff' => $staff, 'user' => $user];
    }

    private function today(): string
    {
        return ClinicTime::clinicDateKey(ClinicTime::nowUtc(), Settings::timezone());
    }

    private function visitFor(Patient $patient): ClinicalVisit
    {
        return ClinicalVisit::create([
            'patient_id' => $patient->id,
            'author_id' => $this->createUser(['role' => Roles::OWNER])->id,
            'visit_date' => $this->today(),
            'chief_complaint' => 'Blurred vision',
        ]);
    }

    private function createUrl(Patient $patient, array $query = []): string
    {
        return route('prescriptions.create', ['patient' => $patient->id, 'form' => PrescriptionForm::TYPE_OCULAR_MOTILITY] + $query);
    }

    private function storeUrl(Patient $patient): string
    {
        return route('prescriptions.store', ['patient' => $patient->id, 'form' => PrescriptionForm::TYPE_OCULAR_MOTILITY]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'date' => '2026-12-10',
            'cc' => 'Eye turning in',
            'hpi' => 'Noticed for six months',
            'bwTerm' => 'Full term',
            'allergies' => 'No known allergies',
            'meds' => 'None',
            'amblyopiaTx' => 'Patching RE 2h',
            'md' => 'Dr. Sara',
            'ccSecond' => 'Second complaint',
            'hpiSecond' => 'Second history',
            'age' => '7 years',
            'rosHa' => '1',
            'rosDated' => '2026-12-01',
            'ctMri' => 'Normal MRI',
            'pmh' => 'Asthma',
            'sh' => 'School',
            'fh' => 'Mother wears glasses',
            'refPcp' => 'Dr. Lemma',
            'readReSphere' => '-1.00',
            'readReCylinder' => '-0.50',
            'readReAxis' => '180',
            'readLeSphere' => '-1.25',
            'glassesAdd' => '+1.50',
            'copiedRe' => 'Copied RE',
            'prismRe' => 'Prism RE',
            'visionScHotvRe' => '20/40',
            'visionCcLe' => '20/20',
            'visionNearRe' => 'J2',
            'fixFollowRe' => 'GOOD',
            'fixFollowLe' => 'FAIR',
            'stereoFly' => '+',
            'stereoAnim' => '2/3',
            'stereoDots' => '5/9',
            'w4dColorPlatesRe' => 'Sees four',
            'fixationBoth' => '1',
            'headPosition' => 'None',
            'iopTonoApplRe' => '14',
            'iopICareLe' => '15',
            'pupilsSizeRe' => '3mm',
            'rapd' => 'NO',
            'nystagmus' => 'N',
            'jerk' => 'None jerk',
            'aox3' => 'Y',
            'mood' => 'Calm',
            'sleLlRe' => 'No ptosis RE',
            'sleCLe' => 'Quiet LE',
            'externalRe' => 'Normal external RE',
            'versionsLe' => 'Full versions LE',
            'motilityDistCc' => 'Esotropia dist cc',
            'motilityNearCcAdd' => 'Near cc add value',
            'npa' => '10cm',
            'npc' => '6cm',
            'convergDist' => 'Dist converg',
            'dmr' => 'DMR value',
            'sensorimotor' => '1',
            'near' => 'Near value',
            'pattern' => 'V',
            'onRe' => 'Sharp borders RE',
            'retinaLe' => 'Flat LE',
            'cdRe' => '0.3',
            'timeC1' => '1',
            'examPrismRePlus' => '2',
            'examPrismReX' => '3',
            'examPrismReDegrees' => '90',
            'impression' => 'OcularUniqueImpression',
            'plan' => 'OcularUniquePlan',
            'fu' => 'Review in 4 weeks',
            'photos' => '1',
            'oct' => '1',
            'scribedBy' => 'Scribe Name',
            'scribedForDr' => 'For Doctor Name',
            'examinedDr' => 'Examining Doctor',
            'impressionByDr' => 'Impression Doctor',
        ], $overrides);
    }

    public function test_the_fourth_button_opens_the_form_on_screen_and_writes_nothing(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient(['full_name' => 'Ocular Open Patient']);
        $visit = $this->visitFor($patient);

        $html = (string) $this->actingAs($doctor['user'])
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(__('prescription.ocularMotility'), $html);
        $this->assertStringContainsString("/patients/{$patient->id}/forms/ocular_motility", $html);
        $this->assertStringContainsString('target="_blank"', $html);

        $this->actingAs($doctor['user'])
            ->get($this->createUrl($patient, ['visit' => $visit->id]))
            ->assertOk()
            ->assertSee(__('prescription.ocularMotility'))
            ->assertSee(__('prescription.ocularHistory'))
            ->assertSee(__('prescription.ocularAttestFamily'))
            ->assertSee('name="cc"', false)
            ->assertSee('name="impression"', false)
            ->assertSee('name="scribedBy"', false);

        $this->assertSame(0, PrescriptionForm::count());
        $this->assertSame(0, StoredFile::query()->where('key', 'like', 'prescription-form-%')->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'PRESCRIPTION_FORM_CREATED')->count());
    }

    public function test_doctor_saves_ocular_linked_to_visit_and_patient_with_no_pdf(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient), $this->payload(['visit' => $visit->id]))
            ->assertRedirect("/patients/{$patient->id}/clinical#visit-{$visit->id}");

        $form = PrescriptionForm::sole();
        $this->assertSame(PrescriptionForm::TYPE_OCULAR_MOTILITY, $form->form_type);
        $this->assertSame((string) $patient->id, (string) $form->patient_id);
        $this->assertSame((string) $visit->id, (string) $form->visit_id);
        $this->assertNull($form->pdf_key);
        $this->assertSame('Eye turning in', $form->form_data['cc']);
        $this->assertSame('OcularUniqueImpression', $form->form_data['impression']);
        $this->assertTrue($form->form_data['rosHa']);
        $this->assertFalse($form->form_data['rosNv']);
        $this->assertSame('NO', $form->form_data['rapd']);
        $this->assertSame('V', $form->form_data['pattern']);
        $this->assertTrue($form->form_data['timeC1']);
        $this->assertSame('Scribe Name', $form->form_data['scribedBy']);
        $this->assertSame(0, StoredFile::query()->where('key', 'like', 'prescription-form-%')->count());
        $this->assertDatabaseHas('audit_logs', [
            'entity' => 'PrescriptionForm',
            'entity_id' => $form->id,
            'action' => 'PRESCRIPTION_FORM_CREATED',
        ]);
    }

    public function test_saved_ocular_is_viewable_read_only_on_the_visit_and_never_printed(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient), $this->payload(['visit' => $visit->id]))
            ->assertRedirect();

        $form = PrescriptionForm::sole();
        $showUrl = route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]);

        $html = (string) $this->actingAs($doctor['user'])
            ->get("/patients/{$patient->id}/clinical#visit-{$visit->id}")
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString(__('prescription.ocularMotility'), $html);
        $this->assertStringNotContainsString($showUrl.'?print=1', $html);

        $response = $this->actingAs($doctor['user'])->get($showUrl)->assertOk();
        $this->assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
        $response->assertSee('OcularUniqueImpression')
            ->assertSee('have scribed for Dr.');

        $this->actingAs($doctor['user'])->get($showUrl.'?print=1')->assertOk();
        $this->assertSame(0, AuditLog::query()->where('action', 'PRESCRIPTION_FORM_PRINTED')->count());
        $this->assertGreaterThan(0, AuditLog::query()->where('action', 'PRESCRIPTION_FORM_VIEWED')->count());
    }

    public function test_only_the_prescriber_can_edit_a_saved_ocular_form(): void
    {
        $doctor = $this->doctor();
        $other = $this->doctor(['phone' => '+251911445566']);
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient), $this->payload(['visit' => $visit->id]))
            ->assertRedirect();

        $form = PrescriptionForm::sole();
        $editUrl = route('prescriptions.edit', ['patient' => $patient->id, 'prescription' => $form->id]);

        $this->actingAs($other['user'])->get($editUrl)->assertForbidden();

        $this->actingAs($doctor['user'])
            ->get($editUrl)
            ->assertOk()
            ->assertSee('OcularUniqueImpression');

        $this->actingAs($doctor['user'])
            ->post(route('prescriptions.update', ['patient' => $patient->id, 'prescription' => $form->id]), $this->payload([
                'cc' => 'Updated chief complaint',
            ]))
            ->assertRedirect();

        $form->refresh();
        $this->assertSame('Updated chief complaint', $form->form_data['cc']);
        $this->assertNull($form->pdf_key);
        $this->assertDatabaseHas('audit_logs', [
            'entity' => 'PrescriptionForm',
            'entity_id' => $form->id,
            'action' => 'PRESCRIPTION_FORM_UPDATED',
        ]);
    }

    public function test_a_saved_ocular_form_of_a_past_visit_can_be_viewed_but_not_edited_or_printed(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient), $this->payload(['visit' => $visit->id]))
            ->assertRedirect();

        $form = PrescriptionForm::sole();
        $visit->forceFill([
            'visit_date' => ClinicTime::dateKeyAdd($this->today(), -1),
            'created_at' => now()->subDay(),
        ])->save();
        $form->forceFill(['created_at' => now()->subDay()])->save();

        $showUrl = route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]);
        $editUrl = route('prescriptions.edit', ['patient' => $patient->id, 'prescription' => $form->id]);

        // Viewed read-only as HTML; never printed and never a PDF.
        $response = $this->actingAs($doctor['user'])->get($showUrl)->assertOk();
        $response->assertSee('OcularUniqueImpression');
        $this->actingAs($doctor['user'])->get($showUrl.'?print=1')->assertOk();
        $this->assertSame(0, AuditLog::query()->where('action', 'PRESCRIPTION_FORM_PRINTED')->count());

        // Editing is locked once the day has passed.
        $this->actingAs($doctor['user'])->get($editUrl)->assertForbidden();
        $this->actingAs($doctor['user'])
            ->post(route('prescriptions.update', ['patient' => $patient->id, 'prescription' => $form->id]), $this->payload([
                'cc' => 'Rewritten after the day passed',
            ]))
            ->assertForbidden();
        $this->assertSame('Eye turning in', $form->fresh()->form_data['cc']);
        $this->assertSame(0, AuditLog::query()->where('action', 'PRESCRIPTION_FORM_UPDATED')->count());

        // A new ocular form cannot be filled for the past visit either.
        $this->actingAs($doctor['user'])
            ->get($this->createUrl($patient, ['visit' => $visit->id]))
            ->assertForbidden();
        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient), $this->payload(['visit' => $visit->id]))
            ->assertForbidden();
        $this->assertSame(1, PrescriptionForm::count());

        // The visit page keeps View, with no Print, Edit or new-form link.
        $html = (string) $this->actingAs($doctor['user'])
            ->get("/patients/{$patient->id}/clinical#visit-{$visit->id}")
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString($showUrl, $html);
        $this->assertStringNotContainsString($showUrl.'?print=1', $html);
        $this->assertStringNotContainsString($editUrl, $html);
        $this->assertStringNotContainsString($this->createUrl($patient, ['visit' => $visit->id]), $html);
    }

    public function test_ocular_content_is_excluded_from_export_patient_page_and_public_site(): void
    {
        $doctor = $this->doctor();
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $patient = $this->createPatient(['full_name' => 'Ocular Export Boundary Patient'], $owner);
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient), $this->payload(['visit' => $visit->id]))
            ->assertRedirect();

        $body = $this->actingAs($owner)
            ->get('/patients/export?format=csv')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Ocular Export Boundary Patient', $body);
        $this->assertStringNotContainsString('OcularUniqueImpression', $body);
        $this->assertStringNotContainsString('Eye turning in', $body);

        $this->actingAs($owner)
            ->get("/patients/{$patient->id}")
            ->assertOk()
            ->assertDontSee(__('prescription.ocularMotility'));

        $this->get('/')
            ->assertOk()
            ->assertDontSee('OcularUniqueImpression');
    }

    public function test_an_invalid_date_writes_nothing(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($doctor['user'])
            ->post($this->storeUrl($patient), $this->payload(['visit' => $visit->id, 'date' => '2026-13-40']))
            ->assertSessionHasErrors('date');

        $this->assertSame(0, PrescriptionForm::count());
    }
}
