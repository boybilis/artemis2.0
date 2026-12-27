const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const form = fs.readFileSync('resources/views/admin/content/quizzes.blade.php','utf8');
const begin = form.indexOf('    function syncQuestionReferenceFields()');
const end = form.indexOf('    function showQuestionImage(',begin);
const elements = {};
for (const id of ['q_reference_type','q_reference_image_field','q_image','q_reference_text_field','q_reference_text','q_image_preview','q_image_preview_wrap']) elements[id]={style:{},getAttribute:()=>'/existing.png'};
const context={document:{getElementById:id=>elements[id]}};
vm.createContext(context);
vm.runInContext(form.slice(begin,end),context);
for (const type of ['text','image']) {
    elements.q_reference_type.value=type;
    context.syncQuestionReferenceFields();
    assert.equal(elements.q_image.disabled,type==='text');
    assert.equal(elements.q_reference_text.disabled,type!=='text');
    assert.equal(elements.q_reference_text.required,type==='text');
    assert.equal(elements.q_reference_text_field.style.display,type==='text'?'':'none');
}
const source=fs.readFileSync('public/script.js','utf8');
const renderBegin=source.indexOf('function renderAssessmentSummaryQuestion(');
const renderEnd=source.indexOf('const assessmentSummaryContinue',renderBegin);
for (const position of ['before','after']) {
    const detail={innerHTML:''};
    const ctx={window:{},document:{querySelectorAll:()=>[]},$:()=>detail,rationaleVideoHtml:()=>'',
        escapeHtml:value=>String(value).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'),
        assessmentSummaryQuestions:[{question:'Question prompt',referenceText:'Passage\n\n<script>literal</script>',imagePosition:position}]};
    vm.runInNewContext(source.slice(renderBegin,renderEnd)+'\nrenderAssessmentSummaryQuestion(0);',ctx);
    assert.ok(detail.innerHTML.includes('&lt;script&gt;literal&lt;/script&gt;'));
    assert.ok(!detail.innerHTML.includes('<script>'));
    assert.equal(detail.innerHTML.indexOf('Passage')<detail.innerHTML.indexOf('Question prompt'),position==='before');
}
console.log('Passed reference selector/textarea behavior and escaped before/after review passages.');
