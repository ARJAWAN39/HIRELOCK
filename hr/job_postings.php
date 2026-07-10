<?php
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

session_start();
require '../db_connect.php';
require '../includes/hirelock_schema_helpers.php';

// Protect route - only HR users
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

/* ===============================
   AJAX UPDATE JOB - MUST BE FIRST
   =============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_job'])) {

    header('Content-Type: application/json');

    $company_id = $_SESSION['company_id'] ?? null;
    if (!$company_id) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }

    $job_id = (int)($_POST['job_id'] ?? 0);
    $job_title = $_POST['job_title'] ?? '';
    $job_type = $_POST['job_type'] ?? '';
    $state = $_POST['state'] ?? '';
    $city = $_POST['city'] ?? '';
    $salary_range = $_POST['salary_range'] ?? '';
    $company_email = $_POST['company_email'] ?? '';
    $job_description = $_POST['job_description'] ?? '';
    $job_requirements = $_POST['job_requirements'] ?? '';
    $skills = $_POST['skills'] ?? '';

    $stmt = $conn->prepare("SELECT id FROM job_postings WHERE id = ? AND company_id = ?");
    $stmt->bind_param("ii", $job_id, $company_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Job not found or unauthorized.']);
        exit;
    }

    $update = $conn->prepare("
        UPDATE job_postings SET
            job_title = ?,
            job_type = ?,
            state = ?,
            city = ?,
            salary_range = ?,
            company_email = ?,
            job_description = ?,
            job_requirements = ?,
            skills = ?
        WHERE id = ? AND company_id = ?
    ");

    $update->bind_param(
        "sssssssssii",
        $job_title,
        $job_type,
        $state,
        $city,
        $salary_range,
        $company_email,
        $job_description,
        $job_requirements,
        $skills,
        $job_id,
        $company_id
    );

    if ($update->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Job updated successfully!'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Database update failed'
        ]);
    }

    exit;
}


// Get HR user data
$hr_id = $_SESSION['user_id'];
$hr_name = $_SESSION['name'];
$company_id = $_SESSION['company_id'] ?? null;

// Get company name
$company_name = $company_id
    ? $conn->query("SELECT company_name FROM companies WHERE id = $company_id")->fetch_assoc()['company_name'] ?? "Your Company"
    : "Your Company";

// Handle job deletion
if (isset($_GET['delete']) && isset($_GET['id']) && $company_id) {
    $job_id = (int)$_GET['id'];
    
    // Verify job belongs to company
    $stmt = $conn->prepare("SELECT id FROM job_postings WHERE id = ? AND company_id = ?");
    $stmt->bind_param("ii", $job_id, $company_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Delete job
        $delete_stmt = $conn->prepare("DELETE FROM job_postings WHERE id = ?");
        $delete_stmt->bind_param("i", $job_id);
        
        if ($delete_stmt->execute()) {
            $_SESSION['success_message'] = "Job posting deleted successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to delete job posting.";
        }
        $delete_stmt->close();
    }
    $stmt->close();
    
    header("Location: job_postings.php");
    exit;
}

// Handle status change
if (isset($_POST['change_status']) && isset($_POST['job_id']) && isset($_POST['status']) && $company_id) {
    $job_id = (int)$_POST['job_id'];
    $status = $_POST['status'];
    
    // Verify job belongs to company
    $stmt = $conn->prepare("SELECT id FROM job_postings WHERE id = ? AND company_id = ?");
    $stmt->bind_param("ii", $job_id, $company_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Update status
        $update_stmt = $conn->prepare("UPDATE job_postings SET status = ? WHERE id = ?");
        $update_stmt->bind_param("si", $status, $job_id);
        
        if ($update_stmt->execute()) {
            $_SESSION['success_message'] = "Job status updated successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to update job status.";
        }
        $update_stmt->close();
    }
    $stmt->close();
    
    header("Location: job_postings.php");
    exit;
}

// Pagination settings
$per_page = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) 
    ? (int)$_GET['page'] 
    : 1;

if ($page < 1) $page = 1;

$offset = ($page - 1) * $per_page;

// Get filter parameters
$filter_status = $_GET['status'] ?? 'all';
$filter_type = $_GET['type'] ?? 'all';
$search_query = $_GET['search'] ?? '';

// Build query for job postings
$query = "SELECT * FROM job_postings WHERE company_id = ?";
$params = [$company_id];
$types = "i";

// Apply filters
if ($filter_status !== 'all') {
    $query .= " AND status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if ($filter_type !== 'all') {
    $query .= " AND job_type = ?";
    $params[] = $filter_type;
    $types .= "s";
}

if (!empty($search_query)) {
    $query .= " AND (job_title LIKE ? OR job_description LIKE ? OR skills LIKE ?)";
    $search_param = "%$search_query%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "sss";
}

// Order by
$query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
$params[] = $per_page;
$params[] = $offset;
$types .= "ii";

// Prepare and execute
$stmt = $conn->prepare($query);
if ($stmt) {
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $job_postings = $stmt->get_result();
} else {
    // Fallback if prepare fails
    $job_postings = $conn->query("SELECT * FROM job_postings WHERE company_id = $company_id ORDER BY created_at DESC");
}

// Get counts for stats
$countQuery = "SELECT COUNT(*) FROM job_postings WHERE company_id = ?";
$countParams = [$company_id];
$countTypes = "i";

if ($filter_status !== 'all') {
    $countQuery .= " AND status = ?";
    $countParams[] = $filter_status;
    $countTypes .= "s";
}

if ($filter_type !== 'all') {
    $countQuery .= " AND job_type = ?";
    $countParams[] = $filter_type;
    $countTypes .= "s";
}

if (!empty($search_query)) {
    $countQuery .= " AND (job_title LIKE ? OR job_description LIKE ? OR skills LIKE ?)";
    $search_param = "%$search_query%";
    $countParams[] = $search_param;
    $countParams[] = $search_param;
    $countParams[] = $search_param;
    $countTypes .= "sss";
}

$countStmt = $conn->prepare($countQuery);
$countStmt->bind_param($countTypes, ...$countParams);
$countStmt->execute();
$total_jobs = $countStmt->get_result()->fetch_row()[0];

$total_pages = ceil($total_jobs / $per_page);

$active_jobs = $conn->query("SELECT COUNT(*) FROM job_postings WHERE company_id = $company_id AND status = 'active'")->fetch_row()[0] ?? 0;
$draft_jobs = $conn->query("SELECT COUNT(*) FROM job_postings WHERE company_id = $company_id AND status = 'draft'")->fetch_row()[0] ?? 0;
$closed_jobs = $conn->query("SELECT COUNT(*) FROM job_postings WHERE company_id = $company_id AND status = 'closed'")->fetch_row()[0] ?? 0;

// Get applicant counts for each job
$applicant_counts = [];
if ($company_id) {
    $applicant_query = $conn->query("
        SELECT j.id, COUNT(a.id) as applicant_count
        FROM job_postings j
        LEFT JOIN applications a ON j.id = a.job_id
        WHERE j.company_id = $company_id
        GROUP BY j.id
    ");
    
    while ($row = $applicant_query->fetch_assoc()) {
        $applicant_counts[$row['id']] = $row['applicant_count'];
    }
}

// Get all job data for modals
$all_jobs_data = [];

$all_jobs = $conn->query("
    SELECT *
    FROM job_postings
    WHERE company_id = $company_id
");

while ($job = $all_jobs->fetch_assoc()) {
    $job['skills_array'] = hirelock_parse_skills($job['skills'] ?? '');

    // job_requirements already exists in job_postings ✅
    $all_jobs_data[$job['id']] = $job;
}

?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Job Postings | HIRELOCK</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/landing.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  
  <!-- SweetAlert2 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  
  <!-- Quill Editor CSS -->
  <link href="https://cdn.quilljs.com/1.3.7/quill.snow.css" rel="stylesheet">
  
  <style>
    .modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: rgba(0, 0, 0, 0.5);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 1000;
        padding: 20px;
        overflow-y: auto;
    }
    
    .modal-content {
        background: white;
        border-radius: 20px;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        width: 100%;
        max-width: 900px;
        max-height: 90vh;
        overflow-y: auto;
        position: relative;
    }
    
    .modal-header {
        padding: 24px;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    
    .modal-body {
        padding: 24px;
    }
    
    .modal-footer {
        padding: 24px;
        border-top: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 12px;
    }
    
    .close-modal {
        background: none;
        border: none;
        font-size: 24px;
        color: #64748b;
        cursor: pointer;
        padding: 4px;
        line-height: 1;
    }
    
    .close-modal:hover {
        color: #475569;
    }
    
    .skill-tag {
        background: linear-gradient(135deg, #3b82f6, #6366f1);
        color: white;
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 13px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin: 2px;
    }
    
    .skill-tag-remove {
        cursor: pointer;
        opacity: 0.8;
    }
    
    .skill-tag-remove:hover {
        opacity: 1;
    }
    
    .ql-container {
        font-family: inherit;
        font-size: 14px;
        border-bottom-left-radius: 0.75rem;
        border-bottom-right-radius: 0.75rem;
    }
    
    .ql-toolbar {
        border-top-left-radius: 0.75rem;
        border-top-right-radius: 0.75rem;
    }
    
    /* View modal specific */
    .job-detail-row {
        display: flex;
        align-items: center;
        padding: 16px 0;
        border-bottom: 1px solid #f1f5f9;
    }
    
    .job-detail-label {
        width: 150px;
        flex-shrink: 0;
        font-weight: 600;
        color: #475569;
    }
    
    .job-detail-value {
        flex: 1;
        color: #0f172a;
    }
    
    .description-content {
        line-height: 1.6;
        color: #334155;
    }
    
    .description-content h2 {
        font-size: 18px;
        font-weight: 700;
        color: #0f172a;
        margin: 24px 0 12px 0;
    }
    
    .description-content h2:first-child {
        margin-top: 0;
    }
    
    .description-content ul {
        list-style-type: disc;
        padding-left: 20px;
        margin: 12px 0;
    }
    
    .description-content li {
        margin: 8px 0;
    }
    
    .description-content p {
        margin: 12px 0;
    }
  </style>
