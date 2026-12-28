<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\QuizQuestion;
use App\Models\QuizAttempt;
use App\Models\Voucher;
use App\Models\Certificate;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Subtopic;
use App\Models\Topic;
use App\Models\UserProgress;
use App\Models\CourseEnrollment;
use App\Models\CourseBatch;
use Carbon\Carbon;
use App\Services\AssessmentQuestionSelector;

class ExamController extends Controller
{
    private function activeBatch(int $userId, int $courseId): CourseBatch
    {
        return CourseBatch::forCourse($courseId)->when(request()->filled('batch_id'), fn ($query)=>$query->whereKey(request()->integer('batch_id')))->whereHas('enrollments', fn ($query) => $query->where('user_id', $userId)->where('status', 'active')->where(fn ($active) => $active->whereNull('expires_at')->orWhere('expires_at', '>', now())))->firstOrFail();
    }

    private function mockExamAttemptMessage(int $userId, Course $course): ?string
    {
        $attempts = QuizAttempt::where('user_id', $userId)
            ->where('course_id', $course->id)
            ->where('assessment_type', 'final');
        if ((clone $attempts)->where('passed', true)->exists()) {
            return 'You already passed this Mock Exam. Your certificate is now available.';
        }
        $limit = $course->mock_exam_maximum_attempts;
        if ($limit !== null && (clone $attempts)->count() >= (int) $limit) {
            return 'You have used all allowed attempts for this Mock Exam.';
        }
        return null;
    }

    private function subtopicAssessment(Course $course, int $subtopicId): Subtopic
    {
        return Subtopic::whereHas('topic', fn ($query) => $query->where('course_id', $course->id)->learnerVisibleSubject())
            ->learnerVisible()->where('content_type', '!=', 'subtopic')->findOrFail($subtopicId);
    }

    private function allowedAttempts(Subtopic $item): ?int
    {
        if ($item->content_type === 'pre_test') return 1;
        return in_array($item->content_type, ['post_test', 'practice_test', 'mock_exam'], true) ? $item->maximum_attempts : null;
    }

    private function hasCompletedPreTest(int $userId, Subtopic $item): bool
    {
        $subjectId = $item->topic->subject_id;
        $hasPreTest=Subtopic::learnerVisible()->where('status','approved')->where('content_type','pre_test')
            ->whereHas('topic', fn ($query) => $query->where('course_id',$item->topic->course_id)->where('subject_id',$subjectId)->where('status','approved'))->exists();
        if(!$hasPreTest)return $this->policyTopicComplete($userId,$item);
        $batch = $this->activeBatch($userId, (int) $item->topic->course_id);
        return QuizAttempt::where('user_id', $userId)
            ->where('batch_id', $batch->id)
            ->where('assessment_type', 'pre_test')
            ->whereNotNull('points_earned')
            ->whereNotNull('points_possible')
            ->whereHas('topic', fn ($query) => $query->where('subject_id', $subjectId))
            ->exists();
    }

