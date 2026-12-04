<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\DB;
use App\Models\Topic;
use App\Models\Course;
use App\Models\UserProgress;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Certificate;
use App\Models\Subject;
use App\Models\CourseEnrollment;
use App\Models\Subtopic;
use App\Models\CourseBatch;
use App\Services\AssessmentQuestionSelector;
use App\Services\GoogleDriveVideoService;

class CourseController extends Controller
{
    public function getCourses()
    {
        $user = Auth::user();
        $availableCourses = Course::available()->with(['batches' => fn ($query) => $query->available()->with('zoomSessions')->orderBy('starts_at')->orderBy('name')])->get();
        $courseIds = $availableCourses->pluck('id');
        $unacceptedPolicyTopicIds = app(\App\Services\SubjectPolicy::class)->unacceptedTopicIds($user->id);
        $approvedTopicTotals = Topic::whereIn('course_id', $courseIds)->where('status', 'approved')
            ->selectRaw('course_id, COUNT(*) as total')->groupBy('course_id')->pluck('total', 'course_id');
        $approvedSubjectTotals = Subject::whereIn('course_id', $courseIds)->where('status', 'approved')
            ->selectRaw('course_id, COUNT(*) as total')->groupBy('course_id')->pluck('total', 'course_id');
        $completedTopicTotals = UserProgress::where('user_id', $user->id)->whereIn('course_id', $courseIds)
            ->whereNotIn('topic_id', $unacceptedPolicyTopicIds)
            ->selectRaw('course_id, COUNT(DISTINCT topic_id) as total')->groupBy('course_id')->pluck('total', 'course_id');
        $userCertificates = Certificate::with('course:id,title')
            ->where('user_id', $user->id)
            ->orderByDesc('issued_at')
            ->get()
            ->map(fn ($certificate) => [
                'id' => $certificate->id,
                'courseId' => $certificate->course_id,
                'courseName' => $certificate->course?->title ?? 'Course',
                'code' => $certificate->code,
                'issuedAt' => $certificate->issued_at?->format('F j, Y'),
            ]);
        $certificatesByCourse = $userCertificates->keyBy('courseId');
        $activeLearners = $courseIds->mapWithKeys(fn ($courseId) => [$courseId => CourseEnrollment::whereHas('batch.courses', fn ($query) => $query->where('courses.id', $courseId))
            ->where('status', 'active')->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->pluck('user_id')->unique()->values()]);
        $mockAttempts = QuizAttempt::whereIn('course_id', $courseIds)
            ->where('assessment_type', 'final')
            ->get(['id', 'course_id', 'user_id', 'score', 'total', 'points_earned', 'points_possible'])
            ->groupBy('course_id');

        $rankings = $courseIds->mapWithKeys(function ($courseId) use ($activeLearners, $mockAttempts) {
            $eligible = $activeLearners->get($courseId, collect());
            $bestScores = $mockAttempts->get($courseId, collect())
                ->whereIn('user_id', $eligible)
                ->groupBy('user_id')
                ->map(function ($attempts) {
                    return $attempts->map(function ($attempt) {
                        $possible = (float) ($attempt->points_possible ?: $attempt->total);
                        $earned = (float) ($attempt->points_earned ?? $attempt->score);
                        return ['percentage' => $possible > 0 ? ($earned / $possible) * 100 : 0, 'earned' => $earned];
                    })->sortByDesc(fn ($score) => [$score['percentage'], $score['earned']])->first();
                })
                ->sort(function ($left, $right) {
                    return [$right['percentage'], $right['earned']] <=> [$left['percentage'], $left['earned']];
                });

            $positions = [];
            foreach ($bestScores->keys()->values() as $index => $learnerId) $positions[(int) $learnerId] = $index + 1;
            return [$courseId => ['positions' => $positions, 'total' => $bestScores->count()]];
        });

        $courses = $availableCourses->flatMap(function ($course) use ($user, $rankings, $certificatesByCourse, $approvedTopicTotals, $approvedSubjectTotals, $completedTopicTotals, $unacceptedPolicyTopicIds) {
            $enrollment = $user->enrollments()->whereHas('batch.courses', fn ($query) => $query->where('courses.id', $course->id))->latest()->first();
            if ($enrollment?->isActive() && $enrollment->batch_id && !$course->batches->contains('id', $enrollment->batch_id)) {
                if ($enrolledBatch = CourseBatch::with('zoomSessions')->find($enrollment->batch_id)) $course->batches->push($enrolledBatch);
            }
            $courseRanking = $rankings->get($course->id, ['positions'=>[], 'total'=>0]);
            $international = strtoupper((string) $user->country_code) !== 'PH';
            $base = collect($course->toArray())->except('batches')->all();
            return $course->batches->unique('id')->map(function ($batch) use ($base, $course, $enrollment, $courseRanking, $user, $certificatesByCourse, $international, $approvedTopicTotals, $approvedSubjectTotals, $completedTopicTotals, $unacceptedPolicyTopicIds) {
                $isEnrolled = ($enrollment?->isActive() ?? false) && (int) $enrollment->batch_id === (int) $batch->id;
                $visibleSubjectQuery = Subject::where('course_id', $course->id)->where('status', 'approved')
                    ->tap(fn ($query) => $batch->filterSubjects($query));
                $visibleSubjectIds = (clone $visibleSubjectQuery)->pluck('id');
                $visibleTopicIds = Topic::where('course_id', $course->id)->where('status', 'approved')
                    ->where(function ($query) use ($batch, $visibleSubjectIds) {
                        if ($batch->includesUnassignedTopics()) $query->whereNull('subject_id');
                        $query->orWhereIn('subject_id', $visibleSubjectIds);
                    })->pluck('id');
                $topicTotal = $visibleTopicIds->count();
                $topicCompleted = $isEnrolled
                    ? UserProgress::where('user_id', $user->id)->where('course_id', $course->id)->whereIn('topic_id', $visibleTopicIds)->whereNotIn('topic_id', $unacceptedPolicyTopicIds)->distinct('topic_id')->count('topic_id')
                    : 0;
                $internationalPrice = $batch->internationalPrice();
                $displayQuote = $international ? $internationalPrice : null;
                return array_merge($base, [
                    'batch_id'=>$batch->id, 'batch_name'=>$batch->name, 'batch_code'=>$batch->code,
                    'batch_description'=>$batch->description, 'batch_starts_at'=>$batch->starts_at?->toIso8601String(),
                    'batch_ends_at'=>$batch->ends_at?->toIso8601String(), 'batch_capacity'=>$batch->capacity,
                    'batch_schedule_day'=>$batch->schedule_day, 'batch_start_time'=>$batch->start_time, 'batch_class_sessions'=>$batch->weeklySessions(),
                    'batch_end_time'=>$batch->end_time, 'batch_modality'=>$batch->modality,
                    'batch_includes_intensive_final_coaching'=>(bool) $batch->includes_intensive_final_coaching,
                    'batch_status'=>$batch->status, 'batch_price'=>(float) $batch->price,
                    'batch_usd_price'=>$batch->usd_price !== null ? (float) $batch->usd_price : null,
                    'batch_international_price'=>$internationalPrice,
                    'is_enrolled'=>$isEnrolled, 'enrolled_at'=>$isEnrolled ? $enrollment?->enrolled_at?->toIso8601String() : null,
                    'enrollment_expires_at'=>$isEnrolled ? $enrollment?->expires_at?->toIso8601String() : null,
                    'mock_exam_rank'=>$isEnrolled ? ($courseRanking['positions'][$user->id] ?? null) : null,
                    'mock_exam_ranked_count'=>$isEnrolled ? $courseRanking['total'] : 0,
                    'has_certificate'=>$isEnrolled && $certificatesByCourse->has($course->id),
                    'certificate'=>$isEnrolled ? $certificatesByCourse->get($course->id) : null,
                    'subject_count'=>(clone $visibleSubjectQuery)->count(),
                    'completed_topic_count'=>$isEnrolled ? $topicCompleted : 0,
                    'topic_count'=>$topicTotal,
                    'course_progress'=>$isEnrolled && $topicTotal > 0 ? (int) round(($topicCompleted / $topicTotal) * 100) : 0,
                    'zoom_sessions'=>$isEnrolled ? $batch->zoomSessions->filter(fn ($session)=>!$session->course_id || (int)$session->course_id===(int)$course->id)->values()->map(fn ($session) => [
                        'id'=>$session->id, 'title'=>$session->title, 'description'=>$session->description,
                        'starts_at'=>$session->starts_at?->toIso8601String(), 'ends_at'=>$session->ends_at?->toIso8601String(),
                        'status'=>$session->status, 'zoom_url'=>$session->status === 'scheduled' ? $session->zoom_url : null,
                        'recording_url'=>$session->recording_url,
                    ])->values() : [],
                    'display_price'=>(float) ($displayQuote['amount'] ?? $batch->price),
                    'currency_symbol'=>isset($displayQuote['currency']) ? ($displayQuote['currency'] === 'USD' ? '$' : $displayQuote['currency'].' ') : '₱',
                    'currency_code'=>$displayQuote['currency'] ?? 'PHP', 'display_rate_date'=>$displayQuote['date'] ?? null,
                    'billing_price'=>(float) $batch->price, 'billing_currency_symbol'=>'₱', 'billing_currency_code'=>'PHP',
                ]);
            });
        });
        return response()->json([
            'success' => true,
            'courses' => $courses,
            'certificates' => $userCertificates->values(),
        ]);
    }

