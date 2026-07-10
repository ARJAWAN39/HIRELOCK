<?php
session_start();
require '../db_connect.php';

// Route protection
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header('Location: ../login.php');
    exit;
}

$company_id = (int)$_SESSION['company_id'];

$id1 = isset($_GET['id1']) ? (int)$_GET['id1'] : 0;
$id2 = isset($_GET['id2']) ? (int)$_GET['id2'] : 0;

if (!$id1 || !$id2) {
    die("Invalid candidate IDs provided.");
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
    die("One or both candidates could not be found or access is denied.");
}

// Candidate 1 Details
$c1_insights = json_decode($cand1['ai_insights'] ?? '{}', true);
$c1_parsed = json_decode($cand1['parsed_resume_json'] ?? '{}', true);
$c1_skills = array_values(array_filter(array_map('trim', $c1_parsed['skills'] ?? [])));
$c1_education = array_values(array_filter(array_map('trim', $c1_parsed['education'] ?? [])));
$c1_strengths = array_values(array_filter(array_map('trim', $c1_insights['strengths'] ?? [])));
$c1_weaknesses = array_values(array_filter(array_map('trim', $c1_insights['weaknesses'] ?? [])));
$c1_summary = $c1_insights['summary'] ?? '';
$c1_fit = $c1_insights['recommendation'] ?? ($cand1['match_score'] >= 75 ? 'Strong fit' : 'Moderate fit');
$c1_score = $cand1['match_score'] ?? null;

// Candidate 2 Details
$c2_insights = json_decode($cand2['ai_insights'] ?? '{}', true);
$c2_parsed = json_decode($cand2['parsed_resume_json'] ?? '{}', true);
$c2_skills = array_values(array_filter(array_map('trim', $c2_parsed['skills'] ?? [])));
$c2_education = array_values(array_filter(array_map('trim', $c2_parsed['education'] ?? [])));
$c2_strengths = array_values(array_filter(array_map('trim', $c2_insights['strengths'] ?? [])));
$c2_weaknesses = array_values(array_filter(array_map('trim', $c2_insights['weaknesses'] ?? [])));
$c2_summary = $c2_insights['summary'] ?? '';
$c2_fit = $c2_insights['recommendation'] ?? ($cand2['match_score'] >= 75 ? 'Strong fit' : 'Moderate fit');
$c2_score = $cand2['match_score'] ?? null;

// Computed Differences & Overlaps
$common_skills = array_intersect(array_map('strtolower', $c1_skills), array_map('strtolower', $c2_skills));

$formatted_common_skills = [];
foreach ($c1_skills as $s) {
  if (in_array(strtolower($s), $common_skills)) {
    $formatted_common_skills[] = $s;
  }
}
$formatted_common_skills = array_unique($formatted_common_skills);

$c1_unique_skills = [];
foreach ($c1_skills as $s) {
  if (!in_array(strtolower($s), $common_skills)) {
    $c1_unique_skills[] = $s;
  }
}

$c2_unique_skills = [];
foreach ($c2_skills as $s) {
  if (!in_array(strtolower($s), $common_skills)) {
    $c2_unique_skills[] = $s;
  }
}

$score_diff_text = '';
if ($c1_score !== null && $c2_score !== null) {
  $diff = $c1_score - $c2_score;
  if ($diff > 0) {
    $score_diff_text = htmlspecialchars($cand1['candidate_name']) . ' scores ' . $diff . '% higher';
  } elseif ($diff < 0) {
    $score_diff_text = htmlspecialchars($cand2['candidate_name']) . ' scores ' . abs($diff) . '% higher';
  } else {
    $score_diff_text = 'Identical AI match scores';
  }
}

$exp_diff_text = '';
$diff_exp = $cand1['experience_years'] - $cand2['experience_years'];
if ($diff_exp > 0) {
  $exp_diff_text = htmlspecialchars($cand1['candidate_name']) . ' has ' . $diff_exp . ' more years';
} elseif ($diff_exp < 0) {
  $exp_diff_text = htmlspecialchars($cand2['candidate_name']) . ' has ' . abs($diff_exp) . ' more years';
} else {
  $exp_diff_text = 'Same years of experience';
}

