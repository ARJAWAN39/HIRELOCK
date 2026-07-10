<?php
session_start();
require '../db_connect.php';
require '../includes/hirelock_schema_helpers.php';
require '../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Protect route - only HR users
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

$company_id = $_SESSION['company_id'];
$hr_name = $_SESSION['name'];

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

function send_candidate_status_email($application, $company_name) {
    if (empty($application['candidate_email']) || empty($application['tracking_token'])) {
        return false;
    }

    $status_labels = [
        'pending' => 'Application Received',
        'reviewed' => 'Under Review',
        'shortlisted' => 'Shortlisted',
        'rejected' => 'Not Selected',
        'hired' => 'Hired'
    ];

    $status_messages = [
        'pending' => 'Your application has been received successfully and is now waiting for review.',
        'reviewed' => 'Your application is currently being reviewed by the hiring team.',
        'shortlisted' => 'Congratulations. You have been shortlisted for the next stage of the hiring process.',
        'rejected' => 'The team has completed their review and decided not to progress this application further.',
        'hired' => 'Congratulations. You have been selected for this position.'
    ];

    $status = $application['status'] ?? 'pending';
    $tracking_url = rtrim(BASE_URL, '/') . '/job/status.php?token=' . urlencode($application['tracking_token']);
    $candidate_name = $application['candidate_name'] ?? 'Candidate';
    $job_title = $application['job_title'] ?? 'your application';
    $status_label = $status_labels[$status] ?? ucfirst($status);
    $status_message = $status_messages[$status] ?? 'There is an update on your application.';

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = SMTP_AUTH;
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
        $mail->SMTPSecure = SMTP_SECURE;
        $mail->Port = SMTP_PORT;

        $mail->setFrom(SMTP_USER, 'HIRELOCK');
        $mail->addAddress($application['candidate_email'], $candidate_name);
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = 'Application Update: ' . $job_title . ' at ' . $company_name;

        $mail->Body = '
            <html>
            <body style="margin:0;padding:0;background:#f8fafc;font-family:Arial,Helvetica,sans-serif;">
                <table width="100%" cellpadding="0" cellspacing="0" style="padding:32px 0;background:#f8fafc;">
                    <tr>
                        <td align="center">
                            <table width="620" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:20px;overflow:hidden;border:1px solid #e2e8f0;">
                                <tr>
                                    <td style="padding:30px 36px;background:linear-gradient(135deg,#2563eb,#4f46e5);color:#ffffff;">
                                        <div style="font-size:28px;font-weight:800;letter-spacing:1px;">HIRELOCK</div>
                                        <div style="margin-top:8px;font-size:14px;opacity:0.9;">Application status update</div>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:36px;">
                                        <p style="margin:0 0 14px;font-size:16px;color:#475569;">Hello ' . htmlspecialchars($candidate_name) . ',</p>
                                        <h2 style="margin:0 0 16px;font-size:28px;color:#0f172a;">Your application status has been updated</h2>
                                        <p style="margin:0 0 24px;font-size:15px;line-height:1.7;color:#475569;">' . htmlspecialchars($status_message) . '</p>

                                        <table width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:0 0 8px;">
                                            <tr><td style="padding:20px 24px 8px;font-size:12px;font-weight:800;color:#94a3b8;text-transform:uppercase;letter-spacing:0.18em;">Application details</td></tr>
                                            <tr><td style="padding:4px 24px;font-size:15px;color:#0f172a;"><strong>Position:</strong> ' . htmlspecialchars($job_title) . '</td></tr>
                                            <tr><td style="padding:4px 24px;font-size:15px;color:#0f172a;"><strong>Company:</strong> ' . htmlspecialchars($company_name) . '</td></tr>
                                            <tr><td style="padding:4px 24px 20px;font-size:15px;color:#0f172a;"><strong>Current status:</strong> ' . htmlspecialchars($status_label) . '</td></tr>
                                        </table>

                                        <div style="margin:28px 0;">
                                            <a href="' . htmlspecialchars($tracking_url) . '" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;padding:14px 22px;border-radius:12px;font-weight:700;">Open Tracking Portal</a>
                                        </div>

                                        <p style="margin:0;font-size:14px;line-height:1.7;color:#64748b;">
                                            You can use the tracking portal anytime to review the latest progress of your application.
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:20px 36px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:12px;color:#94a3b8;text-align:center;letter-spacing:0.14em;text-transform:uppercase;">
                                        Hirelock Candidate Tracking
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </body>
            </html>';

        $mail->AltBody = "Hello {$candidate_name},\n\nYour application for {$job_title} at {$company_name} has been updated to: {$status_label}.\n\nTrack your application here: {$tracking_url}";
        return $mail->send();
    } catch (Exception $e) {
        return false;
    }
}

// Get company name
$company_name = $company_id
    ? scalar($conn, "SELECT company_name FROM companies WHERE id = ?", "i", [$company_id])
    : "Your Company";

// Filters & Pagination
$filter_job = isset($_GET['job_id']) ? (int)$_GET['job_id'] : 0;
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';
$rank_job_id = isset($_GET['rank_job_id']) ? (int) $_GET['rank_job_id'] : 0;
$current_page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