    public function getPublicCourses()
    {
        $courses = Course::available()->get(['id', 'title', 'description', 'thumbnail_url']);
        return response()->json([
            'success' => true,
            'courses' => $courses
        ]);
    }

    public function learnerZoomSessions(Request $request, $courseId)
    {
        $batch = CourseBatch::forCourse((int)$courseId)
            ->when($request->filled('batch_id'), fn ($query)=>$query->whereKey($request->integer('batch_id')))
            ->whereHas('enrollments', fn ($query)=>$query->where('user_id',$request->user()->id)->where('status','active')->where(fn ($query)=>$query->whereNull('expires_at')->orWhere('expires_at','>',now())))
            ->firstOrFail();
        $subjectIds = Subject::where('course_id',$courseId)->where('status','approved')->tap(fn ($query)=>$batch->filterSubjects($query))->pluck('id');
        $baseTopics = Topic::where('course_id',$courseId)->where('status','approved')->whereIn('subject_id',$subjectIds)->orderBy('sort_order')->get()
            ->map(fn ($topic)=>['id'=>$topic->id,'subjectId'=>$topic->subject_id,'title'=>$topic->title,'subtopics'=>[]]);
        $workspace = app(\App\Services\BatchZoomWorkspace::class)->apply($baseTopics,$batch,(int)$courseId,$subjectIds)
            ->filter(fn ($topic)=>collect($topic['subtopics'])->isNotEmpty())->values();
        $sessions = $batch->zoomSessions()->where('status','scheduled')->where(fn ($query)=>$query->whereNull('course_id')->orWhere('course_id',$courseId))->get()->map(fn ($session)=>[
            'id'=>$session->id,'title'=>$session->title,'description'=>$session->description,'status'=>$session->status,
            'starts_at'=>$session->starts_at?->toIso8601String(),'ends_at'=>$session->ends_at?->toIso8601String(),
            'zoom_url'=>$session->zoom_url,'recording_url'=>$session->recording_url,
        ]);
        return response()->json(['success'=>true,'batchId'=>$batch->id,'sessions'=>$sessions,'workspaceTopics'=>$workspace])
            ->header('Cache-Control','private, no-store, max-age=0');
    }

