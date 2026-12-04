const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const context = {URL};
vm.createContext(context);
vm.runInContext(fs.readFileSync('public/youtube-rationale.js', 'utf8'), context);
const expected = 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE';
for (const url of ['https://www.youtube.com/watch?v=M7lc1UVf-VE', 'https://youtu.be/M7lc1UVf-VE', 'https://youtube.com/shorts/M7lc1UVf-VE', expected]) {
    assert.equal(context.youtubeRationaleEmbedUrl(url), expected);
    const html = context.rationaleVideoHtml(url);
    assert.ok(html.includes(`<iframe src="${expected}"`));
    assert.ok(html.includes('allowfullscreen'));
    assert.ok(!html.includes('autoplay=1'));
}
for (const url of ['', null, 'javascript:alert(1)', 'https://youtube.com.evil.test/watch?v=M7lc1UVf-VE', 'https://youtu.be/invalid', 'https://youtube.com/watch?v[]=M7lc1UVf-VE']) {
    assert.equal(context.youtubeRationaleEmbedUrl(url), '');
    assert.equal(context.rationaleVideoHtml(url), '');
}
console.log('YouTube URL validation and embedded rationale player passed.');
