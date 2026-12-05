<?php

namespace App\Services;

use App\Models\JobPosting;
use App\Models\Jobseeker;
use App\Models\TrainingProgram;

class SkillMatchingService
{
    /**
     * Normalize a skill string for comparison (lowercase, trimmed).
     */
    public function normalizeSkill(string $skill): string
    {
        $normalized = mb_strtolower(trim($skill));
        $normalized = str_replace('highschool', 'high school', $normalized);
        $normalized = preg_replace('/[^\p{L}\p{N}+#]+/u', ' ', $normalized);

        return trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);
    }

    private function skillsMatch(string $first, string $second): bool
    {
        $normalizedFirst = $this->normalizeSkill($first);
        $normalizedSecond = $this->normalizeSkill($second);

        if ($normalizedFirst === '' || $normalizedSecond === '') {
            return false;
        }

        if ($normalizedFirst === $normalizedSecond) {
            return true;
        }

        return str_contains(" {$normalizedFirst} ", " {$normalizedSecond} ")
            || str_contains(" {$normalizedSecond} ", " {$normalizedFirst} ");
    }

    /**
     * Extract skills array from a JobPosting model.
     * Checks qualifications lines, requirements, or common keywords.
     */
    public function getJobSkills(JobPosting $job, ?array $userSkills = null): array
    {
        $skills = [];

        foreach ([$job->skills, $job->qualifications] as $skillText) {
            if (empty($skillText)) {
                continue;
            }

            $lines = preg_split('/[\r\n,;]+/', (string) $skillText);
            foreach ($lines ?: [] as $line) {
                $cleaned = trim(preg_replace('/^[\s\-\*\•\d\.\)]+/', '', $line));
                if ($cleaned !== '' && mb_strlen($cleaned) >= 2) {
                    $skills[] = $cleaned;
                }
            }
        }

        $uniqueSkills = [];
        $seenSkills = [];
        foreach ($skills as $skill) {
            $normalized = $this->normalizeSkill($skill);
            if ($normalized !== '' && !isset($seenSkills[$normalized])) {
                $seenSkills[$normalized] = true;
                $uniqueSkills[] = $skill;
            }
        }

        // When no requirements were entered, use jobseeker skills mentioned in the posting text.
        if (empty($uniqueSkills) && !empty($userSkills)) {
            $jobText = trim(($job->title ?? '') . ' ' . ($job->description ?? ''));
            foreach ($userSkills as $userSkill) {
                if (is_string($userSkill) && $this->skillsMatch($jobText, $userSkill)) {
                    $uniqueSkills[] = $userSkill;
                }
            }
        }

        // Fall back to title words only when no requirements or contextual skill matches exist.
        $skills = $uniqueSkills;
        if (empty($skills) && !empty($job->title)) {
            $titleWords = explode(' ', $job->title);
            $skills = array_filter($titleWords, fn($w) => strlen($w) > 3);
        }

        return array_values(array_unique($skills));
    }

    /**
     * Extract skills array from a Jobseeker model.
     */
    public function getJobseekerSkills(?Jobseeker $jobseeker): array
    {
        if (!$jobseeker) {
            return [];
        }

        // 1. From jobseeker_skills relation
        $skills = $jobseeker->skills ? $jobseeker->skills->pluck('skill_name')->toArray() : [];

        // 2. From jobseeker details json if any (ONLY from verified course_title or actual skill items, NOT file names like .pdf, .docx, etc.)
        if ($jobseeker->details && !empty($jobseeker->details->training_certificates)) {
            $certs = is_array($jobseeker->details->training_certificates) 
                ? $jobseeker->details->training_certificates 
                : json_decode($jobseeker->details->training_certificates, true);
            if (is_array($certs)) {
                foreach ($certs as $cert) {
                    if (is_string($cert)) {
                        // Skip if it is a raw file path or filename
                        if (!preg_match('/\.(pdf|docx?|jpe?g|png|txt|csv)$/i', $cert)) {
                            $skills[] = $cert;
                        }
                    } elseif (is_array($cert)) {
                        if (!empty($cert['course_title'])) {
                            $skills[] = $cert['course_title'];
                        } elseif (!empty($cert['skill_name'])) {
                            $skills[] = $cert['skill_name'];
                        } elseif (!empty($cert['name'])) {
                            $name = $cert['name'];
                            // Do NOT add file names (e.g. resume.pdf, offer sheet.pdf) as skills
                            if (!preg_match('/\.(pdf|docx?|jpe?g|png|txt|csv)$/i', $name) && !in_array(strtolower($name), ['resume', 'valid_id', 'pwd_id', 'document'])) {
                                $skills[] = $name;
                            }
                        }
                    }
                }
            }
        }

        if ($jobseeker->details && !empty($jobseeker->details->education)) {
            $education = is_array($jobseeker->details->education)
                ? $jobseeker->details->education
                : json_decode($jobseeker->details->education, true);
            $educationLevel = is_array($education)
                ? trim((string) ($education['level'] ?? $education['educational_level'] ?? ''))
                : '';

            if ($educationLevel !== '') {
                $normalizedEducationLevel = $this->normalizeSkill($educationLevel);
                $skills[] = $normalizedEducationLevel === 'senior high school'
                    ? 'Senior High School Graduate'
                    : $educationLevel;
            }
        }

        // Clean and sanitize skills
        $cleanedSkills = [];
        foreach ($skills as $skill) {
            $s = trim((string)$skill);
            if (empty($s) || $s === '[object Object]' || $s === 'object Object') {
                continue;
            }
            if (preg_match('/\.(pdf|docx?|jpe?g|png|txt|csv)$/i', $s)) {
                continue;
            }
            $cleanedSkills[] = $s;
        }

        return array_values(array_unique($cleanedSkills));
    }

    /**
     * Calculate Cosine Similarity between user's skills and a job's required skills.
     *
     * @param array $userSkills
     * @param array $jobSkills
     * @return array
     */
    public function calculateMatch(array $userSkills, array $jobSkills): array
    {
        if (empty($jobSkills)) {
            return [
                'score' => 100,
                'percentage' => 100,
                'tier' => 'Excellent Match',
                'badgeClass' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'dotColor' => 'bg-emerald-500',
                'textClass' => 'text-emerald-700',
                'matchedSkills' => $userSkills,
                'missingSkills' => [],
                'matchedCount' => count($userSkills),
                'totalRequired' => 0,
            ];
        }

        if (empty($userSkills)) {
            return [
                'score' => 0,
                'percentage' => 0,
                'tier' => 'Low Match',
                'badgeClass' => 'bg-rose-50 text-rose-700 border-rose-200',
                'dotColor' => 'bg-rose-500',
                'textClass' => 'text-rose-700',
                'matchedSkills' => [],
                'missingSkills' => $jobSkills,
                'matchedCount' => 0,
                'totalRequired' => count($jobSkills),
            ];
        }

        $normalizedUser = array_values(array_unique(array_filter(
            array_map([$this, 'normalizeSkill'], $userSkills),
            fn ($skill) => $skill !== ''
        )));
        $normalizedJob = array_values(array_unique(array_filter(
            array_map([$this, 'normalizeSkill'], $jobSkills),
            fn ($skill) => $skill !== ''
        )));

        $matchedSkills = [];
        $missingSkills = [];

        foreach ($jobSkills as $origJobSkill) {
            $matched = false;
            foreach ($userSkills as $origUserSkill) {
                if ($this->skillsMatch($origJobSkill, (string) $origUserSkill)) {
                    $matched = true;
                    break;
                }
            }

            if ($matched) {
                $matchedSkills[] = $origJobSkill;
            } else {
                $missingSkills[] = $origJobSkill;
            }
        }

        $magnitude = sqrt(count($normalizedUser) * count($normalizedJob));
        $similarity = $magnitude > 0 ? count($matchedSkills) / $magnitude : 0;
        $percentage = (int) round(min(1, $similarity) * 100);

        if ($percentage >= 90) {
            $tier = 'Excellent Match';
        } elseif ($percentage >= 70) {
            $tier = 'High Match';
        } elseif ($percentage >= 50) {
            $tier = 'Moderate Match';
        } else {
            $tier = 'Low Match';
        }

        if ($percentage >= 75) {
            $badgeClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
            $dotColor = 'bg-emerald-500';
            $textClass = 'text-emerald-700';
        } elseif ($percentage >= 50) {
            $badgeClass = 'bg-amber-50 text-amber-700 border-amber-200';
            $dotColor = 'bg-amber-500';
            $textClass = 'text-amber-700';
        } elseif ($percentage >= 25) {
            $badgeClass = 'bg-orange-50 text-orange-700 border-orange-200';
            $dotColor = 'bg-orange-500';
            $textClass = 'text-orange-700';
        } else {
            $badgeClass = 'bg-rose-50 text-rose-700 border-rose-200';
            $dotColor = 'bg-rose-500';
            $textClass = 'text-rose-700';
        }

        return [
            'score' => $percentage,
            'percentage' => $percentage,
            'tier' => $tier,
            'badgeClass' => $badgeClass,
            'dotColor' => $dotColor,
            'textClass' => $textClass,
            'matchedSkills' => array_values(array_unique($matchedSkills)),
            'missingSkills' => array_values(array_unique($missingSkills)),
            'matchedCount' => count($matchedSkills),
            'totalRequired' => count($jobSkills),
        ];
    }

    /**
     * Extract preferred/primary job positions (occupation1, occupation2, occupation3) for a jobseeker.
     *
     * @return array<int, string>
     */
    public function getJobseekerPreferredPositions(?Jobseeker $jobseeker): array
    {
        if (!$jobseeker) {
            return [];
        }

        $prefs = $jobseeker->relationLoaded('preferences')
            ? $jobseeker->getRelation('preferences')
            : $jobseeker->preferences;

        if (!$prefs) {
            return [];
        }

        $positions = [];
        foreach ([$prefs->occupation1, $prefs->occupation2, $prefs->occupation3] as $occ) {
            $trimmed = trim((string) $occ);
            if ($trimmed !== '') {
                $positions[] = $trimmed;
            }
        }

        return array_values(array_unique($positions));
    }

    /**
     * Tokenize an occupation/position string into normalized meaningful words.
     *
     * @return array<int, string>
     */
    private function tokenizePosition(string $text): array
    {
        $stopWords = [
            'and', 'for', 'the', 'with', 'in', 'of', 'to', 'a', 'an', 'or', 'at', 'by', 'on',
            'urgent', 'hiring', 'needed', 'wanted', 'position', 'job', 'role', 'cebu', 'city',
        ];
        $normalized = $this->normalizeSkill($text);
        if ($normalized === '') {
            return [];
        }

        $tokens = array_filter(
            explode(' ', $normalized),
            fn ($t) => mb_strlen($t) >= 2 && !in_array($t, $stopWords, true)
        );

        return array_values(array_unique($tokens));
    }

    /**
     * Calculate Cosine Similarity occupation/position match between a jobseeker's preferred/primary
     * positions and a job posting's title/occupation (rather than listed skills).
     *
     * @param array<int, string> $preferredPositions Ordered with primary position first
     */
    public function calculatePositionMatch(array $preferredPositions, JobPosting $job): array
    {
        $cleanPositions = array_values(array_filter(array_map('trim', $preferredPositions), fn ($p) => $p !== ''));
        $jobTitle = trim((string) ($job->title ?? ''));
        $jobTokens = $this->tokenizePosition($jobTitle);

        if (empty($cleanPositions) || empty($jobTokens)) {
            return [
                'score' => 0,
                'percentage' => 0,
                'tier' => 'Low Match',
                'badgeClass' => 'bg-rose-50 text-rose-700 border-rose-200',
                'dotColor' => 'bg-rose-500',
                'textClass' => 'text-rose-700',
                'matchedSkills' => [],
                'missingSkills' => $jobTitle !== '' ? [$jobTitle] : [],
                'matchedPositions' => [],
                'matchedCount' => 0,
                'totalRequired' => $jobTitle !== '' ? 1 : 0,
                'matchBasis' => 'preferred_position',
            ];
        }

        $bestScore = 0.0;
        $matchedPositions = [];
        $jobContextTokens = $this->tokenizePosition($jobTitle . ' ' . mb_substr((string) ($job->description ?? ''), 0, 240));

        foreach ($cleanPositions as $index => $position) {
            // Primary position (occupation1) receives full weight (1.0); secondary/tertiary slightly weighted
            $priorityWeight = match ($index) {
                0 => 1.0,
                1 => 0.92,
                default => 0.85,
            };

            $normPos = $this->normalizeSkill($position);
            $normTitle = $this->normalizeSkill($jobTitle);

            // Exact or direct phrase match on job title
            if ($normPos !== '' && ($normPos === $normTitle || str_contains(" {$normTitle} ", " {$normPos} ") || str_contains(" {$normPos} ", " {$normTitle} "))) {
                $score = 1.0 * $priorityWeight;
                $matchedPositions[] = $position;
                $bestScore = max($bestScore, $score);
                continue;
            }

            $posTokens = $this->tokenizePosition($position);
            if (empty($posTokens)) {
                continue;
            }

            // Cosine similarity between position token vector and job title token vector
            $titleIntersection = array_values(array_intersect($posTokens, $jobTokens));
            $titleCosine = count($titleIntersection) > 0
                ? count($titleIntersection) / sqrt(count($posTokens) * count($jobTokens))
                : 0.0;

            // Secondary contextual check against title + opening description if title had partial/no overlap
            $contextIntersection = array_values(array_intersect($posTokens, $jobContextTokens));
            $contextCosine = count($contextIntersection) > 0
                ? (count($contextIntersection) / sqrt(count($posTokens) * max(count($jobTokens), count($posTokens)))) * 0.65
                : 0.0;

            $candidateScore = max($titleCosine, $contextCosine) * $priorityWeight;
            if ($candidateScore > 0) {
                $matchedPositions[] = $position;
                $bestScore = max($bestScore, $candidateScore);
            }
        }

        $percentage = (int) round(min(1.0, $bestScore) * 100);

        if ($percentage >= 90) {
            $tier = 'Excellent Match';
        } elseif ($percentage >= 70) {
            $tier = 'High Match';
        } elseif ($percentage >= 50) {
            $tier = 'Moderate Match';
        } else {
            $tier = 'Low Match';
        }

        if ($percentage >= 75) {
            $badgeClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
            $dotColor = 'bg-emerald-500';
            $textClass = 'text-emerald-700';
        } elseif ($percentage >= 50) {
            $badgeClass = 'bg-amber-50 text-amber-700 border-amber-200';
            $dotColor = 'bg-amber-500';
            $textClass = 'text-amber-700';
        } elseif ($percentage >= 25) {
            $badgeClass = 'bg-orange-50 text-orange-700 border-orange-200';
            $dotColor = 'bg-orange-500';
            $textClass = 'text-orange-700';
        } else {
            $badgeClass = 'bg-rose-50 text-rose-700 border-rose-200';
            $dotColor = 'bg-rose-500';
            $textClass = 'text-rose-700';
        }

        $matchedPositions = array_values(array_unique($matchedPositions));

        return [
            'score' => $percentage,
            'percentage' => $percentage,
            'tier' => $tier,
            'badgeClass' => $badgeClass,
            'dotColor' => $dotColor,
            'textClass' => $textClass,
            'matchedSkills' => $matchedPositions,
            'missingSkills' => empty($matchedPositions) && $jobTitle !== '' ? [$jobTitle] : [],
            'matchedPositions' => $matchedPositions,
            'matchedCount' => count($matchedPositions),
            'totalRequired' => 1,
            'matchBasis' => 'preferred_position',
        ];
    }

    /**
     * Match a single job posting for a jobseeker, prioritizing preferred/primary positions
     * over listed skills whenever preferred positions are configured.
     */
    public function matchJobForJobseeker(JobPosting $job, ?Jobseeker $jobseeker): array
    {
        $preferredPositions = $this->getJobseekerPreferredPositions($jobseeker);
        if (!empty($preferredPositions)) {
            return $this->calculatePositionMatch($preferredPositions, $job);
        }

        $userSkills = $this->getJobseekerSkills($jobseeker);
        $jobSkills = $this->getJobSkills($job, $userSkills);

        return array_merge(
            $this->calculateMatch($userSkills, $jobSkills),
            ['matchBasis' => 'skills']
        );
    }

    /**
     * Rank a collection of jobs by Cosine Similarity match for a jobseeker.
     * Prioritizes preferred/primary position (occupation matching) over listed skills.
     */
    public function rankJobsForJobseeker(iterable $jobs, ?Jobseeker $jobseeker): array
    {
        $preferredPositions = $this->getJobseekerPreferredPositions($jobseeker);
        $userSkills = $this->getJobseekerSkills($jobseeker);
        $usePositionMatching = !empty($preferredPositions);
        $ranked = [];

        foreach ($jobs as $job) {
            $jobSkills = $this->getJobSkills($job, $userSkills);
            $matchResult = $usePositionMatching
                ? $this->calculatePositionMatch($preferredPositions, $job)
                : array_merge($this->calculateMatch($userSkills, $jobSkills), ['matchBasis' => 'skills']);

            $ranked[] = [
                'job' => $job,
                'job_id' => $job->job_id,
                'match' => $matchResult,
                'skills' => $jobSkills,
                'preferred_positions' => $preferredPositions,
            ];
        }

        // Sort descending by percentage score
        usort($ranked, function ($a, $b) {
            if ($a['match']['percentage'] === $b['match']['percentage']) {
                return $b['job']->job_id <=> $a['job']->job_id;
            }
            return $b['match']['percentage'] <=> $a['match']['percentage'];
        });

        return $ranked;
    }
}
