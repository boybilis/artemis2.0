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
    const referenceText = { style: {} };
    const image = { removeAttribute(name) { delete this[name]; } };
    const context = {
        q: { imageUrl: '/reference.png', imagePosition: position, referenceText: 'Long passage\n\n<script>plain text</script>' },
        qTextEl: { before(node) { moves.push(['before', node]); }, after(node) { moves.push(['after', node]); } },
        $: id => id === 'question-image-container' ? container : id === 'question-reference-text' ? referenceText : image,
    };
    vm.runInNewContext(renderImage, context);
    assert.equal(moves[0][0], position === 'after' ? 'after' : 'before');
    assert.ok(moves.some(move => move[1] === container));
    assert.ok(moves.some(move => move[1] === referenceText));
    assert.equal(referenceText.textContent, context.q.referenceText);
    assert.equal(referenceText.style.display, 'block');
    assert.equal(container.style.display, 'block');
    assert.equal(image.src, '/reference.png');
    context.q.imageUrl = null;
    context.q.referenceText = null;
    vm.runInNewContext(`{${renderImage}}`, context);
    assert.equal(container.style.display, 'none');
    assert.equal(image.src, undefined);
    assert.equal(referenceText.style.display, 'none');
    assert.equal(referenceText.textContent, '');
}
console.log('Reference image placement and legacy fallback passed.');