</head>
<body class="antialiased text-slate-900 overflow-x-hidden">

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
      <a href="job_postings.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl bg-gradient-to-r from-blue-50 to-blue-100/50 text-blue-700 font-medium">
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

  <!-- Main Content -->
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

    <!-- Dashboard Content -->
    <div id="dashboardContent" class="p-6 lg:p-8">
      <!-- Header -->
      <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-8">
        <div>
          <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mb-2">
            Job <span class="gradient-text">Postings</span>
          </h1>
          <p class="text-slate-600">Manage and track all your job listings at <?= htmlspecialchars($company_name) ?>.</p>
        </div>
        <div class="flex items-center gap-3">
          <div class="relative">
            <form method="GET" action="" class="flex items-center">
              <input type="text" name="search" placeholder="Search jobs..." 
                     value="<?= htmlspecialchars($search_query) ?>"
                     class="pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 w-full lg:w-64">
              <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
            </form>
          </div>
          <a href="job_create_step1.php?new=1" 
             class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
            <i class="fas fa-plus mr-2"></i> New Job
          </a>
        </div>
      </div>

      <!-- Stats Grid -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 lg:gap-6 mb-8">
        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-50 to-blue-100 flex items-center justify-center">
              <i class="fas fa-briefcase text-blue-600 text-xl"></i>
            </div>
            <div class="text-sm font-medium <?= $total_jobs > 0 ? 'text-blue-600' : 'text-slate-400' ?>">
              All Jobs
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($total_jobs) ?></div>
          <div class="text-sm text-slate-500">Total Posted</div>
        </div>

        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-50 to-green-100 flex items-center justify-center">
              <i class="fas fa-play-circle text-green-600 text-xl"></i>
            </div>
            <div class="text-sm font-medium <?= $active_jobs > 0 ? 'text-green-600' : 'text-slate-400' ?>">
              Active Now
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($active_jobs) ?></div>
          <div class="text-sm text-slate-500">Accepting Applications</div>
        </div>

        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-yellow-50 to-yellow-100 flex items-center justify-center">
              <i class="fas fa-edit text-yellow-600 text-xl"></i>
            </div>
            <div class="text-sm font-medium <?= $draft_jobs > 0 ? 'text-yellow-600' : 'text-slate-400' ?>">
              In Draft
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($draft_jobs) ?></div>
          <div class="text-sm text-slate-500">Not Published</div>
        </div>

        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-slate-50 to-slate-100 flex items-center justify-center">
              <i class="fas fa-ban text-slate-600 text-xl"></i>
            </div>
            <div class="text-sm font-medium <?= $closed_jobs > 0 ? 'text-slate-600' : 'text-slate-400' ?>">
              Closed
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($closed_jobs) ?></div>
          <div class="text-sm text-slate-500">No Longer Accepting</div>
        </div>
      </div>

      <!-- Filters and Actions -->
      <div class="glass-card p-6 mb-8">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <div class="flex flex-wrap items-center gap-3">
            <a href="?status=all&type=<?= $filter_type ?>" 
               class="px-4 py-2 rounded-lg font-medium <?= $filter_status === 'all' ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
              All (<?= $total_jobs ?>)
            </a>
            <a href="?status=active&type=<?= $filter_type ?>" 
               class="px-4 py-2 rounded-lg font-medium <?= $filter_status === 'active' ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
              <i class="fas fa-play-circle mr-2"></i>Active (<?= $active_jobs ?>)
            </a>
            <a href="?status=draft&type=<?= $filter_type ?>" 
               class="px-4 py-2 rounded-lg font-medium <?= $filter_status === 'draft' ? 'bg-yellow-100 text-yellow-700' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
              <i class="fas fa-edit mr-2"></i>Draft (<?= $draft_jobs ?>)
            </a>
            <a href="?status=closed&type=<?= $filter_type ?>" 
               class="px-4 py-2 rounded-lg font-medium <?= $filter_status === 'closed' ? 'bg-slate-200 text-slate-800' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
              <i class="fas fa-ban mr-2"></i>Closed (<?= $closed_jobs ?>)
            </a>
          </div>
          
          <div class="flex items-center gap-3">
            <select id="jobTypeFilter" class="px-3 py-2 rounded-lg border border-slate-200 bg-white text-sm outline-none">
              <option value="all" <?= $filter_type === 'all' ? 'selected' : '' ?>>All Job Types</option>
              <option value="full-time" <?= $filter_type === 'full-time' ? 'selected' : '' ?>>Full-time</option>
              <option value="part-time" <?= $filter_type === 'part-time' ? 'selected' : '' ?>>Part-time</option>
              <option value="contract" <?= $filter_type === 'contract' ? 'selected' : '' ?>>Contract</option>
              <option value="internship" <?= $filter_type === 'internship' ? 'selected' : '' ?>>Internship</option>
              <option value="remote" <?= $filter_type === 'remote' ? 'selected' : '' ?>>Remote</option>
            </select>
            
            <!-- <button onclick="window.location.href='?action=new'" 
                    class="px-4 py-2 bg-gradient-to-r from-green-600 to-emerald-600 text-white rounded-lg font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
              <i class="fas fa-plus mr-2"></i> Create New
            </button> -->
          </div>
        </div>
      </div>

      <!-- Job Postings Table -->
      <div class="glass-card p-6">
        <div class="overflow-x-auto">
          <table class="w-full">
            <thead>
              <tr class="border-b border-slate-200">
                <th class="pb-3 text-left font-medium text-slate-700">Job Title</th>
                <th class="pb-3 text-left font-medium text-slate-700">Type</th>
                <th class="pb-3 text-left font-medium text-slate-700">Location</th>
                <th class="pb-3 text-left font-medium text-slate-700">Applicants</th>
                <th class="pb-3 text-left font-medium text-slate-700">Status</th>
                <th class="pb-3 text-left font-medium text-slate-700">Posted Date</th>
                <th class="pb-3 text-left font-medium text-slate-700">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($job_postings && $job_postings->num_rows > 0): ?>
                <?php while ($job = $job_postings->fetch_assoc()): ?>
                  <tr class="border-b border-slate-100 hover:bg-slate-50 transition-colors">
                    <td class="py-4">
                      <div>
                        <a href="javascript:void(0)" onclick="viewJob(<?= $job['id'] ?>)" class="font-medium text-slate-900 hover:text-blue-600 cursor-pointer">
                          <?= htmlspecialchars($job['job_title']) ?>
                        </a>
                        <div class="text-sm text-slate-500 mt-1">
                          <?php if (!empty($job['salary_range'])): ?>
                            <span class="inline-flex items-center">
                              <i class="fas fa-money-bill-wave mr-1"></i>
                              <?= htmlspecialchars($job['salary_range']) ?>
                            </span>
                          <?php endif; ?>
                        </div>
                      </div>
                    </td>
                    <td class="py-4">
                      <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium
                        <?= $job['job_type'] === 'full-time' ? 'bg-blue-100 text-blue-800' :
                           ($job['job_type'] === 'part-time' ? 'bg-purple-100 text-purple-800' :
                           ($job['job_type'] === 'remote' ? 'bg-green-100 text-green-800' :
                           ($job['job_type'] === 'contract' ? 'bg-yellow-100 text-yellow-800' : 'bg-slate-100 text-slate-800'))) ?>">
                        <?= ucfirst(str_replace('-', ' ', $job['job_type'])) ?>
                      </span>
                    </td>
                    <td class="py-4 text-slate-700">
                      <?php if (!empty($job['city']) && !empty($job['state'])): ?>
                        <i class="fas fa-map-marker-alt mr-2 text-slate-400"></i>
                        <?= htmlspecialchars($job['city']) ?>, <?= htmlspecialchars($job['state']) ?>
                      <?php elseif (!empty($job['location'])): ?>
                        <i class="fas fa-map-marker-alt mr-2 text-slate-400"></i>
                        <?= htmlspecialchars($job['location']) ?>
                      <?php else: ?>
                        <span class="text-slate-400">Not specified</span>
                      <?php endif; ?>
                    </td>
                    <td class="py-4">
                      <div class="flex items-center">
                        <span class="font-medium text-slate-900">
                          <?= $applicant_counts[$job['id']] ?? 0 ?>
                        </span>
                        <?php if (($applicant_counts[$job['id']] ?? 0) > 0): ?>
                          <a href="candidates.php?job_id=<?= $job['id'] ?>" 
                             class="ml-2 text-blue-600 hover:text-blue-800 text-sm">
                            <i class="fas fa-eye"></i>
                          </a>
                        <?php endif; ?>
                      </div>
                    </td>
                    <td class="py-4">
                      <form method="POST" action="" class="inline">
                        <input type="hidden" name="job_id" value="<?= $job['id'] ?>">
                        <select
                          class="px-3 py-1 rounded-lg border text-sm"
                          onchange="handleStatusChange(this, <?= $job['id'] ?>)"
                          data-current="<?= $job['status'] ?>"
                        >
                          <option value="draft" <?= $job['status']=='draft'?'selected':'' ?>>Draft</option>
                          <option value="active" <?= $job['status']=='active'?'selected':'' ?>>Active</option>
                          <option value="closed" <?= $job['status']=='closed'?'selected':'' ?>>Closed</option>
                        </select>

                        <input type="hidden" name="change_status" value="1">
                      </form>
                    </td>
                    <td class="py-4 text-slate-600">
                      <?= date('M d, Y', strtotime($job['created_at'])) ?>
                    </td>
                    <td class="py-4">
                      <div class="flex items-center gap-2">
                        <?php if ($job['status'] === 'active'): ?>
                          <span
                            class="p-2 text-slate-300 cursor-not-allowed"
                            title="This job is already posted and cannot be edited"
                            onclick="showActiveEditWarning()"
                          >
                            <i class="fas fa-edit"></i>
                          </span>
                        <?php else: ?>
                          <a href="javascript:void(0)"
                            onclick="editJob(<?= $job['id'] ?>)"
                            class="p-2 text-slate-400 hover:text-blue-600 transition-colors"
                            title="Edit">
                            <i class="fas fa-edit"></i>
                          </a>
                        <?php endif; ?>

                        <a href="javascript:void(0)" onclick="viewJob(<?= $job['id'] ?>)" 
                           class="p-2 text-slate-400 hover:text-green-600 transition-colors" title="View">
                          <i class="fas fa-eye"></i>
                        </a>
                        <a href="?delete=1&id=<?= $job['id'] ?>" 
                           onclick="return confirmDelete()"
                           class="p-2 text-slate-400 hover:text-red-600 transition-colors" title="Delete">
                          <i class="fas fa-trash"></i>
                        </a>
                      </div>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="7" class="py-12 text-center">
                    <div class="w-20 h-20 mx-auto rounded-full bg-slate-100 flex items-center justify-center mb-4">
                      <i class="fas fa-briefcase text-slate-400 text-2xl"></i>
                    </div>
                    <h3 class="text-lg font-medium text-slate-900 mb-2">No Job Postings Found</h3>
                    <p class="text-slate-600 mb-6">Get started by creating your first job posting.</p>
                    <a href="job_create_step1.php" 
                      class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
                      <i class="fas fa-plus mr-2"></i> New Job
                    </a>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <!-- Pagination would go here -->
        <?php if ($total_pages > 1): ?>
          <div class="mt-6 flex items-center justify-between">
            <div class="text-sm text-slate-600">
              Showing page <?= $page ?> of <?= $total_pages ?>
            </div>

            <div class="flex items-center gap-2">
              
              <?php if ($page > 1): ?>
                <a href="?page=<?= $page - 1 ?>&status=<?= $filter_status ?>&type=<?= $filter_type ?>&search=<?= urlencode($search_query) ?>"
                  class="px-3 py-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50">
                  <i class="fas fa-chevron-left"></i>
                </a>
              <?php endif; ?>

              <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <a href="?page=<?= $i ?>&status=<?= $filter_status ?>&type=<?= $filter_type ?>&search=<?= urlencode($search_query) ?>"
                  class="px-3 py-2 rounded-lg <?= $i == $page ? 'bg-blue-600 text-white' : 'border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                  <?= $i ?>
                </a>
              <?php endfor; ?>

              <?php if ($page < $total_pages): ?>
                <a href="?page=<?= $page + 1 ?>&status=<?= $filter_status ?>&type=<?= $filter_type ?>&search=<?= urlencode($search_query) ?>"
                  class="px-3 py-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50">
                  <i class="fas fa-chevron-right"></i>
                </a>
              <?php endif; ?>

            </div>
          </div>

        <?php endif; ?>
      </div>

      <!-- Quick Tips -->
      <div class="mt-8 glass-card p-6 bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-100">
        <div class="flex items-start gap-4">
          <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-500 flex items-center justify-center flex-shrink-0">
            <i class="fas fa-lightbulb text-white text-xl"></i>
          </div>
          <div>
            <h4 class="text-lg font-bold text-slate-900 mb-2">Job Posting Tips</h4>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div class="flex items-start gap-3">
                <i class="fas fa-check-circle text-green-500 mt-1"></i>
                <div>
                  <p class="font-medium text-slate-900">Clear Job Titles</p>
                  <p class="text-sm text-slate-600">Use specific titles that candidates search for</p>
                </div>
              </div>
              <div class="flex items-start gap-3">
                <i class="fas fa-check-circle text-green-500 mt-1"></i>
                <div>
                  <p class="font-medium text-slate-900">Detailed Requirements</p>
                  <p class="text-sm text-slate-600">List must-have vs nice-to-have skills</p>
                </div>
              </div>
              <div class="flex items-start gap-3">
                <i class="fas fa-check-circle text-green-500 mt-1"></i>
                <div>
                  <p class="font-medium text-slate-900">Salary Transparency</p>
                  <p class="text-sm text-slate-600">Include salary range to attract more candidates</p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- View Job Modal -->
  <div id="viewJobModal" class="modal-overlay">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="text-2xl font-bold text-slate-900">Job Details</h2>

        <button class="close-modal" onclick="closeViewModal()">×</button>
      </div>
      <div class="modal-body">
        <div id="viewJobContent">
          <!-- Job details will be loaded here -->
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" onclick="closeViewModal()" 
                class="px-4 py-2 border border-slate-300 text-slate-700 rounded-lg font-medium hover:bg-slate-50 transition-all duration-300">
          Close
        </button>
      </div>
    </div>
  </div>

  <!-- Edit Job Modal -->
  <div id="editJobModal" class="modal-overlay">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="text-2xl font-bold text-slate-900">Edit Job</h2>
        <!-- <?php echo $_SESSION['company_id']; ?> -->

        <button class="close-modal" onclick="closeEditModal()">×</button>
      </div>
      <form id="editJobForm" method="POST">
        <div class="modal-body">
          <input type="hidden" name="update_job" value="1">
          <input type="hidden" name="job_id" id="editJobId">
          
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Left Column -->
            <div class="space-y-6">
              <!-- Job Title & Type -->
              <div>
                <label class="block text-sm font-medium text-slate-900 mb-2">
                  Job Title <span class="text-red-500">*</span>
                </label>
                <input type="text" 
                       name="job_title" 
                       id="editJobTitle"
                       required
                       placeholder="e.g., Senior Frontend Developer"
                       class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white">
              </div>

              <div>
                <label class="block text-sm font-medium text-slate-900 mb-2">
                  Job Type <span class="text-red-500">*</span>
                </label>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                  <?php 
                  $job_types = ['full-time', 'part-time', 'contract', 'internship', 'remote', 'hybrid'];
                  foreach ($job_types as $type): 
                  ?>
                  <label class="relative">
                    <input type="radio" 
                           name="job_type" 
                           value="<?= $type ?>" 
                           required
                           class="sr-only peer edit-job-type"
                           data-type="<?= $type ?>">
                    <div class="p-3 text-center rounded-xl border-2 border-slate-200 peer-checked:border-blue-500 peer-checked:bg-blue-50 cursor-pointer transition-all duration-300 hover:border-blue-300">
                      <i class="fas 
                          <?= $type === 'full-time' ? 'fa-calendar-day' : 
                             ($type === 'part-time' ? 'fa-clock' : 
                             ($type === 'contract' ? 'fa-file-contract' : 
                             ($type === 'internship' ? 'fa-graduation-cap' : 
                             ($type === 'remote' ? 'fa-globe' : 'fa-building')))) ?> 
                        text-slate-600 mb-2"></i>
                      <p class="font-medium text-slate-900"><?= ucfirst(str_replace('-', ' ', $type)) ?></p>
                    </div>
                  </label>
                  <?php endforeach; ?>
                </div>
              </div>

              <!-- Location -->
              <div>
                <label class="block text-sm font-medium text-slate-900 mb-2">
                  State <span class="text-red-500">*</span>
                </label>
                <select name="state" 
                        id="editState"
                        required
                        class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white appearance-none">
                  <option value="">Select State</option>
                  <option value="Johor">Johor</option>
                  <option value="Kedah">Kedah</option>
                  <option value="Kelantan">Kelantan</option>
                  <option value="Melaka">Melaka</option>
                  <option value="Negeri Sembilan">Negeri Sembilan</option>
                  <option value="Pahang">Pahang</option>
                  <option value="Penang">Penang</option>
                  <option value="Perak">Perak</option>
                  <option value="Perlis">Perlis</option>
                  <option value="Sabah">Sabah</option>
                  <option value="Sarawak">Sarawak</option>
                  <option value="Selangor">Selangor</option>
                  <option value="Terengganu">Terengganu</option>
                  <option value="Kuala Lumpur">Kuala Lumpur</option>
                  <option value="Labuan">Labuan</option>
                  <option value="Putrajaya">Putrajaya</option>
                </select>
              </div>

              <div>
                <label class="block text-sm font-medium text-slate-900 mb-2">
                  City <span class="text-red-500">*</span>
                </label>
                <input type="text" 
                       name="city" 
                       id="editCity"
                       placeholder="e.g., Petaling Jaya, Cyberjaya"
                       class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white">
              </div>
            </div>

            <!-- Right Column -->
            <div class="space-y-6">
              <!-- Compensation -->
              <div>
                <label class="block text-sm font-medium text-slate-900 mb-2">
                  Salary Range <span class="text-red-500">*</span>
                </label>
                <input type="text" 
                       name="salary_range" 
                       id="editSalaryRange"
                       placeholder="e.g., RM 5,000 - RM 8,000 per month"
                       class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white">
              </div>

              <div>
                <label class="block text-sm font-medium text-slate-900 mb-2">
                  Application Email <span class="text-red-500">*</span>
                </label>
                <input type="email" 
                       name="company_email" 
                       id="editCompanyEmail"
                       required
                       placeholder="careers@company.com"
                       class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white">
              </div>

              <!-- Skills -->
              <div>
                <label class="block text-sm font-medium text-slate-900 mb-2">
                  Required Skills <span class="text-red-500">*</span>
                </label>
                <div id="editSkillsContainer" class="min-h-[100px] p-4 rounded-xl border-2 border-dashed border-slate-200 bg-slate-50">
                  <div id="editSkillTags" class="flex flex-wrap gap-2 mb-4">
                    <!-- Skill tags will appear here -->
                  </div>
                  
                  <div class="flex gap-2">
                    <input type="text" 
                           id="editSkillInput" 
                           placeholder="Type a skill and press Enter"
                           class="flex-1 px-4 py-2 rounded-lg border border-slate-300 focus:border-purple-500 focus:ring-2 focus:ring-purple-200 outline-none">
                    <button type="button" 
                            onclick="addEditSkill()"
                            class="px-4 py-2 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-lg font-medium hover:shadow-lg transition-all duration-300">
                      <i class="fas fa-plus"></i> Add
                    </button>
                  </div>
                </div>
                <input type="hidden" name="skills" id="editSkillsHidden">
              </div>
            </div>
          </div>
          
          <!-- Job Requirements -->
          <div class="mt-6">
            <label class="block text-sm font-medium text-slate-900 mb-2">
              Job Requirements <span class="text-red-500">*</span>
            </label>

            <div id="editRequirementsEditor" class="h-48"></div>
            <input type="hidden" name="job_requirements" id="editRequirementsHidden">
          </div>

          <!-- Description -->
          <div class="mt-6">
            <label class="block text-sm font-medium text-slate-900 mb-2">
              Job Description <span class="text-red-500">*</span>
            </label>
            <div id="editDescriptionEditor" class="h-64">
              <!-- Quill Editor will be inserted here -->
            </div>
            <input type="hidden" name="job_description" id="editDescriptionHidden">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" onclick="closeEditModal()" 
                  class="px-4 py-2 border border-slate-300 text-slate-700 rounded-lg font-medium hover:bg-slate-50 transition-all duration-300">
            Cancel
          </button>
          <button type="submit" 
                  class="px-4 py-2 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-lg font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
            <i class="fas fa-save mr-2"></i> Update Job
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- SweetAlert2 JS -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  
  <!-- Quill Editor JS -->
  <script src="https://cdn.quilljs.com/1.3.7/quill.min.js"></script>

  <script>
    // Mobile Menu Toggle
    document.getElementById('menuToggle')?.addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('active');
    });

    // Job type filter
    document.getElementById('jobTypeFilter')?.addEventListener('change', function() {
      const status = new URLSearchParams(window.location.search).get('status') || 'all';
      const type = this.value;
      window.location.href = `?status=${status}&type=${type}`;
    });

    function showActiveEditWarning() {
      Swal.fire({
        icon: 'info',
        title: 'Editing Disabled',
        text: 'This job is already posted and cannot be edited.',
        confirmButtonText: 'OK',
        confirmButtonColor: '#2563eb'
      });
    }

    // Delete confirmation
    function confirmDelete() {
      return confirm('Are you sure you want to delete this job posting? This action cannot be undone.');
    }

    // Initialize Quill Editor for edit modal
    let editQuill = null;
    let requirementsQuill = null;

    // Edit Job Functions
    let editSkills = [];
    
    function editJob(jobId) {
      // Fetch job data from PHP array
      const jobData = <?= json_encode($all_jobs_data) ?>[jobId];

      if (jobData.status === 'active') {
          Swal.fire({
            icon: 'info',
            title: 'Editing Disabled',
            text: 'This job is already posted and cannot be edited.',
            confirmButtonText: 'OK',
            confirmButtonColor: '#2563eb'
          });
          return;
        }
      
      if (!jobData) {
        Swal.fire('Error', 'Job not found!', 'error');
        return;
      }

      // Populate form fields
      document.getElementById('editJobId').value = jobId;
      document.getElementById('editJobTitle').value = jobData.job_title || '';
      document.getElementById('editState').value = jobData.state || '';
      document.getElementById('editCity').value = jobData.city || '';
      document.getElementById('editSalaryRange').value = jobData.salary_range || '';
      document.getElementById('editCompanyEmail').value = jobData.company_email || '';
      
      // Set job type
      const jobType = jobData.job_type || 'full-time';
      document.querySelectorAll('.edit-job-type').forEach(radio => {
        if (radio.value === jobType) {
          radio.checked = true;
        }
      });
      
      // Set skills
      editSkills = Array.isArray(jobData.skills_array)
        ? jobData.skills_array
        : [];

      updateEditSkillTags();

      
      // Initialize Quill editor if not already done
      if (!editQuill) {
        editQuill = new Quill('#editDescriptionEditor', {
          theme: 'snow',
          modules: {
            toolbar: [
              [{ 'header': [1, 2, 3, false] }],
              ['bold', 'italic', 'underline'],
              [{ 'list': 'ordered'}, { 'list': 'bullet' }],
              ['link', 'clean']
            ]
          }
        });
      }

      if (!requirementsQuill) {
      requirementsQuill = new Quill('#editRequirementsEditor', {
        theme: 'snow',
        modules: {
          toolbar: [
            ['bold', 'italic', 'underline'],
            [{ list: 'ordered' }, { list: 'bullet' }],
            ['clean']
          ]
        }
      });
    }

      
      // Set description
      editQuill.root.innerHTML = jobData.job_description || '';
      requirementsQuill.root.innerHTML = jobData.job_requirements || '';
      
      // Show modal
      document.getElementById('editJobModal').style.display = 'flex';
      document.body.style.overflow = 'hidden';
    }
    
    function closeEditModal() {
      document.getElementById('editJobModal').style.display = 'none';
      document.body.style.overflow = 'auto';
    }
    
    // View Job Functions
    function viewJob(jobId) {
      const jobData = <?= json_encode($all_jobs_data) ?>[jobId];
      
      if (!jobData) {
        Swal.fire('Error', 'Job not found!', 'error');
        return;
      }

      const skills = Array.isArray(jobData.skills_array)
      ? jobData.skills_array
      : [];

      const skillsHtml = skills.length > 0 
        ? skills.map(skill => `<span class="skill-tag">${skill}</span>`).join('')
        : '<span class="text-slate-400">No skills specified</span>';
      
      const html = `
        <div class="space-y-6">
          <div class="job-detail-row">
            <div class="job-detail-label">Job Title</div>
            <div class="job-detail-value font-bold text-lg">${jobData.job_title}</div>
          </div>
          
          <div class="job-detail-row">
            <div class="job-detail-label">Job Type</div>
            <div class="job-detail-value">
              <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium
                ${jobData.job_type === 'full-time' ? 'bg-blue-100 text-blue-800' :
                   jobData.job_type === 'part-time' ? 'bg-purple-100 text-purple-800' :
                   jobData.job_type === 'remote' ? 'bg-green-100 text-green-800' :
                   jobData.job_type === 'contract' ? 'bg-yellow-100 text-yellow-800' : 'bg-slate-100 text-slate-800'}">
                ${jobData.job_type ? ucFirst(jobData.job_type.replace('-', ' ')) : 'Not specified'}
              </span>
            </div>
          </div>
          
          <div class="job-detail-row">
            <div class="job-detail-label">Location</div>
            <div class="job-detail-value">
              ${jobData.city && jobData.state ? `${jobData.city}, ${jobData.state}` : 
                jobData.state ? jobData.state : 'Not specified'}
            </div>
          </div>
          
          <div class="job-detail-row">
            <div class="job-detail-label">Salary Range</div>
            <div class="job-detail-value">
              ${jobData.salary_range || '<span class="text-slate-400">Not specified</span>'}
            </div>
          </div>
          
          <div class="job-detail-row">
            <div class="job-detail-label">Application Email</div>
            <div class="job-detail-value">
              <a href="mailto:${jobData.company_email}" class="text-blue-600 hover:text-blue-800">
                ${jobData.company_email}
              </a>
            </div>
          </div>
          
          <div class="job-detail-row">
            <div class="job-detail-label">Required Skills</div>
            <div class="job-detail-value">
              <div class="flex flex-wrap gap-2">${skillsHtml}</div>
            </div>
          </div>
          
          <div class="job-detail-row !border-none">
            <div class="job-detail-label">Job Description</div>
            <div class="job-detail-value">
              <div class="description-content p-4 bg-slate-50 rounded-xl">
                ${jobData.job_description || '<span class="text-slate-400">No description provided</span>'}
              </div>
            </div>
          </div>

          <div class="job-detail-row !border-none">
            <div class="job-detail-label">Requirements</div>
            <div class="job-detail-value">
              <div class="description-content p-4 bg-slate-50 rounded-xl">
                ${jobData.job_requirements
                  ? jobData.job_requirements
                  : '<span class="text-slate-400">No requirements specified</span>'}
              </div>
            </div>
          </div>

        </div>
      `;
      
      document.getElementById('viewJobContent').innerHTML = html;
      document.getElementById('viewJobModal').style.display = 'flex';
      document.body.style.overflow = 'hidden';
    }
    
    function closeViewModal() {
      document.getElementById('viewJobModal').style.display = 'none';
      document.body.style.overflow = 'auto';
    }
    
    // Helper function to capitalize first letter
    function ucFirst(str) {
      return str.charAt(0).toUpperCase() + str.slice(1);
    }
    
    // Skills management for edit modal
    function addEditSkill() {
      const input = document.getElementById('editSkillInput');
      const skill = input.value.trim();
      
      if (skill && !editSkills.includes(skill)) {
        editSkills.push(skill);
        updateEditSkillTags();
        input.value = '';
        input.focus();
      }
    }
    
    function removeEditSkill(skill) {
      editSkills = editSkills.filter(s => s !== skill);
      updateEditSkillTags();
    }

    function updateStatus(jobId, status) {
  fetch('job_postings.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
    body: `change_status=1&job_id=${jobId}&status=${status}`
  })
  .then(() => location.reload());
}

    function handleStatusChange(select, jobId) {
      const newStatus = select.value;
      const oldStatus = select.dataset.current;

      if (newStatus === 'active') {
        Swal.fire({
          icon: 'info',
          title: 'Publish via Wizard',
          text: 'Please complete the job creation wizard to publish this job.',
          confirmButtonText: 'Continue'
        }).then(() => {
          window.location.href = `job_create_step4.php?job_id=${jobId}`;
        });

        // revert dropdown
        select.value = oldStatus;
        return;
      }

      // draft / closed → normal update
      updateStatus(jobId, newStatus);
    }

    function updateEditSkillTags() {
      const container = document.getElementById('editSkillTags');
      const hiddenInput = document.getElementById('editSkillsHidden');
      
      container.innerHTML = '';
      editSkills.forEach(skill => {
        const tag = document.createElement('div');
        tag.className = 'skill-tag';
        tag.innerHTML = `
          ${skill}
          <span class="skill-tag-remove" onclick="removeEditSkill('${skill}')">
            <i class="fas fa-times"></i>
          </span>
        `;
        container.appendChild(tag);
      });
      
      hiddenInput.value = editSkills.join(',');
    }
    
    // Enter key adds skill
    document.getElementById('editSkillInput')?.addEventListener('keypress', function(e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        addEditSkill();
      }
    });
    
