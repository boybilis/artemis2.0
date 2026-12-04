<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CustomAssessmentType;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CustomAssessmentTypeController extends Controller
{
    public function store(Request $request)
    {
        abort_unless($request->user()->hasAdminAccess(), 403);
        $request->validate(['name' => 'required|string|max:80']);
        $name = preg_replace('/\s+/u', ' ', trim($request->input('name')));
        $request->merge(['name' => $name, 'slug' => Str::slug($name)]);
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'slug' => ['required', 'string', 'max:100', Rule::unique('custom_assessment_types', 'slug'), Rule::notIn(['topic-quiz', 'quiz', 'pre-test', 'post-test', 'practice-test', 'mock-exam', 'final-exam'])],
        ], ['slug.unique' => 'An assessment type with this name already exists.', 'slug.not_in' => 'This name is already used by a built-in assessment type.', 'slug.required' => 'Use a name containing at least one letter or number.']);
        $type = CustomAssessmentType::create($data);
        AuditLog::create(['user_id' => $request->user()->id, 'action' => 'Create Custom Assessment Type', 'description' => 'Created shared assessment type: '.$type->name, 'ip_address' => $request->ip()]);
        return response()->json(['success' => true, 'message' => 'Custom assessment type added.', 'type' => $type->only(['id', 'name'])], 201);
    }
}
