<?php
session_start();
require '../db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$start_date = isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end_date']) ? $_GET['end_date'] : '';
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'overview';
$allowed_tabs = ['overview', 'companies', 'recruitment', 'activity', 'risk'];
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'overview';
}

$start_datetime = $start_date !== '' ? $start_date . ' 00:00:00' : '';
$end_datetime = $end_date !== '' ? $end_date . ' 23:59:59' : '';

if ($start_date !== '' && $end_date !== '') {
    $job_date_cond = " AND j.created_at BETWEEN '$start_datetime' AND '$end_datetime'";
    $job_date_cond_no_alias = " AND created_at BETWEEN '$start_datetime' AND '$end_datetime'";
    $app_date_cond = " AND a.created_at BETWEEN '$start_datetime' AND '$end_datetime'";
    $app_date_cond_no_alias = " AND created_at BETWEEN '$start_datetime' AND '$end_datetime'";
    $company_date_cond_no_alias = " AND created_at BETWEEN '$start_datetime' AND '$end_datetime'";
    $user_date_cond_no_alias = " AND created_at BETWEEN '$start_datetime' AND '$end_datetime'";
    $activity_date_cond_no_alias = " AND created_at BETWEEN '$start_datetime' AND '$end_datetime'";
    $email_date_cond_no_alias = " AND created_at BETWEEN '$start_datetime' AND '$end_datetime'";
} else {
    $job_date_cond = "";
    $job_date_cond_no_alias = "";
    $app_date_cond = "";
    $app_date_cond_no_alias = "";
    $company_date_cond_no_alias = "";
    $user_date_cond_no_alias = "";
    $activity_date_cond_no_alias = "";
    $email_date_cond_no_alias = "";
}

$query_suffix = '';
if ($start_date !== '' && $end_date !== '') {
    $query_suffix = '&start_date=' . urlencode($start_date) . '&end_date=' . urlencode($end_date);
}

function table_exists($conn, $table) {
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
    ");
    $stmt->bind_param("s", $table);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    return ((int)($row[0] ?? 0)) > 0;
}

function scalar($conn, $sql, $types = null, $params = []) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0;
    if ($types) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_row() : null;
    $stmt->close();
    return $row ? $row[0] : 0;
}

function fetch_all($conn, $sql, $types = null, $params = []) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    if ($types) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($res && ($row = $res->fetch_assoc())) $rows[] = $row;
    $stmt->close();
    return $rows;
}

function pct($part, $total, $precision = 1) {
    return $total > 0 ? round(($part / $total) * 100, $precision) : 0;
}

$has_activity = table_exists($conn, 'activity_logs');
$has_email_logs = table_exists($conn, 'email_logs');
$has_access_requests = table_exists($conn, 'access_requests');
$has_credentials = table_exists($conn, 'job_board_credentials');
$admin_name = $_SESSION['name'] ?? 'Admin';
$admin_email = $_SESSION['email'] ?? 'admin@hirelock.com';

if (isset($_GET['export_csv']) && $_GET['export_csv'] == '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=HireLock_Admin_Platform_Report_' . date('Y-m-d') . '.csv');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, [
        'Company ID', 'Company Name', 'Company Email', 'Company Status', 'Industry', 'Company Size',
        'HR Users', 'Job ID', 'Job Title', 'Job Category', 'Job Type', 'Job Status', 'Location',
        'Views', 'Posted Date', 'Closing Date', 'Application ID', 'Candidate Name', 'Candidate Email',
        'Application Status', 'AI Match Score', 'Applied Date'
    ]);

    $stmt = $conn->prepare("
        SELECT c.id AS company_id, c.company_name, c.company_email, c.status AS company_status,
               c.industry, c.company_size,
               COALESCE(hr.hr_users, 0) AS hr_users,
               j.id AS job_id, j.job_title, j.job_category, j.job_type, j.status AS job_status,
               j.location, j.views_count, j.created_at AS job_created_at, j.closing_date,
               a.id AS application_id, a.candidate_name, a.candidate_email,
               a.status AS application_status, a.match_score, a.created_at AS applied_at
        FROM companies c
        LEFT JOIN (
            SELECT company_id, COUNT(*) AS hr_users
            FROM users
            WHERE role = 'hr' AND deleted_at IS NULL $user_date_cond_no_alias
            GROUP BY company_id
        ) hr ON hr.company_id = c.id
        LEFT JOIN job_postings j ON j.company_id = c.id $job_date_cond
        LEFT JOIN applications a ON a.job_id = j.id $app_date_cond
        ORDER BY c.created_at DESC, j.created_at DESC, a.created_at DESC
    ");
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        fputcsv($output, [
            $row['company_id'],
            $row['company_name'],
            $row['company_email'],
            strtoupper($row['company_status'] ?? ''),
            $row['industry'] ?? '',
            $row['company_size'] ?? '',
            $row['hr_users'],
            $row['job_id'] ?? '',
            $row['job_title'] ?? '',
            $row['job_category'] ?? '',
            $row['job_type'] ?? '',
            $row['job_status'] ? strtoupper($row['job_status']) : 'NO JOB',
            $row['location'] ?? '',
            $row['views_count'] ?? 0,
            $row['job_created_at'] ? date('Y-m-d H:i:s', strtotime($row['job_created_at'])) : '',
            $row['closing_date'] ?? '',
            $row['application_id'] ?? '',
            $row['candidate_name'] ?? '',
            $row['candidate_email'] ?? '',
            $row['application_status'] ? strtoupper($row['application_status']) : ($row['job_id'] ? 'NO APPLICANT' : ''),
            $row['match_score'] ?? '',
            $row['applied_at'] ? date('Y-m-d H:i:s', strtotime($row['applied_at'])) : ''
        ]);
    }
    $stmt->close();
    fclose($output);
    exit;
}

$total_users = (int) scalar($conn, "SELECT COUNT(*) FROM users WHERE deleted_at IS NULL$user_date_cond_no_alias");
$admin_users = (int) scalar($conn, "SELECT COUNT(*) FROM users WHERE role = 'admin' AND deleted_at IS NULL$user_date_cond_no_alias");
$hr_users = (int) scalar($conn, "SELECT COUNT(*) FROM users WHERE role = 'hr' AND deleted_at IS NULL$user_date_cond_no_alias");
$active_users = (int) scalar($conn, "SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND COALESCE(is_active, 1) = 1$user_date_cond_no_alias");
$inactive_users = max(0, $total_users - $active_users);