document.getElementById('editJobForm')?.addEventListener('submit', function(e) {
  e.preventDefault();

  // Update hidden fields
  if (editQuill) {
    document.getElementById('editDescriptionHidden').value = editQuill.root.innerHTML;
    document.getElementById('editRequirementsHidden').value =
    requirementsQuill.root.innerHTML;

  }
  document.getElementById('editSkillsHidden').value = editSkills.join(',');

  const formData = new FormData(this);
  const submitBtn = this.querySelector('button[type="submit"]');
  const originalBtnText = submitBtn.innerHTML;

  submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Updating...';
  submitBtn.disabled = true;

  if (!editSkills.length) {
  Swal.fire('Missing Skills', 'Please add at least one skill', 'warning');
  submitBtn.disabled = false;
  submitBtn.innerHTML = originalBtnText;
  return;
}

if (!requirementsQuill.root.innerText.trim()) {
  Swal.fire('Missing Requirements', 'Job requirements are required', 'warning');
  submitBtn.disabled = false;
  submitBtn.innerHTML = originalBtnText;
  return;
}


  fetch('job_postings.php', {
    method: 'POST',
    body: formData
  })
  .then(response => response.text())
  .then(text => {
    console.log('RAW RESPONSE FROM SERVER:', text);

    let data;
    try {
      data = JSON.parse(text);
    } catch (e) {
      Swal.fire({
        icon: 'error',
        title: 'Server Error (Not JSON)',
        html: `<pre style="text-align:left;white-space:pre-wrap;">${text}</pre>`
      });
      return;
    }

    if (data.success) {
      Swal.fire('Success!', data.message, 'success')
        .then(() => location.reload());
    } else {
      Swal.fire('Error!', data.message, 'error');
    }
  })
  .catch(err => {
    console.error(err);
    Swal.fire('Fatal Error', 'Check console & server logs', 'error');
  })
  .finally(() => {
    submitBtn.innerHTML = originalBtnText;
    submitBtn.disabled = false;
  });
}); // ✅ THIS LINE WAS MISSING

    
    // Close modals when clicking outside
    window.addEventListener('click', function(e) {
      if (e.target.id === 'viewJobModal') closeViewModal();
      if (e.target.id === 'editJobModal') closeEditModal();
    });
    
    // Show success/error messages
    <?php if (isset($_SESSION['success_message'])): ?>
    Swal.fire({
      icon: 'success',
      title: 'Success!',
      text: '<?= $_SESSION['success_message'] ?>',
      toast: true,
      position: 'top-end',
      showConfirmButton: false,
      timer: 3000,
      timerProgressBar: true
    });
    <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error_message'])): ?>
    Swal.fire({
      icon: 'error',
      title: 'Error!',
      text: '<?= $_SESSION['error_message'] ?>',
      toast: true,
      position: 'top-end',
      showConfirmButton: false,
      timer: 3000,
      timerProgressBar: true
    });
    <?php unset($_SESSION['error_message']); ?>
    <?php endif; ?>
  </script>

  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const params = new URLSearchParams(window.location.search);

      if (params.get('status') === 'draft_saved') {
        Swal.fire({
          title: 'Draft Saved',
          text: 'Your job has been saved as a draft. You can publish it anytime.',
          icon: 'success',
          confirmButtonText: 'Got it',
          timer: 3000,
          timerProgressBar: true,
          background: '#ffffff',
          color: '#0f172a',
          confirmButtonColor: '#2563eb',
          customClass: {
            popup: 'rounded-2xl shadow-xl'
          }
        })
      }
    });
  </script>

  <script src="../assets/js/responsive.js"></script>
</body>
</html>
