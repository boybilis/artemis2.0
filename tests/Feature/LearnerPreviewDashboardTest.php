<?php

namespace Tests\Feature;

use App\Models\{Course, CourseBatch, Subject, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearnerPreviewDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_browse_unpublished_courses_and_future_classes_without_enrolling(): void
    {
        $admin = User::factory()->create(['role'=>'admin', 'is_admin'=>true]);
        $course = Course::create(['title'=>'Unpublished preview course', 'approval_status'=>'pending', 'is_published'=>false]);
        Subject::create(['course_id'=>$course->id, 'title'=>'Inactive subject', 'subject_code'=>'PREVIEW', 'status'=>'pending', 'is_active'=>false]);
        CourseBatch::create(['course_id'=>$course->id, 'name'=>'Future preview class', 'code'=>'PREVIEW-FUTURE', 'starts_at'=>now()->addYear(), 'status'=>'draft']);
        $this->actingAs($admin)->get(route('admin.learner-view'))->assertOk()->assertSee('Unpublished preview course')->assertSee('Inactive subject')->assertSee('Future preview class')->assertSee('learner-dashboard-preview-data')->assertSee('dashboard-screen')->assertSee('learner-dashboard-preview.js');
        $this->assertDatabaseCount('course_enrollments', 0);
        $this->assertDatabaseCount('quiz_attempts', 0);
        $this->assertSame('admin', $admin->refresh()->role);
        $this->actingAs(User::factory()->create())->get(route('admin.learner-view'))->assertNotFound();
    }
}
