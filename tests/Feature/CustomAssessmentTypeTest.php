<?php

namespace Tests\Feature;

use App\Models\{Course, CourseBatch, CourseEnrollment, CustomAssessmentType, QuizAttempt, QuizQuestion, Subject, Subtopic, Topic, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomAssessmentTypeTest extends TestCase
{
    use RefreshDatabase;

    private function subject(Course $course, string $code): array
    {
        $subject = Subject::create(['course_id' => $course->id, 'subject_code' => $code, 'title' => $code, 'status' => 'approved']);
        $topic = Topic::create(['course_id' => $course->id, 'subject_id' => $subject->id, 'title' => 'Lessons '.$code, 'status' => 'approved']);
        return [$subject, $topic];
    }

    private function question(Course $course, Subject $subject, Topic $topic, CustomAssessmentType $type, array $changes = [])
    {
        return $this->postJson(route('admin.content.quizzes.store', $course), array_replace([
            'question_type' => 'custom:'.$type->id, 'subject_id' => $subject->id, 'topic_id' => $topic->id,
            'response_type' => 'single', 'question' => 'Question '.$subject->title, 'options' => ['A', 'B'], 'answer' => 0,
        ], $changes));
    }

    public function test_shared_catalog_is_admin_managed_and_visible_in_other_courses(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'assistant_admin', 'is_admin' => false]));
        $this->postJson(route('admin.custom-assessment-types.store'), ['name' => 'Diagnostic Test'])
            ->assertCreated()->assertJsonPath('type.name', 'Diagnostic Test');
        $this->postJson(route('admin.custom-assessment-types.store'), ['name' => '  DIAGNOSTIC   TEST  '])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson(route('admin.custom-assessment-types.store'), ['name' => 'Practice Test'])
            ->assertUnprocessable();
        $course = Course::create(['title' => 'Another course']);
        [$subject] = $this->subject($course, 'OTHER');
        $this->get(route('admin.content.quizzes', ['course' => $course->id, 'subject_id' => $subject->id]))
            ->assertOk()->assertSee('Diagnostic Test')->assertSee('Add custom assessment type')->assertSee('max-width:1000px', false);
        $this->actingAs(User::factory()->create(['role' => 'instructor', 'is_admin' => false]));
        $this->postJson(route('admin.custom-assessment-types.store'), ['name' => 'Instructor type'])->assertNotFound();
        $this->assertDatabaseCount('custom_assessment_types', 1);
    }

    public function test_question_sets_are_separate_per_subject_course_and_custom_type(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_admin' => true]));
        $type = CustomAssessmentType::create(['name' => 'Diagnostic', 'slug' => 'diagnostic']);
        $otherType = CustomAssessmentType::create(['name' => 'Mastery', 'slug' => 'mastery']);
        $course = Course::create(['title' => 'First course']);
        [$first, $firstTopic] = $this->subject($course, 'FIRST');
        [$second, $secondTopic] = $this->subject($course, 'SECOND');
        $otherCourse = Course::create(['title' => 'Second course']);
        [$third, $thirdTopic] = $this->subject($otherCourse, 'THIRD');
        $this->question($course, $first, $firstTopic, $type, ['question' => ''])->assertUnprocessable();
        $this->assertDatabaseCount('subtopics', 0);
        $this->question($course, $first, $secondTopic, $type)->assertUnprocessable()->assertJsonValidationErrors('topic_id');
        $this->question($course, $first, $thirdTopic, $type)->assertUnprocessable();
        $this->question($course, $first, $firstTopic, $type)->assertCreated();
        $this->question($course, $first, $firstTopic, $type, ['question' => 'Another first question'])->assertCreated();
        $this->question($course, $second, $secondTopic, $type)->assertCreated();
        $this->question($otherCourse, $third, $thirdTopic, $type)->assertCreated();
        $this->question($course, $first, $firstTopic, $otherType)->assertCreated();
        $this->assertDatabaseCount('subtopics', 4);
        $entries = Subtopic::orderBy('id')->get();
        $this->assertSame(2, $entries[0]->questions()->count());
        foreach ($entries->skip(1) as $entry) $this->assertSame(1, $entry->questions()->count());
        $this->assertSame($firstTopic->id, $entries[0]->topic_id);
        $this->assertSame($type->id, $entries[0]->custom_assessment_type_id);
        $this->assertSame('Diagnostic', $entries[0]->title);
        $this->assertSame('practice_test', $entries[0]->content_type);
        $this->get(route('admin.content.quizzes', ['course' => $course->id, 'subject_id' => $first->id]))
            ->assertOk()->assertSee('Another first question')->assertDontSee('Question SECOND')->assertDontSee('Question THIRD');
        $this->postJson(route('admin.content.quizzes.update', [$course->id, $entries[0]->questions()->first()->id]), [
            'question_type' => 'custom:'.$type->id, 'subject_id' => $first->id, 'topic_id' => $firstTopic->id,
            'response_type' => 'single', 'question' => 'Updated custom question', 'options' => ['A', 'B'], 'answer' => 0,
        ])->assertOk();
        $this->assertDatabaseCount('subtopics', 4);
    }

    public function test_learner_attempts_and_results_stay_separate_between_subjects(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_admin' => true]);
        $this->actingAs($admin);
        $type = CustomAssessmentType::create(['name' => 'Diagnostic', 'slug' => 'diagnostic']);
        $course = Course::create(['title' => 'Course', 'approval_status' => 'approved', 'is_published' => true]);
        [$first, $firstTopic] = $this->subject($course, 'FIRST');
        [$second, $secondTopic] = $this->subject($course, 'SECOND');
        $this->question($course, $first, $firstTopic, $type)->assertCreated();
        $this->question($course, $second, $secondTopic, $type)->assertCreated();
        $entries = Subtopic::orderBy('id')->get();
        $learner = User::factory()->create();
        $batch = CourseBatch::create(['course_id' => $course->id, 'name' => 'Batch', 'code' => 'CUSTOM-B1', 'status' => 'open']);
        CourseEnrollment::create(['user_id' => $learner->id, 'batch_id' => $batch->id, 'status' => 'active', 'enrolled_at' => now(), 'expires_at' => now()->addMonth()]);
        foreach ([$first, $second] as $subject) DB::table('subject_policy_acceptances')->insert(['user_id' => $learner->id, 'subject_id' => $subject->id, 'accepted_at' => now()]);
        $this->actingAs($learner);
        foreach ($entries as $index => $entry) {
            $base = "/api/courses/{$course->id}/subtopics/{$entry->id}/assessment";
            $this->getJson($base.'/questions')->assertOk()->assertJsonCount(1, 'questions')
                ->assertJsonPath('questions.0.id', $entry->questions()->first()->id)->assertJsonPath('attemptsUsed', 0);
            $this->postJson($base.'/submit', ['answers' => [$index]])->assertOk()->assertJsonPath('passed', $index === 0);
        }
        $this->assertSame(1, QuizAttempt::where('subtopic_id', $entries[0]->id)->count());
        $this->assertSame(1, QuizAttempt::where('subtopic_id', $entries[1]->id)->count());
        $this->assertTrue((bool) QuizAttempt::where('subtopic_id', $entries[0]->id)->first()->passed);
        $this->assertFalse((bool) QuizAttempt::where('subtopic_id', $entries[1]->id)->first()->passed);
    }

    public function test_custom_csv_import_is_validated_before_creating_an_assessment(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_admin' => true]));
        $type = CustomAssessmentType::create(['name' => 'Diagnostic', 'slug' => 'diagnostic']);
        $course = Course::create(['title' => 'Course']);
        [$subject, $topic] = $this->subject($course, 'CSV');
        $data = ['subject_id' => $subject->id, 'topic_id' => $topic->id, 'question_type' => 'custom:'.$type->id, 'response_type' => 'single'];
        $url = route('admin.content.quizzes.bulk-import', $course);
        $this->postJson($url, $data + ['csv_file' => UploadedFile::fake()->createWithContent('questions.csv', "question,option_a,option_b,correct_answer\nQuestion,A,B,Z")])->assertUnprocessable();
        $this->assertDatabaseCount('subtopics', 0);
        $this->postJson($url, $data + ['csv_file' => UploadedFile::fake()->createWithContent('questions.csv', "question,option_a,option_b,correct_answer\nQuestion,A,B,A")])->assertOk();
        $this->assertSame($type->id, QuizQuestion::first()->subtopic->custom_assessment_type_id);
        $this->postJson($url, array_replace($data, ['response_type' => 'grid', 'csv_file' => UploadedFile::fake()->createWithContent('questions.csv', file_get_contents(public_path('templates/matrix-questions-template.csv')))]))->assertOk();
        $this->assertDatabaseCount('subtopics', 1);
        $this->assertDatabaseCount('quiz_questions', 2);
        $this->assertSame($type->id, QuizQuestion::latest('id')->first()->subtopic->custom_assessment_type_id);
    }

    public function test_all_question_types_can_be_saved_using_only_subject_and_assessment_type(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_admin' => true]));
        $course = Course::create(['title' => 'Subject bank']);
        [$subject] = $this->subject($course, 'BANK');
        [$otherSubject] = $this->subject($course, 'OTHER');
        $custom = CustomAssessmentType::create(['name' => 'Diagnostic', 'slug' => 'diagnostic']);
        $types = ['quiz', 'pre_test', 'post_test', 'subtopic_assessment', 'custom:'.$custom->id];
        foreach ($types as $type) {
            $data = ['subject_id' => $subject->id, 'question_type' => $type, 'response_type' => 'single', 'question' => 'Bank '.$type, 'options' => ['A', 'B'], 'answer' => 0];
            for ($i = 0; $i < 2; $i++) $this->postJson(route('admin.content.quizzes.store', $course), $data)->assertCreated();
            $questions = QuizQuestion::latest('id')->take(2)->get();
            $this->assertSame($questions[0]->topic_id, $questions[1]->topic_id);
            $this->assertSame($questions[0]->subtopic_id, $questions[1]->subtopic_id);
            $this->assertSame($subject->id, $questions[0]->topic->subject_id);
            $this->postJson(route('admin.content.quizzes.store', $course), array_replace($data, ['subject_id' => $otherSubject->id]))->assertCreated();
            $other = QuizQuestion::latest('id')->first();
            $this->assertSame($otherSubject->id, $other->topic->subject_id);
            $this->assertNotSame($questions[0]->topic_id, $other->topic_id);
        }
        $this->assertDatabaseCount('quiz_questions', 15);
        $this->get(route('admin.content.quizzes', ['course' => $course->id, 'subject_id' => $subject->id]))->assertOk()
            ->assertDontSee('label for="q_scope"', false)->assertDontSee('label for="q_assessment_item"', false)
            ->assertDontSee('label for="bulk_topic_id"', false)->assertSee('name="subject_id"', false);
    }

    public function test_subject_only_csv_creates_no_links_until_all_rows_are_valid(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_admin' => true]));
        $course = Course::create(['title' => 'Subject import']);
        [$subject] = $this->subject($course, 'IMPORT');
        $data = ['subject_id' => $subject->id, 'question_type' => 'post_test', 'response_type' => 'single'];
        $url = route('admin.content.quizzes.bulk-import', $course);
        $this->postJson($url, $data + ['csv_file' => UploadedFile::fake()->createWithContent('questions.csv', "question,option_a,option_b,correct_answer\nGood,A,B,A\nBad,A,B,Z")])->assertUnprocessable();
        $this->assertDatabaseCount('subtopics', 0);
        $this->assertDatabaseCount('quiz_questions', 0);
        $this->postJson($url, $data + ['csv_file' => UploadedFile::fake()->createWithContent('questions.csv', "question,option_a,option_b,correct_answer\nGood,A,B,A")])->assertOk();
        $question = QuizQuestion::first();
        $this->assertSame($subject->id, $question->topic->subject_id);
        $this->assertSame('post_test', $question->subtopic->content_type);
    }

    public function test_custom_content_uses_the_subject_bank_and_keeps_other_subjects_out(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_admin' => true]);
        $this->actingAs($admin);
        $type = CustomAssessmentType::create(['name' => 'Diagnostic', 'slug' => 'diagnostic']);
        $otherType = CustomAssessmentType::create(['name' => 'Mastery', 'slug' => 'mastery']);
        $course = Course::create(['title' => 'Course', 'approval_status' => 'approved', 'is_published' => true]);
        [$subject, $topic] = $this->subject($course, 'CONTENT');
        [$otherSubject, $otherTopic] = $this->subject($course, 'OTHER-CONTENT');
        $data = ['question_type' => 'custom:'.$type->id, 'subject_id' => $subject->id, 'response_type' => 'single', 'question' => 'Own bank question', 'options' => ['A', 'B'], 'answer' => 0];
        $this->postJson(route('admin.content.quizzes.store', $course), $data)->assertCreated();
        $ownQuestion = QuizQuestion::first();
        $this->postJson(route('admin.content.quizzes.store', $course), array_replace($data, ['subject_id' => $otherSubject->id, 'question' => 'Other subject question']))->assertCreated();
        $this->postJson(route('admin.content.quizzes.store', $course), array_replace($data, ['question_type' => 'custom:'.$otherType->id, 'question' => 'Other type question']))->assertCreated();
        $url = route('admin.content.subtopics.store', $course);
        $content = ['topic_id' => $topic->id, 'content_type' => 'custom:'.$type->id, 'instructions' => 'Answer all questions.', 'maximum_attempts' => 2];
        $this->postJson($url, $content)->assertOk();
        $entry = Subtopic::where('topic_id', $topic->id)->firstOrFail();
        $this->assertSame($type->id, $entry->custom_assessment_type_id);
        $this->assertSame('Diagnostic', $entry->title);
        $this->assertSame('practice_test', $entry->content_type);
        $this->assertSame(0, $entry->questions()->count());
        $this->assertSame([$ownQuestion->id], $entry->questionBank()->pluck('id')->all());
        $this->postJson($url, $content)->assertUnprocessable()->assertJsonValidationErrors('content_type');
        $updateUrl = route('admin.content.subtopics.update', [$course->id, $entry->id]);
        $this->postJson($updateUrl, array_replace($content, ['maximum_attempts' => 3]))->assertOk();
        $this->assertSame(3, (int) $entry->refresh()->maximum_attempts);
        $this->postJson($updateUrl, array_replace($content, ['content_type' => 'custom:'.$otherType->id]))->assertUnprocessable();
        $this->assertSame($type->id, $entry->refresh()->custom_assessment_type_id);
        $this->postJson($url, array_replace($content, ['topic_id' => $otherTopic->id, 'content_type' => 'custom:999999']))->assertUnprocessable();
        $this->get(route('admin.content.topics', ['course' => $course->id, 'subject_id' => $subject->id]))->assertOk()
            ->assertSee('value="custom:'.$type->id.'"', false)->assertSee('data-custom-type-id="'.$type->id.'"', false);
        $this->getJson(route('admin.content.subtopics.preview.questions', [$course->id, $entry->id]))->assertOk()
            ->assertJsonCount(1, 'questions')->assertJsonPath('questions.0.id', $ownQuestion->id);
        $this->get(route('admin.content.quizzes', ['course' => $course->id, 'subject_id' => $subject->id]))->assertOk()
            ->assertViewHas('assessmentSets', fn ($sets) => (int) $sets->getCollection()->firstWhere('id', $entry->id)->question_count === 1);
        $learner = User::factory()->create();
        $batch = CourseBatch::create(['course_id' => $course->id, 'name' => 'Content Batch', 'code' => 'CONTENT-B1', 'status' => 'open']);
        CourseEnrollment::create(['user_id' => $learner->id, 'batch_id' => $batch->id, 'status' => 'active', 'enrolled_at' => now(), 'expires_at' => now()->addMonth()]);
        DB::table('subject_policy_acceptances')->insert(['user_id' => $learner->id, 'subject_id' => $subject->id, 'accepted_at' => now()]);
        $this->actingAs($learner)->getJson("/api/courses/{$course->id}/subtopics/{$entry->id}/assessment/questions")
            ->assertOk()->assertJsonCount(1, 'questions')->assertJsonPath('questions.0.id', $ownQuestion->id)->assertJsonPath('title', 'Diagnostic');
        $this->postJson("/api/courses/{$course->id}/subtopics/{$entry->id}/assessment/submit", ['answers' => [0]])->assertOk()->assertJsonPath('passed', true);
        $this->assertSame(1, QuizAttempt::where('subtopic_id', $entry->id)->count());
    }
}
