<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The clinical front page for a patient: medical history and allergies.
 *
 * This is the ONLY place the allergy banner reads from; it is stored apart
 * from `patients` so no patient list, export, message or public projection can
 * pick it up by accident.
 */
class PatientClinicalProfile extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'patient_clinical_profiles';

    protected $fillable = [
        'patient_id',
        'medical_history',
        'allergies',
        'hpn_yes',
        'hpn_details',
        'dm_yes',
        'dm_details',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'hpn_yes' => 'boolean',
            'dm_yes' => 'boolean',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