$total_companies = (int) scalar($conn, "SELECT COUNT(*) FROM companies WHERE 1=1$company_date_cond_no_alias");
$approved_companies = (int) scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'approved'$company_date_cond_no_alias");
$pending_companies = (int) scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'pending' AND email_verified_at IS NOT NULL$company_date_cond_no_alias");
$rejected_companies = (int) scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'rejected'$company_date_cond_no_alias");
$approval_rate = pct($approved_companies, $total_companies);

$total_jobs = (int) scalar($conn, "SELECT COUNT(*) FROM job_postings WHERE 1=1$job_date_cond_no_alias");
$active_jobs = (int) scalar($conn, "SELECT COUNT(*) FROM job_postings WHERE status = 'active'$job_date_cond_no_alias");
$closed_jobs = (int) scalar($conn, "SELECT COUNT(*) FROM job_postings WHERE status = 'closed'$job_date_cond_no_alias");
$draft_jobs = (int) scalar($conn, "SELECT COUNT(*) FROM job_postings WHERE status = 'draft'$job_date_cond_no_alias");
$views_total = (int) scalar($conn, "SELECT COALESCE(SUM(views_count), 0) FROM job_postings WHERE 1=1$job_date_cond_no_alias");
$jobs_this_month = (int) scalar($conn, ($start_date !== '' && $end_date !== '') ? "SELECT COUNT(*) FROM job_postings WHERE 1=1$job_date_cond_no_alias" : "SELECT COUNT(*) FROM job_postings WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");

$total_applications = (int) scalar($conn, "SELECT COUNT(*) FROM applications WHERE 1=1$app_date_cond_no_alias");
$pending_applications = (int) scalar($conn, "SELECT COUNT(*) FROM applications WHERE status = 'pending'$app_date_cond_no_alias");
$reviewed_applications = (int) scalar($conn, "SELECT COUNT(*) FROM applications WHERE status = 'reviewed'$app_date_cond_no_alias");
$shortlisted_applications = (int) scalar($conn, "SELECT COUNT(*) FROM applications WHERE status = 'shortlisted'$app_date_cond_no_alias");
$hired_applications = (int) scalar($conn, "SELECT COUNT(*) FROM applications WHERE status = 'hired'$app_date_cond_no_alias");
$rejected_applications = (int) scalar($conn, "SELECT COUNT(*) FROM applications WHERE status = 'rejected'$app_date_cond_no_alias");
$review_progress_rate = pct($reviewed_applications + $shortlisted_applications + $hired_applications + $rejected_applications, $total_applications);
$hire_rate = pct($hired_applications, $total_applications);
$shortlist_rate = pct($shortlisted_applications, $total_applications);
$rejection_rate = pct($rejected_applications, $total_applications);
$view_to_apply_rate = pct($total_applications, $views_total);
$avg_match_score = scalar($conn, "SELECT ROUND(AVG(match_score), 1) FROM applications WHERE match_score IS NOT NULL$app_date_cond_no_alias");
$scored_applications = (int) scalar($conn, "SELECT COUNT(*) FROM applications WHERE match_score IS NOT NULL$app_date_cond_no_alias");
$score_coverage_rate = pct($scored_applications, $total_applications);

$activity_count = $has_activity ? (int) scalar($conn, "SELECT COUNT(*) FROM activity_logs WHERE 1=1$activity_date_cond_no_alias") : 0;
$activity_30d = $has_activity ? (int) scalar($conn, ($start_date !== '' && $end_date !== '') ? "SELECT COUNT(*) FROM activity_logs WHERE 1=1$activity_date_cond_no_alias" : "SELECT COUNT(*) FROM activity_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)") : 0;
$email_sent = $has_email_logs ? (int) scalar($conn, "SELECT COUNT(*) FROM email_logs WHERE status = 'sent'$email_date_cond_no_alias") : 0;
$email_failed = $has_email_logs ? (int) scalar($conn, "SELECT COUNT(*) FROM email_logs WHERE status = 'failed'$email_date_cond_no_alias") : 0;
$credential_companies = $has_credentials ? (int) scalar($conn, "SELECT COUNT(DISTINCT company_id) FROM job_board_credentials WHERE is_active = 1") : 0;
$access_pending = $has_access_requests ? (int) scalar($conn, "SELECT COUNT(*) FROM access_requests WHERE status = 'pending'") : $pending_companies;

