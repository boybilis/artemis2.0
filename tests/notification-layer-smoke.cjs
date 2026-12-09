const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

for (const nativePopover of [true, false]) {
    let observe;
    const events = {};
    const element = () => ({children:[], attributes:{}, modal:false, popoverOpen:false,
        appendChild(child) {
            if (child.parentElement) child.parentElement.children = child.parentElement.children.filter(node => node !== child);
            this.children.push(child); child.parentElement = this;
        },
        matches(selector) { return selector === ':modal' ? this.modal : this.popoverOpen; },
        getAttribute(name) { return this.attributes[name]; },
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
    });
    const body = element();
    const stacks = [element(), element()];
    for (const stack of stacks) {
        body.appendChild(stack);
        if (nativePopover) {
            stack.showPopover = function () { this.popoverOpen = true; };
            stack.hidePopover = function () { this.popoverOpen = false; };
        }
    }
    const earlier = element(), later = element();
    body.appendChild(earlier); body.appendChild(later);
    const document = {body, readyState:'complete', fullscreenElement:null,
        querySelectorAll(selector) { return selector === 'dialog[open]' ? [earlier, later].filter(dialog => dialog.modal) : stacks; },
        addEventListener(type, callback) { events[type] = callback; },
    };
    vm.runInNewContext(fs.readFileSync('public/notification-layer.js', 'utf8'), {
        document, MutationObserver:class {constructor(callback) { observe = callback; } observe() {}},
    });
    stacks.forEach(stack => stack.appendChild(element()));
    observe([]);
    if (nativePopover) stacks.forEach(stack => assert.equal(stack.popoverOpen, true));
    later.modal = true;
    observe([{type:'attributes', target:later}]);
    stacks.forEach(stack => assert.equal(stack.parentElement, later));
    earlier.modal = true; // Opened last despite appearing earlier in the DOM.
    observe([{type:'attributes', target:earlier}]);
    stacks.forEach(stack => assert.equal(stack.parentElement, earlier));
    earlier.modal = false;
    observe([{type:'attributes', target:earlier}]);
    stacks.forEach(stack => assert.equal(stack.parentElement, later));
    later.modal = false;
    observe([]);
    stacks.forEach(stack => assert.equal(stack.parentElement, body));
    document.fullscreenElement = element();
    events.fullscreenchange();
    stacks.forEach(stack => assert.equal(stack.parentElement, document.fullscreenElement));
    stacks.forEach(stack => { stack.children = []; });
    observe([]);
    stacks.forEach(stack => {
        assert.equal(stack.parentElement, body);
        if (nativePopover) assert.equal(stack.popoverOpen, false);
    });
}
console.log('Passed learner/admin notification layering: native dialogs, nesting, close, fullscreen, empty stacks and fallback.');
