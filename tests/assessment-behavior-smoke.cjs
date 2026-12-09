const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/script.js','utf8');
const listener = source.indexOf("nextQBtn.addEventListener('click', async");
const begin = source.indexOf('        const q = quizData[qIndex];', listener);
const end = source.indexOf("        if (q.responseType === 'grid') {",begin);
assert.ok(begin > 0 && end > begin);
const body = source.slice(begin,end);

(async () => {
    for (const test of [
        {rules:{}, selected:null, expectedIndex:1},
        {rules:{require_answer:true}, selected:null, expectedIndex:0},
        {rules:{require_answer:true}, selected:0, expectedIndex:1},
        {rules:{abandon_if_cannot_pass:true}, selected:1, stop:true, expectedIndex:0},
    ]) {
        let submissions=0;
        const context={quizData:[{responseType:'single'},{responseType:'single'},{responseType:'single'}],qIndex:0,answersList:[],selected:test.selected,
            activeAssessmentRules:test.rules,activeAssessmentCheckUrl:'/check',nextQBtn:{disabled:false},editingQuestionFromReview:false,
            assessmentAnswerIsComplete:answer=>answer!==null && answer!==undefined,showToast(){},renderQuestion(){},showAssessmentReview(){},
            apiRequest:async()=>({success:true,cannotPass:Boolean(test.stop)}),finishQuiz:async()=>{submissions++;},
            document:{querySelector:()=>({scrollTop:0})}};
        await vm.runInNewContext(`(async()=>{${body}})()`,context);
        assert.equal(context.qIndex,test.expectedIndex);
        assert.equal(submissions,test.stop?1:0);
        if(test.stop) assert.equal(context.answersList.length,3);
    }
    const detail={innerHTML:''};
    const renderBegin=source.indexOf('function renderAssessmentSummaryQuestion(');
    const renderEnd=source.indexOf('const assessmentSummaryContinue',renderBegin);
    const context={window:{},assessmentSummaryQuestions:[{question:'Prompt only'}],document:{querySelectorAll:()=>[]},$:()=>detail,escapeHtml:String,rationaleVideoHtml:()=>''};
    vm.runInNewContext(source.slice(renderBegin,renderEnd)+'\nrenderAssessmentSummaryQuestion(0);',context);
    assert.ok(detail.innerHTML.includes('Prompt only'));
    for(const label of ['Your answer','Correct answer','Rationale','Incorrect']) assert.ok(!detail.innerHTML.includes(label));
    const fields=fs.readFileSync('resources/views/admin/content/partials/assessment-behavior-settings.blade.php','utf8');
    assert.ok(!fields.includes('limit_feedback') && !fields.includes('require_correct'));
    console.log('Passed assessment navigation, required-answer, early-submission, hidden feedback, and excluded-control checks.');
})().catch(error=>{console.error(error);process.exitCode=1;});