    private function courseMockPrerequisitesComplete(int $userId, int $courseId): bool
    {
        $topics = Topic::where('course_id', $courseId)
            ->where('status', 'approved')
            ->whereHas('subject', fn ($query) => $query->learnerVisible())
            ->with(['subtopics' => fn ($query) => $query->learnerVisible()->where('status', 'approved')->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();
        $hasRequiredContent = false;

        foreach ($topics as $topic) {
            if (!app(\App\Services\SubjectPolicy::class)->accepted($userId, $topic->subject_id)) return false;
            $unlockedIndex = (int) UserProgress::where('user_id', $userId)
                ->where('topic_id', $topic->id)
                ->value('max_unlocked_index');
            $flatIndex = 0;

            foreach ($topic->subtopics as $subtopic) {
                if ($subtopic->content_type === 'zoom_link') {
                    $hasRequiredContent = true;
                    if ($flatIndex >= $unlockedIndex) return false;
                    $flatIndex++;
                    continue;
                }
                if ($subtopic->content_type !== 'subtopic') {
                    if ($subtopic->content_type === 'mock_exam') continue;
                    $hasRequiredContent = true;
                    $hasScoredAttempt = QuizAttempt::where('user_id', $userId)
                        ->where('subtopic_id', $subtopic->id)
                        ->whereNotNull('points_earned')
                        ->whereNotNull('points_possible')
                        ->exists();
                    if ($flatIndex >= $unlockedIndex || ! $hasScoredAttempt) return false;
                    $flatIndex++;
                    continue;
                }

                $hasDocument = filled($subtopic->documentation_path);
                $hasVideo = filled($subtopic->video_url) || filled($subtopic->video_path);
                $hasText = filled($subtopic->instructions);
                if ($hasText) {
                    $hasRequiredContent = true;
                    if ($flatIndex >= $unlockedIndex) return false;
                    $flatIndex++;
                }
                if ($hasDocument) {
                    $hasRequiredContent = true;
                    if ($flatIndex >= $unlockedIndex) return false;
                    $flatIndex++;
                }
                if ($hasVideo) {
                    $hasRequiredContent = true;
                    if ($flatIndex >= $unlockedIndex) return false;
                    $flatIndex++;
                }
                if (! $hasDocument && ! $hasVideo && ! $hasText) $flatIndex++;
            }
        }

        return $hasRequiredContent;
    }

    private function mockPrerequisitesComplete(int $userId, Subtopic $mockExam): bool
    {
        return $this->courseMockPrerequisitesComplete($userId, (int) $mockExam->topic->course_id);
    }

    private function assessmentPrerequisiteMessage(int $userId, Subtopic $item): ?string
    {
        if ($item->topic->isPolicyPrerequisite() && !in_array($item->content_type, ['pre_test', 'mock_exam'], true)) return null;
        if (!app(\App\Services\SubjectPolicy::class)->accepted($userId, $item->topic->subject_id)) {
            return 'Read and accept this subject’s End User Agreement first.';
        }
        if ($item->content_type === 'pre_test') {
            if (! $this->policyTopicComplete($userId, $item)) {
                return 'Complete the Policy / End User Agreement topic before opening the Pre-test.';
            }
            return null;
        }
        if (! $this->hasCompletedPreTest($userId, $item)) {
            return 'Complete the Pre-test before opening this assessment.';
        }
        if ($item->content_type === 'mock_exam' && ! $this->mockPrerequisitesComplete($userId, $item)) {
            return 'Complete every subject at 100% before opening the Mock Exam.';
        }
        return null;
    }

    private function policyTopicComplete(int $userId, Subtopic $preTest): bool
    {
        return app(\App\Services\SubjectPolicy::class)->accepted($userId, $preTest->topic->subject_id);
    }

    public function questionImage(QuizQuestion $question)
    {
        $path = $question->image_path;
        abort_unless(is_string($path) && preg_match('#\Aquestion-images/(?:imported/)?[a-zA-Z0-9_.-]+\z#', $path) && !str_contains($path, '..'), 404);
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        abort_unless($disk->exists($path), 404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true), 404);

        return $disk->response($path, null, ['Content-Type'=>$mime, 'Cache-Control'=>'private, no-cache', 'X-Content-Type-Options'=>'nosniff']);
    }

    private function previewAssessment(int $course, \App\Models\Subtopic $subtopic)
    {
        abort_unless((int) $subtopic->topic?->course_id === $course && in_array($subtopic->content_type, ['pre_test', 'post_test', 'practice_test', 'mock_exam'], true), 404);
        return $subtopic->questionBank()->whereIn('question_type', ['subtopic_assessment', $subtopic->content_type])->where('status', 'approved');
    }

    public function previewSubtopicQuestions(int $course, \App\Models\Subtopic $subtopic)
    {
        $questions = app(AssessmentQuestionSelector::class)->select($this->previewAssessment($course, $subtopic), min(200, $subtopic->assessment_question_count ?: 200));
        return response()->json(['questions'=>$questions->map(fn ($q) => [
            'id'=>$q->id, 'question'=>$q->question, 'imageUrl'=>$q->imageUrl(), 'imagePosition'=>$q->image_position ?? 'before', 'referenceText'=>$q->referenceText(),
            'options'=>$q->options, 'responseType'=>$q->response_type, 'responseConfig'=>$q->learnerResponseConfig(), 'maximumPoints'=>(float) $q->maximum_points,
        ]), 'timeLimitMinutes'=>$subtopic->assessment_time_limit_minutes])->header('Cache-Control', 'private, no-store');
    }

    public function scoreSubtopicPreview(Request $request, int $course, \App\Models\Subtopic $subtopic)
    {
        $query = $this->previewAssessment($course, $subtopic);
        $data = $request->validate(['ids'=>'required|array|min:1|max:200', 'ids.*'=>'required|integer|distinct', 'answers'=>'present|array|max:200']);
        $questions = $query->whereIn('id', $data['ids'])->get()->keyBy('id');
        abort_unless($questions->count() === count($data['ids']), 422, 'The preview questions have changed. Start the preview again.');
        $earned = $possible = 0;
        $review = [];
        foreach ($data['ids'] as $index => $id) {
            $question = $questions[$id];
            $answer = $data['answers'][$index] ?? null;
            $grade = $question->gradeAnswer($answer);
            $earned += $grade['earned'];
            $possible += $grade['possible'];
            $review[] = ['question'=>$question->question, 'imageUrl'=>$question->imageUrl(), 'imagePosition'=>$question->image_position ?? 'before', 'referenceText'=>$question->referenceText(),
                'learnerAnswer'=>$question->formatAnswerForReview($answer), 'correctAnswer'=>$question->correctAnswerForReview(), 'rationale'=>$question->rationale, 'rationaleVideoUrl'=>$question->rationale_video_url, 'correct'=>$grade['correct']];
        }
        return response()->json(['score'=>$earned, 'total'=>$possible, 'questions'=>$review,
            'passed'=>$possible > 0 && ($earned / $possible) * 100 >= ($subtopic->passing_percentage ?? 80)])->header('Cache-Control', 'private, no-store');
    }

    public function getSubtopicQuestions(Request $request, $courseId, $subtopicId)
    {
        $user = Auth::user();
        $course = Course::findOrFail($courseId);
        if (!$user->hasActiveEnrollment((int) $course->id)) return response()->json(['success' => false, 'message' => 'An active enrollment is required.'], 403);
        $item = $this->subtopicAssessment($course, (int) $subtopicId);
        $batch = $this->activeBatch($user->id, $course->id);
        if ($message = $this->assessmentPrerequisiteMessage($user->id, $item)) return response()->json(['success' => false, 'message' => $message], 403);
        $used = QuizAttempt::where('user_id', $user->id)->where('course_id',$course->id)->where('batch_id',$batch->id)->where('subtopic_id', $item->id)->count();
        $limit = $this->allowedAttempts($item);
        if ($limit !== null && $used >= $limit) return response()->json(['success' => false, 'message' => 'You have used all allowed attempts for this assessment.'], 422);
        // Generate a fresh database-randomized order for every new attempt, then
        // keep that exact order in the session for reliable scoring and review.
        $questionQuery = $item->questionBank()
            ->whereIn('question_type', ['subtopic_assessment', $item->content_type])
            ->where('status', 'approved');
        $previous = QuizAttempt::where('user_id', $user->id)->where('course_id', $course->id)->where('batch_id', $batch->id)->where('subtopic_id', $item->id)->latest('id')->first();
        $retake = app(\App\Services\AssessmentRetake::class);
        if ($request->boolean('retake_options')) return response()->json(['success' => true, 'requiresAccessPassword'=>(bool) $item->assessment_requires_password] + $retake->options($questionQuery, $previous))->header('Cache-Control', 'private, no-store');
        if ($item->assessment_requires_password) {
            $request->validate(['access_password'=>'nullable|string|max:128']);
            if (!$request->isMethod('post') || !$item->assessment_password_hash || !\Illuminate\Support\Facades\Hash::check((string) $request->input('access_password', ''), $item->assessment_password_hash)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['access_password'=>'Enter the correct test access password to start this assessment.']);
            }
        }
        $questions = $retake->select($questionQuery, $item->assessment_question_count, $previous, (string) $request->query('retake_mode', 'new'));
        $behavior = app(\App\Services\AssessmentSettings::class);
        $rules = $behavior->rules($item);
        if (!$rules['shuffle_questions'] && $request->query('retake_mode') !== 'same') $questions = $questions->sortBy('id')->values();
        $maps = [];
        $payload = $questions->map(function ($q) use ($behavior,$rules,&$maps) { return $behavior->payload($q,$rules,$maps); });
        session()->put("subtopic_exam_delivery_{$user->id}_{$batch->id}_{$item->id}", ['rules'=>$rules,'maps'=>$maps]);
        if ($questions->isEmpty()) return response()->json(['success' => false, 'message' => 'No approved questions are available for this assessment.'], 422);
        session()->put("subtopic_exam_{$user->id}_{$batch->id}_{$item->id}", $questions->pluck('id')->all());
        session()->put("subtopic_exam_deadline_{$user->id}_{$batch->id}_{$item->id}", $item->assessment_time_limit_minutes ? now()->addMinutes((int) $item->assessment_time_limit_minutes)->timestamp : null);
        return response()->json(['success' => true, 'rules'=>$rules, 'title' => $item->title, 'questions' => $payload, 'attemptsUsed' => $used, 'maximumAttempts' => $limit, 'timeLimitMinutes' => $item->assessment_time_limit_minutes ? (int) $item->assessment_time_limit_minutes : null]);
    }