    public function getTopics($courseId)
    {
        if (! Auth::user()->hasActiveEnrollment((int) $courseId)) {
            return response()->json(['success' => false, 'message' => 'Please subscribe to this course to access its modules.'], 403);
        }
        $course = Course::findOrFail($courseId);
        $user = Auth::user();
        $activeBatch = CourseBatch::forCourse($courseId)
            ->when(request()->filled('batch_id'), fn ($query)=>$query->whereKey(request()->integer('batch_id')))
            ->whereHas('enrollments', fn ($query) => $query->where('user_id', $user->id)->where('status', 'active')->where(fn ($query)=>$query->whereNull('expires_at')->orWhere('expires_at','>',now())))
            ->firstOrFail();
        $topics = Topic::where('course_id', $courseId)->where('status', 'approved')
            ->where(function ($query) use ($activeBatch) {
                if ($activeBatch->includesUnassignedTopics()) $query->whereNull('subject_id');
                $query->orWhereHas('subject', function ($subject) use ($activeBatch) {
                    $subject->where('status', 'approved');
                    $activeBatch->filterSubjects($subject);
                });
            })
            ->orderBy('sort_order')->get();

        $completedPreTestSubjectIds = QuizAttempt::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->where('batch_id', $activeBatch->id)
            ->where('assessment_type', 'pre_test')
            ->whereNotNull('points_earned')
            ->whereNotNull('points_possible')
            ->whereHas('topic', fn ($query) => $query->whereNotNull('subject_id'))
            ->with('topic:id,subject_id')
            ->get()
            ->pluck('topic.subject_id')
            ->filter()
            ->unique();

        $formattedTopics = $topics->map(function ($topic) use ($user, $activeBatch, $completedPreTestSubjectIds) {
            $subtopics = $topic->subtopics()->where('status', 'approved')->get()->map(function ($sub) use ($user, $activeBatch) {
                $driveFileId = app(GoogleDriveVideoService::class)->fileIdFromUrl($sub->video_url);
                $protectedVideoUrl = ($sub->video_path || ($driveFileId && app(GoogleDriveVideoService::class)->enabled()))
                    ? URL::temporarySignedRoute(
                        'learning.video',
                        now()->addMinutes((int) config('session.lifetime', 120)),
                        ['subtopic' => $sub->id, 'session_key' => $this->videoSessionKey()]
                    ) : null;
                $protectedDocumentUrl = $this->publicStorageRelativePath($sub->documentation_path)
                    ? URL::temporarySignedRoute(
                        'learning.document.subtopic',
                        now()->addMinutes((int) config('session.lifetime', 120)),
                        ['subtopic' => $sub->id, 'session_key' => $this->documentSessionKey()]
                    ) : $sub->documentation_path;
                $assessmentAttempts = $sub->content_type === 'subtopic'
                    ? collect()
                    : QuizAttempt::where('user_id', $user->id)
                        ->where('batch_id', $activeBatch->id)
                        ->where('subtopic_id', $sub->id)
                        ->latest('id')
                        ->get();
                $attemptsUsed = $assessmentAttempts->count();
                $latestAttempt = $assessmentAttempts->first();
                $maximumAttempts = $sub->content_type === 'pre_test' ? 1 : $sub->maximum_attempts;
                return [
                    'id'                    => $sub->id,
                    'title'                 => $sub->title,
                    'sort_order'            => $sub->sort_order,
                    'videoUrl'              => $driveFileId && $protectedVideoUrl ? null : $sub->video_url,
                    'videoUploadUrl'        => $protectedVideoUrl,
                    'videoFilename'         => $sub->video_filename,
                    'documentationPath'     => $protectedDocumentUrl,
                    'documentationFilename' => $sub->documentation_filename,
                    'documentationType'     => $this->documentType($sub->documentation_path, $sub->documentation_filename),
                    'contentType'           => $sub->content_type,
                    'instructions'          => $sub->instructions,
                    'zoomUrl'               => $sub->zoom_url,
                    'zoomDescription'       => $sub->zoom_description,
                    'zoomStartsAt'          => $sub->zoom_starts_at?->toIso8601String(),
                    'zoomEndsAt'            => $sub->zoom_ends_at?->toIso8601String(),
                    'maximumAttempts'       => $maximumAttempts,
                    'attemptsUsed'          => $attemptsUsed,
                    'latestScore'           => $latestAttempt ? (float) ($latestAttempt->points_earned ?? $latestAttempt->score) : null,
                    'latestTotal'           => $latestAttempt ? (float) ($latestAttempt->points_possible ?? $latestAttempt->total) : null,
                    'latestPassed'          => $latestAttempt?->passed,
                    'questionCount'         => $sub->questionBank()->where('status', 'approved')->count(),
                    'timeLimitMinutes'      => $sub->assessment_time_limit_minutes ? (int) $sub->assessment_time_limit_minutes : null,
                ];
            });

            $quizQuery = $topic->quizQuestions()
                ->where('question_type', 'quiz')
                ->where('status', 'approved');
            $quizQuestions = app(AssessmentQuestionSelector::class)->select($quizQuery, $topic->assessment_question_count);
            session()->put("topic_quiz_{$user->id}_{$topic->id}", $quizQuestions->pluck('id')->all());

            return [
                'id'         => $topic->id,
                'subjectId'  => $topic->subject_id,
                'isPolicyTopic' => $topic->isPolicyPrerequisite(),
                'isPreTestTopic' => (bool) preg_match('/\bpre[\s_-]*test\b/i', (string) $topic->title)
                    || $subtopics->contains('contentType','pre_test'),
                'isLocked' => $topic->subject_id !== null
                    && ! $topic->isPolicyPrerequisite()
                    && ! $completedPreTestSubjectIds->contains($topic->subject_id),
                'title'      => $topic->title,
                'sort_order' => $topic->sort_order,
                'subtopics'  => $subtopics,
                'videoUrl'              => $topic->video_url,
                'videos'                => $topic->videos,
                'documentationPath'     => $this->publicStorageRelativePath($topic->documentation_path)
                    ? URL::temporarySignedRoute(
                        'learning.document.topic',
                        now()->addMinutes((int) config('session.lifetime', 120)),
                        ['topic' => $topic->id, 'session_key' => $this->documentSessionKey()]
                    ) : $topic->documentation_path,
                'documentationFilename' => $topic->documentation_filename,
                'documentationType'     => $this->documentType($topic->documentation_path, $topic->documentation_filename),
                'quizTimeLimitMinutes' => $topic->assessment_time_limit_minutes ? (int) $topic->assessment_time_limit_minutes : null,
                'quiz' => $quizQuestions->map(function ($q) {
                    return [
                        'id'       => $q->id,
                        'question' => $q->question,
                        'imageUrl' => $q->imageUrl(),
                        'imagePosition' => $q->image_position ?? 'before',
                        'options'  => $q->options,
                        'responseType' => $q->response_type,
                        'responseConfig' => $q->learnerResponseConfig(),
                        'maximumPoints' => (float) $q->maximum_points,
                        'correctAnswers' => $q->correct_answers ?: [(int) $q->answer],
                        'rationale' => $q->rationale,
                        'rationaleVideoUrl' => $q->rationale_video_url,
                    ];
                })
            ];
        });

        $topicsBySubject=$formattedTopics->groupBy('subjectId');
        $acceptedPolicyIds = DB::table('subject_policy_acceptances')->where('user_id', $user->id)->pluck('subject_id');
        $policySubjectIds = Topic::where('course_id', $courseId)->get()->filter(fn ($topic) => $topic->isPolicyPrerequisite())->pluck('subject_id');
        $formattedTopics=$formattedTopics->map(function ($topic) use ($topicsBySubject,$completedPreTestSubjectIds,$acceptedPolicyIds,$policySubjectIds) {
            if($topic['subjectId']===null)return $topic;
            $related=$topicsBySubject->get($topic['subjectId'],collect());
            $policyComplete = !$policySubjectIds->contains($topic['subjectId']) || $acceptedPolicyIds->contains($topic['subjectId']);
            $hasPreTest=$related->contains('isPreTestTopic',true);
            $ready=$policyComplete && (!$hasPreTest || $completedPreTestSubjectIds->contains($topic['subjectId']));
            $topic['isLocked']=!$topic['isPolicyTopic'] && !($topic['isPreTestTopic'] ? $policyComplete : $ready);
            return $topic;
        });
        $completedTopicIds = UserProgress::where('user_id', $user->id)->where('course_id', $courseId)
            ->whereNotIn('topic_id', app(\App\Services\SubjectPolicy::class)->unacceptedTopicIds($user->id, (int) $courseId))->pluck('topic_id');
        $subjects = Subject::where('course_id', $courseId)->where('status', 'approved')
            ->tap(fn ($query) => $activeBatch->filterSubjects($query))
            ->orderBy('sort_order')->orderBy('title')->get()->map(function ($subject) use ($topics, $completedTopicIds, $acceptedPolicyIds, $policySubjectIds) {
            $subjectTopicIds = $topics->where('subject_id', $subject->id)->pluck('id');
            $total = $subjectTopicIds->count();
            $completed = $subjectTopicIds->intersect($completedTopicIds)->count();
            return [
                'id' => $subject->id, 'code' => $subject->subject_code, 'title' => $subject->title,
                'policyAcceptanceRequired' => $policySubjectIds->contains($subject->id),
                'policyAccepted' => $acceptedPolicyIds->contains($subject->id),
                'description' => $subject->description, 'topicCount' => $total, 'completedTopics' => $completed,
                'progressPercentage' => $total > 0 ? (int) round(($completed / $total) * 100) : 0,
            ];
        });

        $mockAttempts = QuizAttempt::where('user_id', $user->id)->where('course_id', $courseId)->where('batch_id', $activeBatch->id)
            ->where('assessment_type', 'final');
        $formattedTopics = app(\App\Services\BatchZoomWorkspace::class)->apply($formattedTopics, $activeBatch, (int)$courseId, $subjects->pluck('id'));
        $mockAttemptsUsed = (clone $mockAttempts)->count();
        $mockExamPassed = (clone $mockAttempts)->where('passed', true)->exists();
        $latestMockAttempt = (clone $mockAttempts)->latest('id')->first();
        $mockMaximumAttempts = $course->mock_exam_maximum_attempts !== null
            ? (int) $course->mock_exam_maximum_attempts : null;

        return response()->json([
            'success' => true,
            'topics'  => $formattedTopics,
            'subjects' => $subjects,
            'mockExamQuestionCount' => min(
                (int) ($course->mock_exam_question_count ?: PHP_INT_MAX),
                QuizQuestion::where('course_id', $courseId)->where('question_type', 'final')->where('status', 'approved')->count()
            ),
            'mockExamLatestResult' => $latestMockAttempt ? [
                'score' => (float) ($latestMockAttempt->points_earned ?? $latestMockAttempt->score),
                'total' => (float) ($latestMockAttempt->points_possible ?? $latestMockAttempt->total),
                'passed' => (bool) $latestMockAttempt->passed,
            ] : null,
            'mockExamAttemptsUsed' => $mockAttemptsUsed,
            'mockExamMaximumAttempts' => $mockMaximumAttempts,
            'mockExamTimeLimitMinutes' => $course->mock_exam_time_limit_minutes ? (int) $course->mock_exam_time_limit_minutes : null,
            'mockExamPassed' => $mockExamPassed,
            'mockExamCertificateAvailable' => Certificate::where('user_id', $user->id)
                ->where('course_id', $courseId)->exists(),
        ]);
    }

