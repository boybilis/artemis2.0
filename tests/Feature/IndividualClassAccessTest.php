<?php

namespace Tests\Feature;

use App\Models\{Course, CourseBatch, CourseEnrollment, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndividualClassAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_access_uses_each_enrollment_date_and_ignores_batch_dates(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 10)->startOfDay());
        $course = Course::create(['title'=>'Individual Review', 'approval_status'=>'approved', 'is_published'=>true]);
        $batch = CourseBatch::create(['course_id'=>$course->id, 'name'=>'Individual', 'code'=>'INDIVIDUAL', 'class_type'=>'individual', 'access_days'=>60, 'status'=>'open', 'starts_at'=>now()->addMonth(), 'ends_at'=>now()->addMonths(3)]);
        $user = User::factory()->create();
        $first = CourseEnrollment::create(['user_id'=>$user->id, 'batch_id'=>$batch->id, 'status'=>'active', 'enrolled_at'=>now(), 'expires_at'=>now()->addDay()]);
        $this->assertTrue($first->expires_at->equalTo(now()->addDays(60)));
        $second = CourseEnrollment::create(['user_id'=>User::factory()->create()->id, 'batch_id'=>$batch->id, 'status'=>'active', 'enrolled_at'=>now()->addDays(5)]);
        $this->assertTrue($second->expires_at->equalTo(now()->addDays(65)));
        $this->actingAs($user)->getJson('/api/courses/'.$course->id.'/topics?batch_id='.$batch->id)->assertOk();
        $batch->update(['access_days'=>30]);
        $first->update(['status'=>'active']);
        $this->assertTrue($first->refresh()->expires_at->equalTo(now()->addDays(60)));
        $batch->update(['class_type'=>'batch']);
        $this->getJson('/api/courses/'.$course->id.'/topics?batch_id='.$batch->id)->assertForbidden()->assertJsonPath('code', 'class_not_started');
        $this->travelBack();
    }

    public function test_admin_can_create_individual_classes_and_days_are_required(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin', 'is_admin'=>true]));
        $course = Course::create(['title'=>'Review', 'approval_status'=>'approved']);
        $data = ['name'=>'Individual Course', 'class_type'=>'individual', 'access_days'=>45, 'price'=>100, 'status'=>'open', 'course_ids'=>[$course->id], 'starts_at'=>'2027-01-23', 'ends_at'=>'2027-03-01'];
        $this->postJson(route('admin.classes.batches.store'), $data)->assertCreated();
        $batch = CourseBatch::where('name', 'Individual Course')->sole();
        $this->assertSame('individual', $batch->class_type);
        $this->assertSame(45, (int) $batch->access_days);
        $this->assertNull($batch->starts_at);
        $this->assertNull($batch->ends_at);
        unset($data['access_days']);
        $this->postJson(route('admin.classes.batches.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('access_days');
        $data['access_days'] = 0;
        $this->postJson(route('admin.classes.batches.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('access_days');
    }
}