    public function submitSubtopic(Request $request, $courseId, $subtopicId)
    {
        $request->validate(['answers' => 'required|array']);
        $user = Auth::user();
        $course = Course::findOrFail($courseId);
        if (!$user->hasActiveEnrollment((int) $course->id)) return response()->json(['success' => false, 'message' => 'An active enrollment is required.'], 403);
        $item = $this->subtopicAssessment($course, (int) $subtopicId);
        $batch = $this->activeBatch($user->id, $course->id);
        if ($message = $this->assessmentPrerequisiteMessage($user->id, $item)) return response()->json(['success' => false, 'message' => $message], 403);
        $used = QuizAttempt::where('user_id', $user->id)->where('course_id',$course->id)->where('batch_id',$batch->id)->where('subtopic_id', $item->id)->count();
        $limit = $this->allowedAttempts($item);
        if ($limit !== null && $used >= $limit) return response()->json(['success' => false, 'message' => 'You have used all allowed attempts for this assessment.'], 422);
        $ids = session()->pull("subtopic_exam_{$user->id}_{$batch->id}_{$item->id}", []);
        $deadline = session()->pull("subtopic_exam_deadline_{$user->id}_{$batch->id}_{$item->id}");
        if (!$ids) return response()->json(['success' => false, 'message' => 'No active assessment session found.'], 400);
        if ($deadline && now()->timestamp > ((int) $deadline + 30)) return response()->json(['success' => false, 'message' => 'The time limit for this assessment has expired.'], 422);
        $questions = QuizQuestion::whereIn('id', $ids)->get()->keyBy('id');
        $behavior = app(\App\Services\AssessmentSettings::class);
        $delivery = session()->pull("subtopic_exam_delivery_{$user->id}_{$batch->id}_{$item->id}", []);
        $rules = $delivery['rules'] ?? $behavior->rules($item);
        $score = 0; $earned = 0.0; $possible = 0.0; $incorrectQuestions = []; $reviewQuestions = [];
        foreach ($ids as $index => $id) {
            if ($question = $questions->get($id)) {
                $submitted = $request->input("answers.$index");
                $submitted = $behavior->originalAnswer($question,$submitted,$delivery['maps'] ?? []);
                $grade = $question->gradeAnswer($submitted);
                $earned += $grade['earned']; $possible += $grade['possible'];
                $reviewItem = ['questionId'=>$question->id,'question'=>$question->question,'referenceText'=>$question->referenceText(),'imageUrl'=>$question->imageUrl(),'imagePosition'=>$question->image_position ?? 'before','learnerAnswer'=>$question->formatAnswerForReview($submitted),'correctAnswer'=>$question->correctAnswerForReview(),'rationale'=>$question->rationale ?: 'No rationale was provided.','rationaleVideoUrl'=>$question->rationale_video_url,'correct'=>(bool)$grade['correct']];
                $reviewQuestions[] = $reviewItem;
                if ($grade['correct']) $score++; else $incorrectQuestions[] = $reviewItem;
            }
        }
        $passingRatio = ((float) ($item->passing_percentage ?? 80)) / 100;
        $passed = $possible > 0 && ($earned / $possible) >= $passingRatio;
        $attempt = QuizAttempt::create(['user_id'=>$user->id,'course_id'=>$course->id,'batch_id'=>$batch->id,'topic_id'=>$item->topic_id,'subtopic_id'=>$item->id,'assessment_type'=>$item->content_type,'score'=>$score,'total'=>count($ids),'points_earned'=>$earned,'points_possible'=>$possible,'passed'=>$passed,'review_data'=>$reviewQuestions]);
        return response()->json($behavior->result(['success'=>true,'passed'=>$passed,'resultMessage'=>$passed ? $item->assessment_pass_message : $item->assessment_fail_message,'score'=>$earned,'total'=>$possible,'attemptsUsed'=>$used+1,'maximumAttempts'=>$limit,'questions'=>\App\Models\QuestionFlag::reviewQuestions($attempt, 'assessment'),'incorrectQuestions'=>$incorrectQuestions],$rules));
    }

