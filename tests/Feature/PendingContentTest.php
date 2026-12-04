<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\QuizQuestion;
use App\Models\Subject;
use App\Models\Subtopic;
use App\Models\Topic;
use App\Models\User;
use App\Services\PendingContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PendingContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_badges_trace_the_course_subject_and_content_area(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_admin' => true]));
        $course = Course::create(['title' => 'Approval course']);
        $subject = Subject::create(['course_id' => $course->id, 'subject_code' => 'A1', 'title' => 'Approval subject', 'status' => 'approved']);
        $topic = Topic::create(['course_id' => $course->id, 'subject_id' => $subject->id, 'title' => 'Pending section', 'status' => 'pending']);
        Subtopic::create(['topic_id' => $topic->id, 'title' => 'Pending video', 'content_type' => 'subtopic', 'status' => 'pending']);
        $question = QuizQuestion::create(['course_id' => $course->id, 'topic_id' => $topic->id, 'question_type' => 'quiz', 'response_type' => 'single', 'question' => 'Pending question', 'options' => ['Yes', 'No'], 'answer' => 0, 'status' => 'pending']);
        QuizQuestion::create(['course_id' => $course->id, 'question_type' => 'final', 'response_type' => 'single', 'question' => 'Legacy course question', 'options' => ['Yes', 'No'], 'answer' => 0, 'status' => 'pending']);
        $other = Course::create(['title' => 'Other course']);
        Topic::create(['course_id' => $other->id, 'title' => 'Other pending section', 'status' => 'pending']);
        $pending = app(PendingContent::class);
        $this->assertCount(5, $pending->items());
        $this->assertCount(4, $pending->matching($course->id));
        $this->assertCount(3, $pending->matching($course->id, $subject->id));
        $this->assertCount(2, $pending->matching($course->id, $subject->id, 'contents'));
        $this->assertCount(1, $pending->matching($course->id, $subject->id, 'assessments'));
        $this->get(route('admin.content.index'))->assertOk()->assertSee('Manage Content')->assertSee('4 pending approval');
        $this->get(route('admin.content.subjects', $course))->assertOk()
            ->assertSee('Pending video')->assertSee('Legacy course question')->assertDontSee('Other pending section');
        $this->get(route('admin.content.topics', ['course' => $course->id, 'subject_id' => $subject->id]))->assertOk()
            ->assertSee('2 pending approval')->assertSee('1 pending approval');
        $this->get(route('admin.content.quizzes', ['course' => $course->id, 'subject_id' => $subject->id]))->assertOk()
            ->assertSee('Pending question')->assertSee('1 pending approval');
        $this->post(route('admin.content.quizzes.approve', [$course->id, $question->id]))->assertRedirect();
        $this->app->forgetScopedInstances();
        $this->assertCount(0, app(PendingContent::class)->matching($course->id, $subject->id, 'assessments'));
    }
}
