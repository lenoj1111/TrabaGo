<?php

namespace App\Services;

use App\Models\Jobseeker;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class IdDocumentVerificationService
{
    /**
     * @return array{status: 'verified'|'rejected'|'under_review', rejection_reason: ?string}
     */
    public function verify(Jobseeker $jobseeker, string $absolutePath): array
    {
        $ocrText = $this->extractText($absolutePath);
        if ($ocrText === null) {
            return [
                'status' => 'under_review',
                'rejection_reason' => 'Automatic ID reading was unavailable. Your ID was submitted for manual review.',
            ];
        }

        $registeredName = trim(implode(' ', array_filter([
            $jobseeker->first_name,
            $jobseeker->middle_name,
            $jobseeker->last_name,
        ])));

        if ($registeredName === '') {
            return [
                'status' => 'under_review',
                'rejection_reason' => 'Your profile name is incomplete. Your ID was submitted for manual review.',
            ];
        }

        $normalizedOcr = $this->normalizeText($ocrText);
        foreach (explode(' ', $this->normalizeText($registeredName)) as $namePart) {
            if ($namePart !== '' && !preg_match('/\b' . preg_quote($namePart, '/') . '\b/', $normalizedOcr)) {
                return [
                    'status' => 'rejected',
                    'rejection_reason' => 'The name on this ID does not match your registered profile name.',
                ];
            }
        }

        if (!$jobseeker->birth_date) {
            return [
                'status' => 'under_review',
                'rejection_reason' => 'Your profile date of birth is missing. Your ID was submitted for manual review.',
            ];
        }

        $registeredDob = $jobseeker->birth_date->format('Y-m-d');
        $ocrDob = $this->extractDate($ocrText);

        if ($ocrDob === null) {
            return [
                'status' => 'under_review',
                'rejection_reason' => 'The date of birth could not be read automatically. Your ID was submitted for manual review.',
            ];
        }

        if ($ocrDob !== $registeredDob) {
            return [
                'status' => 'rejected',
                'rejection_reason' => 'The date of birth on this ID does not match your registered profile.',
            ];
        }

        return ['status' => 'verified', 'rejection_reason' => null];
    }

    public function extractText(string $absolutePath): ?string
    {
        if (!is_file($absolutePath)) {
            Log::error('ID OCR failed: image file is missing.');
            return null;
        }

        $image = fopen($absolutePath, 'r');
        if ($image === false) {
            Log::error('ID OCR failed: image file could not be opened.');
            return null;
        }

        try {
            $response = Http::timeout(90)
                ->attach('image', $image, basename($absolutePath))
                ->post(config('services.ocr.url', 'http://127.0.0.1:5000/scan'));

            if (!$response->successful()) {
                Log::error('ID OCR server returned an unsuccessful response.', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return null;
            }

            $lines = $response->json('text');
            if (!is_array($lines)) {
                Log::error('ID OCR server returned an invalid response format.');
                return null;
            }

            $text = trim(implode("\n", array_filter($lines, 'is_string')));
            return $text === '' ? null : $text;
        } catch (\Throwable $exception) {
            Log::error('ID OCR request failed: ' . $exception->getMessage());
            return null;
        } finally {
            fclose($image);
        }
    }

    private function normalizeText(string $text): string
    {
        $normalized = strtoupper($text);
        $normalized = preg_replace('/[^A-Z\s]/', ' ', $normalized) ?? '';
        return trim(preg_replace('/\s+/', ' ', $normalized) ?? '');
    }

    private function extractDate(string $text): ?string
    {
        $upper = strtoupper($text);
        $lines = array_values(preg_split('/\R/u', $upper) ?: [$upper]);

        $birthLabelPattern = '/\b(?:DATE\s+OF\s+B[I1]RTH|B[I1]RTH\s*DATE|B[I1]RTHDAY|D\.?O\.?B\.?|B[I1]RTH|KAPANGANAKAN)\b/';
        $nonBirthLabelPattern = '/\b(?:EXPIR(?:ATION|Y|ES|ED)?|VALID\s*(?:UNTIL|THRU|THROUGH|TO)|VALIDITY|DATE\s+OF\s+ISSUE|ISSUE\s*DATE|ISSUED|DATE\s+ISSUED|RENEW(?:AL)?)\b/';

        // 1. First priority: dates found near a Birth Date label
        $birthCandidates = [];
        foreach ($lines as $index => $line) {
            if (preg_match($birthLabelPattern, $line)) {
                $window = [$line];
                for ($offset = 1; $offset <= 2; $offset++) {
                    $nextLine = $lines[$index + $offset] ?? '';
                    if ($nextLine === '') {
                        continue;
                    }
                    // Stop extending window if next line is purely an expiry/issue label without a birth label
                    if (preg_match($nonBirthLabelPattern, $nextLine) && !preg_match($birthLabelPattern, $nextLine)) {
                        break;
                    }
                    $window[] = $nextLine;
                }

                $context = implode(' ', $window);
                foreach ($this->extractAllDatesFromText($context) as $date) {
                    if ($this->isPlausibleBirthDate($date)) {
                        $birthCandidates[] = $date;
                    }
                }
            }
        }

        if (!empty($birthCandidates)) {
            sort($birthCandidates); // Earliest plausible birth date wins over any adjacent issue/expiry date
            return $birthCandidates[0];
        }

        // 2. Fallback: scan lines that are NOT tagged as expiration/issue dates
        $fallbackCandidates = [];
        foreach ($lines as $index => $line) {
            $prevLine = $lines[$index - 1] ?? '';
            $isNonBirthLine = preg_match($nonBirthLabelPattern, $line)
                || (preg_match($nonBirthLabelPattern, $prevLine) && empty($this->extractAllDatesFromText($prevLine)));

            if ($isNonBirthLine) {
                continue;
            }

            foreach ($this->extractAllDatesFromText($line) as $date) {
                if ($this->isPlausibleBirthDate($date)) {
                    $fallbackCandidates[] = $date;
                }
            }
        }

        if (!empty($fallbackCandidates)) {
            sort($fallbackCandidates);
            return $fallbackCandidates[0];
        }

        // 3. Final fallback: scan entire text but ONLY accept plausible birth dates (never future/expiry dates)
        $allPlausible = array_values(array_filter(
            $this->extractAllDatesFromText($upper),
            fn (string $date) => $this->isPlausibleBirthDate($date)
        ));

        if (!empty($allPlausible)) {
            sort($allPlausible);
            return $allPlausible[0];
        }

        return null;
    }

    /**
     * Check whether a YYYY-MM-DD date is a plausible human birth date for a jobseeker
     * (rejects future expiration dates and dates too recent to be a working-age applicant).
     */
    private function isPlausibleBirthDate(string $ymd): bool
    {
        $timestamp = strtotime($ymd);
        if ($timestamp === false) {
            return false;
        }

        $year = (int) substr($ymd, 0, 4);
        $currentYear = (int) date('Y');

        // Reject future dates, recent issue dates, and implausibly young/old dates
        if ($year > ($currentYear - 14) || $year < ($currentYear - 100)) {
            return false;
        }

        return true;
    }

    /**
     * Extract all valid YYYY-MM-DD dates from a block of uppercase OCR text.
     *
     * @return array<int, string>
     */
    private function extractAllDatesFromText(string $context): array
    {
        $months = [
            'JANUARY' => '01', 'JANUAR' => '01', 'ANUARY' => '01', 'JAN' => '01',
            'FEBRUARY' => '02', 'FEBRUAR' => '02', 'EBRUARY' => '02', 'FEB' => '02',
            'MARCH' => '03', 'MARC' => '03', 'ARCH' => '03', 'MAR' => '03',
            'APRIL' => '04', 'APRI' => '04', 'PRIL' => '04', 'APR' => '04',
            'MAY' => '05',
            'JUNE' => '06', 'JUN' => '06', 'UNE' => '06',
            'JULY' => '07', 'JUL' => '07', 'ULY' => '07',
            'AUGUST' => '08', 'AUGUS' => '08', 'UGUST' => '08', 'AUG' => '08',
            'SEPTEMBER' => '09', 'SEPTEMBE' => '09', 'EPTEMBER' => '09', 'SEP' => '09', 'SEPT' => '09',
            'OCTOBER' => '10', 'OCTOBE' => '10', 'CTOBER' => '10', 'OCT' => '10',
            'NOVEMBER' => '11', 'NOVEMBE' => '11', 'OVEMBER' => '11', 'NOV' => '11',
            'DECEMBER' => '12', 'DECEMBE' => '12', 'ECEMBER' => '12', 'DEC' => '12',
        ];

        $monthNames = array_keys($months);
        usort($monthNames, fn (string $left, string $right) => strlen($right) <=> strlen($left));
        $monthPattern = implode('|', array_map(
            fn (string $month) => preg_quote($month, '/'),
            $monthNames
        ));

        $found = [];

        if (preg_match_all('/\b(' . $monthPattern . ')\.?\s*(\d{1,2})(?:ST|ND|RD|TH)?[,\s]+(\d{4})\b/', $context, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $date = $this->makeDate((int) $match[3], (int) $months[$match[1]], (int) $match[2]);
                if ($date !== null) {
                    $found[] = $date;
                }
            }
        }

        if (preg_match_all('/\b(\d{1,2})(?:ST|ND|RD|TH)?[\s\-]+(' . $monthPattern . ')\.?[\s,\-]+(\d{4})\b/', $context, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $date = $this->makeDate((int) $match[3], (int) $months[$match[2]], (int) $match[1]);
                if ($date !== null) {
                    $found[] = $date;
                }
            }
        }

        if (preg_match_all('/\b(\d{4})[\/.\-]+(\d{1,2})[\/.\-]+(\d{1,2})\b/', $context, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $date = $this->makeDate((int) $match[1], (int) $match[2], (int) $match[3]);
                if ($date !== null) {
                    $found[] = $date;
                }
            }
        }

        if (preg_match_all('/\b(\d{1,2})[\/.\-]+(\d{1,2})[\/.\-]+(\d{4})\b/', $context, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $first = (int) $match[1];
                $second = (int) $match[2];
                [$month, $day] = $first > 12
                    ? [$second, $first]
                    : ($second > 12 ? [$first, $second] : [$first, $second]);

                $date = $this->makeDate((int) $match[3], $month, $day);
                if ($date !== null) {
                    $found[] = $date;
                }
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * Detect which official Philippine Government Valid ID was scanned based on
     * institutional keywords, bilingual headers, and official ID number formats.
     *
     * @return array{code: string, label: string}|null
     */
    public function detectPhilippineIdType(string $text): ?array
    {
        $upper = strtoupper($text);

        $detectors = [
            [
                'code' => 'philsys',
                'label' => 'Philippine National ID (PhilSys / ePhilID)',
                'patterns' => [
                    '/PHILIPPINE\s+IDENTIFICATION/',
                    '/PAMBANSANG\s+PAGKAKAKILANLAN/',
                    '/PHILSYS|EPHILID/',
                    '/\b\d{4}[\-\s]\d{4}[\-\s]\d{4}[\-\s]\d{4}\b/',
                ],
            ],
            [
                'code' => 'passport',
                'label' => 'Philippine Passport (DFA)',
                'patterns' => [
                    '/\bPASAPORTE\b/',
                    '/\bPASSPORT\b/',
                    '/DEPARTMENT\s+OF\s+FOREIGN\s+AFFAIRS/',
                    '/P<PHL[A-Z<]+/',
                ],
            ],
            [
                'code' => 'drivers_license',
                'label' => "LTO Driver's License",
                'patterns' => [
                    '/LAND\s+TRANSPORTATION\s+OFFICE/',
                    '/DRIVER[\'’]?S?\s+LICEN[CS]E/',
                    '/\bDL\s+CODES?\b/',
                    '/\b[A-Z]\d{2}\-\d{2}\-\d{6}\b/',
                ],
            ],
            [
                'code' => 'umid',
                'label' => 'Unified Multi-Purpose ID (UMID)',
                'patterns' => [
                    '/UNIFIED\s+MULTI[\-\s]?PURPOSE/',
                    '/\bCRN[\-\s]?\d{4}[\-\s]?\d{7}[\-\s]?\d\b/',
                    '/\bUMID\b/',
                ],
            ],
            [
                'code' => 'postal',
                'label' => 'Postal ID (PHLPost)',
                'patterns' => [
                    '/POSTAL\s+IDENTITY\s+CARD/',
                    '/PHILIPPINE\s+POSTAL\s+CORPORATION/',
                    '/\bPHLPOST\b/',
                    '/\bPRN\s*[:\-]?\s*[A-Z0-9]{8,}\b/',
                ],
            ],
            [
                'code' => 'philhealth',
                'label' => 'PhilHealth ID',
                'patterns' => [
                    '/\bPHILHEALTH\b/',
                    '/PHILIPPINE\s+HEALTH\s+INSURANCE/',
                    '/\b\d{2}\-\d{9}\-\d\b/',
                ],
            ],
            [
                'code' => 'prc',
                'label' => 'PRC Professional Identification Card',
                'patterns' => [
                    '/PROFESSIONAL\s+REGULATION\s+COMMISSION/',
                    '/\bPRC\b.*\bREGISTRATION\b/',
                ],
            ],
            [
                'code' => 'tin',
                'label' => 'BIR Taxpayer Identification Number (TIN ID)',
                'patterns' => [
                    '/BUREAU\s+OF\s+INTERNAL\s+REVENUE/',
                    '/TAX(?:PAYER)?\s+IDENTIFICATION\s+NUMBER/',
                    '/\bTIN\s*[:\-]?\s*\d{3}[\-\s]\d{3}[\-\s]\d{3}/',
                ],
            ],
            [
                'code' => 'sss',
                'label' => 'Social Security System (SSS ID)',
                'patterns' => [
                    '/SOCIAL\s+SECURITY\s+SYSTEM/',
                    '/\bSS\s*(?:NO|NUMBER)\b/',
                    '/\b\d{2}\-\d{7}\-\d\b/',
                ],
            ],
            [
                'code' => 'pagibig',
                'label' => 'Pag-IBIG Loyalty Card / HDMF ID',
                'patterns' => [
                    '/PAG[\-\s]?IBIG/',
                    '/HOME\s+DEVELOPMENT\s+MUTUAL\s+FUND/',
                    '/\bMID\s*(?:NO|NUMBER)\b/',
                ],
            ],
            [
                'code' => 'voters',
                'label' => "COMELEC Voter's ID / Certification",
                'patterns' => [
                    '/COMMISSION\s+ON\s+ELECTIONS/',
                    '/\bCOMELEC\b/',
                    '/VOTER[\'’]?S?\s+(?:ID|IDENTIFICATION|CERTIFICAT)/',
                ],
            ],
            [
                'code' => 'pwd',
                'label' => 'Persons with Disability (PWD ID)',
                'patterns' => [
                    '/PERSONS?\s+WITH\s+DISABILIT/',
                    '/\bPWD\s+(?:ID|IDENTIFICATION)\b/',
                    '/\bNCDA\b/',
                ],
            ],
            [
                'code' => 'senior_citizen',
                'label' => 'Senior Citizen ID (OSCA)',
                'patterns' => [
                    '/SENIOR\s+CITIZEN/',
                    '/OFFICE\s+FOR\s+SENIOR\s+CITIZENS/',
                    '/\bOSCA\b/',
                ],
            ],
            [
                'code' => 'nbi_clearance',
                'label' => 'NBI Clearance',
                'patterns' => [
                    '/NATIONAL\s+BUREAU\s+OF\s+INVESTIGATION/',
                    '/\bNBI\s+CLEARANCE\b/',
                ],
            ],
            [
                'code' => 'police_clearance',
                'label' => 'National Police Clearance (PNP)',
                'patterns' => [
                    '/NATIONAL\s+POLICE\s+CLEARANCE/',
                    '/PHILIPPINE\s+NATIONAL\s+POLICE/',
                ],
            ],
            [
                'code' => 'barangay_id',
                'label' => 'Barangay Identification Card',
                'patterns' => [
                    '/BARANGAY\s+(?:ID|IDENTIFICATION|CLEARANCE|RESIDENT)/',
                    '/PUNONG\s+BARANGAY/',
                ],
            ],
        ];

        foreach ($detectors as $detector) {
            foreach ($detector['patterns'] as $pattern) {
                if (preg_match($pattern, $upper)) {
                    return [
                        'code' => $detector['code'],
                        'label' => $detector['label'],
                    ];
                }
            }
        }

        // Generic Philippine government document header fallback
        if (preg_match('/REPUBLIC\s+OF\s+THE\s+PHILIPPINES|REPUBLIKA\s+NG\s+PILIPINAS/', $upper)) {
            return [
                'code' => 'ph_government_id',
                'label' => 'Philippine Government-Issued ID',
            ];
        }

        return null;
    }

    /**
     * Run OCR on an uploaded ID image during initial user registration and extract
     * structured profile fields across all supported Philippine Government Valid IDs.
     *
     * @return array{
     *     success: bool,
     *     message: string,
     *     id_type: ?string,
     *     id_label: ?string,
     *     is_recognized_ph_id: bool,
     *     fields: array{first_name: ?string, middle_name: ?string, last_name: ?string, birth_date: ?string, sex: ?string},
     *     raw_text: ?string
     * }
     */
    public function extractRegistrationFields(string $absolutePath): array
    {
        $rawText = $this->extractText($absolutePath);
        if ($rawText === null) {
            return [
                'success' => false,
                'message' => 'OCR service is currently unavailable or could not read text from this image. Please fill in your details manually.',
                'id_type' => null,
                'id_label' => null,
                'is_recognized_ph_id' => false,
                'fields' => [
                    'first_name' => null,
                    'middle_name' => null,
                    'last_name' => null,
                    'birth_date' => null,
                    'sex' => null,
                ],
                'raw_text' => null,
            ];
        }

        $detected = $this->detectPhilippineIdType($rawText);
        $fields = $this->parseRegistrationText($rawText);
        $hasAnyField = !empty(array_filter($fields, fn ($v) => $v !== null && $v !== ''));

        if ($detected !== null) {
            $message = "Detected {$detected['label']}. Please review the auto-filled details before submitting.";
        } elseif ($hasAnyField) {
            $message = 'ID text scanned. Please verify the auto-filled details and ensure you upload a valid Philippine Government ID.';
        } else {
            return [
                'success' => false,
                'message' => 'Could not recognize a valid Philippine ID or readable fields from this photo. Try a clearer, well-lit photo or enter your details manually.',
                'id_type' => null,
                'id_label' => null,
                'is_recognized_ph_id' => false,
                'fields' => $fields,
                'raw_text' => $rawText,
            ];
        }

        return [
            'success' => true,
            'message' => $message,
            'id_type' => $detected['code'] ?? null,
            'id_label' => $detected['label'] ?? null,
            'is_recognized_ph_id' => $detected !== null,
            'fields' => $fields,
            'raw_text' => $rawText,
        ];
    }

    /**
     * Parse structured registration attributes from raw OCR text across all Philippine Valid IDs:
     * PhilSys/ePhilID, LTO Driver's License, Passport (including MRZ), UMID, Postal, PhilHealth,
     * TIN, PRC, SSS, Pag-IBIG, Voter's, PWD, Senior Citizen, NBI/Police Clearance, and Barangay ID.
     *
     * @return array{first_name: ?string, middle_name: ?string, last_name: ?string, birth_date: ?string, sex: ?string}
     */
    public function parseRegistrationText(string $text): array
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/u', $text) ?: []),
            fn ($line) => $line !== ''
        ));

        $firstName = null;
        $middleName = null;
        $lastName = null;
        $sex = null;
        $birthDate = $this->extractDate($text);

        // 1. Philippine Passport Machine Readable Zone (MRZ) parser — highest precision
        $mrz = $this->parsePassportMrz($lines);
        if ($mrz !== null) {
            $lastName = $mrz['last_name'] ?? $lastName;
            $firstName = $mrz['first_name'] ?? $firstName;
            $middleName = $mrz['middle_name'] ?? $middleName;
            $birthDate = $mrz['birth_date'] ?? $birthDate;
            $sex = $mrz['sex'] ?? $sex;
        }

        // 2. Standard labeled & bilingual field extraction (PhilSys, UMID, Passport, Postal, PRC, etc.)
        foreach ($lines as $i => $line) {
            $upper = strtoupper($line);

            // LTO Driver's License combined header: "Last Name, First Name, Middle Name" -> next line has value
            if ($lastName === null && $firstName === null && preg_match('/LAST\s*NAME\s*,?\s*FIRST\s*NAME/i', $line)) {
                $nextValue = $this->nextNonLabelLine($lines, $i);
                if ($nextValue !== null) {
                    $parsedCombined = $this->parseCommaSeparatedName($nextValue);
                    if ($parsedCombined !== null) {
                        $lastName = $parsedCombined['last_name'];
                        $firstName = $parsedCombined['first_name'];
                        $middleName = $parsedCombined['middle_name'];
                    }
                }
                continue;
            }

            // Last Name / Surname / Apelyido (supports bilingual "Apelyido/Last Name" or "Surname / Apelyido")
            if ($lastName === null && preg_match('/\b(LAST\s*NAME|SURNAME|FAMILY\s*NAME|APELYIDO)\b/i', $line) && !preg_match('/MIDDLE|GITNANG|FIRST|GIVEN/i', $line)) {
                $candidate = $this->extractValueAfterLabel($line, '/(?:APELYIDO|LAST\s*NAME|SURNAME|FAMILY\s*NAME)(?:\s*\/\s*(?:APELYIDO|LAST\s*NAME|SURNAME|FAMILY\s*NAME))?\s*[:\-]?\s*(.*)$/i')
                    ?? $this->nextNonLabelLine($lines, $i);
                if ($candidate !== null) {
                    $lastName = $this->formatNameValue($candidate);
                }
            }

            // First Name / Given Name(s) / Mga Pangalan
            if ($firstName === null && preg_match('/\b(FIRST\s*NAME|GIVEN\s*NAMES?|MGA\s*PANGALAN)\b/i', $line) && !preg_match('/LAST\s*NAME|SURNAME/i', $line)) {
                $candidate = $this->extractValueAfterLabel($line, '/(?:MGA\s*PANGALAN|GIVEN\s*NAMES?|FIRST\s*NAME)(?:\s*\/\s*(?:MGA\s*PANGALAN|GIVEN\s*NAMES?|FIRST\s*NAME))?\s*[:\-]?\s*(.*)$/i')
                    ?? $this->nextNonLabelLine($lines, $i);
                if ($candidate !== null) {
                    $firstName = $this->formatNameValue($candidate);
                }
            }

            // Middle Name / Gitnang Apelyido
            if ($middleName === null && preg_match('/\b(MIDDLE\s*NAME|GITNANG\s*APELYIDO)\b/i', $line)) {
                $candidate = $this->extractValueAfterLabel($line, '/(?:GITNANG\s*APELYIDO|MIDDLE\s*NAME)(?:\s*\/\s*(?:GITNANG\s*APELYIDO|MIDDLE\s*NAME))?\s*[:\-]?\s*(.*)$/i')
                    ?? $this->nextNonLabelLine($lines, $i);
                if ($candidate !== null) {
                    $middleName = $this->formatNameValue($candidate);
                }
            }

            // Combined "LASTNAME, FIRSTNAME MIDDLENAME" (Driver's License, PhilHealth, Voter's, SSS)
            if ($lastName === null && $firstName === null && str_contains($upper, ',') && !$this->looksLikeLabel($line)) {
                $parsedCombined = $this->parseCommaSeparatedName($line);
                if ($parsedCombined !== null) {
                    $lastName = $parsedCombined['last_name'];
                    $firstName = $parsedCombined['first_name'];
                    $middleName = $parsedCombined['middle_name'];
                }
            }

            // Single-line "NAME: JUAN SANTOS DELA CRUZ" (TIN, Postal, PWD, Senior Citizen, Barangay ID)
            if ($lastName === null && $firstName === null && preg_match('/^\s*(?:FULL\s*)?NAME\s*[:\-]\s*(.+)$/i', $line, $m)) {
                $rawName = trim($m[1]);
                if ($rawName !== '' && !$this->looksLikeLabel($rawName)) {
                    $commaParsed = $this->parseCommaSeparatedName($rawName);
                    if ($commaParsed !== null) {
                        $lastName = $commaParsed['last_name'];
                        $firstName = $commaParsed['first_name'];
                        $middleName = $commaParsed['middle_name'];
                    } else {
                        $parts = preg_split('/\s+/', $this->formatNameValue($rawName)) ?: [];
                        if (count($parts) >= 3) {
                            $lastName = array_pop($parts);
                            $middleName = array_pop($parts);
                            $firstName = implode(' ', $parts);
                        } elseif (count($parts) === 2) {
                            $firstName = $parts[0];
                            $lastName = $parts[1];
                        }
                    }
                }
            }

            // Sex / Gender (supports "FEMALE", "MALE", "SEX: M", "KASARIAN/SEX" + next line "M"/"F", "MAY 15, 1998 - MALE")
            if ($sex === null) {
                if (preg_match('/\bFEMALE\b/i', $upper) || preg_match('/\b(?:SEX|KASARIAN|GENDER)\s*(?:\/\s*(?:SEX|KASARIAN))?\s*[:\-]?\s*F\b/i', $upper)) {
                    $sex = 'Female';
                } elseif (preg_match('/\bMALE\b/i', $upper) || preg_match('/\b(?:SEX|KASARIAN|GENDER)\s*(?:\/\s*(?:SEX|KASARIAN))?\s*[:\-]?\s*M\b/i', $upper)) {
                    $sex = 'Male';
                } elseif (preg_match('/\b(?:SEX|KASARIAN|GENDER)\b/i', $upper)) {
                    $nextSex = strtoupper(trim($lines[$i + 1] ?? ''));
                    if ($nextSex === 'F' || $nextSex === 'FEMALE') {
                        $sex = 'Female';
                    } elseif ($nextSex === 'M' || $nextSex === 'MALE') {
                        $sex = 'Male';
                    }
                }
            }
        }

        return [
            'first_name' => $firstName ?: null,
            'middle_name' => $middleName ?: null,
            'last_name' => $lastName ?: null,
            'birth_date' => $birthDate ?: null,
            'sex' => $sex ?: null,
        ];
    }

    /**
     * Parse 2-line TD3 Machine Readable Zone (MRZ) from Philippine Passports (P<PHL...).
     *
     * @param array<int, string> $lines
     * @return array{first_name: ?string, middle_name: ?string, last_name: ?string, birth_date: ?string, sex: ?string}|null
     */
    private function parsePassportMrz(array $lines): ?array
    {
        $line1Idx = null;
        foreach ($lines as $i => $line) {
            $compact = strtoupper(str_replace(' ', '', $line));
            if (preg_match('/^P<[A-Z]{3}[A-Z<]+$/', $compact) && str_contains($compact, '<<')) {
                $line1Idx = $i;
                break;
            }
        }

        if ($line1Idx === null) {
            return null;
        }

        $mrz1 = strtoupper(str_replace(' ', '', $lines[$line1Idx]));
        $namePart = substr($mrz1, 5); // strip "P<PHL"
        $sections = explode('<<', $namePart, 2);
        $rawLast = str_replace('<', ' ', $sections[0] ?? '');
        $rawGiven = str_replace('<', ' ', $sections[1] ?? '');

        $lastName = $this->formatNameValue($rawLast) ?: null;
        $firstName = $this->formatNameValue($rawGiven) ?: null;
        $middleName = null;
        $birthDate = null;
        $sex = null;

        // Parse MRZ Line 2 for DOB (YYMMDD) and Sex (M/F)
        $mrz2 = isset($lines[$line1Idx + 1]) ? strtoupper(str_replace(' ', '', $lines[$line1Idx + 1])) : '';
        if ($mrz2 !== '' && preg_match('/PHL(\d{6})\d([MF<])/', $mrz2, $m)) {
            $yy = (int) substr($m[1], 0, 2);
            $mm = (int) substr($m[1], 2, 2);
            $dd = (int) substr($m[1], 4, 2);
            $currentTwoDigit = (int) date('y');
            $year = $yy > $currentTwoDigit ? (1900 + $yy) : (2000 + $yy);
            $candidateDate = $this->makeDate($year, $mm, $dd);
            if ($candidateDate !== null && $this->isPlausibleBirthDate($candidateDate)) {
                $birthDate = $candidateDate;
            }
            if ($m[2] === 'M') {
                $sex = 'Male';
            } elseif ($m[2] === 'F') {
                $sex = 'Female';
            }
        }

        return [
            'first_name' => $firstName,
            'middle_name' => $middleName,
            'last_name' => $lastName,
            'birth_date' => $birthDate,
            'sex' => $sex,
        ];
    }

    /**
     * Parse a "LASTNAME, FIRSTNAME MIDDLENAME" line (used on Driver's License, PhilHealth, SSS, etc.).
     *
     * @return array{first_name: string, middle_name: ?string, last_name: string}|null
     */
    private function parseCommaSeparatedName(string $line): ?array
    {
        $upper = strtoupper(trim($line));
        // Ignore address lines containing city/province/barangay keywords
        if (preg_match('/\b(CEBU|MANILA|PHILIPPINES|CITY|PROVINCE|BARANGAY|BRGY|STREET|ST\.|AVE|ROAD|SUBD|DISTRICT)\b/', $upper)) {
            return null;
        }

        if (!preg_match('/^([A-Z][A-Z\-\s]{1,30}),\s*([A-Z][A-Z\-\.\s]{1,45})$/', $upper, $m)) {
            return null;
        }

        $lastName = $this->formatNameValue($m[1]);
        $givenParts = preg_split('/\s+/', trim($m[2])) ?: [];
        $middleName = null;
        $firstName = '';

        if (count($givenParts) >= 2) {
            $middleName = $this->formatNameValue((string) array_pop($givenParts));
            $firstName = $this->formatNameValue(implode(' ', $givenParts));
        } elseif (count($givenParts) === 1) {
            $firstName = $this->formatNameValue($givenParts[0]);
        }

        if ($firstName === '' || $lastName === '') {
            return null;
        }

        return [
            'first_name' => $firstName,
            'middle_name' => $middleName ?: null,
            'last_name' => $lastName,
        ];
    }

    private function extractValueAfterLabel(string $line, string $pattern): ?string
    {
        if (preg_match($pattern, $line, $m)) {
            $val = trim($m[1], " \t:/-");
            if ($val !== '' && !$this->looksLikeLabel($val) && !preg_match('/^\d+$/', $val)) {
                return $val;
            }
        }
        return null;
    }

    /**
     * @param array<int, string> $lines
     */
    private function nextNonLabelLine(array $lines, int $index): ?string
    {
        for ($offset = 1; $offset <= 2; $offset++) {
            $candidate = trim($lines[$index + $offset] ?? '');
            if ($candidate === '') {
                continue;
            }
            if (!$this->looksLikeLabel($candidate) && !preg_match('/^\d[\d\-\/\s]+$/', $candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    private function looksLikeLabel(string $value): bool
    {
        return (bool) preg_match(
            '/\b(LAST\s*NAME|FIRST\s*NAME|MIDDLE\s*NAME|GIVEN\s*NAMES?|SURNAME|FAMILY\s*NAME|APELYIDO|MGA\s*PANGALAN|GITNANG|DATE\s*OF\s*BIRTH|BIRTH\s*DATE|KAPANGANAKAN|EXPIRATION|VALID\s*UNTIL|ADDRESS|TIRAHAN|SEX|KASARIAN|NATIONALITY|CITIZENSHIP|REPUBLIC|REPUBLIKA|PHILIPPINES|PILIPINAS|IDENTIFICATION|DEPARTMENT|TRANSPORTATION|AUTHORITY|SIGNATURE)\b/i',
            $value
        );
    }

    private function formatNameValue(string $value): string
    {
        $clean = trim(preg_replace('/[^A-Za-z\s\-\'\.]/', '', $value) ?? $value);
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;
        return mb_convert_case(mb_strtolower($clean), MB_CASE_TITLE, 'UTF-8');
    }

    private function makeDate(int $year, int $month, int $day): ?string
    {
        if ($year < 1900 || $year > 2100 || !checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
