<?php
session_start();
require '../db_connect.php';
require '../vendor/autoload.php';

header('Content-Type: application/json');

function normalize_text($text) {
    $text = preg_replace('/\r\n?/', "\n", (string) $text);
    $text = preg_replace('/[ \t]+/', ' ', $text);
    $text = preg_replace('/\n{3,}/', "\n\n", $text);
    return trim($text);
}

function first_match($pattern, $text, $group = 1) {
    if (preg_match($pattern, $text, $matches)) {
        return trim($matches[$group]);
    }
    return null;
}

function find_existing_columns($conn, $table, $columns) {
    $available = [];
    foreach ($columns as $column) {
        $stmt = $conn->prepare("
            SELECT COLUMN_NAME
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?
        ");
        $stmt->bind_param("ss", $table, $column);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $available[] = $column;
        }
        $stmt->close();
    }
    return $available;
}

function format_skill_label($skill) {
    $uppercase = ['php', 'sql', 'aws', 'css', 'html', 'ui', 'ux', 'api'];
    $skill = trim((string) $skill);
    return in_array(strtolower($skill), $uppercase, true) ? strtoupper($skill) : ucwords($skill);
}

function unique_clean_list($items) {
    $clean = [];
    foreach ((array) $items as $item) {
        $item = trim((string) $item);
        if ($item !== '' && !in_array($item, $clean, true)) {
            $clean[] = $item;
        }
    }
    return $clean;
}

function bullet_sentence($prefix, $value, $suffix = '.') {
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }
    return rtrim($prefix . $value, '. ') . $suffix;
}

function gemini_api_key() {
    if (($envKey = getenv('GEMINI_API_KEY')) !== false && trim($envKey) !== '') {
        return trim($envKey);
    }
    return defined('GEMINI_API_KEY') ? trim((string) GEMINI_API_KEY) : '';
}