    public function checkAssessmentProgress(Request $request, $courseId, $subtopicId = null)
    {
        $request->validate(['answers'=>'required|array|min:1|max:5000']);
        $user = Auth::user();
        $course = Course::findOrFail($courseId);
        abort_unless($user->hasActiveEnrollment((int)$courseId),403);
        if ($subtopicId !== null) {
            $item = $this->subtopicAssessment($course,(int)$subtopicId);
            $batch = $this->activeBatch($user->id,(int)$courseId);
            $prefix = "subtopic_exam_{$user->id}_{$batch->id}_{$item->id}";
            $ids = session()->get($prefix,[]);
            $delivery = session()->get("subtopic_exam_delivery_{$user->id}_{$batch->id}_{$item->id}",[]);
            $deadline = session()->get("subtopic_exam_deadline_{$user->id}_{$batch->id}_{$item->id}");
            $passing = (float)($item->passing_percentage ?? 80);
        } else {
            $ids = session()->get("exam_questions_{$user->id}_{$courseId}",[]);
            $delivery = session()->get("exam_delivery_{$user->id}_{$courseId}",[]);
            $deadline = session()->get("exam_deadline_{$user->id}_{$courseId}");
            $passing = session()->get("exam_type_{$user->id}_{$courseId}") === 'final' ? (float)($course->mock_exam_passing_percentage ?? 80) : 80;
        }
        abort_unless($ids && count($request->answers) <= count($ids) && (!$deadline || now()->timestamp <= $deadline + 30),422,'No active assessment session.');
        $rules = $delivery['rules'] ?? [];
        abort_unless($rules['abandon_if_cannot_pass'] ?? false,403);
        $questions = QuizQuestion::whereIn('id',$ids)->get()->keyBy('id');
        $earned = $possible = $remaining = 0.0;
        $behavior = app(\App\Services\AssessmentSettings::class);
        foreach ($ids as $index=>$id) {
            $question = $questions->get($id);
            if (!$question) continue;
            $max = (float)($question->maximum_points ?? 1); $possible += $max;
            if ($index >= count($request->answers)) { $remaining += $max; continue; }
            $grade = $question->gradeAnswer($behavior->originalAnswer($question,$request->answers[$index] ?? null,$delivery['maps'] ?? []));
            $earned += $grade['earned'];
        }
        return response()->json(['success'=>true,'cannotPass'=>$possible > 0 && ($earned+$remaining)/$possible < $passing/100])->header('Cache-Control','private, no-store');
    }

