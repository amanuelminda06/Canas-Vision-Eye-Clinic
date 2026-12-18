<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A dated clinical visit (eye clinic). The author may edit their own note
 * only on the day it was written; after that it is locked (see VisitEditPolicy).
 */
class ClinicalVisit extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'clinical_visits';

    protected $fillable = [
        'patient_id',
        'author_id',
        'visit_date',
        // Clinical notes
        'chief_complaint',
        // Visual acuity unaided
        'va_unaided_od',
        'va_unaided_os',
        // Refraction AR
        'ar_od_sphere',
        'ar_od_cylinder',
        'ar_od_axis',
        'ar_os_sphere',
        'ar_os_cylinder',
        'ar_os_axis',
        // Refraction Lensometer
        'lensometer_od_sphere',
        'lensometer_od_cylinder',
        'lensometer_od_axis',
        'lensometer_os_sphere',
        'lensometer_os_cylinder',
        'lensometer_os_axis',
        // Aided VA
        'aided_va_od',
        'aided_va_os',
        // PD (distance and near)
        'pd_mm',
        'pd_near_mm',
        // Eye pressure
        'iop_od',
        'iop_os',
        // External and anterior exam
        'ext_lids_od',
        'ext_lids_os',
        'ext_conjunctiva_od',
        'ext_conjunctiva_os',
        'ext_cornea_od',
        'ext_cornea_os',
        'ext_ac_od',
        'ext_ac_os',
        'ext_pupil_od',
        'ext_pupil_os',
        'ext_lens_od',
        'ext_lens_os',
        // Back of eye
        'fundus_od',
        'fundus_os',
        // Assessment and visit notes
        'assessment',
        'add_od',
        'add_os',
        'notes',
        'rx_drugs',
        'treatments',
        'sick_leave_from',
        'sick_leave_to',
        'sick_leave_reason',
        // Legacy fields kept for backward compatibility with older records/imports.
        'right_eye_visual_acuity',
        'right_eye_sphere',
        'right_eye_cylinder',
        'right_eye_axis',
        'right_eye_intraocular_pressure',
        'right_eye_findings',
        'right_eye_drugs',
        'left_eye_visual_acuity',
        'left_eye_sphere',
        'left_eye_cylinder',
        'left_eye_axis',
        'left_eye_intraocular_pressure',
        'left_eye_findings',
        'left_eye_drugs',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'sick_leave_from' => 'date',
            'sick_leave_to' => 'date',
            'treatments' => 'array',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function prescriptionForms(): HasMany
    {
        return $this->hasMany(PrescriptionForm::class, 'visit_id')->orderByDesc('created_at');
    }
}
