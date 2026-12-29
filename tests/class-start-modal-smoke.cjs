const fs = require('fs'), vm = require('vm'), assert = require('assert');
const source = fs.readFileSync('public/script.js', 'utf8');
const context = {
    subjectPreview: null,
    getCsrfToken: () => '',
    fetch: async () => ({ok:false, json:async () => ({success:false, code:'class_not_started', message:'Please return on January 23, 2027.'})}),
    showClassNotStarted: message => context.modals.push(message),
    showToast: () => context.toasts++, modals:[], toasts:0,
};
vm.createContext(context);
vm.runInContext(source.slice(source.indexOf('async function apiRequest('), source.indexOf('// ─── Toast System')), context);
(async () => {
    const result = await context.apiRequest('/api/courses/1/topics');
    assert.equal(result.code, 'class_not_started');
    assert.equal(context.modals.length, 1);
    assert.equal(context.toasts, 0);
    assert(source.includes("if (document.getElementById('class-start-lock')) return;"));
    const topics = source.indexOf('const topicsLoaded = await loadTopicsIfNeeded(course.id)');
    const stop = source.indexOf('if (!topicsLoaded) return;', topics);
    const progress = source.indexOf("const pData = await apiRequest('/api/progress?course_id='", topics);
    assert(topics >= 0 && stop > topics && progress > stop);
    assert(fs.readFileSync('public/index.html', 'utf8').includes('script.js?v=241'));
    console.log('Class start lock opens a modal without toasts; locked courses skip the progress request.');
})().catch(error => { console.error(error); process.exitCode = 1; });
