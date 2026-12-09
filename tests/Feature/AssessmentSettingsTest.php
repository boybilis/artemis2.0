<?php

namespace Tests\Feature;

use App\Models\{Course,CourseBatch,CourseEnrollment,QuizQuestion,QuizAttempt,Subtopic,Topic,User};
use App\Services\AssessmentSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssessmentSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_are_snapshots_and_overrides_are_independent(): void
    {
        $admin=User::factory()->create(['role'=>'admin','is_admin'=>true]);
        $course=Course::create(['title'=>'Course']);
        $topic=Topic::create(['course_id'=>$course->id,'title'=>'Policy','status'=>'approved']);
        $old=Subtopic::create(['topic_id'=>$topic->id,'content_type'=>'practice_test','title'=>'Old','status'=>'approved']);
        $service=app(AssessmentSettings::class);
        $this->assertTrue($service->rules($old)['shuffle_questions']);
        $this->actingAs($admin)->post(route('admin.content.assessment-defaults',$course->id),['shuffle_questions'=>0,'show_score'=>0])->assertRedirect();
        $new=Subtopic::create(['topic_id'=>$topic->id,'content_type'=>'practice_test','title'=>'New','status'=>'approved']);
        $this->assertTrue($service->rules($old->refresh())['shuffle_questions']);
        $this->assertFalse($service->rules($new)['shuffle_questions']);
        $this->assertFalse($service->rules($new)['show_score']);
        $rules=['assessment_scope'=>'subtopic','assessment_id'=>$old->id,'passing_percentage'=>75,'question_count'=>2,'maximum_attempts'=>3,'settings_mode'=>'defaults','apply_defaults'=>1];
        $route=route('admin.content.assessments.pass-rule',$course->id);
        $this->post($route,$rules)->assertRedirect();
        $this->assertFalse($service->rules($old->refresh())['show_score']);
        $this->post(route('admin.content.assessment-defaults',$course->id),['show_score'=>1])->assertRedirect();
        $this->post($route,array_replace($rules,['apply_defaults'=>0]))->assertRedirect();
        $this->assertFalse($service->rules($old->refresh())['show_score']);
        $this->post($route,array_replace($rules,['settings_mode'=>'custom','show_score'=>1,'shuffle_answers'=>1]))->assertRedirect();
        $this->assertTrue($service->rules($old->refresh())['show_score']);
        $this->assertTrue($service->rules($old)['shuffle_answers']);
        $this->assertSame(3,(int)$old->maximum_attempts);
        $this->postJson($route,array_replace($rules,['shuffle_questions'=>'invalid']))->assertUnprocessable();
        $this->actingAs(User::factory()->create())->postJson(route('admin.content.assessment-defaults',$course->id),[])->assertNotFound();
    }

    public function test_shuffled_choices_are_graded_in_original_order_and_feedback_is_filtered_on_server(): void
    {
        $user=User::factory()->create();
        $course=Course::create(['title'=>'Course','approval_status'=>'approved','is_published'=>true]);
        $batch=CourseBatch::create(['course_id'=>$course->id,'name'=>'Batch','code'=>'SETTINGS','status'=>'open']);
        CourseEnrollment::create(['user_id'=>$user->id,'batch_id'=>$batch->id,'status'=>'active','enrolled_at'=>now(),'expires_at'=>now()->addMonth()]);
        $topic=Topic::create(['course_id'=>$course->id,'title'=>'Policy','status'=>'approved']);
        $item=Subtopic::create(['topic_id'=>$topic->id,'title'=>'Practice','content_type'=>'practice_test','status'=>'approved','assessment_settings'=>array_replace(AssessmentSettings::BASE,['shuffle_answers'=>true,'shuffle_questions'=>false,'show_score'=>false,'show_correct_answers'=>false,'show_given_answers'=>false,'show_correctness'=>false,'show_rationales'=>false,'allow_backtracking'=>false,'require_answer'=>true])]);
        foreach (['single','sata'] as $type) QuizQuestion::create(['course_id'=>$course->id,'topic_id'=>$topic->id,'subtopic_id'=>$item->id,'question_type'=>'subtopic_assessment','response_type'=>$type,'question'=>$type,'options'=>['Correct A','Correct B','Wrong'],'answer'=>0,'correct_answers'=>$type==='sata'?[0,1]:[0],'maximum_points'=>1,'rationale'=>'Secret explanation','status'=>'approved']);
        $root="/api/courses/{$course->id}/subtopics/{$item->id}/assessment";
        $start=$this->actingAs($user)->getJson("$root/questions")->assertOk()->assertJsonPath('rules.allow_backtracking',false)->assertJsonPath('rules.require_answer',true);
        $questions=$start->json('questions');
        $this->assertSame(collect($questions)->pluck('id')->sort()->values()->all(),array_column($questions,'id'));
        $answers=[];
        foreach ($questions as $question) $answers[]=$question['responseType']==='single'?array_search('Correct A',$question['options']):[array_search('Correct A',$question['options']),array_search('Correct B',$question['options'])];
        $this->postJson("$root/submit",['answers'=>$answers])->assertOk()->assertJsonPath('passed',true)->assertJsonMissingPath('score')->assertJsonMissingPath('total')->assertJsonMissingPath('questions.0.correctAnswer')->assertJsonMissingPath('questions.0.learnerAnswer')->assertJsonMissingPath('questions.0.correct')->assertJsonMissingPath('questions.0.rationale')->assertJsonMissingPath('incorrectQuestions');
        $this->assertSame(2,(int)QuizAttempt::first()->score);
        $this->getJson("$root/summary")->assertOk()->assertJsonMissingPath('questions.0.correctAnswer')->assertJsonMissingPath('score');
    }

    public function test_completion_filters_and_statistics_preserve_recorded_results(): void
    {
        $service=app(AssessmentSettings::class);
        $data=['success'=>true,'passed'=>false,'score'=>1,'total'=>2,'questions'=>[
            ['question'=>'One','correct'=>true,'correctAnswer'=>'A','learnerAnswer'=>'A','rationale'=>'Explanation'],
            ['question'=>'Two','correct'=>false,'correctAnswer'=>'B','learnerAnswer'=>'A','rationale'=>'Explanation'],
        ]];
        $rules=array_replace(AssessmentSettings::BASE,['hide_correct'=>true,'show_statistics'=>true]);
        $result=$service->result($data,$rules);
        $this->assertCount(1,$result['questions']);
        $this->assertSame('Two',$result['questions'][0]['question']);
        $this->assertSame(['questions'=>2,'correct'=>1],$result['statistics']);
        $this->assertSame(1,$result['score']);
        $this->assertCount(2,$data['questions']);
    }

    public function test_behavior_checks_use_active_session_without_exposing_answer_keys(): void
    {
        $user=User::factory()->create();
        $course=Course::create(['title'=>'Course','approval_status'=>'approved','is_published'=>true]);
        $batch=CourseBatch::create(['course_id'=>$course->id,'name'=>'Batch','code'=>'CHECK','status'=>'open']);
        CourseEnrollment::create(['user_id'=>$user->id,'batch_id'=>$batch->id,'status'=>'active','enrolled_at'=>now(),'expires_at'=>now()->addMonth()]);
        $topic=Topic::create(['course_id'=>$course->id,'title'=>'Policy','status'=>'approved']);
        $item=Subtopic::create(['topic_id'=>$topic->id,'title'=>'Practice','content_type'=>'practice_test','status'=>'approved','assessment_settings'=>array_replace(AssessmentSettings::BASE,['shuffle_questions'=>false,'abandon_if_cannot_pass'=>true])]);
        foreach (range(1,2) as $i) QuizQuestion::create(['course_id'=>$course->id,'topic_id'=>$topic->id,'subtopic_id'=>$item->id,'question_type'=>'subtopic_assessment','response_type'=>'single','question'=>"Question $i",'options'=>['Right','Wrong'],'answer'=>0,'correct_answers'=>[0],'maximum_points'=>1,'status'=>'approved']);
        $root="/api/courses/{$course->id}/subtopics/{$item->id}/assessment";
        $this->actingAs($user)->postJson("$root/check",['answers'=>[1]])->assertUnprocessable();
        $this->getJson("$root/questions")->assertOk();
        $this->postJson("$root/check",['answers'=>[1]])->assertOk()->assertJsonMissingPath('currentCorrect')->assertJsonPath('cannotPass',true)->assertJsonMissingPath('correctAnswer');
        $this->postJson("$root/check",['answers'=>[0]])->assertOk()->assertJsonPath('cannotPass',false);
        $this->assertDatabaseCount('quiz_attempts',0);
        $this->postJson("$root/submit",['answers'=>[0,0]])->assertOk()->assertJsonPath('passed',true);
        $this->postJson("$root/check",['answers'=>[0]])->assertUnprocessable();
    }
}
