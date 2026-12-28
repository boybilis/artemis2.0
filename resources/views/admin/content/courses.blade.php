@extends('admin.layouts.app')

@section('title', ($classManagement ?? false) ? 'Class Management' : 'Course Management')
@section('kicker', ($classManagement ?? false) ? 'Batch Delivery' : 'Content Management')
@section('toast_notifications', 'true')

@section('content')
@php($isAdmin = Auth::user()->hasAdminAccess())
<style>
    .course-library-search{display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;margin:1rem 0}
    .course-library-search .form-control,.course-library-search .form-select{box-sizing:border-box;min-height:44px;padding:.65rem .85rem;border:1px solid #9aafbf;border-radius:8px;background:var(--surface-solid);color:var(--text);font-family:inherit;font-size:.875rem;line-height:1.5;transition:border-color .15s,box-shadow .15s}
    .course-library-search .form-control{flex:1 1 240px;min-width:0}
    .course-library-search .form-select{appearance:none;min-width:150px;padding-right:2.4rem;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 16 16'%3E%3Cpath fill='none' stroke='%2319344f' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m3 6 5 5 5-5'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right .75rem center;background-size:16px}
    .course-library-search .form-control:focus,.course-library-search .form-select:focus{outline:0;border-color:#07849a;box-shadow:0 0 0 .2rem rgba(7,132,154,.2)}
    .course-library-search .btn-primary{min-height:44px;padding:.65rem 1.2rem;font-size:.875rem}
    @media(max-width:600px){.course-library-search .form-control{flex-basis:100%;width:100%}.course-library-search .form-select{flex:1 1 130px;min-width:0}}
    #cloneCourseModal .admin-modal-title{font-family:'Outfit',sans-serif;font-size:1.25rem;font-weight:600;line-height:1.4}
    #cloneCourseModal .admin-modal-body{font-family:'Plus Jakarta Sans',sans-serif;font-size:.875rem;line-height:1.6}
    #cloneCourseModal .admin-modal-body>.muted{margin:0 0 1.25rem;color:var(--text-muted);font-size:.875rem;line-height:1.65}
    #cloneCourseModal .admin-modal-body>small{display:block;margin-top:.75rem;color:var(--text-muted);font-size:.78rem}
    #cloneCourseModal input{font-family:inherit;font-size:.875rem}
    #cloneCourseModal .admin-modal-header{align-items:flex-start}
    .course-library-toolbar { display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem; }
    .course-card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 1.5rem; display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; }
    .course-info { flex: 1 1 auto; min-width: 0; padding-right: 1rem; }
    .course-info h3 { margin: 0 0 0.5rem 0; }
    .course-info p { color: var(--text-muted); margin: 0; font-size: 0.9rem; }
    .courses-catalog-table { --text:#19344f;--text-muted:#526b7a;--border:#cbd5e1; }
    body .courses-catalog-table thead th,body.light-mode .courses-catalog-table thead th { background:#19344f;color:#fff; }
    .courses-catalog-table tbody tr:nth-child(odd) td { background:#fff;color:#19344f; }
    .courses-catalog-table tbody tr:nth-child(even) td { background:#f1f3f5;color:#19344f; }
    .courses-catalog-table small { display:block;color:var(--text-muted);margin-top:.3rem; }
    .course-table-actions { display:inline-flex;align-items:stretch;gap:.25rem;vertical-align:middle;white-space:nowrap; }
    .course-table-actions form { display:flex;margin:0; }
    .course-table-actions .btn-primary { display:inline-flex;align-items:center;padding:.45rem .75rem;text-decoration:none; }
    .course-table-actions svg { display:block; }
    .course-table-actions .btn-ghost { display:inline-flex;align-items:center;justify-content:center;min-width:42px;min-height:42px;padding:.6rem;border:0;background:transparent;box-shadow:none;border-radius:8px; }
    .course-table-actions .btn-ghost:hover { background:rgba(25,52,79,.07);box-shadow:none; }
    .course-table-actions .btn-ghost:focus-visible { outline:2px solid var(--brand-aqua-strong,#07849a);outline-offset:2px; }
    .course-actions { display:flex; align-items:center; justify-content:flex-end; flex:0 0 auto; flex-wrap:nowrap; gap:.4rem; }
    .course-actions form { display:flex !important; margin:0; flex:0 0 auto; }
    .course-actions .btn-primary,
    .course-actions .btn-ghost { width:auto !important; margin:0 !important; padding:.58rem .78rem; border-radius:8px; font-size:.76rem; line-height:1.15; }
    .enrollment-modal-content{max-width:980px}.enrollment-controls{display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem}.enrollment-student-table tbody tr{cursor:pointer}.enrollment-student-table tbody tr.selected{background:rgba(17,167,192,.12)}.enrollment-modal-pagination{display:flex;align-items:center;justify-content:space-between;gap:1rem;margin-top:1rem}.enrollment-reset-note{margin:0;color:var(--text-muted);font-size:.76rem}@media(max-width:700px){.enrollment-controls{grid-template-columns:1fr}.enrollment-modal-pagination{align-items:stretch;flex-direction:column}.enrollment-modal-pagination>div{display:flex;gap:.5rem}.enrollment-modal-pagination button{flex:1}}
    @media(max-width:900px){.course-info{padding-right:0}.course-actions{justify-content:flex-start;flex-wrap:wrap}.course-actions>*{flex:0 1 auto}.course-actions form{flex:0 1 auto}.course-actions .btn-primary,.course-actions .btn-ghost{width:auto !important}}
</style>

<!-- Removed old tabs -->

<div class="split-grid">
    <section class="panel" @if(!($classManagement ?? false)) data-ajax-table="course-library-table" @endif>
        <div class="toolbar course-library-toolbar">
            <div>
                <p class="panel-label">{{ ($classManagement ?? false) ? 'Classes and batches' : 'Master courses' }}</p>
                <h2 class="panel-title">{{ ($classManagement ?? false) ? 'Class Management' : 'Course Content Library' }}</h2>
            </div>
            @if(!($classManagement ?? false))
                <button class="btn btn-primary" type="button" onclick="openAddCourseModal()">Add Course</button>
            @endif
        </div>

        @if($classManagement ?? false)
        <div id="coursesList">
            @forelse ($courses as $course)
                <div class="course-card">
                    <div class="course-info">
                        <h3>{{ $course->title }}</h3>
                        @if(filled($course->description))<p>{{ $course->description }}</p>@endif
                        <p>
                            <span class="status {{ $course->approval_status === 'approved' ? 'success' : ($course->approval_status === 'rejected' ? 'danger' : 'warning') }}">{{ ucfirst($course->approval_status) }}</span>
                        </p>
                    </div>
                    <div class="course-actions">
                        @if($isAdmin)<button class="btn-primary" type="button" onclick="openAddBatchModal({{ $course->id }})">Create Batch</button>@endif
                        <button class="btn-ghost" type="button" onclick="openBatchListModal({{ $course->id }})">Manage Batches</button>
                    </div>
                </div>
            @empty
                <p>No courses found. Create one to get started.</p>
            @endforelse
        </div>
        @else
        <form method="GET" class="course-library-search" data-course-table-search>
            <input class="form-control" type="search" name="course_search" value="{{ request('course_search') }}" placeholder="Search courses..." aria-label="Search courses" maxlength="255">
            <select class="form-select" name="course_sort" aria-label="Sort courses"><option value="newest">Newest first</option><option value="title" @selected(request('course_sort')==='title')>Course name</option><option value="status" @selected(request('course_sort')==='status')>Status</option></select>
            <select class="form-select" name="course_size" aria-label="Courses per page">@foreach([10,25,50] as $size)<option value="{{ $size }}" @selected((int)request('course_size',10)===$size)>{{ $size }} per page</option>@endforeach</select>
            <button type="submit" class="btn-primary">Search</button>
        </form>
        <div class="table-wrap" id="coursesList">
            <table class="data-table courses-catalog-table" aria-label="Course Content Library">
                <thead><tr><th scope="col">Course</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                @forelse($courses as $course)
                    <tr>
                        <td><strong>{{ $course->title }}</strong><small>{{ $course->description ?: 'No description' }}</small></td>
                        <td><span class="status {{ $course->approval_status === 'approved' ? 'success' : ($course->approval_status === 'rejected' ? 'danger' : 'warning') }}">{{ ucfirst($course->approval_status) }}</span></td>
                        <td><div class="course-table-actions">
                            <a href="{{ route('admin.content.subjects', $course->id) }}" class="btn-primary">Manage Content @include('admin.partials.pending-badge', ['count' => app(\App\Services\PendingContent::class)->matching($course->id)->count()])</a>
                            @if(Auth::user()->hasAdminAccess())<button class="btn-ghost" type="button" title="Clone Course" aria-label="Clone Course" data-clone-url="{{ route('admin.content.courses.clone',$course->id) }}" data-course-title="{{ $course->title }}" onclick="openCloneCourseModal(this)"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg></button>@endif
                            <button class="btn-ghost" type="button" aria-label="Edit course" title="Edit course" onclick='openEditCourseModal(@json($course->id), @json($course->title), @json($course->description), @json($course->approval_status))'><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m16 3 5 5L8 21H3v-5zM13 6l5 5"/></svg></button>
                            @unless(Auth::user()->isAssistantAdmin())
                            <form action="{{ route('admin.content.courses.destroy', $course->id) }}" method="POST" onsubmit="return confirm('Delete this course?');">
                                @csrf @method('DELETE')
                                <button class="btn-ghost" type="submit" style="color:var(--wrong)" aria-label="Delete course" title="Delete course"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V3h8v3m3 0-1 15H6L5 6m5 4v7m4-7v7"/></svg></button>
                            </form>
                            @endunless
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="3" style="text-align:center;padding:2rem">No courses found. Create one to get started.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:1rem">{{ $courses->links() }}</div>
        @endif
    </section>
</div>

<!-- RESET ASSESSMENT CONFIRMATION / RESULT MODAL -->
<div id="resetAssessmentConfirmModal" class="admin-modal" style="z-index:10001">
    <div class="admin-modal-content" style="max-width:460px;text-align:center">
        <div class="admin-modal-header" style="justify-content:center;border-bottom:0;padding-bottom:0">
            <h3 id="reset_confirmation_title" class="admin-modal-title">Confirm Assessment Reset</h3>
        </div>
        <div class="admin-modal-body" style="padding-top:.75rem">
            <p id="reset_confirmation_message" style="margin:0;color:var(--text-muted);line-height:1.65"></p>
        </div>
        <div class="admin-modal-footer" style="border-top:0;justify-content:center">
            <button type="button" id="reset_confirmation_cancel" class="btn-ghost" onclick="closeResetConfirmationModal()">Cancel</button>
            <button type="button" id="reset_confirmation_confirm" class="btn-primary">Reset Exam Take</button>
        </div>
    </div>
</div>

<div id="unenrollStudentModal" class="admin-modal" style="z-index:10001">
    <div class="admin-modal-content" style="max-width:460px;text-align:center">
        <div class="admin-modal-header" style="justify-content:center;border-bottom:0;padding-bottom:0"><h3 id="unenroll_modal_title" class="admin-modal-title">Confirm Unenrollment</h3></div>
        <div class="admin-modal-body" style="padding-top:.75rem"><p id="unenroll_modal_message" style="margin:0;color:var(--text-muted);line-height:1.65"></p></div>
        <div class="admin-modal-footer" style="border-top:0;justify-content:center"><button type="button" id="unenroll_modal_cancel" class="btn-ghost" onclick="closeUnenrollModal()">Cancel</button><button type="button" id="unenroll_modal_confirm" class="btn-primary" style="background:var(--wrong)">Unenroll</button></div>
    </div>
</div>

<div id="courseBatchesModal" class="admin-modal">
    <div class="admin-modal-content" style="max-width:900px">
        <div class="admin-modal-header"><div><h3 id="batch_modal_title" class="admin-modal-title">Batch List</h3><p id="batch_course_title" class="muted" style="margin:.25rem 0 0"></p></div><button type="button" class="admin-modal-close" onclick="closeModal('courseBatchesModal')">&times;</button></div>
        <div class="admin-modal-body">
            <form id="courseBatchForm" class="panel" style="padding:1rem;margin-bottom:1rem;display:none">
                <input type="hidden" id="batch_id">
                <input type="hidden" id="batch_mock_attempts"><input type="hidden" id="batch_mock_passing" value="80"><input type="hidden" id="batch_mock_time_limit">
                <div class="form-grid" style="margin:0">
                    <div class="field"><label>Assigned master course</label><select id="batch_assigned_course" required>@foreach(($masterCourses ?? $courses) as $masterCourse)<option value="{{ $masterCourse->id }}">{{ $masterCourse->title }}</option>@endforeach</select></div>
                    <div class="field"><label>Batch name</label><input id="batch_name" required placeholder="DOH–HAAD Batch 1"></div>
                    <div class="field"><label>Batch code</label><input id="batch_code" required placeholder="HAAD-B1"></div>
                    <div class="field"><label>Starts</label><input id="batch_starts_at" type="datetime-local"></div>
                    <div class="field"><label>Ends</label><input id="batch_ends_at" type="datetime-local"></div>
                    <div class="field"><label>Day</label><select id="batch_schedule_day"><option value="">Select day</option>@foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $day)<option value="{{ $day }}">{{ $day }}</option>@endforeach</select></div>
                    <div class="field"><label>Start time</label><input id="batch_start_time" type="time"></div>
                    <div class="field"><label>End time</label><input id="batch_end_time" type="time"></div>
                    <div class="field"><label>Modality</label><select id="batch_modality"><option value="">Select modality</option><option>Online</option><option>Blended</option><option>Live via Zoom</option></select></div>
                    <div class="field"><label>Price (PHP)</label><input id="batch_price" type="number" min="0" step="0.01" required placeholder="0.00"></div>
                    <div class="field"><label>Display price (USD)</label><input id="batch_usd_price" type="number" min="0" step="0.01" placeholder="Optional"></div>
                    <div class="field"><label>Capacity</label><input id="batch_capacity" type="number" min="1" placeholder="Unlimited"></div>
                    <div class="field"><label>Status</label><select id="batch_status"><option value="open">Open for enrollment</option><option value="draft">Draft</option><option value="closed">Closed</option><option value="completed">Completed</option></select></div>
                    <div class="field full"><label>Description</label><textarea id="batch_description" rows="2"></textarea></div>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:.5rem;margin-top:1rem"><button type="button" class="btn-ghost" onclick="resetBatchForm()">Clear</button><button type="submit" class="btn-primary">Save Batch</button></div>
            </form>
            <div id="courseBatchListPanel" class="table-wrap"><table class="data-table"><thead><tr><th>Batch</th><th>Schedule</th><th>Students</th><th>Status</th><th>Action</th></tr></thead><tbody id="course_batches_body"></tbody></table></div>
        </div>
    </div>
</div>

<div id="batchZoomSessionsModal" class="admin-modal">
    <div class="admin-modal-content" style="max-width:920px">
        <div class="admin-modal-header"><div><h3 class="admin-modal-title">Batch Zoom Calendar</h3><p id="zoom_batch_title" class="muted" style="margin:.25rem 0 0"></p></div><button type="button" class="admin-modal-close" onclick="closeModal('batchZoomSessionsModal')">&times;</button></div>
        <div class="admin-modal-body">
            <form id="batchZoomSessionForm" class="panel" style="padding:1rem;margin-bottom:1rem">
                <input type="hidden" id="zoom_session_id">
                <div class="form-grid" style="margin:0">
                    <div class="field"><label>Session title</label><input id="zoom_session_title" required placeholder="Cardiovascular Disorders Live Review"></div>
                    <div class="field"><label>Zoom meeting link</label><input id="zoom_session_url" type="url" required placeholder="https://zoom.us/j/..."></div>
                    <div class="field"><label>Starts</label><input id="zoom_session_starts_at" type="datetime-local" required></div>
                    <div class="field"><label>Ends</label><input id="zoom_session_ends_at" type="datetime-local"></div>
                    <div class="field"><label>Status</label><select id="zoom_session_status"><option value="scheduled">Scheduled</option><option value="cancelled">Cancelled</option></select></div>
                    <div class="field full"><label>Description</label><textarea id="zoom_session_description" rows="2" placeholder="What will be covered during this live session"></textarea></div>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:.5rem;margin-top:1rem"><button type="button" class="btn-ghost" onclick="resetZoomSessionForm()">Clear</button><button type="submit" class="btn-primary">Save Zoom Session</button></div>
            </form>
            <div class="table-wrap"><table class="data-table"><thead><tr><th>Session</th><th>Date and time</th><th>Status</th><th>Action</th></tr></thead><tbody id="batch_zoom_sessions_body"></tbody></table></div>
        </div>
    </div>
</div>

<div id="deleteZoomSessionModal" class="admin-modal" style="z-index:10030">
    <div class="admin-modal-content" style="max-width:430px;text-align:center">
        <div class="admin-modal-header" style="justify-content:center;border-bottom:0"><h3 class="admin-modal-title">Delete Zoom Session?</h3></div>
        <div class="admin-modal-body"><p style="margin:0;color:var(--text-muted)">This removes the scheduled session from this batch’s learner calendar.</p></div>
        <div class="admin-modal-footer" style="justify-content:center;border-top:0"><button type="button" class="btn-ghost" onclick="closeModal('deleteZoomSessionModal')">Cancel</button><button type="button" id="confirm_delete_zoom_session" class="btn-primary" style="background:var(--wrong)">Delete Session</button></div>
    </div>
</div>

<!-- COURSE MOCK EXAM RANKING MODAL -->
<div id="courseRankingModal" class="admin-modal">
    <div class="admin-modal-content" style="max-width:760px">
        <div class="admin-modal-header">
            <div><h3 class="admin-modal-title">Mock Exam Ranking</h3><p id="ranking_course_title" class="muted" style="margin:.25rem 0 0">Top 20 learners by best score</p></div>
            <button type="button" class="admin-modal-close" onclick="closeModal('courseRankingModal')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <div class="table-wrap" style="margin-top:0">
                <table class="data-table" style="min-width:560px">
                    <thead><tr><th style="width:70px">Rank</th><th>Learner</th><th>Top Score</th><th>Result</th></tr></thead>
                    <tbody id="course_ranking_body"><tr><td colspan="4" class="muted">Loading rankings…</td></tr></tbody>
                </table>
            </div>
        </div>
        <div class="admin-modal-footer"><button type="button" class="btn-ghost" onclick="closeModal('courseRankingModal')">Close</button></div>
    </div>
</div>

<!-- ENROLLED STUDENTS / ASSESSMENT RESET MODAL -->
<div id="enrolledStudentsModal" class="admin-modal">
    <div class="admin-modal-content enrollment-modal-content">
        <div class="admin-modal-header">
            <div><h3 class="admin-modal-title">Enrolled Students</h3><p id="enrollment_course_title" class="muted" style="margin:.25rem 0 0"></p></div>
            <button type="button" class="admin-modal-close" onclick="closeModal('enrolledStudentsModal')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <div class="enrollment-controls">
                <div class="field"><label>Subject</label><select id="enrollment_subject_filter" onchange="filterEnrollmentAssessments()"><option value="">All Subjects / Course-wide</option></select></div>
                <div class="field"><label>Assessment to reset</label><select id="enrollment_assessment"><option value="">Select an assessment</option></select></div>
            </div>
            <div class="table-wrap">
                <table class="data-table enrollment-student-table">
                    <thead><tr><th style="width:45px">Select</th><th>Student</th><th>Email</th><th>Batch</th><th>Date Enrolled</th><th>Status</th></tr></thead>
                    <tbody id="enrollment_students_body"><tr><td colspan="6" class="muted">Loading enrolled students…</td></tr></tbody>
                </table>
            </div>
            <div class="enrollment-modal-pagination"><span id="enrollment_page_info" class="muted"></span><div><button type="button" id="enrollment_prev" class="btn-ghost">Previous</button><button type="button" id="enrollment_next" class="btn-ghost">Next</button></div></div>
        </div>
        <div class="admin-modal-footer">
            <p class="enrollment-reset-note">Resetting removes only the selected learner's saved attempts for this assessment.</p>
            <button type="button" id="reset_assessment_take" class="btn-primary" disabled>Reset Exam Take</button>
        </div>
    </div>
</div>

<!-- ADD COURSE MODAL -->
<div id="addCourseModal" class="admin-modal">
    <form action="{{ route('admin.content.courses.store') }}" method="POST" class="admin-modal-content">
        @csrf
        <div class="admin-modal-header">
            <h3 class="admin-modal-title">Add New Course</h3>
            <button type="button" class="admin-modal-close" onclick="closeModal('addCourseModal')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <div class="field">
                <label>Course Title</label>
                <input type="text" name="title" required style="width:100%; padding: 0.8rem; border-radius: 8px; background: rgba(255,255,255,0.02); border: 1.5px solid var(--border); color: var(--text);">
            </div>
            <div class="field" style="margin-top: 1rem;">
                <label>Description</label>
                <textarea name="description" style="width:100%; padding: 0.8rem; border-radius: 8px; background: rgba(255,255,255,0.02); border: 1.5px solid var(--border); color: var(--text);"></textarea>
            </div>
            @if($isAdmin)
            @else
                <p class="muted" style="margin-top:1rem">An administrator will approve this master course. Pricing, schedules, and enrollment are configured in batches.</p>
            @endif
        </div>
        <div class="admin-modal-footer">
            <button type="button" class="btn-ghost" onclick="closeModal('addCourseModal')">Cancel</button>
            <button type="submit" class="btn-primary">Create Course</button>
        </div>
    </form>
</div>

<!-- EDIT COURSE MODAL -->
<div id="editCourseModal" class="admin-modal">
    <form id="editCourseForm" method="POST" class="admin-modal-content">
        @csrf
        <div class="admin-modal-header">
            <h3 class="admin-modal-title">Edit Course</h3>
            <button type="button" class="admin-modal-close" onclick="closeModal('editCourseModal')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <div class="field">
                <label>Course Title</label>
                <input type="text" id="edit_course_title" name="title" required style="width:100%; padding: 0.8rem; border-radius: 8px; background: rgba(255,255,255,0.02); border: 1.5px solid var(--border); color: var(--text);">
            </div>
            <div class="field" style="margin-top: 1rem;">
                <label>Description</label>
                <textarea id="edit_course_description" name="description" style="width:100%; padding: 0.8rem; border-radius: 8px; background: rgba(255,255,255,0.02); border: 1.5px solid var(--border); color: var(--text);"></textarea>
            </div>
            @if($isAdmin)
                <div class="field" style="margin-top: 1rem;"><label>Approval</label><select id="edit_course_approval_status" name="approval_status" required><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Rejected</option></select></div>
            @else
                <p class="muted" style="margin-top:1rem">Course approval is controlled by administrators. Pricing and availability belong to batches.</p>
            @endif
        </div>
        <div class="admin-modal-footer">
            <button type="button" class="btn-ghost" onclick="closeModal('editCourseModal')">Cancel</button>
            <button type="submit" class="btn-primary">Save</button>
        </div>
    </form>
</div>

<div id="cloneCourseModal" class="admin-modal" role="dialog" aria-modal="true" aria-labelledby="cloneCourseTitle">
    <form id="cloneCourseForm" method="POST" class="admin-modal-content" style="max-width:600px">
        @csrf
        <div class="admin-modal-header"><div><p class="panel-label" style="margin:0 0 .25rem">Course Management</p><h3 id="cloneCourseTitle" class="admin-modal-title">Clone Course</h3></div><button type="button" class="admin-modal-close" onclick="closeModal('cloneCourseModal')" aria-label="Close clone course">&times;</button></div>
        <div class="admin-modal-body"><div id="cloneCourseErrors" role="alert" hidden style="color:var(--wrong);margin-bottom:1rem;white-space:pre-wrap"></div><p class="muted">Copy subjects, sections, lessons, assessment questions, references, and assessment settings. Uploaded lesson files and question images receive separate copies; external links are retained. Batches, enrollments, attempts, results, and certificates are not copied.</p><div class="field"><label for="clone_course_title">New course name</label><input id="clone_course_title" name="title" maxlength="255" required></div><small>The cloned course starts unpublished.</small></div>
        <div class="admin-modal-footer"><button type="button" class="btn-ghost" onclick="closeModal('cloneCourseModal')">Cancel</button><button type="submit" class="btn-primary">Clone Course</button></div>
    </form>
</div>
<script>
    document.addEventListener('submit',event=>{
        if (!event.target.matches('[data-course-table-search]')) return;
        event.preventDefault();
        const url=new URL(window.location.href);
        ['course_search','course_sort','course_size','courses_page'].forEach(key=>url.searchParams.delete(key));
        for (const [key,value] of new FormData(event.target)) if (value) url.searchParams.set(key,value);
        window.loadAdminTable('course-library-table',url.toString());
    });
    document.addEventListener('change',event=>{
        if (event.target.matches('[data-course-table-search] select')) event.target.closest('form').requestSubmit();
    });
    document.getElementById('cloneCourseForm').addEventListener('submit',async event=>{
        event.preventDefault();
        const form=event.currentTarget,button=form.querySelector('button[type=submit]'),errors=document.getElementById('cloneCourseErrors');
        if (button.disabled) return;
        button.disabled=true;button.textContent='Cloning course…';errors.hidden=true;
        let created=false;
        try {
            const response=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});
            const data=await response.json();
            if (!response.ok || !data.success) throw new Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Unable to clone the course.');
            created=true;closeModal('cloneCourseModal');
            const url=new URL(window.location.href);
            ['course_search','courses_page','course_sort'].forEach(key=>url.searchParams.delete(key));
            await window.loadAdminTable('course-library-table',url.toString());
            showAdminToast(data.message,'success');
        } catch(error) {
            if (created) showAdminToast('Course was cloned. Reload the course list to see it.','info');
            else {errors.textContent=error.message;errors.hidden=false;}
        } finally {button.disabled=false;button.textContent='Clone Course';}
    });
    function openCloneCourseModal(button) {
        document.getElementById('cloneCourseErrors').hidden=true;
        const form=document.getElementById('cloneCourseForm');
        form.action=button.dataset.cloneUrl;
        document.getElementById('clone_course_title').value=button.dataset.courseTitle+' (Copy)';
        openModal('cloneCourseModal');
        document.getElementById('clone_course_title').focus();
    }
    function openModal(id) { document.getElementById(id).classList.add('open'); }
    function closeModal(id) { document.getElementById(id).classList.remove('open'); }
    
    function openAddCourseModal() { openModal('addCourseModal'); }

    let enrollmentCourseId = null;
    let enrollmentPage = 1;
    let enrollmentSelectedUserId = null;
    let enrollmentAssessments = [];
    let pendingAssessmentReset = null;
    let resetConfirmationCompleted = false;
    let pendingUnenrollment = null;
    let unenrollmentCompleted = false;
    let batchCourseId = null;
    let loadedCourseBatches = [];
    let zoomBatchId = null;
    let loadedZoomSessions = [];
    let pendingZoomSessionDeleteId = null;

    function showBatchModalSection(mode) {
        const showingForm = mode === 'add' || mode === 'edit';
        document.getElementById('courseBatchForm').style.display = showingForm ? 'block' : 'none';
        document.getElementById('courseBatchListPanel').style.display = showingForm ? 'none' : 'block';
        document.getElementById('batch_modal_title').textContent = mode === 'edit' ? 'Edit Batch' : (mode === 'add' ? 'Add Batch' : 'Batch List');
    }

    function resetBatchForm() {
        ['batch_id','batch_name','batch_code','batch_starts_at','batch_ends_at','batch_schedule_day','batch_start_time','batch_end_time','batch_modality','batch_price','batch_usd_price','batch_capacity','batch_mock_time_limit','batch_description'].forEach(id => document.getElementById(id).value = '');
        document.getElementById('batch_mock_attempts').value='2'; document.getElementById('batch_mock_passing').value='80';
        document.getElementById('batch_status').value = 'open';
    }
    function openAddBatchModal(courseId) { batchCourseId=courseId;resetBatchForm();document.getElementById('batch_assigned_course').value=String(courseId);document.getElementById('batch_course_title').textContent=document.querySelector(`button[onclick="openAddBatchModal(${courseId})"]`)?.closest('.course-card')?.querySelector('h3')?.textContent||'';showBatchModalSection('add');openModal('courseBatchesModal'); }
    async function openBatchListModal(courseId) { batchCourseId=courseId;resetBatchForm();showBatchModalSection('list');openModal('courseBatchesModal');await loadCourseBatches(); }
    function editCourseBatch(batchId) { const batch=loadedCourseBatches.find(item=>item.id===Number(batchId));if(!batch)return;document.getElementById('batch_assigned_course').value=String(batch.courseId||batchCourseId);document.getElementById('batch_id').value=batch.id;document.getElementById('batch_name').value=batch.name;document.getElementById('batch_code').value=batch.code;document.getElementById('batch_starts_at').value=batch.startsAt||'';document.getElementById('batch_ends_at').value=batch.endsAt||'';document.getElementById('batch_schedule_day').value=batch.scheduleDay||'';document.getElementById('batch_start_time').value=(batch.startTime||'').slice(0,5);document.getElementById('batch_end_time').value=(batch.endTime||'').slice(0,5);document.getElementById('batch_modality').value=batch.modality||'';document.getElementById('batch_price').value=batch.price||0;document.getElementById('batch_usd_price').value=batch.usdPrice||'';document.getElementById('batch_capacity').value=batch.capacity||'';document.getElementById('batch_mock_attempts').value=batch.mockMaximumAttempts||'';document.getElementById('batch_mock_passing').value=batch.mockPassingPercentage||80;document.getElementById('batch_mock_time_limit').value=batch.mockTimeLimitMinutes||'';document.getElementById('batch_status').value=batch.status;document.getElementById('batch_description').value=batch.description||'';showBatchModalSection('edit'); }
    async function loadCourseBatches() {
        showBatchModalSection('list');
        const body=document.getElementById('course_batches_body'); body.innerHTML='<tr><td colspan="5" class="muted">Loading batches…</td></tr>';
        const response=await fetch(`/admin/content/courses/${batchCourseId}/batches`,{headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'}); const data=await response.json();
        if(!response.ok||!data.success){body.innerHTML=`<tr><td colspan="5">${escapeEnrollmentText(data.message||'Unable to load batches.')}</td></tr>`;return;}
        loadedCourseBatches=data.batches||[];document.getElementById('batch_course_title').textContent=data.course.title;
        body.innerHTML=loadedCourseBatches.length?loadedCourseBatches.map(batch=>`<tr><td><strong>${escapeEnrollmentText(batch.name)}</strong><br><small>${escapeEnrollmentText(batch.code)} · ₱${Number(batch.price||0).toLocaleString(undefined,{minimumFractionDigits:2})}</small></td><td>${batch.startsAt?new Date(batch.startsAt).toLocaleString():'Open schedule'}${batch.endsAt?`<br><small>until ${new Date(batch.endsAt).toLocaleString()}</small>`:''}${batch.scheduleDay?`<br><small>${escapeEnrollmentText(batch.scheduleDay)}, ${escapeEnrollmentText(batch.startTime||'')}–${escapeEnrollmentText(batch.endTime||'')} · ${escapeEnrollmentText(batch.modality||'')}</small>`:''}</td><td>${batch.enrolledCount}${batch.capacity?` / ${batch.capacity}`:''}</td><td><span class="status ${batch.status==='open'?'success':'warning'}">${escapeEnrollmentText(batch.status)}</span></td><td><div style="display:flex;gap:.35rem;flex-wrap:wrap"><button type="button" class="btn-ghost" onclick="openBatchZoomSessions(${batchCourseId},${batch.id})">Zoom Calendar</button><button type="button" class="btn-ghost" onclick="openEnrolledStudentsModal(${batchCourseId},${batch.id})">Students</button><button type="button" class="btn-ghost" onclick="openCourseRankingModal(${batchCourseId},${batch.id})">Ranking</button><button type="button" class="btn-ghost edit-batch-btn" data-id="${batch.id}">Edit</button></div></td></tr>`).join(''):'<tr><td colspan="5" class="muted">No batches yet. Add the first batch above.</td></tr>';
        body.querySelectorAll('.edit-batch-btn').forEach(button=>button.onclick=()=>editCourseBatch(button.dataset.id));
    }
    document.getElementById('courseBatchForm').addEventListener('submit',async event=>{event.preventDefault();const id=document.getElementById('batch_id').value;const payload={course_id:Number(document.getElementById('batch_assigned_course').value),name:document.getElementById('batch_name').value,code:document.getElementById('batch_code').value,starts_at:document.getElementById('batch_starts_at').value||null,ends_at:document.getElementById('batch_ends_at').value||null,schedule_day:document.getElementById('batch_schedule_day').value||null,start_time:document.getElementById('batch_start_time').value||null,end_time:document.getElementById('batch_end_time').value||null,modality:document.getElementById('batch_modality').value||null,price:document.getElementById('batch_price').value,usd_price:document.getElementById('batch_usd_price').value||null,capacity:document.getElementById('batch_capacity').value||null,mock_exam_maximum_attempts:document.getElementById('batch_mock_attempts').value||null,mock_exam_passing_percentage:document.getElementById('batch_mock_passing').value,mock_exam_time_limit_minutes:document.getElementById('batch_mock_time_limit').value||null,status:document.getElementById('batch_status').value,description:document.getElementById('batch_description').value};const response=await fetch(`/admin/content/courses/${batchCourseId}/batches${id?`/${id}`:''}`,{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':@json(csrf_token()),'X-Requested-With':'XMLHttpRequest'},credentials:'same-origin',body:JSON.stringify(payload)});const data=await response.json();if(!response.ok||!data.success)return showAdminAlert(Object.values(data.errors||{}).flat().join(' ')||data.message||'Unable to save batch.');resetBatchForm();await loadCourseBatches();});

    function resetZoomSessionForm(){['zoom_session_id','zoom_session_title','zoom_session_url','zoom_session_starts_at','zoom_session_ends_at','zoom_session_description'].forEach(id=>document.getElementById(id).value='');document.getElementById('zoom_session_status').value='scheduled';}
    async function openBatchZoomSessions(courseId,batchId){batchCourseId=courseId;zoomBatchId=batchId;resetZoomSessionForm();closeModal('courseBatchesModal');openModal('batchZoomSessionsModal');await loadBatchZoomSessions();}
    function editZoomSession(id){const session=loadedZoomSessions.find(item=>item.id===Number(id));if(!session)return;document.getElementById('zoom_session_id').value=session.id;document.getElementById('zoom_session_title').value=session.title||'';document.getElementById('zoom_session_url').value=session.zoomUrl||'';document.getElementById('zoom_session_starts_at').value=(session.startsAt||'').slice(0,16);document.getElementById('zoom_session_ends_at').value=(session.endsAt||'').slice(0,16);document.getElementById('zoom_session_description').value=session.description||'';document.getElementById('zoom_session_status').value=session.status||'scheduled';}
    async function loadBatchZoomSessions(){const body=document.getElementById('batch_zoom_sessions_body');body.innerHTML='<tr><td colspan="4" class="muted">Loading Zoom calendar…</td></tr>';const response=await fetch(`/admin/content/courses/${batchCourseId}/batches/${zoomBatchId}/zoom-sessions`,{headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});const data=await response.json();if(!response.ok||!data.success){body.innerHTML=`<tr><td colspan="4">${escapeEnrollmentText(data.message||'Unable to load Zoom calendar.')}</td></tr>`;return;}loadedZoomSessions=data.sessions||[];document.getElementById('zoom_batch_title').textContent=`${data.batch.name} · ${data.batch.code}`;body.innerHTML=loadedZoomSessions.length?loadedZoomSessions.map(item=>`<tr><td><strong>${escapeEnrollmentText(item.title)}</strong><br><small>${escapeEnrollmentText(item.description||'')}</small></td><td>${new Date(item.startsAt).toLocaleString()}${item.endsAt?`<br><small>until ${new Date(item.endsAt).toLocaleString()}</small>`:''}</td><td><span class="status ${item.status==='scheduled'?'success':'warning'}">${escapeEnrollmentText(item.status)}</span></td><td><div style="display:flex;gap:.35rem"><button type="button" class="btn-ghost" onclick="editZoomSession(${item.id})">Edit</button><button type="button" class="btn-ghost" style="color:var(--wrong)" onclick="requestDeleteZoomSession(${item.id})">Delete</button></div></td></tr>`).join(''):'<tr><td colspan="4" class="muted">No Zoom sessions scheduled for this batch.</td></tr>';}
    document.getElementById('batchZoomSessionForm').addEventListener('submit',async event=>{event.preventDefault();const id=document.getElementById('zoom_session_id').value;const payload={title:document.getElementById('zoom_session_title').value,zoom_url:document.getElementById('zoom_session_url').value,starts_at:document.getElementById('zoom_session_starts_at').value,ends_at:document.getElementById('zoom_session_ends_at').value||null,description:document.getElementById('zoom_session_description').value||null,status:document.getElementById('zoom_session_status').value};const response=await fetch(`/admin/content/courses/${batchCourseId}/batches/${zoomBatchId}/zoom-sessions${id?`/${id}`:''}`,{method:id?'PUT':'POST',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':@json(csrf_token()),'X-Requested-With':'XMLHttpRequest'},credentials:'same-origin',body:JSON.stringify(payload)});const data=await response.json();if(!response.ok||!data.success)return showAdminAlert(Object.values(data.errors||{}).flat().join(' ')||data.message||'Unable to save Zoom session.');resetZoomSessionForm();await loadBatchZoomSessions();});
    async function deleteZoomSession(id){const response=await fetch(`/admin/content/courses/${batchCourseId}/batches/${zoomBatchId}/zoom-sessions/${id}`,{method:'DELETE',headers:{'Accept':'application/json','X-CSRF-TOKEN':@json(csrf_token()),'X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});const data=await response.json();if(!response.ok||!data.success)return showAdminAlert(data.message||'Unable to delete Zoom session.');await loadBatchZoomSessions();}
    function requestDeleteZoomSession(id){pendingZoomSessionDeleteId=id;openModal('deleteZoomSessionModal');}
    document.getElementById('confirm_delete_zoom_session').addEventListener('click',async()=>{if(!pendingZoomSessionDeleteId)return;const id=pendingZoomSessionDeleteId;pendingZoomSessionDeleteId=null;closeModal('deleteZoomSessionModal');await deleteZoomSession(id);});

    async function openCourseRankingModal(courseId, batchId) {
        const body = document.getElementById('course_ranking_body');
        const title = document.getElementById('ranking_course_title');
        body.innerHTML = '<tr><td colspan="4" class="muted">Loading rankings…</td></tr>';
        title.textContent = 'Top 20 learners by best mock exam score';
        closeModal('courseBatchesModal'); openModal('courseRankingModal');
        try {
            const response = await fetch(`/admin/content/courses/${courseId}/rankings?batch_id=${batchId}`, {headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Unable to load rankings.');
            title.textContent = `${data.batch.name} · ${data.course.title} · Top 20 by best mock exam score`;
            body.innerHTML = data.rankings.length ? data.rankings.map(item => `<tr>
                <td><strong>#${item.rank}</strong></td>
                <td><strong>${escapeEnrollmentText(item.name)}</strong></td>
                <td><strong>${Number(item.percentage).toFixed(2)}%</strong><div class="muted" style="font-size:.72rem">${Number(item.score).toLocaleString()} / ${Number(item.total).toLocaleString()}</div></td>
                <td><span class="status ${item.passed ? 'success' : 'danger'}">${item.passed ? 'Passed' : 'Not Passed'}</span></td>
            </tr>`).join('') : '<tr><td colspan="4" class="muted">No enrolled learner has completed the mock exam yet.</td></tr>';
        } catch (error) {
            body.innerHTML = `<tr><td colspan="4" style="color:var(--wrong)">${escapeEnrollmentText(error.message)}</td></tr>`;
        }
    }

    let enrollmentBatchId = null;
    async function openEnrolledStudentsModal(courseId, batchId) {
        enrollmentCourseId = courseId;
        enrollmentBatchId = batchId;
        enrollmentPage = 1;
        enrollmentSelectedUserId = null;
        document.getElementById('reset_assessment_take').disabled = true;
        closeModal('courseBatchesModal'); openModal('enrolledStudentsModal');
        await loadCourseEnrollments();
    }

    async function loadCourseEnrollments() {
        const body = document.getElementById('enrollment_students_body');
        body.innerHTML = '<tr><td colspan="6" class="muted">Loading enrolled students…</td></tr>';
        const response = await fetch(`/admin/content/courses/${enrollmentCourseId}/enrollments?page=${enrollmentPage}&batch_id=${enrollmentBatchId}`, {headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});
        const data = await response.json();
        if (!response.ok || !data.success) { body.innerHTML = `<tr><td colspan="6" class="muted">${data.message || 'Unable to load enrolled students.'}</td></tr>`; return; }
        document.getElementById('enrollment_course_title').textContent = `${data.batch.name} · ${data.course.title}`;
        enrollmentAssessments = data.assessments || [];
        const subjectSelect = document.getElementById('enrollment_subject_filter');
        subjectSelect.innerHTML = '<option value="">All Subjects / Course-wide</option>' + (data.subjects || []).map(subject => `<option value="${subject.id}">${escapeEnrollmentText(subject.subject_code)} — ${escapeEnrollmentText(subject.title)}</option>`).join('');
        filterEnrollmentAssessments();
        const batches = data.batches || [];
        body.innerHTML = data.students.length ? data.students.map(student => `<tr data-user-id="${student.id}"><td><input type="radio" name="enrollment_student" value="${student.id}"></td><td><strong>${escapeEnrollmentText(student.name)}</strong></td><td>${escapeEnrollmentText(student.email)}</td><td><select class="student-batch-select" data-user-id="${student.id}" aria-label="Batch for ${escapeEnrollmentText(student.name)}"><option value="">Unassigned</option>${batches.map(batch => `<option value="${batch.id}" ${Number(student.batchId) === Number(batch.id) ? 'selected' : ''}>${escapeEnrollmentText(batch.code)} — ${escapeEnrollmentText(batch.name)}</option>`).join('')}</select></td><td>${escapeEnrollmentText(student.enrolledAt || '—')}</td><td><span class="status ${student.status === 'active' ? 'success' : 'warning'}">${escapeEnrollmentText(student.status)}</span>${data.canUnenroll ? `<button type="button" class="status danger unenroll-student-btn" data-user-id="${student.id}" data-student-name="${escapeEnrollmentText(student.name)}" style="display:block;margin-top:.4rem;border:1px solid rgba(239,68,68,.35);cursor:pointer">Unenroll</button>` : ''}</td></tr>`).join('') : '<tr><td colspan="6" class="muted">No students are enrolled in this batch.</td></tr>';
        body.querySelectorAll('tr[data-user-id]').forEach(row => row.addEventListener('click', event => {
            enrollmentSelectedUserId = Number(row.dataset.userId);
            body.querySelectorAll('tr').forEach(item => item.classList.remove('selected'));
            row.classList.add('selected');
            row.querySelector('input').checked = true;
            syncResetAssessmentButton();
        }));
        body.querySelectorAll('.unenroll-student-btn').forEach(button => button.addEventListener('click', event => {
            event.stopPropagation();
            pendingUnenrollment = {userId:Number(button.dataset.userId),studentName:button.dataset.studentName};
            unenrollmentCompleted = false;
            document.getElementById('unenroll_modal_title').textContent = 'Confirm Unenrollment';
            document.getElementById('unenroll_modal_message').textContent = `Remove ${button.dataset.studentName} from ${data.course.title}? The learner will lose access to this course, but historical learning and assessment records will be preserved.`;
            document.getElementById('unenroll_modal_cancel').style.display = '';
            const confirmButton = document.getElementById('unenroll_modal_confirm');
            confirmButton.textContent = 'Unenroll'; confirmButton.disabled = false;
            openModal('unenrollStudentModal');
        }));
        body.querySelectorAll('.student-batch-select').forEach(select => {
            select.addEventListener('click', event => event.stopPropagation());
            select.addEventListener('change', async event => {
                event.stopPropagation();
                if (!select.value) { await loadCourseEnrollments(); return showAdminAlert('Please select a batch.'); }
                const response = await fetch(`/admin/content/courses/${enrollmentCourseId}/enrollments/${select.dataset.userId}/batch`, {
                    method:'POST', headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':@json(csrf_token()),'X-Requested-With':'XMLHttpRequest'}, credentials:'same-origin', body:JSON.stringify({batch_id:Number(select.value)})
                });
                const result = await response.json();
                if (!response.ok || !result.success) { await loadCourseEnrollments(); return showAdminAlert(result.message || Object.values(result.errors || {}).flat().join(' ') || 'Unable to reassign this learner.'); }
            });
        });
        document.getElementById('enrollment_page_info').textContent = `${data.pagination.total} enrolled · Page ${data.pagination.currentPage} of ${data.pagination.lastPage}`;
        document.getElementById('enrollment_prev').disabled = data.pagination.currentPage <= 1;
        document.getElementById('enrollment_next').disabled = data.pagination.currentPage >= data.pagination.lastPage;
    }

    function escapeEnrollmentText(value) { const node=document.createElement('div'); node.textContent=value ?? ''; return node.innerHTML; }
    function filterEnrollmentAssessments() {
        const subjectId = document.getElementById('enrollment_subject_filter').value;
        const select = document.getElementById('enrollment_assessment');
        const filtered = enrollmentAssessments.filter(item => subjectId ? String(item.subjectId) === subjectId : true);
        select.innerHTML = '<option value="">Select an assessment</option>' + filtered.map(item => `<option value="${item.value}">${escapeEnrollmentText(item.label)}</option>`).join('');
        syncResetAssessmentButton();
    }
    function syncResetAssessmentButton() { document.getElementById('reset_assessment_take').disabled = !enrollmentSelectedUserId || !document.getElementById('enrollment_assessment').value; }
    document.getElementById('enrollment_assessment').addEventListener('change', syncResetAssessmentButton);
    document.getElementById('enrollment_prev').addEventListener('click', async () => { if(enrollmentPage>1){enrollmentPage--;enrollmentSelectedUserId=null;await loadCourseEnrollments();} });
    document.getElementById('enrollment_next').addEventListener('click', async () => { enrollmentPage++;enrollmentSelectedUserId=null;await loadCourseEnrollments(); });
    document.getElementById('reset_assessment_take').addEventListener('click', function () {
        const assessment = document.getElementById('enrollment_assessment').value;
        const selectedRow = document.querySelector(`#enrollment_students_body tr[data-user-id="${enrollmentSelectedUserId}"]`);
        const studentName = selectedRow?.querySelector('strong')?.textContent || 'this learner';
        const assessmentName = document.getElementById('enrollment_assessment').selectedOptions[0]?.textContent || 'this assessment';
        pendingAssessmentReset = {assessment, studentName, assessmentName, userId:enrollmentSelectedUserId};
        resetConfirmationCompleted = false;
        document.getElementById('reset_confirmation_title').textContent = 'Confirm Assessment Reset';
        document.getElementById('reset_confirmation_message').textContent = `Reset ${assessmentName} for ${studentName}? This removes the learner's saved attempts for the selected assessment and enables another take.`;
        document.getElementById('reset_confirmation_cancel').style.display = '';
        const confirmButton = document.getElementById('reset_confirmation_confirm');
        confirmButton.textContent = 'Reset Exam Take';
        confirmButton.disabled = false;
        openModal('resetAssessmentConfirmModal');
    });

    function closeResetConfirmationModal() {
        closeModal('resetAssessmentConfirmModal');
        pendingAssessmentReset = null;
        resetConfirmationCompleted = false;
        syncResetAssessmentButton();
    }

    function closeUnenrollModal() {
        closeModal('unenrollStudentModal');
        pendingUnenrollment = null;
        unenrollmentCompleted = false;
    }

    document.getElementById('unenroll_modal_confirm').addEventListener('click', async function () {
        if (unenrollmentCompleted) { closeUnenrollModal(); await loadCourseEnrollments(); return; }
        if (!pendingUnenrollment) return;
        this.disabled = true; this.textContent = 'Removing…';
        let response; let data;
        try {
            response = await fetch(`/admin/content/courses/${enrollmentCourseId}/enrollments/${pendingUnenrollment.userId}/unenroll`, {method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':@json(csrf_token()),'X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});
            data = await response.json();
        } catch (error) {
            response = {ok:false}; data = {success:false,message:'The learner could not be unenrolled. Please try again.'};
        }
        unenrollmentCompleted = true;
        document.getElementById('unenroll_modal_title').textContent = response.ok && data.success ? 'Student Unenrolled' : 'Unenrollment Unsuccessful';
        document.getElementById('unenroll_modal_message').textContent = data.message || 'The request could not be completed.';
        document.getElementById('unenroll_modal_cancel').style.display = 'none';
        this.textContent = 'Close'; this.disabled = false;
    });

    document.getElementById('reset_confirmation_confirm').addEventListener('click', async function () {
        if (resetConfirmationCompleted) { closeResetConfirmationModal(); return; }
        if (!pendingAssessmentReset) return;
        this.disabled = true;
        this.textContent = 'Resetting…';
        const {assessment, userId} = pendingAssessmentReset;
        let response;
        let data;
        try {
            response = await fetch(`/admin/content/courses/${enrollmentCourseId}/assessment-attempts/reset`, {method:'POST',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':@json(csrf_token()),'X-Requested-With':'XMLHttpRequest'},credentials:'same-origin',body:JSON.stringify({user_id:userId,assessment,batch_id:enrollmentBatchId})});
            data = await response.json();
        } catch (error) {
            response = {ok:false};
            data = {success:false,message:'The reset could not be completed. Please check the connection and try again.'};
        }
        resetConfirmationCompleted = true;
        document.getElementById('reset_confirmation_title').textContent = response.ok && data.success ? 'Assessment Reset Complete' : 'Reset Unsuccessful';
        document.getElementById('reset_confirmation_message').textContent = data.message || (response.ok ? 'The learner may retake the selected assessment.' : 'Unable to reset the assessment attempt.');
        document.getElementById('reset_confirmation_cancel').style.display = 'none';
        this.textContent = 'Close';
        this.disabled = false;
    });
    function openEditCourseModal(id, title, desc, approvalStatus) {
        document.getElementById('edit_course_title').value = title;
        document.getElementById('edit_course_description').value = desc;
        if (document.getElementById('edit_course_approval_status')) document.getElementById('edit_course_approval_status').value = approvalStatus;
        document.getElementById('editCourseForm').action = '/admin/content/courses/' + id;
        openModal('editCourseModal');
    }
    @if(session('success')) document.addEventListener('DOMContentLoaded', () => showAdminToast(@json(session('success')), 'success')); @endif
    @if(session('error')) document.addEventListener('DOMContentLoaded', () => showAdminToast(@json(session('error')), 'error', 6500)); @endif
    @if($errors->any()) document.addEventListener('DOMContentLoaded', () => showAdminToast(@json(implode(' ', $errors->all())), 'error', 6500)); @endif
</script>
@endsection
