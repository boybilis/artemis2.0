document.addEventListener('submit', async event => {
    const form=event.target;
    if (!form.matches('form[data-subject-visibility]')) return;
    event.preventDefault();
    const button=form.querySelector('button[type=submit]');
    if (button.disabled) return;
    button.disabled=true;button.setAttribute('aria-busy','true');
    try {
        const response=await fetch(form.action,{method:'POST',credentials:'same-origin',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},body:new FormData(form)});
        const data=await response.json();
        if (!response.ok || !data.success) throw new Error(data.message || 'Unable to update subject visibility.');
        const active=Boolean(data.is_active);
        button.setAttribute('aria-checked',String(active));
        button.querySelector('[data-visibility-label]').textContent=active?'Active':'Inactive';
        button.querySelector('[data-visibility-icon]').textContent=active?'●':'○';
        button.style.color=active?'var(--brand-aqua-strong,#07849a)':'var(--text-muted)';
        form.querySelector('[name=is_active]').value=active?'0':'1';
        showAdminToast(data.message,'success');
    } catch(error) { showAdminToast(error.message,'error'); }
    finally {button.disabled=false;button.removeAttribute('aria-busy');}
});
