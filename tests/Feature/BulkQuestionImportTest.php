<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\QuizQuestion;
use App\Models\Subject;
use App\Models\Subtopic;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BulkQuestionImportTest extends TestCase
{
    use RefreshDatabase;

    private function importTarget(): array
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_admin' => true]));
        $course = Course::create(['title' => 'Import Test']);
        $subject = Subject::create(['course_id' => $course->id, 'subject_code' => 'CSV-1', 'title' => 'CSV', 'status' => 'approved']);
        $topic = Topic::create(['course_id' => $course->id, 'subject_id' => $subject->id, 'title' => 'CSV', 'status' => 'approved']);
        Subtopic::create(['topic_id' => $topic->id, 'title' => 'Pre-Test', 'content_type' => 'pre_test', 'status' => 'approved']);
        return [route('admin.content.quizzes.bulk-import', $course), $subject->id];
    }

    private function csv(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) fputcsv($stream, $row, ',', '"', '');
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        return $csv;
    }

    public function test_every_downloadable_template_imports_as_its_selected_type_and_grades(): void
    {
        [$url, $subject] = $this->importTarget();
        $types = ['single' => 'multiple-choice', 'sata' => 'sata', 'grid' => 'matrix', 'cloze' => 'cloze', 'highlight' => 'highlighting'];
        foreach ($types as $type => $file) {
            $csv = file_get_contents(public_path('templates/'.$file.'-questions-template.csv'));
            $this->postJson($url, ['subject_id' => $subject, 'question_type' => 'pre_test', 'response_type' => $type,
                'csv_file' => UploadedFile::fake()->createWithContent('questions.csv', $csv)])
                ->assertOk()->assertJson(['success' => true]);
            $question = QuizQuestion::latest('id')->firstOrFail();
            $this->assertSame($type, $question->response_type);
            $this->assertSame('approved', $question->status);
            $answer = match ($type) {
                'single' => [0], 'sata' => [0, 2], 'grid' => ['row_1.group' => 'mammal'],
                'cloze' => ['blank_1' => 'three'], 'highlight' => ['segment_1', 'segment_3'],
            };
            $this->assertTrue($question->gradeAnswer($answer)['correct']);
        }
        $this->assertDatabaseCount('quiz_questions', 5);
        $this->get(str_replace('/bulk-import', '', $url).'?subject_id='.$subject)
            ->assertOk()->assertSee('bulk_response_type')->assertSee('Download Format Guide');
    }

    public function test_invalid_structured_rows_reject_the_entire_upload(): void
    {
        [$url, $subject] = $this->importTarget();
        $cases = [
            ['cloze', ['type' => 'cloze_dropdown', 'blanks' => []]],
            ['cloze', ['type' => 'cloze_dropdown', 'blanks' => [['key' => 'blank_1', 'options' => [
                ['value' => 'a', 'label' => 'A', 'is_correct' => true], ['value' => 'b', 'label' => 'B', 'is_correct' => true],
            ]]]]],
            ['grid', ['type' => 'dynamic_matrix_grid', 'columns' => [['key' => 'one', 'label' => 'One']], 'rows' => [['key' => 'r1', 'cells' => [['column_key' => 'wrong', 'type' => 'dropdown']]]]]],
            ['highlight', ['type' => 'highlight_text', 'segments' => [['key' => 'a', 'text' => 'A', 'is_correct' => false], ['key' => 'b', 'text' => 'B', 'is_correct' => false]]]],
            ['highlight', ['type' => 'highlight_text', 'segments' => [['key' => 'a', 'text' => 'A', 'is_correct' => 'true'], ['key' => 'b', 'text' => 'B', 'is_correct' => false]]]],
        ];
        foreach ($cases as [$type, $config]) {
            $csv = $this->csv([['question', 'response_config'], ['Question {{blank_1}}', json_encode($config)]]);
            $this->postJson($url, ['subject_id' => $subject, 'question_type' => 'pre_test', 'response_type' => $type,
                'csv_file' => UploadedFile::fake()->createWithContent('questions.csv', $csv)])
                ->assertUnprocessable()->assertJsonValidationErrors('csv_file');
        }
        $this->assertDatabaseCount('quiz_questions', 0);
    }

    public function test_valid_first_row_and_invalid_later_row_do_not_partially_import(): void
    {
        [$url, $subject] = $this->importTarget();
        $csv = $this->csv([
            ['question', 'option_a', 'option_b', 'option_c', 'correct_answers'],
            ['Valid SATA', 'One', 'Two', 'Three', 'A|C'],
            ['Invalid SATA', 'One', 'Two', 'Three', 'A'],
        ]);
        $this->postJson($url, ['subject_id' => $subject, 'question_type' => 'pre_test', 'response_type' => 'sata',
            'csv_file' => UploadedFile::fake()->createWithContent('questions.csv', $csv)])
            ->assertUnprocessable()->assertJsonValidationErrors('csv_file')
            ->assertJsonPath('errors.csv_file.0', fn ($message) => str_contains($message, 'CSV row 3'));
        $this->assertDatabaseCount('quiz_questions', 0);
    }

    public function test_bad_json_wrong_template_and_duplicate_headers_are_rejected(): void
    {
        [$url, $subject] = $this->importTarget();
        foreach ([
            ['cloze', "question,response_config\nQuestion,not-json"],
            ['sata', "question,option_a,option_b,correct_answer\nQuestion,Yes,No,A"],
            ['single', "question,option_a,option_b,correct_answer,question\nQuestion,Yes,No,A,Other"],
            ['single', "question,option_a,option_b,correct_answer\nQuestion,Yes,No,A,Extra"],
            ['single', "question,option_a,option_b,correct_answer\nQuestion,Yes,No,AB"],
            ['single', "question,option_a,option_b,correct_answer,maximum_points\nQuestion,Yes,No,A,0"],
        ] as [$type, $csv]) {
            $this->postJson($url, ['subject_id' => $subject, 'question_type' => 'pre_test', 'response_type' => $type,
                'csv_file' => UploadedFile::fake()->createWithContent('questions.csv', $csv)])
                ->assertUnprocessable()->assertJsonValidationErrors('csv_file');
        }
        $this->assertDatabaseCount('quiz_questions', 0);
    }

    public function test_instructor_can_bulk_import_multiple_choice_questions_as_pending(): void
    {
        $instructor = User::factory()->create(['role'=>'instructor', 'is_admin'=>false]);
        $course = Course::create(['title'=>'DOH-HAAD']);
        $subject = Subject::create(['course_id'=>$course->id, 'subject_code'=>'NURS-1', 'title'=>'Nursing', 'status'=>'approved']);
        $topic = Topic::create(['course_id'=>$course->id, 'subject_id'=>$subject->id, 'title'=>'Cardiology', 'status'=>'approved']);
        $preTest = Subtopic::create(['topic_id'=>$topic->id, 'title'=>'Pre-Test', 'content_type'=>'pre_test', 'status'=>'approved']);
        $csv = implode("\n", [
            'question,option_a,option_b,option_c,option_d,option_e,option_f,option_g,option_h,correct_answer,category,rationale,maximum_points',
            '"Which pulse should be assessed before digoxin?","Apical","Radial","Pedal","Carotid",,,,,"A","general","Assess the apical pulse.","1"',
            '"Which finding requires follow-up?","Pulse 52","Pulse 78","BP 120/80","RR 18",,,,,"A","difficult","Bradycardia requires follow-up.","2"',
        ]);

        $this->actingAs($instructor)->post(route('admin.content.quizzes.bulk-import', $course), [
            'subject_id'=>$subject->id, 'question_type'=>'pre_test',
            'csv_file'=>UploadedFile::fake()->createWithContent('questions.csv', $csv),
        ])->assertSessionHas('success');

        $this->assertSame(2, QuizQuestion::count());
        $question = QuizQuestion::first();
        $this->assertSame('single', $question->response_type);
        $this->assertSame('general', $question->category);
        $this->assertSame($preTest->id, $question->subtopic_id);
        $this->assertSame('pending', $question->status);
        $this->assertSame(['Apical','Radial','Pedal','Carotid'], $question->options);
        $this->assertSame([0], $question->correct_answers);
    }

    public function test_invalid_csv_row_imports_nothing(): void
    {
        $admin = User::factory()->create(['role'=>'admin', 'is_admin'=>true]);
        $course = Course::create(['title'=>'DOH-HAAD']);
        $subject = Subject::create(['course_id'=>$course->id, 'subject_code'=>'NURS-1', 'title'=>'Nursing', 'status'=>'approved']);
        $topic = Topic::create(['course_id'=>$course->id, 'subject_id'=>$subject->id, 'title'=>'Cardiology', 'status'=>'approved']);
        Subtopic::create(['topic_id'=>$topic->id, 'title'=>'Pre-Test', 'content_type'=>'pre_test', 'status'=>'approved']);
        $csv = "question,option_a,option_b,correct_answer\nInvalid question,Yes,No,Z";

        $this->actingAs($admin)->post(route('admin.content.quizzes.bulk-import', $course), [
            'subject_id'=>$subject->id, 'question_type'=>'pre_test',
            'csv_file'=>UploadedFile::fake()->createWithContent('questions.csv', $csv),
        ])->assertSessionHasErrors('csv_file');

        $this->assertDatabaseCount('quiz_questions', 0);
    }
}
