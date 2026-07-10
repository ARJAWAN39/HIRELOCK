<?php
session_start();
require '../db_connect.php';

// Protect route - only HR users
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

$company_id = $_SESSION['company_id'];
$hr_name = $_SESSION['name'];

$start_date = isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end_date']) ? $_GET['end_date'] : '';

$start_datetime = $start_date !== '' ? $start_date . ' 00:00:00' : '';
$end_datetime = $end_date !== '' ? $end_date . ' 23:59:59' : '';

if ($start_date !== '' && $end_date !== '') {
    $job_date_cond = " AND j.created_at BETWEEN '$start_datetime' AND '$end_datetime'";
    $job_date_cond_no_alias = " AND created_at BETWEEN '$start_datetime' AND '$end_datetime'";
    $app_date_cond = " AND a.created_at BETWEEN '$start_datetime' AND '$end_datetime'";
    $app_date_cond_no_alias = " AND created_at BETWEEN '$start_datetime' AND '$end_datetime'";
} else {
    $job_date_cond = "";
    $job_date_cond_no_alias = "";
    $app_date_cond = "";
    $app_date_cond_no_alias = "";
}

$query_suffix = '';
if ($start_date !== '' && $end_date !== '') {
    $query_suffix = '&start_date=' . urlencode($start_date) . '&end_date=' . urlencode($end_date);
}

