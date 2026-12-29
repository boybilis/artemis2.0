<?php

namespace Tests\Feature;

use App\Models\{Course, CourseBatch, CourseEnrollment, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassStartLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_future_class_stays_listed_but_content_is_locked_until_start_date(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 10)->startOfDay());
        $learner = User::factory()->create();
        $course = Course::create(['title'=>'CSE Review', 'approval_status'=>'approved', 'is_published'=>true]);
        $batch = CourseBatch::create(['course_id'=>$course->id, 'name'=>'CSE Batch 3', 'code'=>'START-LOCK', 'status'=>'open', 'starts_at'=>'2027-01-23', 'ends_at'=>'2027-03-04']);
        CourseEnrollment::create(['user_id'=>$learner->id, 'batch_id'=>$batch->id, 'status'=>'active', 'enrolled_at'=>now(), 'expires_at'=>now()->addMonths(3)]);
        $this->actingAs($learner)->getJson('/api/courses')->assertOk()->assertSee('CSE Review');
        $url = '/api/courses/'.$course->id;
        $this->getJson($url.'/topics?batch_id='.$batch->id)->assertForbidden()->assertJsonPath('code', 'class_not_started')->assertJsonPath('starts_at', '2027-01-23')->assertSee('January 23, 2027');
        $this->getJson($url.'/exam/questions?batch_id='.$batch->id)->assertForbidden()->assertJsonPath('code', 'class_not_started');
        $this->getJson($url.'/zoom-sessions?batch_id='.$batch->id)->assertForbidden()->assertJsonPath('code', 'class_not_started');
        $this->travelTo(now()->setDate(2027, 1, 23)->startOfDay());
        $this->getJson($url.'/topics?batch_id='.$batch->id)->assertOk();
        $batch->update(['starts_at'=>null]);
        $this->getJson($url.'/topics?batch_id='.$batch->id)->assertOk();
        $this->travelBack();
    }
}
