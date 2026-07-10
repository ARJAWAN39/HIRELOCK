<?php
session_start();
require '../db_connect.php';

// Protect route - only HR users
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

// Get HR user data
$hr_id = $_SESSION['user_id'];
$hr_name = $_SESSION['name'];
$hr_email = $_SESSION['email'];
$company_id = $_SESSION['company_id'] ?? null;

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

// Get company name
$company_name = $company_id
    ? scalar($conn, "SELECT company_name FROM companies WHERE id = ?", "i", [$company_id])
    : "Your Company";

// HR Dashboard Stats
$total_jobs = scalar($conn, "SELECT COUNT(*) FROM job_postings WHERE company_id = ?", "i", [$company_id]);
$total_applicants = scalar($conn, "
    SELECT COUNT(DISTINCT a.id) 
    FROM applications a 
    JOIN job_postings j ON a.job_id = j.id 
    WHERE j.company_id = ?
", "i", [$company_id]);
$shortlisted = scalar($conn, "
    SELECT COUNT(DISTINCT a.id) 
    FROM applications a 
    JOIN job_postings j ON a.job_id = j.id 
    WHERE j.company_id = ? AND a.status = 'shortlisted'
", "i", [$company_id]);
$pending_reviews = scalar($conn, "
    SELECT COUNT(DISTINCT a.id) 
    FROM applications a 
    JOIN job_postings j ON a.job_id = j.id 
    WHERE j.company_id = ? AND a.status = 'pending'
", "i", [$company_id]);
$hired = scalar($conn, "
    SELECT COUNT(DISTINCT a.id) 
    FROM applications a 
    JOIN job_postings j ON a.job_id = j.id 
    WHERE j.company_id = ? AND a.status = 'hired'
", "i", [$company_id]);

// This month applications
$this_month_applications = scalar($conn, "
    SELECT COUNT(DISTINCT a.id) 
    FROM applications a 
    JOIN job_postings j ON a.job_id = j.id 
    WHERE j.company_id = ? 
    AND MONTH(a.created_at) = MONTH(CURRENT_DATE())
    AND YEAR(a.created_at) = YEAR(CURRENT_DATE())
", "i", [$company_id]);

$monthly_applications = [];

if ($company_id) {
    $stmt = $conn->prepare("
        SELECT 
            DATE_FORMAT(a.created_at, '%b') AS month,
            COUNT(*) AS count
        FROM applications a
        JOIN job_postings j ON a.job_id = j.id
        WHERE j.company_id = ?
          AND a.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY YEAR(a.created_at), MONTH(a.created_at), DATE_FORMAT(a.created_at, '%b')
        ORDER BY YEAR(a.created_at), MONTH(a.created_at)
        LIMIT 6
    ");

    $stmt->bind_param("i", $company_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $monthly_applications[] = $row;
    }

    $stmt->close();
}

// Recent applications
$recent_applications = null;

if ($company_id) {
    $stmt = $conn->prepare("
        SELECT a.id, a.candidate_name, a.candidate_email,
               j.job_title, a.status, a.created_at, a.match_score
        FROM applications a
        JOIN job_postings j ON a.job_id = j.id
        WHERE j.company_id = ?
        ORDER BY a.created_at DESC
        LIMIT 5
    ");
    $stmt->bind_param("i", $company_id);
    $stmt->execute();
    $recent_applications = $stmt->get_result();
}

$top_jobs = null;

if ($company_id) {
    $stmt = $conn->prepare("
        SELECT j.job_title,
               COUNT(a.id) AS applicant_count,
               j.status AS job_status
        FROM job_postings j
        LEFT JOIN applications a ON j.id = a.job_id
        WHERE j.company_id = ?
        GROUP BY j.id, j.job_title, j.status
        ORDER BY applicant_count DESC, j.created_at DESC
        LIMIT 5
    ");
    $stmt->bind_param("i", $company_id);
    $stmt->execute();
    $top_jobs = $stmt->get_result();
}

// Calculate application success rate
$success_rate = $total_applicants > 0 ? round(($hired / $total_applicants) * 100, 1) : 0;

function timeAgo($date) {
  $diff = time() - strtotime($date);
  if ($diff < 3600) return floor($diff / 60) . ' min ago';
  if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
  if ($diff < 172800) return 'Yesterday';
  return floor($diff / 86400) . ' days ago';
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>HR Dashboard | HIRELOCK</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/landing.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  
  <!-- SweetAlert2 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

  <!-- Chart.js -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    .status-badge {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    
    .status-pending {
      background-color: #fef3c7;
      color: #92400e;
      border: 1px solid #fbbf24;
    }
    
    .status-shortlisted {
      background-color: #d1fae5;
      color: #065f46;
      border: 1px solid #10b981;
    }
    
    .status-hired {
      background-color: #dbeafe;
      color: #1e40af;
      border: 1px solid #3b82f6;
    }
    
    .status-rejected {
      background-color: #fee2e2;
      color: #991b1b;
      border: 1px solid #ef4444;
    }
    
    .job-status-active {
      background-color: #d1fae5;
      color: #065f46;
      border: 1px solid #10b981;
    }
    
    .job-status-draft {
      background-color: #fef3c7;
      color: #92400e;
      border: 1px solid #fbbf24;
    }
    
    .job-status-closed {
      background-color: #e5e7eb;
      color: #374151;
      border: 1px solid #9ca3af;
    }
    
    .action-btn {
      transition: all 0.2s ease;
      font-size: 12px;
      font-weight: 500;
    }
    
    .action-btn:hover {
      transform: translateY(-1px);
      box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }
    
    .table-row {
      transition: background-color 0.2s ease;
    }
    
    .table-row:hover {
      background-color: #f8fafc;
    }
    
    .gradient-text {
      background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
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
      <a href="hr_dashboard.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl bg-gradient-to-r from-blue-50 to-blue-100/50 text-blue-700 font-medium">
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
            HR <span class="gradient-text">Dashboard</span>
          </h1>
          <p class="text-slate-600">Welcome back, <?= htmlspecialchars($hr_name) ?>! Here's your hiring overview at <?= htmlspecialchars($company_name) ?>.</p>
        </div>
        <div class="flex items-center gap-3">
          <a href="job_create_step1.php?new=1" 
            class="cursor-pointer px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
            <i class="fas fa-plus mr-2"></i> New Job
          </a>
        </div>
      </div>

      <!-- Stats Grid -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4 lg:gap-6 mb-8">
        <!-- Active Jobs -->
        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-50 to-blue-100 flex items-center justify-center">
              <i class="fas fa-briefcase text-blue-600 text-xl"></i>
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($total_jobs) ?></div>
          <div class="text-sm text-slate-500">Active Jobs</div>
          <div class="mt-1 text-xs text-blue-600">
            Manage postings
          </div>
        </div>

        <!-- Total Applicants -->
        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-50 to-green-100 flex items-center justify-center">
              <i class="fas fa-users text-green-600 text-xl"></i>
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($total_applicants) ?></div>
          <div class="text-sm text-slate-500">Total Applicants</div>
          <div class="mt-1 text-xs text-green-600">
            +<?= $this_month_applications ?> this month
          </div>
        </div>

        <!-- Pending Reviews -->
        <div class="stat-card glass-card p-5 <?= $pending_reviews > 0 ? 'ring-2 ring-yellow-400/40' : '' ?>">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-yellow-50 to-yellow-100 flex items-center justify-center">
              <i class="fas fa-clock text-yellow-600 text-xl"></i>
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($pending_reviews) ?></div>
          <div class="text-sm text-slate-500">Pending Reviews</div>
          <?php if ($pending_reviews > 0): ?>
          <div class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-yellow-700 bg-yellow-50 px-2 py-0.5 rounded-full">
            <i class="fas fa-exclamation-circle"></i>
            Requires attention
          </div>
          <?php else: ?>
          <div class="mt-2 text-xs font-medium text-green-600">All Caught Up</div>
          <?php endif; ?>
        </div>

        <!-- Shortlisted -->
        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-50 to-purple-100 flex items-center justify-center">
              <i class="fas fa-star text-purple-600 text-xl"></i>
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($shortlisted) ?></div>
          <div class="text-sm text-slate-500">Shortlisted</div>
          <div class="mt-1 text-xs text-purple-600">
            Ready for interviews
          </div>
        </div>

        <!-- Hired -->
        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-emerald-50 to-emerald-100 flex items-center justify-center">
              <i class="fas fa-trophy text-emerald-600 text-xl"></i>
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($hired) ?></div>
          <div class="text-sm text-slate-500">Hired</div>
          <div class="mt-1 text-xs text-emerald-600">
            <?= $success_rate ?>% success rate
          </div>
        </div>
      </div>

      <!-- Charts & Quick Actions (Side by Side) -->
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:gap-8 mb-8">
        <!-- Chart - Takes 2 columns -->
        <div class="lg:col-span-2 glass-card p-6">
          <div class="flex items-center justify-between mb-6">
            <div>
              <h3 class="text-xl font-bold text-slate-900 mb-1">Application Trends</h3>
              <p class="text-sm text-slate-500">Last 6 months overview</p>
            </div>
            <select class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-sm outline-none">
              <option>Last 6 Months</option>
              <option>Last Year</option>
              <option>Custom Range</option>
            </select>
          </div>
          <div class="h-64">
            <?php if (count($monthly_applications) > 0): ?>
              <canvas id="applicationChart"></canvas>
            <?php else: ?>
              <div class="h-full flex items-center justify-center text-slate-500">
                <div class="text-center">
                  <i class="fas fa-chart-line text-3xl mb-2"></i>
                  <p class="font-medium">No data available</p>
                  <p class="text-sm">Applications will appear once candidates apply</p>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Quick Actions - Takes 1 column -->
        <div class="glass-card p-6">
          <div class="flex items-center gap-2 mb-6">
            <i class="fas fa-bolt text-yellow-500 text-lg"></i>
            <h3 class="text-xl font-bold text-slate-900">Quick Actions</h3>
          </div>
         
          <div class="space-y-4">
            <a href="job_create_step1.php?new=1"
            class="group w-full flex items-center justify-between p-4
                    bg-blue-50 border border-blue-200
                    rounded-xl
                    hover:shadow-md hover:border-blue-300
                    transition-all duration-300">

              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center">
                  <i class="fas fa-plus text-white"></i>
                </div>
                <div>
                  <p class="font-semibold text-slate-900">Post New Job</p>
                  <p class="text-sm text-slate-500">Create a job posting</p>
                </div>
              </div>

              <i class="fas fa-chevron-right text-blue-600 group-hover:translate-x-1 transition-transform"></i>
            </a>

            <a href="candidates.php"
            class="group w-full flex items-center justify-between p-4
                    bg-green-50 border border-green-200
                    rounded-xl
                    hover:shadow-md hover:border-green-300
                    transition-all duration-300">

              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-500 to-emerald-600 flex items-center justify-center">
                  <i class="fas fa-user-check text-white"></i>
                </div>
                <div>
                  <p class="font-semibold text-slate-900">Review Candidates</p>
                  <p class="text-sm text-slate-500"><?= $pending_reviews ?> pending reviews</p>
                </div>
              </div>

              <i class="fas fa-chevron-right text-green-600 group-hover:translate-x-1 transition-transform"></i>
            </a>


            <a href="reports.php"
            class="group w-full flex items-center justify-between p-4
                    bg-purple-50 border border-purple-200
                    rounded-xl
                    hover:shadow-md hover:border-purple-300
                    transition-all duration-300">

              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-purple-500 to-violet-600 flex items-center justify-center">
                  <i class="fas fa-chart-pie text-white"></i>
                </div>
                <div>
                  <p class="font-semibold text-slate-900">View Reports</p>
                  <p class="text-sm text-slate-500">Hiring analytics</p>
                </div>
              </div>

              <i class="fas fa-chevron-right text-purple-600 group-hover:translate-x-1 transition-transform"></i>
            </a>

          </div>
        </div>
      </div>

      <!-- Two Sections Below (Top Jobs & Recent Applications) -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 lg:gap-8 mb-8">
        <!-- Top Jobs -->
        <div class="glass-card p-6">
          <div class="flex items-center justify-between mb-6">
            <div>
              <h3 class="text-xl font-bold text-slate-900 mb-1">Top Jobs</h3>
              <p class="text-sm text-slate-500">Most applied positions</p>
            </div>
            <a href="job_postings.php" class="group flex items-center gap-2 text-blue-600 font-medium hover:text-blue-800 text-sm">
              View All
              <i class="fas fa-arrow-right group-hover:translate-x-1 transition-transform"></i>
            </a>
          </div>

          <div class="space-y-4">
            <?php 
            $rank = 1;
            if ($top_jobs && $top_jobs->num_rows > 0): 
              while ($job = $top_jobs->fetch_assoc()):
            ?>
            <div class="flex items-center justify-between p-4 rounded-lg border border-slate-100 hover:bg-slate-50 transition-colors">
              <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-lg bg-slate-100 flex items-center justify-center text-sm font-bold text-slate-700">
                  <?= $rank++ ?>
                </div>
                <div>
                  <p class="font-medium text-slate-900 truncate max-w-[180px]">
                    <?= htmlspecialchars($job['job_title']) ?>
                  </p>
                  <div class="flex items-center gap-2 mt-1">
                    <span class="text-xs text-slate-500">
                      <?= $job['applicant_count'] ?> applicant<?= $job['applicant_count'] != 1 ? 's' : '' ?>
                    </span>
                    <span class="status-badge <?= 'job-status-' . $job['job_status'] ?>">
                      <?= ucfirst($job['job_status']) ?>
                    </span>
                  </div>
                </div>
              </div>
            </div>
            <?php endwhile; ?>
            <?php else: ?>
              <div class="text-center py-8">
                <div class="w-16 h-16 mx-auto rounded-full bg-slate-50 flex items-center justify-center mb-4">
                  <i class="fas fa-briefcase text-slate-400 text-xl"></i>
                </div>
                <p class="text-slate-600 font-medium mb-2">No jobs posted yet</p>
                <a href="job_postings.php?action=new" 
                  class="inline-flex items-center gap-2 px-4 py-2 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-lg font-medium hover:shadow-lg transition-all text-sm">
                  <i class="fas fa-plus"></i> Create First Job
                </a>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Recent Applications -->
        <div class="glass-card p-6">
          <div class="flex items-center justify-between mb-6">
            <div>
              <h3 class="text-xl font-bold text-slate-900 mb-1">Recent Applications</h3>
              <p class="text-sm text-slate-500">Latest candidate submissions</p>
            </div>
            <a href="candidates.php" class="group flex items-center gap-2 text-blue-600 font-medium hover:text-blue-800">
              View All
              <i class="fas fa-arrow-right group-hover:translate-x-1 transition-transform"></i>
            </a>
          </div>

          <div class="space-y-3">
            <?php if ($recent_applications && $recent_applications->num_rows > 0): ?>
              <?php while ($app = $recent_applications->fetch_assoc()): ?>
                <div class="flex items-center justify-between p-4 rounded-lg border border-slate-100 hover:bg-slate-50 transition-colors">
                  <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-gradient-to-br from-blue-50 to-indigo-50 flex items-center justify-center">
                      <span class="font-medium text-slate-700 text-sm">
                        <?= strtoupper(substr($app['candidate_name'], 0, 1)) ?>
                      </span>
                    </div>
                    <div class="min-w-0 flex-1">
                      <p class="font-medium text-slate-900 truncate"><?= htmlspecialchars($app['candidate_name']) ?></p>
                      <p class="text-xs text-slate-500 truncate"><?= htmlspecialchars($app['job_title']) ?></p>
                    </div>
                  </div>
                  <div class="flex items-center gap-3">
                    <span class="status-badge status-<?= $app['status'] ?>">
                      <?php if ($app['status'] == 'pending'): ?>
                        <i class="fas fa-clock text-xs"></i>
                      <?php elseif ($app['status'] == 'shortlisted'): ?>
                        <i class="fas fa-star text-xs"></i>
                      <?php elseif ($app['status'] == 'hired'): ?>
                        <i class="fas fa-trophy text-xs"></i>
                      <?php else: ?>
                        <i class="fas fa-times text-xs"></i>
                      <?php endif; ?>
                      <?= ucfirst($app['status']) ?>
                    </span>
                    <a href="view_application.php?id=<?= $app['id'] ?>" 
                      class="p-2 text-slate-400 hover:text-blue-600 transition-colors">
                      <i class="fas fa-chevron-right"></i>
                    </a>
                  </div>
                </div>
              <?php endwhile; ?>
            <?php else: ?>
              <div class="text-center py-8">
                <div class="w-16 h-16 mx-auto rounded-full bg-slate-50 flex items-center justify-center mb-4">
                  <i class="fas fa-users text-slate-400 text-xl"></i>
                </div>
                <p class="text-slate-600 font-medium mb-2">No applications yet</p>
                <p class="text-sm text-slate-500 mb-4">Create job postings to start receiving applications</p>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Full Width Table (Optional - Remove if not needed) -->
      <!-- <div class="glass-card p-6">
        <div class="flex items-center justify-between mb-6">
          <div>
            <h3 class="text-xl font-bold text-slate-900 mb-1">Application Details</h3>
            <p class="text-sm text-slate-500">Complete application overview</p>
          </div>
        </div>
        Table would go here
      </div> -->
    </div>
  </div>

  <!-- SweetAlert2 JS -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <script>
    // Mobile Menu Toggle
    document.getElementById('menuToggle')?.addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('active');
    });

    // Chart.js
    document.addEventListener('DOMContentLoaded', function() {
      <?php if (count($monthly_applications) > 0): ?>
      const ctx = document.getElementById('applicationChart').getContext('2d');
      const months = <?= json_encode(array_column($monthly_applications, 'month')) ?>;
      const counts = <?= json_encode(array_column($monthly_applications, 'count')) ?>;
      
      const applicationChart = new Chart(ctx, {
        type: 'bar',
        data: {
          labels: months,
          datasets: [{
            label: 'Applications',
            data: counts,
            backgroundColor: 'rgba(37, 99, 235, 0.6)',
            borderColor: '#2563eb',
            borderWidth: 1,
            borderRadius: 8,
            maxBarThickness: 40
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: {
              display: false
            },
            tooltip: {
              backgroundColor: 'rgba(255, 255, 255, 0.95)',
              titleColor: '#0f172a',
              bodyColor: '#475569',
              borderColor: '#e2e8f0',
              borderWidth: 1,
              padding: 12,
              callbacks: {
                label: function(context) {
                  return `Applications: ${context.parsed.y}`;
                }
              }
            }
          },
          scales: {
            x: {
              grid: {
                display: false
              },
              ticks: {
                color: '#64748b'
              }
            },
            y: {
              beginAtZero: true,
              grid: {
                color: 'rgba(226, 232, 240, 0.5)'
              },
              ticks: {
                stepSize: 1,
                color: '#64748b'
              }
            }
          }
        }
      });
      <?php endif; ?>

      // Search functionality
      // document.querySelector('input[type="text"]').addEventListener('keypress', function(e) {
      //   if (e.key === 'Enter') {
      //     const searchTerm = this.value.trim();
      //     if (searchTerm) {
      //       window.location.href = `candidates.php?search=${encodeURIComponent(searchTerm)}`;
      //     }
      //   }
      // });

      <?php if (isset($_SESSION['login_success']) && $_SESSION['login_success']): ?>
      setTimeout(() => {
        Swal.fire({
          title: 'Welcome Back!',
          html: `
            <div class="text-center">
              <div class="w-20 h-20 mx-auto mb-4 rounded-full bg-gradient-to-br from-green-500 to-emerald-500 flex items-center justify-center">
                <i class="fas fa-users text-white text-2xl"></i>
              </div>
              <p class="text-xl font-bold text-slate-900 mb-1">Hello, <?= htmlspecialchars($hr_name) ?>!</p>
              <p class="text-slate-600">Ready to manage your hiring process at <span class="font-semibold"><?= htmlspecialchars($company_name) ?></span></p>
            </div>
          `,
          icon: 'success',
          showConfirmButton: true,
          confirmButtonText: 'Continue to Dashboard',
          confirmButtonColor: '#10b981',
          timer: 3000,
          timerProgressBar: true,
          backdrop: 'rgba(8, 47, 73, 0.3)'
        });
      }, 500);
      <?php unset($_SESSION['login_success']); ?>
      <?php endif; ?>
    });
  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>