// HR Dashboard Stats
$total_jobs = scalar($conn, "SELECT COUNT(*) FROM job_postings WHERE company_id = ?", "i", [$company_id]);
$total_applicants = scalar($conn, "
    SELECT COUNT(DISTINCT a.id) 
    FROM applications a 
    JOIN job_postings j ON a.job_id = j.id 
    WHERE j.company_id = ?
", "i", [$company_id]);

// Handle Status Update (Merged from view_application.php)
if (isset($_POST['update_status'])) {
    $app_id = (int)$_POST['application_id'];
    $new_status = $_POST['status'];
    $allowed_statuses = ['reviewed', 'shortlisted', 'rejected', 'hired'];

    if (in_array($new_status, $allowed_statuses, true)) {
        $app_stmt = $conn->prepare("
            SELECT a.*, j.job_title, c.company_name
            FROM applications a
            JOIN job_postings j ON a.job_id = j.id
            JOIN companies c ON j.company_id = c.id
            WHERE a.id = ? AND j.company_id = ?
        ");
        $app_stmt->bind_param("ii", $app_id, $company_id);
        $app_stmt->execute();
        $application = $app_stmt->get_result()->fetch_assoc();
        $app_stmt->close();

        if ($application) {
            $comp = $conn->query("SELECT blacklisted_candidates_json FROM companies WHERE id = " . (int)$company_id)->fetch_assoc();
            $blacklist = json_decode($comp['blacklisted_candidates_json'] ?? '[]', true);
            if (!is_array($blacklist)) $blacklist = [];
            $blacklisted_emails = array_column($blacklist, 'email');
            
            if (in_array($application['candidate_email'], $blacklisted_emails) && $new_status !== 'rejected') {
                header("Location: candidates.php?id=$app_id&error=blacklisted");
                exit;
            }
            if ($application['candidate_name'] === 'Anonymized Data' && in_array($new_status, ['hired', 'shortlisted'])) {
                header("Location: candidates.php?id=$app_id&error=anonymized");
                exit;
            }
            $upd = $conn->prepare("UPDATE applications SET status = ? WHERE id = ?");
            $upd->bind_param("si", $new_status, $app_id);
            $upd->execute();
            $upd->close();

            $application['status'] = $new_status;
            $email_sent = send_candidate_status_email($application, $application['company_name'] ?? $company_name);

            hirelock_log_report(
                $conn,
                $company_id,
                $_SESSION['user_id'],
                'candidate_status',
                'Candidate status updated to ' . $new_status,
                [
                    'application_id' => $app_id,
                    'candidate_name' => $application['candidate_name'] ?? '',
                    'candidate_email' => $application['candidate_email'] ?? '',
                    'job_title' => $application['job_title'] ?? '',
                    'status' => $new_status,
                    'tracking_token' => $application['tracking_token'] ?? '',
                    'email_sent' => $email_sent
                ],
                $email_sent ? 'notified' : 'updated',
                'application',
                $app_id
            );

            $redirect = 'candidates.php?id=' . $app_id . '&updated=' . urlencode($new_status) . '&email=' . ($email_sent ? 'sent' : 'failed');
            if ($filter_job) $redirect .= '&job_id=' . (int) $filter_job;
            if ($filter_status !== '') $redirect .= '&status=' . urlencode($filter_status);
            if ($search !== '') $redirect .= '&search=' . urlencode($search);
            if ($rank_job_id) $redirect .= '&rank_job_id=' . (int) $rank_job_id;
            if ($current_page > 1) $redirect .= '&page=' . (int) $current_page;
            if (isset($_GET['compare_id'])) $redirect .= '&compare_id=' . urlencode($_GET['compare_id']);
            header("Location: $redirect");
            exit;
        }
    }
}

// Handle Notes Update (Merged from view_application.php)
if (isset($_POST['save_notes'])) {
    $app_id = (int)$_POST['application_id'];
    $notes = $_POST['notes'];
    $upd = $conn->prepare("UPDATE applications SET notes = ? WHERE id = ?");
    $upd->bind_param("si", $notes, $app_id);
    $upd->execute();
    $redirect = "candidates.php?id=$app_id&noted=1";
    if ($filter_job) $redirect .= '&job_id=' . (int) $filter_job;
    if ($filter_status !== '') $redirect .= '&status=' . urlencode($filter_status);
    if ($search !== '') $redirect .= '&search=' . urlencode($search);
    if ($rank_job_id) $redirect .= '&rank_job_id=' . (int) $rank_job_id;
    if ($current_page > 1) $redirect .= '&page=' . (int) $current_page;
    if (isset($_GET['compare_id'])) $redirect .= '&compare_id=' . urlencode($_GET['compare_id']);
    header("Location: $redirect");
    exit;
}

// Handle Candidate Removal
if (isset($_POST['remove_application'])) {
    $app_id = (int)$_POST['application_id'];

    $check = $conn->prepare("
        SELECT a.id
        FROM applications a
        JOIN job_postings j ON a.job_id = j.id
        WHERE a.id = ? AND j.company_id = ?
    ");
    $check->bind_param("ii", $app_id, $company_id);
    $check->execute();
    $exists = $check->get_result()->fetch_assoc();
    $check->close();

    if ($exists) {
        $delete = $conn->prepare("DELETE FROM applications WHERE id = ?");
        $delete->bind_param("i", $app_id);
        $delete->execute();
        $delete->close();
        header("Location: candidates.php?removed=1");
        exit;
    }
}


// Handle Candidate Ban
if (isset($_POST['ban_candidate'])) {
    $app_id = (int)$_POST['application_id'];
    $app = $conn->query("SELECT candidate_email FROM applications WHERE id = $app_id")->fetch_assoc();
    $comp = $conn->query("SELECT blacklisted_candidates_json FROM companies WHERE id = " . (int)$company_id)->fetch_assoc();
    $blacklist = json_decode($comp['blacklisted_candidates_json'] ?? '[]', true);
    if (!is_array($blacklist)) $blacklist = [];
    
    $blacklist[] = [
        'email' => $app['candidate_email'],
        'nric' => '',
        'reason' => trim($_POST['ban_reason']),
        'date' => date('Y-m-d H:i:s'),
        'added_by' => $_SESSION['user_id']
    ];
    $upd = $conn->prepare("UPDATE companies SET blacklisted_candidates_json = ? WHERE id = ?");
    $json = json_encode($blacklist);
    $upd->bind_param("si", $json, $company_id);
    $upd->execute();
    $conn->query("UPDATE applications SET status = 'rejected' WHERE id = $app_id");
    $redirect = "candidates.php?id=$app_id&banned=1";
    if ($filter_job) $redirect .= '&job_id=' . (int) $filter_job;
    if ($filter_status !== '') $redirect .= '&status=' . urlencode($filter_status);
    if ($search !== '') $redirect .= '&search=' . urlencode($search);
    if ($rank_job_id) $redirect .= '&rank_job_id=' . (int) $rank_job_id;
    if ($current_page > 1) $redirect .= '&page=' . (int) $current_page;
    if (isset($_GET['compare_id'])) $redirect .= '&compare_id=' . urlencode($_GET['compare_id']);
    header("Location: $redirect");
    exit;
}

// Handle Data Anonymization
if (isset($_POST['anonymize_data'])) {
    $app_id = (int)$_POST['application_id'];
    $app = $conn->query("SELECT resume_path FROM applications WHERE id = $app_id")->fetch_assoc();
    if ($app && !empty($app['resume_path']) && file_exists('../' . $app['resume_path'])) {
        unlink('../' . $app['resume_path']);
    }
    $conn->query("UPDATE applications SET candidate_name = 'Anonymized Data', candidate_email = 'anonymized@hirelock.local', resume_path = NULL, parsed_resume_json = NULL, ai_insights = NULL, match_score = NULL WHERE id = $app_id");
    $redirect = "candidates.php?id=$app_id&anonymized=1";
    if ($filter_job) $redirect .= '&job_id=' . (int) $filter_job;
    if ($filter_status !== '') $redirect .= '&status=' . urlencode($filter_status);
    if ($search !== '') $redirect .= '&search=' . urlencode($search);
    if ($rank_job_id) $redirect .= '&rank_job_id=' . (int) $rank_job_id;
    if ($current_page > 1) $redirect .= '&page=' . (int) $current_page;
    if (isset($_GET['compare_id'])) $redirect .= '&compare_id=' . urlencode($_GET['compare_id']);
    header("Location: $redirect");
    exit;
}

// Fetch Jobs for filter
$jobs_query = "SELECT id, job_title FROM job_postings WHERE company_id = ? ORDER BY job_title ASC";
$jobs_stmt = $conn->prepare($jobs_query);
$jobs_stmt->bind_param("i", $company_id);
$jobs_stmt->execute();
$jobs_filter = $jobs_stmt->get_result();


// Build Query for List
$where = ["j.company_id = ?"];
$params = [$company_id];
$types = "i";

if ($filter_job) {
    $where[] = "a.job_id = ?";
    $params[] = $filter_job;
    $types .= "i";
}
if ($filter_status) {
    $where[] = "a.status = ?";
    $params[] = $filter_status;
    $types .= "s";
}
if ($search) {
    $where[] = "(a.candidate_name LIKE ? OR a.candidate_email LIKE ?)";
    $sterm = "%$search%";
    $params[] = $sterm;
    $params[] = $sterm;
    $types .= "ss";
}

$count_query = "
    SELECT COUNT(*) 
    FROM applications a
    JOIN job_postings j ON a.job_id = j.id
    WHERE " . implode(" AND ", $where) . "
";
$count_stmt = $conn->prepare($count_query);
$count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_row()[0] ?? 0;

// Pagination calculations
$limit = 10;
$total_pages = ceil($total_records / $limit);
if ($total_pages > 0) {
    $current_page = min($current_page, $total_pages);
}
$offset = ($current_page - 1) * $limit;

$query = "
    SELECT a.*, 
           j.job_title, j.job_type, j.city, j.state, j.job_description, j.job_requirements, j.skills as job_skills
    FROM applications a
    JOIN job_postings j ON a.job_id = j.id
    WHERE " . implode(" AND ", $where) . "
    ORDER BY a.created_at DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($query);
$stmt_params = array_merge($params, [$limit, $offset]);
$stmt_types = $types . "ii";
$stmt->bind_param($stmt_types, ...$stmt_params);
$stmt->execute();
$applicants_res = $stmt->get_result();
$applicants = [];
while($row = $applicants_res->fetch_assoc()) {
    $applicants[] = $row;
}

// Selected Candidate
$selected_id = isset($_GET['id']) ? (int)$_GET['id'] : (count($applicants) > 0 ? $applicants[0]['id'] : 0);
$has_explicit_id = isset($_GET['id']);
$selected_app = null;
foreach($applicants as $app) {
    if ($app['id'] == $selected_id) {
        $selected_app = $app;
        break;
    }
}
if (!$selected_app && $selected_id > 0) {
    $detail_stmt = $conn->prepare("
        SELECT a.*, 
               j.job_title, j.job_type, j.city, j.state, j.job_description, j.job_requirements, j.skills as job_skills
        FROM applications a
        JOIN job_postings j ON a.job_id = j.id
        WHERE a.id = ? AND j.company_id = ?
    ");
    $detail_stmt->bind_param("ii", $selected_id, $company_id);
    $detail_stmt->execute();
    $selected_app = $detail_stmt->get_result()->fetch_assoc();
}
// Fallback if filter excluded selected ID
if (!$selected_app && count($applicants) > 0) {
    $selected_app = $applicants[0];
    $selected_id = $selected_app['id'];
}

// Comparison Candidate & List Setup
$compare_id_raw = isset($_GET['compare_id']) ? $_GET['compare_id'] : '';
$show_compare_modal = false;
$compare_app = null;

if ($compare_id_raw !== '') {
    $show_compare_modal = true;
    if (is_numeric($compare_id_raw)) {
        $compare_id = (int)$compare_id_raw;
        if ($compare_id > 0) {
            $comp_stmt = $conn->prepare("
                SELECT a.*, 
                       j.job_title, j.job_type, j.city, j.state, j.job_description, j.job_requirements, j.skills as job_skills
                FROM applications a
                JOIN job_postings j ON a.job_id = j.id
                WHERE a.id = ? AND j.company_id = ?
            ");
            $comp_stmt->bind_param("ii", $compare_id, $company_id);
            $comp_stmt->execute();
            $compare_app = $comp_stmt->get_result()->fetch_assoc();
            $comp_stmt->close();
        }
    }
}

// Fetch all candidates of this company for dropdown selectors
$all_company_candidates = [];
$comp_cand_stmt = $conn->prepare("
    SELECT a.id, a.candidate_name, a.candidate_email, a.job_id, j.job_title
    FROM applications a
    JOIN job_postings j ON a.job_id = j.id
    WHERE j.company_id = ?
    ORDER BY j.job_title ASC, a.candidate_name ASC
");
$comp_cand_stmt->bind_param("i", $company_id);
$comp_cand_stmt->execute();
$comp_cand_res = $comp_cand_stmt->get_result();
while ($row = $comp_cand_res->fetch_assoc()) {
    $all_company_candidates[] = $row;
}
$comp_cand_stmt->close();

$grouped_candidates = [];
foreach ($all_company_candidates as $cand) {
    $grouped_candidates[$cand['job_title']][] = $cand;
}

$ranking_job_title = '';
$ranking_candidates = [];
$selected_rank_position = null;
$selected_rank_score = null;

if ($rank_job_id > 0) {
    $rank_stmt = $conn->prepare("
        SELECT a.id, a.job_id, a.candidate_name, a.candidate_email, a.current_position, a.experience_years,
               a.status, a.match_score, a.created_at, j.job_title
        FROM applications a
        JOIN job_postings j ON a.job_id = j.id
        WHERE j.company_id = ? AND a.job_id = ?
        ORDER BY
            CASE WHEN a.match_score IS NULL THEN 1 ELSE 0 END,
            a.match_score DESC,
            a.created_at ASC
    ");
    $rank_stmt->bind_param("ii", $company_id, $rank_job_id);
    $rank_stmt->execute();
    $rank_result = $rank_stmt->get_result();
    $rank_index = 1;

    while ($rank_row = $rank_result->fetch_assoc()) {
        $rank_row['rank_position'] = $rank_index++;
        $ranking_candidates[] = $rank_row;
        if ($ranking_job_title === '' && !empty($rank_row['job_title'])) {
            $ranking_job_title = $rank_row['job_title'];
        }
        if ($selected_app && (int) $selected_app['id'] === (int) $rank_row['id']) {
            $selected_rank_position = $rank_row['rank_position'];
            $selected_rank_score = $rank_row['match_score'];
        }
    }
    $rank_stmt->close();
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Candidates | HIRELOCK</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/landing.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #0f172a; }
        .status-badge { display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border-radius: 20px; font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.025em; }
        .status-pending { background-color: #fef3c7; color: #92400e; border: 1px solid #fbbf24; }
        .status-shortlisted { background-color: #dcfce7; color: #15803d; border: 1px solid #86efac; }
        .status-reviewed { background-color: #dbeafe; color: #1d4ed8; border: 1px solid #93c5fd; }
        .status-rejected { background-color: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .status-hired { background-color: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }
        .gradient-text { background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
        .candidates-shell { display: flex; gap: 0; min-height: calc(100vh - 170px); border-radius: 24px; overflow: hidden; }
        .middle-panel { width: 400px; flex-shrink: 0; border-right: 1px solid #e2e8f0; background: rgba(255, 255, 255, 0.92); display: flex; flex-direction: column; }
        .right-panel { flex: 1; overflow-y: auto; background: rgba(255, 255, 255, 0.82); padding: 2.5rem; }
        .candidate-list { overflow-y: auto; flex: 1; padding: 1.25rem; background: #f8fafc; }
        .candidate-card { padding: 1.25rem; border-radius: 1rem; cursor: pointer; transition: all 0.25s ease; border: 1px solid #e2e8f0; margin-bottom: 0.85rem; background: white; }
        .candidate-card:hover { transform: translateY(-2px); box-shadow: 0 16px 32px rgba(37, 99, 235, 0.08); border-color: #bfdbfe; }
        .candidate-card.active { border-color: #3b82f6; background: linear-gradient(135deg, rgba(239, 246, 255, 0.95), rgba(255, 255, 255, 0.98)); box-shadow: 0 8px 24px rgba(59, 130, 246, 0.14); }
        .filter-chip { display: flex; align-items: center; gap: 0.75rem; background: rgba(248, 250, 252, 0.9); padding: 0.75rem 1rem; border-radius: 1rem; border: 1px solid #e2e8f0; }
        .search-pill { background: rgba(248, 250, 252, 0.92); border: 1px solid #e2e8f0; border-radius: 9999px; padding: 0.85rem 1.25rem; display: flex; align-items: center; gap: 0.75rem; width: 100%; max-width: 400px; transition: all 0.2s; }
        .search-pill:focus-within { background: white; border-color: #3b82f6; box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.08); }
        .search-pill input { background: transparent; border: none; outline: none; font-size: 0.95rem; font-weight: 600; width: 100%; color: #0f172a; }
        .search-pill input::placeholder { color: #94a3b8; }
        .comp-score { background: white; border: 1px solid #e2e8f0; border-radius: 1rem; padding: 0.875rem 1.25rem; display: flex; align-items: center; gap: 0.75rem; box-shadow: 0 10px 24px rgba(15, 23, 42, 0.04); }
        .scroll-hide::-webkit-scrollbar { display: none; }
        .scroll-hide { -ms-overflow-style: none; scrollbar-width: none; }
        .insight-surface { background: radial-gradient(circle at top left, rgba(59, 130, 246, 0.10), transparent 30%), linear-gradient(180deg, #ffffff 0%, #f8fbff 100%); }
        .insight-panel { border: 1px solid rgba(226, 232, 240, 0.9); border-radius: 1.25rem; background: rgba(255, 255, 255, 0.9); box-shadow: 0 18px 40px rgba(15, 23, 42, 0.05); }
        .insight-pill { display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.5rem 0.9rem; border-radius: 9999px; font-size: 11px; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase; }
        .insight-pill-blue { background: rgba(37, 99, 235, 0.08); color: #1d4ed8; }
        .insight-pill-green { background: rgba(22, 163, 74, 0.08); color: #15803d; }
        .insight-pill-amber { background: rgba(245, 158, 11, 0.12); color: #b45309; }
        .insight-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; }
        .insight-stat { border-radius: 1rem; padding: 1rem 1.1rem; background: linear-gradient(180deg, rgba(248, 250, 252, 0.95), rgba(255, 255, 255, 0.95)); border: 1px solid #e2e8f0; }
        .insight-list li { position: relative; padding-left: 1.2rem; }
        .insight-list li::before { content: ""; width: 7px; height: 7px; border-radius: 9999px; position: absolute; left: 0; top: 0.5rem; background: #3b82f6; box-shadow: 0 0 0 5px rgba(59, 130, 246, 0.10); }
        .insight-list-warm li::before { background: #f59e0b; box-shadow: 0 0 0 5px rgba(245, 158, 11, 0.12); }
        .match-low { color: #dc2626; }
        .match-mid { color: #d97706; }
        .match-high { color: #16a34a; }
        .match-card-low { background: #fef2f2; color: #dc2626; }
        .match-card-mid { background: #fffbeb; color: #d97706; }
        .match-card-high { background: #f0fdf4; color: #16a34a; }
        .insight-pill-red { background: rgba(220, 38, 38, 0.08); color: #dc2626; }
        .ranking-strip { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr); gap: 1rem; }
        .ranking-item { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1rem 1.1rem; border: 1px solid #e2e8f0; border-radius: 1rem; background: rgba(255, 255, 255, 0.94); }
        .ranking-rank { width: 2.25rem; height: 2.25rem; border-radius: 9999px; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; font-weight: 800; }
        .ranking-rank-top { background: linear-gradient(135deg, #facc15, #f59e0b); color: white; }
        .ranking-rank-mid { background: #e0f2fe; color: #0369a1; }
        .ranking-rank-low { background: #f1f5f9; color: #475569; }
        @media (max-width: 1280px) {
            .candidates-shell { flex-direction: column; }
            .middle-panel { border-right: none; border-bottom: 1px solid #e2e8f0; }
            .right-panel { padding: 2rem; }
            .insight-grid { grid-template-columns: 1fr; }
            .ranking-strip { grid-template-columns: 1fr; }

            /* Mobile-responsive list/detail toggling */
            .candidates-shell:not(.has-selected-candidate) .right-panel {
                display: none;
            }
            .candidates-shell:not(.has-selected-candidate) .middle-panel {
                width: 100%;
                display: flex;
            }
            .candidates-shell.has-selected-candidate .middle-panel {
                display: none;
            }
            .candidates-shell.has-selected-candidate .right-panel {
                width: 100%;
                display: block;
            }
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 1.5cm;
            }
            body {
                background: #ffffff !important;
                color: #000000 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            /* Hide screen-only containers */
            .sidebar,
            .main-content,
            .print\:hidden,
            .no-print,
            header,
            nav {
                display: none !important;
            }
            /* Modal reset for print */
            #compareModal {
                position: static !important;
                display: block !important;
                width: 100% !important;
                height: auto !important;
                overflow: visible !important;
                background: transparent !important;
                backdrop-filter: none !important;
                padding: 0 !important;
                margin: 0 !important;
                box-shadow: none !important;
                z-index: auto !important;
            }
            #compareModal > div {
                max-width: 100% !important;
                max-height: none !important;
                height: auto !important;
                width: 100% !important;
                display: block !important;
                overflow: visible !important;
                border: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                padding: 0 !important;
                margin: 0 !important;
                background: transparent !important;
            }
            #compareModal .p-8 {
                padding: 0 !important;
                overflow: visible !important;
                height: auto !important;
                max-height: none !important;
            }
            /* Ensure layout containers stay side-by-side in print */
            .grid {
                display: grid !important;
            }
            .grid-cols-1.md\:grid-cols-2 {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                gap: 1.5rem !important;
            }
            /* Styling components for print readability and high-contrast */
            .bg-gradient-to-br,
            .glass-card,
            .insight-surface,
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
            .border-blue-100,
            .border-purple-100,
            .border-blue-200 {
                border-color: #94a3b8 !important;
            }
            /* Print colors mapping */
            .text-slate-400 { color: #475569 !important; }
            .text-slate-500 { color: #334155 !important; }
            .text-slate-600 { color: #1e293b !important; }
            .text-slate-700 { color: #0f172a !important; }
            .text-slate-900, .text-slate-950 { color: #000000 !important; }
            .text-blue-600, .text-indigo-600, .text-purple-600 { color: #1e3a8a !important; }
            
            /* Table formatting */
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
            /* Page break settings */
            h1, h2, h3, h4, h5, h6 {
                page-break-after: avoid !important;
                break-after: avoid !important;
            }
            p, li {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            /* Status badges standard black border */
            .status-badge {
                border: 1px solid #475569 !important;
                background: transparent !important;
                color: #0f172a !important;
                padding: 2px 6px !important;
                border-radius: 4px !important;
            }
            /* Skill badges black borders instead of colored backgrounds */
            .bg-slate-100, .bg-blue-50, .bg-purple-50 {
                background: #ffffff !important;
                border: 1px solid #94a3b8 !important;
            }
            .bg-slate-100, .bg-blue-50, .bg-purple-50,
            .bg-slate-100 *, .bg-blue-50 *, .bg-purple-50 * {
                color: #0f172a !important;
            }
            /* Adjust spacing of margins */
            .space-y-8 > * + * {
                margin-top: 1.5rem !important;
            }
            /* Rendered Markdown output customization for print */
            #ai-compare-results {
                border: none !important;
                padding: 0 !important;
                background: transparent !important;
            }
        }
    </style>
</head>
<body class="antialiased text-slate-900 overflow-x-hidden">
  <div class="sidebar">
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
      <a href="candidates.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl bg-gradient-to-r from-blue-50 to-blue-100/50 text-blue-700 font-medium">
        <i class="fas fa-users w-5"></i>
        <span>Candidates</span>
        <?php if ($stats_app_count > 0): ?>
          <span class="ml-auto bg-green-100 text-green-800 text-xs font-bold px-2 py-1 rounded-full"><?= $stats_app_count ?></span>
        <?php endif; ?>
      </a>
      <a href="reports.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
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

    <div id="dashboardContent" class="p-6 lg:p-8">
      <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 mb-8">
        <div>
          <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mb-2">Candidates</h1>
          <p class="text-slate-600">Manage and track all applicants at <?= htmlspecialchars($company_name) ?>.</p>
        </div>
        <div class="search-pill">
          <i class="fas fa-search text-slate-300"></i>
          <input type="text" name="search" form="filterForm" value="<?= htmlspecialchars($search) ?>" placeholder="Search by name or email...">
        </div>
      </div>

      <form id="filterForm" action="" method="GET" class="flex flex-col lg:flex-row gap-4 mb-8">
                <input type="hidden" name="rank_job_id" value="<?= $rank_job_id ?>">
                <div class="filter-chip">
                    <label class="text-[10px] font-black uppercase tracking-widest text-slate-400">Filter By Job</label>
                    <select name="job_id" onchange="this.form.submit()" class="bg-transparent border-none text-xs font-bold text-slate-700 outline-none focus:ring-0 cursor-pointer min-w-[140px]">
                        <option value="">All Job Postings</option>
                        <?php 
                        $jobs_filter->data_seek(0);
                        while($j = $jobs_filter->fetch_assoc()): ?>
                            <option value="<?= $j['id'] ?>" <?= $filter_job == $j['id'] ? 'selected' : '' ?>><?= htmlspecialchars($j['job_title']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="filter-chip">
                    <label class="text-[10px] font-black uppercase tracking-widest text-slate-400">Application Status</label>
                    <select name="status" onchange="this.form.submit()" class="bg-transparent border-none text-xs font-bold text-slate-700 outline-none focus:ring-0 cursor-pointer min-w-[140px]">
                        <option value="">All Statuses</option>
                        <option value="pending" <?= $filter_status == 'pending' ? 'selected' : '' ?>>Received</option>
                        <option value="shortlisted" <?= $filter_status == 'shortlisted' ? 'selected' : '' ?>>Shortlisted</option>
                        <option value="hired" <?= $filter_status == 'hired' ? 'selected' : '' ?>>Hired</option>
                        <option value="rejected" <?= $filter_status == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                    </select>
                </div>
            </form>

        <?php
            $ranking_target_job_id = $filter_job ?: ($selected_app['job_id'] ?? 0);
            $ranking_link = 'candidates.php?job_id=' . (int) $filter_job .
                '&status=' . urlencode($filter_status) .
                '&search=' . urlencode($search) .
                '&id=' . (int) ($selected_app['id'] ?? 0) .
                '&rank_job_id=' . (int) $ranking_target_job_id;
        ?>

        <div class="glass-card p-6 mb-8">
            <div class="ranking-strip">
                <div>
                    <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-2">Candidate Ranking</p>
                    <h2 class="text-xl font-black text-slate-900 mb-2">See the top candidates for a specific job in one ranked view</h2>
                    <p class="text-sm font-semibold text-slate-600 leading-6">
                        Generate a ranked shortlist using all analyzed candidates for the selected role, so HR can prioritize screening and interviews faster.
                    </p>
                </div>
                <div class="flex flex-col sm:flex-row gap-3 sm:items-center sm:justify-end">
                    <?php if ($ranking_target_job_id): ?>
                        <a href="<?= htmlspecialchars($ranking_link) ?>" class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-950 px-5 py-3 text-sm font-black text-white transition-all hover:bg-slate-800">
                            <i class="fas fa-ranking-star"></i> Generate Ranking
                        </a>
                    <?php else: ?>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-5 py-3 text-sm font-bold text-slate-500">
                            Select a job first to generate ranking.
                        </div>
                    <?php endif; ?>
                    <?php if ($rank_job_id && !empty($ranking_candidates)): ?>
                        <div class="rounded-xl border border-blue-100 bg-blue-50 px-5 py-3 text-sm font-bold text-blue-700">
                            <?= count($ranking_candidates) ?> candidates ranked for <?= htmlspecialchars($ranking_job_title) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($rank_job_id && !empty($ranking_candidates)): ?>
            <div class="glass-card p-6 mb-8">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 mb-5">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-2">Top Candidates</p>
                        <h3 class="text-2xl font-black text-slate-900"><?= htmlspecialchars($ranking_job_title) ?></h3>
                    </div>
                    <?php if ($selected_rank_position !== null): ?>
                        <div class="rounded-2xl border border-emerald-100 bg-emerald-50 px-5 py-3">
                            <p class="text-[10px] font-black uppercase tracking-[0.24em] text-emerald-500 mb-1">Selected Candidate Rank</p>
                            <p class="text-lg font-black text-emerald-700">#<?= $selected_rank_position ?><?php if ($selected_rank_score !== null && $selected_rank_score !== ''): ?> • <?= htmlspecialchars($selected_rank_score) ?>% match<?php endif; ?></p>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="grid gap-4">
                    <?php foreach (array_slice($ranking_candidates, 0, 5) as $ranked): ?>
                        <?php
                            $rank_match_class = ((float) ($ranked['match_score'] ?? 0)) >= 75 ? 'match-high' : (((float) ($ranked['match_score'] ?? 0)) >= 50 ? 'match-mid' : 'match-low');
                            $rank_circle_class = $ranked['rank_position'] <= 3 ? 'ranking-rank-top' : ($ranked['rank_position'] <= 5 ? 'ranking-rank-mid' : 'ranking-rank-low');
                            $rank_link = 'candidates.php?id=' . (int) $ranked['id'] .
                                '&job_id=' . (int) $filter_job .
                                '&status=' . urlencode($filter_status) .
                                '&search=' . urlencode($search) .
                                '&rank_job_id=' . (int) $rank_job_id;
                        ?>
                        <a href="<?= htmlspecialchars($rank_link) ?>" class="ranking-item hover:border-blue-200 hover:shadow-sm transition-all">
                            <div class="flex items-center gap-4 min-w-0">
                                <div class="ranking-rank <?= $rank_circle_class ?>">#<?= $ranked['rank_position'] ?></div>
                                <div class="min-w-0">
                                    <p class="text-base font-black text-slate-900 truncate"><?= htmlspecialchars($ranked['candidate_name']) ?></p>
                                    <p class="text-sm font-semibold text-slate-500 truncate"><?= htmlspecialchars($ranked['candidate_email']) ?></p>
                                    <p class="text-xs font-bold text-slate-400 mt-1">
                                        <?= htmlspecialchars($ranked['current_position'] ?: $ranking_job_title) ?><?php if (!empty($ranked['experience_years'])): ?> • <?= (int) $ranked['experience_years'] ?> years<?php endif; ?>
                                    </p>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <p class="text-lg font-black <?= $rank_match_class ?>"><?= $ranked['match_score'] !== null ? htmlspecialchars($ranked['match_score']) . '%' : '--%' ?></p>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mt-1"><?= ucfirst($ranked['status'] === 'pending' ? 'received' : $ranked['status']) ?></p>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="glass-card candidates-shell <?= $has_explicit_id ? 'has-selected-candidate' : '' ?>">
            <!-- Middle Panel: Candidate List -->
            <div class="middle-panel">
                <div class="p-5 border-b border-slate-50 bg-white">
                    <div class="flex items-center justify-between">
                        <p class="text-[10px] font-black uppercase tracking-widest text-slate-400"><?= $total_records ?> candidates found</p>
                        <i class="fas fa-sort-amount-down-alt text-slate-200 text-xs text-right"></i>
                    </div>
                </div>
                <div class="candidate-list scroll-hide">
                    <?php if (count($applicants) == 0): ?>
                        <div class="p-12 text-center">
                            <i class="fas fa-search text-3xl text-slate-200 mb-3"></i>
                            <p class="text-sm font-bold text-slate-400">No candidates match filters</p>
                        </div>
                    <?php endif; ?>
                    <?php foreach($applicants as $app): ?>
                        <div onclick="window.location.href='candidates.php?id=<?= $app['id'] ?>&job_id=<?= $filter_job ?>&status=<?= $filter_status ?>&search=<?= urlencode($search) ?>&page=<?= $current_page ?>'" 
                             class="candidate-card <?= $selected_id == $app['id'] ? 'active' : '' ?>">
                            <div class="flex justify-between items-start mb-1">
                                <h3 class="font-black text-slate-900 leading-tight"><?= htmlspecialchars($app['candidate_name']) ?></h3>
                                <span class="text-xs font-black <?= $app['match_score'] >= 75 ? 'match-high' : ($app['match_score'] >= 50 ? 'match-mid' : 'match-low') ?>">
                                    <?= $app['match_score'] ? $app['match_score'].'%' : '--%' ?>
                                </span>
                            </div>
                            <p class="text-xs font-bold text-slate-500 mb-3"><?= htmlspecialchars($app['job_title']) ?></p>
                            <div class="flex items-center justify-between">
                                <span class="status-badge status-<?= strtolower($app['status']) ?>">
                                    <?= ucfirst($app['status'] == 'pending' ? 'Received' : $app['status']) ?>
                                </span>
                                <span class="text-[10px] font-bold text-slate-400"><?= date('Y-m-d', strtotime($app['created_at'])) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Pagination Footer -->
                <?php if ($total_pages > 1): 
                    $page_url = function($p) use ($filter_job, $filter_status, $search, $rank_job_id) {
                        return "candidates.php?page=" . $p .
                               "&job_id=" . (int)$filter_job .
                               "&status=" . urlencode($filter_status) .
                               "&search=" . urlencode($search) .
                               "&rank_job_id=" . (int)$rank_job_id;
                    };
                ?>
                    <div class="p-4 border-t border-slate-100 bg-white flex items-center justify-between">
                        <!-- Prev Button -->
                        <?php if ($current_page > 1): ?>
                            <a href="<?= $page_url($current_page - 1) ?>" class="p-2 text-slate-400 hover:text-blue-600 transition-colors" title="Previous Page">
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
                            $start_page = max(1, $current_page - 2);
                            $end_page = min($total_pages, $current_page + 2);
                            
                            if ($start_page > 1): ?>
                                <a href="<?= $page_url(1) ?>" class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold text-slate-500 hover:bg-slate-50 transition-colors">1</a>
                                <?php if ($start_page > 2): ?>
                                    <span class="text-slate-400 text-xs px-1">...</span>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php for ($p = $start_page; $p <= $end_page; $p++): ?>
                                <?php if ($p == $current_page): ?>
                                    <span class="w-8 h-8 rounded-lg bg-blue-600 text-white flex items-center justify-center text-xs font-bold shadow-md shadow-blue-200"><?= $p ?></span>
                                <?php else: ?>
                                    <a href="<?= $page_url($p) ?>" class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold text-slate-500 hover:bg-slate-50 transition-colors"><?= $p ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>

                            <?php if ($end_page < $total_pages): ?>
                                <?php if ($end_page < $total_pages - 1): ?>
                                    <span class="text-slate-400 text-xs px-1">...</span>
                                <?php endif; ?>
                                <a href="<?= $page_url($total_pages) ?>" class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold text-slate-500 hover:bg-slate-50 transition-colors"><?= $total_pages ?></a>
                            <?php endif; ?>
                        </div>

                        <!-- Next Button -->
                        <?php if ($current_page < $total_pages): ?>
                            <a href="<?= $page_url($current_page + 1) ?>" class="p-2 text-slate-400 hover:text-blue-600 transition-colors" title="Next Page">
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

            <!-- Right Panel: Full Details (Merged view_application.php) -->
            <div class="right-panel">
                <?php if ($selected_app): 
                    $comp = $conn->query("SELECT blacklisted_candidates_json FROM companies WHERE id = " . (int)$company_id)->fetch_assoc();
                    $blacklist = json_decode($comp['blacklisted_candidates_json'] ?? '[]', true);
                    if (!is_array($blacklist)) $blacklist = [];
                    $blacklisted_emails = array_column($blacklist, 'email');
                    $selected_app['is_do_not_hire'] = in_array($selected_app['candidate_email'], $blacklisted_emails);
                    
                    $has_insights = !empty($selected_app['match_score']);
                    $insights = json_decode($selected_app['ai_insights'] ?? '{}', true);
                    $parsed_profile = json_decode($selected_app['parsed_resume_json'] ?? '{}', true);
                    $strengths = array_values(array_filter(array_map('trim', $insights['strengths'] ?? [])));
                    $weaknesses = array_values(array_filter(array_map('trim', $insights['weaknesses'] ?? [])));
                    $executive_summary_points = array_values(array_filter(array_map('trim', $insights['executive_summary'] ?? [])));
                    $highlights = array_values(array_filter(array_map('trim', $insights['highlights'] ?? [])));
                    $strength_points = array_values(array_filter(array_map('trim', $insights['strength_points'] ?? [])));
                    $concerns = array_values(array_filter(array_map('trim', $insights['concerns'] ?? [])));
                    $interview_focus = array_values(array_filter(array_map('trim', $insights['interview_focus'] ?? [])));
                    $profile_points = array_values(array_filter(array_map('trim', $insights['profile_points'] ?? [])));
                    $strategic_hr_insights = array_values(array_filter(array_map('trim', $insights['strategic_hr_insights'] ?? [])));
                    $final_conclusion = trim((string) ($insights['final_conclusion'] ?? ''));
                    $location_alignment = trim((string) ($insights['location_alignment'] ?? ''));
                    $salary_consideration = trim((string) ($insights['salary_consideration'] ?? ''));
                    $parsed_skills = array_values(array_filter(array_map('trim', $parsed_profile['skills'] ?? [])));
                    $education_items = array_values(array_filter(array_map('trim', $parsed_profile['education'] ?? [])));
                    $experience_value = (int) ($parsed_profile['years_experience'] ?? $selected_app['experience_years'] ?? 0);
                    $match_score_value = (float) ($selected_app['match_score'] ?? 0);
                    $match_text_class = $match_score_value >= 75 ? 'match-high' : ($match_score_value >= 50 ? 'match-mid' : 'match-low');
                    $match_card_class = $match_score_value >= 75 ? 'match-card-high' : ($match_score_value >= 50 ? 'match-card-mid' : 'match-card-low');
                    $fit_tier = trim((string) ($insights['recommendation'] ?? ''));
                    if ($fit_tier === '') {
                        $fit_tier = $selected_app['match_score'] >= 85 ? 'High-priority shortlist' : ($selected_app['match_score'] >= 65 ? 'Strong interview potential' : ($selected_app['match_score'] >= 45 ? 'Promising with review' : 'Needs deeper screening'));
                    }
                    $fit_label = trim((string) ($insights['fit_label'] ?? ''));
                    if ($fit_label === '') {
                        $fit_label = $selected_app['match_score'] >= 75 ? 'Strong fit' : ($selected_app['match_score'] >= 50 ? 'Moderate fit' : 'Limited fit');
                    }
                    $executive_summary = trim((string)($insights['summary'] ?? ''));
                    $profile_role = trim((string)($parsed_profile['current_role'] ?? $selected_app['current_position'] ?? $selected_app['job_title']));
                    $profile_name = trim((string)($parsed_profile['name'] ?? $selected_app['candidate_name']));
                    $headline = $profile_role !== '' ? $profile_role : 'Candidate profile';
                    $top_skills = array_slice(!empty($strengths) ? $strengths : $parsed_skills, 0, 4);
                    if (empty($executive_summary_points) && $executive_summary !== '') {
                        $executive_summary_points = [$executive_summary];
                    }
                    if (empty($highlights) && !empty($top_skills)) {
                        $highlights[] = 'Role-relevant skills detected: ' . implode(', ', $top_skills) . '.';
                    }
                    if (empty($strength_points) && !empty($strengths)) {
                        foreach (array_slice($strengths, 0, 4) as $skill) {
                            $strength_points[] = $skill . ' appears explicitly in the resume.';
                        }
                    }
                    if (empty($concerns)) {
                        $concerns[] = 'No major concerns recorded yet. Re-run the analyzer after updating the scoring rules if needed.';
                    }
                    if (empty($interview_focus)) {
                        $interview_focus = [
                            'Validate recent hands-on work that matches this role.',
                            'Ask for project examples showing measurable ownership.',
                            'Confirm readiness for the specific pace and scope of the team.'
                        ];
                    }
                    if (empty($profile_points)) {
                        if ($headline !== '') $profile_points[] = 'Current role: ' . $headline . '.';
                        if ($experience_value > 0) $profile_points[] = 'Experience parsed from resume: ' . $experience_value . ' years.';
                        if (!empty($education_items)) $profile_points[] = 'Education: ' . $education_items[0] . '.';
                    }
                    if (!empty($location_alignment)) {
                        $profile_points[] = $location_alignment;
                    }
                    if (!empty($salary_consideration)) {
                        $concerns[] = $salary_consideration;
                    }
                    $display_skills = [];
                    $skill_sources = !empty($parsed_skills) ? $parsed_skills : $strengths;
                    foreach ($skill_sources as $skill) {
                        $skill = trim((string) $skill);
                        if ($skill === '') {
                            continue;
                        }
                        if (preg_match('/\b(year|years|salary|rm|degree|bachelor|master|diploma|universiti|university|expected|experience|location|kuala lumpur)\b/i', $skill)) {
                            continue;
                        }
                        $display_skills[] = $skill;
                    }
                    $display_skills = array_values(array_unique(array_slice($display_skills, 0, 8)));
                    $education_highlight = !empty($education_items) ? $education_items[0] : 'Education details available in resume';
                ?>
                    <?php if ($has_explicit_id): ?>
                        <div class="xl:hidden mb-6">
                            <a href="candidates.php?job_id=<?= $filter_job ?>&status=<?= $filter_status ?>&search=<?= urlencode($search) ?>&rank_job_id=<?= $rank_job_id ?>" 
                               class="inline-flex items-center gap-2 text-slate-500 hover:text-blue-600 font-bold text-sm bg-slate-100 hover:bg-blue-50 px-4 py-2.5 rounded-xl transition-all shadow-sm">
                                <i class="fas fa-arrow-left"></i> Back to Candidates List
                            </a>
                        </div>
                    <?php endif; ?>
                    <?php if (isset($_GET['updated'])): ?>
                        <?php
                            $updated_status = trim((string) $_GET['updated']);
                            $email_state = trim((string) ($_GET['email'] ?? ''));
                            $status_labels = [
                                'reviewed' => 'marked as under review',
                                'shortlisted' => 'shortlisted',
                                'rejected' => 'rejected',
                                'hired' => 'marked as hired'
                            ];
                            $banner_text = $status_labels[$updated_status] ?? 'updated';
                            $email_text = $email_state === 'sent'
                                ? ' Candidate email notification was sent successfully.'
                                : ($email_state === 'failed' ? ' Candidate status was updated, but the email notification could not be sent.' : '');
                        ?>
                        <div class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-700 shadow-sm">
                            HR notification: Candidate was <?= htmlspecialchars($banner_text) ?>.<?= htmlspecialchars($email_text) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (isset($_GET['removed'])): ?>
                        <div class="mb-6 rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-semibold text-red-700">
                            Candidate application removed successfully.
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($selected_app['is_do_not_hire']): ?>
                    <div class="bg-red-600 text-white shadow-lg px-6 py-4 rounded-xl mb-6 flex items-center gap-4 animate-pulse">
                        <i class="fas fa-exclamation-triangle text-2xl"></i>
                        <div>
                            <p class="font-black text-lg">WARNING: DO NOT HIRE</p>
                            <p class="text-xs font-medium">This candidate is on the company blacklist and should not be processed.</p>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Detail Header -->
                    <div class="flex justify-between items-start mb-8">
                        <div>
                            <h1 class="text-3xl font-black text-slate-900"><?= htmlspecialchars($selected_app['candidate_name']) ?></h1>
                            <p class="text-slate-400 font-bold mb-6"><?= htmlspecialchars($selected_app['candidate_email']) ?></p>
                            
                            <div class="grid grid-cols-2 gap-x-12 gap-y-4">
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-widest text-slate-300 mb-1">Applied For</p>
                                    <p class="text-sm font-black text-slate-600"><?= htmlspecialchars($selected_app['job_title']) ?></p>
                                </div>
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-widest text-slate-300 mb-1">Experience</p>
                                    <p class="text-sm font-black text-slate-600"><?= htmlspecialchars($selected_app['experience_years']) ?> years</p>
                                </div>
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-widest text-slate-300 mb-1">Applied Date</p>
                                    <p class="text-sm font-black text-slate-600"><?= date('Y-m-d', strtotime($selected_app['created_at'])) ?></p>
                                </div>
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-widest text-slate-300 mb-1">Status</p>
                                    <span class="status-badge status-<?= strtolower($selected_app['status']) ?>">
                                        <?= ucfirst($selected_app['status'] == 'pending' ? 'Received' : $selected_app['status']) ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="flex flex-col items-end gap-3">
                            <?php if ($has_insights): ?>
                            <div class="comp-score">
                                <div class="w-10 h-10 rounded-lg flex items-center justify-center <?= $match_card_class ?>">
                                    <i class="fas fa-bolt text-sm"></i>
                                </div>
                                <div>
                                    <p class="text-[9px] font-black text-slate-300 uppercase leading-none mb-1">AI Match</p>
                                    <p class="text-sm font-black leading-none <?= $match_text_class ?>"><?= $selected_app['match_score'] ?>% Match</p>
                                </div>
                            </div>
                            <?php endif; ?>
                            <form action="" method="POST" onsubmit="return confirm('Remove this candidate application permanently?');">
                                <input type="hidden" name="application_id" value="<?= $selected_id ?>">
                                <button type="submit" name="remove_application" class="inline-flex items-center gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-xs font-black uppercase tracking-wide text-red-600 transition-all hover:bg-red-100">
                                    <i class="fas fa-trash-alt"></i> Remove
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Skills -->
                    <div class="mb-10">
                        <p class="text-[10px] font-black uppercase tracking-widest text-slate-300 mb-3">Skills</p>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach($display_skills as $skill): ?>
                                <span class="bg-blue-50 text-blue-600 px-4 py-1.5 rounded-full text-xs font-black"><?= htmlspecialchars(trim($skill)) ?></span>
                            <?php endforeach; ?>
                            <?php if (empty($display_skills)): ?>
                                <span class="bg-slate-100 text-slate-500 px-4 py-1.5 rounded-full text-xs font-black">No parsed skills yet</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <hr class="border-slate-100 mb-10">

                    <!-- AI Summary -->
                    <div class="glass-card insight-surface mb-8 overflow-hidden">
                        <div class="p-6 border-b border-slate-100 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                            <div class="flex items-center gap-3">
                                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white flex items-center justify-center shadow-lg shadow-blue-200/70">
                                    <i class="fas fa-sparkles text-sm"></i>
                                </div>
                                <div>
                                    <span class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400">Candidate Intelligence Brief</span>
                                    <p class="text-lg font-black text-slate-900 mt-1">Meaningful insights designed for faster hiring decisions</p>
                                </div>
                            </div>
                            <?php if ($has_insights): ?>
                                <div class="flex flex-wrap gap-2">
                                    <span class="insight-pill insight-pill-blue"><i class="fas fa-user-tie"></i> <?= htmlspecialchars($headline) ?></span>
                                    <span class="insight-pill <?= $selected_app['match_score'] >= 75 ? 'insight-pill-green' : ($selected_app['match_score'] >= 50 ? 'insight-pill-amber' : 'insight-pill-red') ?>"><i class="fas fa-bolt"></i> <?= htmlspecialchars($fit_label) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="p-8">
                            <?php if ($has_insights): ?>
                                <div class="insight-panel p-6 mb-6">
                                    <div class="flex flex-col gap-5 xl:flex-row xl:items-start xl:justify-between">
                                        <div class="max-w-3xl">
                                            <p class="text-[11px] font-black uppercase tracking-[0.24em] text-slate-400 mb-3">Executive Snapshot</p>
                                            <h3 class="text-2xl font-black text-slate-900 leading-tight mb-3">
                                                <?= htmlspecialchars($profile_name) ?> presents as a <?= htmlspecialchars($headline) ?> with clear relevance to this opportunity.
                                            </h3>
                                            <ul class="insight-list space-y-3 text-sm font-semibold text-slate-600 leading-7">
                                                <?php foreach (array_slice($executive_summary_points, 0, 4) as $point): ?>
                                                    <li><?= htmlspecialchars($point) ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                        <div class="min-w-[220px] rounded-2xl border border-slate-200 bg-white/95 p-5 shadow-sm">
                                            <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-2">Decision Signal</p>
                                            <p class="text-3xl font-black <?= $match_text_class ?>">
                                                <?= htmlspecialchars($selected_app['match_score']) ?>%
                                            </p>
                                            <p class="text-sm font-bold text-slate-500 mt-2"><?= htmlspecialchars($fit_tier) ?></p>
                                        </div>
                                    </div>
                                </div>

                                <div class="insight-grid mb-6">
                                    <div class="insight-stat">
                                        <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-3">1. Candidate Vs. Role Alignment</p>
                                        <ul class="insight-list space-y-3 text-sm font-semibold text-slate-600 leading-6">
                                            <?php foreach (array_slice(!empty($highlights) ? $highlights : ['Relevant technical background identified from the resume.'], 0, 4) as $item): ?>
                                                <li><?= htmlspecialchars($item) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                    <div class="insight-stat">
                                        <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-3">2. Strategic Insights For HR</p>
                                        <ul class="insight-list insight-list-warm space-y-3 text-sm font-semibold text-slate-600 leading-6">
                                            <?php foreach (array_slice(!empty($strategic_hr_insights) ? $strategic_hr_insights : $concerns, 0, 4) as $item): ?>
                                                <li><?= htmlspecialchars($item) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>

                                <div class="insight-grid mb-8">
                                    <div class="insight-stat">
                                        <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-4">Profile Snapshot</p>
                                        <ul class="insight-list space-y-3 text-sm font-semibold text-slate-600 leading-6">
                                            <?php foreach (array_slice($profile_points, 0, 4) as $item): ?>
                                                <li><?= htmlspecialchars($item) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                    <div class="insight-stat">
                                        <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-4">Hiring Recommendation</p>
                                        <div class="rounded-2xl bg-slate-950 text-white p-5">
                                            <p class="text-xs font-black uppercase tracking-[0.24em] text-blue-200 mb-2">Recruiter Guidance</p>
                                            <p class="text-lg font-black mb-2"><?= htmlspecialchars($fit_tier) ?></p>
                                            <ul class="space-y-3 text-sm font-medium text-slate-200 leading-6">
                                                <?php foreach (array_slice(!empty($strength_points) ? $strength_points : $highlights, 0, 3) as $item): ?>
                                                    <li><?= htmlspecialchars($item) ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    </div>
                                </div>

                                <div class="insight-grid mb-8">
                                    <div class="insight-stat">
                                        <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-3">3. Detail Plan For Interview</p>
                                        <ul class="insight-list space-y-3 text-sm font-semibold text-slate-600 leading-6">
                                            <?php foreach (array_slice($interview_focus, 0, 5) as $item): ?>
                                                <li><?= htmlspecialchars($item) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                    <div class="insight-stat">
                                        <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-3">Supporting Evidence And Risks</p>
                                        <ul class="insight-list insight-list-warm space-y-3 text-sm font-semibold text-slate-600 leading-6">
                                            <?php foreach (array_slice(array_merge($strength_points, $concerns), 0, 5) as $item): ?>
                                                <li><?= htmlspecialchars($item) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>

                                <?php if ($final_conclusion !== '' || $executive_summary !== ''): ?>
                                <div class="insight-panel p-6 mb-8">
                                    <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-3">Conclusion</p>
                                    <p class="text-sm font-semibold text-slate-700 leading-7">
                                        <?= htmlspecialchars($final_conclusion !== '' ? $final_conclusion : $executive_summary) ?>
                                    </p>
                                </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="bg-slate-50 border border-dashed border-slate-200 rounded-2xl p-10 text-center mb-6">
                                    <i class="fas fa-robot text-slate-200 text-4xl mb-4"></i>
                                    <p class="text-sm font-black text-slate-500 mb-2">No recruiter intelligence generated yet</p>
                                    <p class="text-xs font-bold text-slate-400">Run the analyzer to unlock an executive summary, standout strengths, interview focus areas, and hiring guidance for this candidate.</p>
                                </div>
                            <?php endif; ?>
                            
                            <div class="flex flex-wrap items-center gap-4">
                                <a href="../<?= htmlspecialchars($selected_app['resume_path']) ?>" target="_blank" class="bg-blue-600 hover:bg-blue-700 text-white px-8 py-3 rounded-xl font-black text-sm flex items-center gap-2 transition-all shadow-lg shadow-blue-200">
                                    <i class="fas fa-download"></i> Download Resume
                                </a>
                                <a href="?id=<?= $selected_id ?>&compare_id=select&job_id=<?= $filter_job ?>&status=<?= $filter_status ?>&search=<?= urlencode($search) ?>&page=<?= $current_page ?>" class="bg-slate-900 hover:bg-slate-800 text-white px-8 py-3 rounded-xl font-black text-sm flex items-center gap-2 transition-all shadow-lg shadow-slate-200">
                                    <i class="fas fa-columns"></i> Compare Candidate
                                </a>
                                <button onclick="analyzeResume(<?= $selected_id ?>)" id="btn-analyze" class="text-slate-400 hover:text-blue-600 font-bold text-xs px-4 py-2 transition-colors">
                                    <i class="fas fa-sync-alt mr-1"></i> <?= $has_insights ? 'Re-analyze' : 'Run Analyzer' ?>
                                </button>
                                <div id="ai-loading" class="hidden items-center gap-2 text-blue-600 font-bold text-xs">
                                    <i class="fas fa-spinner fa-spin"></i> Analyzing...
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="glass-card mb-8 overflow-hidden">
                        <div class="p-6 border-b border-slate-50">
                            <span class="text-[10px] font-black uppercase tracking-widest text-slate-400">Actions</span>
                        </div>
                        <div class="p-4 grid grid-cols-2 xl:grid-cols-4 gap-4">
                            <form action="" method="POST" class="flex-1">
                                <input type="hidden" name="application_id" value="<?= $selected_id ?>">
                                <input type="hidden" name="status" value="reviewed">
                                <button type="submit" name="update_status" <?= ($selected_app['is_do_not_hire'] || $selected_app['candidate_name'] === 'Anonymized Data') ? 'disabled' : '' ?> class="w-full bg-[#2563eb] hover:bg-[#1d4ed8] disabled:opacity-50 disabled:cursor-not-allowed text-white py-4 rounded-xl font-black flex items-center justify-center gap-2 transition-all shadow-lg shadow-blue-100">
                                    <i class="far fa-eye"></i> Reviewed
                                </button>
                            </form>
                            <form action="" method="POST" class="flex-1">
                                <input type="hidden" name="application_id" value="<?= $selected_id ?>">
                                <input type="hidden" name="status" value="shortlisted">
                                <button type="submit" name="update_status" <?= ($selected_app['is_do_not_hire'] || $selected_app['candidate_name'] === 'Anonymized Data') ? 'disabled' : '' ?> class="w-full bg-[#16a34a] hover:bg-[#15803d] disabled:opacity-50 disabled:cursor-not-allowed text-white py-4 rounded-xl font-black flex items-center justify-center gap-2 transition-all shadow-lg shadow-green-100">
                                    <i class="far fa-thumbs-up"></i> Shortlist
                                </button>
                            </form>
                            <form action="" method="POST" class="flex-1">
                                <input type="hidden" name="application_id" value="<?= $selected_id ?>">
                                <input type="hidden" name="status" value="hired">
                                <button type="submit" name="update_status" <?= ($selected_app['is_do_not_hire'] || $selected_app['candidate_name'] === 'Anonymized Data') ? 'disabled' : '' ?> class="w-full bg-[#0f172a] hover:bg-[#020617] disabled:opacity-50 disabled:cursor-not-allowed text-white py-4 rounded-xl font-black flex items-center justify-center gap-2 transition-all shadow-lg shadow-slate-200">
                                    <i class="fas fa-briefcase"></i> Hire
                                </button>
                            </form>
                            <form action="" method="POST" class="flex-1">
                                <input type="hidden" name="application_id" value="<?= $selected_id ?>">
                                <input type="hidden" name="status" value="rejected">
                                <button type="submit" name="update_status" class="w-full bg-[#dc2626] hover:bg-[#b91c1c] text-white py-4 rounded-xl font-black flex items-center justify-center gap-2 transition-all shadow-lg shadow-red-100">
                                    <i class="far fa-thumbs-down"></i> Reject
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Notes -->
                    <div class="glass-card p-8">
                        <div class="flex items-center gap-2 mb-6">
                            <i class="far fa-comment-dots text-slate-400"></i>
                            <span class="text-[10px] font-black uppercase tracking-widest text-slate-400">Notes</span>
                        </div>
                        
                        <?php if (!empty($selected_app['notes'])): ?>
                            <div class="bg-[#fffae6] border border-[#fef08a] p-6 rounded-xl mb-6 shadow-sm shadow-amber-50">
                                <p class="text-sm font-bold text-slate-700 leading-relaxed"><?= nl2br(htmlspecialchars($selected_app['notes'])) ?></p>
                            </div>
                        <?php endif; ?>

                        <form action="" method="POST">
                            <input type="hidden" name="application_id" value="<?= $selected_id ?>">
                            <textarea name="notes" rows="4" placeholder="Add notes about this candidate..." class="w-full bg-slate-50 border border-slate-200 rounded-xl p-6 text-sm font-bold text-slate-600 outline-none focus:ring-2 focus:ring-blue-500/10 transition-all mb-4"><?= htmlspecialchars($selected_app['notes'] ?? '') ?></textarea>
                            <button type="submit" name="save_notes" class="bg-blue-600 hover:bg-blue-700 text-white px-8 py-3 rounded-xl font-black text-sm flex items-center gap-2 transition-all shadow-lg shadow-blue-200">
                                Save Note
                            </button>
                        </form>
                    </div>

                    <?php if ($selected_app['candidate_name'] !== 'Anonymized Data'): ?>
                    <!-- Compliance & Security Card -->
                    <div class="glass-card p-8 border-t-4 border-red-500 bg-red-50/10 mb-8">
                        <h3 class="font-bold text-slate-900 mb-4 pb-2 border-b border-red-100 flex items-center gap-2">
                            <i class="fas fa-shield-alt text-red-500"></i> Compliance & Security
                        </h3>
                        
                        <?php if (!$selected_app['is_do_not_hire']): ?>
                        <form action="" method="POST" class="mb-4" onsubmit="return confirm('Are you sure you want to ban this candidate? They will be added to the company Do Not Hire list.');">
                            <input type="hidden" name="application_id" value="<?= $selected_id ?>">
                            <input type="text" name="ban_reason" required placeholder="Reason for ban..." class="w-full text-xs p-3 border border-red-200 rounded-xl mb-3 outline-none focus:border-red-500">
                            <button type="submit" name="ban_candidate" class="w-full bg-red-100 hover:bg-red-600 text-red-700 hover:text-white py-3 rounded-xl text-xs font-bold transition-colors flex items-center justify-center gap-2">
                                <i class="fas fa-user-slash"></i> Ban Candidate (DNH)
                            </button>
                        </form>
                        <?php endif; ?>
                        
                        <form action="" method="POST" onsubmit="return confirm('WARNING: This will permanently wipe all personal info (Right to Erasure) to comply with data privacy laws. Resume will be deleted. Proceed?');">
                            <input type="hidden" name="application_id" value="<?= $selected_id ?>">
                            <button type="submit" name="anonymize_data" class="w-full bg-slate-200 hover:bg-slate-800 text-slate-600 hover:text-white py-3 rounded-xl text-xs font-bold transition-colors flex items-center justify-center gap-2">
                                <i class="fas fa-user-secret"></i> Anonymize Data (Right to Erasure)
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>


                <?php else: ?>
                    <div class="h-full flex flex-col items-center justify-center text-center opacity-40">
                        <div class="w-20 h-20 bg-slate-100 rounded-full flex items-center justify-center mb-4">
                            <i class="fas fa-users text-3xl text-slate-300"></i>
                        </div>
                        <h2 class="text-xl font-black text-slate-500">Select a candidate</h2>
                        <p class="text-sm font-bold text-slate-400">Choose an applicant from the list to view their details</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
  </div>

<?php if ($show_compare_modal): ?>
<!-- Modal Overlay for Candidate Comparison -->
<div id="compareModal" class="fixed inset-0 z-[100] overflow-y-auto bg-slate-950/60 backdrop-blur-md flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl w-full max-w-6xl shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
    
    <!-- Modal Header -->
    <div class="px-8 py-6 border-b border-slate-100 flex items-center justify-between bg-slate-50 print:hidden">
      <div>
        <span class="text-[10px] font-black uppercase tracking-[0.24em] text-blue-600">Hirelock Talent Comparison</span>
        <h2 class="text-2xl font-black text-slate-900 mt-1">Compare Candidates</h2>
      </div>
      <div class="flex items-center gap-3">
        <?php if ($compare_app): ?>
          <button onclick="printComparison(<?= $selected_id ?>, <?= $compare_app['id'] ?>)" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2.5 rounded-xl font-black text-xs flex items-center gap-2 transition-all shadow-md shadow-blue-200">
            <i class="fas fa-print"></i> Print Report
          </button>
        <?php endif; ?>
        <a href="candidates.php?id=<?= $selected_id ?>&job_id=<?= $filter_job ?>&status=<?= $filter_status ?>&search=<?= urlencode($search) ?>" class="text-slate-400 hover:text-slate-600 transition-colors p-2 rounded-full hover:bg-slate-100">
          <i class="fas fa-times text-xl"></i>
        </a>
      </div>
    </div>    <!-- Modal Scrollable Content -->
    <div class="p-8 overflow-y-auto flex-1 space-y-8">
      
      <?php if ($selected_app && $compare_app && $selected_app['job_title'] !== $compare_app['job_title']): ?>
        <div class="bg-amber-50 border border-amber-200 rounded-2xl p-6 flex gap-4 text-amber-800 print:hidden shadow-sm shadow-amber-50">
          <div class="text-amber-500 mt-0.5">
            <i class="fas fa-exclamation-triangle text-xl"></i>
          </div>
          <div>
            <h4 class="font-black text-sm text-amber-900 mb-1">Cross-Role Comparison Warning</h4>
            <p class="text-xs font-bold leading-relaxed">
              You are comparing candidates applying for different jobs: 
              <strong><?= htmlspecialchars($selected_app['job_title']) ?></strong> vs. 
              <strong><?= htmlspecialchars($compare_app['job_title']) ?></strong>. 
              Some evaluations or skills comparison metrics may not align perfectly.
            </p>
          </div>
        </div>
      <?php endif; ?>
      
      <!-- Select Candidates Dropdowns -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50 p-6 rounded-2xl border border-slate-200 print:hidden">
        <div>
          <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Candidate 1</label>
          <select onchange="window.location.href='?id=' + this.value + '&compare_id=<?= $compare_id ?>&job_id=<?= $filter_job ?>&status=<?= $filter_status ?>&search=<?= urlencode($search) ?>&page=<?= $current_page ?>'" class="w-full rounded-xl border border-slate-200 p-3 text-sm font-bold text-slate-700 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20">
            <?php foreach($grouped_candidates as $job_title => $cands): ?>
              <optgroup label="<?= htmlspecialchars($job_title) ?>">
                <?php foreach($cands as $cand): ?>
                  <option value="<?= $cand['id'] ?>" <?= ($cand['id'] == $selected_id) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cand['candidate_name']) ?>
                  </option>
                <?php endforeach; ?>
              </optgroup>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Candidate 2</label>
          <select onchange="window.location.href='?id=<?= $selected_id ?>&compare_id=' + this.value + '&job_id=<?= $filter_job ?>&status=<?= $filter_status ?>&search=<?= urlencode($search) ?>&page=<?= $current_page ?>'" class="w-full rounded-xl border border-slate-200 p-3 text-sm font-bold text-slate-700 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20">
            <option value="">-- Choose Candidate to Compare --</option>
            <?php 
            $same_job_cands = [];
            if ($selected_app) {
                foreach ($all_company_candidates as $cand) {
                    if ($cand['job_id'] == $selected_app['job_id'] && $cand['id'] != $selected_id) {
                        $same_job_cands[] = $cand;
                    }
                }
            }
            if (empty($same_job_cands)): ?>
              <option value="" disabled>No other applicants for this role</option>
            <?php else: ?>
              <?php foreach ($same_job_cands as $cand): ?>
                <option value="<?= $cand['id'] ?>" <?= ($compare_app && $cand['id'] == $compare_app['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($cand['candidate_name']) ?>
                </option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </div>
      </div>

      <?php if ($compare_app): 
        // Candidate 1 Details
        $c1_insights = json_decode($selected_app['ai_insights'] ?? '{}', true);
        $c1_parsed = json_decode($selected_app['parsed_resume_json'] ?? '{}', true);
        $c1_skills = array_values(array_filter(array_map('trim', $c1_parsed['skills'] ?? [])));
        $c1_education = array_values(array_filter(array_map('trim', $c1_parsed['education'] ?? [])));
        $c1_strengths = array_values(array_filter(array_map('trim', $c1_insights['strengths'] ?? [])));
        $c1_weaknesses = array_values(array_filter(array_map('trim', $c1_insights['weaknesses'] ?? [])));
        $c1_summary = $c1_insights['summary'] ?? '';
        $c1_fit = $c1_insights['recommendation'] ?? ($selected_app['match_score'] >= 75 ? 'Strong fit' : 'Moderate fit');
        $c1_score = $selected_app['match_score'] ?? null;

        // Candidate 2 Details
        $c2_insights = json_decode($compare_app['ai_insights'] ?? '{}', true);
        $c2_parsed = json_decode($compare_app['parsed_resume_json'] ?? '{}', true);
        $c2_skills = array_values(array_filter(array_map('trim', $c2_parsed['skills'] ?? [])));
        $c2_education = array_values(array_filter(array_map('trim', $c2_parsed['education'] ?? [])));
        $c2_strengths = array_values(array_filter(array_map('trim', $c2_insights['strengths'] ?? [])));
        $c2_weaknesses = array_values(array_filter(array_map('trim', $c2_insights['weaknesses'] ?? [])));
        $c2_summary = $c2_insights['summary'] ?? '';
        $c2_fit = $c2_insights['recommendation'] ?? ($compare_app['match_score'] >= 75 ? 'Strong fit' : 'Moderate fit');
        $c2_score = $compare_app['match_score'] ?? null;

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
            $score_diff_text = htmlspecialchars($selected_app['candidate_name']) . ' scores ' . $diff . '% higher';
          } elseif ($diff < 0) {
            $score_diff_text = htmlspecialchars($compare_app['candidate_name']) . ' scores ' . abs($diff) . '% higher';
          } else {
            $score_diff_text = 'Identical AI match scores';
          }
        }

        $exp_diff_text = '';
        $diff_exp = $selected_app['experience_years'] - $compare_app['experience_years'];
        if ($diff_exp > 0) {
          $exp_diff_text = htmlspecialchars($selected_app['candidate_name']) . ' has ' . $diff_exp . ' more years';
        } elseif ($diff_exp < 0) {
          $exp_diff_text = htmlspecialchars($compare_app['candidate_name']) . ' has ' . abs($diff_exp) . ' more years';
        } else {
          $exp_diff_text = 'Same years of experience';
        }
      ?>

      <!-- Print Only Header/Letterhead -->
      <div class="hidden print:block mb-6 border-b-2 border-slate-900 pb-4">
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
        <div class="mt-4 pt-4 border-t border-slate-100 text-xs font-medium text-slate-600 leading-relaxed">
          This report contains a detailed comparative analysis between <strong class="font-extrabold text-slate-900"><?= htmlspecialchars($selected_app['candidate_name']) ?></strong> and <strong class="font-extrabold text-slate-900"><?= htmlspecialchars($compare_app['candidate_name']) ?></strong> for the role of <strong class="font-extrabold text-slate-900"><?= htmlspecialchars($selected_app['job_title']) ?></strong>, including competency mapping, technical depth, scenario suitability, and suggested probing interview questions.
        </div>
      </div>

      <!-- Key Metrics Comparison Cards -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
        
        <!-- Left Candidate Card -->
        <div class="p-6 rounded-2xl border border-blue-100 bg-gradient-to-br from-blue-50/20 to-white shadow-sm">
          <div class="flex justify-between items-start mb-4">
            <div>
              <span class="status-badge status-<?= strtolower($selected_app['status']) ?> mb-2">
                <?= ucfirst($selected_app['status'] == 'pending' ? 'Received' : $selected_app['status']) ?>
              </span>
              <h3 class="text-xl font-black text-slate-900"><?= htmlspecialchars($selected_app['candidate_name']) ?></h3>
              <p class="text-xs font-bold text-slate-400"><?= htmlspecialchars($selected_app['candidate_email']) ?></p>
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
              <p class="font-black text-slate-700 truncate"><?= htmlspecialchars($selected_app['job_title']) ?></p>
            </div>
            <div>
              <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-0.5">Experience</p>
              <p class="font-black text-slate-700"><?= htmlspecialchars($selected_app['experience_years']) ?> years</p>
            </div>
          </div>
        </div>

        <!-- Right Candidate Card -->
        <div class="p-6 rounded-2xl border border-purple-100 bg-gradient-to-br from-purple-50/20 to-white shadow-sm">
          <div class="flex justify-between items-start mb-4">
            <div>
              <span class="status-badge status-<?= strtolower($compare_app['status']) ?> mb-2">
                <?= ucfirst($compare_app['status'] == 'pending' ? 'Received' : $compare_app['status']) ?>
              </span>
              <h3 class="text-xl font-black text-slate-900"><?= htmlspecialchars($compare_app['candidate_name']) ?></h3>
              <p class="text-xs font-bold text-slate-400"><?= htmlspecialchars($compare_app['candidate_email']) ?></p>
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
              <p class="font-black text-slate-700 truncate"><?= htmlspecialchars($compare_app['job_title']) ?></p>
            </div>
            <div>
              <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-0.5">Experience</p>
              <p class="font-black text-slate-700"><?= htmlspecialchars($compare_app['experience_years']) ?> years</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Quick Analysis Summary -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50 p-6 rounded-2xl border border-slate-200">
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
      <div class="glass-card p-6 border border-slate-200">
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
              <p class="text-[10px] font-black uppercase text-slate-400 mb-2">Unique to <?= htmlspecialchars($selected_app['candidate_name']) ?> (<?= count($c1_unique_skills) ?>)</p>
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
              <p class="text-[10px] font-black uppercase text-slate-400 mb-2">Unique to <?= htmlspecialchars($compare_app['candidate_name']) ?> (<?= count($c2_unique_skills) ?>)</p>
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

      <!-- Detailed side-by-side comparison -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-8 border-t border-slate-100 pt-6">
        
        <!-- Left Candidate Insights -->
        <div class="space-y-6">
          <div>
            <p class="text-[10px] font-black uppercase text-slate-400 mb-1">AI Fit & Recommendation</p>
            <p class="text-sm font-black text-slate-700"><?= htmlspecialchars($c1_fit ?: 'No evaluation') ?></p>
          </div>
          <div>
            <p class="text-[10px] font-black uppercase text-slate-400 mb-1">Summary Snapshots</p>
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
                <li class="text-xs font-bold text-slate-600 truncate"><i class="fas fa-graduation-cap text-slate-400 mr-2"></i> <?= htmlspecialchars($edu) ?></li>
              <?php endforeach; ?>
              <?php if (empty($c1_education)): ?>
                <li class="text-xs font-bold text-slate-400 italic">No education history parsed</li>
              <?php endif; ?>
            </ul>
          </div>
        </div>

        <!-- Right Candidate Insights -->
        <div class="space-y-6">
          <div>
            <p class="text-[10px] font-black uppercase text-slate-400 mb-1">AI Fit & Recommendation</p>
            <p class="text-sm font-black text-slate-700"><?= htmlspecialchars($c2_fit ?: 'No evaluation') ?></p>
          </div>
          <div>
            <p class="text-[10px] font-black uppercase text-slate-400 mb-1">Summary Snapshots</p>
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
                <li class="text-xs font-bold text-slate-600 truncate"><i class="fas fa-graduation-cap text-slate-400 mr-2"></i> <?= htmlspecialchars($edu) ?></li>
              <?php endforeach; ?>
              <?php if (empty($c2_education)): ?>
                <li class="text-xs font-bold text-slate-400 italic">No education history parsed</li>
              <?php endif; ?>
            </ul>
          </div>
        </div>

      </div>

      <!-- Action Panel Side by Side -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-8 pt-6 border-t border-slate-100 bg-slate-50/50 p-6 rounded-2xl print:hidden">
        
        <!-- Left actions -->
        <div class="flex flex-wrap items-center gap-3">
          <a href="../<?= htmlspecialchars($selected_app['resume_path']) ?>" target="_blank" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-xl font-black text-xs flex items-center gap-1.5 transition-all shadow-md shadow-blue-150">
            <i class="fas fa-download text-xs"></i> Resume
          </a>
          <form action="" method="POST" class="inline-block">
            <input type="hidden" name="application_id" value="<?= $selected_id ?>">
            <input type="hidden" name="status" value="shortlisted">
            <button type="submit" name="update_status" class="bg-green-600 hover:bg-green-700 text-white px-5 py-2.5 rounded-xl font-black text-xs transition-all shadow-md shadow-green-150">
              Shortlist
            </button>
          </form>
          <form action="" method="POST" class="inline-block">
            <input type="hidden" name="application_id" value="<?= $selected_id ?>">
            <input type="hidden" name="status" value="hired">
            <button type="submit" name="update_status" class="bg-slate-900 hover:bg-slate-800 text-white px-5 py-2.5 rounded-xl font-black text-xs transition-all shadow-md shadow-slate-150">
              Hire
            </button>
          </form>
          <form action="" method="POST" class="inline-block">
            <input type="hidden" name="application_id" value="<?= $selected_id ?>">
            <input type="hidden" name="status" value="rejected">
            <button type="submit" name="update_status" class="bg-red-600 hover:bg-red-700 text-white px-5 py-2.5 rounded-xl font-black text-xs transition-all shadow-md shadow-red-150">
              Reject
            </button>
          </form>
        </div>

        <!-- Right actions -->
        <div class="flex flex-wrap items-center gap-3">
          <a href="../<?= htmlspecialchars($compare_app['resume_path']) ?>" target="_blank" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-xl font-black text-xs flex items-center gap-1.5 transition-all shadow-md shadow-blue-150">
            <i class="fas fa-download text-xs"></i> Resume
          </a>
          <form action="" method="POST" class="inline-block">
            <input type="hidden" name="application_id" value="<?= $compare_app['id'] ?>">
            <input type="hidden" name="status" value="shortlisted">
            <button type="submit" name="update_status" class="bg-green-600 hover:bg-green-700 text-white px-5 py-2.5 rounded-xl font-black text-xs transition-all shadow-md shadow-green-150">
              Shortlist
            </button>
          </form>
          <form action="" method="POST" class="inline-block">
            <input type="hidden" name="application_id" value="<?= $compare_app['id'] ?>">
            <input type="hidden" name="status" value="hired">
            <button type="submit" name="update_status" class="bg-slate-900 hover:bg-slate-800 text-white px-5 py-2.5 rounded-xl font-black text-xs transition-all shadow-md shadow-slate-150">
              Hire
            </button>
          </form>
          <form action="" method="POST" class="inline-block">
            <input type="hidden" name="application_id" value="<?= $compare_app['id'] ?>">
            <input type="hidden" name="status" value="rejected">
            <button type="submit" name="update_status" class="bg-red-600 hover:bg-red-700 text-white px-5 py-2.5 rounded-xl font-black text-xs transition-all shadow-md shadow-red-150">
              Reject
            </button>
          </form>
        </div>

      </div>

      <!-- AI Comparison Section -->
      <div class="glass-card insight-surface overflow-hidden border border-blue-200 mt-8 rounded-2xl shadow-sm print:border-none print:mt-4 print:shadow-none">
        <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 print:hidden">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white flex items-center justify-center shadow-md">
              <i class="fas fa-robot text-sm"></i>
            </div>
            <div>
              <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400">Deep AI Comparison</p>
              <h4 class="text-base font-black text-slate-900 mt-0.5">Let AI identify who is best suited for different scenarios</h4>
            </div>
          </div>
          <button onclick="generateComparison(<?= $selected_id ?>, <?= $compare_app['id'] ?>)" id="btn-compare-ai" class="bg-slate-950 hover:bg-slate-800 text-white px-6 py-3 rounded-xl font-black text-xs flex items-center gap-2 transition-all shadow-md">
            <i class="fas fa-sparkles"></i> Generate AI Comparison
          </button>
        </div>
        
        <div class="p-8 print:p-0">
          <div id="ai-compare-loading" class="hidden text-center py-10 print:hidden">
            <i class="fas fa-spinner fa-spin text-3xl text-blue-600 mb-3"></i>
            <p class="text-sm font-black text-slate-500">Analyzing qualifications & experiences...</p>
            <p class="text-xs font-bold text-slate-400 mt-1">This will take a few seconds using Gemini Intelligence.</p>
          </div>
          
          <div id="ai-compare-results" class="bg-white/80 rounded-2xl p-6 border border-slate-100 shadow-sm leading-relaxed hidden print:p-0 print:border-none print:shadow-none">
            <!-- Rendered Markdown goes here -->
          </div>
          
          <div id="ai-compare-placeholder" class="text-center py-6 text-slate-400 font-bold text-sm print:hidden">
            <i class="fas fa-chart-bar text-2xl text-slate-200 mb-2 block"></i>
            Click the button above to generate a real-time side-by-side evaluation comparison.
          </div>
        </div>
      </div>

      <?php else: ?>
        <!-- No Second Candidate Chosen Empty State -->
        <div class="text-center py-20 bg-slate-50/50 rounded-2xl border-2 border-dashed border-slate-200">
          <div class="w-20 h-20 bg-slate-100 rounded-full flex items-center justify-center mx-auto mb-4 border border-slate-200">
            <i class="fas fa-columns text-3xl text-slate-400"></i>
          </div>
          <h3 class="text-lg font-black text-slate-700">No candidate selected for comparison</h3>
          <p class="text-sm font-bold text-slate-500 mt-1 max-w-md mx-auto leading-relaxed">
            Please choose a candidate from the right dropdown menu above to start comparing qualifications, skills, and AI scores.
          </p>
        </div>
      <?php endif; ?>

    </div>
  </div>
</div>
<?php endif; ?>

  <script>
    async function analyzeResume(appId) {
        const btn = document.getElementById('btn-analyze');
        const loading = document.getElementById('ai-loading');
        
        btn.classList.add('hidden');
        loading.classList.remove('hidden');

        try {
            const response = await fetch('analyze_resume.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ application_id: appId })
            });
            const data = await response.json();
            if (data.success) {
                window.location.reload();
            } else {
                alert(data.message || 'Analysis failed');
                btn.classList.remove('hidden');
                loading.classList.add('hidden');
            }
        } catch (error) {
            alert('Server error occurred during analysis');
            btn.classList.remove('hidden');
            loading.classList.add('hidden');
        }
    }

    async function generateComparison(id1, id2) {
        const btn = document.getElementById('btn-compare-ai');
        const loading = document.getElementById('ai-compare-loading');
        const results = document.getElementById('ai-compare-results');
        const placeholder = document.getElementById('ai-compare-placeholder');
        
        btn.classList.add('hidden');
        placeholder.classList.add('hidden');
        loading.classList.remove('hidden');
        results.classList.add('hidden');

        try {
            const response = await fetch('compare_ai.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id1: id1, id2: id2 })
            });
            const data = await response.json();
            if (data.success) {
                results.innerHTML = parseMarkdown(data.comparison);
                results.classList.remove('hidden');
                loading.classList.add('hidden');
            } else {
                alert(data.message || 'Comparison failed');
                btn.classList.remove('hidden');
                placeholder.classList.remove('hidden');
                loading.classList.add('hidden');
            }
        } catch (error) {
            alert('Server error occurred during AI comparison');
            btn.classList.remove('hidden');
            placeholder.classList.remove('hidden');
            loading.classList.add('hidden');
        }
    }

    function printComparison(id1, id2) {
        const results = document.getElementById('ai-compare-results');
        const hasResults = results && !results.classList.contains('hidden') && results.innerHTML.trim() !== '';
        if (!hasResults) {
            if (!confirm('The Deep AI Comparison has not been generated yet. Generating it for the print report will take about 12 seconds. Would you like to proceed?')) {
                return;
            }
        }
        window.open(`compare_print.php?id1=${id1}&id2=${id2}`, '_blank');
    }

    function parseMarkdown(md) {
        if (!md) return '';
        
        md = md.replace(/\r\n/g, '\n').replace(/\r/g, '\n');
        
        // Strict, non-greedy bold and italic formatting that does not match bullets or cross cells/lines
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
            
            // Check for horizontal divider
            if (line.match(/^-{3,}$/)) {
                if (inListType) {
                    html.push(inListType === 'ul' ? '</ul>' : '</ol>');
                    inListType = null;
                }
                html.push('<hr class="border-slate-200/80 my-6">');
                continue;
            }
            
            // Check for any header depth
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
            
            // Match list indicators and check for leading indent
            let listMatch = rawLine.match(/^(\s*)([-*])\s+(.*)/);
            let orderedListMatch = rawLine.match(/^(\s*)(\d+)\.\s+(.*)/);
            
            if (listMatch) {
                let indent = listMatch[1].length;
                let content = listMatch[3];
                
                // Check if the item content is a bold title ending in a colon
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
            
            // Skip rows where BOTH candidates are Not Applicable or Not Specified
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
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
</html>