    public function getQuestions(Request $request, $courseId)
    {
        $type = $request->query('type', 'final');
        $user = Auth::user();
        
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        if (!in_array($type, ['mid', 'final'], true)) {
            return response()->json(['success' => false, 'message' => 'Invalid exam type.'], 422);
        }

        if (! $user->hasActiveEnrollment((int) $courseId)) {
            return response()->json(['success' => false, 'message' => 'Please subscribe to this course before taking its assessments.'], 403);
        }

        if ($type === 'final' && ! $this->courseMockPrerequisitesComplete($user->id, (int) $courseId)) {
            return response()->json(['success' => false, 'message' => 'Complete every subject at 100% before opening the Mock Exam.'], 403);
        }
        if ($type === 'final' && ($message = $this->mockExamAttemptMessage($user->id, Course::findOrFail($courseId)))) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        $questionQuery = QuizQuestion::where('course_id', $courseId)
            ->where('question_type', $type === 'mid' ? 'midterm' : 'final')
            ->where('status', 'approved');
        $questionLimit = $type === 'final' ? Course::findOrFail($courseId)->mock_exam_question_count : null;
        $batch = $this->activeBatch($user->id, (int) $courseId);
        $previous = QuizAttempt::where('user_id', $user->id)->where('course_id', $courseId)->where('batch_id', $batch->id)->whereNull('subtopic_id')->where('assessment_type', $type === 'mid' ? 'midterm' : 'final')->latest('id')->first();
        $retake = app(\App\Services\AssessmentRetake::class);
        if ($request->boolean('retake_options')) return response()->json(['success' => true] + $retake->options($questionQuery, $previous));
        $questions = $retake->select($questionQuery, $questionLimit, $previous, (string) $request->query('retake_mode', 'new'));
        $behavior = app(\App\Services\AssessmentSettings::class);
        $rules = $behavior->rules(Course::findOrFail($courseId));
        if (!$rules['shuffle_questions'] && $request->query('retake_mode') !== 'same') $questions = $questions->sortBy('id')->values();
        $maps = [];
        $formatted = $questions->map(function ($q) use ($behavior,$rules,&$maps) { return $behavior->payload($q,$rules,$maps); });
        session()->put("exam_delivery_{$user->id}_{$courseId}",['rules'=>$rules,'maps'=>$maps]);

        if ($questions->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No approved ' . ($type === 'mid' ? 'midterm' : 'final exam') . ' questions are available.',
            ], 422);
        }

        session()->put('exam_questions_' . $user->id . '_' . $courseId, $questions->pluck('id')->toArray());
        session()->put('exam_type_' . $user->id . '_' . $courseId, $type);
        $timeLimit = $type === 'final' ? Course::findOrFail($courseId)->mock_exam_time_limit_minutes : null;
        session()->put('exam_deadline_' . $user->id . '_' . $courseId, $timeLimit ? now()->addMinutes((int) $timeLimit)->timestamp : null);

        return response()->json([
            'success' => true,
            'rules'=>$rules,
            'questions' => $formatted,
            'timeLimitMinutes' => $timeLimit ? (int) $timeLimit : null,
        ]);
    }

    public function submit(Request $request, $courseId)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 401);
        }

        $request->validate([
            'answers' => 'required|array'
        ]);

        $type = session()->get('exam_type_' . $user->id . '_' . $courseId, 'final');
        $course = Course::findOrFail($courseId);
        if ($type === 'final' && ! $this->courseMockPrerequisitesComplete($user->id, (int) $courseId)) {
            return response()->json(['success' => false, 'message' => 'Complete every subject at 100% before submitting the Mock Exam.'], 403);
        }
        if ($type === 'final' && ($message = $this->mockExamAttemptMessage($user->id, $course))) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }
        
        if ($type === 'final') {
            if (! $user->hasActiveEnrollment((int) $courseId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'An active enrollment in this course is required to submit its final examination.'
                ], 400);
            }
        }

        $userAnswers = $request->input('answers');
        $questionIds = session()->get('exam_questions_' . $user->id . '_' . $courseId, []);
        $deadline = session()->pull('exam_deadline_' . $user->id . '_' . $courseId);
        
        if (empty($questionIds)) {
             return response()->json(['success' => false, 'message' => 'No active exam session found.'], 400);
        }
        if ($deadline && now()->timestamp > ((int) $deadline + 30)) {
            session()->forget(['exam_questions_' . $user->id . '_' . $courseId, 'exam_type_' . $user->id . '_' . $courseId]);
            return response()->json(['success' => false, 'message' => 'The time limit for this assessment has expired.'], 422);
        }

        $questionsDb = QuizQuestion::whereIn('id', $questionIds)->get()->keyBy('id');
        $behavior = app(\App\Services\AssessmentSettings::class);
        $delivery = session()->pull("exam_delivery_{$user->id}_{$courseId}",[]);
        $rules = $delivery['rules'] ?? $behavior->rules($course);
        $score = 0;
        $total = count($questionIds);
        $pointsEarned = 0.0;
        $pointsPossible = 0.0;
        $incorrectQuestions = [];
        $reviewQuestions = [];

        foreach ($questionIds as $index => $qId) {
            $q = $questionsDb->get($qId);
            if ($q) {
                $submitted = $userAnswers[$index] ?? null;
                $submitted = $behavior->originalAnswer($q,$submitted,$delivery['maps'] ?? []);
                $grade = $q->gradeAnswer($submitted);
                $pointsEarned += $grade['earned'];
                $pointsPossible += $grade['possible'];
                $reviewItem = ['questionId'=>$q->id,'question'=>$q->question,'referenceText'=>$q->referenceText(),'imageUrl'=>$q->imageUrl(),'imagePosition'=>$q->image_position ?? 'before','learnerAnswer'=>$q->formatAnswerForReview($submitted),'correctAnswer'=>$q->correctAnswerForReview(),'rationale'=>$q->rationale ?: 'No rationale was provided.','rationaleVideoUrl'=>$q->rationale_video_url,'correct'=>(bool)$grade['correct']];
                $reviewQuestions[] = $reviewItem;
                if ($grade['correct']) $score++; else $incorrectQuestions[] = $reviewItem;
            }
        }

        $passingRatio = $type === 'final'
            ? ((float) ($course->mock_exam_passing_percentage ?? 80)) / 100
            : 0.80;
        $passed = ($pointsPossible > 0 && ($pointsEarned / $pointsPossible) >= $passingRatio);

        $attempt = QuizAttempt::create([
            'user_id' => $user->id,
            'course_id' => $courseId,
            'batch_id' => CourseEnrollment::where('user_id', $user->id)->whereHas('batch.courses', fn ($query) => $query->where('courses.id', $courseId))->where('status', 'active')->value('batch_id'),
            'topic_id' => null, 
            'assessment_type' => $type === 'mid' ? 'midterm' : 'final',
            'score' => $score,
            'total' => $total,
            'points_earned' => $pointsEarned,
            'points_possible' => $pointsPossible,
            'passed' => $passed,
            'review_data' => $reviewQuestions,
        ]);

        $examName = $type === 'mid' ? 'Practice Test' : 'Mock Exam';
        
        AuditLog::create([
            'user_id' => $user->id,
            'action' => "$examName Completed",
            'description' => "Completed the {$course->title} $examName. Scored: $score/$total. Passed: " . ($passed ? 'Yes' : 'No'),
            'ip_address' => $request->ip()
        ]);

        $certificate = null;
        $passedMockExam = $type === 'final' && $passed;
        if ($passedMockExam) {
            $year = date('Y');
            $serial = str_pad(Certificate::count() + 1, 4, '0', STR_PAD_LEFT);
            $certCode = 'ARTEMIS-CERT-' . $year . '-' . $serial;

            $certificate = Certificate::firstOrCreate([
                'user_id' => $user->id,
                'course_id' => $courseId
            ], [
                'code' => $certCode,
                'issued_at' => Carbon::now()
            ]);

            if ($certificate->wasRecentlyCreated) {
                AuditLog::create([
                    'user_id' => $user->id,
                    'action' => 'Certificate Issued',
                    'description' => 'Issued certificate ' . $certCode . ' after passing the ' . $course->title . ' Mock Exam.',
                    'ip_address' => $request->ip()
                ]);
            }
        }

        return response()->json($behavior->result([
            'success' => true,
            'passed' => $passed,
            'score' => $pointsEarned,
            'total' => $pointsPossible,
            'certificate' => $certificate ? [
                'code' => $certificate->code,
                'issuedAt' => Carbon::parse($certificate->issued_at)->format('F d, Y'),
                'userName' => $user->name,
                'courseName' => $course->title
            ] : null,
            'incorrectQuestions' => $incorrectQuestions,
            'questions' => \App\Models\QuestionFlag::reviewQuestions($attempt, 'assessment'),
        ],$rules));
    }

    public function subtopicSummary($courseId, $subtopicId)
    {
        $user = Auth::user();
        $course = Course::findOrFail($courseId);
        if (! $user->hasActiveEnrollment((int) $course->id)) return response()->json(['success'=>false,'message'=>'An active enrollment is required.'], 403);
        $item = $this->subtopicAssessment($course, (int) $subtopicId);
        $batch = $this->activeBatch($user->id, $course->id);
        $attempt = QuizAttempt::where('user_id',$user->id)->where('course_id',$course->id)->where('batch_id',$batch->id)->where('subtopic_id',$item->id)->latest('id')->firstOrFail();
        $questions = collect(\App\Models\QuestionFlag::reviewQuestions($attempt, 'assessment'))->map(fn ($item) => array_merge(['correct'=>false], $item))->values()->all();
        $behavior = app(\App\Services\AssessmentSettings::class);
        return response()->json($behavior->result(['success'=>true,'passed'=>(bool)$attempt->passed,'resultMessage'=>$attempt->passed ? $item->assessment_pass_message : $item->assessment_fail_message,'score'=>(float)($attempt->points_earned ?? $attempt->score),'total'=>(float)($attempt->points_possible ?? $attempt->total),'questions'=>$questions,'incorrectQuestions'=>collect($questions)->where('correct',false)->values()->all(),'reviewAvailable'=>$attempt->review_data !== null],$behavior->rules($item)));
    }

    public function mockExamSummary($courseId)
    {
        $user = Auth::user();
        $course = Course::findOrFail($courseId);
        if (! $user->hasActiveEnrollment((int) $course->id)) return response()->json(['success'=>false,'message'=>'An active enrollment is required.'], 403);
        $batch = $this->activeBatch($user->id, $course->id);
        $attempt = QuizAttempt::where('user_id',$user->id)->where('course_id',$course->id)->where('batch_id',$batch->id)->where('assessment_type','final')->latest('id')->firstOrFail();
        $questions = collect(\App\Models\QuestionFlag::reviewQuestions($attempt, 'assessment'))->map(fn ($item) => array_merge(['correct'=>false], $item))->values()->all();
        $behavior = app(\App\Services\AssessmentSettings::class);
        return response()->json($behavior->result(['success'=>true,'passed'=>(bool)$attempt->passed,'score'=>(float)($attempt->points_earned ?? $attempt->score),'total'=>(float)($attempt->points_possible ?? $attempt->total),'questions'=>$questions,'incorrectQuestions'=>collect($questions)->where('correct',false)->values()->all(),'reviewAvailable'=>$attempt->review_data !== null],$behavior->rules($course)));
    }

    public function getCertificate($courseId)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 401);
        }

        $certificate = Certificate::where('user_id', $user->id)->where('course_id', $courseId)->first();
        $course = Course::find($courseId);

        if (!$certificate || !$course) {
            return response()->json([
                'success' => false,
                'message' => 'Certificate not found.'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'certificate' => [
                'code' => $certificate->code,
                'issuedAt' => Carbon::parse($certificate->issued_at)->format('F d, Y'),
                'userName' => $user->name,
                'courseName' => $course->title
            ]
        ]);
    }
}
