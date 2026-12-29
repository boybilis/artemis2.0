<?php

namespace App\Http\Controllers;

use App\Models\{Course, CourseBatch, TestBank};

class LearnerPreviewController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()->hasAdminAccess(), 403);
        $courses = Course::with('subjects.topics')->orderBy('title')->get();
        $classes = CourseBatch::with('courses')->orderBy('name')->get();
        $catalog = $courses->flatMap(function ($course) use ($classes) {
            $assigned = $classes->filter(fn ($class) => $class->courses->contains('id', $course->id));
            if ($assigned->isEmpty()) $assigned = collect([null]);
            return $assigned->map(fn ($class) => [
                'id'=>$course->id, 'title'=>$course->title, 'description'=>$course->description,
                'batch_id'=>$class?->id, 'batch_name'=>$class?->name ?? 'Course Preview', 'batch_code'=>$class?->code ?? 'ADMIN PREVIEW',
                'batch_starts_at'=>$class?->starts_at?->toIso8601String(), 'batch_ends_at'=>$class?->ends_at?->toIso8601String(),
                'class_type'=>$class?->class_type ?? 'batch', 'access_days'=>$class?->access_days,
                'batch_schedule_day'=>$class?->schedule_day, 'batch_class_sessions'=>$class?->weeklySessions() ?? [],
                'batch_modality'=>$class?->modality, 'batch_status'=>'open', 'batch_price'=>0,
                'is_enrolled'=>true, 'enrolled_at'=>now()->toIso8601String(), 'course_progress'=>0,
                'subject_count'=>$course->subjects->count(), 'topic_count'=>$course->subjects->sum(fn ($subject) => $subject->topics->count()),
                'completed_topic_count'=>0, 'zoom_sessions'=>[],
            ]);
        })->values();
        $data = [
            'user'=>['id'=>auth()->id(), 'name'=>auth()->user()->name, 'firstName'=>auth()->user()->first_name ?: auth()->user()->name, 'email'=>auth()->user()->email, 'role'=>'learner', 'isCourseUnlocked'=>true, 'isSubscribed'=>true],
            'courses'=>$catalog,
            'subjects'=>$courses->mapWithKeys(fn ($course) => [$course->id => $course->subjects->map(fn ($subject) => [
                'id'=>$subject->id, 'code'=>$subject->subject_code, 'title'=>$subject->title, 'description'=>$subject->description,
                'topicCount'=>$subject->topics->count(),
                'previewUrl'=>route('admin.content.subjects.preview', [$course->id, $subject->id, 'learner_view'=>1], false),
            ])]),
            'testBanks'=>TestBank::with('course')->orderBy('title')->get()->map(fn ($bank) => [
                'id'=>$bank->id, 'title'=>$bank->title, 'code'=>$bank->code, 'description'=>$bank->description,
                'course'=>['id'=>$bank->course_id, 'title'=>$bank->course?->title], 'accessDays'=>$bank->access_days,
                'isSubscribed'=>true, 'price'=>0,
                'previewUrl'=>route('admin.content.test-banks.simulation-preview', [$bank->course_id, $bank->id, 'learner_view'=>1], false),
            ]),
        ];
        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $head = '<head><base href="/"><script id="learner-dashboard-preview-data" type="application/json">'.$json.'</script><script src="/learner-dashboard-preview.js?v=1"></script>';
        $html = str_replace('<head>', $head, file_get_contents(public_path('index.html')));
        return response($html)->header('Cache-Control', 'private, no-store');
    }
}
