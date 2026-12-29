<?php
namespace Tests\Feature;

use App\Models\{Course,Subject,Topic,Subtopic,QuizQuestion,User};
use App\Services\CourseCloner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CourseCloneTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_clones_content_and_files_with_new_ids_and_name(): void
    {
        Storage::fake('public');
        $admin=User::factory()->create(['role'=>'admin','is_admin'=>true]);
        $course=Course::create(['title'=>'Original','approval_status'=>'approved','is_published'=>true,'description'=>'Original description']);
        $subject=Subject::create(['course_id'=>$course->id,'subject_code'=>'N1','title'=>'Nursing','status'=>'approved']);
        $topic=Topic::create(['course_id'=>$course->id,'subject_id'=>$subject->id,'title'=>'Care','status'=>'approved']);
        Storage::disk('public')->put('documentation/lesson.pdf','document');
        Storage::disk('public')->put('question-images/example.png','image');
        $lesson=Subtopic::create(['topic_id'=>$topic->id,'title'=>'Reading','content_type'=>'subtopic','documentation_path'=>'/storage/documentation/lesson.pdf','status'=>'approved']);
        $assessment=Subtopic::create(['topic_id'=>$topic->id,'title'=>'Post-test','content_type'=>'post_test','maximum_attempts'=>3,'assessment_enabled'=>false,'assessment_pass_message'=>'Passed!','status'=>'approved']);
        $question=QuizQuestion::create(['course_id'=>$course->id,'topic_id'=>$topic->id,'subtopic_id'=>$assessment->id,'question_type'=>'subtopic_assessment','response_type'=>'single','question'=>'Which?','options'=>['A','B'],'answer'=>0,'correct_answers'=>[0],'reference_type'=>'text','reference_text'=>'Case details','image_path'=>'question-images/example.png','status'=>'approved']);
        $url=route('admin.content.courses.clone',$course->id);
        $this->actingAs($admin)->post($url,['title'=>'Cloned Review'])->assertRedirect();
        $copy=Course::where('title','Cloned Review')->firstOrFail();
        $this->assertFalse($copy->is_published);
        $this->assertSame('pending',$copy->approval_status);
        $this->assertSame('approved',$course->refresh()->approval_status);
        $this->assertSame('Original description',$copy->description);
        $newSubject=Subject::where('course_id',$copy->id)->firstOrFail();
        $newTopic=Topic::where('course_id',$copy->id)->firstOrFail();
        $this->assertSame($newSubject->id,$newTopic->subject_id);
        $newLesson=Subtopic::where('topic_id',$newTopic->id)->where('content_type','subtopic')->firstOrFail();
        $this->assertNotSame($lesson->documentation_path,$newLesson->documentation_path);
        Storage::disk('public')->assertExists(substr($newLesson->documentation_path,9));
        $newAssessment=Subtopic::where('topic_id',$newTopic->id)->where('content_type','post_test')->firstOrFail();
        $this->assertFalse($newAssessment->assessment_enabled);
        $this->assertSame(3,(int)$newAssessment->maximum_attempts);
        $newQuestion=QuizQuestion::where('course_id',$copy->id)->firstOrFail();
        $this->assertSame($newAssessment->id,$newQuestion->subtopic_id);
        $this->assertSame($newTopic->id,$newQuestion->topic_id);
        $this->assertSame('Case details',$newQuestion->referenceText());
        $this->assertNotSame($question->image_path,$newQuestion->image_path);
        Storage::disk('public')->assertExists($newQuestion->image_path);
        $newQuestion->update(['question'=>'Changed copy']);
        $this->assertSame('Which?',$question->refresh()->question);
        $this->assertDatabaseCount('quiz_attempts',0);
        $this->assertDatabaseCount('course_enrollments',0);
        $this->assertDatabaseCount('course_batches',0);
        $this->postJson($url,['title'=>'Original'])->assertUnprocessable();
        $this->postJson($url,['title'=>''])->assertUnprocessable();
        $this->actingAs(User::factory()->create())->postJson($url,['title'=>'Unauthorized'])->assertNotFound();
    }

    public function test_missing_attachment_rolls_back_the_copy(): void
    {
        Storage::fake('public');
        $user=User::factory()->create();
        $source=Course::create(['title'=>'Source']);
        $topic=Topic::create(['course_id'=>$source->id,'title'=>'Lesson']);
        Storage::disk('public')->put('docs/one.pdf','source');
        Subtopic::create(['topic_id'=>$topic->id,'title'=>'One','content_type'=>'subtopic','documentation_path'=>'/storage/docs/one.pdf','video_path'=>'missing.mp4']);
        try { app(CourseCloner::class)->clone($source,'Failed Copy',$user->id); $this->fail('Expected missing file failure'); }
        catch (\DomainException $error) { $this->assertStringContainsString('missing',$error->getMessage()); }
        $this->assertDatabaseMissing('courses',['title'=>'Failed Copy']);
        $this->assertSame(['docs/one.pdf'],Storage::disk('public')->allFiles());
    }

    public function test_course_library_ajax_pagination_search_sort_and_clone_response(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin','is_admin'=>true]));
        foreach(range(0,11) as $index) Course::create(['title'=>'Course '.str_pad($index,2,'0',STR_PAD_LEFT),'approval_status'=>'approved']);
        $total=Course::count();
        $url=route('admin.content.index');
        $this->get($url)->assertOk()->assertViewHas('courses',fn($courses)=>$courses->total()===$total && $courses->count()===10)->assertSee('data-ajax-table="course-library-table"',false);
        $this->get($url.'?courses_page=2',['X-Requested-With'=>'XMLHttpRequest'])->assertOk()->assertViewHas('courses',fn($courses)=>$courses->count()===$total-10);
        $this->get($url.'?course_search=Course%2007',['X-Requested-With'=>'XMLHttpRequest'])->assertOk()->assertViewHas('courses',fn($courses)=>$courses->total()===1 && $courses->first()->title==='Course 07');
        $this->get($url.'?course_search=Course&course_sort=title&course_size=25')->assertOk()->assertViewHas('courses',fn($courses)=>$courses->count()===12 && $courses->first()->title==='Course 00');
        $source=Course::where('title','Course 00')->firstOrFail();
        $cloneUrl=route('admin.content.courses.clone',$source->id);
        $this->postJson($cloneUrl,['title'=>'New AJAX Copy'])->assertCreated()->assertJsonPath('success',true)->assertJsonPath('course.title','New AJAX Copy');
        $this->get($url,['X-Requested-With'=>'XMLHttpRequest'])->assertOk()->assertViewHas('courses',fn($courses)=>$courses->first()->title==='New AJAX Copy');
        $this->postJson($cloneUrl,['title'=>''])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->assertDatabaseCount('courses',$total+1);
    }
}
