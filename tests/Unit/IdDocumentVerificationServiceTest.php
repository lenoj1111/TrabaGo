<?php

namespace Tests\Unit;

use App\Models\Jobseeker;
use App\Services\IdDocumentVerificationService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IdDocumentVerificationServiceTest extends TestCase
{
    public function test_matching_name_and_birth_date_verifies_id(): void
    {
        Http::fake([
            'http://127.0.0.1:5000/scan' => Http::response([
                'text' => ['JUAN DELA CRUZ', 'DATE OF BIRTH 12/25/1990'],
            ]),
        ]);

        $result = $this->verifyId();

        $this->assertSame('verified', $result['status']);
        $this->assertNull($result['rejection_reason']);
    }

    public function test_unreadable_id_is_sent_for_manual_review(): void
    {
        Http::fake([
            'http://127.0.0.1:5000/scan' => Http::response(['text' => []]),
        ]);

        $result = $this->verifyId();

        $this->assertSame('under_review', $result['status']);
        $this->assertNotNull($result['rejection_reason']);
    }

    public function test_day_month_year_birth_date_is_detected_across_ocr_lines(): void
    {
        Http::fake([
            'http://127.0.0.1:5000/scan' => Http::response([
                'text' => ['JUAN DELA CRUZ', 'DATE OF BIRTH', '25 DECEMBER 1990'],
            ]),
        ]);

        $result = $this->verifyId();

        $this->assertSame('verified', $result['status']);
    }

    public function test_day_first_numeric_birth_date_is_detected(): void
    {
        Http::fake([
            'http://127.0.0.1:5000/scan' => Http::response([
                'text' => ['JUAN DELA CRUZ', 'DOB 25/12/1990'],
            ]),
        ]);

        $result = $this->verifyId();

        $this->assertSame('verified', $result['status']);
    }

    public function test_profile_name_mismatch_rejects_id(): void
    {
        Http::fake([
            'http://127.0.0.1:5000/scan' => Http::response([
                'text' => ['MARIA SANTOS', 'DATE OF BIRTH 12/25/1990'],
            ]),
        ]);

        $result = $this->verifyId();

        $this->assertSame('rejected', $result['status']);
        $this->assertStringContainsString('name', strtolower($result['rejection_reason']));
    }

    public function test_ocr_ignores_expiration_and_issue_dates_and_extracts_birth_date(): void
    {
        $service = new IdDocumentVerificationService();

        // Case 1: Expiration Date appears BEFORE Birthdate (e.g. Driver's License / Postal ID)
        $text1 = "REPUBLIC OF THE PHILIPPINES\nEXPIRATION DATE: 2031/08/20\nDATE OF ISSUE: 2024/08/20\nDELA CRUZ, JUAN SANTOS\nBIRTHDATE: 2001/05/15\nSEX: M";
        $parsed1 = $service->parseRegistrationText($text1);
        $this->assertSame('2001-05-15', $parsed1['birth_date']);

        // Case 2: 2-column OCR where Expiration Date and Date of Birth appear on the same line
        $text2 = "DATE OF BIRTH   EXPIRATION DATE\n2029-10-20   1999-03-14";
        $parsed2 = $service->parseRegistrationText($text2);
        $this->assertSame('1999-03-14', $parsed2['birth_date']);

        // Case 3: Only an Expiration Date is readable -> must return null instead of filling expiry into birth_date
        $text3 = "VALID UNTIL: 2030-12-31\nJUAN DELA CRUZ";
        $parsed3 = $service->parseRegistrationText($text3);
        $this->assertNull($parsed3['birth_date']);
    }

    public function test_ocr_recognizes_and_parses_all_major_philippine_valid_ids(): void
    {
        $service = new IdDocumentVerificationService();

        // 1. PhilSys National ID (Bilingual Tagalog/English)
        $philsys = "REPUBLIKA NG PILIPINAS\nPAMBANSANG PAGKAKAKILANLAN\nPhilippine Identification Card\n1234-5678-9012-3456\nApelyido/Last Name\nESPEJON\nMga Pangalan/Given Names\nJIMMY JR\nGitnang Apelyido/Middle Name\nREYES\nPetsa ng Kapanganakan/Date of Birth\nNOVEMBER 21, 2004\nKasarian/Sex\nM";
        $this->assertSame('philsys', $service->detectPhilippineIdType($philsys)['code']);
        $p1 = $service->parseRegistrationText($philsys);
        $this->assertSame('Jimmy Jr', $p1['first_name']);
        $this->assertSame('Reyes', $p1['middle_name']);
        $this->assertSame('Espejon', $p1['last_name']);
        $this->assertSame('2004-11-21', $p1['birth_date']);
        $this->assertSame('Male', $p1['sex']);

        // 2. LTO Driver's License
        $lto = "REPUBLIC OF THE PHILIPPINES\nDEPARTMENT OF TRANSPORTATION\nLAND TRANSPORTATION OFFICE\nDRIVER'S LICENSE\nLast Name, First Name, Middle Name\nSANTOS, MARIA CLARA\nSex\nF\nDate of Birth\n1997/04/12\nExpiration Date\n2032/04/12\nLicense No. G01-21-012345";
        $this->assertSame('drivers_license', $service->detectPhilippineIdType($lto)['code']);
        $p2 = $service->parseRegistrationText($lto);
        $this->assertSame('Maria', $p2['first_name']);
        $this->assertSame('Clara', $p2['middle_name']);
        $this->assertSame('Santos', $p2['last_name']);
        $this->assertSame('1997-04-12', $p2['birth_date']);
        $this->assertSame('Female', $p2['sex']);

        // 3. Philippine Passport (MRZ Parsing)
        $passport = "PASAPORTE PASSPORT\nDEPARTMENT OF FOREIGN AFFAIRS\nP<PHLDELA<CRUZ<<JUAN<MIGUEL<<<<<<<<<<<<<<<<\nP1234567A8PHL9508194M3208191<<<<<<<<<<<<<<04";
        $this->assertSame('passport', $service->detectPhilippineIdType($passport)['code']);
        $p3 = $service->parseRegistrationText($passport);
        $this->assertSame('Juan Miguel', $p3['first_name']);
        $this->assertSame('Dela Cruz', $p3['last_name']);
        $this->assertSame('1995-08-19', $p3['birth_date']);
        $this->assertSame('Male', $p3['sex']);

        // 4. UMID
        $umid = "REPUBLIC OF THE PHILIPPINES\nUNIFIED MULTI-PURPOSE ID\nCRN-0111-2345678-9\nSURNAME\nMADRID\nGIVEN NAME\nHENRY JAMES\nMIDDLE NAME\nBAUTISTA\nSEX\nM\nDATE OF BIRTH\n2004/09/29";
        $this->assertSame('umid', $service->detectPhilippineIdType($umid)['code']);
        $p4 = $service->parseRegistrationText($umid);
        $this->assertSame('Henry James', $p4['first_name']);
        $this->assertSame('Bautista', $p4['middle_name']);
        $this->assertSame('Madrid', $p4['last_name']);
        $this->assertSame('2004-09-29', $p4['birth_date']);
        $this->assertSame('Male', $p4['sex']);

        // 5. PhilHealth ID
        $philhealth = "PHILIPPINE HEALTH INSURANCE CORPORATION\nPHILHEALTH\n12-345678901-2\nDIAZ, ARTZEL SANTOS\nNOVEMBER 17, 2004 - MALE\nCEBU CITY, CEBU";
        $this->assertSame('philhealth', $service->detectPhilippineIdType($philhealth)['code']);
        $p5 = $service->parseRegistrationText($philhealth);
        $this->assertSame('Artzel', $p5['first_name']);
        $this->assertSame('Santos', $p5['middle_name']);
        $this->assertSame('Diaz', $p5['last_name']);
        $this->assertSame('2004-11-17', $p5['birth_date']);
        $this->assertSame('Male', $p5['sex']);

        // 6. All other official Philippine IDs are accurately detected
        $this->assertSame('postal', $service->detectPhilippineIdType("PHILIPPINE POSTAL CORPORATION\nPOSTAL IDENTITY CARD")['code']);
        $this->assertSame('prc', $service->detectPhilippineIdType("PROFESSIONAL REGULATION COMMISSION\nREGISTRATION NO 0123456")['code']);
        $this->assertSame('tin', $service->detectPhilippineIdType("BUREAU OF INTERNAL REVENUE\nTIN: 123-456-789-000")['code']);
        $this->assertSame('sss', $service->detectPhilippineIdType("SOCIAL SECURITY SYSTEM\n06-1234567-8")['code']);
        $this->assertSame('pagibig', $service->detectPhilippineIdType("HOME DEVELOPMENT MUTUAL FUND\nPAG-IBIG LOYALTY CARD")['code']);
        $this->assertSame('voters', $service->detectPhilippineIdType("COMMISSION ON ELECTIONS\nVOTER'S ID")['code']);
        $this->assertSame('pwd', $service->detectPhilippineIdType("PERSONS WITH DISABILITY IDENTIFICATION CARD\nNCDA")['code']);
        $this->assertSame('senior_citizen', $service->detectPhilippineIdType("OFFICE FOR SENIOR CITIZENS AFFAIRS\nOSCA ID")['code']);
        $this->assertSame('nbi_clearance', $service->detectPhilippineIdType("NATIONAL BUREAU OF INVESTIGATION\nNBI CLEARANCE")['code']);
        $this->assertSame('police_clearance', $service->detectPhilippineIdType("PHILIPPINE NATIONAL POLICE\nNATIONAL POLICE CLEARANCE")['code']);
        $this->assertSame('barangay_id', $service->detectPhilippineIdType("BARANGAY IDENTIFICATION CARD\nPUNONG BARANGAY")['code']);

        // 7. Non-ID text returns null
        $this->assertNull($service->detectPhilippineIdType("Hello world coffee shop receipt total 150 pesos"));
    }

    private function verifyId(): array
    {
        $imagePath = tempnam(sys_get_temp_dir(), 'trabago-id-');
        $this->assertNotFalse($imagePath);
        file_put_contents($imagePath, 'test image');

        try {
            $jobseeker = new Jobseeker();
            $jobseeker->first_name = 'Juan';
            $jobseeker->middle_name = 'Dela';
            $jobseeker->last_name = 'Cruz';
            $jobseeker->birth_date = '1990-12-25';

            return (new IdDocumentVerificationService())->verify($jobseeker, $imagePath);
        } finally {
            if (is_file($imagePath)) {
                unlink($imagePath);
            }
        }
    }
}
