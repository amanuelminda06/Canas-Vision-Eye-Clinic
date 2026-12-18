<?php

declare(strict_types=1);

namespace App\Support\Clinical;

use App\Models\ClinicalVisit;
use App\Models\Patient;
use App\Models\PatientClinicalProfile;
use Illuminate\Database\Eloquent\Collection;

/**
 * Clinical-side queries. The patient list selects only the identifying columns
 * a doctor needs plus the allergy flag; history and visit detail are loaded
 * one patient at a time on the clinical page.
 */
final class ClinicalQueries
{
    public const PATIENT_LIMIT = 200;

    /**
     * @return Collection<int, Patient>
     */
    public static function listPatients(string $q = ''): Collection
    {
        return Patient::query()
            ->where('active', true)
            ->when(trim($q) !== '', function ($query) use ($q): void {
                $like = '%'.self::escapeLike(trim($q)).'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('full_name', 'like', $like)
                        ->orWhere('system_id', 'like', $like)
                        ->orWhere('id_no', 'like', $like);
                });
            })
            ->with(['clinicalProfile' => fn ($relation) => $relation->select('id', 'patient_id', 'allergies')])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::PATIENT_LIMIT)
            ->get(['id', 'full_name', 'system_id', 'sex', 'age', 'age_months', 'active']);
    }

    public static function findPatient(string $id): ?Patient
    {
        return Patient::with('clinicalProfile')->find($id);
    }

    public static function profileFor(string $patientId): ?PatientClinicalProfile
    {
        return PatientClinicalProfile::where('patient_id', $patientId)->first();
    }

    /** The banner text only — never the medical history. */
    public static function allergiesFor(string $patientId): ?string
    {
        $allergies = PatientClinicalProfile::where('patient_id', $patientId)->value('allergies');
        $allergies = trim((string) ($allergies ?? ''));

        return $allergies === '' ? null : $allergies;
    }

    /**
     * @return Collection<int, ClinicalVisit>
     */
    public static function listVisits(string $patientId): Collection
    {
        return ClinicalVisit::with(['author:id,name', 'prescriptionForms'])
            ->where('patient_id', $patientId)
            ->orderByDesc('visit_date')
            ->orderByDesc('created_at')
            ->get();
    }

    public static function findVisit(string $id): ?ClinicalVisit
    {
        return ClinicalVisit::with(['author:id,name,staff_id', 'author.staff:id,full_name,job_title,registration'])->find($id);
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
