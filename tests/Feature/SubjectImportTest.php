<?php

namespace Tests\Feature;

use App\Models\{Course, Subject, Topic, Subtopic, QuizQuestion, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubjectImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_subject_options_are_loaded_only_for_the_selected_course(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin', 'is_admin'=>true]));
        $target = Course::create(['title'=>'Target']);
        $source = Course::create(['title'=>'Source']);
        $other = Course::create(['title'=>'Other']);
        $subject = Subject::create(['course_id'=>$source->id, 'subject_code'=>'S1', 'title'=>'Selected subject']);
        Subject::create(['course_id'=>$other->id, 'subject_code'=>'O1', 'title'=>'Other subject']);
        $url = route('admin.content.subjects.import-options', $target->id);
        $this->getJson($url.'?source_course_id='.$source->id)->assertOk()->assertJsonCount(1, 'subjects')->assertJsonPath('subjects.0.id', $subject->id);
        $this->getJson($url.'?source_course_id='.$target->id)->assertUnprocessable();
        $this->getJson($url.'?source_course_id=999999')->assertUnprocessable();
        $empty = Course::create(['title'=>'Empty']);
        $this->getJson($url.'?source_course_id='.$empty->id)->assertOk()->assertJsonCount(0, 'subjects');
        $this->postJson(route('admin.content.subjects.import', $target->id), ['source_course_id'=>$other->id, 'source_subject_id'=>$subject->id, 'subject_code'=>'NEW', 'title'=>'Copy'])->assertUnprocessable();
        $this->actingAs(User::factory()->create())->getJson($url.'?source_course_id='.$source->id)->assertNotFound();
    }

    public function test_import_copies_only_selected_subject_and_its_content(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role'=>'admin', 'is_admin'=>true]));
        $source = Course::create(['title'=>'Source']);
        $destination = Course::create(['title'=>'Destination']);
        $subject = Subject::create(['course_id'=>$source->id, 'subject_code'=>'N1', 'title'=>'Nursing', 'status'=>'approved', 'is_active'=>false]);
        $topic = Topic::create(['course_id'=>$source->id, 'subject_id'=>$subject->id, 'title'=>'Care']);
        Storage::disk('public')->put('documentation/care.pdf', 'pdf');
        Storage::disk('public')->put('question-images/care.png', 'image');
        $subtopic = Subtopic::create(['topic_id'=>$topic->id, 'title'=>'Post-test', 'content_type'=>'post_test', 'documentation_path'=>'/storage/documentation/care.pdf', 'assessment_enabled'=>false]);
        QuizQuestion::create(['course_id'=>$source->id, 'topic_id'=>$topic->id, 'subtopic_id'=>$subtopic->id, 'question'=>'Which?', 'options'=>['A','B'], 'answer'=>0, 'image_path'=>'question-images/care.png']);
        $other = Subject::create(['course_id'=>$source->id, 'subject_code'=>'OTHER', 'title'=>'Other']);
        Topic::create(['course_id'=>$source->id, 'subject_id'=>$other->id, 'title'=>'Do not copy']);
        $url = route('admin.content.subjects.import', $destination->id);
        $this->post($url, ['source_subject_id'=>$subject->id, 'subject_code'=>'NEW', 'title'=>'Imported Nursing'])->assertRedirect(route('admin.content.subjects', $destination->id));
        $copy = Subject::where('course_id', $destination->id)->firstOrFail();
        $this->assertSame('NEW', $copy->subject_code);
        $this->assertFalse($copy->is_active);
        $this->assertSame('approved', $copy->status);
        $newTopic = Topic::where('subject_id', $copy->id)->sole();
        $newSubtopic = Subtopic::where('topic_id', $newTopic->id)->sole();
        $this->assertFalse($newSubtopic->assessment_enabled);
        $this->assertNotSame($subtopic->documentation_path, $newSubtopic->documentation_path);
        Storage::disk('public')->assertExists(substr($newSubtopic->documentation_path, 9));
        $question = QuizQuestion::where('course_id', $destination->id)->sole();
        $this->assertSame($newSubtopic->id, $question->subtopic_id);
        $this->assertMatchesRegularExpression('#^question-images/imported/[a-zA-Z0-9_.-]+$#', $question->image_path);
        Storage::disk('public')->assertExists($question->image_path);
        $this->assertSame(2, Subject::where('course_id', $source->id)->count());
        $this->assertDatabaseCount('quiz_attempts', 0);
        $this->postJson($url, ['source_subject_id'=>$subject->id, 'subject_code'=>'NEW', 'title'=>'Duplicate'])->assertUnprocessable();
        $this->postJson($url, ['source_subject_id'=>$copy->id, 'subject_code'=>'BAD', 'title'=>'Same course'])->assertUnprocessable();
        $this->get(route('admin.content.subjects', $destination->id))->assertOk()->assertSee('Import Subject');
    }

    public function test_missing_files_roll_back_import_and_clean_up_copies(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role'=>'admin', 'is_admin'=>true]));
        $source = Course::create(['title'=>'Source']);
        $target = Course::create(['title'=>'Target']);
        $subject = Subject::create(['course_id'=>$source->id, 'subject_code'=>'S', 'title'=>'Source']);
        $topic = Topic::create(['course_id'=>$source->id, 'subject_id'=>$subject->id, 'title'=>'Topic']);
        Storage::disk('public')->put('docs/exists.pdf', 'pdf');
        Subtopic::create(['topic_id'=>$topic->id, 'title'=>'Missing', 'content_type'=>'subtopic', 'documentation_path'=>'/storage/docs/exists.pdf', 'video_path'=>'missing.mp4']);
        $url = route('admin.content.subjects.import', $target->id);
        $this->postJson($url, ['source_subject_id'=>$subject->id, 'subject_code'=>'NEW', 'title'=>'Copy'])->assertUnprocessable();
        $this->assertSame(0, Subject::where('course_id', $target->id)->count());
        $this->assertSame(['docs/exists.pdf'], Storage::disk('public')->allFiles());
        $this->actingAs(User::factory()->create())->postJson($url, [])->assertNotFound();
    }
}
