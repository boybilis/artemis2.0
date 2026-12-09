<?php

namespace Tests\Feature;

use App\Models\{Course, Subject, Topic, Subtopic, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssessmentAttemptRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_attempt_limits_are_configured_in_rules_and_survive_content_edits(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin', 'is_admin'=>true]));
        $course = Course::create(['title'=>'Review', 'approval_status'=>'approved', 'is_published'=>true]);
        $subject = Subject::create(['course_id'=>$course->id, 'subject_code'=>'RULE', 'title'=>'Subject', 'status'=>'approved']);
        $topic = Topic::create(['course_id'=>$course->id, 'subject_id'=>$subject->id, 'title'=>'Lessons', 'status'=>'approved']);
        $item = Subtopic::create(['topic_id'=>$topic->id, 'title'=>'Post-test', 'content_type'=>'post_test', 'maximum_attempts'=>3, 'status'=>'approved']);
        $rules = route('admin.content.assessments.pass-rule', $course->id);
        $payload = ['assessment_scope'=>'subtopic', 'assessment_id'=>$item->id, 'passing_percentage'=>80, 'question_count'=>9, 'timing_mode'=>'unlimited', 'maximum_attempts'=>2];
        $this->post($rules, $payload)->assertRedirect();
        $this->assertSame(2, (int) $item->refresh()->maximum_attempts);
        $this->postJson(route('admin.content.subtopics.update', [$course->id, $item->id]), ['content_type'=>'post_test', 'instructions'=>'Updated instructions', 'sort_order'=>2])->assertOk();
        $this->assertSame(2, (int) $item->refresh()->maximum_attempts);
        $this->post($rules, array_replace($payload, ['maximum_attempts'=>'']))->assertRedirect();
        $this->assertNull($item->refresh()->maximum_attempts);
        $this->postJson($rules, array_replace($payload, ['maximum_attempts'=>6]))->assertUnprocessable()->assertJsonValidationErrors('maximum_attempts');
        $this->get(route('admin.content.topics', ['course'=>$course->id, 'subject_id'=>$subject->id]))->assertOk()->assertDontSee('name="maximum_attempts"', false)->assertDontSee('sub_max_attempts', false);
        $this->get(route('admin.content.quizzes', ['course'=>$course->id, 'subject_id'=>$subject->id]))->assertOk()->assertSee('Maximum allowed attempts')->assertSee('Save Assessment Rules');
        foreach (['practice_test', 'mock_exam', 'pre_test'] as $type) {
            $entry = Subtopic::create(['topic_id'=>$topic->id, 'title'=>$type, 'content_type'=>$type, 'status'=>'approved']);
            $this->post($rules, array_replace($payload, ['assessment_id'=>$entry->id]))->assertRedirect();
            $this->assertSame($type === 'pre_test' ? 1 : 2, (int) $entry->refresh()->maximum_attempts);
        }
        $otherCourse = Course::create(['title'=>'Other']);
        $this->postJson(route('admin.content.assessments.pass-rule', $otherCourse->id), $payload)->assertNotFound();
    }
}
