<?php

use App\Http\Controllers\Admin\ApprovalsController;
use App\Http\Controllers\Admin\BarangayDistributionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\JobPostingController;
use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\Employer\EmployerPortalController;
use App\Http\Controllers\EmployerRegistrationController;
use App\Http\Controllers\Jobseeker\JobseekerPortalController;
use App\Http\Controllers\JobseekerCredentialsController;
use App\Http\Controllers\JobseekerRegistrationController;
use App\Http\Controllers\Jpo\JpoBarangayDistributionController;
use App\Http\Controllers\Jpo\JpoPortalController;
use App\Http\Controllers\Lmo\LmoPortalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicJobController;
use App\Http\Controllers\Supervisor\SupervisorPortalController;
use App\Http\Controllers\Trainer\TrainerPortalController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('homepage');
})->name('home');

Route::get('/jobs', [PublicJobController::class, 'index'])->name('jobs.index');
Route::get('/jobs/{id}', [PublicJobController::class, 'show'])->name('jobs.show');

Route::get('/contact', [ContactController::class, 'index'])->name('contact');
Route::post('/contact', [ContactController::class, 'submit'])->name('contact.submit');

/*
|--------------------------------------------------------------------------
| Auth Routes
|--------------------------------------------------------------------------
*/

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.post');

Route::get('/dashboard', function () {
    $user = Auth::user();
    if (!$user) {
        return redirect()->route('login');
    }
    switch ($user->role) {
        case 'admin':
        case 'supervisor':
        case 'pesd_supervisor':
            return redirect('/admin/dashboard');
        case 'jpo':
            return redirect('/jpo/dashboard');
        case 'trainer':
            return redirect('/trainer/dashboard');
        case 'lmo':
            return redirect('/lmo/dashboard');
        case 'employer':
            return redirect('/employer/dashboard');
        case 'jobseeker':
        default:
            return redirect('/jobseeker/home');
    }
})->middleware('auth')->name('dashboard');

Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');

