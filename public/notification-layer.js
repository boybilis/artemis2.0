(() => {
    let modalOrder = [];
    function syncNotifications(records = []) {
        const dialogs = Array.from(document.querySelectorAll('dialog[open]'));
        // Keep notifications inside the active modal's focus/inert boundary, then
        // promote them to the top layer so overflow and backdrops cannot cover them.
        const modalDialogs = dialogs.filter(dialog => dialog.matches(':modal'));
        modalOrder = modalOrder.filter(dialog => modalDialogs.includes(dialog));
        modalDialogs.forEach(dialog => { if (!modalOrder.includes(dialog)) modalOrder.push(dialog); });
        if (Array.isArray(records)) records.forEach(record => {
            if (record.type === 'attributes' && modalDialogs.includes(record.target)) {
                modalOrder = modalOrder.filter(dialog => dialog !== record.target);
                modalOrder.push(record.target);
            }
        });
        const host = modalOrder.at(-1) || document.fullscreenElement || document.body;
        document.querySelectorAll('#toast-container, #adminToastStack').forEach(stack => {
            const populated = stack.children.length > 0;
            const target = populated ? host : document.body;
            const moved = stack.parentElement !== target;
            if (moved) target.appendChild(stack);
            if (typeof stack.showPopover !== 'function') return; // CSS z-index fallback.
            if (stack.getAttribute('popover') !== 'manual') stack.setAttribute('popover', 'manual');
            try {
                if (!populated) {
                    if (stack.matches(':popover-open')) stack.hidePopover();
                } else if (moved || !stack.matches(':popover-open')) {
                    if (stack.matches(':popover-open')) stack.hidePopover();
                    stack.showPopover();
                }
            } catch (_) {
                // A dialog may have closed during the update; the observer will resync.
                stack.removeAttribute('popover');
            }
        });
    }
    function initialize() {
        syncNotifications();
        new MutationObserver(syncNotifications).observe(document.body, {
            subtree: true, childList: true, attributes: true, attributeFilter: ['open'],
        });
        document.addEventListener('fullscreenchange', syncNotifications);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once: true});
    else initialize();
})();