function safe_json_text($value) {
    return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function clamp_score($score) {
    return max(0, min(100, (int) round((float) $score)));
}

function build_gemini_resume_prompt($app, $parsed_profile, $resume_text, $found_skills, $missing_skills, $required_skills, $baseline_score) {
    $job_context = [
        'job_title' => $app['job_title'] ?? '',
        'job_description' => $app['job_description'] ?? '',
        'job_requirements' => $app['job_requirements'] ?? '',
        'required_skills' => array_values($required_skills),
        'salary_range' => $app['salary_range'] ?? '',
        'salary_min' => $app['salary_min'] ?? '',
        'salary_max' => $app['salary_max'] ?? '',
        'city' => $app['city'] ?? '',
        'state' => $app['state'] ?? '',
        'location' => $app['location'] ?? '',
        'required_experience_years' => $app['job_experience_years'] ?? '',
        'education_level' => $app['education_level'] ?? ''
    ];

    $candidate_context = [
        'candidate_name' => $app['candidate_name'] ?? '',
        'candidate_email' => $app['candidate_email'] ?? '',
        'candidate_phone' => $app['candidate_phone'] ?? '',
        'current_position' => $app['current_position'] ?? '',
        'expected_salary' => $app['expected_salary'] ?? '',
        'availability_date' => $app['availability_date'] ?? '',
        'parsed_profile' => $parsed_profile,
        'baseline_detected_matches' => array_values($found_skills),
        'baseline_missing_matches' => array_values($missing_skills),
        'baseline_match_score' => $baseline_score
    ];

    return
        "You are an expert recruiter and hiring analyst writing a decision-ready evaluation for HR.\n" .
        "Evaluate the candidate specifically against the provided job posting.\n" .
        "Be concrete, job-specific, and professional. Avoid generic filler. Only state things supported by the job data or resume text.\n" .
        "If a detail is uncertain, say it should be validated instead of inventing facts.\n" .
        "Return valid JSON only.\n\n" .
        "JOB CONTEXT:\n" . safe_json_text($job_context) . "\n\n" .
        "CANDIDATE CONTEXT:\n" . safe_json_text($candidate_context) . "\n\n" .
        "RAW RESUME TEXT:\n" . $resume_text . "\n";
}

function request_gemini_resume_report($prompt) {
    $apiKey = gemini_api_key();
    if ($apiKey === '' || !function_exists('curl_init')) {
        return null;
    }

    $schema = [
        'type' => 'object',
        'properties' => [
            'overall_score' => ['type' => 'integer'],
            'recommendation' => ['type' => 'string'],
            'executive_summary' => ['type' => 'array', 'items' => ['type' => 'string']],
            'candidate_vs_role_alignment' => ['type' => 'array', 'items' => ['type' => 'string']],
            'strategic_hr_insights' => ['type' => 'array', 'items' => ['type' => 'string']],
            'interview_plan' => ['type' => 'array', 'items' => ['type' => 'string']],
            'risk_flags' => ['type' => 'array', 'items' => ['type' => 'string']],
            'top_strengths' => ['type' => 'array', 'items' => ['type' => 'string']],
            'matched_requirements' => ['type' => 'array', 'items' => ['type' => 'string']],
            'missing_requirements' => ['type' => 'array', 'items' => ['type' => 'string']],
            'salary_consideration' => ['type' => 'string'],
            'location_alignment' => ['type' => 'string'],
            'final_conclusion' => ['type' => 'string']
        ],
        'required' => [
            'overall_score',
            'recommendation',
            'executive_summary',
            'candidate_vs_role_alignment',
            'strategic_hr_insights',
            'interview_plan',
            'risk_flags',
            'top_strengths',
            'matched_requirements',
            'missing_requirements',
            'salary_consideration',
            'location_alignment',
            'final_conclusion'
        ]
    ];

    $payload = [
        'contents' => [
            [
                'parts' => [
                    ['text' => $prompt]
                ]
            ]
        ],
        'generationConfig' => [
            'temperature' => 0.3,
            'responseMimeType' => 'application/json',
            'responseJsonSchema' => $schema
        ]
    ];

    $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash:generateContent?key=' . rawurlencode($apiKey));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 45
    ]);

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($response === false || $curlError) {
        return null;
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded) || $httpCode >= 400) {
        return null;
    }

    $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if (!is_string($text) || trim($text) === '') {
        return null;
    }

    $report = json_decode(trim($text), true);
    return is_array($report) ? $report : null;
}

function merge_gemini_resume_report($geminiReport, $fallbackReport, $parsed_profile, $baselineScore) {
    if (!is_array($geminiReport) || empty($geminiReport)) {
        return $fallbackReport;
    }

    $executive = unique_clean_list($geminiReport['executive_summary'] ?? []);
    $alignment = unique_clean_list($geminiReport['candidate_vs_role_alignment'] ?? []);
    $strategic = unique_clean_list($geminiReport['strategic_hr_insights'] ?? []);
    $interviewPlan = unique_clean_list($geminiReport['interview_plan'] ?? []);
    $riskFlags = unique_clean_list($geminiReport['risk_flags'] ?? []);
    $topStrengths = unique_clean_list($geminiReport['top_strengths'] ?? []);
    $matchedRequirements = unique_clean_list($geminiReport['matched_requirements'] ?? []);
    $missingRequirements = unique_clean_list($geminiReport['missing_requirements'] ?? []);
    $profilePoints = unique_clean_list(array_merge(
        $fallbackReport['profile_points'] ?? [],
        !empty($geminiReport['location_alignment']) ? [$geminiReport['location_alignment']] : [],
        !empty($geminiReport['salary_consideration']) ? ['Compensation note: ' . trim((string) $geminiReport['salary_consideration'])] : []
    ));

    return [
        'summary' => trim((string) ($geminiReport['final_conclusion'] ?? $fallbackReport['summary'] ?? '')),
        'fit_label' => trim((string) ($geminiReport['recommendation'] ?? $fallbackReport['fit_label'] ?? '')),
        'recommendation' => trim((string) ($geminiReport['recommendation'] ?? $fallbackReport['recommendation'] ?? '')),
        'overall_score' => clamp_score($geminiReport['overall_score'] ?? $baselineScore),
        'executive_summary' => !empty($executive) ? $executive : ($fallbackReport['executive_summary'] ?? []),
        'highlights' => !empty($alignment) ? $alignment : ($fallbackReport['highlights'] ?? []),
        'strengths' => !empty($matchedRequirements) ? $matchedRequirements : ($fallbackReport['strengths'] ?? []),
        'strength_points' => !empty($topStrengths) ? $topStrengths : ($fallbackReport['strength_points'] ?? []),
        'weaknesses' => !empty($missingRequirements) ? $missingRequirements : ($fallbackReport['weaknesses'] ?? []),
        'concerns' => !empty($riskFlags) ? $riskFlags : ($fallbackReport['concerns'] ?? []),
        'interview_focus' => !empty($interviewPlan) ? $interviewPlan : ($fallbackReport['interview_focus'] ?? []),
        'profile_points' => $profilePoints,
        'matched_requirements' => count(!empty($matchedRequirements) ? $matchedRequirements : ($fallbackReport['strengths'] ?? [])),
        'total_requirements' => $fallbackReport['total_requirements'] ?? count($fallbackReport['role_requirements'] ?? []),
        'role_requirements' => $fallbackReport['role_requirements'] ?? [],
        'strategic_hr_insights' => $strategic,
        'salary_consideration' => trim((string) ($geminiReport['salary_consideration'] ?? '')),
        'location_alignment' => trim((string) ($geminiReport['location_alignment'] ?? '')),
        'final_conclusion' => trim((string) ($geminiReport['final_conclusion'] ?? ''))
    ];
}

