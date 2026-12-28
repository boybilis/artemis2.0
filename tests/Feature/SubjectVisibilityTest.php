<?php
namespace Tests\Feature;
use App\Models\{Course,CourseBatch,CourseEnrollment,Subject,Topic,Subtopic,QuizQuestion,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubjectVisibilityTest extends TestCase
{
    use RefreshDatabase;
    public function test_visibility_is_independent_of_approval_and_blocks_learner_access(): void
    {
        $admin=User::factory()->create(['role'=>'admin','is_admin'=>true]);
        $learner=User::factory()->create();
        $course=Course::create(['title'=>'Course','approval_status'=>'approved','is_published'=>true]);
        $batch=CourseBatch::create(['course_id'=>$course->id,'name'=>'Batch','code'=>'SUB-ACTIVE','status'=>'open']);
        CourseEnrollment::create(['user_id'=>$learner->id,'batch_id'=>$batch->id,'status'=>'active','enrolled_at'=>now(),'expires_at'=>now()->addMonth()]);
        $subject=Subject::create(['course_id'=>$course->id,'title'=>'Nursing','subject_code'=>'ACT','status'=>'approved']);
        $this->assertTrue($subject->refresh()->is_active);
        $topic=Topic::create(['course_id'=>$course->id,'subject_id'=>$subject->id,'title'=>'Care','status'=>'approved']);
        $item=Subtopic::create(['topic_id'=>$topic->id,'content_type'=>'practice_test','title'=>'Practice','status'=>'approved']);
        QuizQuestion::create(['course_id'=>$course->id,'topic_id'=>$topic->id,'subtopic_id'=>$item->id,'question_type'=>'subtopic_assessment','response_type'=>'single','question'=>'Q','options'=>['A','B'],'answer'=>0,'correct_answers'=>[0],'status'=>'approved']);
        $api="/api/courses/{$course->id}";
        $this->actingAs($learner)->getJson("$api/topics")->assertOk()->assertJsonCount(1,'subjects');
        $url=route('admin.content.subjects.visibility',[$course->id,$subject->id]);
        $this->actingAs($admin)->postJson($url,['is_active'=>false])->assertOk()->assertJsonPath('is_active',false);
        $this->assertSame('approved',$subject->refresh()->status);
        $this->assertSame('approved',$topic->refresh()->status);
        $this->actingAs($learner)->getJson("$api/topics")->assertOk()->assertJsonCount(0,'subjects')->assertJsonCount(0,'topics');
        $this->getJson("$api/subtopics/{$item->id}/assessment/questions")->assertNotFound();
        $this->postJson($url,['is_active'=>true])->assertNotFound();
        $this->actingAs($admin)->postJson($url,['is_active'=>true])->assertOk();
        $this->actingAs($learner)->getJson("$api/topics")->assertOk()->assertJsonCount(1,'subjects');
        $subject->update(['status'=>'pending']);
        $this->getJson("$api/topics")->assertOk()->assertJsonCount(0,'subjects');
        $this->actingAs($admin)->postJson($url,['is_active'=>'invalid'])->assertUnprocessable();
        $this->postJson(route('admin.content.subjects.visibility',[$course->id+100,$subject->id]),['is_active'=>true])->assertNotFound();
        $this->get(route('admin.content.subjects',$course->id))->assertOk()->assertSee('Visibility')->assertSee('data-subject-visibility',false);
    }
}
