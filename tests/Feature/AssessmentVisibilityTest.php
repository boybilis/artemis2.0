<?php

namespace Tests\Feature;

use App\Models\{Course, CourseBatch, CourseEnrollment, QuizAttempt, QuizQuestion, Subject, Subtopic, Topic, User, UserProgress};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssessmentVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function context(): array
    {
        $admin = User::factory()->create(['role'=>'admin','is_admin'=>true]);
        $user = User::factory()->create();
        $course = Course::create(['title'=>'Review','approval_status'=>'approved','is_published'=>true]);
        $batch = CourseBatch::create(['course_id'=>$course->id,'name'=>'Batch','code'=>'VISIBILITY','status'=>'open']);
        CourseEnrollment::create(['user_id'=>$user->id,'batch_id'=>$batch->id,'status'=>'active','enrolled_at'=>now(),'expires_at'=>now()->addMonth()]);
        $subject = Subject::create(['course_id'=>$course->id,'subject_code'=>'VIS','title'=>'Subject','status'=>'approved']);
        return [$admin,$user,$course,$batch,$subject];
    }

    public function test_disabled_pretest_is_hidden_and_does_not_block_other_assessments(): void
    {
        [$admin,$user,$course,$batch,$subject] = $this->context();
        $preTopic = Topic::create(['course_id'=>$course->id,'subject_id'=>$subject->id,'title'=>'Pre-test','sort_order'=>1,'status'=>'approved']);
        $pre = Subtopic::create(['topic_id'=>$preTopic->id,'content_type'=>'pre_test','title'=>'Pre-test','instructions'=>'Answer','status'=>'approved']);
        $this->assertTrue($pre->refresh()->assessment_enabled);
        $topic = Topic::create(['course_id'=>$course->id,'subject_id'=>$subject->id,'title'=>'Lessons','sort_order'=>2,'status'=>'approved']);
        $post = Subtopic::create(['topic_id'=>$topic->id,'content_type'=>'post_test','title'=>'Post-test','status'=>'approved']);
        foreach ([$pre,$post] as $item) QuizQuestion::create(['course_id'=>$course->id,'topic_id'=>$item->topic_id,'subtopic_id'=>$item->id,'question_type'=>'subtopic_assessment','response_type'=>'single','question'=>'Question','options'=>['A','B'],'answer'=>0,'correct_answers'=>[0],'status'=>'approved']);
        $root = "/api/courses/{$course->id}";
        $this->actingAs($user)->getJson("$root/subtopics/{$post->id}/assessment/questions")->assertForbidden();
        $edit = route('admin.content.subtopics.update', [$course->id,$pre->id]);
        $this->actingAs($admin)->postJson($edit, ['content_type'=>'pre_test','instructions'=>'Answer','assessment_enabled'=>0])->assertOk();
        $this->assertFalse($pre->refresh()->assessment_enabled);
        $topics = $this->actingAs($user)->getJson("$root/topics")->assertOk()->json('topics');
        $this->assertCount(0, collect($topics)->firstWhere('id',$preTopic->id)['subtopics']);
        $this->assertFalse(collect($topics)->firstWhere('id',$preTopic->id)['isPreTestTopic']);
        $this->assertFalse(collect($topics)->firstWhere('id',$topic->id)['isLocked']);
        $this->getJson("$root/subtopics/{$post->id}/assessment/questions")->assertOk();
        $this->getJson("$root/subtopics/{$pre->id}/assessment/questions")->assertNotFound();
        $this->postJson("$root/subtopics/{$pre->id}/assessment/questions", [])->assertNotFound();
        $this->postJson("$root/subtopics/{$pre->id}/assessment/submit", ['answers'=>[0]])->assertNotFound();
        $this->actingAs($admin)->postJson($edit, ['content_type'=>'pre_test','instructions'=>'Answer again'])->assertOk();
        $this->assertFalse($pre->refresh()->assessment_enabled); // Old clients/content edits preserve state.
        $this->postJson($edit, ['content_type'=>'pre_test','instructions'=>'Answer','assessment_enabled'=>1])->assertOk();
        $this->actingAs($user)->getJson("$root/subtopics/{$pre->id}/assessment/questions")->assertOk();
    }

    public function test_toggling_preserves_attempts_and_rebases_progress_without_skipping_lessons(): void
    {
        [$admin,$user,$course,$batch,$subject] = $this->context();
        $topic = Topic::create(['course_id'=>$course->id,'subject_id'=>$subject->id,'title'=>'Policy','status'=>'approved']);
        Subtopic::create(['topic_id'=>$topic->id,'content_type'=>'subtopic','title'=>'First','instructions'=>'Read first','sort_order'=>1,'status'=>'approved']);
        $item = Subtopic::create(['topic_id'=>$topic->id,'content_type'=>'practice_test','title'=>'Practice','instructions'=>'Answer','sort_order'=>2,'status'=>'approved']);
        $last = Subtopic::create(['topic_id'=>$topic->id,'content_type'=>'subtopic','title'=>'Last','instructions'=>'Read last','sort_order'=>3,'status'=>'approved']);
        $attempt = QuizAttempt::create(['user_id'=>$user->id,'course_id'=>$course->id,'batch_id'=>$batch->id,'topic_id'=>$topic->id,'subtopic_id'=>$item->id,'assessment_type'=>'practice_test','score'=>1,'total'=>1,'points_earned'=>1,'points_possible'=>1,'passed'=>true]);
        $progress = UserProgress::create(['user_id'=>$user->id,'course_id'=>$course->id,'topic_id'=>$topic->id,'max_unlocked_index'=>2]);
        $edit = route('admin.content.subtopics.update', [$course->id,$item->id]);
        $this->actingAs($admin)->postJson($edit, ['content_type'=>'practice_test','instructions'=>'Answer','assessment_enabled'=>0])->assertOk();
        $this->assertSame(1,(int)$progress->refresh()->max_unlocked_index);
        $this->assertDatabaseHas('quiz_attempts',['id'=>$attempt->id,'score'=>1]);
        $this->actingAs($user)->postJson('/api/progress/unlock', ['topic_id'=>$topic->id,'subtopic_id'=>$last->id,'item_type'=>'text','batch_id'=>$batch->id])->assertOk()->assertJsonPath('max_unlocked_index',2);
        $this->actingAs($admin)->postJson($edit, ['content_type'=>'practice_test','instructions'=>'Answer','assessment_enabled'=>1])->assertOk();
        $this->assertSame(1,(int)$progress->refresh()->max_unlocked_index);
        $this->assertDatabaseHas('quiz_attempts',['id'=>$attempt->id,'passed'=>true]);
    }
}