// Get AI Comparison text from cache or fallback to Gemini API
$comparison_text = '';
if (isset($_SESSION['last_comparison']) && 
    $_SESSION['last_comparison']['id1'] == $id1 && 
    $_SESSION['last_comparison']['id2'] == $id2) {
    $comparison_text = $_SESSION['last_comparison']['text'];
} else {
    // Re-generate synchronously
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
    
    function gemini_api_key_print() {
        if (($envKey = getenv('GEMINI_API_KEY')) !== false && trim($envKey) !== '') {
            return trim($envKey);
        }
        return defined('GEMINI_API_KEY') ? trim((string) GEMINI_API_KEY) : '';
    }
    
    $apiKey = gemini_api_key_print();
    if (!empty($apiKey)) {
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
        
        $api_url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash:generateContent?key=' . rawurlencode($apiKey);
        
        $ch = curl_init($api_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 45
        ]);
        
        $api_res = curl_exec($ch);
        $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($api_res !== false && $http_code < 400) {
            $decoded = json_decode($api_res, true);
            $comparison_text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
            
            // Cache it
            $_SESSION['last_comparison'] = [
                'id1' => $id1,
                'id2' => $id2,
                'text' => $comparison_text
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Talent Comparison: <?= htmlspecialchars($cand1['candidate_name']) ?> vs <?= htmlspecialchars($cand2['candidate_name']) ?> | HIRELOCK</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
    body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #0f172a; background: #f8fafc; }
    
    .report-page {
        max-width: 980px;
        margin: 40px auto;
        background: #ffffff;
        min-height: 100vh;
        padding: 54px 64px;
        box-shadow: 0 24px 80px rgba(15, 23, 42, 0.08);
        border: 1px solid #e2e8f0;
        border-radius: 24px;
    }
    
    .print-actions {
        position: sticky;
        top: 0;
        z-index: 50;
        background: #0f172a;
        color: #ffffff;
        padding: 14px 20px;
        display: flex;
        justify-content: center;
        gap: 16px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
    }
    
    .print-actions button {
        background: #2563eb;
        color: #ffffff;
        border: none;
        border-radius: 8px;
        padding: 10px 16px;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.2s;
    }
    .print-actions button:hover {
        background: #1d4ed8;
    }
    
    .print-actions a {
        background: #ffffff;
        color: #0f172a;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 10px 16px;
        font-size: 13px;
        font-weight: 700;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.2s;
    }
    .print-actions a:hover {
        background: #f1f5f9;
    }

    .status-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 4px 10px;
        border-radius: 20px;
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.025em;
    }
    .status-pending { background-color: #fef3c7; color: #92400e; border: 1px solid #fbbf24; }
    .status-shortlisted { background-color: #dcfce7; color: #15803d; border: 1px solid #86efac; }
    .status-reviewed { background-color: #dbeafe; color: #1d4ed8; border: 1px solid #93c5fd; }
    .status-rejected { background-color: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    .status-hired { background-color: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }

    /* Print styling rules */
    @media print {
        body {
            background: #ffffff !important;
            color: #000000 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .print-actions {
            display: none !important;
        }
        .report-page {
            max-width: none !important;
            margin: 0 !important;
            padding: 0 !important;
            box-shadow: none !important;
            border: none !important;
            border-radius: 0 !important;
            min-height: auto !important;
        }
        @page {
            size: A4 portrait;
            margin: 1.5cm;
        }
        .grid {
            display: grid !important;
        }
        .grid-cols-1.md\:grid-cols-2 {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 1.5rem !important;
        }
        .bg-gradient-to-br,
        .glass-card,
        .bg-slate-50,
        .bg-slate-50\/20,
        .bg-slate-50\/50,
        .bg-white {
            background: #ffffff !important;
            border: 1px solid #cbd5e1 !important;
            color: #0f172a !important;
            box-shadow: none !important;
            border-radius: 12px !important;
        }
        .border-blue-100, .border-purple-100, .border-blue-200 {
            border-color: #94a3b8 !important;
        }
        .text-slate-400 { color: #475569 !important; }
        .text-slate-500 { color: #334155 !important; }
        .text-slate-600 { color: #1e293b !important; }
        .text-slate-700 { color: #0f172a !important; }
        .text-slate-900, .text-slate-950 { color: #000000 !important; }
        .text-blue-600, .text-indigo-600, .text-purple-600 { color: #1e3a8a !important; }
        
        .overflow-x-auto {
            overflow: visible !important;
        }
        table {
            width: 100% !important;
            border-collapse: collapse !important;
            page-break-inside: auto;
        }
        tr {
            page-break-inside: avoid !important;
            page-break-after: auto;
        }
        thead {
            display: table-header-group;
        }
        td, th {
            border: 1px solid #94a3b8 !important;
            padding: 10px 12px !important;
            text-align: left !important;
            color: #1e293b !important;
            font-size: 10pt !important;
        }
        th {
            background-color: #f1f5f9 !important;
            font-weight: 800 !important;
            color: #000000 !important;
        }
        h1, h2, h3, h4, h5, h6 {
            page-break-after: avoid !important;
            break-after: avoid !important;
        }
        p, li {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }
        .status-badge {
            border: 1px solid #475569 !important;
            background: transparent !important;
            color: #0f172a !important;
            padding: 2px 6px !important;
            border-radius: 4px !important;
        }
        .bg-slate-100, .bg-blue-50, .bg-purple-50 {
            background: #ffffff !important;
            border: 1px solid #94a3b8 !important;
        }
        .bg-slate-100, .bg-blue-50, .bg-purple-50,
        .bg-slate-100 *, .bg-blue-50 *, .bg-purple-50 * {
            color: #0f172a !important;
        }
        .space-y-8 > * + * {
            margin-top: 1.5rem !important;
        }
    }
  </style>
</head>
<body class="antialiased text-slate-900">

  <!-- Print Actions Bar -->
  <div class="print-actions">
    <button onclick="window.print()"><i class="fas fa-print"></i> Print Report</button>
    <a href="candidates.php?id=<?= $id1 ?>&compare_id=<?= $id2 ?>"><i class="fas fa-arrow-left"></i> Back to Candidates</a>
  </div>

  <!-- A4 Page Container -->
  <main class="report-page">
    
    <!-- Report Letterhead -->
    <div class="border-b-2 border-slate-900 pb-6 mb-8">
      <div class="flex justify-between items-end">
        <div>
          <h1 class="text-3xl font-black tracking-tight text-slate-900">HIRELOCK</h1>
          <p class="text-xs font-bold text-slate-500 uppercase tracking-widest mt-1">Talent Evaluation & Comparison Report</p>
        </div>
        <div class="text-right">
          <p class="text-xs font-bold text-slate-500 uppercase tracking-widest">Report Generated</p>
          <p class="text-sm font-black text-slate-950 mt-1"><?= date('F d, Y') ?></p>
        </div>
      </div>
      <div class="mt-4 pt-4 border-t border-slate-100 text-xs font-medium text-slate-600 leading-relaxed text-justify">
        This report contains a detailed comparative analysis between <strong class="font-extrabold text-slate-900"><?= htmlspecialchars($cand1['candidate_name']) ?></strong> and <strong class="font-extrabold text-slate-900"><?= htmlspecialchars($cand2['candidate_name']) ?></strong> for the role of <strong class="font-extrabold text-slate-900"><?= htmlspecialchars($cand1['job_title']) ?></strong>, including competency mapping, technical depth, scenario suitability, and suggested probing interview questions.
      </div>
    </div>

    <!-- Candidate Overview Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
      
      <!-- Candidate 1 Card -->
      <div class="p-6 rounded-2xl border border-slate-200 bg-white">
        <div class="flex justify-between items-start mb-4">
          <div>
            <span class="status-badge status-<?= strtolower($cand1['status']) ?> mb-2">
              <?= ucfirst($cand1['status'] == 'pending' ? 'Received' : $cand1['status']) ?>
            </span>
            <h3 class="text-xl font-black text-slate-900"><?= htmlspecialchars($cand1['candidate_name']) ?></h3>
            <p class="text-xs font-bold text-slate-400"><?= htmlspecialchars($cand1['candidate_email']) ?></p>
          </div>
          <?php if ($c1_score !== null): ?>
            <div class="text-right">
              <span class="text-3xl font-black <?= $c1_score >= 75 ? 'text-green-600' : ($c1_score >= 50 ? 'text-amber-600' : 'text-red-600') ?>">
                <?= $c1_score ?>%
              </span>
              <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mt-1">AI Match Score</p>
            </div>
          <?php endif; ?>
        </div>
        <div class="grid grid-cols-2 gap-4 mt-6 pt-4 border-t border-slate-100 text-sm">
          <div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-0.5">Applied For</p>
            <p class="font-black text-slate-700 truncate"><?= htmlspecialchars($cand1['job_title']) ?></p>
          </div>
          <div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-0.5">Experience</p>
            <p class="font-black text-slate-700"><?= htmlspecialchars($cand1['experience_years']) ?> years</p>
          </div>
        </div>
      </div>

      <!-- Candidate 2 Card -->
      <div class="p-6 rounded-2xl border border-slate-200 bg-white">
        <div class="flex justify-between items-start mb-4">
          <div>
            <span class="status-badge status-<?= strtolower($cand2['status']) ?> mb-2">
              <?= ucfirst($cand2['status'] == 'pending' ? 'Received' : $cand2['status']) ?>
            </span>
            <h3 class="text-xl font-black text-slate-900"><?= htmlspecialchars($cand2['candidate_name']) ?></h3>
            <p class="text-xs font-bold text-slate-400"><?= htmlspecialchars($cand2['candidate_email']) ?></p>
          </div>
          <?php if ($c2_score !== null): ?>
            <div class="text-right">
              <span class="text-3xl font-black <?= $c2_score >= 75 ? 'text-green-600' : ($c2_score >= 50 ? 'text-amber-600' : 'text-red-600') ?>">
                <?= $c2_score ?>%
              </span>
              <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mt-1">AI Match Score</p>
            </div>
          <?php endif; ?>
        </div>
        <div class="grid grid-cols-2 gap-4 mt-6 pt-4 border-t border-slate-100 text-sm">
          <div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-0.5">Applied For</p>
            <p class="font-black text-slate-700 truncate"><?= htmlspecialchars($cand2['job_title']) ?></p>
          </div>
          <div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-0.5">Experience</p>
            <p class="font-black text-slate-700"><?= htmlspecialchars($cand2['experience_years']) ?> years</p>
          </div>
        </div>
      </div>
    </div>

    <!-- Quick Analysis Gaps -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50 p-6 rounded-2xl border border-slate-200 mb-8">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center shrink-0">
          <i class="fas fa-bolt"></i>
        </div>
        <div>
          <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Match Score Gap</p>
          <p class="text-sm font-black text-slate-700 mt-0.5"><?= $score_diff_text ?: 'N/A' ?></p>
        </div>
      </div>
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center shrink-0">
          <i class="fas fa-clock"></i>
        </div>
        <div>
          <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Experience Gap</p>
          <p class="text-sm font-black text-slate-700 mt-0.5"><?= $exp_diff_text ?></p>
        </div>
      </div>
    </div>

    <!-- Skill Comparison Matrix -->
    <div class="border border-slate-200 rounded-2xl p-6 mb-8">
      <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4 pb-2 border-b border-slate-100 flex items-center gap-2">
        <i class="fas fa-handshake text-blue-500"></i> Skill & Uniqueness Comparison
      </h4>
      <div class="space-y-6">
        
        <!-- Common Skills -->
        <div>
          <p class="text-[10px] font-black uppercase text-slate-400 mb-2">Common Skills Shared By Both (<?= count($formatted_common_skills) ?>)</p>
          <div class="flex flex-wrap gap-2">
            <?php foreach ($formatted_common_skills as $s): ?>
              <span class="bg-slate-100 text-slate-600 border border-slate-200 px-3 py-1 rounded-full text-xs font-bold flex items-center gap-1.5">
                <i class="fas fa-check text-[10px] text-green-500"></i> <?= htmlspecialchars($s) ?>
              </span>
            <?php endforeach; ?>
            <?php if (empty($formatted_common_skills)): ?>
              <span class="text-xs font-bold text-slate-400 italic">No common skills detected</span>
            <?php endif; ?>
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-4 border-t border-slate-100">
          <!-- Left Unique Skills -->
          <div>
            <p class="text-[10px] font-black uppercase text-slate-400 mb-2">Unique to <?= htmlspecialchars($cand1['candidate_name']) ?> (<?= count($c1_unique_skills) ?>)</p>
            <div class="flex flex-wrap gap-2">
              <?php foreach ($c1_unique_skills as $s): ?>
                <span class="bg-blue-50 text-blue-700 border border-blue-100 px-3 py-1 rounded-full text-xs font-bold flex items-center gap-1.5">
                  <i class="fas fa-plus text-[10px] text-blue-500"></i> <?= htmlspecialchars($s) ?>
                </span>
              <?php endforeach; ?>
              <?php if (empty($c1_unique_skills)): ?>
                <span class="text-xs font-bold text-slate-400 italic">No unique skills detected</span>
              <?php endif; ?>
            </div>
          </div>

          <!-- Right Unique Skills -->
          <div>
            <p class="text-[10px] font-black uppercase text-slate-400 mb-2">Unique to <?= htmlspecialchars($cand2['candidate_name']) ?> (<?= count($c2_unique_skills) ?>)</p>
            <div class="flex flex-wrap gap-2">
              <?php foreach ($c2_unique_skills as $s): ?>
                <span class="bg-purple-50 text-purple-700 border border-purple-100 px-3 py-1 rounded-full text-xs font-bold flex items-center gap-1.5">
                  <i class="fas fa-plus text-[10px] text-purple-500"></i> <?= htmlspecialchars($s) ?>
                </span>
              <?php endforeach; ?>
              <?php if (empty($c2_unique_skills)): ?>
                <span class="text-xs font-bold text-slate-400 italic">No unique skills detected</span>
              <?php endif; ?>
            </div>
          </div>
        </div>

      </div>
    </div>

    <!-- Side-by-Side Detailed Insights -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-8 border-t border-slate-200 pt-6 mb-8">
      
      <!-- Left Insights -->
      <div class="space-y-6">
        <div>
          <p class="text-[10px] font-black uppercase text-slate-400 mb-1">AI Fit & Recommendation</p>
          <p class="text-sm font-black text-slate-700"><?= htmlspecialchars($c1_fit ?: 'No evaluation') ?></p>
        </div>
        <div>
          <p class="text-[10px] font-black uppercase text-slate-400 mb-1">Summary Snapshot</p>
          <p class="text-sm font-medium text-slate-600 leading-relaxed text-justify"><?= htmlspecialchars($c1_summary ?: 'No summary parsed') ?></p>
        </div>
        <div>
          <p class="text-[10px] font-black uppercase text-slate-400 mb-2">Strengths</p>
          <ul class="space-y-1.5">
            <?php foreach (array_slice($c1_strengths, 0, 4) as $s): ?>
              <li class="text-xs font-bold text-slate-600 flex items-start gap-2">
                <i class="fas fa-check-circle text-green-500 mt-0.5"></i> <span><?= htmlspecialchars($s) ?></span>
              </li>
            <?php endforeach; ?>
            <?php if (empty($c1_strengths)): ?>
              <li class="text-xs font-bold text-slate-400 italic">No key strengths extracted</li>
            <?php endif; ?>
          </ul>
        </div>
        <div>
          <p class="text-[10px] font-black uppercase text-slate-400 mb-2">Concerns / Areas to verify</p>
          <ul class="space-y-1.5">
            <?php foreach (array_slice($c1_weaknesses, 0, 4) as $w): ?>
              <li class="text-xs font-bold text-slate-600 flex items-start gap-2">
                <i class="fas fa-exclamation-circle text-amber-500 mt-0.5"></i> <span><?= htmlspecialchars($w) ?></span>
              </li>
            <?php endforeach; ?>
            <?php if (empty($c1_weaknesses)): ?>
              <li class="text-xs font-bold text-slate-400 italic">No key concerns extracted</li>
            <?php endif; ?>
          </ul>
        </div>
        <div>
          <p class="text-[10px] font-black uppercase text-slate-400 mb-2">Education</p>
          <ul class="space-y-1">
            <?php foreach (array_slice($c1_education, 0, 3) as $edu): ?>
              <li class="text-xs font-bold text-slate-600"><i class="fas fa-graduation-cap text-slate-400 mr-2"></i> <?= htmlspecialchars($edu) ?></li>
            <?php endforeach; ?>
            <?php if (empty($c1_education)): ?>
              <li class="text-xs font-bold text-slate-400 italic">No education history parsed</li>
            <?php endif; ?>
          </ul>
        </div>
      </div>

      <!-- Right Insights -->
      <div class="space-y-6">
        <div>
          <p class="text-[10px] font-black uppercase text-slate-400 mb-1">AI Fit & Recommendation</p>
          <p class="text-sm font-black text-slate-700"><?= htmlspecialchars($c2_fit ?: 'No evaluation') ?></p>
        </div>
        <div>
          <p class="text-[10px] font-black uppercase text-slate-400 mb-1">Summary Snapshot</p>
          <p class="text-sm font-medium text-slate-600 leading-relaxed text-justify"><?= htmlspecialchars($c2_summary ?: 'No summary parsed') ?></p>
        </div>
        <div>
          <p class="text-[10px] font-black uppercase text-slate-400 mb-2">Strengths</p>
          <ul class="space-y-1.5">
            <?php foreach (array_slice($c2_strengths, 0, 4) as $s): ?>
              <li class="text-xs font-bold text-slate-600 flex items-start gap-2">
                <i class="fas fa-check-circle text-green-500 mt-0.5"></i> <span><?= htmlspecialchars($s) ?></span>
              </li>
            <?php endforeach; ?>
            <?php if (empty($c2_strengths)): ?>
              <li class="text-xs font-bold text-slate-400 italic">No key strengths extracted</li>
            <?php endif; ?>
          </ul>
        </div>
        <div>
          <p class="text-[10px] font-black uppercase text-slate-400 mb-2">Concerns / Areas to verify</p>
          <ul class="space-y-1.5">
            <?php foreach (array_slice($c2_weaknesses, 0, 4) as $w): ?>
              <li class="text-xs font-bold text-slate-600 flex items-start gap-2">
                <i class="fas fa-exclamation-circle text-amber-500 mt-0.5"></i> <span><?= htmlspecialchars($w) ?></span>
              </li>
            <?php endforeach; ?>
            <?php if (empty($c2_weaknesses)): ?>
              <li class="text-xs font-bold text-slate-400 italic">No key concerns extracted</li>
            <?php endif; ?>
          </ul>
        </div>
        <div>
          <p class="text-[10px] font-black uppercase text-slate-400 mb-2">Education</p>
          <ul class="space-y-1">
            <?php foreach (array_slice($c2_education, 0, 3) as $edu): ?>
              <li class="text-xs font-bold text-slate-600"><i class="fas fa-graduation-cap text-slate-400 mr-2"></i> <?= htmlspecialchars($edu) ?></li>
            <?php endforeach; ?>
            <?php if (empty($c2_education)): ?>
              <li class="text-xs font-bold text-slate-400 italic">No education history parsed</li>
            <?php endif; ?>
          </ul>
        </div>
      </div>

    </div>

    <!-- Raw Markdown comparison stored for JS parsing -->
    <textarea id="raw-markdown" class="hidden"><?= htmlspecialchars($comparison_text) ?></textarea>

    <!-- Deep AI Comparison Results Section -->
    <div class="border-t border-slate-200 pt-8">
      <h3 class="text-lg font-black text-slate-900 mb-4 flex items-center gap-2"><i class="fas fa-robot text-blue-600"></i> Deep AI Comparison Analysis</h3>
      <div id="ai-compare-results" class="leading-relaxed">
        <?php if (empty($comparison_text)): ?>
            <p class="text-sm font-bold text-slate-400 italic">AI Evaluation not generated yet or failed. Please generate it from the candidates panel first.</p>
        <?php endif; ?>
      </div>
    </div>

  </main>

  <script>
    document.addEventListener('DOMContentLoaded', () => {
        const raw = document.getElementById('raw-markdown').value;
        const results = document.getElementById('ai-compare-results');
        if (raw.trim()) {
            results.innerHTML = parseMarkdown(raw);
        }
    });

    function parseMarkdown(md) {
        if (!md) return '';
        
        md = md.replace(/\r\n/g, '\n').replace(/\r/g, '\n');
        
        // Bold & Italic
        md = md.replace(/\*\*(?!\s)([^\*\n|]+?)\*\*/g, '<strong class="font-extrabold text-slate-900">$1</strong>');
        md = md.replace(/\*(?!\s)([^\*\n|]+?)\*/g, '<em class="italic text-slate-800">$1</em>');
        
        const lines = md.split('\n');
        let html = [];
        let inTable = false;
        let tableRows = [];
        let inListType = null; // 'ul', 'ol', or null
        
        for (let i = 0; i < lines.length; i++) {
            let rawLine = lines[i];
            let line = rawLine.trim();
            
            if (line === '') {
                if (inTable) {
                    html.push(renderTable(tableRows));
                    inTable = false;
                }
                if (inListType) {
                    html.push(inListType === 'ul' ? '</ul>' : '</ol>');
                    inListType = null;
                }
                continue;
            }
            
            if (line.startsWith('|') && line.endsWith('|')) {
                if (inListType) {
                    html.push(inListType === 'ul' ? '</ul>' : '</ol>');
                    inListType = null;
                }
                if (!inTable) {
                    inTable = true;
                    tableRows = [];
                }
                tableRows.push(line);
                continue;
            } else {
                if (inTable) {
                    html.push(renderTable(tableRows));
                    inTable = false;
                }
            }
            
            // divider
            if (line.match(/^-{3,}$/)) {
                if (inListType) {
                    html.push(inListType === 'ul' ? '</ul>' : '</ol>');
                    inListType = null;
                }
                html.push('<hr class="border-slate-200/80 my-6">');
                continue;
            }
            
            // headers
            let headerMatch = line.match(/^(#{1,6})\s+(.*)/);
            if (headerMatch) {
                if (inListType) {
                    html.push(inListType === 'ul' ? '</ul>' : '</ol>');
                    inListType = null;
                }
                let level = headerMatch[1].length;
                let text = headerMatch[2];
                if (level === 1) {
                    html.push(`<h2 class="text-xl font-black text-slate-950 mt-10 mb-5 flex items-center gap-2">${text}</h2>`);
                } else if (level === 2) {
                    html.push(`<h3 class="text-lg font-black text-slate-900 mt-8 mb-4 border-b border-slate-100 pb-2 flex items-center gap-2"><span class="w-1.5 h-6 bg-blue-600 rounded-full"></span> ${text}</h3>`);
                } else if (level === 3) {
                    html.push(`<h4 class="text-base font-black text-blue-600 mt-6 mb-3 flex items-center gap-2">${text}</h4>`);
                } else if (level === 4) {
                    html.push(`<h5 class="text-sm font-black text-slate-800 mt-5 mb-2.5 flex items-center gap-1.5"><i class="fas fa-arrow-right text-[9px] text-slate-400"></i> ${text}</h5>`);
                } else {
                    html.push(`<h6 class="text-xs font-black text-slate-700 mt-4 mb-2">${text}</h6>`);
                }
                continue;
            }
            
            // lists
            let listMatch = rawLine.match(/^(\s*)([-*])\s+(.*)/);
            let orderedListMatch = rawLine.match(/^(\s*)(\d+)\.\s+(.*)/);
            
            if (listMatch) {
                let indent = listMatch[1].length;
                let content = listMatch[3];
                
                let titleMatch = content.match(/^\*\*(.*?):\*\*\s*$/) || content.match(/^\*\*(.*?)\*\*:\s*$/);
                if (titleMatch) {
                    if (inListType) {
                        html.push(inListType === 'ul' ? '</ul>' : '</ol>');
                        inListType = null;
                    }
                    html.push(`<h5 class="text-sm font-black text-slate-800 mt-5 mb-2 flex items-center gap-1.5"><i class="fas fa-chevron-right text-[8px] text-blue-500"></i> ${titleMatch[1]}:</h5>`);
                    continue;
                }
                
                if (inListType && inListType !== 'ul') {
                    html.push('</ol>');
                    inListType = null;
                }
                
                if (!inListType) {
                    inListType = 'ul';
                    html.push('<ul class="space-y-2 my-3 pl-4">');
                }
                
                if (indent >= 2) {
                    html.push(`<li class="list-[circle] ml-6 text-sm text-slate-600 font-medium leading-relaxed text-justify">${content}</li>`);
                } else {
                    html.push(`<li class="list-disc ml-2 text-sm text-slate-600 font-medium leading-relaxed text-justify">${content}</li>`);
                }
                continue;
            } else if (orderedListMatch) {
                let content = orderedListMatch[3];
                
                if (inListType && inListType !== 'ol') {
                    html.push('</ul>');
                    inListType = null;
                }
                
                if (!inListType) {
                    inListType = 'ol';
                    html.push('<ol class="space-y-2 my-3 pl-4">');
                }
                
                html.push(`<li class="list-decimal ml-2 text-sm text-slate-600 font-medium leading-relaxed text-justify">${content}</li>`);
                continue;
            } else {
                if (inListType) {
                    html.push(inListType === 'ul' ? '</ul>' : '</ol>');
                    inListType = null;
                }
            }
            
            html.push(`<p class="text-sm font-medium text-slate-600 leading-relaxed my-3 text-justify">${line}</p>`);
        }
        
        if (inTable) {
            html.push(renderTable(tableRows));
        }
        if (inListType) {
            html.push(inListType === 'ul' ? '</ul>' : '</ol>');
        }
        
        return html.join('\n');
    }

    function renderTable(rows) {
        if (rows.length < 2) return rows.join('\n');
        
        let html = '<div class="overflow-x-auto my-6 border border-slate-200 rounded-2xl shadow-sm"><table class="min-w-full divide-y divide-slate-200 text-sm">';
        
        let headers = rows[0].split('|').map(s => s.trim()).filter((s, idx, arr) => idx > 0 && idx < arr.length - 1);
        html += '<thead class="bg-slate-50"><tr>';
        headers.forEach(h => {
            html += `<th class="px-6 py-4 text-left text-xs font-black text-slate-400 uppercase tracking-widest">${h}</th>`;
        });
        html += '</tr></thead>';
        
        html += '<tbody class="divide-y divide-slate-200 bg-white">';
        let startIndex = 1;
        if (rows[1].includes('---') || rows[1].includes(':--')) {
            startIndex = 2;
        }
        
        for (let i = startIndex; i < rows.length; i++) {
            let cells = rows[i].split('|').map(s => s.trim()).filter((s, idx, arr) => idx > 0 && idx < arr.length - 1);
            if (cells.length < 3) continue;
            
            if (isNotApplicable(cells[1]) && isNotApplicable(cells[2])) {
                continue;
            }
            
            html += '<tr class="hover:bg-slate-50/50 transition-colors">';
            cells.forEach((c, idx) => {
                if (idx === 0) {
                    html += `<td class="px-6 py-4 font-black text-slate-800 bg-slate-50/30 whitespace-nowrap">${c}</td>`;
                } else {
                    html += `<td class="px-6 py-4 font-medium text-slate-600 leading-relaxed">${formatCellContent(c)}</td>`;
                }
            });
            html += '</tr>';
        }
        
        html += '</tbody></table></div>';
        return html;
    }

    function isNotApplicable(text) {
        if (!text) return true;
        let clean = text.toLowerCase().trim();
        return clean === '' || 
               clean === 'none' ||
               clean === 'n/a' ||
               clean.includes('none listed') || 
               clean.includes('not applicable') || 
               clean.includes('not specified') || 
               clean.includes('none specified') || 
               clean.includes('none detected');
    }

    function formatCellContent(c) {
        if (!c) return '';
        let parts = c.split(/<br\s*\/?>|\n/gi);
        let html = [];
        let activeList = null; // 'ul', 'ol', or null
        
        for (let i = 0; i < parts.length; i++) {
            let part = parts[i].trim();
            if (part === '') continue;
            
            let bulletMatch = part.match(/^[-*•]\s*(.*)/) || part.match(/^&#8226;\s*(.*)/) || part.match(/^&bull;\s*(.*)/);
            let numberMatch = part.match(/^(\d+)\.\s*(.*)/);
            
            if (bulletMatch) {
                if (activeList === 'ol') {
                    html.push('</ol>');
                    activeList = null;
                }
                if (!activeList) {
                    html.push('<ul class="space-y-1.5 list-outside">');
                    activeList = 'ul';
                }
                html.push(`<li class="list-disc ml-4 pl-1 text-sm text-slate-600 font-medium leading-relaxed">${bulletMatch[1]}</li>`);
            } else if (numberMatch) {
                if (activeList === 'ul') {
                    html.push('</ul>');
                    activeList = null;
                }
                if (!activeList) {
                    html.push('<ol class="space-y-1.5 list-outside">');
                    activeList = 'ol';
                }
                html.push(`<li class="list-decimal ml-4 pl-1 text-sm text-slate-600 font-medium leading-relaxed">${numberMatch[2]}</li>`);
            } else {
                if (activeList) {
                    let lastIdx = html.length - 1;
                    if (lastIdx >= 0 && html[lastIdx].endsWith('</li>')) {
                        html[lastIdx] = html[lastIdx].replace(/<\/li>$/, ` ${part}</li>`);
                    } else {
                        if (activeList === 'ul') html.push('</ul>');
                        else if (activeList === 'ol') html.push('</ol>');
                        activeList = null;
                        html.push(`<p class="text-sm font-medium text-slate-600 leading-relaxed mb-1">${part}</p>`);
                    }
                } else {
                    html.push(`<p class="text-sm font-medium text-slate-600 leading-relaxed mb-1">${part}</p>`);
                }
            }
        }
        
        if (activeList === 'ul') html.push('</ul>');
        else if (activeList === 'ol') html.push('</ol>');
        
        return html.join('');
    }
  </script>
</body>
</html>
