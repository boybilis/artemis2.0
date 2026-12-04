<?php

namespace App\Services;

use App\Models\QuizQuestion;
use App\Models\Subtopic;
use App\Models\Topic;
use Illuminate\Support\Collection;

class PendingContent
{
    private ?Collection $items = null;

    public function items(): Collection
    {
        return $this->items ??= Topic::where('status', 'pending')->get(['id', 'course_id', 'subject_id', 'title'])
            ->map(fn ($item) => ['kind' => 'Section', 'id' => $item->id, 'course' => $item->course_id, 'subject' => $item->subject_id, 'topic' => $item->id, 'title' => $item->title, 'route' => 'admin.content.topics.approve'])
            ->concat(Subtopic::where('status', 'pending')->with('topic:id,course_id,subject_id')->get(['id', 'topic_id', 'title'])
                ->map(fn ($item) => ['kind' => 'Subtopic', 'id' => $item->id, 'course' => $item->topic?->course_id, 'subject' => $item->topic?->subject_id, 'topic' => $item->topic_id, 'title' => $item->title, 'route' => 'admin.content.subtopics.approve']))
            ->concat(QuizQuestion::where('status', 'pending')->with('topic:id,subject_id')->get(['id', 'course_id', 'topic_id', 'question'])
                ->map(fn ($item) => ['kind' => 'Question', 'id' => $item->id, 'course' => $item->course_id, 'subject' => $item->topic?->subject_id, 'topic' => $item->topic_id, 'title' => $item->question, 'route' => 'admin.content.quizzes.approve']));
    }

    public function matching(?int $course = null, ?int $subject = null, ?string $area = null, ?int $topic = null): Collection
    {
        return $this->items()->filter(fn ($item) =>
            ($course === null || (int) $item['course'] === $course) &&
            ($subject === null || (int) $item['subject'] === $subject) &&
            ($topic === null || (int) $item['topic'] === $topic) &&
            ($area === null || ($area === 'assessments' ? $item['kind'] === 'Question' : $item['kind'] !== 'Question'))
        );
    }
}
