<?php

namespace Tests\Feature;

use App\Models\{Course, CourseBatch, CourseEnrollment, QuizAttempt, QuizQuestion, Subtopic, Topic, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AssessmentContentSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_access_password_is_hashed_and_enforced_and_messages_follow_result(): void
    {
        $admin = User::factory()->create(['role'=>'admin', 'is_admin'=>true]);
        $user = User::factory()->create();
        $course = Course::create(['title'=>'Review', 'approval_status'=>'approved', 'is_published'=>true]);
        $topic = Topic::create(['course_id'=>$course->id, 'title'=>'Policy', 'status'=>'approved']);
        $create = route('admin.content.subtopics.store', $course->id);
        $payload = ['topic_id'=>$topic->id, 'content_type'=>'practice_test', 'instructions'=>'Read carefully.', 'assessment_requires_password'=>1, 'assessment_pass_message'=>'Excellent work!', 'assessment_fail_message'=>'Review and try again.'];
        $this->actingAs($admin)->postJson($create, $payload)->assertUnprocessable()->assertJsonValidationErrors('assessment_access_password');
        $this->postJson($create, $payload + ['assessment_access_password'=>'Exam-Access-42'])->assertOk();
        $item = Subtopic::firstOrFail();
        $this->assertTrue(Hash::check('Exam-Access-42', $item->assessment_password_hash));
        $this->assertStringNotContainsString('Exam-Access-42', $item->toJson());
        $this->assertArrayNotHasKey('assessment_password_hash', $item->toArray());
        $hash = $item->assessment_password_hash;
        $edit = route('admin.content.subtopics.update', [$course->id, $item->id]);
        $this->postJson($edit, $payload + ['assessment_access_password'=>''])->assertOk();
        $this->assertSame($hash, $item->refresh()->assessment_password_hash);
        $batch = CourseBatch::create(['course_id'=>$course->id, 'name'=>'Batch', 'code'=>'SECURITY', 'status'=>'open']);
        CourseEnrollment::create(['user_id'=>$user->id, 'batch_id'=>$batch->id, 'status'=>'active', 'enrolled_at'=>now(), 'expires_at'=>now()->addMonth()]);
        QuizQuestion::create(['course_id'=>$course->id, 'topic_id'=>$topic->id, 'subtopic_id'=>$item->id, 'question_type'=>'subtopic_assessment', 'response_type'=>'single', 'question'=>'Question', 'options'=>['A','B'], 'answer'=>0, 'correct_answers'=>[0], 'maximum_points'=>1, 'status'=>'approved']);
        $url = "/api/courses/{$course->id}/subtopics/{$item->id}/assessment";
        $this->actingAs($user)->getJson("$url/questions?retake_options=1")->assertOk()->assertJsonPath('requiresAccessPassword', true)->assertJsonMissingPath('questions')->assertJsonMissingPath('assessment_password_hash');
        $this->getJson("$url/questions")->assertUnprocessable();
        $this->postJson("$url/questions", ['access_password'=>'wrong'])->assertUnprocessable();
        $this->postJson("$url/submit", ['answers'=>[0]])->assertBadRequest();
        $this->assertDatabaseCount('quiz_attempts', 0);
        $this->postJson("$url/questions", ['access_password'=>'Exam-Access-42'])->assertOk()->assertJsonCount(1, 'questions');
        $this->postJson("$url/submit", ['answers'=>[0]])->assertOk()->assertJsonPath('resultMessage', 'Excellent work!');
        $this->getJson("$url/summary")->assertOk()->assertJsonPath('resultMessage', 'Excellent work!');
        $this->postJson("$url/questions?retake_mode=same", ['access_password'=>'wrong'])->assertUnprocessable();
        $this->postJson("$url/questions?retake_mode=same", ['access_password'=>'Exam-Access-42'])->assertOk();
        $this->postJson("$url/submit", ['answers'=>[1]])->assertOk()->assertJsonPath('resultMessage', 'Review and try again.');
        $this->getJson("$url/summary")->assertOk()->assertJsonPath('resultMessage', 'Review and try again.');
        $this->assertSame(2, QuizAttempt::count());
        $this->actingAs($admin)->postJson($edit, array_replace($payload, ['assessment_access_password'=>'Replacement-42']))->assertOk();
        $this->assertTrue(Hash::check('Replacement-42', $item->refresh()->assessment_password_hash));
        $this->postJson($edit, array_replace($payload, ['assessment_requires_password'=>0]))->assertOk();
        $this->assertFalse($item->refresh()->assessment_requires_password);
        $this->assertNull($item->assessment_password_hash);
        $this->actingAs($user)->getJson("$url/questions")->assertOk();
    }
}
