<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\TestBankController;
use App\Http\Controllers\ProfilePictureController;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\AdministratorMiddleware;
use App\Http\Middleware\RoleMiddleware;

// ─── CUSTOMER FRONTEND LANDING ───────────────────────────────
Route::get('/', [\App\Http\Controllers\BranchController::class, 'home']);
Route::get('/branches/{slug}', [\App\Http\Controllers\BranchController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('branches.show');
Route::get('/branches/{slug}/hero', [\App\Http\Controllers\BranchController::class, 'hero'])->where('slug', '[a-z0-9-]+')->name('branches.hero');
Route::get('/media/assessment-questions/{question}/image', [ExamController::class, 'questionImage'])
    ->whereNumber('question')->middleware('signed:relative')->name('assessment.question-image');

// ─── PUBLIC API ROUTES ─────────────────────────────────────────
Route::prefix('api')->group(function () {
    Route::get('/public/courses', [CourseController::class, 'getPublicCourses']);
    Route::get('/public/courses/{course}/topics', [CourseController::class, 'getPublicTopics']);
});

// ─── CUSTOMER BACKEND API ROUTES ─────────────────────────────
Route::prefix('api')->group(function () {
    // Auth Actions
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/register/verify', [AuthController::class, 'verifyRegistration']);
    Route::post('/auth/register/resend', [AuthController::class, 'resendRegistrationCode']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/session', [AuthController::class, 'session']);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);

    // Authenticated API endpoints
    Route::middleware(['auth', \App\Http\Middleware\EnsureClassStarted::class])->group(function () {
        Route::post('/profile/settings', [AuthController::class, 'updateSettings']);
        Route::get('/profile/picture', [ProfilePictureController::class, 'current']);
        Route::post('/profile/picture', [ProfilePictureController::class, 'store'])->middleware('throttle:12,1');
        Route::get('/profile/picture/{user}', [ProfilePictureController::class, 'show'])->whereNumber('user')->name('profile.picture.show');
        Route::get('/question-flags', [\App\Http\Controllers\QuestionFlagController::class, 'index']);
        Route::get('/question-flags/unread', [\App\Http\Controllers\QuestionFlagController::class, 'unread']);
        Route::post('/question-flags/{flag}/read', [\App\Http\Controllers\QuestionFlagController::class, 'read']);
        Route::post('/question-flags', [\App\Http\Controllers\QuestionFlagController::class, 'store'])->middleware('throttle:10,1');
        Route::post('/profile/email/verify', [AuthController::class, 'verifyEmailChange']);
        Route::post('/profile/email/resend', [AuthController::class, 'resendEmailChangeCode']);
        // Course & Progress
        Route::get('/courses', [CourseController::class, 'getCourses']);
        Route::get('/courses/{course}/topics', [CourseController::class, 'getTopics']);
        Route::post('/courses/{course}/subjects/{subject}/policy/accept', [CourseController::class, 'acceptSubjectPolicy']);
        Route::get('/courses/{course}/zoom-sessions', [CourseController::class, 'learnerZoomSessions']);
        Route::get('/courses/{course}/progress-report', [CourseController::class, 'assessmentProgressReport']);
        Route::get('/learning/videos/{subtopic}', [CourseController::class, 'streamSubtopicVideo'])
            ->middleware('signed')->name('learning.video');
        Route::get('/learning/documents/subtopics/{subtopic}', [CourseController::class, 'streamSubtopicDocument'])
            ->middleware('signed')->name('learning.document.subtopic');
        Route::get('/learning/documents/topics/{topic}', [CourseController::class, 'streamTopicDocument'])
            ->middleware('signed')->name('learning.document.topic');
        Route::get('/progress', [CourseController::class, 'getProgress']);
        Route::post('/progress/start', [CourseController::class, 'startTopic']);
        Route::post('/progress/unlock', [CourseController::class, 'unlockProgress']);
        Route::post('/quiz/attempt', [CourseController::class, 'submitQuiz']);

        // Vouchers
        Route::get('/payments/status', fn () => response()->json(['enabled'=>app(\App\Services\AutomaticPayments::class)->enabled(), 'message'=>\App\Services\AutomaticPayments::MESSAGE])->header('Cache-Control', 'no-store'));
        Route::post('/voucher/buy', [VoucherController::class, 'buy'])->middleware(\App\Http\Middleware\AutomaticPaymentMiddleware::class);
        Route::post('/voucher/verify', [VoucherController::class, 'verify']);
        Route::post('/voucher/redeem', [VoucherController::class, 'redeem']);
        Route::get('/packages', [PackageController::class, 'index']);
        Route::post('/packages/{package}/buy', [PackageController::class, 'buy'])->middleware(\App\Http\Middleware\AutomaticPaymentMiddleware::class);
        Route::get('/test-banks', [TestBankController::class, 'catalog']);
        Route::post('/test-banks/{testBank}/buy', [TestBankController::class, 'buy'])->middleware(\App\Http\Middleware\AutomaticPaymentMiddleware::class);
        Route::get('/test-banks/{testBank}/workspace', [TestBankController::class, 'workspace']);
        Route::post('/test-banks/{testBank}/quizzes', [TestBankController::class, 'storeLearnerQuiz']);
        Route::post('/test-banks/{testBank}/subjects/{subject}/quizzes', [TestBankController::class, 'storeSubjectQuiz']);
        Route::put('/test-banks/{testBank}/quizzes/{quiz}', [TestBankController::class, 'updateLearnerQuiz']);
        Route::delete('/test-banks/{testBank}/quizzes/{quiz}', [TestBankController::class, 'destroyLearnerQuiz']);
        Route::get('/test-banks/{testBank}/quizzes/{quiz}/questions', [TestBankController::class, 'quizQuestions']);
        Route::delete('/test-banks/{testBank}/quizzes/{quiz}/attempt', [TestBankController::class, 'invalidateQuizAttempt']);
        Route::post('/test-banks/{testBank}/quizzes/{quiz}/submit', [TestBankController::class, 'submitQuiz']);
        Route::post('/test-banks/{testBank}/quizzes/{quiz}/draft', [TestBankController::class, 'saveQuizDraft']);
        Route::get('/test-banks/enrolled', [TestBankController::class, 'enrolled']);

        // Exam & Certificate
        Route::get('/courses/{course}/exam/questions', [ExamController::class, 'getQuestions']);
        Route::post('/courses/{course}/exam/check', [ExamController::class, 'checkAssessmentProgress'])->middleware('throttle:180,1');
        Route::post('/courses/{course}/exam/submit', [ExamController::class, 'submit']);
        Route::get('/courses/{course}/exam/summary', [ExamController::class, 'mockExamSummary']);
        Route::get('/courses/{course}/subtopics/{subtopic}/assessment/questions', [ExamController::class, 'getSubtopicQuestions']);
        Route::post('/courses/{course}/subtopics/{subtopic}/assessment/check', [ExamController::class, 'checkAssessmentProgress'])->middleware('throttle:180,1');
        Route::post('/courses/{course}/subtopics/{subtopic}/assessment/questions', [ExamController::class, 'getSubtopicQuestions'])->middleware('throttle:10,1');
        Route::post('/courses/{course}/subtopics/{subtopic}/assessment/submit', [ExamController::class, 'submitSubtopic']);
        Route::get('/courses/{course}/subtopics/{subtopic}/assessment/summary', [ExamController::class, 'subtopicSummary']);
        Route::get('/courses/{course}/certificate', [ExamController::class, 'getCertificate']);

        // Notifications / Announcements API
        Route::get('/notifications', function () {
            $user = Auth::user();
            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
            }
            $announcements = \App\Models\Announcement::orderBy('created_at', 'desc')->get();
            $readIds = session()->get('read_announcements_' . $user->id, []);
            
            $notifications = $announcements->map(function ($a) use ($readIds) {
                return [
                    'id' => $a->id,
                    'title' => $a->title,
                    'message' => $a->content,
                    'created_at' => $a->created_at->toIso8601String(),
                    'is_read' => in_array($a->id, $readIds)
                ];
            });

            return response()->json([
                'success' => true,
                'notifications' => $notifications
            ]);
        });

        Route::post('/notifications/{id}/read', function ($id) {
            $user = Auth::user();
            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
            }
            $readIds = session()->get('read_announcements_' . $user->id, []);
            if (!in_array((int)$id, $readIds)) {
                $readIds[] = (int)$id;
                session()->put('read_announcements_' . $user->id, $readIds);
            }
            return response()->json(['success' => true]);
        });

        Route::post('/notifications/read-all', function () {
            $user = Auth::user();
            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
            }
            $ids = \App\Models\Announcement::pluck('id')->toArray();
            session()->put('read_announcements_' . $user->id, $ids);
            return response()->json(['success' => true]);
        });
    });

    // Public PayMongo return and webhook endpoints. Payment is verified server-side.
    Route::get('/payments/paymongo/success', [VoucherController::class, 'paymongoSuccess'])->name('payments.paymongo.success');
    Route::post('/payments/paymongo/webhook', [VoucherController::class, 'paymongoWebhook'])->name('payments.paymongo.webhook');
});

