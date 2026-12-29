<?php

namespace App\Http\Controllers;

use App\Models\{Course, CourseBatch, TestBank};

class LearnerPreviewController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()->hasAdminAccess(), 403);
        return response()->view('admin.learner-preview', [
            'courses'=>Course::with('subjects')->orderBy('title')->get(),
            'classes'=>CourseBatch::with('courses.subjects')->orderBy('name')->get(),
            'testBanks'=>TestBank::with('course')->orderBy('title')->get(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
