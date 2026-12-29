<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Learner View | Artemis360</title>
    @include('components.favicon')
    <link rel="stylesheet" href="{{ asset('style.css') }}?v=204">
    <style>
        body.preview-page{display:block;margin:0;background:#eff9fd;color:#19344f;font-family:'Plus Jakarta Sans',sans-serif;overflow:auto}
        .preview-top{position:sticky;top:0;z-index:5;display:flex;justify-content:space-between;align-items:center;gap:1rem;padding:1rem 2rem;background:#fff;border-bottom:1px solid #cbd5e1}
        .preview-top h1{font-family:Outfit,sans-serif;font-size:1.4rem;margin:0}.preview-top small{display:block;margin-top:.3rem;color:#526b7a}
        .preview-top a,.preview-page button{font:inherit;cursor:pointer}.preview-top a{color:#19344f}
        .preview-layout{display:grid;grid-template-columns:240px minmax(0,1fr);min-height:calc(100vh - 88px)}
        .preview-nav{background:#19344f;color:white;padding:1.5rem 1rem}.preview-nav button{display:block;width:100%;text-align:left;background:transparent;border:0;color:white;padding:1rem;border-radius:10px;margin-bottom:.5rem}.preview-nav button[aria-current="page"]{background:#07849a}
        .preview-main{padding:2rem}.preview-main h2{font-family:Outfit,sans-serif;margin:0 0 1.5rem}.preview-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1rem}
        .preview-card{background:white;border:1px solid #cbd5e1;border-top:4px solid #19344f;border-radius:18px;padding:1.5rem}.preview-card h3{font-family:Outfit,sans-serif;margin:.5rem 0 1rem}.preview-card small{color:#526b7a}.preview-card summary{cursor:pointer;line-height:1.7}.preview-card details{margin-top:.75rem}.preview-card button{display:block;background:#07849a;color:white;border:0;border-radius:9px;padding:.7rem 1rem;margin:.6rem 0;width:100%;text-align:left}
        .preview-banner{background:#fff2e7;border:1px solid #ffb87b;border-radius:12px;padding:1rem;margin-bottom:1.5rem;line-height:1.6}.preview-panel[hidden]{display:none}
        .preview-player{position:fixed;inset:0;z-index:20;background:#eff9fd;display:flex;flex-direction:column}.preview-player[hidden]{display:none}.preview-player header{display:flex;align-items:center;justify-content:space-between;padding:.7rem 1.2rem;background:#19344f;color:#fff;gap:1rem}.preview-player header button{padding:.6rem 1rem;background:white;border:0;border-radius:8px;color:#19344f}.preview-player iframe{flex:1;width:100%;border:0;background:#eff9fd}
        @media(max-width:700px){.preview-layout{grid-template-columns:1fr}.preview-nav{display:flex;flex-wrap:wrap;padding:.5rem}.preview-nav button{width:auto;margin:0;padding:.7rem}.preview-main{padding:1rem}.preview-top{padding:1rem}}
    </style>
</head>
<body class="light-mode preview-page">
<header class="preview-top"><div><h1>Learner View</h1><small>{{ Auth::user()->name }} · Admin preview</small></div><a href="{{ route('admin.dashboard') }}">Return to Admin</a></header>
<div class="preview-layout">
    <nav class="preview-nav" aria-label="Learner preview navigation">
        <button data-preview-tab="classes" aria-current="page">My Classes</button>
        <button data-preview-tab="courses">My Courses</button>
        <button data-preview-tab="banks">Test Banks</button>
    </nav>
    <main class="preview-main">
        <div class="preview-banner"><strong>Preview mode — nothing is saved.</strong> Browse all classes and course subjects without enrollment, approval, class-date, or completion gates. Lessons and course assessments use the existing read-only preview. No learner enrollments, progress, attempts, or results are created.</div>
        <section class="preview-panel" id="preview-classes"><h2>My Classes</h2><div class="preview-grid">
            @forelse($classes as $class)
            <article class="preview-card"><small>{{ $class->code }} · {{ ucfirst($class->status) }}</small><h3>{{ $class->name }}</h3>
                @foreach($class->courses as $course)<details><summary>{{ $course->title }}</summary>@foreach($course->subjects as $subject)<button data-preview-url="{{ route('admin.content.subjects.preview', [$course->id, $subject->id]) }}">{{ $subject->title }}</button>@endforeach</details>@endforeach
            </article>
            @empty<p>No classes have been created yet.</p>@endforelse
        </div></section>
        <section class="preview-panel" id="preview-courses" hidden><h2>My Courses</h2><div class="preview-grid">
            @forelse($courses as $course)<article class="preview-card"><small>All-access course preview · {{ ucfirst($course->approval_status) }}</small><h3>{{ $course->title }}</h3>@forelse($course->subjects as $subject)<button data-preview-url="{{ route('admin.content.subjects.preview', [$course->id, $subject->id]) }}">{{ $subject->title }}</button>@empty<p>No subjects yet.</p>@endforelse</article>@empty<p>No courses yet.</p>@endforelse
        </div></section>
        <section class="preview-panel" id="preview-banks" hidden><h2>Test Banks</h2><p style="margin-bottom:1rem">Test banks currently open their existing simulation preview; custom learner-built quizzes are not included in this preview yet.</p><div class="preview-grid">
            @forelse($testBanks as $bank)<article class="preview-card"><small>{{ $bank->code }} · {{ ucfirst($bank->status) }}</small><h3>{{ $bank->title }}</h3><p>{{ $bank->description }}</p>@if($bank->course)<button data-preview-url="{{ route('admin.content.test-banks.simulation-preview', [$bank->course_id, $bank->id]) }}">Open Simulation Preview</button>@endif</article>@empty<p>No test banks yet.</p>@endforelse
        </div></section>
    </main>
</div>
<div class="preview-player" id="preview-player" hidden><header><span>Admin learner preview · No learner records are saved</span><button id="preview-close" type="button">Back to Learner View</button></header><iframe id="preview-frame" title="Read-only learner content preview" allow="fullscreen" sandbox="allow-scripts allow-same-origin allow-popups allow-downloads"></iframe></div>
<script>
const player = document.getElementById('preview-player'), frame = document.getElementById('preview-frame');
document.querySelectorAll('[data-preview-tab]').forEach(button => button.addEventListener('click', () => {
    document.querySelectorAll('.preview-panel').forEach(panel => panel.hidden = panel.id !== 'preview-' + button.dataset.previewTab);
    document.querySelectorAll('[data-preview-tab]').forEach(item => item.removeAttribute('aria-current'));
    button.setAttribute('aria-current', 'page');
}));
let previewTrigger;
frame.addEventListener('load', () => {
    if (player.hidden) return;
    try {
        const path = frame.contentWindow.location.pathname;
        if (!path.includes('/preview') && !path.endsWith('/simulation-preview')) {
            document.getElementById('preview-close').click();
            return;
        }
        frame.contentDocument.addEventListener('click', event => {
            const link = event.target.closest('a[href]');
            if (!link) return;
            const target = new URL(link.href);
            if (target.origin === location.origin && target.pathname.startsWith('/admin/') && !target.pathname.includes('/preview') && !target.pathname.endsWith('/simulation-preview')) {
                event.preventDefault();
                document.getElementById('preview-close').click();
            }
        }, true);
    } catch (_) { document.getElementById('preview-close').click(); }
});
document.querySelectorAll('[data-preview-url]').forEach(button => button.addEventListener('click', () => {
    previewTrigger = button; frame.src = button.dataset.previewUrl; player.hidden = false; document.body.style.overflow = 'hidden'; document.getElementById('preview-close').focus();
}));
document.getElementById('preview-close').addEventListener('click', () => {
    player.hidden = true; frame.removeAttribute('src'); document.body.style.overflow = ''; previewTrigger?.focus();
});
</script>
</body></html>
