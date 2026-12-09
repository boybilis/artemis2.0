const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

class Element {
    constructor(tag = 'div') { this.tag = tag; this.children = []; this.events = {}; this.isConnected = true; this.value = ''; }
    append(...nodes) { nodes.forEach(node => this.appendChild(node)); }
    appendChild(node) { node.parentElement = this; this.children.push(node); }
    setAttribute(name, value) { this[name] = value; }
    addEventListener(type, fn) { this.events[type] = fn; }
    closest() { return this.actionRow || null; }
    querySelectorAll() { return this.children.filter(child => child.className === 'course-retake-options'); }
    querySelector() { return this.sameOption ||= {}; }
    before(node) { node.parentElement = this.parentElement; this.parentElement.children.splice(this.parentElement.children.indexOf(this), 0, node); }
    remove() { this.parentElement.children = this.parentElement.children.filter(child => child !== this); }
    focus() { this.focused = true; }
}

(async () => {
    let options = {success:true, hasPreviousAttempt:false, sameSetAvailable:false};
    const calls = [];
    const requests = [];
    const context = {document:{createElement:tag => new Element(tag)}, console,
        apiRequest:async (url, method, data) => { calls.push(url); requests.push({url,method,data}); return url.includes('retake_options') ? options : {success:true, questions:[]}; }};
    vm.createContext(context);
    vm.runInContext(fs.readFileSync('public/course-retake.js', 'utf8'), context);
    const parent = new Element();
    const row = new Element();
    const button = new Element('button');
    parent.append(row); row.append(button); button.actionRow = row;
    const url = '/api/courses/1/subtopics/2/assessment/questions?batch_id=3';
    await context.prepareCourseRetake(button, url);
    assert.equal(button.disabled, false);
    assert.equal(parent.children.length, 1);
    options = {success:true, hasPreviousAttempt:true, sameSetAvailable:true};
    await context.prepareCourseRetake(button, url);
    const field = parent.children[0];
    assert.equal(field.className, 'course-retake-options'); // Above the action row, not beside Start.
    const select = field.children[0].children[0];
    assert.equal(button.disabled, true);
    const count = calls.length;
    assert.equal(await context.requestCourseAssessment(url, button), null);
    assert.equal(calls.length, count);
    select.value = 'same'; select.events.change();
    assert.equal(button.disabled, false);
    await context.requestCourseAssessment(url, button);
    assert.equal(calls.at(-1), url + '&retake_mode=same');
    select.value = 'new'; select.events.change();
    await context.requestCourseAssessment(url, button);
    assert.equal(calls.at(-1), url + '&retake_mode=new');
    options.sameSetAvailable = false;
    await context.prepareCourseRetake(button, url);
    assert.equal(parent.children[0].children[0].children[0].sameOption.disabled, true);
    assert.equal(parent.querySelectorAll().length, 1);
    context.resetCourseRetake(button);
    assert.equal(parent.querySelectorAll().length, 0);
    options = {success:true, hasPreviousAttempt:false, requiresAccessPassword:true};
    await context.prepareCourseRetake(button, url);
    const password = parent.children[0].children[0].children[0];
    assert.equal(password.type, 'password');
    assert.equal(button.disabled, true);
    assert.equal(await context.requestCourseAssessment(url, button), null);
    password.value = 'test-access'; password.events.input();
    assert.equal(button.disabled, false);
    await context.requestCourseAssessment(url, button);
    assert.equal(requests.at(-1).method, 'POST');
    assert.equal(requests.at(-1).data.access_password, 'test-access');
    assert.ok(!requests.at(-1).url.includes('test-access'));
    assert.equal(password.value, '');
    assert.equal(button.disabled, true);
    console.log('Passed course retake dropdown, required selection, same/new requests, legacy fallback and cleanup.');
})().catch(error => { console.error(error); process.exitCode = 1; });