function extract_resume_profile($resume_text, $fallback_name = '', $fallback_email = '', $fallback_phone = '', $fallback_position = '', $fallback_experience = 0) {
    $profile = [
        'full_name' => $fallback_name ?: null,
        'email' => $fallback_email ?: null,
        'phone' => $fallback_phone ?: null,
        'current_role' => $fallback_position ?: null,
        'years_experience' => $fallback_experience ? (int) $fallback_experience : null,
        'education' => [],
        'skills' => [],
        'summary' => null
    ];

    $lines = preg_split('/\n+/', $resume_text);
    $lines = array_values(array_filter(array_map('trim', $lines)));
    $top_lines = array_slice($lines, 0, 8);

    foreach ($top_lines as $line) {
        if (
            !$profile['full_name'] &&
            preg_match('/^[a-z][a-z\s\.\'-]{2,60}$/i', $line) &&
            !preg_match('/\b(resume|curriculum|vitae|email|phone|mobile|address|linkedin|skills|experience)\b/i', $line)
        ) {
            $profile['full_name'] = ucwords(strtolower($line));
            break;
        }
    }

    $email = first_match('/([a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,})/i', $resume_text);
    if ($email) {
        $profile['email'] = strtolower($email);
    }

    $phone = first_match('/(\+?\d[\d\s\-\(\)]{7,}\d)/', $resume_text);
    if ($phone) {
        $profile['phone'] = preg_replace('/\s+/', ' ', trim($phone));
    }

    $role = first_match('/(?:current position|current role|position|role)\s*[:\-]\s*([^\n]+)/i', $resume_text);
    if (!$role && isset($lines[1]) && strlen($lines[1]) <= 80 && !preg_match('/@|\+?\d/', $lines[1])) {
        $role = $lines[1];
    }
    if ($role) {
        $profile['current_role'] = trim($role);
    }

    if (!$profile['years_experience']) {
        $years = first_match('/(\d{1,2})\+?\s+years?\s+of\s+experience/i', $resume_text);
        if (!$years) {
            $years = first_match('/experience\s*[:\-]?\s*(\d{1,2})\+?\s+years?/i', $resume_text);
        }
        if ($years) {
            $profile['years_experience'] = (int) $years;
        }
    }

    $education_keywords = ['bachelor', 'master', 'phd', 'diploma', 'degree', 'foundation', 'certification', 'certificate'];
    foreach ($lines as $line) {
        foreach ($education_keywords as $keyword) {
            if (stripos($line, $keyword) !== false) {
                $profile['education'][] = $line;
                break;
            }
        }
        if (count($profile['education']) >= 4) {
            break;
        }
    }
    $profile['education'] = array_values(array_unique($profile['education']));

    $known_skills = [
        'php', 'laravel', 'symfony', 'javascript', 'typescript', 'node.js', 'node', 'react', 'vue', 'angular',
        'html', 'css', 'tailwind', 'bootstrap', 'mysql', 'postgresql', 'sql', 'mongodb', 'python', 'java',
        'c++', 'c#', '.net', 'aws', 'azure', 'docker', 'kubernetes', 'git', 'rest api', 'graphql', 'figma',
        'excel', 'power bi', 'tableau', 'seo', 'content writing', 'recruitment', 'talent acquisition', 'communication',
        'project management', 'agile', 'scrum', 'testing', 'automation', 'linux'
    ];

    foreach ($known_skills as $skill) {
        $escaped = preg_quote($skill, '/');
        if (preg_match("/(?:^|\\W)($escaped)(?:$|\\W)/i", $resume_text)) {
            $profile['skills'][] = format_skill_label($skill);
        }
    }

    if (empty($profile['skills'])) {
        $skill_line = first_match('/(?:skills|technical skills|core competencies)\s*[:\-]\s*([^\n]+)/i', $resume_text);
        if ($skill_line) {
            $parts = preg_split('/[,|\/]/', $skill_line);
            foreach ($parts as $part) {
                $clean = trim($part);
                if ($clean !== '') {
                    $profile['skills'][] = format_skill_label($clean);
                }
            }
        }
    }

    $profile['skills'] = array_values(array_unique($profile['skills']));

    $summary_bits = [];
    if ($profile['current_role']) {
        $summary_bits[] = $profile['current_role'];
    }
    if ($profile['years_experience']) {
        $summary_bits[] = $profile['years_experience'] . '+ years experience';
    }
    if (!empty($profile['skills'])) {
        $summary_bits[] = 'Key skills: ' . implode(', ', array_slice($profile['skills'], 0, 6));
    }
    if (!empty($profile['education'])) {
        $summary_bits[] = 'Education: ' . $profile['education'][0];
    }
    $profile['summary'] = !empty($summary_bits) ? implode('. ', $summary_bits) . '.' : 'Resume parsed successfully, but only limited structured fields were detected.';

    return $profile;
}

