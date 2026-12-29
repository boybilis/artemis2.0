const fs = require('fs'), vm = require('vm'), assert = require('assert');
const data = {user:{id:1, role:'learner'}, courses:[{id:5, title:'Preview course'}], subjects:{5:[{id:9, title:'Subject'}]}, testBanks:[{id:3}]};
let requests = 0;
const context = {
    URL, Response, location:{href:'https://example.test/admin/learner-view', origin:'https://example.test'},
    window:{fetch:async () => { requests++; return new Response('{}'); }},
    document:{getElementById:()=>({textContent:JSON.stringify(data)}), addEventListener:()=>{}},
};
vm.createContext(context);
vm.runInContext(fs.readFileSync('public/learner-dashboard-preview.js', 'utf8'), context);
(async () => {
    const fetch = context.window.fetch;
    assert.equal((await (await fetch('/api/auth/session')).json()).user.role, 'learner');
    assert.equal((await (await fetch('/api/courses')).json()).courses[0].id, 5);
    assert.equal((await (await fetch('/api/courses/5/topics')).json()).subjects[0].id, 9);
    assert.equal((await (await fetch('/api/test-banks/enrolled')).json()).testBanks[0].id, 3);
    for (const path of ['/api/progress/start', '/api/profile/settings', '/api/auth/logout', '/api/voucher/redeem']) {
        const response = await fetch(path, {method:'POST'});
        assert.equal(response.status, 403);
        assert.equal((await response.json()).code, 'preview_read_only');
    }
    await fetch('/api/notifications');
    assert.equal(requests, 0, 'Preview API requests must never reach the server');
    console.log('Real learner shell preview uses isolated data and blocks account, enrollment, and progress mutations.');
})().catch(error => { console.error(error); process.exitCode = 1; });
