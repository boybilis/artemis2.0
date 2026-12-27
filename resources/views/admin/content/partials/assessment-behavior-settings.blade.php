@php
    $groups = [
        'Randomization'=>['shuffle_questions'=>'Shuffle questions','shuffle_answers'=>'Shuffle possible answers (Multiple Choice and SATA)'],
        'Completion'=>['show_score'=>'Show score','show_correct_answers'=>'Show correct answers after submission','show_given_answers'=>'Show given answers','show_correctness'=>'Show correct/incorrect labels','show_rationales'=>'Show rationales and rationale videos','show_statistics'=>'Show statistics after completion','hide_correct'=>'Hide questions answered correctly in review'],
        'Behavior'=>['allow_backtracking'=>'Allow returning to previous questions and changing answers','require_answer'=>'Require an answer before moving to the next question','abandon_if_cannot_pass'=>'End and submit immediately when the passing score is no longer achievable'],
    ];
    $values = $values ?? [];
@endphp
<div class="assessment-behavior-settings" data-behavior-settings>
    @unless($defaultsEditor ?? false)
    <div class="field"><label>Behavior settings source</label><select name="settings_mode" onchange="this.value === 'defaults' ? applyCurrentAssessmentDefaults(this) : setAssessmentSettingsMode(this)"><option value="custom">Customize for this assessment</option><option value="defaults">Use saved default settings</option></select></div>
    <input type="hidden" name="apply_defaults" value="0">
    <button type="button" class="btn-ghost" onclick="applyCurrentAssessmentDefaults(this)">Apply current defaults</button>
    <p class="muted">Default settings are copied when a test is created or when you explicitly apply them. Changing defaults will not silently change existing tests. Passing rules, time limits and retakes remain per assessment.</p>
    @endunless
    <div class="assessment-behavior-groups">
    @foreach($groups as $heading=>$fields)
    <fieldset class="assessment-settings-group" data-settings-group="{{ strtolower($heading) }}">
        <legend class="assessment-settings-legend">{{ $heading }}</legend>
        @foreach($fields as $key=>$label)
        <input type="hidden" name="{{ $key }}" value="0">
        <label class="assessment-settings-option"><input type="checkbox" name="{{ $key }}" value="1" data-behavior-key="{{ $key }}" @checked($values[$key] ?? \App\Services\AssessmentSettings::BASE[$key])> <span>{{ $label }}</span></label>
        @endforeach
    </fieldset>
    @endforeach
    </div>
</div>
