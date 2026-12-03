const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('public/script.js', 'utf8');
const start = source.indexOf("    const questionImageContainer = $('question-image-container');");
const end = source.indexOf("    const progressBar = $('quiz-progress-bar');", start);
assert.ok(start >= 0 && end > start);
const renderImage = source.slice(start, end);

for (const position of ['before', 'after', undefined]) {
    const moves = [];
    const container = { style: {} };
    const image = { removeAttribute(name) { delete this[name]; } };
    const context = {
        q: { imageUrl: '/reference.png', imagePosition: position },
        qTextEl: { before(node) { moves.push(['before', node]); }, after(node) { moves.push(['after', node]); } },
        $: id => id === 'question-image-container' ? container : image,
    };
    vm.runInNewContext(renderImage, context);
    assert.equal(moves[0][0], position === 'after' ? 'after' : 'before');
    assert.equal(moves[0][1], container);
    assert.equal(container.style.display, 'block');
    assert.equal(image.src, '/reference.png');
    context.q.imageUrl = null;
    vm.runInNewContext(`{${renderImage}}`, context);
    assert.equal(container.style.display, 'none');
    assert.equal(image.src, undefined);
}
console.log('Reference image placement and legacy fallback passed.');