$companies_with_jobs = (int) scalar($conn, "SELECT COUNT(DISTINCT company_id) FROM job_postings WHERE company_id IS NOT NULL$job_date_cond_no_alias");
$companies_with_apps = (int) scalar($conn, "
    SELECT COUNT(DISTINCT j.company_id)
    FROM applications a
    JOIN job_postings j ON a.job_id = j.id
    WHERE j.company_id IS NOT NULL$app_date_cond
");
$avg_jobs_per_company = $approved_companies > 0 ? round($total_jobs / $approved_companies, 1) : 0;
$avg_apps_per_job = $total_jobs > 0 ? round($total_applications / $total_jobs, 1) : 0;

$company_status = fetch_all($conn, "SELECT status, COUNT(*) AS count FROM companies WHERE 1=1$company_date_cond_no_alias GROUP BY status ORDER BY count DESC");
$job_status = fetch_all($conn, "SELECT status, COUNT(*) AS count FROM job_postings WHERE 1=1$job_date_cond_no_alias GROUP BY status ORDER BY count DESC");
$application_status = fetch_all($conn, "SELECT status, COUNT(*) AS count FROM applications WHERE 1=1$app_date_cond_no_alias GROUP BY status ORDER BY count DESC");
$job_categories = fetch_all($conn, "
    SELECT COALESCE(NULLIF(job_category, ''), 'Uncategorized') AS label, COUNT(*) AS count
    FROM job_postings
    WHERE 1=1$job_date_cond_no_alias
    GROUP BY COALESCE(NULLIF(job_category, ''), 'Uncategorized')
    ORDER BY count DESC
    LIMIT 8
");
$monthly_jobs_query = "
    SELECT DATE_FORMAT(created_at, '%b %Y') AS month, COUNT(*) AS count
    FROM job_postings
    WHERE 1=1
";
if ($start_date !== '' && $end_date !== '') {
    $monthly_jobs_query .= " AND created_at BETWEEN '$start_datetime' AND '$end_datetime'";
} else {
    $monthly_jobs_query .= " AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)";
}
$monthly_jobs_query .= "
    GROUP BY YEAR(created_at), MONTH(created_at), DATE_FORMAT(created_at, '%b %Y')
    ORDER BY YEAR(created_at), MONTH(created_at)
";
$monthly_jobs = fetch_all($conn, $monthly_jobs_query);

$monthly_apps_query = "
    SELECT DATE_FORMAT(created_at, '%b %Y') AS month, COUNT(*) AS count
    FROM applications
    WHERE 1=1
";
if ($start_date !== '' && $end_date !== '') {
    $monthly_apps_query .= " AND created_at BETWEEN '$start_datetime' AND '$end_datetime'";
} else {
    $monthly_apps_query .= " AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)";
}
$monthly_apps_query .= "
    GROUP BY YEAR(created_at), MONTH(created_at), DATE_FORMAT(created_at, '%b %Y')
    ORDER BY YEAR(created_at), MONTH(created_at)
";
$monthly_applications = fetch_all($conn, $monthly_apps_query);

$total_companies_count = (int) scalar($conn, "SELECT COUNT(*) FROM companies");
$company_limit = 10;
$total_company_pages = ceil($total_companies_count / $company_limit);
$company_page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
if ($total_company_pages > 0) {
    $company_page = min($company_page, $total_company_pages);
}
$company_offset = ($company_page - 1) * $company_limit;

$is_print = isset($_GET['print_report']) && $_GET['print_report'] == '1';
$limit_clause = $is_print ? "" : "LIMIT $company_limit OFFSET $company_offset";

$top_companies = fetch_all($conn, "
    SELECT c.id, c.company_name, c.status, c.industry,
           COALESCE(hr.hr_users, 0) AS hr_users,
           COALESCE(js.job_count, 0) AS job_count,
           COALESCE(app.application_count, 0) AS application_count,
           COALESCE(js.total_views, 0) AS total_views,
           app.avg_score
    FROM companies c
    LEFT JOIN (
        SELECT company_id, COUNT(*) AS hr_users
        FROM users
        WHERE role = 'hr' AND deleted_at IS NULL $user_date_cond_no_alias
        GROUP BY company_id
    ) hr ON hr.company_id = c.id
    LEFT JOIN (
        SELECT company_id, COUNT(*) AS job_count, COALESCE(SUM(views_count), 0) AS total_views
        FROM job_postings
        WHERE 1=1 $job_date_cond_no_alias
        GROUP BY company_id
    ) js ON js.company_id = c.id
    LEFT JOIN (
        SELECT j.company_id, COUNT(a.id) AS application_count, ROUND(AVG(a.match_score), 1) AS avg_score
        FROM job_postings j
        LEFT JOIN applications a ON a.job_id = j.id $app_date_cond
        WHERE 1=1 $job_date_cond
        GROUP BY j.company_id
    ) app ON app.company_id = c.id
    ORDER BY application_count DESC, job_count DESC
    $limit_clause
");
$risk_companies = fetch_all($conn, "
    SELECT c.company_name, c.status,
           COALESCE(hr.hr_users, 0) AS hr_users,
           COALESCE(js.job_count, 0) AS job_count,
           COALESCE(js.active_jobs, 0) AS active_jobs,
           COALESCE(app.application_count, 0) AS application_count,
           COALESCE(app.pending_apps, 0) AS pending_apps
    FROM companies c
    LEFT JOIN (
        SELECT company_id, COUNT(*) AS hr_users
        FROM users
        WHERE role = 'hr' AND deleted_at IS NULL $user_date_cond_no_alias
        GROUP BY company_id
    ) hr ON hr.company_id = c.id
    LEFT JOIN (
        SELECT company_id, COUNT(*) AS job_count, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_jobs
        FROM job_postings
        WHERE 1=1 $job_date_cond_no_alias
        GROUP BY company_id
    ) js ON js.company_id = c.id
    LEFT JOIN (
        SELECT j.company_id,
               COUNT(a.id) AS application_count,
               SUM(CASE WHEN a.status = 'pending' THEN 1 ELSE 0 END) AS pending_apps
        FROM job_postings j
        LEFT JOIN applications a ON a.job_id = j.id $app_date_cond
        WHERE 1=1 $job_date_cond
        GROUP BY j.company_id
    ) app ON app.company_id = c.id
    HAVING (status = 'approved' AND hr_users = 0)
        OR (status = 'approved' AND job_count = 0)
        OR pending_apps > 0
    ORDER BY pending_apps DESC, job_count ASC
    LIMIT 8
");
$activity_by_action = $has_activity ? fetch_all($conn, "
    SELECT COALESCE(action, 'unknown') AS label, COUNT(*) AS count
    FROM activity_logs
    WHERE 1=1 $activity_date_cond_no_alias
    GROUP BY COALESCE(action, 'unknown')
    ORDER BY count DESC
    LIMIT 8
") : [];
$recent_activity = $has_activity ? fetch_all($conn, "
    SELECT al.action, al.details, al.ip_address, al.created_at, u.name
    FROM activity_logs al
    LEFT JOIN users u ON u.id = al.user_id
    WHERE 1=1 " . ($start_date !== '' && $end_date !== '' ? " AND al.created_at BETWEEN '$start_datetime' AND '$end_datetime'" : "") . "
    ORDER BY al.created_at DESC
    LIMIT 8
") : [];
$recent_companies = fetch_all($conn, "
    SELECT company_name, company_email, status, industry, company_size, created_at
    FROM companies
    WHERE 1=1 $company_date_cond_no_alias
    ORDER BY created_at DESC
    LIMIT 8
");

$platform_health = 'Stable';
$platform_tone = 'emerald';
if ($pending_companies > 0 || $pending_applications > 10 || $email_failed > 0) {
    $platform_health = 'Needs Attention';
    $platform_tone = 'amber';
}
if ($approved_companies > 0 && $hr_users == 0) {
    $platform_health = 'At Risk';
    $platform_tone = 'red';
}

$insights = [];
$insights[] = $approved_companies . " approved companies are onboarded, covering " . $companies_with_jobs . " companies with job activity.";
$insights[] = "Platform application conversion is " . $view_to_apply_rate . "% from " . number_format($views_total) . " recorded job views.";
if ($pending_companies > 0) $insights[] = $pending_companies . " company approvals are still pending admin action.";
if ($pending_applications > 0) $insights[] = $pending_applications . " candidate applications remain pending across the platform.";
if ($score_coverage_rate < 80 && $total_applications > 0) $insights[] = "AI score coverage is " . $score_coverage_rate . "%; platform data quality can be improved.";
if ($email_failed > 0) $insights[] = $email_failed . " platform emails failed and may require operational review.";

if (isset($_GET['print_report']) && $_GET['print_report'] == '1') {
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Admin Platform Master Report | HIRELOCK</title>
  <style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #f8fafc; color: #111827; font-family: Arial, Helvetica, sans-serif; line-height: 1.5; }
    .actions { position: sticky; top: 0; z-index: 5; display: flex; justify-content: center; gap: 12px; padding: 12px; background: #0f172a; }
    .actions button, .actions a { border: 0; border-radius: 8px; padding: 10px 14px; font-weight: 700; text-decoration: none; cursor: pointer; }
    .actions button { background: #2563eb; color: #fff; }
    .actions a { background: #fff; color: #0f172a; }
    .report { max-width: 1040px; margin: 0 auto; background: #fff; min-height: 100vh; padding: 52px 64px; box-shadow: 0 24px 80px rgba(15, 23, 42, 0.12); }
    .cover { min-height: 430px; display: flex; flex-direction: column; justify-content: center; border-bottom: 4px solid #1d4ed8; margin-bottom: 28px; }
    .eyebrow { color: #2563eb; text-transform: uppercase; letter-spacing: 0.16em; font-size: 12px; font-weight: 800; }
    h1 { font-size: 42px; line-height: 1.08; margin: 14px 0 18px; color: #0f172a; }
    h2 { margin: 30px 0 12px; padding-bottom: 8px; border-bottom: 2px solid #e5e7eb; color: #0f172a; font-size: 22px; }
    h3 { margin: 20px 0 10px; color: #1e293b; font-size: 17px; }
    .meta, .small { color: #64748b; font-size: 12px; }
    .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin: 18px 0 22px; }
    .kpi { border: 1px solid #dbe3ef; border-radius: 12px; padding: 14px; background: #f8fafc; }
    .kpi span { display: block; color: #64748b; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; }
    .kpi strong { display: block; margin-top: 6px; color: #0f172a; font-size: 24px; }
    ul { margin: 8px 0 0 18px; padding: 0; }
    li { margin: 6px 0; }
    table { width: 100%; border-collapse: collapse; margin: 12px 0 18px; break-inside: auto; page-break-inside: auto; }
    thead { display: table-header-group; }
    th { background: #eef2ff; color: #334155; font-size: 11px; text-transform: uppercase; letter-spacing: 0.06em; text-align: left; }
    th, td { border: 1px solid #dbe3ef; padding: 7px 9px; vertical-align: top; font-size: 11.5px; }
    tr { break-inside: auto; page-break-inside: auto; }
    @media print {
      body { background: #fff; }
      .actions { display: none; }
      .report { max-width: none; padding: 0; box-shadow: none; }
      .cover { min-height: 70vh; }
      @page { margin: 18mm; }
    }
  </style>
</head>
<body>
  <div class="actions">
    <button onclick="window.print()">Print Complete Admin Report</button>
    <a href="admin_reports.php?start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>">Back to Admin Reports</a>
  </div>
  <main class="report">
    <section class="cover">
      <div class="eyebrow">HireLock System Administration</div>
      <h1>Platform-Wide Recruitment Intelligence Report</h1>
      <p class="meta">Prepared by <?= htmlspecialchars($admin_name) ?> for system governance and executive platform review.</p>
      <p class="meta">Generated on <?= date('F d, Y') ?>. Scope: <?= ($start_date !== '' && $end_date !== '') ? "from " . date('M d, Y', strtotime($start_date)) . " to " . date('M d, Y', strtotime($end_date)) : "all companies, users, jobs, applications, and available operational activity." ?></p>
    </section>

    <section>
      <h2>Executive Summary</h2>
      <div class="grid">
        <div class="kpi"><span>Platform Health</span><strong><?= htmlspecialchars($platform_health) ?></strong></div>
        <div class="kpi"><span>Companies</span><strong><?= $total_companies ?></strong></div>
        <div class="kpi"><span>Users</span><strong><?= $total_users ?></strong></div>
        <div class="kpi"><span>Jobs</span><strong><?= $total_jobs ?></strong></div>
        <div class="kpi"><span>Applications</span><strong><?= $total_applications ?></strong></div>
        <div class="kpi"><span>Hire Rate</span><strong><?= $hire_rate ?>%</strong></div>
        <div class="kpi"><span>Review Progress</span><strong><?= $review_progress_rate ?>%</strong></div>
        <div class="kpi"><span>Activity 30d</span><strong><?= $activity_30d ?></strong></div>
      </div>
      <h3>Key Insights</h3>
      <ul>
        <?php foreach ($insights as $insight): ?>
          <li><?= htmlspecialchars($insight) ?></li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section>
      <h2>System Scope and Methodology</h2>
      <table>
        <tr><th>Domain</th><th>Included Data</th><th>Decision Value</th></tr>
        <tr><td>Companies</td><td>All records in <code>companies</code>, grouped by status, industry, and activity.</td><td>Tracks onboarding health and tenant growth.</td></tr>
        <tr><td>Users</td><td>All active non-deleted admin and HR users in <code>users</code>.</td><td>Shows platform adoption and staffing coverage.</td></tr>
        <tr><td>Jobs</td><td>Every job posting in <code>job_postings</code>, including draft, active, and closed statuses.</td><td>Measures marketplace supply and employer engagement.</td></tr>
        <tr><td>Applications</td><td>All candidates in <code>applications</code>, joined through jobs to companies.</td><td>Measures hiring demand, funnel health, and AI screening coverage.</td></tr>
        <tr><td>Activity</td><td><?= $has_activity ? 'All available activity logs.' : 'Activity table not available in this schema.' ?></td><td>Supports audit and operational oversight.</td></tr>
      </table>
    </section>

    <section>
      <h2>Company and User Governance</h2>
      <div class="grid">
        <div class="kpi"><span>Approved</span><strong><?= $approved_companies ?></strong></div>
        <div class="kpi"><span>Pending</span><strong><?= $pending_companies ?></strong></div>
        <div class="kpi"><span>Rejected</span><strong><?= $rejected_companies ?></strong></div>
        <div class="kpi"><span>Approval Rate</span><strong><?= $approval_rate ?>%</strong></div>
      </div>
      <table>
        <tr><th>Company</th><th>Status</th><th>Industry</th><th>HR Users</th><th>Jobs</th><th>Applications</th><th>Avg AI Score</th></tr>
        <?php foreach ($top_companies as $company): ?>
          <tr>
            <td><?= htmlspecialchars($company['company_name']) ?></td>
            <td><?= htmlspecialchars(strtoupper($company['status'])) ?></td>
            <td><?= htmlspecialchars($company['industry'] ?? 'Not set') ?></td>
            <td><?= (int)$company['hr_users'] ?></td>
            <td><?= (int)$company['job_count'] ?></td>
            <td><?= (int)$company['application_count'] ?></td>
            <td><?= $company['avg_score'] !== null ? htmlspecialchars($company['avg_score']) : '-' ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </section>

    <section>
      <h2>Recruitment Funnel and Job Supply</h2>
      <table>
        <tr><th>Application Stage</th><th>Count</th><th>Share</th></tr>
        <?php foreach ($application_status as $row): ?>
          <tr><td><?= htmlspecialchars(ucwords($row['status'])) ?></td><td><?= (int)$row['count'] ?></td><td><?= pct((int)$row['count'], $total_applications) ?>%</td></tr>
        <?php endforeach; ?>
      </table>
      <table>
        <tr><th>Job Status</th><th>Count</th><th>Share</th></tr>
        <?php foreach ($job_status as $row): ?>
          <tr><td><?= htmlspecialchars(ucwords($row['status'])) ?></td><td><?= (int)$row['count'] ?></td><td><?= pct((int)$row['count'], $total_jobs) ?>%</td></tr>
        <?php endforeach; ?>
      </table>
    </section>

    <section>
      <h2>Risk and Operations Register</h2>
      <table>
        <tr><th>Company</th><th>Status</th><th>HR Users</th><th>Jobs</th><th>Active Jobs</th><th>Applications</th><th>Pending Apps</th></tr>
        <?php if(empty($risk_companies)): ?>
          <tr><td colspan="7">No major platform risks detected from the current data.</td></tr>
        <?php else: ?>
          <?php foreach ($risk_companies as $row): ?>
            <tr>
              <td><?= htmlspecialchars($row['company_name']) ?></td>
              <td><?= htmlspecialchars(strtoupper($row['status'])) ?></td>
              <td><?= (int)$row['hr_users'] ?></td>
              <td><?= (int)$row['job_count'] ?></td>
              <td><?= (int)$row['active_jobs'] ?></td>
              <td><?= (int)$row['application_count'] ?></td>
              <td><?= (int)$row['pending_apps'] ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </table>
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
  <title>Admin Reports | HIRELOCK</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/landing.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    body { background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%); }
    .reports-shell { width: 100%; max-width: 1540px; margin-inline: auto; }
    .gradient-text { background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
    .report-card { background: rgba(255,255,255,0.96); border: 1px solid rgba(226,232,240,0.9); border-radius: 18px; box-shadow: 0 18px 45px rgba(15,23,42,0.07); }
    .metric-label { color: #64748b; font-size: 0.72rem; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; }
    .table-header { font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; font-weight: 800; color: #64748b; background-color: #f8fafc; padding: 1rem; border-bottom: 2px solid #e2e8f0; }
    .table-cell { padding: 1rem; border-bottom: 1px solid #f1f5f9; font-size: 0.875rem; font-weight: 500; vertical-align: top; }
    .admin-tabs { gap: 0.35rem; padding-top: 0.25rem; }
    .tab-btn { min-height: 3.5rem; padding: 0.9rem 1.35rem; font-weight: 800; font-size: 0.875rem; color: #64748b; border: 0; border-bottom: 3px solid transparent; border-radius: 12px 12px 0 0; transition: color 0.2s ease, background-color 0.2s ease, border-color 0.2s ease; cursor: pointer; display: flex; align-items: center; gap: 0.5rem; white-space: nowrap; }
    .tab-btn:hover { color: #2563eb; background: #eff6ff; border-bottom-color: #bfdbfe; }
    .tab-btn.active { color: #2563eb; background: #ffffff; border-bottom-color: #2563eb; box-shadow: 0 10px 22px rgba(37,99,235,0.06); }
    .tab-content { display: none; animation: fadeIn 0.25s ease; }
    .tab-content.active { display: block; }
    .chart-box { position: relative; height: 300px; border-radius: 16px; background: linear-gradient(180deg, #f8fafc, #f1f5f9); padding: 1rem; }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
    @media (max-width: 640px) { .tab-btn { padding: 0.85rem 1rem; } }
  </style>
</head>
<body class="antialiased text-slate-900 overflow-x-hidden">
  <div class="sidebar">
    <div class="p-6 border-b border-slate-200/60">
      <a href="#" class="header-logo">
        <div class="logo-icon animate-pulse-glow"><div class="logo-icon-inner"><i class="fas fa-shield-alt text-blue-600"></i></div></div>
        <span class="logo-text">HIRE<span>LOCK</span></span>
      </a>
    </div>
    <nav class="p-6 space-y-2">
      <a href="admin_dashboard.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium"><i class="fas fa-chart-line w-5"></i><span>Dashboard</span></a>
      <a href="admin_access_requests.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium"><i class="fas fa-inbox w-5"></i><span>Access Requests</span><?php if ($access_pending > 0): ?><span class="ml-auto bg-blue-100 text-blue-800 text-xs font-bold px-2 py-1 rounded-full"><?= $access_pending ?></span><?php endif; ?></a>
      <a href="admin_companies.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium"><i class="fas fa-building w-5"></i><span>Companies</span></a>
      <a href="admin_users.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium"><i class="fas fa-users w-5"></i><span>HR Users</span></a>
      <a href="admin_settings.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium"><i class="fas fa-cog w-5"></i><span>Settings</span></a>
      <a href="admin_reports.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl text-blue-700 font-medium" style="background: linear-gradient(to right, #eff6ff, rgba(219, 234, 254, 0.5));"><i class="fas fa-chart-bar w-5"></i><span>Reports</span></a>
    </nav>
    <div class="absolute bottom-0 left-0 right-0 p-6 border-t border-slate-200/60">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-500 flex items-center justify-center"><span class="text-white font-bold"><?= strtoupper(substr($admin_name, 0, 1)) ?></span></div>
        <div class="flex-1 min-w-0"><p class="font-medium text-slate-900 truncate"><?= htmlspecialchars($admin_name) ?></p><p class="text-sm text-slate-500 truncate"><?= htmlspecialchars($admin_email) ?></p></div>
        <a href="../logout.php" class="p-2 text-slate-400 hover:text-red-500 transition-colors" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
      </div>
    </div>
  </div>

  <div class="main-content">
    <div class="lg:hidden p-4 border-b border-slate-200/60 bg-white">
      <div class="flex items-center justify-between"><button id="menuToggle" class="p-2 text-slate-700"><i class="fas fa-bars text-xl"></i></button><a href="#" class="header-logo"><span class="logo-text">HIRE<span>LOCK</span></span></a><div class="w-10"></div></div>
    </div>
    <div class="reports-shell p-6 lg:p-10">
      <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 mb-8">
        <div>
          <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mb-2">Admin <span class="gradient-text">Reports</span></h1>
          <p class="text-slate-600">System-wide analytics across companies, users, jobs, applications, and operational activity.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
          <a href="admin_reports.php?print_report=1<?= $query_suffix ?>" target="_blank" class="px-5 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl font-bold hover:bg-slate-50 hover:text-blue-600 transition-all flex items-center gap-2 shadow-sm"><i class="fas fa-print"></i> Print Master Report</a>
          <a href="admin_reports.php?export_csv=1<?= $query_suffix ?>" class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-bold hover:shadow-lg transition-all flex items-center gap-2"><i class="fas fa-file-csv"></i> Export Platform CSV</a>
        </div>
      </div>

      <form method="GET" action="admin_reports.php" class="bg-white border border-slate-200/80 rounded-2xl p-4 shadow-sm mb-8 print-hide">
        <input type="hidden" name="tab" id="active_tab_input" value="<?= htmlspecialchars($active_tab) ?>">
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
            <a href="admin_reports.php" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-sm font-bold transition-all">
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

      <section class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
        <div class="report-card p-6 xl:col-span-2">
          <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-6">
            <div>
              <p class="metric-label mb-2">System Health</p>
              <h2 class="text-2xl font-black text-slate-900">Platform status: <span class="text-<?= $platform_tone ?>-600"><?= $platform_health ?></span></h2>
              <p class="text-sm text-slate-500 mt-2">Aggregated view of platform adoption, recruitment activity, operational load, and data quality.</p>
            </div>
            <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-<?= $platform_tone ?>-50 text-<?= $platform_tone ?>-700 text-xs font-black uppercase tracking-wide"><i class="fas fa-circle text-[8px]"></i><?= $platform_health ?></span>
          </div>
          <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-4"><div class="metric-label">Companies</div><div class="text-3xl font-black text-slate-900 mt-2"><?= $total_companies ?></div><div class="text-xs font-bold text-slate-400 mt-1"><?= $approval_rate ?>% approved</div></div>
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-4"><div class="metric-label">Users</div><div class="text-3xl font-black text-blue-600 mt-2"><?= $total_users ?></div><div class="text-xs font-bold text-slate-400 mt-1"><?= $hr_users ?> HR, <?= $admin_users ?> admin</div></div>
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-4"><div class="metric-label">Jobs</div><div class="text-3xl font-black text-indigo-600 mt-2"><?= $total_jobs ?></div><div class="text-xs font-bold text-slate-400 mt-1"><?= $active_jobs ?> active, <?= $draft_jobs ?> draft</div></div>
            <div class="rounded-2xl bg-slate-50 border border-slate-100 p-4"><div class="metric-label">Applications</div><div class="text-3xl font-black text-emerald-600 mt-2"><?= $total_applications ?></div><div class="text-xs font-bold text-slate-400 mt-1"><?= $hire_rate ?>% hired</div></div>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-6">
            <?php foreach ($insights as $insight): ?>
              <div class="flex gap-3 text-sm font-semibold text-slate-700"><i class="fas fa-circle-check text-blue-600 mt-1"></i><span><?= htmlspecialchars($insight) ?></span></div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="report-card p-6">
          <p class="metric-label mb-2">Admin Control Signals</p>
          <h3 class="text-xl font-black text-slate-900 mb-5">Operational Load</h3>
          <div class="space-y-4">
            <div class="flex items-center justify-between gap-4"><span class="text-sm font-bold text-slate-600">Pending approvals</span><span class="text-lg font-black text-amber-600"><?= $pending_companies ?></span></div>
            <div class="flex items-center justify-between gap-4"><span class="text-sm font-bold text-slate-600">Pending applications</span><span class="text-lg font-black text-blue-600"><?= $pending_applications ?></span></div>
            <div class="flex items-center justify-between gap-4"><span class="text-sm font-bold text-slate-600">Activity logs</span><span class="text-lg font-black text-slate-900"><?= $activity_count ?></span></div>
            <div class="flex items-center justify-between gap-4"><span class="text-sm font-bold text-slate-600">Email failures</span><span class="text-lg font-black text-red-600"><?= $email_failed ?></span></div>
            <div class="flex items-center justify-between gap-4"><span class="text-sm font-bold text-slate-600">Credential-enabled companies</span><span class="text-lg font-black text-indigo-600"><?= $credential_companies ?></span></div>
          </div>
        </div>
      </section>

      <div class="admin-tabs flex overflow-x-auto border-b border-slate-200 mb-8">
        <div class="tab-btn <?= $active_tab === 'overview' ? 'active' : '' ?>" onclick="switchTab('overview', this)"><i class="fas fa-gauge-high"></i> Overview</div>
        <div class="tab-btn <?= $active_tab === 'companies' ? 'active' : '' ?>" onclick="switchTab('companies', this)"><i class="fas fa-building"></i> Companies</div>
        <div class="tab-btn <?= $active_tab === 'recruitment' ? 'active' : '' ?>" onclick="switchTab('recruitment', this)"><i class="fas fa-briefcase"></i> Recruitment</div>
        <div class="tab-btn <?= $active_tab === 'activity' ? 'active' : '' ?>" onclick="switchTab('activity', this)"><i class="fas fa-list-check"></i> Activity</div>
        <div class="tab-btn <?= $active_tab === 'risk' ? 'active' : '' ?>" onclick="switchTab('risk', this)"><i class="fas fa-triangle-exclamation"></i> Risk Register</div>
      </div>

      <div id="tab-overview" class="tab-content <?= $active_tab === 'overview' ? 'active' : '' ?>">
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-6 mb-8">
          <div class="report-card p-6 border-t-4 border-t-blue-500"><div class="metric-label">Review Progress</div><div class="text-4xl font-black text-blue-600 mt-2"><?= $review_progress_rate ?>%</div><p class="text-xs font-bold text-slate-400 mt-2">Actioned candidates platform-wide</p></div>
          <div class="report-card p-6 border-t-4 border-t-emerald-500"><div class="metric-label">View to Apply</div><div class="text-4xl font-black text-emerald-600 mt-2"><?= $view_to_apply_rate ?>%</div><p class="text-xs font-bold text-slate-400 mt-2"><?= number_format($views_total) ?> total job views</p></div>
          <div class="report-card p-6 border-t-4 border-t-indigo-500"><div class="metric-label">AI Coverage</div><div class="text-4xl font-black text-indigo-600 mt-2"><?= $score_coverage_rate ?>%</div><p class="text-xs font-bold text-slate-400 mt-2"><?= $scored_applications ?> scored applications</p></div>
          <div class="report-card p-6 border-t-4 border-t-amber-500"><div class="metric-label">Monthly Jobs</div><div class="text-4xl font-black text-amber-600 mt-2"><?= $jobs_this_month ?></div><p class="text-xs font-bold text-slate-400 mt-2">New jobs this month</p></div>
        </div>
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
          <div class="report-card p-6"><h3 class="text-xl font-black text-slate-900 mb-2">Six-Month Job Trend</h3><p class="text-sm text-slate-500 mb-4">System-wide job posting volume.</p><div class="chart-box"><canvas id="jobsTrendChart"></canvas></div></div>
          <div class="report-card p-6"><h3 class="text-xl font-black text-slate-900 mb-2">Six-Month Application Trend</h3><p class="text-sm text-slate-500 mb-4">Candidate activity across all companies.</p><div class="chart-box"><canvas id="appsTrendChart"></canvas></div></div>
        </div>
      </div>

      <div id="tab-companies" class="tab-content <?= $active_tab === 'companies' ? 'active' : '' ?>">
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
          <div class="report-card p-6"><div class="metric-label">Approved Companies</div><div class="text-4xl font-black text-emerald-600 mt-2"><?= $approved_companies ?></div><p class="text-xs font-bold text-slate-400 mt-2"><?= $pending_companies ?> pending, <?= $rejected_companies ?> rejected</p></div>
          <div class="report-card p-6"><div class="metric-label">Companies With Jobs</div><div class="text-4xl font-black text-blue-600 mt-2"><?= $companies_with_jobs ?></div><p class="text-xs font-bold text-slate-400 mt-2"><?= $avg_jobs_per_company ?> jobs per approved company</p></div>
          <div class="report-card p-6"><div class="metric-label">Companies With Applicants</div><div class="text-4xl font-black text-indigo-600 mt-2"><?= $companies_with_apps ?></div><p class="text-xs font-bold text-slate-400 mt-2">Tenant demand activation</p></div>
        </div>
        <div class="report-card overflow-hidden">
          <div class="p-6 border-b border-slate-100 bg-white"><h3 class="text-xl font-black text-slate-900">Top Companies by Recruitment Activity</h3><p class="text-sm text-slate-500">Ranked by applications and job volume.</p></div>
          <div class="overflow-x-auto"><table class="w-full text-left"><thead><tr><th class="table-header">Company</th><th class="table-header">Status</th><th class="table-header">Industry</th><th class="table-header text-center">HR Users</th><th class="table-header text-center">Jobs</th><th class="table-header text-center">Applications</th><th class="table-header text-right">Avg AI</th></tr></thead><tbody><?php foreach ($top_companies as $company): ?><tr class="hover:bg-slate-50"><td class="table-cell font-black text-slate-900"><?= htmlspecialchars($company['company_name']) ?></td><td class="table-cell"><span class="text-[10px] font-black px-2 py-1 rounded uppercase bg-slate-100 text-slate-700"><?= htmlspecialchars($company['status']) ?></span></td><td class="table-cell"><?= htmlspecialchars($company['industry'] ?? 'Not set') ?></td><td class="table-cell text-center font-black"><?= (int)$company['hr_users'] ?></td><td class="table-cell text-center font-black text-blue-600"><?= (int)$company['job_count'] ?></td><td class="table-cell text-center font-black text-emerald-600"><?= (int)$company['application_count'] ?></td><td class="table-cell text-right font-black text-indigo-600"><?= $company['avg_score'] !== null ? htmlspecialchars($company['avg_score']) : '-' ?></td></tr><?php endforeach; ?></tbody></table></div>
          
          <!-- Pagination Footer -->
          <?php if ($total_company_pages > 1): 
              $page_url = function($p) use ($start_date, $end_date) {
                  $url = "admin_reports.php?page=" . $p . "&tab=companies";
                  if ($start_date !== '') $url .= "&start_date=" . urlencode($start_date);
                  if ($end_date !== '') $url .= "&end_date=" . urlencode($end_date);
                  return $url;
              };
          ?>
              <div class="p-4 border-t border-slate-100 bg-white flex items-center justify-between">
                  <!-- Prev Button -->
                  <?php if ($company_page > 1): ?>
                      <a href="<?= $page_url($company_page - 1) ?>" class="p-2 text-slate-400 hover:text-blue-600 transition-colors" title="Previous Page">
                          <i class="fas fa-chevron-left"></i>
                      </a>
                  <?php else: ?>
                      <span class="p-2 text-slate-200 cursor-not-allowed">
                          <i class="fas fa-chevron-left"></i>
                      </span>
                  <?php endif; ?>

                  <!-- Page Numbers -->
                  <div class="flex items-center gap-1.5">
                      <?php
                      $start_page = max(1, $company_page - 2);
                      $end_page = min($total_company_pages, $company_page + 2);
                      
                      if ($start_page > 1): ?>
                          <a href="<?= $page_url(1) ?>" class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold text-slate-500 hover:bg-slate-50 transition-colors">1</a>
                          <?php if ($start_page > 2): ?>
                              <span class="text-slate-400 text-xs px-1">...</span>
                          <?php endif; ?>
                      <?php endif; ?>

                      <?php for ($p = $start_page; $p <= $end_page; $p++): ?>
                          <?php if ($p == $company_page): ?>
                              <span class="w-8 h-8 rounded-lg bg-blue-600 text-white flex items-center justify-center text-xs font-bold shadow-md shadow-blue-200"><?= $p ?></span>
                          <?php else: ?>
                              <a href="<?= $page_url($p) ?>" class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold text-slate-500 hover:bg-slate-50 transition-colors"><?= $p ?></a>
                          <?php endif; ?>
                      <?php endfor; ?>

                      <?php if ($end_page < $total_company_pages): ?>
                          <?php if ($end_page < $total_company_pages - 1): ?>
                              <span class="text-slate-400 text-xs px-1">...</span>
                          <?php endif; ?>
                          <a href="<?= $page_url($total_company_pages) ?>" class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold text-slate-500 hover:bg-slate-50 transition-colors"><?= $total_company_pages ?></a>
                      <?php endif; ?>
                  </div>

                  <!-- Next Button -->
                  <?php if ($company_page < $total_company_pages): ?>
                      <a href="<?= $page_url($company_page + 1) ?>" class="p-2 text-slate-400 hover:text-blue-600 transition-colors" title="Next Page">
                          <i class="fas fa-chevron-right"></i>
                      </a>
                  <?php else: ?>
                      <span class="p-2 text-slate-200 cursor-not-allowed">
                          <i class="fas fa-chevron-right"></i>
                      </span>
                  <?php endif; ?>
              </div>
          <?php endif; ?>
        </div>
      </div>

      <div id="tab-recruitment" class="tab-content">
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-8">
          <div class="report-card p-6"><h3 class="text-xl font-black text-slate-900 mb-4">Application Funnel</h3><?php foreach ($application_status as $row): ?><?php $share = pct((int)$row['count'], $total_applications); ?><div class="mb-4"><div class="flex justify-between text-sm font-bold text-slate-700 mb-2"><span><?= htmlspecialchars(ucwords($row['status'])) ?></span><span><?= (int)$row['count'] ?> (<?= $share ?>%)</span></div><div class="w-full bg-slate-100 rounded-full h-2.5"><div class="bg-blue-500 h-2.5 rounded-full" style="width: <?= max($share, 2) ?>%"></div></div></div><?php endforeach; ?></div>
          <div class="report-card p-6"><h3 class="text-xl font-black text-slate-900 mb-4">Job Categories</h3><?php foreach ($job_categories as $row): ?><?php $share = pct((int)$row['count'], $total_jobs); ?><div class="mb-4"><div class="flex justify-between text-sm font-bold text-slate-700 mb-2"><span><?= htmlspecialchars($row['label']) ?></span><span><?= (int)$row['count'] ?></span></div><div class="w-full bg-slate-100 rounded-full h-2.5"><div class="bg-indigo-500 h-2.5 rounded-full" style="width: <?= max($share, 2) ?>%"></div></div></div><?php endforeach; ?></div>
        </div>
      </div>

      <div id="tab-activity" class="tab-content">
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
          <div class="report-card p-6"><h3 class="text-xl font-black text-slate-900 mb-4">Activity Breakdown</h3><?php if(empty($activity_by_action)): ?><p class="text-sm font-bold text-slate-400">Activity logs are not available in this schema.</p><?php else: ?><?php foreach ($activity_by_action as $row): ?><div class="flex items-center justify-between py-3 border-b border-slate-100"><span class="font-bold text-slate-700"><?= htmlspecialchars($row['label']) ?></span><span class="font-black text-blue-600"><?= (int)$row['count'] ?></span></div><?php endforeach; ?><?php endif; ?></div>
          <div class="report-card p-6"><h3 class="text-xl font-black text-slate-900 mb-4">Recent Activity</h3><?php if(empty($recent_activity)): ?><p class="text-sm font-bold text-slate-400">No recent activity available.</p><?php else: ?><?php foreach ($recent_activity as $row): ?><div class="py-3 border-b border-slate-100"><p class="font-black text-slate-900"><?= htmlspecialchars($row['action'] ?? 'unknown') ?></p><p class="text-sm text-slate-500"><?= htmlspecialchars($row['details'] ?? '') ?></p><p class="text-xs text-slate-400 mt-1"><?= htmlspecialchars($row['name'] ?? 'System') ?> · <?= date('M d, Y H:i', strtotime($row['created_at'])) ?></p></div><?php endforeach; ?><?php endif; ?></div>
        </div>
      </div>

      <div id="tab-risk" class="tab-content">
        <div class="report-card overflow-hidden">
          <div class="p-6 border-b border-slate-100 bg-white"><h3 class="text-xl font-black text-slate-900">Platform Risk Register</h3><p class="text-sm text-slate-500">Companies that may need admin or customer-success attention.</p></div>
          <div class="overflow-x-auto"><table class="w-full text-left"><thead><tr><th class="table-header">Company</th><th class="table-header">Status</th><th class="table-header text-center">HR Users</th><th class="table-header text-center">Jobs</th><th class="table-header text-center">Active Jobs</th><th class="table-header text-center">Applications</th><th class="table-header text-right">Pending Apps</th></tr></thead><tbody><?php if(empty($risk_companies)): ?><tr><td colspan="7" class="p-8 text-center text-sm font-bold text-slate-400">No major platform risks detected.</td></tr><?php else: ?><?php foreach ($risk_companies as $row): ?><tr class="hover:bg-slate-50"><td class="table-cell font-black text-slate-900"><?= htmlspecialchars($row['company_name']) ?></td><td class="table-cell uppercase text-xs font-black"><?= htmlspecialchars($row['status']) ?></td><td class="table-cell text-center font-black"><?= (int)$row['hr_users'] ?></td><td class="table-cell text-center font-black"><?= (int)$row['job_count'] ?></td><td class="table-cell text-center font-black text-blue-600"><?= (int)$row['active_jobs'] ?></td><td class="table-cell text-center font-black text-emerald-600"><?= (int)$row['application_count'] ?></td><td class="table-cell text-right font-black text-amber-600"><?= (int)$row['pending_apps'] ?></td></tr><?php endforeach; ?><?php endif; ?></tbody></table></div>
        </div>
      </div>
    </div>
  </div>

  <script>
    function switchTab(tabId, btnElement) {
      document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
      document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
      document.getElementById('tab-' + tabId).classList.add('active');
      btnElement.classList.add('active');
      
      const tabInput = document.getElementById('active_tab_input');
      if (tabInput) {
          tabInput.value = tabId;
      }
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

    Chart.defaults.color = '#64748b';
    const jobLabels = <?= json_encode(array_column($monthly_jobs, 'month')) ?>;
    const jobValues = <?= json_encode(array_map('intval', array_column($monthly_jobs, 'count'))) ?>;
    const appLabels = <?= json_encode(array_column($monthly_applications, 'month')) ?>;
    const appValues = <?= json_encode(array_map('intval', array_column($monthly_applications, 'count'))) ?>;

    if (document.getElementById('jobsTrendChart')) {
      new Chart(document.getElementById('jobsTrendChart').getContext('2d'), {
        type: 'line',
        data: { labels: jobLabels, datasets: [{ data: jobValues, borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,0.12)', fill: true, tension: 0.35, pointRadius: 4 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: '#e2e8f0' } }, x: { grid: { display: false } } } }
      });
    }
    if (document.getElementById('appsTrendChart')) {
      new Chart(document.getElementById('appsTrendChart').getContext('2d'), {
        type: 'bar',
        data: { labels: appLabels, datasets: [{ data: appValues, backgroundColor: '#10b981', borderRadius: 5, barThickness: 34 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: '#e2e8f0' } }, x: { grid: { display: false } } } }
      });
    }
  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
