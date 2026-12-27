<?php

namespace Tests\Feature;

use App\Models\{Course,CourseBatch,CourseEnrollment,QuizQuestion,QuizAttempt,Subject,Subtopic,Topic,User};
use App\Services\AssessmentSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionReferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_edit_long_text_references_without_changing_legacy_images(): void
    {
        $admin=User::factory()->create(['role'=>'admin','is_admin'=>true]);
        $course=Course::create(['title'=>'Review']);
        $subject=Subject::create(['course_id'=>$course->id,'subject_code'=>'REF','title'=>'Subject','status'=>'approved']);
        $topic=Topic::create(['course_id'=>$course->id,'subject_id'=>$subject->id,'title'=>'Policy','status'=>'approved']);
        $url=route('admin.content.quizzes.store',$course->id);
        $text="Case information\n\n".str_repeat('Long reference information. ',200)."\n<script>Not executable</script>";
        $data=['question_type'=>'quiz','topic_id'=>$topic->id,'response_type'=>'single','question'=>'Which response?','options'=>['A','B'],'answer'=>0,'reference_type'=>'text','reference_text'=>$text,'image_position'=>'after'];
        $this->actingAs($admin)->postJson($url,$data)->assertCreated();
        $question=QuizQuestion::firstOrFail();
        $this->assertSame($text,$question->referenceText());
        $this->assertNull($question->imageUrl());
        $this->assertSame('after',$question->image_position);
        $edit=$url.'/'.$question->id;
        $this->postJson($edit,array_replace($data,['reference_text'=>"Updated\npassage",'image_position'=>'before']))->assertOk();
        $this->assertSame("Updated\npassage",$question->refresh()->referenceText());
        $this->postJson($edit,array_replace($data,['reference_text'=>'']))->assertUnprocessable()->assertJsonValidationErrors('reference_text');
        $this->postJson($edit,array_replace($data,['reference_text'=>str_repeat('x',50001)]))->assertUnprocessable();
        $this->postJson($edit,array_replace($data,['reference_type'=>'invalid']))->assertUnprocessable();
        $this->postJson($edit,array_replace($data,['reference_type'=>'image']))->assertOk();
        $this->assertNull($question->refresh()->referenceText());
        $this->assertNull($question->reference_text);
        $this->assertSame('image',$question->reference_type);
        $legacy=QuizQuestion::create(['course_id'=>$course->id,'topic_id'=>$topic->id,'question_type'=>'quiz','response_type'=>'single','question'=>'Image','options'=>['A','B'],'answer'=>0,'image_path'=>'question-images/legacy.png','image_filename'=>'legacy.png','status'=>'approved']);
        $this->assertNotNull($legacy->refresh()->imageUrl());
        $this->assertNull($legacy->referenceText());
        $maps=[];
        $this->assertNull(app(AssessmentSettings::class)->payload($legacy,AssessmentSettings::BASE,$maps)['referenceText']);
        $this->get(route('admin.content.quizzes',['course'=>$course->id,'subject_id'=>$subject->id]))->assertOk()->assertSee('Question references')->assertSee('Reference placement')->assertSee('name="reference_text"',false);
    }

    public function test_reference_text_is_delivered_and_preserved_in_saved_reviews(): void
    {
        $user=User::factory()->create();
        $course=Course::create(['title'=>'Review','approval_status'=>'approved','is_published'=>true]);
        $batch=CourseBatch::create(['course_id'=>$course->id,'name'=>'Batch','code'=>'REFERENCE','status'=>'open']);
        CourseEnrollment::create(['user_id'=>$user->id,'batch_id'=>$batch->id,'status'=>'active','enrolled_at'=>now(),'expires_at'=>now()->addMonth()]);
        $topic=Topic::create(['course_id'=>$course->id,'title'=>'Policy','status'=>'approved']);
        $item=Subtopic::create(['topic_id'=>$topic->id,'title'=>'Practice','content_type'=>'practice_test','status'=>'approved']);
        $text="Long case study\n\nParagraph two: assessment details.";
        $question=QuizQuestion::create(['course_id'=>$course->id,'topic_id'=>$topic->id,'subtopic_id'=>$item->id,'question_type'=>'subtopic_assessment','response_type'=>'single','question'=>'Which response?','options'=>['A','B'],'answer'=>0,'correct_answers'=>[0],'reference_type'=>'text','reference_text'=>$text,'image_position'=>'after','image_path'=>'retained.png','status'=>'approved']);
        $root="/api/courses/{$course->id}/subtopics/{$item->id}/assessment";
        $this->actingAs($user)->getJson("$root/questions")->assertOk()->assertJsonPath('questions.0.referenceText',$text)->assertJsonPath('questions.0.imagePosition','after')->assertJsonPath('questions.0.imageUrl',null);
        $this->postJson("$root/submit",['answers'=>[0]])->assertOk()->assertJsonPath('questions.0.referenceText',$text);
        $this->assertSame($text,QuizAttempt::first()->review_data[0]['referenceText']);
        $question->update(['reference_text'=>'Changed later']);
        $this->getJson("$root/summary")->assertOk()->assertJsonPath('questions.0.referenceText',$text);
    }
}