function build_resume_insights($app, $parsed_profile, $found_skills, $missing_skills, $required_skills, $score, $candidate_years, $required_years) {
    $job_title = trim((string) ($app['job_title'] ?? 'the role'));
    $current_role = trim((string) ($parsed_profile['current_role'] ?? ''));
    $education = unique_clean_list($parsed_profile['education'] ?? []);
    $skills = unique_clean_list($parsed_profile['skills'] ?? []);
    $found_skills = unique_clean_list($found_skills);
    $missing_skills = unique_clean_list($missing_skills);
    $required_skills = unique_clean_list(array_map('format_skill_label', $required_skills));

    if ($score >= 85) {
        $recommendation = 'Highly recommended for interview shortlist';
        $fit_label = 'Excellent fit';
    } elseif ($score >= 70) {
        $recommendation = 'Strong candidate for the next interview round';
        $fit_label = 'Strong fit';
    } elseif ($score >= 50) {
        $recommendation = 'Promising profile that needs targeted validation';
        $fit_label = 'Moderate fit';
    } else {
        $recommendation = 'Requires careful review before progressing';
        $fit_label = 'Limited fit';
    }

    $executive_summary = [];
    $executive_summary[] = $current_role !== ''
        ? $current_role . ' profile with evidence relevant to the ' . $job_title . ' opening.'
        : 'Candidate profile has measurable overlap with the ' . $job_title . ' opening.';
    $executive_summary[] = 'Matched ' . count($found_skills) . ' of ' . max(count($required_skills), 1) . ' identified job requirements in the submitted resume.';
    if ($candidate_years > 0) {
        $executive_summary[] = 'Resume indicates approximately ' . $candidate_years . ' year' . ($candidate_years === 1 ? '' : 's') . ' of experience.';
    }
    if ($required_years) {
        $executive_summary[] = $candidate_years >= (int) $required_years
            ? 'Experience level appears to meet or exceed the role expectation of ' . (int) $required_years . '+ years.'
            : 'Role appears to expect around ' . (int) $required_years . '+ years, so experience depth should be validated in screening.';
    }

    $highlights = [];
    if (!empty($found_skills)) {
        $highlights[] = 'Demonstrated keywords and tools aligned to the role: ' . implode(', ', array_slice($found_skills, 0, 6)) . '.';
    }
    if ($current_role !== '') {
        $highlights[] = 'Current or most recent role is parsed as ' . $current_role . ', which supports role relevance assessment.';
    }
    if (!empty($education)) {
        $highlights[] = 'Education signal captured: ' . $education[0] . '.';
    }
    if (empty($highlights)) {
        $highlights[] = 'Resume contains enough structured information to support initial screening.';
    }

    $strength_points = [];
    foreach (array_slice($found_skills, 0, 5) as $skill) {
        $strength_points[] = $skill . ' appears explicitly in the resume and aligns with the job requirements.';
    }
    if ($candidate_years > 0) {
        $strength_points[] = 'Experience timeline suggests ' . $candidate_years . ' year' . ($candidate_years === 1 ? '' : 's') . ' of relevant exposure.';
    }
    if (!empty($education)) {
        $strength_points[] = 'Education background adds credibility for the technical responsibilities of the role.';
    }
    $strength_points = unique_clean_list($strength_points);

    $concerns = [];
    foreach (array_slice($missing_skills, 0, 4) as $skill) {
        $concerns[] = $skill . ' was not clearly identified in the resume and should be validated during screening.';
    }
    if (empty($concerns)) {
        $concerns[] = 'No major technical gaps were detected from the current requirement list.';
    }

    $interview_focus = [];
    foreach (array_slice($missing_skills, 0, 3) as $skill) {
        $interview_focus[] = 'Ask for recent hands-on examples involving ' . $skill . '.';
    }
    if ($candidate_years > 0) {
        $interview_focus[] = 'Explore the depth of ownership and complexity handled across the stated ' . $candidate_years . ' year' . ($candidate_years === 1 ? '' : 's') . ' of experience.';
    }
    if ($current_role !== '') {
        $interview_focus[] = 'Clarify how experience from the ' . $current_role . ' role translates into this ' . $job_title . ' position.';
    }
    $interview_focus = array_slice(unique_clean_list($interview_focus), 0, 4);

    $profile_points = unique_clean_list([
        bullet_sentence('Current role: ', $current_role),
        $candidate_years > 0 ? 'Experience parsed from resume: ' . $candidate_years . ' year' . ($candidate_years === 1 ? '' : 's') . '.' : null,
        !empty($skills) ? 'Key parsed skills: ' . implode(', ', array_slice($skills, 0, 8)) . '.' : null,
        !empty($education) ? 'Education: ' . $education[0] . '.' : null
    ]);

    return [
        'summary' => implode(' ', $executive_summary),
        'fit_label' => $fit_label,
        'recommendation' => $recommendation,
        'executive_summary' => $executive_summary,
        'highlights' => $highlights,
        'strengths' => $found_skills,
        'strength_points' => $strength_points,
        'weaknesses' => $missing_skills,
        'concerns' => $concerns,
        'interview_focus' => $interview_focus,
        'profile_points' => $profile_points,
        'matched_requirements' => count($found_skills),
        'total_requirements' => count($required_skills),
        'role_requirements' => $required_skills
    ];
}

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['hr', 'admin'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$company_id = $_SESSION['company_id'];
$data = json_decode(file_get_contents("php://input"), true);
$app_id = isset($data['application_id']) ? (int) $data['application_id'] : 0;

if (!$app_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid application ID.']);
    exit;
}

$query = "
    SELECT a.*,
           j.job_title, j.job_description, j.job_requirements, j.skills,
           j.city, j.state, j.location, j.salary_range, j.salary_min, j.salary_max,
           j.experience_years AS job_experience_years, j.education_level
    FROM applications a
    JOIN job_postings j ON a.job_id = j.id
    WHERE a.id = ? AND j.company_id = ?
";
$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $app_id, $company_id);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();

