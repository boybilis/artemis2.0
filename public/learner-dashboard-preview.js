(() => {
    const preview = JSON.parse(document.getElementById('learner-dashboard-preview-data').textContent);
    const originalFetch = window.fetch.bind(window);
    // This tab never sends learner API calls or account mutations to the server.
    window.fetch = async function (input, options = {}) {
        const url = new URL(typeof input === 'string' || input instanceof URL ? input : input.url, location.href);
        const method = String(options.method || input?.method || 'GET').toUpperCase();
        const json = (body, status = 200) => new Response(JSON.stringify(body), {status, headers:{'Content-Type':'application/json'}});
        if (method !== 'GET' && method !== 'HEAD') {
            return json({success:false, code:'preview_read_only', message:'Preview mode: changes, purchases, and account actions are not saved.'}, 403);
        }
        if (url.origin !== location.origin || !url.pathname.startsWith('/api/')) return originalFetch(input, options);
        const path = url.pathname;
        if (path === '/api/auth/session') return json({success:true, user:preview.user});
        if (path === '/api/courses' || path === '/api/public/courses') return json({success:true, courses:preview.courses, certificates:[]});
        if (path === '/api/test-banks' || path === '/api/test-banks/enrolled') return json({success:true, testBanks:preview.testBanks});
        const course = path.match(/^\/api\/courses\/(\d+)\/topics$/);
        if (course) return json({success:true, subjects:preview.subjects[course[1]] || [], topics:[], mockExamQuestionCount:0});
        return json({success:true, completedTopics:[], topicProgressMap:{}, notifications:[], announcements:[], flags:[], sessions:[], workspaceTopics:[], attempts:[], assessments:[], count:0});
    };
    document.addEventListener('DOMContentLoaded', () => {
        const banner = document.createElement('div');
        banner.style.cssText = 'position:fixed;bottom:16px;left:50%;transform:translateX(-50%);z-index:10000;max-width:calc(100vw - 24px);padding:12px 18px;background:#19344f;color:white;border:1px solid #ff7a18;border-radius:12px;font:600 12px/1.5 sans-serif;box-shadow:0 8px 25px #0003';
        banner.append('Admin Learner View · Nothing is saved · ');
        const back = document.createElement('a'); back.href='/admin/dashboard'; back.textContent='Return to Admin'; back.style.color='#ffb77f'; banner.append(back); document.body.append(banner);
        window.openSubjectLearningWorkspace = subjectId => {
            const subject = Object.values(preview.subjects).flat().find(item => Number(item.id) === Number(subjectId));
            if (subject) location.assign(subject.previewUrl);
        };
        window.openTestBankWorkspace = async bankId => {
            const bank = preview.testBanks.find(item => Number(item.id) === Number(bankId));
            if (bank) location.assign(bank.previewUrl);
        };
        // Form-based logout must not sign the administrator out from this preview.
        document.addEventListener('submit', event => { event.preventDefault(); event.stopImmediatePropagation(); }, true);
    });
})();