// ─── ADMIN DASHBOARD SYSTEM ──────────────────────────────────
Route::prefix('admin')->name('admin.')->group(function () {
    // Admin Guest Auth
    Route::get('/login', [AdminController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminController::class, 'login'])->name('login.submit');
    Route::get('/forgot-password', [\App\Http\Controllers\AdminPasswordController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [\App\Http\Controllers\AdminPasswordController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [\App\Http\Controllers\AdminPasswordController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [\App\Http\Controllers\AdminPasswordController::class, 'resetPassword'])->middleware('throttle:5,1')->name('password.update');
    Route::post('/logout', [AdminController::class, 'logout'])->name('logout');

    // Admin Protected Area
    Route::middleware([AdminMiddleware::class])->group(function () {
        Route::redirect('/', '/admin/dashboard');
        
        Route::get('/dashboard', [\App\Http\Controllers\ManagementDashboardController::class, 'index'])->name('dashboard');
        Route::middleware(RoleMiddleware::class.':admin')->group(function () {
            Route::get('/learner-view', [\App\Http\Controllers\LearnerPreviewController::class, 'index'])->name('learner-view');
            Route::get('/branches', [\App\Http\Controllers\BranchController::class, 'index'])->name('branches.index');
            Route::post('/branches', [\App\Http\Controllers\BranchController::class, 'store'])->name('branches.store');
            Route::put('/branches/domain', [\App\Http\Controllers\BranchController::class, 'updateDomain'])->name('branches.domain');
            Route::put('/branches/{branch}', [\App\Http\Controllers\BranchController::class, 'update'])->whereNumber('branch')->name('branches.update');
            Route::delete('/branches/{branch}', [\App\Http\Controllers\BranchController::class, 'destroy'])->whereNumber('branch')->middleware(AdministratorMiddleware::class)->name('branches.destroy');
            Route::get('/course-gamification', [\App\Http\Controllers\CourseGamificationController::class, 'index'])->name('gamification.index');
            Route::put('/course-gamification/{course}', [\App\Http\Controllers\CourseGamificationController::class, 'update'])->name('gamification.update');
        });
        Route::middleware(RoleMiddleware::class.':admin,instructor')->group(function () {
            Route::get('/question-flags', [\App\Http\Controllers\QuestionFlagController::class, 'manage'])->name('question-flags.index');
            Route::get('/question-flags/unread', [\App\Http\Controllers\QuestionFlagController::class, 'staffUnread'])->name('question-flags.unread');
            Route::post('/question-flags/{flag}/read', [\App\Http\Controllers\QuestionFlagController::class, 'staffRead'])->name('question-flags.read');
            Route::put('/question-flags/{flag}/reply', [\App\Http\Controllers\QuestionFlagController::class, 'reply'])->name('question-flags.reply');
        });

        // Users
        Route::post('/custom-assessment-types', [\App\Http\Controllers\CustomAssessmentTypeController::class, 'store'])->middleware(RoleMiddleware::class.':admin')->name('custom-assessment-types.store');
        Route::middleware(RoleMiddleware::class.':admin')->group(function () {
            Route::get('/users/{user}/profile', [AdminController::class, 'userProfile'])->name('users.profile');
            Route::patch('/users/{user}/profile', [AdminController::class, 'updateUserProfile'])->name('users.profile.update');
        });
        Route::middleware(RoleMiddleware::class.':admin,staff')->group(function () {
            Route::get('/users', [AdminController::class, 'users'])->name('users.index');
            Route::get('/users/{user}', [AdminController::class, 'showUser'])->name('users.show');
            Route::post('/users/{user}/toggle', [AdminController::class, 'toggleUserStatus'])->name('users.toggle');
        });
        Route::middleware(AdministratorMiddleware::class)->group(function () {
            Route::post('/users/{user}/role', [AdminController::class, 'updateUserRole'])->name('users.role');
            Route::get('/packages', [AdminController::class, 'packages'])->name('packages.index');
            Route::post('/packages', [AdminController::class, 'storePackage'])->name('packages.store');
            Route::put('/packages/{package}', [AdminController::class, 'updatePackage'])->name('packages.update');
            Route::delete('/packages/{package}', [AdminController::class, 'destroyPackage'])->name('packages.destroy');
        });
        Route::middleware(RoleMiddleware::class.':admin,staff')->group(function () {
            Route::get('/classes/batch-price-quote', [AdminController::class, 'quoteClassBatchPrice'])->middleware('throttle:30,1')->name('classes.batches.price-quote');
            Route::post('/classes/batches', [AdminController::class, 'storeClassBatch'])->name('classes.batches.store');
            Route::put('/classes/batches/{batch}', [AdminController::class, 'updateClassBatch'])->name('classes.batches.update');
            Route::delete('/classes/batches/{batch}', [AdminController::class, 'destroyClassBatch'])->name('classes.batches.destroy');
        });
        Route::middleware(RoleMiddleware::class.':admin,encoder')->group(function () {
            Route::get('/test-banks', [TestBankController::class, 'adminDirectory'])->name('test-banks.index');
            Route::get('/content/courses/{course}/test-banks', [TestBankController::class, 'adminIndex'])->name('content.test-banks.index');
            Route::post('/content/courses/{course}/test-banks', [TestBankController::class, 'store'])->name('content.test-banks.store');
            Route::put('/content/courses/{course}/test-banks/{testBank}', [TestBankController::class, 'update'])->name('content.test-banks.update');
            Route::post('/content/courses/{course}/test-banks/{testBank}/status', [TestBankController::class, 'toggleStatus'])->name('content.test-banks.status');
            Route::delete('/content/courses/{course}/test-banks/{testBank}', [TestBankController::class, 'destroy'])->middleware(AdministratorMiddleware::class)->name('content.test-banks.destroy');
            Route::get('/content/courses/{course}/test-banks/{testBank}/manage', [TestBankController::class, 'manage'])->name('content.test-banks.manage');
            Route::get('/content/courses/{course}/test-banks/{testBank}/enrollments', [TestBankController::class, 'enrollmentReport'])->middleware(AdministratorMiddleware::class)->name('content.test-banks.enrollments');
            Route::get('/content/courses/{course}/test-banks/{testBank}/simulation-preview', [TestBankController::class, 'previewSimulation'])->name('content.test-banks.simulation-preview');
            Route::post('/content/courses/{course}/test-banks/{testBank}/questions', [TestBankController::class, 'storeQuestion'])->name('content.test-banks.questions.store');
            Route::delete('/content/courses/{course}/test-banks/{testBank}/questions', [TestBankController::class, 'deleteAllQuestions'])->middleware([AdministratorMiddleware::class, 'throttle:5,1'])->name('content.test-banks.questions.delete-all');
            Route::post('/content/courses/{course}/test-banks/{testBank}/questions/import', [TestBankController::class, 'importQuestions'])->name('content.test-banks.questions.import');
            Route::put('/content/courses/{course}/test-banks/{testBank}/questions/{question}', [TestBankController::class, 'updateQuestion'])->name('content.test-banks.questions.update');
            Route::post('/content/courses/{course}/test-banks/{testBank}/questions/{question}/status', [TestBankController::class, 'toggleQuestionStatus'])->name('content.test-banks.questions.status');
            Route::post('/content/courses/{course}/test-banks/{testBank}/quizzes', [TestBankController::class, 'storeQuiz'])->name('content.test-banks.quizzes.store');
            Route::put('/content/courses/{course}/test-banks/{testBank}/quizzes/{quiz}', [TestBankController::class, 'updateQuiz'])->name('content.test-banks.quizzes.update');
            Route::delete('/content/courses/{course}/test-banks/{testBank}/quizzes/{quiz}', [TestBankController::class, 'destroyQuiz'])->name('content.test-banks.quizzes.destroy');
        });

        // Content
        Route::get('/content', [AdminController::class, 'contentCourses'])->middleware(RoleMiddleware::class.':admin,instructor,encoder')->name('content.index');
        Route::get('/classes', [AdminController::class, 'classManagement'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('classes.index');
        Route::get('/classes/batches/{batch}/zoom-sessions', [AdminController::class, 'classBatchZoomSessions'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('classes.batches.zoom-sessions');
        Route::post('/classes/batches/{batch}/zoom-sessions', [AdminController::class, 'storeClassBatchZoomSession'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('classes.batches.zoom-sessions.store');
        Route::put('/classes/batches/{batch}/zoom-sessions/{session}', [AdminController::class, 'updateClassBatchZoomSession'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('classes.batches.zoom-sessions.update');
        Route::delete('/classes/batches/{batch}/zoom-sessions/{session}', [AdminController::class, 'destroyClassBatchZoomSession'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('classes.batches.zoom-sessions.destroy');
        
        // Course specific content
        Route::prefix('/content/courses/{course}')->group(function () {
            Route::get('/topics', [AdminController::class, 'contentTopics'])->middleware(RoleMiddleware::class.':admin,instructor,encoder')->name('content.topics');
            Route::get('/subjects', [AdminController::class, 'contentSubjects'])->middleware(RoleMiddleware::class.':admin,instructor,encoder')->name('content.subjects');
            Route::get('/quizzes', [AdminController::class, 'contentQuizzes'])->middleware(RoleMiddleware::class.':admin,instructor,encoder')->name('content.quizzes');
            Route::get('/enrollments', [AdminController::class, 'courseEnrollments'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('content.enrollments');
            Route::get('/rankings', [AdminController::class, 'courseRankings'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('content.rankings');
            Route::get('/batches', [AdminController::class, 'courseBatches'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('content.batches');
            Route::post('/batches', [AdminController::class, 'storeCourseBatch'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('content.batches.store');
            Route::post('/batches/{batch}', [AdminController::class, 'updateCourseBatch'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('content.batches.update');
            Route::get('/batches/{batch}/zoom-sessions', [AdminController::class, 'batchZoomSessions'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('content.batches.zoom-sessions');
            Route::post('/batches/{batch}/zoom-sessions', [AdminController::class, 'storeBatchZoomSession'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('content.batches.zoom-sessions.store');
            Route::put('/batches/{batch}/zoom-sessions/{session}', [AdminController::class, 'updateBatchZoomSession'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('content.batches.zoom-sessions.update');
            Route::delete('/batches/{batch}/zoom-sessions/{session}', [AdminController::class, 'destroyBatchZoomSession'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('content.batches.zoom-sessions.destroy');
            Route::post('/enrollments/{user}/batch', [AdminController::class, 'reassignEnrollmentBatch'])->middleware(RoleMiddleware::class.':admin,staff')->name('content.enrollments.batch');
            Route::post('/enrollments/{user}/unenroll', [AdminController::class, 'unenrollCourseStudent'])->middleware(RoleMiddleware::class.':admin,staff')->name('content.enrollments.unenroll');
            Route::post('/assessment-attempts/reset', [AdminController::class, 'resetCourseAssessmentAttempt'])->middleware(RoleMiddleware::class.':admin,instructor,encoder')->name('content.assessment-attempts.reset');
            Route::post('/mock-exam/settings', [AdminController::class, 'updateMockExamSettings'])->middleware(RoleMiddleware::class.':admin,instructor,encoder')->name('content.mock-exam.settings');
            Route::post('/assessments/pass-rule', [AdminController::class, 'updateAssessmentPassRule'])->middleware(RoleMiddleware::class.':admin,instructor,encoder')->name('content.assessments.pass-rule');

            Route::middleware(RoleMiddleware::class.':admin,instructor,encoder')->group(function () {
            // Subjects CRUD
            Route::get('/subjects/{subject}/preview', [CourseController::class, 'previewSubject'])->name('content.subjects.preview');
            Route::post('/subjects/reorder', [AdminController::class, 'reorderSubjects'])->name('content.subjects.reorder');
            Route::post('/subjects/import', [AdminController::class, 'importSubject'])->middleware(\App\Http\Middleware\RoleMiddleware::class . ':admin')->name('content.subjects.import');
            Route::get('/subjects/import-options', [AdminController::class, 'importSubjectOptions'])->middleware(RoleMiddleware::class . ':admin')->name('content.subjects.import-options');
            Route::post('/subjects', [AdminController::class, 'storeSubject'])->name('content.subjects.store');
            Route::post('/subjects/{subject}', [AdminController::class, 'updateSubject'])->name('content.subjects.update');
            Route::post('/subjects/{subject}/approve', [AdminController::class, 'approveSubject'])->name('content.subjects.approve');
            Route::post('/subjects/{subject}/status', [AdminController::class, 'updateSubjectStatus'])->name('content.subjects.status');
            Route::post('/subjects/{subject}/visibility', [AdminController::class, 'updateSubjectVisibility'])->name('content.subjects.visibility');
            Route::delete('/subjects/{subject}', [AdminController::class, 'destroySubject'])->name('content.subjects.destroy');

            // Topics CRUD
            Route::post('/topics/reorder', [AdminController::class, 'reorderTopics'])->name('content.topics.reorder');
            Route::post('/topics/import', [AdminController::class, 'importTopic'])->name('content.topics.import');
            Route::post('/topics/{topic}/approve', [AdminController::class, 'approveTopic'])->name('content.topics.approve');
            Route::post('/topics', [AdminController::class, 'storeTopic'])->name('content.topics.store');
            Route::post('/topics/{topic}', [AdminController::class, 'updateTopic'])->name('content.topics.update');
            Route::delete('/topics/{topic}', [AdminController::class, 'destroyTopic'])->name('content.topics.destroy');

            // Subtopics CRUD
            Route::post('/assessment-defaults', [AdminController::class, 'updateAssessmentDefaults'])->name('content.assessment-defaults');
            Route::get('/subtopics/{subtopic}/preview/video', [CourseController::class, 'previewSubtopicVideo'])->name('content.subtopics.preview.video');
            Route::get('/subtopics/{subtopic}/preview/pdf', [CourseController::class, 'previewSubtopicPdf'])->name('content.subtopics.preview.pdf');
            Route::get('/subtopics/{subtopic}/preview/assessment', [ExamController::class, 'previewSubtopicQuestions'])->name('content.subtopics.preview.questions');
            Route::post('/subtopics/{subtopic}/preview/assessment', [ExamController::class, 'scoreSubtopicPreview'])->name('content.subtopics.preview.score');
            Route::post('/subtopics', [AdminController::class, 'storeSubtopic'])->name('content.subtopics.store');
            Route::post('/subtopics/{subtopic}/approve', [AdminController::class, 'approveSubtopic'])->name('content.subtopics.approve');
            Route::post('/subtopics/{subtopic}', [AdminController::class, 'updateSubtopic'])->name('content.subtopics.update');
            Route::delete('/subtopics/{subtopic}', [AdminController::class, 'destroySubtopic'])->name('content.subtopics.destroy');

            // Quizzes CRUD
            Route::post('/quizzes/approve-all', [AdminController::class, 'approveAllQuizzes'])->name('content.quizzes.approve-all');
            Route::post('/quizzes/{quiz}/approve', [AdminController::class, 'approveQuiz'])->name('content.quizzes.approve');
            Route::post('/quizzes', [AdminController::class, 'storeQuiz'])->name('content.quizzes.store');
            Route::post('/quizzes/bulk-import', [AdminController::class, 'bulkImportMultipleChoiceQuestions'])->name('content.quizzes.bulk-import');
            Route::post('/quizzes/{quiz}', [AdminController::class, 'updateQuiz'])->name('content.quizzes.update');
            Route::delete('/quizzes/{quiz}', [AdminController::class, 'destroyQuiz'])->name('content.quizzes.destroy');
            });
        });

        // Courses CRUD
        Route::post('/content/courses', [AdminController::class, 'storeCourse'])->middleware(RoleMiddleware::class.':admin,instructor,encoder')->name('content.courses.store');
        Route::post('/content/courses/{course}/clone', [AdminController::class, 'cloneCourse'])->middleware(RoleMiddleware::class.':admin')->name('content.courses.clone');
        Route::post('/content/courses/{course}', [AdminController::class, 'updateCourse'])->middleware(RoleMiddleware::class.':admin,instructor,encoder')->name('content.courses.update');
        Route::delete('/content/courses/{course}', [AdminController::class, 'destroyCourse'])->middleware(RoleMiddleware::class.':admin,instructor,encoder')->name('content.courses.destroy');

        // Activity Logs
        Route::get('/progress', [AdminController::class, 'progress'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('progress.index');
        Route::get('/progress/students', [AdminController::class, 'searchProgressStudents'])->middleware([RoleMiddleware::class.':admin,instructor,staff', 'throttle:120,1'])->name('progress.students');
        Route::get('/vouchers', [AdminController::class, 'vouchers'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('vouchers.index');
        Route::middleware(RoleMiddleware::class.':admin')->group(function () {
            Route::put('/vouchers/payment-mode', [\App\Http\Controllers\PaymentSettingsController::class, 'update'])->name('vouchers.payment-mode');
            Route::put('/vouchers/payment-setup', [\App\Http\Controllers\PaymentSettingsController::class, 'credentials'])->middleware('throttle:6,1')->name('vouchers.payment-setup');
            Route::post('/vouchers/assign', [\App\Http\Controllers\PaymentSettingsController::class, 'issue'])->name('vouchers.assign');
        });
        Route::post('/vouchers/generate', [AdminController::class, 'generateVouchers'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('vouchers.generate');
        
        Route::get('/certificates', [AdminController::class, 'certificates'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('certificates.index');
        Route::get('/reports', [AdminController::class, 'reports'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('reports.index');
        
        // Notifications
        Route::get('/notifications', [AdminController::class, 'announcements'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('notifications.index');
        Route::post('/notifications/create', [AdminController::class, 'createAnnouncement'])->middleware(RoleMiddleware::class.':admin,instructor,staff')->name('notifications.create');
        
        Route::get('/audit-logs', [AdminController::class, 'auditLogs'])->middleware(RoleMiddleware::class.':admin,instructor')->name('audit-logs.index');
        Route::get('/settings', [AdminController::class, 'settings'])->middleware(RoleMiddleware::class.':admin,instructor')->name('settings.index');
        Route::put('/settings/test-banks/{testBank}/simulation-access', [TestBankController::class, 'updateSimulationAccess'])->middleware(RoleMiddleware::class.':admin')->name('settings.simulation-access');
    });
});
