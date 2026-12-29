<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourseEnrollment extends Model
{
    protected $fillable = ['user_id', 'batch_id', 'voucher_id', 'status', 'enrolled_at', 'expires_at'];

    protected $casts = ['enrolled_at' => 'datetime', 'expires_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(function (self $enrollment) {
            if ($enrollment->exists && !$enrollment->isDirty(['batch_id', 'enrolled_at'])) return;
            $batch = CourseBatch::find($enrollment->batch_id);
            if (!$batch?->isIndividual()) return;
            if ((int) $batch->access_days < 1) throw new \DomainException('Individual classes require access days.');
            $enrollment->enrolled_at ??= now();
            $enrollment->expires_at = $enrollment->enrolled_at->copy()->addDays((int) $batch->access_days);
        });
    }

    public function user() { return $this->belongsTo(User::class); }
    public function batch() { return $this->belongsTo(CourseBatch::class, 'batch_id'); }
    public function voucher() { return $this->belongsTo(Voucher::class); }

    public function isActive(): bool
    {
        return $this->status === 'active' && (!$this->expires_at || $this->expires_at->isFuture());
    }
}