// --- CSV EXPORT FUNCTIONALITY ---
if (isset($_GET['export_csv']) && $_GET['export_csv'] == '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=HireLock_Enterprise_Report_' . date('Y-m-d') . '.csv');
    $output = fopen('php://output', 'w');
    
    // UTF-8 BOM for Excel compatibility
    fputs($output, "\xEF\xBB\xBF");
    
    // Header Row - full recruitment master export, including jobs with no applicants.
    fputcsv($output, [
        'Job ID', 'Job Title', 'Job Category', 'Job Type', 'Job Status', 'Location', 'City', 'State',
        'Salary Range', 'Salary Min', 'Salary Max', 'Views', 'Applications Count Field',
        'Job Posted Date', 'Closing Date', 'Application Deadline',
        'Candidate Name', 'Candidate Email', 'Candidate Phone', 'Current Position', 'Current Company',
        'Experience (Years)', 'Notice Period', 'Expected Salary', 'Availability Date',
        'AI Match Score (%)', 'Application Status', 'Applied Date'
    ]);
    
    $stmt = $conn->prepare("
        SELECT j.id AS job_id, j.job_title, j.job_category, j.job_type, j.status AS job_status,
               j.location, j.city, j.state, j.salary_range, j.salary_min, j.salary_max,
               j.views_count, j.applications_count, j.created_at AS job_created_at,
               j.closing_date, j.application_deadline,
               a.candidate_name, a.candidate_email, a.candidate_phone, a.current_position,
               a.current_company, a.status AS app_status, a.experience_years, a.notice_period,
               a.expected_salary, a.availability_date, a.match_score, a.created_at AS app_created_at
        FROM job_postings j
        LEFT JOIN applications a ON j.id = a.job_id $app_date_cond
        WHERE j.company_id = ? $job_date_cond
        ORDER BY j.created_at DESC, a.created_at DESC
    ");
    $stmt->bind_param("i", $company_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while($row = $res->fetch_assoc()) {
        fputcsv($output, [
            $row['job_id'],
            $row['job_title'],
            $row['job_category'] ?? '',
            $row['job_type'] ?? '',
            strtoupper($row['job_status']),
            $row['location'] ?? '',
            $row['city'] ?? '',
            $row['state'] ?? '',
            $row['salary_range'] ?? '',
            $row['salary_min'] ?? '',
            $row['salary_max'] ?? '',
            $row['views_count'] ?? 0,
            $row['applications_count'] ?? 0,
            date('Y-m-d', strtotime($row['job_created_at'])),
            $row['closing_date'] ?? '',
            $row['application_deadline'] ?? '',
            $row['candidate_name'] ?? '',
            $row['candidate_email'] ?? '',
            $row['candidate_phone'] ?? '',
            $row['current_position'] ?? '',
            $row['current_company'] ?? '',
            $row['experience_years'] !== null ? $row['experience_years'] : '',
            $row['notice_period'] ?? '',
            $row['expected_salary'] ?? '',
            $row['availability_date'] ?? '',
            $row['match_score'] !== null ? $row['match_score'] : '',
            $row['app_status'] ? strtoupper($row['app_status']) : 'NO APPLICANT',
            $row['app_created_at'] ? date('Y-m-d H:i:s', strtotime($row['app_created_at'])) : ''
        ]);
    }
    fclose($output);
    exit;
}
// --- END CSV EXPORT ---

// Helper function to get single value
function scalar($conn, $sql, $types = null, $params = []) {
    $stmt = $conn->prepare($sql);
    if ($types) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_row();
    $stmt->close();
    return $row ? $row[0] : 0;
}

$company_name = $company_id ? scalar($conn, "SELECT company_name FROM companies WHERE id = ?", "i", [$company_id]) : "Your Company";

// 1. Core Metrics
$total_jobs = scalar($conn, "SELECT COUNT(*) FROM job_postings WHERE company_id = ?$job_date_cond_no_alias", "i", [$company_id]);
$total_applicants = scalar($conn, "
    SELECT COUNT(DISTINCT a.id) 
    FROM applications a 
    JOIN job_postings j ON a.job_id = j.id 
    WHERE j.company_id = ?$app_date_cond
", "i", [$company_id]);
$active_jobs = scalar($conn, "SELECT COUNT(*) FROM job_postings WHERE company_id = ? AND status = 'active'$job_date_cond_no_alias", "i", [$company_id]);
$closed_jobs = scalar($conn, "SELECT COUNT(*) FROM job_postings WHERE company_id = ? AND status = 'closed'$job_date_cond_no_alias", "i", [$company_id]);
$draft_jobs = scalar($conn, "SELECT COUNT(*) FROM job_postings WHERE company_id = ? AND status = 'draft'$job_date_cond_no_alias", "i", [$company_id]);
$avg_applicants_per_job = $total_jobs > 0 ? round($total_applicants / $total_jobs, 1) : 0;

// Pipeline Metrics
$pipeline = [];
$statuses = ['pending', 'reviewed', 'shortlisted', 'hired', 'rejected'];
foreach ($statuses as $status) {
    $pipeline[$status] = scalar($conn, "
        SELECT COUNT(DISTINCT a.id) 
        FROM applications a 
        JOIN job_postings j ON a.job_id = j.id 
        WHERE j.company_id = ? AND a.status = ?$app_date_cond
    ", "is", [$company_id, $status]);
}
$hired_rate = $total_applicants > 0 ? round(($pipeline['hired'] / $total_applicants) * 100, 1) : 0;
$reviewed_or_beyond = $pipeline['reviewed'] + $pipeline['shortlisted'] + $pipeline['hired'] + $pipeline['rejected'];
$review_progress_rate = $total_applicants > 0 ? round(($reviewed_or_beyond / $total_applicants) * 100, 1) : 0;
$shortlist_rate = $total_applicants > 0 ? round(($pipeline['shortlisted'] / $total_applicants) * 100, 1) : 0;
$rejection_rate = $total_applicants > 0 ? round(($pipeline['rejected'] / $total_applicants) * 100, 1) : 0;
$unreviewed_count = $pipeline['pending'];

// Time-to-Hire
$avg_time_to_hire = scalar($conn, "
    SELECT AVG(DATEDIFF(NOW(), a.created_at))
    FROM applications a 
    JOIN job_postings j ON a.job_id = j.id
    WHERE j.company_id = ? AND a.status = 'hired'$app_date_cond
", "i", [$company_id]);
$avg_time_to_hire = $avg_time_to_hire ? round($avg_time_to_hire) : 0;

$comp_data = $conn->query("SELECT blacklisted_candidates_json FROM companies WHERE id = " . (int)$company_id)->fetch_assoc();
$blacklist_arr = json_decode($comp_data['blacklisted_candidates_json'] ?? '[]', true);
$blacklisted_count = is_array($blacklist_arr) ? count($blacklist_arr) : 0;

$views_total = scalar($conn, "SELECT COALESCE(SUM(views_count), 0) FROM job_postings WHERE company_id = ?$job_date_cond_no_alias", "i", [$company_id]);
$view_to_apply_rate = $views_total > 0 ? round(($total_applicants / $views_total) * 100, 1) : 0;
$closing_soon_count = scalar($conn, "
    SELECT COUNT(*) FROM job_postings
    WHERE company_id = ? AND status = 'active' AND closing_date IS NOT NULL
      AND closing_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)$job_date_cond_no_alias
", "i", [$company_id]);
$overdue_active_count = scalar($conn, "
    SELECT COUNT(*) FROM job_postings
    WHERE company_id = ? AND status = 'active' AND closing_date IS NOT NULL AND closing_date < CURDATE()$job_date_cond_no_alias
", "i", [$company_id]);

// Monthly Trend
$monthly_applications = [];
$monthly_trend_query = "
    SELECT DATE_FORMAT(a.created_at, '%b %Y') AS month, COUNT(*) AS count
    FROM applications a JOIN job_postings j ON a.job_id = j.id
    WHERE j.company_id = ?
";
if ($start_date !== '' && $end_date !== '') {
    $monthly_trend_query .= " AND a.created_at BETWEEN '$start_datetime' AND '$end_datetime'";
} else {
    $monthly_trend_query .= " AND a.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)";
}
$monthly_trend_query .= "
    GROUP BY YEAR(a.created_at), MONTH(a.created_at), DATE_FORMAT(a.created_at, '%b %Y')
    ORDER BY YEAR(a.created_at), MONTH(a.created_at)
";
$stmt = $conn->prepare($monthly_trend_query);
$stmt->bind_param("i", $company_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $monthly_applications[] = $row;
$stmt->close();

// Top Jobs
$top_jobs = [];
$stmt = $conn->prepare("
    SELECT j.job_title, j.job_category, j.location, j.views_count, COUNT(a.id) as app_count, j.status
    FROM job_postings j LEFT JOIN applications a ON j.id = a.job_id $app_date_cond
    WHERE j.company_id = ? $job_date_cond GROUP BY j.id ORDER BY app_count DESC LIMIT 5
");
$stmt->bind_param("i", $company_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $top_jobs[] = $row;
$stmt->close();

// Manager attention list
$roles_needing_attention = [];
$stmt = $conn->prepare("
    SELECT j.job_title, j.status, j.job_category, j.location, j.closing_date,
           DATEDIFF(CURDATE(), DATE(j.created_at)) AS days_open,
           COUNT(a.id) AS app_count,
           SUM(CASE WHEN a.status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
           SUM(CASE WHEN a.status = 'shortlisted' THEN 1 ELSE 0 END) AS shortlisted_count,
           AVG(a.match_score) AS avg_score
    FROM job_postings j
    LEFT JOIN applications a ON j.id = a.job_id $app_date_cond
    WHERE j.company_id = ? AND j.status = 'active' $job_date_cond
    GROUP BY j.id
    ORDER BY
      CASE
        WHEN j.closing_date IS NOT NULL AND j.closing_date < CURDATE() THEN 0
        WHEN COUNT(a.id) = 0 THEN 1
        WHEN SUM(CASE WHEN a.status = 'pending' THEN 1 ELSE 0 END) > 0 THEN 2
        ELSE 3
      END,
      days_open DESC
    LIMIT 5
");
$stmt->bind_param("i", $company_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $roles_needing_attention[] = $row;
$stmt->close();

// Time-to-Hire per Job
$tth_by_job = [];
$stmt = $conn->prepare("
    SELECT j.job_title, AVG(DATEDIFF(NOW(), a.created_at)) as avg_days, COUNT(a.id) as hires
    FROM applications a JOIN job_postings j ON a.job_id = j.id
    WHERE j.company_id = ? AND a.status = 'hired' $app_date_cond
    GROUP BY j.id ORDER BY avg_days DESC LIMIT 5
");
$stmt->bind_param("i", $company_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $tth_by_job[] = $row;
$stmt->close();

// AI Match Quality
$score_distribution = ['Excellent (>80%)' => 0, 'Good (60-80%)' => 0, 'Average (40-60%)' => 0, 'Poor (<40%)' => 0];
$total_score = 0; $scored_count = 0;
$stmt = $conn->prepare("SELECT match_score FROM applications a JOIN job_postings j ON a.job_id = j.id WHERE j.company_id = ? AND match_score IS NOT NULL $app_date_cond");
$stmt->bind_param("i", $company_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $score = $row['match_score']; $total_score += $score; $scored_count++;
    if ($score >= 80) $score_distribution['Excellent (>80%)']++;
    elseif ($score >= 60) $score_distribution['Good (60-80%)']++;
    elseif ($score >= 40) $score_distribution['Average (40-60%)']++;
    else $score_distribution['Poor (<40%)']++;
}
$stmt->close();
$avg_match_score = $scored_count > 0 ? round($total_score / $scored_count, 1) : 0;
$score_coverage_rate = $total_applicants > 0 ? round(($scored_count / $total_applicants) * 100, 1) : 0;
$high_match_count = $score_distribution['Excellent (>80%)'] + $score_distribution['Good (60-80%)'];
$quality_candidate_rate = $total_applicants > 0 ? round(($high_match_count / $total_applicants) * 100, 1) : 0;

$report_health = 'Stable';
$report_health_tone = 'emerald';
if ($overdue_active_count > 0 || $unreviewed_count > 5 || ($total_applicants > 0 && $review_progress_rate < 50)) {
    $report_health = 'Needs Attention';
    $report_health_tone = 'amber';
}
if ($active_jobs > 0 && $total_applicants == 0) {
    $report_health = 'At Risk';
    $report_health_tone = 'red';
}

$executive_insights = [];
if ($active_jobs > 0) $executive_insights[] = $active_jobs . " active requisition" . ($active_jobs == 1 ? "" : "s") . " are currently open.";
if ($unreviewed_count > 0) $executive_insights[] = $unreviewed_count . " candidate" . ($unreviewed_count == 1 ? "" : "s") . " still need initial HR review.";
if ($closing_soon_count > 0) $executive_insights[] = $closing_soon_count . " active role" . ($closing_soon_count == 1 ? "" : "s") . " close within 14 days.";
if ($overdue_active_count > 0) $executive_insights[] = $overdue_active_count . " active role" . ($overdue_active_count == 1 ? " has" : "s have") . " passed the closing date.";
if ($score_coverage_rate < 80 && $total_applicants > 0) $executive_insights[] = "AI scoring coverage is " . $score_coverage_rate . "%; review missing scores before management reporting.";
if (empty($executive_insights)) $executive_insights[] = "No immediate reporting risks detected from the available hiring data.";

// Rejection Analysis
$rejection_by_job = [];
$stmt = $conn->prepare("
    SELECT j.job_title, COUNT(a.id) as reject_count FROM applications a JOIN job_postings j ON a.job_id = j.id
    WHERE j.company_id = ? AND a.status = 'rejected' $app_date_cond GROUP BY j.id ORDER BY reject_count DESC LIMIT 5
");
$stmt->bind_param("i", $company_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $rejection_by_job[] = $row;
$stmt->close();

// Master Data Dump
$master_report = [];
$stmt = $conn->prepare("
    SELECT j.id as job_id, j.job_title, j.status as job_status, j.job_category, j.job_type,
           j.location, j.city, j.state, j.salary_range, j.views_count, j.applications_count,
           j.created_at as job_created_at, j.closing_date, j.application_deadline,
           a.candidate_name, a.candidate_email, a.candidate_phone, a.current_position,
           a.current_company, a.status as app_status, a.experience_years, a.notice_period,
           a.expected_salary, a.availability_date, a.match_score, a.created_at as app_created_at
    FROM job_postings j
    LEFT JOIN applications a ON j.id = a.job_id $app_date_cond
    WHERE j.company_id = ? $job_date_cond
    ORDER BY j.created_at DESC, a.created_at DESC
");
$stmt->bind_param("i", $company_id);
$stmt->execute();
$res = $stmt->get_result();
while($row = $res->fetch_assoc()) {
    if(!isset($master_report[$row['job_id']])) {
        $master_report[$row['job_id']] = [
            'job_title' => $row['job_title'],
            'job_status' => $row['job_status'],
            'job_category' => $row['job_category'],
            'job_type' => $row['job_type'],
            'location' => $row['location'],
            'city' => $row['city'],
            'state' => $row['state'],
            'salary_range' => $row['salary_range'],
            'views_count' => $row['views_count'],
            'applications_count' => $row['applications_count'],
            'job_created' => $row['job_created_at'],
            'closing_date' => $row['closing_date'],
            'application_deadline' => $row['application_deadline'],
            'candidates' => []
        ];
    }
    if ($row['candidate_name']) $master_report[$row['job_id']]['candidates'][] = $row;
}
$stmt->close();

if (isset($_GET['print_report']) && $_GET['print_report'] == '1') {
    $status_labels = [
        'pending' => 'Pending Initial Review',
        'reviewed' => 'Reviewed',
        'shortlisted' => 'Shortlisted',
        'hired' => 'Hired',
        'rejected' => 'Rejected'
    ];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Master Recruitment Report | HIRELOCK</title>
  <style>
    * { box-sizing: border-box; }
    body { margin: 0; color: #111827; background: #f8fafc; font-family: Arial, Helvetica, sans-serif; line-height: 1.5; }
    .report-page { max-width: 980px; margin: 0 auto; background: #fff; min-height: 100vh; padding: 54px 64px; box-shadow: 0 24px 80px rgba(15, 23, 42, 0.12); }
    .print-actions { position: sticky; top: 0; z-index: 5; background: #0f172a; color: #fff; padding: 12px 18px; display: flex; justify-content: center; gap: 12px; }
    .print-actions a, .print-actions button { border: 0; border-radius: 8px; padding: 10px 14px; font-weight: 700; cursor: pointer; text-decoration: none; }
    .print-actions button { background: #2563eb; color: #fff; }
    .print-actions a { background: #fff; color: #0f172a; }
    .cover { min-height: 440px; display: flex; flex-direction: column; justify-content: center; border-bottom: 4px solid #1d4ed8; margin-bottom: 28px; }
    .eyebrow { color: #2563eb; text-transform: uppercase; letter-spacing: 0.16em; font-size: 12px; font-weight: 800; }
    h1 { font-size: 42px; line-height: 1.08; margin: 14px 0 18px; color: #0f172a; }
    h2 { margin: 34px 0 12px; padding-bottom: 8px; border-bottom: 2px solid #e5e7eb; color: #0f172a; font-size: 22px; }
    h3 { margin: 24px 0 10px; color: #1e293b; font-size: 17px; }
    p { margin: 0 0 12px; }
    .meta { color: #475569; font-size: 14px; }
    .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin: 18px 0 22px; }
    .kpi { border: 1px solid #dbe3ef; border-radius: 12px; padding: 14px; background: #f8fafc; }
    .kpi span { display: block; color: #64748b; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; }
    .kpi strong { display: block; margin-top: 6px; color: #0f172a; font-size: 24px; }
    .note-list { margin: 10px 0 0 18px; padding: 0; }
    .note-list li { margin: 7px 0; }
    section { break-inside: auto; page-break-inside: auto; }
    table { width: 100%; border-collapse: collapse; margin: 12px 0 18px; break-inside: auto; page-break-inside: auto; }
    th { background: #eef2ff; color: #334155; font-size: 11px; text-transform: uppercase; letter-spacing: 0.06em; text-align: left; }
    th, td { border: 1px solid #dbe3ef; padding: 7px 9px; vertical-align: top; font-size: 11.5px; }
    thead { display: table-header-group; }
    tr { break-inside: auto; page-break-inside: auto; }
    .section-break { page-break-before: auto; break-before: auto; }
    .job-block { break-inside: auto; page-break-inside: auto; margin-bottom: 14px; }
    .job-block h3 { break-after: avoid; page-break-after: avoid; }
    .small { color: #64748b; font-size: 12px; }
    .status { display: inline-block; border-radius: 999px; padding: 3px 8px; background: #e0f2fe; color: #075985; font-size: 10px; font-weight: 800; text-transform: uppercase; }
    @media print {
      body { background: #fff; }
      .print-actions { display: none; }
      .report-page { max-width: none; padding: 0; box-shadow: none; }
      .cover { min-height: 70vh; }
      @page { margin: 18mm; }
    }
  </style>
</head>
<body>
  <div class="print-actions">
    <button onclick="window.print()">Print Complete Report</button>
    <a href="reports.php?start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>">Back to Analytics</a>
  </div>
  <main class="report-page">
    <section class="cover">
      <div class="eyebrow">HireLock Master Recruitment Report</div>
      <h1><?= htmlspecialchars($company_name) ?><br>Recruitment Analytics and Workforce Hiring Report</h1>
      <p class="meta">Prepared for HR and management review by <?= htmlspecialchars($hr_name) ?>.</p>
      <p class="meta">Generated on <?= date('F d, Y') ?>. Reporting scope: <?= ($start_date !== '' && $end_date !== '') ? "from " . date('M d, Y', strtotime($start_date)) . " to " . date('M d, Y', strtotime($end_date)) : "all available job postings and application records for this company." ?></p>
    </section>

    <section>
      <h2>Executive Summary</h2>
      <p>This report consolidates recruitment volume, hiring pipeline movement, role-level performance, AI screening quality, review progress, and the complete master candidate log into one printable management document.</p>
      <div class="grid">
        <div class="kpi"><span>Report Health</span><strong><?= htmlspecialchars($report_health) ?></strong></div>
        <div class="kpi"><span>Total Jobs</span><strong><?= $total_jobs ?></strong></div>
        <div class="kpi"><span>Total Candidates</span><strong><?= $total_applicants ?></strong></div>
        <div class="kpi"><span>Hire Conversion</span><strong><?= $hired_rate ?>%</strong></div>
        <div class="kpi"><span>Review Progress</span><strong><?= $review_progress_rate ?>%</strong></div>
        <div class="kpi"><span>Avg Time to Hire</span><strong><?= $avg_time_to_hire ?> days</strong></div>
        <div class="kpi"><span>AI Score Coverage</span><strong><?= $score_coverage_rate ?>%</strong></div>
        <div class="kpi"><span>Closing Soon</span><strong><?= $closing_soon_count ?></strong></div>
      </div>
      <h3>Key Findings</h3>
      <ul class="note-list">
        <?php foreach ($executive_insights as $insight): ?>
          <li><?= htmlspecialchars($insight) ?></li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section>
      <h2>Methodology and Metric Definitions</h2>
      <table>
        <tr><th>Metric</th><th>Purpose</th><th>Calculation / Data Source</th></tr>
        <tr>
          <td><strong>Review Progress</strong></td>
          <td>Shows how much of the candidate pipeline has moved beyond the initial unreviewed state. It helps HR and managers see whether candidates are being actioned or left pending.</td>
          <td>(Reviewed + Shortlisted + Hired + Rejected) / Total Candidates. Source: <code>applications.status</code> joined to company jobs in <code>job_postings</code>.</td>
        </tr>
        <tr>
          <td><strong>Hire Conversion</strong></td>
          <td>Measures hiring yield from the candidate pool.</td>
          <td>Hired Candidates / Total Candidates. Source: <code>applications.status = hired</code>.</td>
        </tr>
        <tr>
          <td><strong>Time to Hire</strong></td>
          <td>Approximates hiring speed from candidate application date to the current reporting date for hired candidates.</td>
          <td>Average DATEDIFF(NOW(), application created date) for hired applications.</td>
        </tr>
        <tr>
          <td><strong>AI Score Coverage</strong></td>
          <td>Checks whether candidate records have enough AI screening data for reliable reporting.</td>
          <td>Candidates with non-empty <code>match_score</code> / Total Candidates.</td>
        </tr>
      </table>
    </section>

    <section>
      <h2>Hiring Pipeline</h2>
      <table>
        <tr><th>Pipeline Stage</th><th>Candidate Count</th><th>Share of Pipeline</th></tr>
        <?php foreach ($statuses as $status): ?>
          <?php $stage_pct = $total_applicants > 0 ? round(($pipeline[$status] / $total_applicants) * 100, 1) : 0; ?>
          <tr>
            <td><?= htmlspecialchars($status_labels[$status]) ?></td>
            <td><?= number_format($pipeline[$status]) ?></td>
            <td><?= $stage_pct ?>%</td>
          </tr>
        <?php endforeach; ?>
      </table>
    </section>

    <section class="section-break">
      <h2>Manager Action Register</h2>
      <table>
        <tr><th>Role</th><th>Category / Location</th><th>Days Open</th><th>Applicants</th><th>Pending Review</th><th>Closing Date</th></tr>
        <?php if(empty($roles_needing_attention)): ?>
          <tr><td colspan="6">No active roles require immediate attention.</td></tr>
        <?php else: ?>
          <?php foreach ($roles_needing_attention as $role): ?>
            <tr>
              <td><strong><?= htmlspecialchars($role['job_title']) ?></strong><br><span class="status"><?= htmlspecialchars($role['status']) ?></span></td>
              <td><?= htmlspecialchars($role['job_category'] ?? 'Uncategorized') ?><br><span class="small"><?= htmlspecialchars($role['location'] ?? 'Location not set') ?></span></td>
              <td><?= (int)$role['days_open'] ?></td>
              <td><?= (int)$role['app_count'] ?></td>
              <td><?= (int)$role['pending_count'] ?></td>
              <td><?= $role['closing_date'] ? date('M d, Y', strtotime($role['closing_date'])) : 'Not set' ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </table>
    </section>

    <section>
      <h2>Job Performance Summary</h2>
      <table>
        <tr><th>Job Title</th><th>Category</th><th>Location</th><th>Status</th><th>Views</th><th>Applicants</th></tr>
        <?php foreach ($top_jobs as $job): ?>
          <tr>
            <td><?= htmlspecialchars($job['job_title']) ?></td>
            <td><?= htmlspecialchars($job['job_category'] ?? 'Uncategorized') ?></td>
            <td><?= htmlspecialchars($job['location'] ?? 'Location not set') ?></td>
            <td><?= htmlspecialchars(strtoupper($job['status'])) ?></td>
            <td><?= (int)$job['views_count'] ?></td>
            <td><?= (int)$job['app_count'] ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </section>

    <section>
      <h2>AI Quality and Rejection Analysis</h2>
      <table>
        <tr><th>Score Band</th><th>Candidate Count</th></tr>
        <?php foreach ($score_distribution as $band => $count): ?>
          <tr><td><?= htmlspecialchars($band) ?></td><td><?= (int)$count ?></td></tr>
        <?php endforeach; ?>
      </table>
      <table>
        <tr><th>Role</th><th>Rejected Candidates</th></tr>
        <?php if(empty($rejection_by_job)): ?>
          <tr><td colspan="2">No rejected candidates recorded.</td></tr>
        <?php else: ?>
          <?php foreach ($rejection_by_job as $rej): ?>
            <tr><td><?= htmlspecialchars($rej['job_title']) ?></td><td><?= (int)$rej['reject_count'] ?></td></tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </table>
    </section>

    <section class="section-break">
      <h2>Complete Master Data Log</h2>
      <?php if(empty($master_report)): ?>
        <p>No job or candidate records are available for this company.</p>
      <?php else: ?>
        <?php foreach ($master_report as $job_data): ?>
          <div class="job-block">
          <h3><?= htmlspecialchars($job_data['job_title']) ?></h3>
          <p class="small">
            Status: <?= htmlspecialchars(strtoupper($job_data['job_status'])) ?> |
            Category: <?= htmlspecialchars($job_data['job_category'] ?? 'Uncategorized') ?> |
            Location: <?= htmlspecialchars($job_data['location'] ?? 'Location not set') ?> |
            Posted: <?= date('M d, Y', strtotime($job_data['job_created'])) ?> |
            Closing: <?= $job_data['closing_date'] ? date('M d, Y', strtotime($job_data['closing_date'])) : 'Not set' ?>
          </p>
          <table>
            <tr><th>Candidate</th><th>Email</th><th>Experience</th><th>Expected Salary</th><th>AI Score</th><th>Status</th><th>Applied</th></tr>
            <?php if(empty($job_data['candidates'])): ?>
              <tr><td colspan="7">No applicants recorded for this job.</td></tr>
            <?php else: ?>
              <?php foreach ($job_data['candidates'] as $cand): ?>
                <tr>
                  <td><?= htmlspecialchars($cand['candidate_name']) ?></td>
                  <td><?= htmlspecialchars($cand['candidate_email']) ?></td>
                  <td><?= $cand['experience_years'] !== null ? htmlspecialchars($cand['experience_years']) . ' years' : '-' ?></td>
                  <td><?= htmlspecialchars($cand['expected_salary'] ?? '-') ?></td>
                  <td><?= $cand['match_score'] !== null ? htmlspecialchars($cand['match_score']) . '%' : '-' ?></td>
                  <td><?= htmlspecialchars(strtoupper($cand['app_status'])) ?></td>
                  <td><?= $cand['app_created_at'] ? date('M d, Y', strtotime($cand['app_created_at'])) : '-' ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </table>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>
<?php
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Enterprise Analytics | HIRELOCK</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/landing.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  
  <style>
    /* Funnel Styling */
    .funnel-stage { display: flex; align-items: center; margin-bottom: 1.25rem; }
    .funnel-bar-bg { flex-grow: 1; height: 1.75rem; background: #f1f5f9; border-radius: 999px; position: relative; border: 1px solid #e2e8f0; margin: 0 1.5rem; }
    .funnel-bar-fill { height: 100%; border-radius: 999px; transition: width 1s ease; }
    .funnel-label { width: 120px; font-weight: 700; font-size: 0.85rem; color: #475569; display: flex; align-items: center; gap: 8px;}
    .funnel-value { width: 40px; font-weight: 800; font-size: 1rem; color: #0f172a; text-align: right; }
    
    .table-header { font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; font-weight: 800; color: #64748b; background-color: #f8fafc; padding: 1rem; border-bottom: 2px solid #e2e8f0; }
    .table-cell { padding: 1rem; border-bottom: 1px solid #f1f5f9; font-size: 0.875rem; font-weight: 500; }

    /* Custom Tabs */
    .enterprise-tabs { gap: 0.35rem; padding-top: 0.25rem; }
    .tab-btn {
      min-height: 3.5rem;
      padding: 0.9rem 1.35rem;
      font-weight: 800;
      font-size: 0.875rem;
      color: #64748b;
      border: 0;
      border-bottom: 3px solid transparent;
      border-radius: 12px 12px 0 0;
      transition: color 0.2s ease, background-color 0.2s ease, border-color 0.2s ease;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 0.5rem;
      white-space: nowrap;
    }
    .tab-btn:hover { color: #2563eb; background: #eff6ff; border-bottom-color: #bfdbfe; }
    .tab-btn.active { color: #2563eb; background: #ffffff; border-bottom-color: #2563eb; box-shadow: 0 10px 22px rgba(37, 99, 235, 0.06); }
    .tab-content { display: none; animation: fadeIn 0.3s ease; }
    .tab-content.active { display: block; }
    
    @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

    .gradient-text {
      background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }

    .reports-shell {
      width: 100%;
      max-width: 1520px;
      margin-inline: auto;
    }

    .report-filter {
      gap: 0.5rem;
    }

    .report-filter-item {
      min-height: 2.5rem;
    }

    .decision-card {
      border: 1px solid #e2e8f0;
      background: rgba(255, 255, 255, 0.92);
      border-radius: 18px;
      box-shadow: 0 18px 40px rgba(15, 23, 42, 0.06);
    }

    .metric-label {
      color: #64748b;
      font-size: 0.72rem;
      font-weight: 800;
      letter-spacing: 0.08em;
      text-transform: uppercase;
    }

    .insight-row {
      display: flex;
      gap: 0.75rem;
      align-items: flex-start;
      color: #334155;
      font-size: 0.9rem;
      font-weight: 600;
      line-height: 1.5;
    }

    .insight-row i {
      margin-top: 0.2rem;
      color: #2563eb;
    }

    @media print {
        .sidebar, .nav-item, .print-hide, button { display: none !important; }
        .main-content { margin-left: 0 !important; width: 100% !important; padding: 0 !important; }
        .glass-card { break-inside: avoid; border: 1px solid #ccc; box-shadow: none; margin-bottom: 2rem; }
        .tab-content { display: block !important; } /* Force all tabs to show on print */
        body { background: white; }
    }

    @media (max-width: 640px) {
        .tab-btn { padding: 0.875rem 1rem; white-space: nowrap; }
        .report-filter { align-items: stretch; }
        .report-filter-item { width: 100%; border-right: 0 !important; }
        .report-generated { width: 100%; margin-left: 0 !important; padding-block: 0.75rem; }
        .funnel-stage { align-items: flex-start; flex-direction: column; gap: 0.5rem; }
        .funnel-label, .funnel-value { width: 100%; text-align: left; }
        .funnel-bar-bg { width: 100%; margin: 0; }
    }
  </style>
</head>
<body class="antialiased text-slate-900 overflow-x-hidden bg-slate-50">

  <!-- Sidebar -->
  <div class="sidebar">
    <!-- Logo -->
    <div class="p-6 border-b border-slate-200/60">
      <a href="#" class="header-logo">
        <div class="logo-icon animate-pulse-glow">
          <div class="logo-icon-inner">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M12 2L3 7V17C3 21.5 6.5 24 12 24C17.5 24 21 21.5 21 17V7L12 2Z" fill="url(#logoGradient)"/>
              <path d="M8 10H16V12H8V10ZM8 14H14V16H8V14Z" fill="white"/>
              <defs>
                <linearGradient id="logoGradient" x1="0%" y1="0%" x2="100%" y2="100%">
                  <stop offset="0%" stop-color="#2563eb"/>
                  <stop offset="100%" stop-color="#4f46e5"/>
                </linearGradient>
              </defs>
            </svg>
          </div>
        </div>
        <span class="logo-text">HIRE<span>LOCK</span></span>
      </a>
    </div>

    <!-- Navigation -->
    <?php
// Inject stats for menu
$stats_job_count = $conn->query("SELECT COUNT(*) FROM job_postings WHERE company_id = " . (int)$company_id)->fetch_row()[0] ?? 0;
$stats_app_count = $conn->query("SELECT COUNT(DISTINCT a.id) FROM applications a JOIN job_postings j ON a.job_id = j.id WHERE j.company_id = " . (int)$company_id)->fetch_row()[0] ?? 0;
?>
    <nav class="p-6 space-y-2">
      <a href="hr_dashboard.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-chart-line w-5"></i>
        <span>Dashboard</span>
      </a>
      <a href="job_postings.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-briefcase w-5"></i>
        <span>Job Postings</span>
        <?php if ($stats_job_count > 0): ?>
          <span class="ml-auto bg-blue-100 text-blue-800 text-xs font-bold px-2 py-1 rounded-full"><?= $stats_job_count ?></span>
        <?php endif; ?>
      </a>
      <a href="candidates.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-users w-5"></i>
        <span>Candidates</span>
        <?php if ($stats_app_count > 0): ?>
          <span class="ml-auto bg-green-100 text-green-800 text-xs font-bold px-2 py-1 rounded-full"><?= $stats_app_count ?></span>
        <?php endif; ?>
      </a>
      <a href="reports.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl text-blue-700 font-medium" style="background: linear-gradient(to right, #eff6ff, rgba(219, 234, 254, 0.5));">
        <i class="fas fa-chart-bar w-5"></i>
        <span>Reports</span>
      </a>
      <a href="company_profile.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-building w-5"></i>
        <span>Company Profile</span>
      </a>
      <a href="account_settings.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-cog w-5"></i>
        <span>Settings</span>
      </a>
    </nav>

    <!-- User Profile -->
    <div class="absolute bottom-0 left-0 right-0 p-6 border-t border-slate-200/60">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-green-500 to-emerald-500 flex items-center justify-center">
          <span class="text-white font-bold"><?= strtoupper(substr($hr_name ?? 'H', 0, 1)) ?></span>
        </div>
        <div class="flex-1 min-w-0">
          <p class="font-medium text-slate-900 truncate"><?= htmlspecialchars($hr_name) ?></p>
          <p class="text-sm text-slate-500 truncate"><?= htmlspecialchars($company_name) ?></p>
        </div>
        <a href="../logout.php" class="p-2 text-slate-400 hover:text-red-500 transition-colors" title="Logout">
          <i class="fas fa-sign-out-alt"></i>
        </a>
      </div>
    </div>
  </div>

  <div class="main-content">
    <!-- Mobile Header -->
    <div class="lg:hidden p-4 border-b border-slate-200/60 bg-white">
      <div class="flex items-center justify-between">
        <button id="menuToggle" class="p-2 text-slate-700">
          <i class="fas fa-bars text-xl"></i>
        </button>
        <a href="#" class="header-logo">
          <span class="logo-text">HIRE<span>LOCK</span></span>
        </a>
        <div class="w-10"></div>
      </div>
    </div>
    <div class="reports-shell p-6 lg:p-10">
      
      <!-- Header -->
      <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-6">
        <div>
          <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mb-2">
            Reporting & <span class="gradient-text">Analytics</span>
          </h1>
          <p class="text-slate-600">Enterprise data breakdown for <?= htmlspecialchars($company_name) ?>.</p>
        </div>
        <div class="flex items-center gap-3">
          <a href="reports.php?print_report=1<?= $query_suffix ?>" target="_blank" class="px-6 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl font-bold hover:bg-slate-50 hover:text-blue-600 transition-all flex items-center gap-2 shadow-sm">
             <i class="fas fa-print"></i> Print Report
          </a>
          <a href="reports.php?export_csv=1<?= $query_suffix ?>" class="cursor-pointer px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
             <i class="fas fa-file-csv mr-2"></i> Export CSV Raw Data
          </a>
        </div>
      </div>

        <!-- Real Date Filter Bar -->
        <form method="GET" action="reports.php" class="glass-card p-4 bg-white border border-slate-200/80 rounded-2xl shadow-sm mb-8 print-hide">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3">
              <div class="flex items-center gap-2">
                <label for="start_date" class="text-xs font-bold text-slate-500 uppercase tracking-wider">From</label>
                <input type="date" id="start_date" name="start_date" value="<?= htmlspecialchars($start_date) ?>" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-700 focus:outline-none focus:border-blue-500 transition-all">
              </div>
              <div class="flex items-center gap-2">
                <label for="end_date" class="text-xs font-bold text-slate-500 uppercase tracking-wider">To</label>
                <input type="date" id="end_date" name="end_date" value="<?= htmlspecialchars($end_date) ?>" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-700 focus:outline-none focus:border-blue-500 transition-all">
              </div>
              <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-sm font-bold transition-all flex items-center gap-2 shadow-sm">
                <i class="fas fa-filter"></i> Apply Filter
              </button>
              <a href="reports.php" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-sm font-bold transition-all">
                Reset
              </a>
            </div>
            
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-xs font-bold text-slate-400 uppercase tracking-wider mr-1">Presets:</span>
              <button type="button" onclick="setPreset('today')" class="px-3 py-1.5 bg-slate-100 hover:bg-blue-50 hover:text-blue-600 rounded-lg text-xs font-bold text-slate-600 transition-all">Today</button>
              <button type="button" onclick="setPreset('this_month')" class="px-3 py-1.5 bg-slate-100 hover:bg-blue-50 hover:text-blue-600 rounded-lg text-xs font-bold text-slate-600 transition-all">This Month</button>
              <button type="button" onclick="setPreset('last_month')" class="px-3 py-1.5 bg-slate-100 hover:bg-blue-50 hover:text-blue-600 rounded-lg text-xs font-bold text-slate-600 transition-all">Last Month</button>
              <button type="button" onclick="setPreset('last_30')" class="px-3 py-1.5 bg-slate-100 hover:bg-blue-50 hover:text-blue-600 rounded-lg text-xs font-bold text-slate-600 transition-all">Last 30 Days</button>
              <button type="button" onclick="setPreset('all_time')" class="px-3 py-1.5 bg-slate-100 hover:bg-blue-50 hover:text-blue-600 rounded-lg text-xs font-bold text-slate-600 transition-all">All Time</button>
            </div>
          </div>
        </form>

      <!-- Executive Summary -->
      <section class="grid grid-cols-1 xl:grid-cols-3 gap-6 my-8">
        <div class="decision-card p-6 xl:col-span-2">
          <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-6">
            <div>
              <p class="metric-label mb-2">Management Summary</p>
              <h2 class="text-2xl font-black text-slate-900">Hiring report health: <span class="text-<?= $report_health_tone ?>-600"><?= $report_health ?></span></h2>
              <p class="text-sm text-slate-500 mt-2">Snapshot of recruitment volume, pipeline movement, decision speed, and data quality for <?= htmlspecialchars($company_name) ?>.</p>
            </div>
            <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-<?= $report_health_tone ?>-50 text-<?= $report_health_tone ?>-700 text-xs font-black uppercase tracking-wide">
              <i class="fas fa-circle text-[8px]"></i><?= $report_health ?>
            </span>
          </div>

          <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-4">
              <div class="metric-label">Open Roles</div>
              <div class="text-3xl font-black text-slate-900 mt-2"><?= $active_jobs ?></div>
              <div class="text-xs font-bold text-slate-400 mt-1"><?= $draft_jobs ?> draft, <?= $closed_jobs ?> closed</div>
            </div>
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-4">
              <div class="metric-label flex items-center gap-2">Review Progress
                <span title="Reviewed, shortlisted, hired, and rejected candidates divided by total candidates. Source: applications.status." class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-blue-100 text-blue-700 text-[10px]">i</span>
              </div>
              <div class="text-3xl font-black text-blue-600 mt-2"><?= $review_progress_rate ?><span class="text-base">%</span></div>
              <div class="text-xs font-bold text-slate-400 mt-1"><?= $reviewed_or_beyond ?> actioned, <?= $unreviewed_count ?> pending</div>
            </div>
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-4">
              <div class="metric-label">Hire Conversion</div>
              <div class="text-3xl font-black text-emerald-600 mt-2"><?= $hired_rate ?><span class="text-base">%</span></div>
              <div class="text-xs font-bold text-slate-400 mt-1"><?= $pipeline['hired'] ?> hired from <?= $total_applicants ?> candidates</div>
            </div>
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-4">
              <div class="metric-label">Quality Pool</div>
              <div class="text-3xl font-black text-indigo-600 mt-2"><?= $quality_candidate_rate ?><span class="text-base">%</span></div>
              <div class="text-xs font-bold text-slate-400 mt-1"><?= $high_match_count ?> good/excellent AI matches</div>
            </div>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <?php foreach ($executive_insights as $insight): ?>
              <div class="insight-row">
                <i class="fas fa-circle-check"></i>
                <span><?= htmlspecialchars($insight) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="decision-card p-6">
          <p class="metric-label mb-2">Manager Decision Cues</p>
          <h3 class="text-xl font-black text-slate-900 mb-5">Where to act next</h3>
          <div class="space-y-4">
            <div class="flex items-center justify-between gap-4">
              <span class="text-sm font-bold text-slate-600">Avg applicants per job</span>
              <span class="text-lg font-black text-slate-900"><?= $avg_applicants_per_job ?></span>
            </div>
            <div class="flex items-center justify-between gap-4">
              <span class="text-sm font-bold text-slate-600">Application conversion</span>
              <span class="text-lg font-black text-slate-900"><?= $view_to_apply_rate ?>%</span>
            </div>
            <div class="flex items-center justify-between gap-4">
              <span class="text-sm font-bold text-slate-600">Closing within 14 days</span>
              <span class="text-lg font-black text-amber-600"><?= $closing_soon_count ?></span>
            </div>
            <div class="flex items-center justify-between gap-4">
              <span class="text-sm font-bold text-slate-600">Overdue active roles</span>
              <span class="text-lg font-black text-red-600"><?= $overdue_active_count ?></span>
            </div>
            <div class="flex items-center justify-between gap-4">
              <span class="text-sm font-bold text-slate-600">AI score coverage</span>
              <span class="text-lg font-black text-indigo-600"><?= $score_coverage_rate ?>%</span>
            </div>
          </div>
        </div>
      </section>

      <!-- Enterprise Navigation Tabs -->
      <div class="enterprise-tabs flex overflow-x-auto border-b border-slate-200 print-hide hide-scroll" style="margin-bottom: 3rem;">
          <div class="tab-btn active" onclick="switchTab('overview', this)"><i class="fas fa-home"></i> Pipeline Overview</div>
          <div class="tab-btn" onclick="switchTab('jobs', this)"><i class="fas fa-briefcase"></i> Job Performance</div>
          <div class="tab-btn" onclick="switchTab('ai', this)"><i class="fas fa-robot"></i> AI Quality Index</div>
          <div class="tab-btn" onclick="switchTab('master', this)"><i class="fas fa-database"></i> Master Log</div>
      </div>

      <!-- ==========================================
           TAB 1: OVERVIEW & PIPELINE
      ========================================== -->
      <div id="tab-overview" class="tab-content active">
          <!-- Key Metrics -->
          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-8" style="margin-bottom: 3rem;">
            <div class="stat-card glass-card p-6 border-t-4 border-t-blue-500">
              <div class="text-sm font-bold text-slate-500 mb-2 uppercase tracking-wide">Candidate Pipeline</div>
              <div class="text-4xl font-black text-slate-900"><?= $total_applicants ?></div>
              <div class="text-xs font-bold text-slate-400 mt-2"><?= $avg_applicants_per_job ?> applicants per job</div>
            </div>
            <div class="stat-card glass-card p-6 border-t-4 border-t-purple-500">
              <div class="text-sm font-bold text-slate-500 mb-2 uppercase tracking-wide">Shortlisted</div>
              <div class="text-4xl font-black text-slate-900"><?= $pipeline['shortlisted'] ?></div>
              <div class="text-xs font-bold text-slate-400 mt-2"><?= $shortlist_rate ?>% shortlist rate</div>
            </div>
            <div class="stat-card glass-card p-6 border-t-4 border-t-emerald-500">
              <div class="text-sm font-bold text-slate-500 mb-2 uppercase tracking-wide">Total Hired</div>
              <div class="text-4xl font-black text-slate-900"><?= $pipeline['hired'] ?></div>
              <div class="text-xs font-bold text-slate-400 mt-2"><?= $hired_rate ?>% conversion</div>
            </div>
            <div class="stat-card glass-card p-6 border-t-4 border-t-amber-500">
              <div class="text-sm font-bold text-slate-500 mb-2 uppercase tracking-wide">Avg Time to Hire</div>
              <div class="text-4xl font-black text-slate-900"><?= $avg_time_to_hire ?><span class="text-lg text-slate-400 ml-1">days</span></div>
              <div class="text-xs font-bold text-slate-400 mt-2">Application to hired status</div>
            </div>
            <div class="stat-card glass-card p-6 border-t-4 border-t-red-500">
              <div class="text-sm font-bold text-slate-500 mb-2 uppercase tracking-wide">Review Backlog</div>
              <div class="text-4xl font-black text-slate-900"><?= $unreviewed_count ?></div>
              <div class="text-xs font-bold text-slate-400 mt-2"><?= $blacklisted_count ?> DNH records monitored</div>
            </div>
          </div>

          <div class="grid grid-cols-1 xl:grid-cols-2 gap-8" style="margin-bottom: 3rem;">
            <!-- Funnel -->
            <div class="glass-card p-8">
              <h3 class="text-xl font-black text-slate-900 mb-2">Global Hiring Funnel</h3>
              <p class="text-sm font-medium text-slate-500 mb-8">End-to-end candidate drop-off metrics across all departments.</p>
              <div class="mt-4">
                <?php 
                  $max_funnel = $total_applicants > 0 ? $total_applicants : 1; 
                  $funnel_config = [
                      'pending' => ['label' => 'Applied', 'color' => '#cbd5e1', 'icon' => 'fa-inbox'],
                      'reviewed' => ['label' => 'Screening', 'color' => '#60a5fa', 'icon' => 'fa-eye'],
                      'shortlisted' => ['label' => 'Interview', 'color' => '#a78bfa', 'icon' => 'fa-comments'],
                      'hired' => ['label' => 'Hired', 'color' => '#10b981', 'icon' => 'fa-check-circle'],
                      'rejected' => ['label' => 'Rejected', 'color' => '#f43f5e', 'icon' => 'fa-times-circle']
                  ];
                ?>
                <?php foreach ($statuses as $status): ?>
                    <?php 
                        $pct = round(($pipeline[$status] / $max_funnel) * 100); 
                        $conf = $funnel_config[$status];
                    ?>
                    <div class="funnel-stage">
                      <div class="funnel-label"><i class="fas <?= $conf['icon'] ?> text-slate-400 w-5 text-center"></i> <?= $conf['label'] ?></div>
                      <div class="funnel-bar-bg">
                        <div class="funnel-bar-fill" style="width: <?= max($pct, 1) ?>%; background: <?= $conf['color'] ?>;"></div>
                      </div>
                      <div class="funnel-value"><?= number_format($pipeline[$status]) ?></div>
                    </div>
                <?php endforeach; ?>
              </div>
            </div>

            <!-- Chart -->
            <div class="glass-card p-8">
              <h3 class="text-xl font-black text-slate-900 mb-2">Application Velocity</h3>
              <p class="text-sm font-medium text-slate-500 mb-4">Historical application volume over the last 6 months.</p>
              <div class="chart-container" style="height: 320px;">
                <canvas id="trendChart"></canvas>
              </div>
            </div>
          </div>

          <div class="glass-card overflow-hidden" style="margin-bottom: 3rem;">
            <div class="p-6 border-b border-slate-100 bg-white flex flex-col md:flex-row md:items-center justify-between gap-3">
              <div>
                <h3 class="text-xl font-black text-slate-900">Roles Needing Attention</h3>
                <p class="text-sm font-medium text-slate-500">Manager-facing queue of open requisitions with low volume, pending review, or date risk.</p>
              </div>
              <span class="text-xs font-black uppercase tracking-widest text-slate-400"><?= count($roles_needing_attention) ?> monitored roles</span>
            </div>
            <?php if(empty($roles_needing_attention)): ?>
              <div class="p-8 text-center text-slate-500 font-bold">No active roles require immediate attention.</div>
            <?php else: ?>
              <div class="overflow-x-auto">
                <table class="w-full text-left">
                  <thead>
                    <tr>
                      <th class="table-header">Role</th>
                      <th class="table-header">Category / Location</th>
                      <th class="table-header text-center">Days Open</th>
                      <th class="table-header text-center">Applicants</th>
                      <th class="table-header text-center">Pending</th>
                      <th class="table-header text-right">Signal</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($roles_needing_attention as $role): ?>
                      <?php
                        $signal = 'On track';
                        $signal_color = 'emerald';
                        if (!empty($role['closing_date']) && strtotime($role['closing_date']) < strtotime(date('Y-m-d'))) {
                            $signal = 'Closing overdue';
                            $signal_color = 'red';
                        } elseif ((int)$role['app_count'] === 0) {
                            $signal = 'Needs sourcing';
                            $signal_color = 'amber';
                        } elseif ((int)$role['pending_count'] > 0) {
                            $signal = 'Review pending';
                            $signal_color = 'blue';
                        }
                      ?>
                      <tr class="hover:bg-slate-50">
                        <td class="table-cell">
                          <p class="font-black text-slate-900"><?= htmlspecialchars($role['job_title']) ?></p>
                          <p class="text-xs text-slate-400 mt-1"><?= $role['closing_date'] ? 'Closes ' . date('M d, Y', strtotime($role['closing_date'])) : 'No closing date set' ?></p>
                        </td>
                        <td class="table-cell text-slate-600">
                          <?= htmlspecialchars($role['job_category'] ?? 'Uncategorized') ?><br>
                          <span class="text-xs text-slate-400"><?= htmlspecialchars($role['location'] ?? 'Location not set') ?></span>
                        </td>
                        <td class="table-cell text-center font-black text-slate-900"><?= (int)$role['days_open'] ?></td>
                        <td class="table-cell text-center font-black text-blue-600"><?= (int)$role['app_count'] ?></td>
                        <td class="table-cell text-center font-black text-amber-600"><?= (int)$role['pending_count'] ?></td>
                        <td class="table-cell text-right">
                          <span class="bg-<?= $signal_color ?>-100 text-<?= $signal_color ?>-700 text-[10px] font-black px-2 py-1 rounded uppercase"><?= $signal ?></span>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
      </div>

      <!-- ==========================================
           TAB 2: JOB PERFORMANCE
      ========================================== -->
      <div id="tab-jobs" class="tab-content">
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
            <!-- Top Jobs -->
            <div class="glass-card p-0 overflow-hidden">
              <div class="p-6 border-b border-slate-100 bg-slate-50">
                <h3 class="text-lg font-black text-slate-900">Highest Volume Requisitions</h3>
                <p class="text-xs font-bold text-slate-500">Jobs driving the most candidate traffic.</p>
              </div>
              <div class="overflow-x-auto">
                <table class="w-full text-left">
                  <thead><tr><th class="table-header">Job Title</th><th class="table-header">Category</th><th class="table-header text-center">Views</th><th class="table-header">Status</th><th class="table-header text-right">Applicants</th></tr></thead>
                  <tbody>
                    <?php if(empty($top_jobs)): ?>
                      <tr><td colspan="5" class="p-8 text-center text-sm font-bold text-slate-400">No job performance data available.</td></tr>
                    <?php else: ?>
                      <?php foreach ($top_jobs as $job): ?>
                      <tr class="hover:bg-slate-50">
                        <td class="table-cell">
                          <p class="font-bold text-slate-800"><?= htmlspecialchars($job['job_title']) ?></p>
                          <p class="text-xs text-slate-400 mt-1"><?= htmlspecialchars($job['location'] ?? 'Location not set') ?></p>
                        </td>
                        <td class="table-cell text-slate-600"><?= htmlspecialchars($job['job_category'] ?? 'Uncategorized') ?></td>
                        <td class="table-cell text-center font-black text-blue-600"><?= (int)$job['views_count'] ?></td>
                        <td class="table-cell"><span class="bg-<?= $job['status'] == 'active' ? 'emerald' : 'slate' ?>-100 text-<?= $job['status'] == 'active' ? 'emerald' : 'slate' ?>-700 text-[10px] font-black px-2 py-1 rounded uppercase"><?= $job['status'] ?></span></td>
                        <td class="table-cell text-right font-black text-slate-900"><?= $job['app_count'] ?></td>
                      </tr>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- Time to Hire by Job -->
            <div class="glass-card p-0 overflow-hidden">
              <div class="p-6 border-b border-slate-100 bg-slate-50">
                <h3 class="text-lg font-black text-slate-900">Time-to-Hire by Role</h3>
                <p class="text-xs font-bold text-slate-500">Average days required to fill specific positions.</p>
              </div>
              <div class="overflow-x-auto">
                <table class="w-full text-left">
                  <thead><tr><th class="table-header">Job Title</th><th class="table-header text-center">Total Placed</th><th class="table-header text-right">Avg. Days</th></tr></thead>
                  <tbody>
                    <?php if(empty($tth_by_job)): ?>
                      <tr><td colspan="3" class="p-8 text-center text-sm font-bold text-slate-400">No hires yet, so time-to-hire by role is not available.</td></tr>
                    <?php else: ?>
                      <?php foreach ($tth_by_job as $tth): ?>
                      <tr class="hover:bg-slate-50">
                        <td class="table-cell font-bold text-slate-800"><?= htmlspecialchars($tth['job_title']) ?></td>
                        <td class="table-cell text-center font-bold text-indigo-600"><?= $tth['hires'] ?></td>
                        <td class="table-cell text-right font-black text-amber-600"><?= round($tth['avg_days']) ?></td>
                      </tr>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
      </div>

      <!-- ==========================================
           TAB 3: AI QUALITY INDEX
      ========================================== -->
      <div id="tab-ai" class="tab-content">
          <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <div class="glass-card p-6">
              <div class="metric-label">AI Score Coverage</div>
              <div class="text-4xl font-black text-indigo-600 mt-2"><?= $score_coverage_rate ?><span class="text-lg">%</span></div>
              <p class="text-xs font-bold text-slate-400 mt-2"><?= $scored_count ?> of <?= $total_applicants ?> candidates have a match score.</p>
            </div>
            <div class="glass-card p-6">
              <div class="metric-label">Quality Candidates</div>
              <div class="text-4xl font-black text-emerald-600 mt-2"><?= $high_match_count ?></div>
              <p class="text-xs font-bold text-slate-400 mt-2">Good or excellent matches ready for recruiter review.</p>
            </div>
            <div class="glass-card p-6">
              <div class="metric-label">Rejection Rate</div>
              <div class="text-4xl font-black text-red-500 mt-2"><?= $rejection_rate ?><span class="text-lg">%</span></div>
              <p class="text-xs font-bold text-slate-400 mt-2">Use with role requirements to detect funnel quality issues.</p>
            </div>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-8">
              <!-- AI Doughnut -->
              <div class="glass-card p-8 flex flex-col items-center justify-center col-span-1">
                  <h3 class="text-xl font-black text-slate-900 mb-6 self-start">Score Distribution</h3>
                  <div class="w-full relative" style="height: 240px;"><canvas id="doughnutChart"></canvas></div>
                  <div class="mt-8 text-center w-full bg-slate-50 p-4 rounded-xl border border-slate-100">
                      <div class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-1">Global AI Average</div>
                      <div class="text-4xl font-black text-blue-600"><?= $avg_match_score ?><span class="text-lg text-blue-300">/100</span></div>
                  </div>
              </div>

              <!-- Rejection Analysis -->
              <div class="glass-card p-0 overflow-hidden col-span-2 flex flex-col">
                  <div class="p-6 border-b border-slate-100 bg-slate-50">
                      <h3 class="text-lg font-black text-slate-900">Rejection Analytics (Drop-off Rate)</h3>
                      <p class="text-xs font-bold text-slate-500">Which roles are experiencing the highest candidate disqualification?</p>
                  </div>
                  <div class="p-8 flex-1">
                      <?php if(empty($rejection_by_job)): ?>
                        <div class="h-full min-h-[180px] flex items-center justify-center text-center text-slate-400 font-bold">No rejected candidates recorded yet.</div>
                      <?php else: ?>
                        <?php foreach ($rejection_by_job as $rej): ?>
                            <?php $pct = round(($rej['reject_count'] / max(1, $pipeline['rejected'])) * 100); ?>
                            <div class="mb-4">
                                <div class="flex justify-between text-sm font-bold text-slate-700 mb-2">
                                    <span><?= htmlspecialchars($rej['job_title']) ?></span>
                                    <span class="text-red-500"><?= $rej['reject_count'] ?> rejected</span>
                                </div>
                                <div class="w-full bg-slate-100 rounded-full h-2">
                                    <div class="bg-red-400 h-2 rounded-full" style="width: <?= $pct ?>%"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                      <?php endif; ?>
                  </div>
              </div>
          </div>
      </div>

      <!-- ==========================================
           TAB 4: MASTER LOG
      ========================================== -->
      <div id="tab-master" class="tab-content">
          <div class="glass-card overflow-hidden">
              <div class="p-6 border-b border-slate-200 bg-slate-800 text-white flex flex-col sm:flex-row justify-between items-center gap-4">
                  <div>
                      <h2 class="text-xl font-black">Comprehensive Master Data Log</h2>
                      <p class="text-xs text-slate-400 mt-1">Complete zero-to-hero breakdown of all candidates across all jobs.</p>
                  </div>
                  <a href="reports.php?export_csv=1<?= $query_suffix ?>" class="px-4 py-2 bg-white text-slate-900 rounded-lg text-sm font-bold shadow hover:bg-slate-100 transition-colors">
                      <i class="fas fa-download mr-1"></i> Download CSV
                  </a>
              </div>

              <div class="p-0">
                <?php if(empty($master_report)): ?>
                    <div class="p-10 text-center text-slate-500 font-bold">No data available.</div>
                <?php else: ?>
                    <?php foreach ($master_report as $job_id => $job_data): ?>
                    <div class="border-b-4 border-slate-200 last:border-0">
                        <div class="bg-slate-100 p-4 px-6 flex justify-between items-center border-b border-slate-200">
                            <div>
                                <h3 class="text-md font-black text-slate-800"><?= htmlspecialchars($job_data['job_title']) ?></h3>
                                <p class="text-xs font-bold text-slate-500">Posted: <?= date('M d, Y', strtotime($job_data['job_created'])) ?></p>
                            </div>
                            <span class="bg-<?= $job_data['job_status'] == 'active' ? 'emerald' : 'slate' ?>-200 text-<?= $job_data['job_status'] == 'active' ? 'emerald' : 'slate' ?>-800 text-[10px] font-black px-2 py-1 rounded uppercase"><?= $job_data['job_status'] ?></span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr>
                                        <th class="table-header">Candidate</th>
                                        <th class="table-header text-center">Exp.</th>
                                        <th class="table-header text-center">AI Score</th>
                                        <th class="table-header text-center">Status</th>
                                        <th class="table-header text-right">Applied</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($job_data['candidates'])): ?>
                                        <tr><td colspan="5" class="p-4 text-center text-sm font-bold text-slate-400">No applicants yet.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($job_data['candidates'] as $cand): ?>
                                        <tr class="hover:bg-slate-50 border-b border-slate-50 last:border-0">
                                            <td class="p-4">
                                                <p class="font-bold text-slate-800 text-sm"><?= htmlspecialchars($cand['candidate_name']) ?></p>
                                                <p class="text-xs text-slate-500"><?= htmlspecialchars($cand['candidate_email']) ?></p>
                                            </td>
                                            <td class="p-4 text-center text-sm font-semibold text-slate-600"><?= $cand['experience_years'] !== null ? $cand['experience_years'].'y' : '-' ?></td>
                                            <td class="p-4 text-center">
                                                <?php if ($cand['match_score']): ?>
                                                    <span class="font-black text-<?= $cand['match_score'] >= 75 ? 'emerald' : ($cand['match_score'] >= 50 ? 'amber' : 'red') ?>-600"><?= $cand['match_score'] ?>%</span>
                                                <?php else: ?>
                                                    <span class="text-xs font-bold text-slate-300">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-4 text-center">
                                                <?php
                                                    $s_color = 'slate';
                                                    if($cand['app_status']=='hired') $s_color='emerald';
                                                    if($cand['app_status']=='shortlisted') $s_color='purple';
                                                    if($cand['app_status']=='rejected') $s_color='red';
                                                    if($cand['app_status']=='reviewed') $s_color='blue';
                                                ?>
                                                <span class="bg-<?= $s_color ?>-100 text-<?= $s_color ?>-800 text-[10px] font-black px-2 py-1 rounded uppercase"><?= $cand['app_status'] ?></span>
                                            </td>
                                            <td class="p-4 text-right text-xs font-bold text-slate-500"><?= date('M d, Y', strtotime($cand['app_created_at'])) ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
              </div>
          </div>
      </div>

    </div>
  </div>

  <script>
    // Tab Switching Logic
    function switchTab(tabId, btnElement) {
        document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
        document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
        document.getElementById('tab-' + tabId).classList.add('active');
        btnElement.classList.add('active');
    }

    // Set Date Presets
    function setPreset(type) {
        const startInput = document.getElementById('start_date');
        const endInput = document.getElementById('end_date');
        const now = new Date();
        
        let startVal = '';
        let endVal = '';
        
        if (type === 'today') {
            const yyyy = now.getFullYear();
            const mm = String(now.getMonth() + 1).padStart(2, '0');
            const dd = String(now.getDate()).padStart(2, '0');
            startVal = `${yyyy}-${mm}-${dd}`;
            endVal = `${yyyy}-${mm}-${dd}`;
        } else if (type === 'this_month') {
            const yyyy = now.getFullYear();
            const mm = String(now.getMonth() + 1).padStart(2, '0');
            startVal = `${yyyy}-${mm}-01`;
            const lastDay = new Date(yyyy, now.getMonth() + 1, 0).getDate();
            endVal = `${yyyy}-${mm}-${String(lastDay).padStart(2, '0')}`;
        } else if (type === 'last_month') {
            const firstOfThisMonth = new Date(now.getFullYear(), now.getMonth(), 1);
            const lastMonthDate = new Date(firstOfThisMonth.getTime() - 1);
            const yyyy = lastMonthDate.getFullYear();
            const mm = String(lastMonthDate.getMonth() + 1).padStart(2, '0');
            startVal = `${yyyy}-${mm}-01`;
            const lastDay = lastMonthDate.getDate();
            endVal = `${yyyy}-${mm}-${String(lastDay).padStart(2, '0')}`;
        } else if (type === 'last_30') {
            const end = new Date();
            const start = new Date(now.getTime() - 30 * 24 * 60 * 60 * 1000);
            
            const syyyy = start.getFullYear();
            const smm = String(start.getMonth() + 1).padStart(2, '0');
            const sdd = String(start.getDate()).padStart(2, '0');
            startVal = `${syyyy}-${smm}-${sdd}`;
            
            const eyyyy = end.getFullYear();
            const emm = String(end.getMonth() + 1).padStart(2, '0');
            const edd = String(end.getDate()).padStart(2, '0');
            endVal = `${eyyyy}-${emm}-${edd}`;
        } else if (type === 'all_time') {
            startVal = '';
            endVal = '';
        }
        
        startInput.value = startVal;
        endInput.value = endVal;
    }

    // Chart Defaults
    Chart.defaults.color = '#64748b';

    // Monthly Trend Chart
    <?php if (!empty($monthly_applications)): ?>
    new Chart(document.getElementById('trendChart').getContext('2d'), {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_column($monthly_applications, 'month')) ?>,
            datasets: [{
                label: 'Applications',
                data: <?= json_encode(array_column($monthly_applications, 'count')) ?>,
                backgroundColor: '#3b82f6',
                borderRadius: 4,
                barThickness: 32
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { backgroundColor: '#1e293b', bodyFont: { weight: 'bold' } } },
            scales: {
                y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { font: { weight: '600' } } },
                x: { grid: { display: false }, ticks: { font: { weight: '600' } } }
            }
        }
    });
    <?php endif; ?>

    // AI Doughnut Chart
    const scoreData = <?= json_encode(array_values($score_distribution)) ?>;
    if (scoreData.some(val => val > 0)) {
        new Chart(document.getElementById('doughnutChart').getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: <?= json_encode(array_keys($score_distribution)) ?>,
                datasets: [{
                    data: scoreData,
                    backgroundColor: ['#10b981', '#3b82f6', '#f59e0b', '#ef4444'],
                    borderWidth: 2, borderColor: '#ffffff',
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false, cutout: '70%',
                plugins: { legend: { display: false } }
            }
        });
    }
  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
