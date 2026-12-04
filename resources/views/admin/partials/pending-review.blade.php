@if(Auth::user()->hasAdminAccess())
@php($pendingReviewItems = app(\App\Services\PendingContent::class)->matching($course->id, $managedSubject->id ?? null, $pendingArea ?? null))
@if($pendingReviewItems->isNotEmpty())
<section class="panel" data-pending-review style="margin-bottom:1.25rem" aria-label="Pending content approvals">
    <details>
        <summary style="cursor:pointer;font-weight:700">Pending approval @include('admin.partials.pending-badge', ['count' => $pendingReviewItems->count()])</summary>
        <p class="muted" style="margin:.75rem 0">These items are awaiting approval, not new activity notifications. Review each item before approving.</p>
        <div style="max-height:420px;overflow:auto">
        @foreach($pendingReviewItems as $pendingItem)
        <div style="display:flex;gap:1rem;align-items:center;justify-content:space-between;padding:.85rem 0;border-bottom:1px solid var(--border)">
            <div style="min-width:0;overflow-wrap:anywhere"><small>{{ $pendingItem['kind'] }}</small><div>{{ $pendingItem['title'] }}</div>
                @if($pendingItem['subject'])
                <a href="{{ route($pendingItem['kind'] === 'Question' ? 'admin.content.quizzes' : 'admin.content.topics', ['course' => $course->id, 'subject_id' => $pendingItem['subject']]) }}">View in {{ $pendingItem['kind'] === 'Question' ? 'Assessments' : 'Sections and Contents' }}</a>
                @else<small>Course-level or unassigned item</small>@endif
            </div>
            <form data-content-approval action="{{ route($pendingItem['route'], ['course' => $course->id, $pendingItem['kind'] === 'Question' ? 'quiz' : ($pendingItem['kind'] === 'Section' ? 'topic' : 'subtopic') => $pendingItem['id']]) }}" method="POST" style="margin:0;flex-shrink:0">
                @csrf
                <button type="submit" class="btn-primary">Approve</button>
            </form>
        </div>
        @endforeach
        </div>
    </details>
</section>
@endif
@endif