Route::middleware('auth')->group(function () {
    Route::get('/verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('/verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');
    Route::get('/confirm-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::get('/accreditations/{accreditationId}/documents/{documentKey}/{action}', [ApprovalsController::class, 'accreditationDocument'])
        ->whereIn('action', ['preview', 'download'])
        ->name('accreditation.documents');
});

/*
|--------------------------------------------------------------------------
| Jobseeker Registration Routes (Public)
|--------------------------------------------------------------------------
*/

Route::get('/jobseeker/register', [JobseekerRegistrationController::class, 'showRegistrationForm'])->name('jobseeker.register');
Route::post('/jobseeker/register', [JobseekerRegistrationController::class, 'register'])->name('jobseeker.register.post');
Route::post('/jobseeker/register/ocr-scan', [JobseekerRegistrationController::class, 'scanRegistrationId'])->middleware('throttle:15,1')->name('jobseeker.register.ocr_scan');
Route::get('/jobseeker/register/success', [JobseekerRegistrationController::class, 'success'])->name('jobseeker.register.success');

/*
|--------------------------------------------------------------------------
| Employer Registration Routes (Public)
|--------------------------------------------------------------------------
*/

Route::get('/employer/register', [EmployerRegistrationController::class, 'showRegistrationForm'])->name('employer.register');
Route::post('/employer/register', [EmployerRegistrationController::class, 'register'])->name('employer.register.post');
Route::get('/employer/register/success', [EmployerRegistrationController::class, 'success'])->name('employer.register.success');

/*
|--------------------------------------------------------------------------
| 1. Jobseeker Web Routes (Figure 7 - Web & Mobile)
|--------------------------------------------------------------------------
*/

Route::prefix('jobseeker')->name('jobseeker.')->group(function () {

    Route::get('/login', function () {
        return view('auth.login');
    })->name('login');

    Route::middleware(['auth'])->group(function () {
        // Home & Dashboard
        Route::get('/home', [JobseekerPortalController::class, 'index'])->name('home');

        // Job Search & AI Matching
        Route::get('/jobs', [JobseekerPortalController::class, 'jobs'])->name('jobs');
        Route::get('/jobs/{id}', [JobseekerPortalController::class, 'jobShow'])->name('jobs.show');
        Route::post('/jobs/{id}/apply', [JobseekerPortalController::class, 'apply'])->name('jobs.apply');

        // Application Pipeline & Tracking
        Route::get('/applications', [JobseekerPortalController::class, 'applications'])->name('applications');
        Route::post('/applications/{id}/accept-offer', [JobseekerPortalController::class, 'acceptOffer'])->name('applications.accept_offer');
        Route::post('/applications/{id}/decline-offer', [JobseekerPortalController::class, 'declineOffer'])->name('applications.decline_offer');
        Route::delete('/applications/{id}/withdraw', [JobseekerPortalController::class, 'withdrawApplication'])->name('applications.withdraw');
        Route::post('/resignation/request', [JobseekerPortalController::class, 'requestResignation'])->name('resignation.request');

        // Training Programs, Lessons & Quizzes
        Route::get('/training', [JobseekerPortalController::class, 'trainingIndex'])->name('training');
        Route::get('/training/skills', [JobseekerPortalController::class, 'trainingSkills'])->name('training.skills');
        Route::get('/training/enrollments', [JobseekerPortalController::class, 'trainingEnrollments'])->name('training.enrollments');
        Route::post('/training/{id}/enroll', [JobseekerPortalController::class, 'enrollTraining'])->name('training.enroll');
        Route::get('/training/{id}', [JobseekerPortalController::class, 'trainingShow'])->name('training.show');
        Route::get('/training/{id}/quiz', [JobseekerPortalController::class, 'trainingQuiz'])->name('training.quiz');
        Route::post('/training/{course}/quiz', [JobseekerPortalController::class, 'submitQuiz'])->name('training.quiz.submit');
        Route::get('/certificates/{id}/preview', [JobseekerPortalController::class, 'previewCertificate'])->name('certificates.preview');

        // Document Hub & Verification
        Route::get('/documents', [JobseekerPortalController::class, 'documents'])->name('documents');
        Route::get('/documents/{category}/preview', [JobseekerPortalController::class, 'previewDocument'])->name('documents.preview');
        Route::post('/documents/upload', [JobseekerPortalController::class, 'uploadDocument'])->name('documents.upload');
        Route::delete('/documents/{category}', [JobseekerPortalController::class, 'deleteDocument'])->name('documents.delete');

        // ID Verification Page (Auto vs Manual)
        // Redirects to Document Hub since the design was merged there
        Route::get('/id-verification', function () {
            return redirect()->route('jobseeker.documents');
        })->name('idverification');
        Route::post('/id-verification/cancel', [JobseekerPortalController::class, 'cancelManualReview'])->name('idverification.cancel');
        Route::post('/id-verification/manual', [JobseekerPortalController::class, 'submitManualReview'])->name('idverification.manual');
        // Notification Center
        Route::get('/notifications', [JobseekerPortalController::class, 'notifications'])->name('notifications');
        Route::post('/notifications/{id}/read', [JobseekerPortalController::class, 'markNotificationRead'])->name('notifications.read');
        Route::post('/notifications/read-all', [JobseekerPortalController::class, 'markAllNotificationsRead'])->name('notifications.read_all');

        // Profile & Skills Matrix
        Route::get('/profile', [JobseekerPortalController::class, 'profile'])->name('profile');
        Route::post('/profile/update', [JobseekerPortalController::class, 'updateProfile'])->name('profile.update_info');
        Route::put('/profile', [JobseekerPortalController::class, 'updateProfile'])->name('profile.update');
        Route::post('/profile/skills/sync', [JobseekerPortalController::class, 'syncSkills'])->name('profile.update_skills');
        Route::post('/profile/skills', [JobseekerPortalController::class, 'addSkill'])->name('profile.skills.add');
        Route::delete('/profile/skills/{id}', [JobseekerPortalController::class, 'removeSkill'])->name('profile.skills.remove');
        Route::post('/password/change', [JobseekerPortalController::class, 'changePassword'])->name('password.change');
        Route::post('/profile/photo', [JobseekerPortalController::class, 'uploadProfilePhoto'])->name('profile.upload_photo');
    });
});

/*
|--------------------------------------------------------------------------
| 2. Employer Routes (Figure 9)
|--------------------------------------------------------------------------
*/

Route::prefix('employer')->name('employer.')->group(function () {

    Route::get('/login', function () {
        return view('auth.login');
    })->name('login');

    Route::middleware(['auth'])->group(function () {
        // Dashboard
        Route::get('/home', [EmployerPortalController::class, 'homepage'])->name('home');
        Route::get('/dashboard', [EmployerPortalController::class, 'homepage'])->name('dashboard');

        // 1. Manage Job Postings (Full CRUD, Bulk CSV Upload & Administration Review)
        Route::get('/job-postings', [EmployerPortalController::class, 'jobPostings'])->name('job-postings');
        Route::get('/job-postings/create', [EmployerPortalController::class, 'createJobPosting'])->name('job-postings.create');
        Route::get('/job-postings/csv-template', [EmployerPortalController::class, 'downloadJobPostingsCsvTemplate'])->name('job-postings.csv_template');
        Route::post('/job-postings/bulk-csv', [EmployerPortalController::class, 'bulkUploadJobPostingsCsv'])->name('job-postings.bulk_csv');
        Route::post('/job-postings', [EmployerPortalController::class, 'storeJobPosting'])->name('job-postings.store');
        Route::get('/job-postings/{id}', [EmployerPortalController::class, 'showJobPosting'])->name('job-postings.show');
        Route::get('/job-postings/{id}/edit', [EmployerPortalController::class, 'editJobPosting'])->name('job-postings.edit');
        Route::put('/job-postings/{id}', [EmployerPortalController::class, 'updateJobPosting'])->name('job-postings.update');
        Route::post('/job-postings/{id}/update', [EmployerPortalController::class, 'updateJobPosting'])->name('job-postings.update.post');
        Route::delete('/job-postings/{id}', [EmployerPortalController::class, 'destroyJobPosting'])->name('job-postings.destroy');
        Route::post('/job-postings/{id}/close', [EmployerPortalController::class, 'closeJobPosting'])->name('job-postings.close');

        // 2. Pass Accreditation Papers (Send to JPO)
        Route::get('/accreditation', [EmployerPortalController::class, 'accreditation'])->name('accreditation');
        Route::post('/accreditation/upload', [EmployerPortalController::class, 'submitAccreditation'])->name('accreditation.upload');
        Route::post('/accreditation/submit', [EmployerPortalController::class, 'submitAccreditation'])->name('accreditation.submit');
        Route::get('/accreditation/print', [EmployerPortalController::class, 'printCertificate'])->name('accreditation.print');
        // 3. Review Referred Jobseekers (From JPO) & Schedule Interview / Hire / Mark Not Qualified
        Route::get('/referred-jobseekers', [EmployerPortalController::class, 'referredJobseekers'])->name('referred-jobseekers');
        Route::get('/applications', [EmployerPortalController::class, 'referredJobseekers'])->name('applications');
        Route::get('/applicants/{id}/documents/{documentIndex}', [EmployerPortalController::class, 'viewApplicantDocument'])->name('applicants.documents.show');
        Route::post('/applicants/{id}/status', [EmployerPortalController::class, 'updateApplicantStatus'])->name('applicants.update_status');
        Route::post('/applicants/{id}/resignation', [EmployerPortalController::class, 'respondResignation'])->name('applicants.resignation');

        // 4. Generate & View Placement Reports (Send to JPO)
        Route::get('/placement-reports', [EmployerPortalController::class, 'placementReports'])->name('placement-reports');
        Route::post('/placement-reports/generate', [EmployerPortalController::class, 'generatePlacementReport'])->name('placement-reports.generate');
        Route::get('/placement-reports/{id}', [EmployerPortalController::class, 'showPlacementReport'])->name('placement-reports.show');
        Route::get('/placement-reports/{id}/print', [EmployerPortalController::class, 'showPlacementReport'])->name('placement-reports.print');

        // 5. Company Profile & Password Management
        Route::get('/profile', [EmployerPortalController::class, 'profile'])->name('profile');
        Route::post('/profile/update', [EmployerPortalController::class, 'updateProfile'])->name('profile.update');
        Route::put('/profile', [EmployerPortalController::class, 'updateProfile'])->name('profile.update.put');
        Route::post('/password/reset', [EmployerPortalController::class, 'resetPassword'])->name('password.reset');
        Route::post('/password/change', [EmployerPortalController::class, 'resetPassword'])->name('password.change');

        // 6. Notifications Center
        Route::get('/notifications', [EmployerPortalController::class, 'notifications'])->name('notifications');
        Route::post('/notifications/read-all', [EmployerPortalController::class, 'markAllNotificationsRead'])->name('notifications.read_all');
        Route::post('/notifications/{id}/read', [EmployerPortalController::class, 'markNotificationRead'])->name('notifications.read');

        // 7. Official Accreditation Certificate
        Route::get('/certificate', [EmployerPortalController::class, 'certificate'])->name('certificate');
        Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
            Route::get('/evaluations/jobseekers', [ApprovalsController::class, 'evaluateJobseekers'])->name('evaluations.jobseekers');
            Route::post('/evaluations/jobseekers/{id}/refer', [ApprovalsController::class, 'referJobseeker'])->name('evaluations.refer');
        });
    });
});