    public function assessmentProgressReport($courseId)
    {
        $user = Auth::user();
        if (! $user->hasActiveEnrollment((int) $courseId)) {
            return response()->json(['success' => false, 'message' => 'An active enrollment is required.'], 403);
        }
        $batch = CourseBatch::forCourse($courseId)
            ->whereHas('enrollments', fn ($query) => $query->where('user_id', $user->id)->where('status', 'active'))
            ->firstOrFail();
        $rankingAttempts = QuizAttempt::where('course_id', $courseId)
            ->whereIn('assessment_type', ['pre_test', 'post_test', 'practice_test', 'final'])
            ->get(['user_id','batch_id','subtopic_id','assessment_type','score','total','points_earned','points_possible']);
        $assessmentKeyFor = fn (QuizAttempt $attempt) => $attempt->assessment_type === 'final' ? 'mock_exam' : 'subtopic_'.$attempt->subtopic_id;
        $buildBestScores = function ($pool) use ($assessmentKeyFor) {
            $scores = [];
            foreach ($pool as $rankingAttempt) {
                $possible = (float) ($rankingAttempt->points_possible ?? $rankingAttempt->total);
                if ($possible <= 0) continue;
                $percentage = ((float) ($rankingAttempt->points_earned ?? $rankingAttempt->score) / $possible) * 100;
                $key = $assessmentKeyFor($rankingAttempt);
                $scores[$key][$rankingAttempt->user_id] = max($scores[$key][$rankingAttempt->user_id] ?? -1, $percentage);
            }
            return $scores;
        };
        $batchBestScores = $buildBestScores($rankingAttempts->where('batch_id', $batch->id));
        $courseBestScores = $buildBestScores($rankingAttempts);
        $rankFor = function (array $scorePool, string $key, int $userId, float $percentage) {
            $scores = $scorePool[$key] ?? [];
            $scores[$userId] = $percentage;
            return ['rank'=>1 + collect($scores)->filter(fn ($score) => $score > $percentage)->count(),'total'=>count($scores)];
        };
        $attemptCounters = [];
        $attempts = QuizAttempt::with(['topic.subject', 'subtopic'])
            ->where('user_id', $user->id)->where('course_id', $courseId)->where('batch_id', $batch->id)
            ->whereIn('assessment_type', ['pre_test', 'post_test', 'practice_test', 'final'])
            ->oldest('created_at')->oldest('id')->get()
            ->map(function (QuizAttempt $attempt) use (&$attemptCounters, $batchBestScores, $courseBestScores, $rankFor) {
                $isMock = $attempt->assessment_type === 'final';
                $assessmentKey = $isMock ? 'mock_exam' : 'subtopic_'.$attempt->subtopic_id;
                $attemptCounters[$assessmentKey] = ($attemptCounters[$assessmentKey] ?? 0) + 1;
                $labels = ['pre_test'=>'Pre-Test','post_test'=>'Post-Test','practice_test'=>'Practice Test','final'=>'Mock Exam'];
                $earned = (float) ($attempt->points_earned ?? $attempt->score);
                $possible = (float) ($attempt->points_possible ?? $attempt->total);
                $exactPercentage = $possible > 0 ? ($earned / $possible) * 100 : 0;
                $batchRank = $rankFor($batchBestScores, $assessmentKey, (int) $attempt->user_id, $exactPercentage);
                $courseRank = $rankFor($courseBestScores, $assessmentKey, (int) $attempt->user_id, $exactPercentage);
                return [
                    'assessmentKey'=>$assessmentKey,'assessmentType'=>$attempt->assessment_type,
                    'assessmentLabel'=>$labels[$attempt->assessment_type] ?? 'Assessment',
                    'assessmentTitle'=>$isMock ? 'Comprehensive Mock Exam' : ($attempt->subtopic?->title ?: ($labels[$attempt->assessment_type] ?? 'Assessment')),
                    'subjectId'=>$attempt->topic?->subject_id,'subjectCode'=>$attempt->topic?->subject?->subject_code,
                    'subjectTitle'=>$attempt->topic?->subject?->title,'topicTitle'=>$attempt->topic?->title,
                    'attemptNumber'=>$attemptCounters[$assessmentKey],'score'=>$earned,'total'=>$possible,
                    'percentage'=>(int) round($exactPercentage),'batchRank'=>$batchRank,'courseRank'=>$courseRank,
                    'passed'=>(bool)$attempt->passed,'takenAt'=>$attempt->created_at?->toIso8601String(),
                ];
            })->values();

        $attemptGroups = $attempts->groupBy('assessmentKey');
        $requiredTests = Subtopic::with(['topic.subject'])
            ->where('status', 'approved')
            ->whereIn('content_type', ['pre_test', 'post_test', 'practice_test'])
            ->whereHas('topic', fn ($query) => $query->where('course_id', $courseId)->where('status', 'approved'))
            ->whereHas('questions', fn ($query) => $query->where('status', 'approved'))
            ->orderBy('topic_id')->orderBy('sort_order')->orderBy('id')->get()
            ->map(function (Subtopic $subtopic) use ($attemptGroups) {
                $key = 'subtopic_'.$subtopic->id;
                $history = $attemptGroups->get($key, collect());
                $latest = $history->last();
                $labels = ['pre_test'=>'Pre-Test','post_test'=>'Post-Test','practice_test'=>'Practice Test'];
                return [
                    'assessmentKey'=>$key,
                    'title'=>$subtopic->title ?: ($labels[$subtopic->content_type] ?? 'Assessment'),
                    'typeLabel'=>$labels[$subtopic->content_type] ?? 'Assessment',
                    'subjectTitle'=>$subtopic->topic?->subject?->title,
                    'topicTitle'=>$subtopic->topic?->title,
                    'taken'=>$history->isNotEmpty(),
                    'passed'=>$history->contains(fn ($attempt) => $attempt['passed']),
                    'attempts'=>$history->count(),
                    'score'=>$latest['score'] ?? null,
                    'total'=>$latest['total'] ?? null,
                    'percentage'=>$latest['percentage'] ?? null,
                    'takenAt'=>$latest['takenAt'] ?? null,
                    'batchRank'=>$latest['batchRank'] ?? null,
                    'courseRank'=>$latest['courseRank'] ?? null,
                ];
            });

        if (QuizQuestion::where('course_id', $courseId)->where('question_type', 'final')->where('status', 'approved')->exists()) {
            $history = $attemptGroups->get('mock_exam', collect());
            $latest = $history->last();
            $requiredTests->push([
                'assessmentKey'=>'mock_exam','title'=>'Comprehensive Mock Exam','typeLabel'=>'Mock Exam',
                'subjectTitle'=>null,'topicTitle'=>null,'taken'=>$history->isNotEmpty(),
                'passed'=>$history->contains(fn ($attempt) => $attempt['passed']),'attempts'=>$history->count(),
                'score'=>$latest['score'] ?? null,'total'=>$latest['total'] ?? null,
                'percentage'=>$latest['percentage'] ?? null,'takenAt'=>$latest['takenAt'] ?? null,
                'batchRank'=>$latest['batchRank'] ?? null,'courseRank'=>$latest['courseRank'] ?? null,
            ]);
        }

        $takenCount = $requiredTests->where('taken', true)->count();
        $passedCount = $requiredTests->where('passed', true)->count();
        $requiredCount = $requiredTests->count();

        return response()->json([
            'success'=>true,'course'=>Course::findOrFail($courseId)->only(['id','title']),
            'batch'=>$batch->only(['id','name','code']),'attempts'=>$attempts,
            'requiredTests'=>$requiredTests->values(),
            'summary'=>[
                'required'=>$requiredCount,'taken'=>$takenCount,'notTaken'=>max(0, $requiredCount - $takenCount),
                'passed'=>$passedCount,'progress'=>$requiredCount ? (int) round(($passedCount / $requiredCount) * 100) : 0,
            ],
        ]);
    }

