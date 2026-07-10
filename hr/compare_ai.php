<?php
session_start();
require '../db_connect.php';

header('Content-Type: application/json');

// Protect route - only HR users
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

$company_id = (int)$_SESSION['company_id'];

// Get parameters
$data = json_decode(file_get_contents('php://input'), true);
$id1 = isset($data['id1']) ? (int)$data['id1'] : 0;
$id2 = isset($data['id2']) ? (int)$data['id2'] : 0;

if (!$id1 || !$id2) {
    echo json_encode(['success' => false, 'message' => 'Both candidate IDs are required']);
    exit;
}

// Fetch Candidate 1
$stmt1 = $conn->prepare("
    SELECT a.*, j.job_title, j.job_description, j.job_requirements
    FROM applications a
    JOIN job_postings j ON a.job_id = j.id
    WHERE a.id = ? AND j.company_id = ?
");
$stmt1->bind_param("ii", $id1, $company_id);
$stmt1->execute();
$cand1 = $stmt1->get_result()->fetch_assoc();
$stmt1->close();

// Fetch Candidate 2
$stmt2 = $conn->prepare("
    SELECT a.*, j.job_title, j.job_description, j.job_requirements
    FROM applications a
    JOIN job_postings j ON a.job_id = j.id
    WHERE a.id = ? AND j.company_id = ?
");
$stmt2->bind_param("ii", $id2, $company_id);
$stmt2->execute();
$cand2 = $stmt2->get_result()->fetch_assoc();
$stmt2->close();

if (!$cand1 || !$cand2) {
    echo json_encode(['success' => false, 'message' => 'One or both candidates could not be found or do not belong to your company']);
    exit;
}

// Build summaries of candidates
function format_candidate_summary($cand) {
    $parsed = json_decode($cand['parsed_resume_json'] ?? '{}', true);
    $insights = json_decode($cand['ai_insights'] ?? '{}', true);
    
    $skills = isset($parsed['skills']) ? implode(', ', (array)$parsed['skills']) : '';
    $education = isset($parsed['education']) ? implode(', ', (array)$parsed['education']) : '';
    $strengths = isset($insights['strengths']) ? implode(', ', (array)$insights['strengths']) : '';
    $weaknesses = isset($insights['weaknesses']) ? implode(', ', (array)$insights['weaknesses']) : '';
    $rec = $insights['recommendation'] ?? '';
    
    return [
        'name' => $cand['candidate_name'],
        'applied_job' => $cand['job_title'],
        'current_position' => $cand['current_position'] ?: ($parsed['current_role'] ?? 'Unknown'),
        'experience_years' => $cand['experience_years'],
        'match_score' => $cand['match_score'] ?? 'Not Analyzed',
        'skills' => $skills,
        'education' => $education,
        'strengths' => $strengths,
        'weaknesses' => $weaknesses,
        'ai_recommendation' => $rec
    ];
}

$summary1 = format_candidate_summary($cand1);
$summary1['expected_salary'] = $cand1['expected_salary'] ?: 'Not specified';
$summary1['availability'] = $cand1['availability_date'] ?: 'Not specified';
$summary1['notes'] = $cand1['notes'] ?: 'None recorded';

$summary2 = format_candidate_summary($cand2);
$summary2['expected_salary'] = $cand2['expected_salary'] ?: 'Not specified';
$summary2['availability'] = $cand2['availability_date'] ?: 'Not specified';
$summary2['notes'] = $cand2['notes'] ?: 'None recorded';

$job_desc = $cand1['job_description'] ?: 'Not specified';
$job_req = $cand1['job_requirements'] ?: 'Not specified';

$cross_role_context = '';
if ($cand1['job_id'] !== $cand2['job_id']) {
    $cross_role_context = "\n- Note: The candidates are applying for DIFFERENT roles. Candidate 1 is applying for '{$cand1['job_title']}' and Candidate 2 is applying for '{$cand2['job_title']}'. Please perform your analysis in this cross-role comparison context and explicitly flag that their target positions and expectations differ.\n";
}

// Function to get Gemini API key
function gemini_api_key() {
    if (($envKey = getenv('GEMINI_API_KEY')) !== false && trim($envKey) !== '') {
        return trim($envKey);
    }
    return defined('GEMINI_API_KEY') ? trim((string) GEMINI_API_KEY) : '';
}

$apiKey = gemini_api_key();
if (empty($apiKey)) {
    echo json_encode(['success' => false, 'message' => 'Gemini API key is not configured']);
    exit;
}

// Prepare Prompt
$prompt = "You are an expert recruitment analyst and HR consultant. Analyze and compare the following two candidates applied for opportunities at our company. Evaluate their profiles in-depth using professional HR terminology and align them to the target job description and requirements to facilitate a data-driven hiring decision.

JOB CONTEXT:
- Target Job: {$summary1['applied_job']}{$cross_role_context}
- Job Description: {$job_desc}
- Job Requirements: {$job_req}

CANDIDATE 1 DETAILS:
- Name: {$summary1['name']}
- Current Position: {$summary1['current_position']}
- Experience: {$summary1['experience_years']} years
- AI Match Score: {$summary1['match_score']}%
- Skills: {$summary1['skills']}
- Education: {$summary1['education']}
- Strengths: {$summary1['strengths']}
- Weaknesses/Areas to verify: {$summary1['weaknesses']}
- Expected Salary: {$summary1['expected_salary']}
- Availability: {$summary1['availability']}
- Internal Recruiter Notes: {$summary1['notes']}
- AI Recommendation: {$summary1['ai_recommendation']}

CANDIDATE 2 DETAILS:
- Name: {$summary2['name']}
- Current Position: {$summary2['current_position']}
- Experience: {$summary2['experience_years']} years
- AI Match Score: {$summary2['match_score']}%
- Skills: {$summary2['skills']}
- Education: {$summary2['education']}
- Strengths: {$summary2['strengths']}
- Weaknesses/Areas to verify: {$summary2['weaknesses']}
- Expected Salary: {$summary2['expected_salary']}
- Availability: {$summary2['availability']}
- Internal Recruiter Notes: {$summary2['notes']}
- AI Recommendation: {$summary2['ai_recommendation']}

Provide a highly detailed and structured evaluation in Markdown. Avoid generic introductions or conclusions. Use clear headings, bullet points, and the comparison table.

You MUST follow this exact structure:

### 1. Executive Summary & Talent Differentiators
Provide a deep comparative analysis of both profiles in professional HR terms. Discuss their background maturity, how they align with the job responsibilities, and highlight what makes each profile uniquely valuable (e.g., specialized architect vs. high-velocity generalist).

### 2. Side-by-Side Competency Mapping
You MUST provide exactly ONE markdown comparison table. Do NOT write any loose list items or outer text for this section; keep all advantages and disadvantages inside the cells. If a candidate completely lacks info for a metric, write exactly 'None listed / Not applicable' in that cell.

The table columns must be exactly:
| Feature/Metric | Candidate 1: " . htmlspecialchars($summary1['name']) . " | Candidate 2: " . htmlspecialchars($summary2['name']) . " |

The table rows must be exactly:
- **Years of Experience**
- **Academic Pedigree**
- **Core Tech Stack Depth**
- **Database & System Architecture**
- **Testing, DevOps & Tooling**
- **Project Scope & Scale Experience**
- **Agile / Delivery Methodologies**
- **Client Facing & Leadership Capabilities**
- **Key Advantages** (Detail 2-3 key technical/professional strengths inside the cell)
- **Key Disadvantages** (Detail 2-3 key technical gaps or areas to verify inside the cell)

### 3. In-Depth Comparative Capability Analysis
Analyze how their capabilities differ across the following dimensions:
- **Technical & Architecture Depth**: Compare their tech stack proficiency, engineering standards, and ability to deal with complex codebase structures.
- **Execution & Delivery Speed**: Who is more suited for rapid feature iteration, MVP development, or high-performance optimization?
- **Communication, Collaboration & Team Dynamics**: Contrast their behavioral profiles, team integration potential, and leadership indicators.

### 4. Scenario-Based Suitability
Perform a comparative matchmaking analysis and call out the WINNER for each of the following scenarios:
- **Scenario A: Urgent Delivery & Recovery** (Who to deploy for immediate, high-velocity delivery of a complex feature or recovering an unstable system under tight deadlines)
- **Scenario B: Long-Term Enterprise Re-Architecting** (Who is better suited for planning scalable, modular, long-term system architecture and design)
- **Scenario C: Client-Facing & Cross-Functional Collaboration** (Who is better suited for leading discussions, managing stakeholders, or presenting technical designs to non-technical users)

### 5. Probing Interview Questions
Provide 3 highly targeted, technical and behavioral probing interview questions for EACH candidate to help the interview panel clarify their weaknesses or unverified skills. Make these questions highly specific to the candidate's gaps.

### 6. Hiring Manager Guidance
Provide clear, objective rules of thumb for the hiring manager (e.g., 'Hire Candidate 1 if your team needs... Hire Candidate 2 if your team needs...').";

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
        'responseMimeType' => 'text/plain'
    ]
];

$url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash:generateContent?key=' . rawurlencode($apiKey);

$ch = curl_init($url);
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
    echo json_encode(['success' => false, 'message' => 'API Request Failed: ' . ($curlError ?: 'Unknown error')]);
    exit;
}

$decoded = json_decode($response, true);
if ($httpCode >= 400 || !is_array($decoded)) {
    $errorMessage = isset($decoded['error']['message']) ? $decoded['error']['message'] : 'API response error. Code: ' . $httpCode;
    echo json_encode(['success' => false, 'message' => $errorMessage]);
    exit;
}

$comparisonText = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
if (empty($comparisonText)) {
    echo json_encode(['success' => false, 'message' => 'Empty comparison report generated']);
    exit;
}

$_SESSION['last_comparison'] = [
    'id1' => $id1,
    'id2' => $id2,
    'text' => $comparisonText
];

echo json_encode([
    'success' => true,
    'comparison' => $comparisonText
]);
exit;