/*
|--------------------------------------------------------------------------
| 3. Job Placement Officer (JPO) Routes (Figure 8)
|--------------------------------------------------------------------------
*/

Route::prefix('jpo')->name('jpo.')->middleware(['auth', 'jpo'])->group(function () {

    // Dashboard
    Route::get('/dashboard', [JpoPortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/idverification', [JpoPortalController::class, 'idVerification'])->name('idverification.index');
    Route::post('/idverification/jobseekers/{id}/approve', [JpoPortalController::class, 'approveJobseeker'])->name('idverification.approve');
    Route::post('/idverification/jobseekers/{id}/reject', [JpoPortalController::class, 'rejectJobseeker'])->name('idverification.reject');

    // Client User Provisioning (Jobseeker & Employer)
    Route::get('/users/create', [JpoPortalController::class, 'createUser'])->name('users.create');
    Route::post('/users', [JpoPortalController::class, 'storeUser'])->name('users.store');

    // 1. Evaluate Jobseekers (Refer to Employer) & NSRP Form
    Route::get('/evaluations/jobseekers', [JpoPortalController::class, 'evaluateJobseekers'])->name('evaluations.jobseekers');
    Route::get('/evaluations/jobseekers/{id}/documents/{documentIndex}', [JpoPortalController::class, 'viewJobseekerDocument'])->name('evaluations.jobseekers.documents.show');
    Route::post('/evaluations/jobseekers/{id}/refer', [JpoPortalController::class, 'referJobseeker'])->name('evaluations.jobseekers.refer');
    Route::post('/evaluations/jobseekers/{id}/approve', [JpoPortalController::class, 'approveJobseeker'])->name('evaluations.jobseekers.approve');
    Route::post('/evaluations/jobseekers/{id}/disapprove', [JpoPortalController::class, 'rejectJobseeker'])->name('evaluations.jobseekers.disapprove');
    Route::get('/evaluations/jobseekers/{id}/nsrp', [JpoPortalController::class, 'showNsrpForm'])->name('evaluations.jobseekers.nsrp');

    // 2. Evaluate Accreditation Papers (Recommend or Reject; official accreditation is Admin-only)
    Route::get('/evaluations/accreditations', [JpoPortalController::class, 'evaluateAccreditations'])->name('evaluations.accreditations');
    Route::post('/evaluations/accreditations/{id}/recommend', [JpoPortalController::class, 'recommendAccreditation'])->name('evaluations.accreditations.recommend');
    Route::get('/evaluations/accreditations/{id}/certificate', [JpoPortalController::class, 'certificate'])->name('evaluations.accreditations.certificate');
    Route::post('/evaluations/accreditations/{id}/document-status', [JpoPortalController::class, 'updateDocumentStatus'])->name('evaluations.accreditations.document-status');
    Route::get('/evaluations/accreditations/{id}/print', [JpoPortalController::class, 'printAccreditation'])->name('evaluations.accreditations.print');

    // 3. Evaluate Placement Reports (Send to Admin)
    Route::get('/evaluations/placement-reports', [JpoPortalController::class, 'evaluatePlacementReports'])->name('evaluations.placement-reports');
    Route::get('/placement-reports', [JpoPortalController::class, 'evaluatePlacementReports'])->name('placement-reports');
    Route::post('/evaluations/placement-reports/{id}/forward', [JpoPortalController::class, 'forwardPlacementReport'])->name('evaluations.placement-reports.forward');
    Route::get('/evaluations/placement-reports/{id}', [JpoPortalController::class, 'showPlacementReport'])->name('evaluations.placement-reports.show');
    Route::get('/evaluations/placement-reports/{id}/print', [JpoPortalController::class, 'showPlacementReport'])->name('evaluations.placement-reports.print');

    // 4. Barangay Distribution (Operational Read-Only Summary for BESD Coordination & Job Fairs)
    Route::get('/barangay-distribution', [JpoBarangayDistributionController::class, 'index'])->name('barangay-distribution');

    // Officer Profile & Security Settings
    Route::get('/profile', [JpoPortalController::class, 'profile'])->name('profile');
    Route::post('/profile/update', [JpoPortalController::class, 'updateProfile'])->name('profile.update');
    Route::post('/profile/password', [JpoPortalController::class, 'resetPassword'])->name('password.update');
    Route::post('/profile/reset-password', [JpoPortalController::class, 'resetPassword'])->name('profile.password');
    Route::get('/notifications', [JpoPortalController::class, 'notifications'])->name('notifications');
    Route::post('/notifications/read-all', [JpoPortalController::class, 'markAllNotificationsRead'])->name('notifications.read_all');
    Route::post('/notifications/{id}/read', [JpoPortalController::class, 'markNotificationRead'])->name('notifications.read');

    // Approve Jobseeker
    Route::get('/jobseekers', [JpoPortalController::class, 'jobseekers'])->name('jobseekers.index');
    Route::put('/jobseekers/{id}/credentials', [JobseekerCredentialsController::class, 'update'])->name('jobseekers.credentials.update');
    // The valid-ID route is also used by the status directory.
    Route::get('/jobseekers/{id}/valid-id', [JpoPortalController::class, 'viewJobseekerValidId'])->name('jobseekers.valid-id');
});

/*
|--------------------------------------------------------------------------
| 4. PESD Supervisor Routes (Figure 11)
|--------------------------------------------------------------------------
*/

Route::prefix('supervisor')->name('supervisor.')->middleware(['auth'])->group(function () {
    // Supervisor role removed - redirect all traffic to Admin portal
    Route::get('/dashboard', fn() => redirect()->route('admin.dashboard'))->name('dashboard');
    Route::get('/accreditations', fn() => redirect()->route('admin.approvals.index'))->name('accreditations');
    Route::post('/accreditations/{id}/approve', fn() => redirect()->route('admin.approvals.index'))->name('accreditations.approve');
    Route::get('/profile', fn() => redirect()->route('admin.profile'))->name('profile');
    Route::get('/notifications', fn() => redirect()->route('admin.notifications'))->name('notifications');
    Route::any('{any}', fn() => redirect()->route('admin.dashboard'))->where('any', '.*');
});

/*
|--------------------------------------------------------------------------
| 5. Trainer Routes (Figure 12)
|--------------------------------------------------------------------------
*/

Route::prefix('trainer')->name('trainer.')->middleware(['auth', 'trainer'])->group(function () {

    // Dashboard
    Route::get('/dashboard', [TrainerPortalController::class, 'dashboard'])->name('dashboard');

    // 1. Manage Enrollments
    Route::get('/enrollments', [TrainerPortalController::class, 'enrollments'])->name('enrollments.index');

    // 2. Update Enrollment Status & Mark Completion
    Route::post('/enrollments/{id}/status', [TrainerPortalController::class, 'updateEnrollmentStatus'])->name('enrollments.status');
    Route::post('/enrollments/{id}/complete', [TrainerPortalController::class, 'markCompletion'])->name('enrollments.complete');
    Route::post('/enrollments/{id}/demo-confirmation', [TrainerPortalController::class, 'confirmDemoReturn'])->name('enrollments.demo-confirmation');

    // 3. Conduct Assessment / Evaluate Training Course Answer
    Route::get('/enrollments/{id}/assessment', [TrainerPortalController::class, 'conductAssessment'])->name('enrollments.assessment');
    Route::post('/enrollments/{id}/assessment', [TrainerPortalController::class, 'submitAssessment'])->name('enrollments.assessment.submit');
    Route::get('/enrollments/{id}/evaluate', [TrainerPortalController::class, 'evaluateAnswer'])->name('enrollments.evaluate');
    Route::post('/enrollments/{id}/evaluate', [TrainerPortalController::class, 'evaluateAnswer'])->name('enrollments.evaluate.submit');

    // 4. Generate Certificate
    Route::post('/enrollments/{id}/certificate', [TrainerPortalController::class, 'generateCertificate'])->name('enrollments.certificate');
    Route::get('/certificates/{id}/preview', [TrainerPortalController::class, 'previewCertificate'])->name('certificates.preview');

    // Course Modules & Full CRUD
    Route::get('/courses', [TrainerPortalController::class, 'courses'])->name('courses');
    Route::post('/courses', [TrainerPortalController::class, 'storeCourse'])->name('courses.store');
    Route::get('/courses/{id}/enrollments', [TrainerPortalController::class, 'courseEnrollments'])->name('courses.enrollments');
    Route::get('/courses/{id}', [TrainerPortalController::class, 'showCourse'])->name('courses.show');
    Route::put('/courses/{id}', [TrainerPortalController::class, 'updateCourse'])->name('courses.update');
    Route::delete('/courses/{id}', [TrainerPortalController::class, 'destroyCourse'])->name('courses.destroy');
    Route::post('/courses/{id}/archive', [TrainerPortalController::class, 'archiveCourse'])->name('courses.archive');

    // Trainer Assessment Question Management (Trainer-authored)
    Route::post('/courses/{id}/assessments', [TrainerPortalController::class, 'storeAssessment'])->name('courses.assessments.store');
    Route::put('/courses/{id}/assessments/{assessmentId}', [TrainerPortalController::class, 'updateAssessment'])->name('courses.assessments.update');
    Route::delete('/courses/{id}/assessments/{assessmentId}', [TrainerPortalController::class, 'destroyAssessment'])->name('courses.assessments.destroy');

    // Collaborator Trainer Accounts (Requires Admin Approval)
    Route::get('/collaborators', [TrainerPortalController::class, 'collaborators'])->name('collaborators');
    Route::post('/collaborators', [TrainerPortalController::class, 'storeCollaborator'])->name('collaborators.store');

    // Training Skills Enrollment
    Route::get('/skills-enrollment', [TrainerPortalController::class, 'skillsEnrollment'])->name('skills.enrollment');
    Route::post('/skills-enrollment', [TrainerPortalController::class, 'storeSkillsEnrollment'])->name('skills.enrollment.store');

    // Profile & Password Reset
    Route::get('/profile', [TrainerPortalController::class, 'profile'])->name('profile');
    Route::post('/profile/update', [TrainerPortalController::class, 'updateProfile'])->name('profile.update');
    Route::post('/profile/reset-password', [TrainerPortalController::class, 'resetPassword'])->name('password.update');

    // Notifications
    Route::get('/notifications', [TrainerPortalController::class, 'notifications'])->name('notifications');
    Route::post('/notifications/read-all', [TrainerPortalController::class, 'markAllNotificationsRead'])->name('notifications.read_all');
    Route::post('/notifications/{id}/read', [TrainerPortalController::class, 'markNotificationRead'])->name('notifications.read');

    // 5.1. Trainer-Authored Certificate Content Management
    Route::get('/courses/{id}/certificate-content', [TrainerPortalController::class, 'showCertificateContent'])->name('courses.certificate-content');
    Route::post('/courses/{id}/certificate-content', [TrainerPortalController::class, 'updateCertificateContent'])->name('courses.certificate-content.update');
});

/*
|--------------------------------------------------------------------------
| 6. Labor Market Information Officer (LMO) Routes (Figure 13)
|--------------------------------------------------------------------------
*/

Route::prefix('lmo')->name('lmo.')->middleware(['auth'])->group(function () {
    // LMO role removed - Admin handles all responsibilities
    Route::get('/dashboard', fn() => redirect()->route('admin.dashboard'))->name('dashboard');
    Route::get('/jobseekers/supervise', fn() => redirect()->route('admin.jobseekers.index'))->name('jobseekers.supervise');
    Route::get('/analytics', fn() => redirect()->route('admin.dashboard'))->name('analytics.index');
    Route::get('/profile', fn() => redirect()->route('admin.profile'))->name('profile');
    Route::get('/notifications', fn() => redirect()->route('admin.notifications'))->name('notifications');
    Route::any('{any}', fn() => redirect()->route('admin.dashboard'))->where('any', '.*');
});

/*
|--------------------------------------------------------------------------
| 7. Admin Routes (Figure 10)
|--------------------------------------------------------------------------
*/

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Manage Approvals Center (3 Pillars: Jobs, Accreditations, Placement Reports)
    Route::get('/approvals', [ApprovalsController::class, 'index'])->name('approvals.index');
    Route::get('/idverification', [ApprovalsController::class, 'idVerification'])->name('idverification.index');
    Route::post('/approvals/job-postings/{id}/approve', [ApprovalsController::class, 'approveJobPosting'])->name('approvals.job-postings.approve');
    Route::post('/approvals/job-postings/{id}/reject', [ApprovalsController::class, 'rejectJobPosting'])->name('approvals.job-postings.reject');
    Route::post('/approvals/accreditations/{id}/approve', [ApprovalsController::class, 'approveAccreditation'])->name('approvals.accreditations.approve');
    Route::post('/approvals/accreditations/{id}/reject', [ApprovalsController::class, 'rejectAccreditation'])->name('approvals.accreditations.reject');
    Route::get('/approvals/accreditations/{id}/print', [ApprovalsController::class, 'printAccreditation'])->name('approvals.accreditations.print');
    Route::post('/approvals/placement-reports/{id}/approve', [ApprovalsController::class, 'approvePlacementReport'])->name('approvals.placement-reports.approve');
    Route::post('/approvals/placement-reports/{id}/reject', [ApprovalsController::class, 'rejectPlacementReport'])->name('approvals.placement-reports.reject');
    Route::post('/approvals/trainers/{id}/approve', [ApprovalsController::class, 'approveTrainer'])->name('approvals.trainers.approve');
    Route::post('/approvals/trainers/{id}/reject', [ApprovalsController::class, 'rejectTrainer'])->name('approvals.trainers.reject');
    Route::post('/approvals/jobseekers/{id}/approve', [ApprovalsController::class, 'approveJobseeker'])->name('approvals.jobseekers.approve');
    Route::post('/approvals/jobseekers/{id}/reject', [ApprovalsController::class, 'rejectJobseeker'])->name('approvals.jobseekers.reject');
    Route::put('/jobseekers/{id}/credentials', [JobseekerCredentialsController::class, 'update'])->name('jobseekers.credentials.update');

    // Placement Reports Management Directory
    Route::get('/placement-reports', [ApprovalsController::class, 'placementReports'])->name('placement-reports.index');
    Route::get('/placement-reports/{id}', [ApprovalsController::class, 'showPlacementReport'])->name('placement-reports.show');
    Route::get('/placement-reports/{id}/print', [ApprovalsController::class, 'showPlacementReport'])->name('placement-reports.print');

    // View Jobseeker Status Directory
    Route::get('/jobseekers', [ApprovalsController::class, 'jobseekers'])->name('jobseekers.index');
    Route::get('/jobseekers/{id}/valid-id', [ApprovalsController::class, 'viewJobseekerValidId'])->name('jobseekers.valid-id');

    // Employee Account Management (Create, Activate, Deactivate)
    Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserManagementController::class, 'create'])->name('users.create');
    Route::post('/users', [UserManagementController::class, 'store'])->name('users.store');
    Route::get('/users/{id}/edit', [UserManagementController::class, 'edit'])->name('users.edit');
    Route::put('/users/{id}', [UserManagementController::class, 'update'])->name('users.update');
    Route::post('/users/{id}/toggle-status', [UserManagementController::class, 'toggleStatus'])->name('users.toggle-status');
    Route::post('/users/{id}/approve', [UserManagementController::class, 'approve'])->name('users.approve');
    Route::delete('/users/{id}', [UserManagementController::class, 'destroy'])->name('users.destroy');

    // Employer Management
    Route::get('/accreditations/{accreditationId}/documents/{documentKey}/{action}', [ApprovalsController::class, 'accreditationDocument'])
        ->whereIn('action', ['preview', 'download'])
        ->name('accreditation.documents');

    Route::get('/employers', function (Request $request) {
        $query = DB::table('employers')
            ->leftJoin('users', 'employers.user_id', '=', 'users.user_id')
            ->leftJoin('user_profiles', 'users.user_id', '=', 'user_profiles.user_id')
            ->leftJoin('employer_accreditation', 'employers.employer_id', '=', 'employer_accreditation.employer_id')
            ->select(
                'employers.*',
                'users.user_id',
                'users.email',
                'users.status as user_status',
                'users.is_approved as user_approved',
                'users.created_at as user_created_at',
                DB::raw("COALESCE(user_profiles.full_name, employers.contact_person) as contact_person"),
                DB::raw("COALESCE(user_profiles.phone, employers.contact_phone) as contact_number"),
                'employer_accreditation.accreditation_id',
                'employer_accreditation.documents',
                'employer_accreditation.status as accreditation_status',
                'employer_accreditation.document_status',
                'employer_accreditation.document_incomplete_reason',
                'employer_accreditation.jpo_reviewed',
                'employer_accreditation.jpo_remarks'
            )
            ->selectRaw('(SELECT COUNT(*) FROM job_postings WHERE employer_id = employers.employer_id) as jobs_count');

        if ($request->has('search') && $request->search != '') {
            $query->where('employers.company_name', 'LIKE', '%' . $request->search . '%');
        }

        if ($request->has('status') && $request->status != '') {
            if ($request->status == 'accredited') {
                $query->where('employers.is_accredited', 1);
            } elseif ($request->status == 'pending') {
                $query->where('employers.is_accredited', 0);
            }
        }

        $employers = $query
            ->orderByDesc('users.created_at')
            ->orderByDesc('employers.employer_id')
            ->paginate(15)
            ->withQueryString();

        $totalEmployers = DB::table('employers')->count();
        $accreditedEmployers = DB::table('employers')->where('is_accredited', 1)->count();
        $pendingAccreditation = DB::table('employers')->where('is_accredited', 0)->count();

        return view('admin.employers', compact('employers', 'totalEmployers', 'accreditedEmployers', 'pendingAccreditation'));
    })->name('employers');

    Route::post('/employers/{id}/accredit', function (\Illuminate\Http\Request $request, $id) {
        $employer = DB::table('employers')->where('employer_id', $id)->first();
        if (!$employer) {
            return response()->json(['success' => false, 'error' => 'Employer not found.'], 404);
        }

        $accreditation = DB::table('employer_accreditation')->where('employer_id', $id)->first();
        $certNo = ($accreditation && !empty($accreditation->certificate_no))
            ? $accreditation->certificate_no
            : ('DMDP-EMP-' . date('Y') . '-' . str_pad($id, 5, '0', STR_PAD_LEFT));

        DB::table('employers')->where('employer_id', $id)->update([
            'is_accredited' => 1,
            'accredited_at' => now()->toDateString(),
        ]);

        if ($accreditation) {
            DB::table('employer_accreditation')->where('employer_id', $id)->update([
                'status' => 'admin_approved',
                'admin_approved' => 1,
                'admin_approved_at' => now(),
                'approved_at' => now()->toDateString(),
                'certificate_no' => $certNo,
                'certificate_issued_at' => now(),
                'certificate_issued_by' => Auth::id(),
                'admin_rejection_remarks' => null,
            ]);
        } else {
            DB::table('employer_accreditation')->insert([
                'employer_id' => $id,
                'status' => 'admin_approved',
                'admin_approved' => 1,
                'admin_approved_at' => now(),
                'approved_at' => now()->toDateString(),
                'certificate_no' => $certNo,
                'certificate_issued_at' => now(),
                'certificate_issued_by' => Auth::id(),
                'documents' => json_encode([]),
                'submitted_at' => now(),
            ]);
        }

        if ($employer->user_id) {
            DB::table('users')->where('user_id', $employer->user_id)->update([
                'account_status' => 'verified',
                'is_approved' => 1,
                'updated_at' => now(),
            ]);

            \App\Models\Notification::create([
                'user_id' => $employer->user_id,
                'title' => 'Official Accreditation Granted & Certificate Issued!',
                'message' => "Congratulations! {$employer->company_name} is now officially accredited with DMDP Cebu City (Certificate No: {$certNo}).",
                'type' => 'approval',
                'is_read' => false,
                'related_id' => $id,
            ]);
        }

        return response()->json([
            'success' => "Employer '{$employer->company_name}' accredited successfully. Certificate {$certNo} issued.",
            'certificate_no' => $certNo
        ]);
    })->name('employers.accredit');

    Route::post('/employers/{id}/disaccredit', [ApprovalsController::class, 'disaccreditEmployer'])->name('employers.disaccredit');

    Route::post('/employers/{id}/reject', function (\Illuminate\Http\Request $request, $id) {
        $request->validate([
            'remarks' => 'required|string|min:5',
        ], [
            'remarks.required' => 'Mandatory administrative remarks are required when returning an accreditation application to JPO.',
        ]);

        $employer = DB::table('employers')->where('employer_id', $id)->first();
        if (!$employer) {
            return response()->json(['success' => false, 'error' => 'Employer not found.'], 404);
        }

        $remarks = $request->input('remarks');

        DB::table('employers')->where('employer_id', $id)->update([
            'is_accredited' => 0,
        ]);

        DB::table('employer_accreditation')->where('employer_id', $id)->update([
            'status' => 'submitted_to_jpo',
            'admin_approved' => 0,
            'jpo_reviewed' => 0,
            'admin_rejection_remarks' => $remarks,
        ]);

        $jpos = \App\Models\User::where('role', 'jpo')->get();
        foreach ($jpos as $jpo) {
            \App\Models\Notification::create([
                'user_id' => $jpo->user_id,
                'title' => 'Accreditation Returned to JPO',
                'message' => "Employer '{$employer->company_name}' application was returned by Admin to JPO queue. Remarks: {$remarks}",
                'type' => 'rejection',
                'is_read' => false,
                'related_id' => $id,
            ]);
        }

        return response()->json(['success' => "Application returned to JPO queue with administrative remarks."]);
    })->name('employers.reject');

    Route::get('/employers/{id}/certificate', [ApprovalsController::class, 'employerCertificate'])->name('employers.certificate');
    Route::post('/employers/{id}/update-credentials', [ApprovalsController::class, 'updateEmployerCredentials'])->name('employers.update-credentials');

    Route::post('/employers/{id}/impersonate', function ($id) {
        $employer = DB::table('employers')->where('employer_id', $id)->first();
        if (!$employer || !$employer->user_id) {
            return redirect()->back()->with('error', 'Employer user account not found.');
        }

        session(['admin_impersonator_id' => Auth::id()]);
        Auth::loginUsingId($employer->user_id);

        return redirect()->route('employer.dashboard')->with('success', "Logged in as {$employer->company_name}. You have full operational control over this employer account.");
    })->name('employers.impersonate');

    // Job Postings Management (Create direct, Deactivate/Close)
    Route::get('/job-postings', [JobPostingController::class, 'index'])->name('job-postings');
    Route::get('/job-postings-index', [JobPostingController::class, 'index'])->name('job-postings.index');
    Route::get('/job-postings/create', [JobPostingController::class, 'create'])->name('job-postings.create');
    Route::post('/job-postings', [JobPostingController::class, 'store'])->name('job-postings.store');
    Route::get('/job-postings/export', [JobPostingController::class, 'export'])->name('job-postings.export');
    Route::post('/job-postings/bulk-action', [JobPostingController::class, 'bulkAction'])->name('job-postings.bulk-action');
    Route::get('/job-postings/{id}', [JobPostingController::class, 'show'])->name('job-postings.show');
    Route::get('/job-postings/{id}/edit', [JobPostingController::class, 'edit'])->name('job-postings.edit');
    Route::put('/job-postings/{id}', [JobPostingController::class, 'update'])->name('job-postings.update');
    Route::delete('/job-postings/{id}', [JobPostingController::class, 'destroy'])->name('job-postings.destroy');
    Route::post('/job-postings/{id}/approve', [JobPostingController::class, 'approve'])->name('job-postings.approve');
    Route::post('/job-postings/{id}/reject', [JobPostingController::class, 'reject'])->name('job-postings.reject');
    Route::post('/job-postings/{id}/close', [JobPostingController::class, 'close'])->name('job-postings.close');

    // Aliases for job-postings-list named routes
    Route::get('/job-postings-list', [JobPostingController::class, 'index'])->name('job-postings-list.index');
    Route::get('/job-postings-list/create', [JobPostingController::class, 'create'])->name('job-postings-list.create');
    Route::post('/job-postings-list', [JobPostingController::class, 'store'])->name('job-postings-list.store');
    Route::get('/job-postings-list/export', [JobPostingController::class, 'export'])->name('job-postings-list.export');
    Route::post('/job-postings-list/bulk-action', [JobPostingController::class, 'bulkAction'])->name('job-postings-list.bulk-action');
    Route::get('/job-postings-list/{id}', [JobPostingController::class, 'show'])->name('job-postings-list.show');
    Route::get('/job-postings-list/{id}/edit', [JobPostingController::class, 'edit'])->name('job-postings-list.edit');
    Route::put('/job-postings-list/{id}', [JobPostingController::class, 'update'])->name('job-postings-list.update');
    Route::delete('/job-postings-list/{id}', [JobPostingController::class, 'destroy'])->name('job-postings-list.destroy');
    Route::post('/job-postings-list/{id}/approve', [JobPostingController::class, 'approve'])->name('job-postings-list.approve');
    Route::post('/job-postings-list/{id}/reject', [JobPostingController::class, 'reject'])->name('job-postings-list.reject');
    Route::post('/job-postings-list/{id}/close', [JobPostingController::class, 'close'])->name('job-postings-list.close');

    // Reports
    Route::get('/reports', [ReportsController::class, 'index'])->name('reports');
    Route::get('/reports/print', [ReportsController::class, 'printable'])->name('reports.print');

    // Barangay Distribution (City-Wide Macro-Level Visualization, Heatmaps & Resource Deployment)
    Route::get('/barangay-distribution', [BarangayDistributionController::class, 'index'])->name('barangay-distribution');
    Route::get('/barangay-distribution/export', [BarangayDistributionController::class, 'export'])->name('barangay-distribution.export');

    // Labor Market Insights & Analytics (Redirected to Dashboard)
    Route::get('/analytics', fn() => redirect()->route('admin.dashboard'))->name('analytics.index');
    Route::get('/market-insights', fn() => redirect()->route('admin.dashboard'))->name('market-insights');

    // Admin Profile & Security Credentials
    Route::get('/profile', [DashboardController::class, 'profile'])->name('profile');
    Route::post('/profile/update', [DashboardController::class, 'updateProfile'])->name('profile.update');
    Route::post('/profile/reset-password', [DashboardController::class, 'resetPassword'])->name('profile.reset-password');
    Route::post('/password/reset', [DashboardController::class, 'resetPassword'])->name('password.reset');

    // Admin Notification Center
    Route::get('/notifications', [DashboardController::class, 'notifications'])->name('notifications');
    Route::post('/notifications/{id}/read', [DashboardController::class, 'markNotificationRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [DashboardController::class, 'markAllNotificationsRead'])->name('notifications.read_all');
});

/*
|--------------------------------------------------------------------------
| Test Routes (Remove in production)
|--------------------------------------------------------------------------
*/

Route::get('/test-db', function () {
    $users = DB::table('users')->get();
    return response()->json($users);
});

Route::get('/test-login', function () {
    if (Auth::check()) {
        $user = Auth::user();
        return [
            'authenticated' => true,
            'user_id' => $user->user_id,
            'email' => $user->email,
            'role' => $user->role,
            'status' => $user->status,
            'is_approved' => $user->is_approved,
        ];
    }
    return ['authenticated' => false];
});

/*
|--------------------------------------------------------------------------
| Admin Impersonation Leave Route
|--------------------------------------------------------------------------
*/
Route::post('/impersonate/leave', function () {
    if (session()->has('admin_impersonator_id')) {
        $adminId = session()->pull('admin_impersonator_id');
        Auth::loginUsingId($adminId);
        return redirect()->route('admin.employers')->with('success', 'Returned to Admin Portal.');
    }
    return redirect('/');
})->name('impersonate.leave')->middleware(['auth']);
