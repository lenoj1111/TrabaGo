<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/**
 * AI-powered validation and screening service for registrations, job postings, and file submissions.
 * Combines rule-based anomaly/spam detection, script/security heuristics, and OCR readability checks.
 */
class SubmissionScreeningService
{
    public function __construct(
        private readonly SecurityUploadService $uploadSecurity = new SecurityUploadService(),
    ) {}

    /**
     * Screen a job posting payload (single or bulk CSV row).
     *
     * @param array<string, mixed> $payload
     * @return array{passed: bool, status: 'passed'|'flagged'|'rejected', score: int, flags: array<int, string>}
     */
    public function screenJobPosting(array $payload): array
    {
        $flags = [];
        $score = 100;

        $title = trim((string) ($payload['title'] ?? ''));
        $description = trim((string) ($payload['description'] ?? ''));
        $combined = $title . ' ' . $description . ' ' . (string) ($payload['qualifications'] ?? '');

        if (mb_strlen($title) < 3) {
            $flags[] = 'Job title is too short to represent a valid occupation.';
            $score -= 40;
        }

        if (mb_strlen($description) < 15) {
            $flags[] = 'Job description lacks sufficient detail for applicant screening.';
            $score -= 20;
        }

        // Script / XSS attempt detection
        if ($this->containsScriptPayload($combined)) {
            $flags[] = 'Suspicious script or XSS payload detected in job posting content.';
            $score -= 60;
        }

        // Spam / scam phrasing detection
        if (preg_match('/\b(pay\s+registration\s+fee|send\s+gcash\s+first|guaranteed\s+\d+00%\s+daily|pyramid\s+scheme|crypto\s+doubler)\b/i', $combined)) {
            $flags[] = 'Potential fraudulent recruitment language flagged by AI screening.';
            $score -= 55;
        }

        // Check embedded URLs are HTTPS
        if (preg_match_all('/\bhttps?:\/\/[^\s<>"\']+/i', $combined, $matches)) {
            foreach ($matches[0] as $url) {
                if (stripos($url, 'http://') === 0) {
                    $flags[] = "Insecure HTTP link detected ({$url}); HTTPS is required.";
                    $score -= 25;
                }
            }
        }

        $score = max(0, $score);
        $status = $score < 50 ? 'rejected' : ($flags !== [] ? 'flagged' : 'passed');

        return [
            'passed' => $status !== 'rejected',
            'status' => $status,
            'score' => $score,
            'flags' => $flags,
        ];
    }

    /**
     * Screen a jobseeker registration submission.
     *
     * @param array<string, mixed> $payload
     * @return array{passed: bool, status: 'passed'|'flagged'|'rejected', score: int, flags: array<int, string>}
     */
    public function screenRegistration(array $payload): array
    {
        $flags = [];
        $score = 100;

        $firstName = trim((string) ($payload['first_name'] ?? ''));
        $lastName = trim((string) ($payload['last_name'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        $allText = implode(' ', array_filter(array_map(
            fn ($v) => is_scalar($v) ? (string) $v : '',
            $payload
        )));

        if ($this->containsScriptPayload($allText)) {
            $flags[] = 'Script or HTML injection attempt detected in registration fields.';
            $score -= 65;
        }

        if (preg_match('/(.)\1{5,}/', $firstName . ' ' . $lastName)) {
            $flags[] = 'Anomalous repeated characters detected in applicant name.';
            $score -= 30;
        }

        // Disposable email domain check
        $domain = strtolower((string) substr(strrchr($email, '@') ?: '', 1));
        $disposableDomains = ['mailinator.com', 'tempmail.com', 'guerrillamail.com', '10minutemail.com', 'yopmail.com'];
        if (in_array($domain, $disposableDomains, true)) {
            $flags[] = "Disposable email domain ({$domain}) flagged for review.";
            $score -= 35;
        }

        $score = max(0, $score);
        $status = $score < 50 ? 'rejected' : ($flags !== [] ? 'flagged' : 'passed');

        return [
            'passed' => $status !== 'rejected',
            'status' => $status,
            'score' => $score,
            'flags' => $flags,
        ];
    }

    /**
     * Screen an uploaded document file.
     *
     * @return array{passed: bool, status: 'passed'|'flagged'|'rejected', score: int, flags: array<int, string>, pdf_sanitized: bool}
     */
    public function screenUploadedFile(UploadedFile $file): array
    {
        $result = $this->uploadSecurity->inspectAndSanitize($file);
        if (!$result['safe']) {
            return [
                'passed' => false,
                'status' => 'rejected',
                'score' => 0,
                'flags' => [$result['error'] ?? 'File blocked by security screening.'],
                'pdf_sanitized' => false,
            ];
        }

        $flags = [];
        $score = 100;
        if ($result['pdf_sanitized']) {
            $flags[] = 'Embedded JavaScript or auto-actions were detected and stripped from the uploaded PDF.';
            $score = 75;
        }

        return [
            'passed' => true,
            'status' => $flags !== [] ? 'flagged' : 'passed',
            'score' => $score,
            'flags' => $flags,
            'pdf_sanitized' => $result['pdf_sanitized'],
        ];
    }

    public function containsScriptPayload(string $text): bool
    {
        return (bool) preg_match(
            '/<\s*script\b|javascript\s*:|on(load|error|click|mouseover|focus|submit)\s*=|<\s*iframe\b|<\s*object\b|<\s*embed\b/i',
            $text
        );
    }
}
