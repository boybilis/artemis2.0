<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AssessmentSettings
{
    public const BASE = ['shuffle_questions'=>true, 'shuffle_answers'=>false, 'show_score'=>true, 'show_correct_answers'=>true,
        'show_given_answers'=>true, 'show_correctness'=>true, 'show_rationales'=>true, 'show_statistics'=>false, 'hide_correct'=>false,
        'allow_backtracking'=>true, 'require_answer'=>false, 'abandon_if_cannot_pass'=>false];

    public function defaults(): array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('assessment_defaults')) return self::BASE;
        $json = DB::table('assessment_defaults')->where('id',1)->value('settings');
        return array_replace(self::BASE, $json ? json_decode($json,true) : []);
    }

    public function rules($model): array
    {
        return array_replace(self::BASE, array_intersect_key($model->assessment_settings ?? [], self::BASE));
    }

    public function validated(Request $request): array
    {
        return $request->validate(array_fill_keys(array_keys(self::BASE), 'sometimes|boolean'));
    }

    public function saveDefaults(Request $request): void
    {
        $rules = array_replace(self::BASE, array_map(fn ($value)=>(bool)$value, $this->validated($request)));
        DB::table('assessment_defaults')->updateOrInsert(['id'=>1], ['settings'=>json_encode($rules)]);
    }

    public function configuration(Request $request, $model): array
    {
        $request->validate(['settings_mode'=>'sometimes|in:defaults,custom']);
        $fields = $this->validated($request);
        if (!$request->exists('settings_mode') && !$fields) return $model->assessment_settings ?? [];
        $mode = $request->input('settings_mode','custom');
        $defaultSnapshot = ($model->assessment_settings['mode'] ?? '') === 'defaults' && !$request->boolean('apply_defaults')
            ? $this->rules($model) : $this->defaults();
        return ($mode === 'defaults' ? $defaultSnapshot : array_replace($this->rules($model), array_map(fn ($value)=>(bool)$value, $fields))) + ['mode'=>$mode];
    }

    public function payload($question, array $rules, array &$maps): array
    {
        $options = $question->options;
        if ($rules['shuffle_answers'] && in_array($question->response_type, ['single','sata'], true)) {
            $order = collect(array_keys($options))->shuffle()->all();
            $options = array_map(fn ($index) => $options[$index], $order);
            $maps[$question->id] = $order;
        }
        return ['id'=>$question->id, 'question'=>$question->question, 'imageUrl'=>$question->imageUrl(), 'imagePosition'=>$question->image_position ?? 'before', 'referenceText'=>$question->referenceText(),
            'options'=>$options, 'responseType'=>$question->response_type, 'responseConfig'=>$question->learnerResponseConfig(), 'maximumPoints'=>(float)$question->maximum_points];
    }

    public function originalAnswer($question, $answer, array $maps)
    {
        $order = $maps[$question->id] ?? null;
        if (!$order || $answer === null) return $answer;
        $map = fn ($index) => (is_int($index) || (is_string($index) && ctype_digit($index))) ? ($order[(int)$index] ?? -1) : -1;
        return is_array($answer) ? array_map($map,$answer) : $map($answer);
    }

    public function result(array $result, array $rules): array
    {
        $result['rules'] = $rules;
        $sourceQuestions = collect($result['questions'] ?? []);
        if ($rules['show_statistics']) $result['statistics'] = ['questions'=>$sourceQuestions->count(), 'correct'=>$rules['show_score'] ? $sourceQuestions->where('correct',true)->count() : null];
        if (!$rules['show_score']) unset($result['score'],$result['total']);
        foreach (['questions','incorrectQuestions'] as $key) if (isset($result[$key])) {
            $result[$key] = collect($result[$key])->reject(fn ($item) => $rules['hide_correct'] && ($item['correct'] ?? false))->map(function ($item) use ($rules) {
                if (!$rules['show_correct_answers']) unset($item['correctAnswer']);
                if (!$rules['show_given_answers']) unset($item['learnerAnswer']);
                if (!$rules['show_correctness']) unset($item['correct']);
                if (!$rules['show_rationales']) unset($item['rationale'],$item['rationaleVideoUrl'],$item['rationaleImageUrl']);
                return $item;
            })->values()->all();
        }
        if (!$rules['show_correctness']) unset($result['incorrectQuestions']);
        return $result;
    }
}
