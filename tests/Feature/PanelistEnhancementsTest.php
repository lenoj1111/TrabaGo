<?php

namespace Tests\Feature;

use App\Models\Employer;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobPreference;
use App\Models\Jobseeker;
use App\Models\JobseekerDetail;
use App\Models\SocialStatus;
use App\Models\User;
use App\Services\IdDocumentVerificationService;
use App\Services\SecurityUploadService;
use App\Services\SkillMatchingService;
use App\Services\SubmissionScreeningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PanelistEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    private function createAccreditedEmployer(): array
    {
        $user = User::create([
            'email' => 'emp@example.com',
            'password' => Hash::make('Password123!'),
            'role' => 'employer',
            'status' => 'active',
            'is_approved' => true,
            'is_contact_verified' => true,
            'email_verified_at' => now(),
            'account_status' => 'verified',
        ]);

        $employer = Employer::create([
            'user_id' => $user->user_id,
            'company_name' => 'Cebu Tech Corp',
            'company_address' => 'IT Park, Cebu City',
            'is_accredited' => true,
        ]);

        return [$user, $employer];
    }

    public function test_ocr_parses_registration_fields_from_government_id_text(): void
    {
        $service = new IdDocumentVerificationService();
        $ocrText = "REPUBLIC OF THE PHILIPPINES\nLAST NAME: DELA CRUZ\nGIVEN NAMES: JUAN MIGUEL\nMIDDLE NAME: SANTOS\nDATE OF BIRTH: MAY 15, 1998\nSEX: MALE";

        $fields = $service->parseRegistrationText($ocrText);

        $this->assertSame('Juan Miguel', $fields['first_name']);
        $this->assertSame('Santos', $fields['middle_name']);
        $this->assertSame('Dela Cruz', $fields['last_name']);
        $this->assertSame('1998-05-15', $fields['birth_date']);
        $this->assertSame('Male', $fields['sex']);
    }

    public function test_position_based_matching_prioritizes_preferred_position_over_listed_skills(): void
    {
        $matching = new SkillMatchingService();

        $user = User::create([
            'email' => 'js@example.com',
            'password' => Hash::make('Password123!'),
            'role' => 'jobseeker',
            'status' => 'active',
            'is_approved' => true,
            'account_status' => 'verified',
        ]);

        $jobseeker = Jobseeker::create([
            'user_id' => $user->user_id,
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'email' => 'js@example.com',
            'birth_date' => '2000-01-01',
            'sex' => 'Female',
            'civil_status' => 'Single',
            'citizenship' => 'Filipino',
            'mobile_number' => '9123456789',
            'employment_status' => 'Unemployed',
        ]);

        JobPreference::create([
            'jobseeker_id' => $jobseeker->jobseeker_id,
            'occupation1' => 'Registered Nurse',
            'occupation2' => 'Clinic Assistant',
        ]);

        [, $employer] = $this->createAccreditedEmployer();

        $nurseJob = JobPosting::create([
            'employer_id' => $employer->employer_id,
            'title' => 'Registered Nurse',
            'description' => 'Hospital ward care and patient monitoring.',
            'skills' => 'Patient Care, Triage',
            'vacancy_count' => 2,
            'status' => 'approved',
        ]);

        $welderJob = JobPosting::create([
            'employer_id' => $employer->employer_id,
            'title' => 'Industrial Welder',
            'description' => 'Steel fabrication and MIG welding.',
            'skills' => 'Team Work, Communication',
            'vacancy_count' => 3,
            'status' => 'approved',
        ]);

        // Even with zero listed skills, jobseeker matches Registered Nurse at 100% by preferred position
        $ranked = $matching->rankJobsForJobseeker([$welderJob, $nurseJob], $jobseeker->fresh(['preferences', 'skills']));

        $this->assertSame($nurseJob->job_id, $ranked[0]['job_id']);
        $this->assertSame(100, $ranked[0]['match']['percentage']);
        $this->assertSame('preferred_position', $ranked[0]['match']['matchBasis']);
        $this->assertSame(0, $ranked[1]['match']['percentage']);
    }

    public function test_registration_succeeds_without_21st_century_skills_and_encrypts_stored_data(): void
    {
        $response = $this->post(route('jobseeker.register.post'), [
            'email' => 'optional.skills@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'role' => 'jobseeker',
            'first_name' => 'Carlo',
            'last_name' => 'Mendoza',
            'birth_date' => '1999-06-12',
            'sex' => 'Male',
            'civil_status' => 'Single',
            'citizenship' => 'Filipino',
            'mobile_number' => '9171234567',
            'employment_status' => 'Unemployed',
            'occupation1' => 'Web Developer',
            'address' => ['barangay' => 'Lahug', 'city' => 'Cebu City'],
            'education' => ['level' => 'College Graduate'],
            'is_4ps' => 1,
            'household_id' => '4PS-SECRET-9988',
            'portfolio_url' => 'https://carlo-portfolio.example.com',
        ]);

        $response->assertRedirect(route('jobseeker.register.success'));

        $jobseeker = Jobseeker::where('email', 'optional.skills@example.com')->firstOrFail();
        $this->assertSame('passed', $jobseeker->ai_screening_status);

        // Verify AES-256 encryption at raw DB level while Eloquent transparently decrypts
        $rawDetail = DB::table('jobseeker_details')->where('jobseeker_id', $jobseeker->jobseeker_id)->first();
        $this->assertStringNotContainsString('Lahug', (string) $rawDetail->address);
        $this->assertSame('Lahug', $jobseeker->details->address['barangay']);

        $rawSocial = DB::table('social_status')->where('jobseeker_id', $jobseeker->jobseeker_id)->first();
        $this->assertNotSame('4PS-SECRET-9988', $rawSocial->household_id);
        $this->assertSame('4PS-SECRET-9988', $jobseeker->socialStatus->household_id);

        // Skills are optional in missing requirements check
        $missing = $jobseeker->getMissingRequirements();
        $this->assertArrayNotHasKey('skills', $missing);
    }

    public function test_employer_bulk_csv_upload_generates_multiple_postings_and_enforces_https_links(): void
    {
        [$employerUser, $employer] = $this->createAccreditedEmployer();

        $csvContent = implode("\n", [
            'title,job_type,location,salary_range,vacancy_count,valid_until,description,qualifications,skills,benefits,application_link',
            '"Accounting Clerk",Full-time,"Cebu Business Park","PHP 20,000",2,' . now()->addMonth()->toDateString() . ',"Manage invoices, ledgers, and monthly tax filings.","BS Accountancy","Bookkeeping, Excel","HMO","https://cebutech.example.com/apply/1"',
            '"IT Support Specialist",Full-time,"IT Park, Cebu City","PHP 24,000",3,' . now()->addMonth()->toDateString() . ',"Troubleshoot workstations, networks, and employee software issues.","BSIT Graduate","Networking, Hardware","HMO","https://cebutech.example.com/apply/2"',
            '"Insecure Link Job",Full-time,"Cebu City","PHP 18,000",1,' . now()->addMonth()->toDateString() . ',"This row has a plain HTTP link that should be rejected.","High School","Sales","None","http://insecure-site.example.com"',
        ]);

        $csvFile = UploadedFile::fake()->createWithContent('jobs.csv', $csvContent);

        $response = $this->actingAs($employerUser)->post(route('employer.job-postings.bulk_csv'), [
            'csv_file' => $csvFile,
        ]);

        $response->assertRedirect(route('employer.job-postings'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('job_postings', [
            'employer_id' => $employer->employer_id,
            'title' => 'Accounting Clerk',
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('job_postings', [
            'employer_id' => $employer->employer_id,
            'title' => 'IT Support Specialist',
            'status' => 'pending',
        ]);
        // Row with insecure http:// link must NOT be imported
        $this->assertDatabaseMissing('job_postings', [
            'title' => 'Insecure Link Job',
        ]);
    }

    public function test_employer_sees_preferred_positions_and_hired_applicants_table(): void
    {
        [$employerUser, $employer] = $this->createAccreditedEmployer();

        $jsUser = User::create([
            'email' => 'hired.js@example.com',
            'password' => Hash::make('Password123!'),
            'role' => 'jobseeker',
            'status' => 'active',
            'is_approved' => true,
            'account_status' => 'verified',
        ]);

        $jobseeker = Jobseeker::create([
            'user_id' => $jsUser->user_id,
            'first_name' => 'Maria',
            'last_name' => 'Clara',
            'email' => 'hired.js@example.com',
            'birth_date' => '1998-03-10',
            'sex' => 'Female',
            'civil_status' => 'Single',
            'citizenship' => 'Filipino',
            'mobile_number' => '9181112222',
            'employment_status' => 'Employed',
        ]);

        JobPreference::create([
            'jobseeker_id' => $jobseeker->jobseeker_id,
            'occupation1' => 'Front Desk Receptionist',
            'occupation2' => 'Administrative Assistant',
        ]);

        $job = JobPosting::create([
            'employer_id' => $employer->employer_id,
            'title' => 'Front Desk Receptionist',
            'description' => 'Greet guests and manage front office operations.',
            'vacancy_count' => 1,
            'status' => 'approved',
        ]);

        JobApplication::create([
            'job_id' => $job->job_id,
            'jobseeker_id' => $jobseeker->jobseeker_id,
            'status' => 'hired',
            'offer_salary' => 22000,
            'hired_date' => now()->toDateString(),
        ]);

        $response = $this->actingAs($employerUser)->get(route('employer.referred-jobseekers'));

        $response->assertOk();
        $response->assertSee('Hired Applicants');
        $response->assertSee('Maria Clara');
        $response->assertSee('Front Desk Receptionist');
        $response->assertSee('Administrative Assistant');
        $response->assertSee('Active Hired');
    }

    public function test_security_blocks_exe_uploads_strips_pdf_javascript_and_sanitizes_xss(): void
    {
        $security = new SecurityUploadService();

        // 1. Block .exe file (and renamed .exe disguised as .pdf via MZ binary header)
        $exeFile = UploadedFile::fake()->createWithContent('malware.exe', "MZ\x90\x00\x03\x00");
        $exeResult = $security->inspectAndSanitize($exeFile);
        $this->assertFalse($exeResult['safe']);

        $disguisedExe = UploadedFile::fake()->createWithContent('resume.pdf', "MZ\x90\x00fake-pe-header");
        $disguisedResult = $security->inspectAndSanitize($disguisedExe);
        $this->assertFalse($disguisedResult['safe']);

        // 2. Strip/disable embedded JavaScript inside uploaded PDF files
        $maliciousPdf = UploadedFile::fake()->createWithContent(
            'doc.pdf',
            "%PDF-1.4\n1 0 obj << /Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert('xss')) >> >> endobj\n%%EOF"
        );
        $pdfResult = $security->inspectAndSanitize($maliciousPdf);
        $this->assertTrue($pdfResult['safe']);
        $this->assertTrue($pdfResult['pdf_sanitized']);
        $this->assertFalse($security->pdfContainsJavaScript($maliciousPdf->getRealPath()));

        // 3. Global middleware blocks .exe uploads on live HTTP routes
        [$employerUser] = $this->createAccreditedEmployer();
        $uploadResp = $this->actingAs($employerUser)->post(route('employer.job-postings.bulk_csv'), [
            'csv_file' => UploadedFile::fake()->createWithContent('bad.exe', "MZ\x90\x00"),
        ]);
        $uploadResp->assertSessionHasErrors('csv_file');

        // 4. AI Screening rejects fraudulent/script job postings
        $screening = new SubmissionScreeningService();
        $badPost = $screening->screenJobPosting([
            'title' => 'Easy Money',
            'description' => '<script>alert(1)</script> Send GCash first to pay registration fee!',
        ]);
        $this->assertFalse($badPost['passed']);
        $this->assertSame('rejected', $badPost['status']);
    }

    public function test_soft_delete_retention_policy_archives_unhired_jobseekers_after_1_to_2_years(): void
    {
        $oldUnhiredUser = User::create([
            'email' => 'old.unhired@example.com',
            'password' => Hash::make('Password123!'),
            'role' => 'jobseeker',
            'status' => 'active',
            'is_approved' => true,
            'created_at' => now()->subMonths(18),
        ]);
        $oldUnhiredJs = Jobseeker::create([
            'user_id' => $oldUnhiredUser->user_id,
            'first_name' => 'Old',
            'last_name' => 'Unhired',
            'email' => 'old.unhired@example.com',
            'birth_date' => '1995-01-01',
            'sex' => 'Male',
            'civil_status' => 'Single',
            'citizenship' => 'Filipino',
            'mobile_number' => '9111111111',
            'employment_status' => 'Unemployed',
            'created_at' => now()->subMonths(18),
        ]);

        $recentUnhiredUser = User::create([
            'email' => 'recent.unhired@example.com',
            'password' => Hash::make('Password123!'),
            'role' => 'jobseeker',
            'status' => 'active',
            'is_approved' => true,
            'created_at' => now()->subMonths(3),
        ]);
        $recentUnhiredJs = Jobseeker::create([
            'user_id' => $recentUnhiredUser->user_id,
            'first_name' => 'Recent',
            'last_name' => 'Applicant',
            'email' => 'recent.unhired@example.com',
            'birth_date' => '2001-01-01',
            'sex' => 'Female',
            'civil_status' => 'Single',
            'citizenship' => 'Filipino',
            'mobile_number' => '9222222222',
            'employment_status' => 'Unemployed',
            'created_at' => now()->subMonths(3),
        ]);

        Artisan::call('jobseekers:prune-unhired', ['--years' => 1]);

        $this->assertSoftDeleted('jobseekers', ['jobseeker_id' => $oldUnhiredJs->jobseeker_id]);
        $this->assertSoftDeleted('users', ['user_id' => $oldUnhiredUser->user_id]);
        $this->assertNotSoftDeleted('jobseekers', ['jobseeker_id' => $recentUnhiredJs->jobseeker_id]);
    }
}
