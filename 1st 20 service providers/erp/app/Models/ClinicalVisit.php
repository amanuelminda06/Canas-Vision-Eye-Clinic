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
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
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
