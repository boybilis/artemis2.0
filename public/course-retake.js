/* Retake controls are shared by course assessments, not subscription test-bank quizzes. */
const courseRetakeControls = new WeakMap();

function resetCourseRetake(button) {
    courseRetakeControls.delete(button);
    const anchor = button.closest('.assessment-action-buttons') || button;
    anchor.parentElement.querySelectorAll(':scope > .course-retake-options').forEach(node => node.remove());
}

async function prepareCourseRetake(button, url) {
    if (!button) return;
    resetCourseRetake(button);
    const control = {url, ready: false, select: null, password: null};
    const updateStart = () => { button.disabled = Boolean(control.starting || (control.select && !control.select.value) || (control.password && !control.password.value)); };
    courseRetakeControls.set(button, control);
    button.disabled = true;
    try {
        const options = await apiRequest(`${url}${url.includes('?') ? '&' : '?'}retake_options=1`);
        if (courseRetakeControls.get(button) !== control || !button.isConnected) return;
        if (!options?.success) return;
        if (options.hasPreviousAttempt) {
            const field = document.createElement('div');
            field.className = 'course-retake-options';
            const label = document.createElement('label');
            label.textContent = 'Retake Options';
            const select = document.createElement('select');
            select.required = true;
            select.setAttribute('aria-label', 'Retake Options');
            select.innerHTML = '<option value="">Choose a question set</option><option value="same">Same Question Set</option><option value="new">New Question Set</option>';
            select.querySelector('[value="same"]').disabled = !options.sameSetAvailable;
            label.appendChild(select);
            const help = document.createElement('p');
            help.textContent = options.sameSetAvailable
                ? 'Retry your previous questions, or get a new selection. Questions may repeat if the bank is too small.'
                : 'Your previous set is unavailable (older attempt or changed questions). Choose a new set; questions may repeat if the bank is too small.';
            field.append(label, help);
            field.addEventListener('click', event => event.stopPropagation());
            const anchor = button.closest('.assessment-action-buttons') || button;
            anchor.before(field);
            control.select = select;
            select.addEventListener('change', updateStart);
        }
        if (options.requiresAccessPassword) {
            const field = document.createElement('div');
            field.className = 'course-retake-options';
            const label = document.createElement('label');
            label.textContent = 'Test access password';
            const input = document.createElement('input');
            input.type = 'password'; input.maxLength = 128; input.autocomplete = 'off'; input.required = true;
            input.setAttribute('aria-label', 'Test access password');
            label.appendChild(input); field.appendChild(label);
            field.addEventListener('click', event => event.stopPropagation());
            (button.closest('.assessment-action-buttons') || button).before(field);
            control.password = input;
            input.addEventListener('input', updateStart);
        }
        control.ready = true;
        updateStart();
    } catch (error) {
        // Keep Start disabled on failed checks; do not accidentally start an unconfigured retake.
        console.error('Could not load assessment retake options', error);
    }
}

async function requestCourseAssessment(url, button) {
    let control = courseRetakeControls.get(button);
    if (!control || control.url !== url) {
        await prepareCourseRetake(button, url);
        control = courseRetakeControls.get(button);
    }
    if (!control?.ready || (control.select && !control.select.value) || (control.password && !control.password.value)) {
        control?.select?.focus();
        if (control?.password && !control.password.value) control.password.focus();
        return null;
    }
    const mode = control.select?.value || 'new';
    if (control.starting) return null;
    control.starting = true;
    button.disabled = true;
    try {
        const result = await apiRequest(`${url}${url.includes('?') ? '&' : '?'}retake_mode=${mode}`, control.password ? 'POST' : 'GET', control.password ? {access_password:control.password.value} : null);
        if (result?.success) result.checkUrl = url.replace('/questions','/check');
        if (control.password) control.password.value = '';
        return result;
    } finally {
        control.starting = false;
        if (courseRetakeControls.get(button) === control) button.disabled = Boolean((control.select && !control.select.value) || (control.password && !control.password.value));
    }
}
