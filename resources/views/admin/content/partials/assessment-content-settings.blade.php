<div class="field" style="margin:1rem 0">
    <input type="hidden" name="assessment_enabled" value="0">
    <label style="display:flex;align-items:center;gap:.75rem"><input class="assessment-visibility-switch" type="checkbox" role="switch" id="{{ $prefix }}_sub_enabled" name="assessment_enabled" value="1" checked> Enable assessment</label>
    <small>Enabled by default. Disable to hide this test from learners and prevent new starts or submissions. Saved results are retained.</small>
</div>
<fieldset style="border:1px solid var(--border);border-radius:12px;padding:1rem;margin:1rem 0">
    <legend>Assessment Security</legend>
    <label style="display:flex;align-items:center;gap:.6rem;opacity:.65"><input type="checkbox" disabled> Require learner snapshot <small>(Unavailable for now)</small></label>
    <input type="hidden" name="assessment_requires_password" value="0">
    <label style="display:flex;align-items:center;gap:.6rem;margin-top:1rem"><input type="checkbox" id="{{ $prefix }}_sub_requires_password" name="assessment_requires_password" value="1" onchange="syncAssessmentAccessFields('{{ $prefix }}')"> Require a password to start this test</label>
    <div class="field" id="{{ $prefix }}_sub_password_field" style="display:none;margin-top:1rem">
        <label for="{{ $prefix }}_sub_access_password">Test access password</label>
        <input type="password" id="{{ $prefix }}_sub_access_password" name="assessment_access_password" minlength="4" maxlength="128" autocomplete="new-password">
        <small>4–128 characters. Share this test password with learners—not your account password. When editing, leave blank to keep the existing password.</small>
    </div>
</fieldset>
<div class="field"><label for="{{ $prefix }}_sub_pass_message">Message when passed</label><textarea id="{{ $prefix }}_sub_pass_message" name="assessment_pass_message" rows="3" maxlength="5000" placeholder="Optional encouragement shown after passing"></textarea></div>
<div class="field"><label for="{{ $prefix }}_sub_fail_message">Message when not passed</label><textarea id="{{ $prefix }}_sub_fail_message" name="assessment_fail_message" rows="3" maxlength="5000" placeholder="Optional guidance shown after an unsuccessful attempt"></textarea></div>