    public function acceptSubjectPolicy(Request $request, $courseId, $subjectId)
    {
        $request->validate(['agreed' => ['required', 'accepted']]);
        $subject = Subject::where('course_id', $courseId)->where('status', 'approved')->findOrFail($subjectId);
        $user = Auth::user();
        $batch = CourseBatch::forCourse($courseId)
            ->when($request->filled('batch_id'), fn ($q) => $q->whereKey($request->integer('batch_id')))
            ->whereHas('enrollments', fn ($q) => $q->where('user_id', $user->id)->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())))
            ->firstOrFail();
        abort_unless(Subject::whereKey($subject->id)->tap(fn ($q) => $batch->filterSubjects($q))->exists(), 403);
        $service = app(\App\Services\SubjectPolicy::class);
        $policy = $service->policy($subject->id);
        abort_unless($policy, 422, 'No Policy section is configured for this subject.');
        if (!$service->accepted($user->id, $subject->id)) {
            abort_unless($service->completed($user->id, $policy), 422, 'Complete all Policy contents before accepting the agreement.');
            DB::transaction(function () use ($user, $subject, $policy) {
                DB::table('subject_policy_acceptances')->insertOrIgnore([
                    'user_id'=>$user->id, 'subject_id'=>$subject->id, 'accepted_at'=>now(),
                ]);
                UserProgress::where('user_id', $user->id)->where('topic_id', $policy->id)
                    ->update(['completed_at'=>now()]);
            });
        }
        return response()->json(['success'=>true, 'subjectId'=>$subject->id, 'policyTopicId'=>$policy->id, 'policyAccepted'=>true,
            'message'=>'Agreement accepted. You may continue.']);
    }

    public function streamSubtopicVideo(Request $request, Subtopic $subtopic, GoogleDriveVideoService $drive)
    {
        abort_unless(hash_equals($this->videoSessionKey(), (string) $request->query('session_key')), 403, 'This video link belongs to a different or expired session.');

        // Modern browsers identify media-element requests as video. Reject an
        // ordinary page navigation to the temporary URL while allowing older
        // browsers that omit Sec-Fetch-Dest entirely.
        $fetchDestination = strtolower((string) $request->header('Sec-Fetch-Dest'));
        abort_if($fetchDestination !== '' && ! in_array($fetchDestination, ['video', 'audio'], true), 403, 'Open this protected video from the Artemis learning workspace.');

        $subtopic->loadMissing('topic');
        abort_unless($subtopic->status === 'approved' && $subtopic->topic?->status === 'approved', 404);
        abort_unless(Auth::user()->hasActiveEnrollment((int) $subtopic->topic->course_id), 403, 'An active enrollment is required to view this video.');
        app(\App\Services\SubjectPolicy::class)->authorizeTopic(Auth::id(), $subtopic->topic);
        return $this->subtopicVideoResponse($request, $subtopic, $drive);
    }

    public function previewSubtopicVideo(Request $request, int $course, Subtopic $subtopic, GoogleDriveVideoService $drive)
    {
        abort_unless((int) $subtopic->topic?->course_id === $course, 404);
        return $this->subtopicVideoResponse($request, $subtopic, $drive);
    }

    public function previewSubject(int $course, Subject $subject, GoogleDriveVideoService $drive)
    {
        abort_unless((int) $subject->course_id === $course, 404);
        $topics = $subject->topics()->where('course_id', $course)->with('subtopics')->get();
        $data = [
            'courseId' => $course,
            'subject' => ['id'=>$subject->id, 'title'=>$subject->title],
            'backUrl' => route('admin.content.subjects', $course, false),
            'topics' => $topics->map(fn ($topic) => [
                'id'=>$topic->id, 'title'=>$topic->title, 'subjectId'=>$subject->id,
                'subtopics'=>$topic->subtopics->reject(fn ($sub) => $sub->content_type === 'zoom_link')->values()->map(function ($sub) use ($course, $drive) {
                    $uploaded = $sub->video_path || ($drive->enabled() && $drive->fileIdFromUrl($sub->video_url));
                    $videoUrl = filter_var($sub->video_url, FILTER_VALIDATE_URL) && in_array(parse_url($sub->video_url, PHP_URL_SCHEME), ['http', 'https'], true) ? $sub->video_url : null;
                    $pdf = $this->documentType($sub->documentation_path, $sub->documentation_filename) === 'pdf';
                    return [
                        'id'=>$sub->id, 'title'=>$sub->title, 'contentType'=>$sub->content_type, 'instructions'=>$sub->instructions,
                        'videoUrl'=>$uploaded ? null : $videoUrl,
                        'videoUploadUrl'=>$uploaded ? route('admin.content.subtopics.preview.video', [$course, $sub->id], false) : null,
                        'documentationPath'=>$pdf ? route('admin.content.subtopics.preview.pdf', [$course, $sub->id], false) : null,
                        'documentationType'=>$pdf ? 'pdf' : null, 'documentationFilename'=>$sub->documentation_filename,
                        'timeLimitMinutes'=>$sub->assessment_time_limit_minutes,
                    ];
                }),
            ]),
        ];
        $html = file_get_contents(public_path('index.html'));
        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $head = '<head><base href="/"><script id="subject-preview-data" type="application/json">'.$json.'</script>';

        return response(str_replace('<head>', $head, $html))->header('Cache-Control', 'private, no-store');
    }

    public function previewSubtopicPdf(int $course, Subtopic $subtopic)
    {
        abort_unless((int) $subtopic->topic?->course_id === $course, 404);
        $response = $this->privateDocumentResponse($subtopic->documentation_path, $subtopic->documentation_filename);
        abort_unless($response->headers->get('Content-Type') === 'application/pdf', 404);
        return $response;
    }

    private function subtopicVideoResponse(Request $request, Subtopic $subtopic, GoogleDriveVideoService $drive)
    {
        if (! $subtopic->video_path) {
            $fileId = $drive->fileIdFromUrl($subtopic->video_url);
            abort_unless($fileId, 404);
            $file = $drive->authorizedVideo($fileId);
            $size = (int) $file['size'];
            [$start, $end, $partial] = $this->requestedVideoRange($request, $size);
            $length = $end - $start + 1;
            $headers = [
                'Content-Type' => $file['mimeType'] ?: 'video/mp4',
                'Content-Length' => (string) $length,
                'Accept-Ranges' => 'bytes',
                'Content-Disposition' => 'inline; filename="' . addcslashes(basename((string) $file['name']), '"\\') . '"',
                'Cache-Control' => 'private, no-store, max-age=0, must-revalidate',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
                'X-Accel-Buffering' => 'no',
            ];
            if ($partial) $headers['Content-Range'] = "bytes {$start}-{$end}/{$size}";
            return response()->stream(fn () => $drive->stream($fileId, $start, $end), $partial ? 206 : 200, $headers);
        }

        abort_unless(Storage::disk('public')->exists($subtopic->video_path), 404);

        $response = response()->file(Storage::disk('public')->path($subtopic->video_path), [
            'Content-Type' => Storage::disk('public')->mimeType($subtopic->video_path) ?: 'video/mp4',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->setMaxAge(0);
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->addCacheControlDirective('must-revalidate');
        return $response;
    }

    public function streamSubtopicDocument(Request $request, Subtopic $subtopic)
    {
        $this->authorizeDocumentSession($request);
        $subtopic->loadMissing('topic');
        abort_unless($subtopic->status === 'approved' && $subtopic->topic?->status === 'approved', 404);
        abort_unless(Auth::user()->hasActiveEnrollment((int) $subtopic->topic->course_id), 403, 'An active enrollment is required to view this document.');
        app(\App\Services\SubjectPolicy::class)->authorizeTopic(Auth::id(), $subtopic->topic);

        return $this->privateDocumentResponse($subtopic->documentation_path, $subtopic->documentation_filename);
    }

    public function streamTopicDocument(Request $request, Topic $topic)
    {
        $this->authorizeDocumentSession($request);
        abort_unless($topic->status === 'approved', 404);
        abort_unless(Auth::user()->hasActiveEnrollment((int) $topic->course_id), 403, 'An active enrollment is required to view this document.');
        app(\App\Services\SubjectPolicy::class)->authorizeTopic(Auth::id(), $topic);

        return $this->privateDocumentResponse($topic->documentation_path, $topic->documentation_filename);
    }

    private function authorizeDocumentSession(Request $request): void
    {
        abort_unless(hash_equals($this->documentSessionKey(), (string) $request->query('session_key')), 403, 'This document link belongs to a different or expired session.');
    }

    private function privateDocumentResponse(?string $storedPath, ?string $filename)
    {
        $path = $this->publicStorageRelativePath($storedPath);
        abort_unless($path, 404, 'The requested document was not found.');

        $physicalPath = $this->resolveDocumentFile($path, $filename);
        abort_unless($physicalPath, 404, 'The requested document was not found on the Artemis server.');

        $mimeType = function_exists('mime_content_type') ? mime_content_type($physicalPath) : null;

        $response = response()->file($physicalPath, [
            'Content-Type' => $mimeType ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="' . addcslashes($filename ?: basename($path), '"\\') . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->setMaxAge(0);
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function resolveDocumentFile(string $relativePath, ?string $originalFilename): ?string
    {
        $roots = array_values(array_unique([
            rtrim(Storage::disk('public')->path(''), '/\\'),
            rtrim(storage_path('app/public'), '/\\'),
        ]));
        $relativeNativePath = str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

        foreach ($roots as $root) {
            if ($root === '') continue;
            $exactPath = $root . DIRECTORY_SEPARATOR . $relativeNativePath;
            if (is_file($exactPath) && is_readable($exactPath)) return $exactPath;
        }

        // A manually restored file may use its original name instead of the
        // timestamped storage name recorded in the database.
        $safeOriginalName = is_string($originalFilename) ? basename(str_replace('\\', '/', $originalFilename)) : '';
        if ($safeOriginalName === '') return null;

        $matches = [];
        foreach ($roots as $root) {
            $directory = $root . DIRECTORY_SEPARATOR . 'documentation';
            if (! is_dir($directory) || ! is_readable($directory)) continue;
            foreach (new \DirectoryIterator($directory) as $file) {
                if (! $file->isFile() || ! $file->isReadable()) continue;
                $name = $file->getFilename();
                if ($name === $safeOriginalName || str_ends_with($name, '_' . $safeOriginalName)) {
                    $matches[$file->getPathname()] = $file->getMTime();
                }
            }
        }
        if ($matches === []) return null;
        arsort($matches);

        return array_key_first($matches);
    }

    private function publicStorageRelativePath(?string $path): ?string
    {
        if (! is_string($path) || ! str_starts_with($path, '/storage/')) return null;
        $relative = ltrim(substr($path, strlen('/storage/')), '/');

        return $relative !== '' && ! str_contains($relative, '..') ? $relative : null;
    }

    private function documentType(?string $path, ?string $filename): ?string
    {
        $extension = strtolower((string) pathinfo($filename ?: (parse_url((string) $path, PHP_URL_PATH) ?: ''), PATHINFO_EXTENSION));

        return match ($extension) {
            'pdf' => 'pdf',
            'jpg', 'jpeg', 'png', 'gif', 'webp' => 'image',
            default => null,
        };
    }

    private function requestedVideoRange(Request $request, int $size): array
    {
        // Start with a small segment so playback can begin quickly, then use
        // larger segments to reduce round trips during continuous playback.
        $initialChunkSize = 1 * 1024 * 1024;
        $regularChunkSize = 8 * 1024 * 1024;
        $range = $request->header('Range');
        if (! $range) return [0, $size - 1, false];
        if (! preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $matches) || ($matches[1] === '' && $matches[2] === '')) {
            abort(416, 'Invalid video range.', ['Content-Range' => "bytes */{$size}"]);
        }
        if ($matches[1] === '') {
            $suffix = min((int) $matches[2], $size, $regularChunkSize);
            return [$size - $suffix, $size - 1, true];
        }
        $start = (int) $matches[1];
        if ($start >= $size) abort(416, 'Video range is outside the file.', ['Content-Range' => "bytes */{$size}"]);
        $end = $matches[2] === '' ? $size - 1 : min((int) $matches[2], $size - 1);
        if ($end < $start) abort(416, 'Invalid video range.', ['Content-Range' => "bytes */{$size}"]);
        $chunkSize = $start === 0 ? $initialChunkSize : $regularChunkSize;
        $end = min($end, $start + $chunkSize - 1);
        return [$start, $end, true];
    }

    private function videoSessionKey(): string
    {
        $session = request()->session();
        $token = $session->get('video_access_token');
        if (! is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $session->put('video_access_token', $token);
        }
        return hash_hmac('sha256', $token, (string) config('app.key'));
    }

    private function documentSessionKey(): string
    {
        $session = request()->session();
        $token = $session->get('document_access_token');
        if (! is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $session->put('document_access_token', $token);
        }

        return hash_hmac('sha256', $token, (string) config('app.key'));
    }

    public function getPublicTopics($courseId)
    {
        $topics = Topic::where('course_id', $courseId)->where('status', 'approved')
            ->where(fn ($query) => $query->whereNull('subject_id')->orWhereHas('subject', fn ($subject) => $subject->where('status', 'approved')))
            ->orderBy('sort_order')->get(['id', 'title', 'description', 'sort_order']);
        
        return response()->json([
            'success' => true,
            'topics' => $topics
        ]);
    }

    public function getProgress(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $courseId = $request->query('course_id');

        if ($courseId && ! $user->hasActiveEnrollment((int) $courseId)) {
            return response()->json(['success' => false, 'message' => 'You are not enrolled in this course.'], 403);
        }

        $query = UserProgress::where('user_id', $user->id);
        if ($courseId) {
            $query->where('course_id', $courseId);
        }
        $progressData = $query->get(['topic_id', 'course_id', 'max_unlocked_index']);

        $unacceptedPolicyTopicIds = app(\App\Services\SubjectPolicy::class)->unacceptedTopicIds($user->id, $courseId ? (int) $courseId : null);
        $completedTopics = $progressData->whereNotIn('topic_id', $unacceptedPolicyTopicIds)->pluck('topic_id')->toArray();
        $topicProgressMap = $progressData->pluck('max_unlocked_index', 'topic_id')->toArray();

        $totalTopics = Topic::where('status', 'approved')->count();
        if ($courseId) {
            $totalTopics = Topic::where('course_id', $courseId)->where('status', 'approved')->count();
        }

        $completedCount = count($completedTopics);
        $progressPercentage = $totalTopics > 0 ? (int) round(($completedCount / $totalTopics) * 100) : 0;

        $certExists = false;
        if ($courseId) {
            $certExists = Certificate::where('user_id', $user->id)->where('course_id', $courseId)->exists();
        } else {
            $certExists = Certificate::where('user_id', $user->id)->exists();
        }

        return response()->json([
            'success' => true,
            'completedTopics' => $completedTopics,
            'topicProgressMap' => $topicProgressMap,
            'progressPercentage' => $progressPercentage,
            'modulesCompletedCount' => $completedCount,
            'lastTopicStarted' => $user->last_topic_id,
            'hasCertificate' => $certExists,
            'hasPassedMidterm' => $courseId ? QuizAttempt::where('user_id', $user->id)
                ->where('course_id', $courseId)
                ->where('assessment_type', 'midterm')
                ->where('passed', true)
                ->exists() : false,
        ]);
    }

    public function startTopic(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $request->validate([
            'topic_id' => 'required|integer|exists:topics,id',
        ]);

        $topicId = $request->input('topic_id');
        $topic = Topic::findOrFail($topicId);
        if (! $user->hasActiveEnrollment((int) $topic->course_id)) {
            return response()->json(['success' => false, 'message' => 'You are not enrolled in this course.'], 403);
        }
        $user->last_topic_id = $topicId;
        app(\App\Services\SubjectPolicy::class)->authorizeTopic($user->id, $topic);
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Topic started.',
            'lastTopicStarted' => $topicId,
        ]);
    }

    public function unlockProgress(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $request->validate([
            'topic_id' => 'required|integer|exists:topics,id',
            'subtopic_id' => 'required|integer|exists:subtopics,id',
            'item_type' => 'required|in:doc,video,text,zoom,assessment,none',
        ]);

        $topic = Topic::where('status', 'approved')->findOrFail($request->integer('topic_id'));
        if (! $user->hasActiveEnrollment((int) $topic->course_id)) {
            return response()->json(['success' => false, 'message' => 'You are not enrolled in this course.'], 403);
        }

        app(\App\Services\SubjectPolicy::class)->authorizeTopic($user->id, $topic);
        $items = $this->topicLearningItems($topic);
        if ($items->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'This topic has no learning content.'], 422);
        }

        $progress = DB::transaction(function () use ($user, $topic, $items, $request) {
            $progress = UserProgress::firstOrCreate(
                ['user_id' => $user->id, 'topic_id' => $topic->id],
                ['course_id' => $topic->course_id, 'max_unlocked_index' => 0]
            );
            $progress = UserProgress::whereKey($progress->id)->lockForUpdate()->firstOrFail();
            $currentIndex = (int) $progress->max_unlocked_index;
            $expected = $items->get($currentIndex);

            if (! $expected) {
                return $progress;
            }

            if ((int) $expected['subtopic']->id !== $request->integer('subtopic_id') || $expected['type'] !== $request->input('item_type')) {
                abort(409, 'Only the next required learning item can be completed.');
            }

            if ($expected['type'] === 'assessment') {
                $batchId = CourseEnrollment::where('user_id', $user->id)
                    ->when($request->filled('batch_id'), fn ($query)=>$query->where('batch_id',$request->integer('batch_id')))
                    ->where('status', 'active')
                    ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->whereHas('batch.courses', fn ($query) => $query->where('courses.id', $topic->course_id))
                    ->value('batch_id');
                $hasScoredSubmission = QuizAttempt::where('user_id', $user->id)
                    ->where('course_id', $topic->course_id)
                    ->where('batch_id', $batchId)
                    ->where('subtopic_id', $expected['subtopic']->id)
                    ->whereNotNull('points_earned')
                    ->whereNotNull('points_possible')
                    ->exists();
                abort_unless($hasScoredSubmission, 422, 'A saved and scored assessment submission is required.');
            }

            $progress->max_unlocked_index = $currentIndex + 1;
            $awaitingAgreement = $topic->isPolicyPrerequisite()
                && !app(\App\Services\SubjectPolicy::class)->accepted($user->id, $topic->subject_id);
            if (!$awaitingAgreement && $progress->max_unlocked_index >= $items->count()) {
                $progress->completed_at ??= now();
            }
            $progress->save();

            return $progress;
        });

        return response()->json([
            'success' => true,
            'max_unlocked_index' => $progress->max_unlocked_index
        ]);
    }

    private function topicLearningItems(Topic $topic)
    {
        return $topic->subtopics()
            ->where('status', 'approved')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->flatMap(function (Subtopic $subtopic) {
                if ($subtopic->content_type === 'mock_exam') return [];
                if ($subtopic->content_type === 'zoom_link') return [['subtopic' => $subtopic, 'type' => 'zoom']];
                if ($subtopic->content_type !== 'subtopic') {
                    return [['subtopic' => $subtopic, 'type' => 'assessment']];
                }

                $items = [];
                if (filled($subtopic->instructions)) $items[] = ['subtopic' => $subtopic, 'type' => 'text'];
                if (filled($subtopic->documentation_path)) $items[] = ['subtopic' => $subtopic, 'type' => 'doc'];
                if (filled($subtopic->video_url) || filled($subtopic->video_path)) $items[] = ['subtopic' => $subtopic, 'type' => 'video'];
                if ($items === []) $items[] = ['subtopic' => $subtopic, 'type' => 'none'];
                return $items;
            })
            ->values();
    }

    public function submitQuiz(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $request->validate([
            'topic_id' => 'required|integer|exists:topics,id',
            'answers' => 'required|array',
        ]);

        $topicId = $request->input('topic_id');
        $topic = Topic::findOrFail($topicId);
        if (! $user->hasActiveEnrollment((int) $topic->course_id)) {
            return response()->json(['success' => false, 'message' => 'You are not enrolled in this course.'], 403);
        }
        app(\App\Services\SubjectPolicy::class)->authorizeTopic($user->id, $topic);
        $questionIds = session()->pull("topic_quiz_{$user->id}_{$topic->id}", []);
        $questionsById = $topic->quizQuestions()
            ->where('question_type', 'quiz')
            ->where('status', 'approved')
            ->whereIn('id', $questionIds)
            ->get()
            ->keyBy('id');
        $questions = collect($questionIds)->map(fn ($id) => $questionsById->get($id))->filter()->values();

        if (empty($questionIds) || $questions->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No active randomized quiz attempt was found. Please reopen the assessment.'], 422);
        }

        $submittedAnswers = $request->input('answers', []);
        $score = 0;
        $pointsEarned = 0.0;
        $pointsPossible = 0.0;
        $incorrectQuestions = [];
        $reviewQuestions = [];

        foreach ($questions as $index => $question) {
            $submitted = $submittedAnswers[$index] ?? null;
            $grade = $question->gradeAnswer($submitted);
            $pointsEarned += $grade['earned'];
            $pointsPossible += $grade['possible'];
            $reviewItem = ['question'=>$question->question,'imageUrl'=>$question->imageUrl(),'imagePosition'=>$question->image_position ?? 'before','learnerAnswer'=>$question->formatAnswerForReview($submitted),'correctAnswer'=>$question->correctAnswerForReview(),'rationale'=>$question->rationale ?: 'No rationale was provided.','rationaleVideoUrl'=>$question->rationale_video_url,'correct'=>(bool)$grade['correct']];
            $reviewQuestions[] = $reviewItem;
            if ($grade['correct']) $score++; else $incorrectQuestions[] = $reviewItem;
        }

        $total = $questions->count();
        $passingRatio = ((float) ($topic->quiz_passing_percentage ?? 80)) / 100;
        $passed = $pointsPossible > 0 && ($pointsEarned / $pointsPossible) >= $passingRatio;

        $attempt = QuizAttempt::create([
            'user_id' => $user->id,
            'course_id' => $topic->course_id,
            'batch_id' => CourseEnrollment::where('user_id', $user->id)->whereHas('batch.courses', fn ($query) => $query->where('courses.id', $topic->course_id))->where('status', 'active')->value('batch_id'),
            'topic_id' => $topicId,
            'assessment_type' => 'quiz',
            'score' => $score,
            'total' => $total,
            'points_earned' => $pointsEarned,
            'points_possible' => $pointsPossible,
            'passed' => $passed,
            'review_data' => $reviewQuestions,
        ]);

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'Topic Quiz Completed',
            'description' => 'Scored ' . $score . '/' . $total . ' in ' . $topic->title . ' quiz. Status: ' . ($passed ? 'Passed' : 'Failed'),
            'ip_address' => $request->ip()
        ]);

        if ($passed) {
            UserProgress::firstOrCreate([
                'user_id' => $user->id,
                'topic_id' => $topicId
            ], ['course_id' => $topic->course_id]);
        }

        $progress = UserProgress::where('user_id', $user->id)->where('course_id', $topic->course_id)
            ->whereNotIn('topic_id', app(\App\Services\SubjectPolicy::class)->unacceptedTopicIds($user->id, (int) $topic->course_id))->pluck('topic_id')->toArray();
        $totalTopics = Topic::where('course_id', $topic->course_id)->where('status', 'approved')->count();
        $completedCount = count($progress);

        return response()->json([
            'success' => true,
            'message' => $passed ? 'Topic completed!' : 'Quiz completed.',
            'passed' => $passed,
            'score' => $pointsEarned,
            'total' => $pointsPossible,
            'completedTopics' => $progress,
            'progressPercentage' => $totalTopics > 0 ? (int) round(($completedCount / $totalTopics) * 100) : 0,
            'modulesCompletedCount' => $completedCount,
            'hasCertificate' => Certificate::where('user_id', $user->id)->where('course_id', $topic->course_id)->exists(),
            'questions' => \App\Models\QuestionFlag::reviewQuestions($attempt, 'assessment'),
            'incorrectQuestions' => $incorrectQuestions,
        ]);
    }
}
