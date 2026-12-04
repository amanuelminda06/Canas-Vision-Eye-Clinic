<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A dated clinical visit: the author's note plus right/left eye examination.
 *
 * Visits are never deleted. The author may edit their own note until the end
 * of the clinic day it was written; after that the row is locked (see
 * App\Support\Clinical\VisitEditPolicy).
 */
class ClinicalVisit extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'clinical_visits';

    protected $fillable = [
        'patient_id',
        'author_id',
        'visit_date',
        'chief_complaint',
        'notes',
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
}
