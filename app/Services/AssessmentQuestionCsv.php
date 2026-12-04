<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AssessmentQuestionCsv
{
    public function read(string $path, string $type): array
    {
        $handle = fopen($path, 'rb');
        if (!$handle) $this->fail('The CSV file could not be opened.');
        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if (!$header) $this->fail('The CSV file is empty.');
            $header = array_map(fn ($value) => strtolower(trim((string) $value, "\xEF\xBB\xBF \t\n\r\0\x0B")), $header);
            if (count($header) !== count(array_unique($header)) || in_array('', $header, true)) $this->fail('CSV headers must be unique and non-empty.');
            $required = in_array($type, ['single', 'sata'], true)
                ? ['question', 'option_a', 'option_b', $type === 'single' ? 'correct_answer' : 'correct_answers']
                : ['question', 'response_config'];
            if ($missing = array_diff($required, $header)) $this->fail('Missing required columns: '.implode(', ', $missing).'. Select the matching response-type template.');
            $rows = [];
            $line = 1;
            while (($values = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $line++;
                if (!array_filter($values, fn ($value) => trim((string) $value) !== '')) continue;
                if (count($rows) >= 5000) $this->fail('A single upload may contain no more than 5,000 questions.');
                try {
                    if (count($values) !== count($header)) $this->fail('Each row must have the same number of fields as the header. Quote fields containing commas or line breaks.');
                    $row = array_combine($header, $values);
                    if (filled($row['response_type'] ?? null) && $row['response_type'] !== $type) $this->fail('The row response_type does not match the selected response type.');
                    $data = [
                        'response_type' => $type, 'question' => trim($row['question']),
                        'category' => trim($row['category'] ?? '') ?: 'general',
                        'rationale' => trim($row['rationale'] ?? '') ?: null,
                        'maximum_points' => trim($row['maximum_points'] ?? '') !== '' ? trim($row['maximum_points']) : '1',
                        'scoring_method' => trim($row['scoring_method'] ?? '') ?: 'all_or_nothing',
                    ];
                    if (in_array($type, ['single', 'sata'], true)) {
                        $options = [];
                        $indexes = [];
                        foreach (range('a', 'h') as $letter) {
                            $option = trim($row['option_'.$letter] ?? '');
                            if ($option === '') continue;
                            $indexes[strtoupper($letter)] = count($options);
                            $options[] = $option;
                        }
                        if (trim($row['option_a'] ?? '') === '' || trim($row['option_b'] ?? '') === '') $this->fail('option_a and option_b must be populated.');
                        $answerText = strtoupper(trim($row[$type === 'single' ? 'correct_answer' : 'correct_answers']));
                        if (!preg_match($type === 'single' ? '/^[A-H]$/' : '/^[A-H](?:\s*[|;,]\s*[A-H])*$/', $answerText)) $this->fail('Use A–H for answers; separate SATA answers with |, for example A|C.');
                        $letters = preg_split('/\s*[|;,]\s*/', $answerText);
                        foreach ($letters as $letter) if (!array_key_exists($letter, $indexes)) $this->fail('Every correct answer must reference a populated option.');
                        $data['options'] = $options;
                        $data['correct_answers'] = array_values(array_unique(array_map(fn ($letter) => $indexes[$letter], $letters)));
                        $data['answer'] = $data['correct_answers'][0];
                        if ($data['scoring_method'] !== 'all_or_nothing') $this->fail('Multiple Choice and SATA currently support all_or_nothing scoring only.');
                    } else {
                        $config = json_decode($row['response_config'], true, 64, JSON_THROW_ON_ERROR);
                        $this->validateConfig($config, $type, $data['question']);
                        $data['response_config'] = json_encode($config, JSON_THROW_ON_ERROR);
                    }
                    $rows[] = ['line' => $line, 'data' => $data];
                } catch (\JsonException $error) {
                    $this->fail('CSV row '.$line.': response_config must contain valid JSON. No questions were imported.');
                } catch (ValidationException $error) {
                    $this->fail('CSV row '.$line.': '.implode(' ', $error->validator->errors()->all()).' No questions were imported.');
                }
            }
            if (!$rows) $this->fail('The CSV file contains no question rows.');
            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function validateConfig(mixed $config, string $type, string $question): void
    {
        if (!is_array($config) || array_is_list($config)) $this->fail('response_config must be a JSON object.');
        $expected = ['grid' => 'dynamic_matrix_grid', 'cloze' => 'cloze_dropdown', 'highlight' => 'highlight_text'][$type];
        if (($config['type'] ?? null) !== $expected) $this->fail('response_config.type must be '.$expected.'.');
        $key = ['grid' => 'rows', 'cloze' => 'blanks', 'highlight' => 'segments'][$type];
        Validator::make($config, [
            $key => 'required|array|min:'.($type === 'highlight' ? 2 : 1).'|max:100',
            $key.'.*.key' => 'required|string|regex:/^[a-zA-Z][a-zA-Z0-9_]*$/|distinct|max:64',
        ])->validate();
        if (!array_is_list($config[$key])) $this->fail($key.' must be a JSON list.');
        if ($type === 'highlight') {
            Validator::make($config, ['segments.*.text' => 'required|string|max:2000', 'segments.*.is_correct' => 'required|boolean'])->validate();
            foreach ($config['segments'] as $segment) if (!is_bool($segment['is_correct'])) $this->fail('is_correct must be true or false.');
            if (!collect($config['segments'])->contains('is_correct', true)) $this->fail('Mark at least one highlight segment correct.');
            return;
        }
        if ($type === 'cloze') {
            if (($config['template'] ?? null) !== $question) $this->fail('The Cloze template must match the question text.');
            foreach ($config['blanks'] as $blank) {
                if (!str_contains($question, '{{'.$blank['key'].'}}')) $this->fail('Every Cloze blank must appear in question as {{blank_key}}.');
                $this->validateOptions($blank['options'] ?? null, false);
            }
            preg_match_all('/\{\{\s*([a-zA-Z][a-zA-Z0-9_]*)\s*\}\}/', $question, $matches);
            if (array_diff(array_unique($matches[1]), array_column($config['blanks'], 'key'))) $this->fail('Every question placeholder must have a configured Cloze blank.');
            return;
        }
        Validator::make($config, [
            'columns' => 'required|array|min:1|max:20',
            'columns.*.key' => 'required|string|regex:/^[a-zA-Z][a-zA-Z0-9_]*$/|distinct|max:64',
            'columns.*.label' => 'required|string|max:255',
            'rows.*.cells' => 'required|array|min:1|max:20',
        ])->validate();
        if (!array_is_list($config['columns'])) $this->fail('columns must be a JSON list.');
        $columns = array_column($config['columns'], 'key');
        $responseCount = 0;
        foreach ($config['rows'] as $row) {
            if (!array_is_list($row['cells']) || count($row['cells']) !== count($columns) || array_column($row['cells'], 'column_key') !== $columns) $this->fail('Each matrix row must have one cell per column, in column order.');
            foreach ($row['cells'] as $cell) {
                if (!in_array($cell['type'] ?? null, ['static_text', 'dropdown', 'sata'], true)) $this->fail('Matrix cells must be static_text, dropdown, or sata.');
                if ($cell['type'] === 'static_text') {
                    if (!is_string($cell['value'] ?? null)) $this->fail('Static matrix cells require a text value.');
                    continue;
                }
                $responseCount++;
                $this->validateOptions($cell['options'] ?? null, $cell['type'] === 'sata', true);
            }
        }
        if (!$responseCount) $this->fail('A matrix needs at least one answer cell.');
    }

    private function validateOptions(mixed $options, bool $multiple, bool $points = false): void
    {
        if (!is_array($options) || !array_is_list($options)) $this->fail('Answer options must be a JSON list.');
        Validator::make(['options' => $options], [
            'options' => 'required|array|min:2|max:8',
            'options.*.value' => 'required|string|distinct|max:100',
            'options.*.label' => 'required|string|max:255',
            'options.*.is_correct' => 'required|boolean',
            'options.*.points' => $points ? 'required|numeric|min:0|max:9999' : 'sometimes|numeric|min:0|max:9999',
        ])->validate();
        foreach ($options as $option) {
            if (!is_bool($option['is_correct'])) $this->fail('is_correct must be a JSON boolean: true or false.');
            if ($points && (($option['is_correct'] && $option['points'] <= 0) || (!$option['is_correct'] && $option['points'] != 0))) $this->fail('Correct matrix options need positive points; incorrect options need zero points.');
        }
        $correct = collect($options)->where('is_correct', true)->count();
        if (!$correct || (!$multiple && $correct !== 1)) $this->fail('Each dropdown needs exactly one correct option; a SATA cell needs at least one.');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['csv_file' => $message]);
    }
}
