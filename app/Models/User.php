<?php

namespace App\Models;

use App\Support\Roles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Staff login account. Roles: OWNER | RECEPTION | STAFF (server-side enforced).
 *
 * Passwords are argon2id hashes. Accounts are never hard-deleted — `active`
 * plus the OWNER's deactivate/reset actions are the only mutations.
 */
class User extends Authenticatable
{
    use HasFactory, HasUlids;

    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'staff_id',
        'active',
        'must_change_password',
        'failed_login_count',
        'locked_until',
        'last_login_at',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'must_change_password' => 'boolean',
            'failed_login_count' => 'integer',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function sickLeavesRecorded(): HasMany
    {
        return $this->hasMany(PatientSickLeave::class, 'recorded_by');
    }

    public function clinicalVisitsAuthored(): HasMany
    {
        return $this->hasMany(ClinicalVisit::class, 'author_id');
    }

    /**
     * True for a doctor account. The OWNER has full doctor access; STAFF
     * accounts qualify when linked to a staff row marked as a doctor.
     */
    public function isDoctor(): bool
    {
        if ($this->role === Roles::OWNER) {
            return true;
        }

        return $this->role === Roles::STAFF
            && $this->staff !== null
            && (bool) $this->staff->is_doctor;
    }

    /** OWNER and doctor accounts may open clinical records. */
    public function canAccessClinical(): bool
    {
        return Roles::canAccessClinical($this->role, $this->isDoctor());
    }

    /** Scope: only active accounts (used by the login gate). */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
