<?php

namespace App\Models;

use App\Enums\ReklameLt10Stage;
use Illuminate\Database\Eloquent\Model;

class ReklameLt10Workflow extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'stage' => ReklameLt10Stage::class, 'assignments' => 'array',
        'applicant_data' => 'array', 'files' => 'array', 'technical' => 'array',
        'documents' => 'array', 'history' => 'array', 'visit_at' => 'datetime',
    ];

    public function permohonan()
    {
        return $this->belongsTo(Permohonan::class);
    }

    public function scopeAssignedTo($query, User $user)
    {
        return $query->where(function ($query) use ($user) {
            foreach (array_keys(\App\Services\ReklameLt10Definition::SLOTS) as $slot) {
                $query->orWhere('assignments->'.$slot, $user->id);
            }
        });
    }

    public function canView(User $user): bool
    {
        return $user->is_admin || ($user->is_public && $this->permohonan->user_id === $user->id)
            || ($user->is_verifikator && in_array($user->id, array_map('intval', $this->assignments), true));
    }

    public function activeSlots(User $user): array
    {
        if (! $user->is_verifikator) {
            return [];
        }
        $slots = match ($this->stage) {
            ReklameLt10Stage::TECHNICAL, ReklameLt10Stage::TECHNICAL_REVIEW, ReklameLt10Stage::OPD_TECHNICAL => \App\Services\ReklameLt10Definition::technicalSlots($this->code),
            ReklameLt10Stage::SCHEDULE_VISIT => ['bo'], ReklameLt10Stage::JF_APPROVAL => ['jf_rpr'],
            ReklameLt10Stage::SIGN_APPROVAL => ['sign_rpr'], default => [$this->stage->value],
        };

        return array_values(array_filter($slots, fn ($slot) => (int) ($this->assignments[$slot] ?? 0) === $user->id
            && ! ($this->stage === ReklameLt10Stage::TECHNICAL_REVIEW
                ? ($this->technical[$slot]['review']['submitted'] ?? false) : ($this->technical[$slot]['submitted'] ?? false))));
    }
}
