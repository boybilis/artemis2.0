<?php

namespace Tests\Feature;

use App\Models\{Course, CourseBatch, CourseEnrollment, QuizAttempt, QuizQuestion, Subtopic, Topic, User};
use App\Services\AssessmentRetake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AssessmentRetakeTest extends TestCase
{
    use RefreshDatabase;

    private function bank(): array
    {
        $user = User::factory()->create();
        $course = Course::create(['title'=>'Review', 'approval_status'=>'approved', 'is_published'=>true]);
        $batch = CourseBatch::create(['course_id'=>$course->id, 'name'=>'Batch', 'code'=>'RETAKE', 'status'=>'open']);
        CourseEnrollment::create(['user_id'=>$user->id, 'batch_id'=>$batch->id, 'status'=>'active', 'enrolled_at'=>now(), 'expires_at'=>now()->addMonth()]);
        $topic = Topic::create(['course_id'=>$course->id, 'title'=>'Policy', 'status'=>'approved']);
        $item = Subtopic::create(['topic_id'=>$topic->id, 'content_type'=>'practice_test', 'title'=>'Practice', 'status'=>'approved', 'maximum_attempts'=>4, 'assessment_question_count'=>2]);
        $questions = collect();
        foreach (range(1, 5) as $i) $questions->push(QuizQuestion::create(['course_id'=>$course->id, 'topic_id'=>$topic->id, 'subtopic_id'=>$item->id, 'question_type'=>'subtopic_assessment', 'response_type'=>'single', 'question'=>"Question $i", 'options'=>['A','B'], 'answer'=>0, 'correct_answers'=>[0], 'status'=>'approved', 'maximum_points'=>1]));
        return [$user, $course, $batch, $item, $questions];
    }

    public function test_same_set_preserves_order_and_new_set_avoids_previous_questions(): void
    {
        [$user, $course, $batch, $item, $questions] = $this->bank();
        $url = "/api/courses/{$course->id}/subtopics/{$item->id}/assessment";
        $this->actingAs($user)->getJson("$url/questions?retake_options=1")->assertOk()->assertJsonPath('hasPreviousAttempt', false);
        $first = $this->getJson("$url/questions")->assertOk()->json('questions');
        $ids = array_column($first, 'id');
        $this->postJson("$url/submit", ['answers'=>[1,1]])->assertOk();
        $this->assertSame($ids, app(AssessmentRetake::class)->previousIds(QuizAttempt::latest('id')->first()));
        $this->getJson("$url/questions?retake_options=1")->assertOk()->assertJsonPath('hasPreviousAttempt', true)->assertJsonPath('sameSetAvailable', true);
        $same = $this->getJson("$url/questions?retake_mode=same")->assertOk()->json('questions');
        $this->assertSame($ids, array_column($same, 'id'));
        $this->assertArrayNotHasKey('answer', $same[0]);
        $this->assertArrayNotHasKey('correctAnswers', $same[0]);
        $fresh = $this->getJson("$url/questions?retake_mode=new")->assertOk()->json('questions');
        $this->assertCount(2, $fresh);
        $this->assertSame([], array_values(array_intersect($ids, array_column($fresh, 'id'))));
        $this->assertSame(1, QuizAttempt::count()); // Options/start never consume an attempt.
        $this->getJson("$url/questions?retake_mode=invalid")->assertUnprocessable();
        $questions->firstWhere('id', $ids[0])->update(['status'=>'pending']);
        $this->getJson("$url/questions?retake_options=1")->assertOk()->assertJsonPath('sameSetAvailable', false);
        $this->getJson("$url/questions?retake_mode=same")->assertUnprocessable();
    }

    public function test_old_attempts_and_other_learners_cannot_supply_a_same_set(): void
    {
        [$user, $course, $batch, $item, $questions] = $this->bank();
        QuizAttempt::create(['user_id'=>$user->id, 'course_id'=>$course->id, 'batch_id'=>$batch->id, 'subtopic_id'=>$item->id, 'topic_id'=>$item->topic_id, 'assessment_type'=>'practice_test', 'score'=>0, 'total'=>2, 'passed'=>false, 'review_data'=>[['question'=>'Legacy'],['question'=>'Legacy 2']]]);
        $url = "/api/courses/{$course->id}/subtopics/{$item->id}/assessment/questions";
        $this->actingAs($user)->getJson("$url?retake_options=1")->assertOk()->assertJsonPath('sameSetAvailable', false);
        $this->getJson("$url?retake_mode=same")->assertUnprocessable();
        $this->getJson("$url?retake_mode=new")->assertOk()->assertJsonCount(2, 'questions');
        $peer = User::factory()->create();
        CourseEnrollment::create(['user_id'=>$peer->id, 'batch_id'=>$batch->id, 'status'=>'active', 'enrolled_at'=>now()]);
        $this->actingAs($peer)->getJson("$url?retake_options=1")->assertOk()->assertJsonPath('hasPreviousAttempt', false);
        $this->getJson("$url?retake_mode=same")->assertUnprocessable();
    }

    public function test_small_banks_fill_with_repeats_without_duplicates_and_reject_foreign_ids(): void
    {
        [$user, $course, $batch, $item, $questions] = $this->bank();
        $service = app(AssessmentRetake::class);
        $previous = new QuizAttempt(['total'=>2, 'review_data'=>$questions->take(2)->map(fn ($q)=>['questionId'=>$q->id])->all()]);
        $selected = $service->select($item->questionBank(), 5, $previous, 'new');
        $this->assertCount(5, $selected);
        $this->assertCount(5, $selected->pluck('id')->unique());
        $this->assertCount(5, $service->select($item->questionBank(), null, $previous));
        $this->expectException(ValidationException::class);
        $service->select(QuizQuestion::where('course_id', $course->id + 1), 2, $previous, 'same');
    }

    public function test_course_mock_retake_and_attempt_limits_and_midterm_are_supported(): void
    {
        [$user, $course, $batch] = $this->bank();
        $course->update(['mock_exam_question_count'=>2, 'mock_exam_maximum_attempts'=>2]);
        $subject = \App\Models\Subject::create(['course_id'=>$course->id, 'subject_code'=>'RET', 'title'=>'Subject', 'status'=>'approved']);
        $topic = Topic::create(['course_id'=>$course->id, 'subject_id'=>$subject->id, 'title'=>'Lecture', 'status'=>'approved']);
        Subtopic::create(['topic_id'=>$topic->id, 'title'=>'Lesson', 'content_type'=>'subtopic', 'instructions'=>'Read this lesson.', 'status'=>'approved']);
        \App\Models\UserProgress::create(['user_id'=>$user->id, 'course_id'=>$course->id, 'topic_id'=>$topic->id, 'max_unlocked_index'=>1]);
        foreach (['final', 'midterm'] as $type) foreach (range(1, 4) as $i) {
            QuizQuestion::create(['course_id'=>$course->id, 'question_type'=>$type, 'response_type'=>'single', 'question'=>"$type $i", 'options'=>['A','B'], 'answer'=>0, 'correct_answers'=>[0], 'status'=>'approved']);
        }
        $url = "/api/courses/{$course->id}/exam";
        $first = $this->actingAs($user)->getJson("$url/questions?type=final")->assertOk()->assertJsonCount(2, 'questions')->json('questions');
        $ids = array_column($first, 'id');
        $this->postJson("$url/submit", ['answers'=>[1,1]])->assertOk();
        $this->getJson("$url/questions?type=final&retake_options=1")->assertOk()->assertJsonPath('sameSetAvailable', true);
        $same = $this->getJson("$url/questions?type=final&retake_mode=same")->assertOk()->json('questions');
        $this->assertSame($ids, array_column($same, 'id'));
        $fresh = $this->getJson("$url/questions?type=final&retake_mode=new")->assertOk()->json('questions');
        $this->assertSame([], array_values(array_intersect($ids, array_column($fresh, 'id'))));
        $this->postJson("$url/submit", ['answers'=>[1,1]])->assertOk();
        $this->getJson("$url/questions?type=final&retake_mode=same")->assertUnprocessable();
        $this->getJson("$url/questions?type=final&retake_options=1")->assertUnprocessable();
        $mid = $this->getJson("$url/questions?type=mid")->assertOk()->assertJsonCount(4, 'questions')->json('questions');
        $this->postJson("$url/submit", ['answers'=>[1,1,1,1]])->assertOk();
        $midSame = $this->getJson("$url/questions?type=mid&retake_mode=same")->assertOk()->json('questions');
        $this->assertSame(array_column($mid, 'id'), array_column($midSame, 'id'));
    }
}
