<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Subtopic extends Model
{
    use HasFactory;

    protected $fillable = [
        'topic_id',
        'content_type',
        'custom_assessment_type_id',
        'title',
        'instructions',
        'assessment_enabled',
        'assessment_settings',
        'assessment_requires_password',
        'assessment_password_hash',
        'assessment_pass_message',
        'assessment_fail_message',
        'zoom_url',
        'zoom_description',
        'zoom_starts_at',
        'zoom_ends_at',
        'maximum_attempts',
        'passing_percentage',
        'assessment_time_limit_minutes',
        'assessment_question_count',
        'sort_order',
        'video_url',
        'video_path',
        'video_filename',
        'documentation_path',
        'documentation_filename',
        'status',
    ];

    protected $hidden = ['assessment_password_hash'];
    protected $casts = ['assessment_settings'=>'array', 'assessment_enabled' => 'boolean', 'assessment_requires_password' => 'boolean', 'zoom_starts_at' => 'datetime', 'zoom_ends_at' => 'datetime'];

    public function scopeLearnerVisible($query)
    {
        return $query->where(fn ($visible) => $visible->where('assessment_enabled', true)->orWhereIn('content_type', ['subtopic', 'zoom_link']));
    }

    protected static function booted(): void
    {
        static::creating(function ($item) {
            if (!in_array($item->content_type, ['subtopic','zoom_link'], true) && $item->assessment_settings === null) {
                $item->assessment_settings = app(\App\Services\AssessmentSettings::class)->defaults() + ['mode'=>'defaults'];
            }
        });
    }

    public function topic()
    {
        return $this->belongsTo(Topic::class);
    }

    public function questions()
    {
        return $this->hasMany(QuizQuestion::class);
    }

    public function questionBank()
    {
        if (!$this->custom_assessment_type_id) return $this->questions();
        $topic = $this->topic;
        if (!$topic?->subject_id) return QuizQuestion::query()->whereRaw('1 = 0');
        return QuizQuestion::where('course_id', $topic->course_id)
            ->whereHas('topic', fn ($query) => $query->where('subject_id', $topic->subject_id)->where('course_id', $topic->course_id))
            ->whereHas('subtopic', fn ($query) => $query->where('custom_assessment_type_id', $this->custom_assessment_type_id));
    }

    public function attempts()
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
