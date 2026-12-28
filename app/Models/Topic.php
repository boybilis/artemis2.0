<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Topic extends Model
{
    use HasFactory;

    public function isPolicyPrerequisite(): bool
    {
        return (bool) preg_match('/policy|end[\s_-]*user[\s_-]*agreement/i', (string) $this->title);
    }

    public function scopeLearnerVisibleSubject($query)
    {
        return $query->where(fn($q)=>$q->whereNull('subject_id')->orWhereHas('subject',fn($subject)=>$subject->learnerVisible()));
    }

    protected $fillable = [
        'title',
        'sort_order',
        'status',
        'description',
        'video_url',
        'videos',
        'documentation_path',
        'documentation_filename',
        'course_id',
        'subject_id',
        'quiz_passing_percentage',
        'assessment_time_limit_minutes',
        'assessment_question_count',
        'assessment_settings',
    ];

    protected $casts = [
        'assessment_settings' => 'array',
        'videos' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(fn ($topic) => $topic->assessment_settings ??= app(\App\Services\AssessmentSettings::class)->defaults() + ['mode'=>'defaults']);
    }

    public function lessons()
    {
        return $this->hasMany(Lesson::class)->orderBy('sort_order');
    }

    public function subtopics()
    {
        return $this->hasMany(Subtopic::class)->orderBy('sort_order');
    }

    public function quizQuestions()
    {
        return $this->hasMany(QuizQuestion::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }
}