if (!$app) {
    echo json_encode(['success' => false, 'message' => 'Application not found.']);
    exit;
}

$resume_full_path = '../' . $app['resume_path'];
if (empty($app['resume_path']) || !file_exists($resume_full_path)) {
    echo json_encode(['success' => false, 'message' => 'Resume PDF file is missing or unreadable.']);
    exit;
}

try {
    $parser = new \Smalot\PdfParser\Parser();
    $pdf = $parser->parseFile($resume_full_path);
    $resume_text = normalize_text($pdf->getText());

    if ($resume_text === '') {
        echo json_encode(['success' => false, 'message' => 'Could not extract text from the PDF. It may be a scanned image.']);
        exit;
    }

    $resume_text_lower = strtolower($resume_text);
    $parsed_profile = extract_resume_profile(
        $resume_text,
        $app['candidate_name'] ?? '',
        $app['candidate_email'] ?? '',
        $app['candidate_phone'] ?? '',
        $app['current_position'] ?? '',
        (int) ($app['experience_years'] ?? 0)
    );

    $required_skills = [];
    if (!empty($app['skills'])) {
        $skills_raw = explode(',', $app['skills']);
        foreach ($skills_raw as $skill_value) {
            $cleaned = strtolower(trim($skill_value));
            if ($cleaned !== '') {
                $required_skills[] = $cleaned;
            }
        }
    }

    $requirements_text = strtolower(strip_tags(($app['job_requirements'] ?? '') . ' ' . ($app['job_description'] ?? '')));
    $common_keywords = ['python', 'java', 'react', 'node', 'php', 'javascript', 'typescript', 'sql', 'mysql', 'aws', 'docker', 'kubernetes', 'html', 'css', 'agile', 'scrum', 'backend', 'frontend', 'ui', 'ux', 'analytics', 'vue', 'angular', 'c++', 'c#'];

    foreach ($common_keywords as $keyword) {
        if (strpos($requirements_text, $keyword) !== false && !in_array($keyword, $required_skills, true)) {
            $required_skills[] = $keyword;
        }
    }

    if (empty($required_skills)) {
        $title_words = explode(' ', strtolower($app['job_title']));
        foreach ($title_words as $word) {
            $clean_word = preg_replace('/[^a-z0-9+#\.]/i', '', $word);
            if (strlen($clean_word) > 3) {
                $required_skills[] = $clean_word;
            }
        }
    }

    $required_skills = array_values(array_unique(array_filter($required_skills)));
    $found_skills = [];
    $missing_skills = [];
    $score = 0;

    if (count($required_skills) > 0) {
        $matches = 0;
        foreach ($required_skills as $skill) {
            $escaped = preg_quote($skill, '/');
            if (preg_match("/(?:^|\\W)($escaped)(?:$|\\W)/i", $resume_text_lower)) {
                $found_skills[] = format_skill_label($skill);
                $matches++;
            } else {
                $missing_skills[] = format_skill_label($skill);
            }
        }
        $score = round(($matches / count($required_skills)) * 100);
    } else {
        $score = 50;
    }

    $required_years = first_match('/(\d+)\s*\+?\s*years?/i', (string) ($app['job_requirements'] ?? ''));
    $candidate_years = (int) ($parsed_profile['years_experience'] ?? ($app['experience_years'] ?? 0));
    if ($required_years && $candidate_years >= (int) $required_years) {
        $score += 10;
        $found_skills[] = 'Years of Experience (' . $candidate_years . 'y)';
    }

    $score = max(5, min(95, $score));
    if ($score === 5 && count($found_skills) > 0) {
        $score = 25;
    }

    $insight_payload = build_resume_insights(
        $app,
        $parsed_profile,
        $found_skills,
        $missing_skills,
        $required_skills,
        $score,
        $candidate_years,
        $required_years
    );

    $gemini_prompt = build_gemini_resume_prompt(
        $app,
        $parsed_profile,
        $resume_text,
        $found_skills,
        $missing_skills,
        $required_skills,
        $score
    );
    $gemini_report = request_gemini_resume_report($gemini_prompt);
    $insight_payload = merge_gemini_resume_report($gemini_report, $insight_payload, $parsed_profile, $score);
    if (!empty($insight_payload['overall_score'])) {
        $score = clamp_score($insight_payload['overall_score']);
    }

    $insights_json = json_encode($insight_payload);
    $parsed_profile_json = json_encode($parsed_profile);

    $available_columns = find_existing_columns($conn, 'applications', ['match_score', 'ai_insights', 'parsed_resume_json', 'candidate_email', 'candidate_phone', 'current_position', 'experience_years']);
    $update_parts = [];
    $bind_types = '';
    $bind_values = [];

    if (in_array('match_score', $available_columns, true)) {
        $update_parts[] = 'match_score = ?';
        $bind_types .= 'd';
        $bind_values[] = $score;
    }
    if (in_array('ai_insights', $available_columns, true)) {
        $update_parts[] = 'ai_insights = ?';
        $bind_types .= 's';
        $bind_values[] = $insights_json;
    }
    if (in_array('parsed_resume_json', $available_columns, true)) {
        $update_parts[] = 'parsed_resume_json = ?';
        $bind_types .= 's';
        $bind_values[] = $parsed_profile_json;
    }
    if (in_array('candidate_email', $available_columns, true) && !empty($parsed_profile['email'])) {
        $update_parts[] = "candidate_email = COALESCE(NULLIF(candidate_email, ''), ?)";
        $bind_types .= 's';
        $bind_values[] = $parsed_profile['email'];
    }
    if (in_array('candidate_phone', $available_columns, true) && !empty($parsed_profile['phone'])) {
        $update_parts[] = "candidate_phone = COALESCE(NULLIF(candidate_phone, ''), ?)";
        $bind_types .= 's';
        $bind_values[] = $parsed_profile['phone'];
    }
    if (in_array('current_position', $available_columns, true) && !empty($parsed_profile['current_role'])) {
        $update_parts[] = "current_position = COALESCE(NULLIF(current_position, ''), ?)";
        $bind_types .= 's';
        $bind_values[] = $parsed_profile['current_role'];
    }
    if (in_array('experience_years', $available_columns, true) && !empty($parsed_profile['years_experience'])) {
        $update_parts[] = 'experience_years = CASE WHEN experience_years IS NULL OR experience_years = 0 THEN ? ELSE experience_years END';
        $bind_types .= 'i';
        $bind_values[] = (int) $parsed_profile['years_experience'];
    }

    if (empty($update_parts)) {
        echo json_encode([
            'success' => false,
            'message' => 'No compatible AI-related columns were found in the applications table. Run the migration first.',
            'data' => [
                'score' => $score,
                'insights' => json_decode($insights_json, true),
                'parsed_profile' => $parsed_profile
            ]
        ]);
        exit;
    }

    $sql = 'UPDATE applications SET ' . implode(', ', $update_parts) . ' WHERE id = ?';
    $bind_types .= 'i';
    $bind_values[] = $app_id;
    $upd_stmt = $conn->prepare($sql);
    $upd_stmt->bind_param($bind_types, ...$bind_values);

    if ($upd_stmt->execute()) {
        $migration_needed = !in_array('parsed_resume_json', $available_columns, true);
        echo json_encode([
            'success' => true,
            'message' => $migration_needed ? 'Resume analyzed successfully, but parsed profile was not saved because parsed_resume_json is missing.' : 'Resume analyzed successfully locally.',
            'data' => [
                'score' => $score,
                'insights' => json_decode($insights_json, true),
                'parsed_profile' => $parsed_profile
            ]
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save analysis.']);
    }
} catch (\Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Server Error: ' . $e->getMessage()]);
}
?>
