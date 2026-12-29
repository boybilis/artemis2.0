<?php

namespace App\Http\Middleware;

use App\Models\{CourseBatch, Topic, Subtopic};
use Closure;
use Illuminate\Http\Request;

class EnsureClassStarted
{
    public function handle(Request $request, Closure $next)
    {
        $courseId = null;
        if ($request->is('api/courses/*')) $courseId = (int) $request->route('course');
        elseif ($request->is('api/learning/*')) {
            $subtopic = $request->route('subtopic');
            $topic = $request->route('topic');
            $courseId = $subtopic ? ($subtopic instanceof Subtopic ? $subtopic : Subtopic::find($subtopic))?->topic?->course_id
                : ($topic instanceof Topic ? $topic : Topic::find($topic))?->course_id;
        } elseif ($request->is('api/progress*', 'api/quiz/attempt')) {
            $courseId = $request->integer('course_id') ?: Topic::find($request->input('topic_id'))?->course_id;
        }
        if (!$courseId) return $next($request);
        $batch = CourseBatch::forCourse($courseId)
            ->when($request->filled('batch_id'), fn ($query) => $query->whereKey($request->integer('batch_id')))
            ->whereHas('enrollments', fn ($query) => $query->where('user_id', $request->user()->id)
                ->where('status', 'active')->where(fn ($active) => $active->whereNull('expires_at')->orWhere('expires_at', '>', now())))
            ->first();
        if (!$batch && $request->filled('batch_id')) abort(403, 'An active enrollment in this class is required.');
        if ($batch && !$batch->isIndividual() && $batch->ends_at && $batch->ends_at->isPast()) {
            return response()->json(['success'=>false, 'code'=>'class_ended', 'message'=>'This class ended on '.$batch->ends_at->format('F j, Y').'.'], 403)->header('Cache-Control', 'no-store');
        }
        if ($batch && !$batch->isIndividual() && $batch->starts_at && $batch->starts_at->copy()->startOfDay()->isFuture()) {
            return response()->json([
                'success'=>false, 'code'=>'class_not_started',
                'message'=>'Class has not started yet. Please return on '.$batch->starts_at->format('F j, Y').'.',
                'starts_at'=>$batch->starts_at->toDateString(),
            ], 403)->header('Cache-Control', 'no-store');
        }
        return $next($request);
    }
}
