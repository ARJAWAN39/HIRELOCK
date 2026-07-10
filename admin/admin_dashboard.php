<?php
session_start();
require '../db_connect.php';

// protect
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// helper to get single value
function scalar($conn, $sql, $types = null, $params = []) {
    $stmt = $conn->prepare($sql);
    if ($types) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_row();
    $stmt->close();
    return $row ? $row[0] : 0;
}

// Stats
$total_requests   = scalar($conn, "SELECT COUNT(*) FROM companies");
$pending_requests = scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'pending' AND email_verified_at IS NOT NULL");
$approved_requests= scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'approved'");
$rejected_requests= scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'rejected'");
$hr_users         = scalar($conn, "SELECT COUNT(*) FROM users WHERE role = 'hr'");
$active_companies = scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'approved'");

// echo "SELECT COUNT(DISTINCT company_name) FROM access_requests WHERE status = 'approved'";
// Calculate real approval rate
$approval_rate = $total_requests > 0 ? round(($approved_requests / $total_requests) * 100, 1) : 0;

// Monthly trend data
$monthly_data = [];
$month_query = $conn->query("
    SELECT DATE_FORMAT(created_at, '%b') as month, 
           COUNT(*) as count 
    FROM companies
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m'), DATE_FORMAT(created_at, '%b')
    ORDER BY MIN(created_at) DESC 
    LIMIT 6
");

while ($row = $month_query->fetch_assoc()) {
    $monthly_data[] = $row;
}
$monthly_data = array_reverse($monthly_data);

// Recent requests (limit 10)
$recent = $conn->query("
    SELECT id, company_name, company_email, ssm_number, status, created_at 
    FROM companies
    ORDER BY created_at DESC 
    LIMIT 5
");

// Top companies (without percentages)
$top_companies = $conn->query("
  SELECT 
    c.id,
    c.company_name,
    COUNT(j.id) AS job_count
  FROM companies c
  LEFT JOIN job_postings j 
    ON j.company_id = c.id
    AND j.status IN ('active', 'closed')
  WHERE c.status = 'approved'
  GROUP BY c.id, c.company_name
  ORDER BY job_count DESC
  LIMIT 5
");


$total_jobs = scalar(
  $conn,
  "SELECT COUNT(*) 
   FROM job_postings 
   WHERE status IN ('active', 'closed')"
);

$verified_this_month = scalar($conn,"
  SELECT COUNT(*) FROM companies
  WHERE status='approved'
  AND MONTH(created_at)=MONTH(CURRENT_DATE())
  AND YEAR(created_at)=YEAR(CURRENT_DATE())
");

function timeAgo($date) {
  $diff = time() - strtotime($date);
  if ($diff < 86400) return 'Today';
  if ($diff < 172800) return 'Yesterday';
  return floor($diff / 86400) . ' days ago';
}

?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Admin Dashboard | HIRELOCK</title>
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
    
    .status-approved {
      background-color: #d1fae5;
      color: #065f46;
      border: 1px solid #10b981;
    }
    
    .status-rejected {
      background-color: #fee2e2;
      color: #991b1b;
      border: 1px solid #ef4444;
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
    <nav class="p-6 space-y-2">
      <a href="admin_dashboard.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl bg-gradient-to-r from-blue-50 to-blue-100/50 text-blue-700 font-medium">
        <i class="fas fa-chart-line w-5"></i>
        <span>Dashboard</span>
      </a>
      <a href="admin_access_requests.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-inbox w-5"></i>
        <span>Access Requests</span>
        <?php if ($pending_requests > 0): ?>
        <span class="ml-auto bg-blue-100 text-blue-800 text-xs font-bold px-2 py-1 rounded-full"><?= $pending_requests ?></span>
        <?php endif; ?>
      </a>
      <a href="admin_companies.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-building w-5"></i>
        <span>Companies</span>
      </a>
      <a href="admin_users.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-users w-5"></i>
        <span>HR Users</span>
      </a>
      <a href="admin_settings.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-cog w-5"></i>
        <span>Settings</span>
      </a>
      <a href="admin_reports.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-chart-bar w-5"></i>
        <span>Reports</span>
      </a>
    </nav>

    <!-- User Profile -->
    <div class="absolute bottom-0 left-0 right-0 p-6 border-t border-slate-200/60">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-500 flex items-center justify-center">
          <span class="text-white font-bold"><?= strtoupper(substr($_SESSION['name'] ?? 'A', 0, 1)) ?></span>
        </div>
        <div class="flex-1 min-w-0">
          <p class="font-medium text-slate-900 truncate"><?= htmlspecialchars($_SESSION['name'] ?? 'Admin') ?></p>
          <p class="text-sm text-slate-500 truncate"><?= htmlspecialchars($_SESSION['email'] ?? 'admin@hirelock.com') ?></p>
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
            Admin <span class="gradient-text">Dashboard</span>
          </h1>
          <p class="text-slate-600">Welcome back, <?= htmlspecialchars($_SESSION['name']) ?>! Here's what's happening with your platform.</p>
        </div>
        <div class="flex items-center gap-3">
          <div class="relative">
            <input type="text" placeholder="Search requests, companies..." 
                   class="pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 w-full lg:w-80">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
          </div>
            <button onclick="window.location.href='admin_access_requests.php?status=pending'"
              class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium">
              <i class="fas fa-clock mr-2"></i> Review Pending
            </button>
        </div>
      </div>

      <!-- Stats Grid -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 lg:gap-6 mb-8">
        <!-- Total Requests -->
        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-50 to-blue-100 flex items-center justify-center">
              <i class="fas fa-inbox text-blue-600 text-xl"></i>
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($total_requests) ?></div>
          <div class="text-sm text-slate-500">Total Requests</div>
            <div class="mt-1 text-xs text-green-600">
              +<?= $verified_this_month ?> this month
            </div>
        </div>

        <!-- Pending -->
        <div class="stat-card glass-card p-5 ring-2 ring-yellow-400/40">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-yellow-50 to-yellow-100 flex items-center justify-center">
              <i class="fas fa-clock text-yellow-600 text-xl"></i>
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($pending_requests) ?></div>
          <div class="text-sm text-slate-500">Pending</div>
          <?php if ($pending_requests > 0): ?>
            <div class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-yellow-700 bg-yellow-50 px-2 py-0.5 rounded-full">
              <i class="fas fa-exclamation-circle"></i>
              Requires attention
            </div>
          <?php else: ?>
            <div class="mt-2 text-xs font-medium text-green-600">
              All Caught Up
            </div>
          <?php endif; ?>

        </div>

        <!-- Approved -->
        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-50 to-green-100 flex items-center justify-center">
              <i class="fas fa-check-circle text-green-600 text-xl"></i>
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($approved_requests) ?></div>
          <div class="text-sm text-slate-500">Approved</div>
            <div class="mt-1 text-xs text-green-600">
              <?= $approval_rate ?>% approval rate
            </div>
        </div>

        <!-- Rejected -->
        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-red-50 to-red-100 flex items-center justify-center">
              <i class="fas fa-times-circle text-red-600 text-xl"></i>
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($rejected_requests) ?></div>
          <div class="text-sm text-slate-500">Rejected</div>
          <div class="mt-1 text-xs text-slate-400">
            Low rejection rate
          </div>
        </div>

        <!-- HR Users -->
        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-indigo-50 to-indigo-100 flex items-center justify-center">
              <i class="fas fa-users text-indigo-600 text-xl"></i>
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($hr_users) ?></div>
          <div class="text-sm text-slate-500">HR Users</div>
          <div class="mt-1 text-xs text-indigo-600">
            Active recruiters
          </div>
        </div>

        <!-- Companies -->
        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-50 to-purple-100 flex items-center justify-center">
              <i class="fas fa-building text-purple-600 text-xl"></i>
            </div>
          </div>
          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1"><?= htmlspecialchars($active_companies) ?></div>
          <div class="text-sm text-slate-500">Companies</div>
          <div class="mt-1 text-xs text-purple-600">
            Verified organisations
          </div>
        </div>
      </div>

      <!-- Charts & Tables -->
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:gap-8 mb-8">
        <!-- Chart -->
        <div class="lg:col-span-2 glass-card p-6">
          <div class="flex items-center justify-between mb-6">
            <div>
              <h3 class="text-xl font-bold text-slate-900 mb-1">Request Trends</h3>
            </div>
            <select class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-sm outline-none">
              <option>Last 6 Months</option>
              <option>Last Year</option>
              <option>Custom Range</option>
            </select>
          </div>
          <?php $hasChartData = count($monthly_data) > 0; ?>
          <div class="h-64 flex items-center justify-center">
            <?php if ($hasChartData): ?>
              <canvas id="requestChart"></canvas>
            <?php else: ?>
              <div class="text-center text-slate-500">
                <i class="fas fa-chart-line text-3xl mb-2"></i>
                <p class="font-medium">No data available</p>
                <p class="text-sm">Access requests will appear once companies submit requests</p>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Top Companies -->
        <div class="glass-card p-6">
          <h3 class="text-xl font-bold text-slate-900 mb-6">Top Companies</h3>

          <div class="space-y-4">
            <?php 
            $rank = 1;
            while ($company = $top_companies->fetch_assoc()):
              $percentage = $total_jobs > 0
                ? round(($company['job_count'] / $total_jobs) * 100, 1)
                : 0;
            ?>
            
            <div class="flex items-center justify-between p-3 rounded-lg hover:bg-slate-50 transition-colors cursor-default">


              <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-lg bg-slate-100 flex items-center justify-center text-sm font-bold text-slate-700">
                  <?= $rank++ ?>
                </div>

                <div>
                  <p class="font-medium text-slate-900">
                    <?= htmlspecialchars($company['company_name']) ?>
                  </p>
                  <p class="text-sm text-slate-500">
                    <?= $company['job_count'] ?> job post<?= $company['job_count'] != 1 ? 's' : '' ?>
                    • <?= $percentage ?>%
                  </p>
                </div>
              </div>

            </div>

            <?php endwhile; ?>
          </div>
        </div>

      </div>

      <!-- Recent Requests Table -->
      <div class="glass-card p-6">
        <div class="flex items-center justify-between mb-6">
          <div>
            <h3 class="text-xl font-bold text-slate-900 mb-1">Latest Requests Overview</h3>
            <p class="text-sm text-slate-500">Latest company verification requests</p>
          </div>
          <a href="admin_access_requests.php" class="group flex items-center gap-2 text-blue-600 font-medium hover:text-blue-800">
            View All
            <i class="fas fa-arrow-right group-hover:translate-x-1 transition-transform"></i>
          </a>
        </div>

        <div class="rounded-xl border border-slate-200">
          <table class="min-w-full divide-y divide-slate-200">
            <thead>
              <tr class="bg-slate-50">
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-700 uppercase tracking-wider">Company</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-700 uppercase tracking-wider">Status</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-700 uppercase tracking-wider">Created</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-700 uppercase tracking-wider">Actions</th>
              </tr>
            </thead>
            <tbody class="bg-white divide-y divide-slate-200">
              <?php while ($r = $recent->fetch_assoc()): ?>
                <tr class="table-row transition-all duration-[300ms] ease-in-out <?= $r['status']=='pending' ? 'bg-yellow-50/50' : '' ?>">

                  <td class="px-6 py-4 whitespace-nowrap">
                    <div class="flex items-center gap-3">
                      <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-blue-50 to-indigo-50 flex items-center justify-center">
                        <i class="fas fa-building text-blue-600 text-sm"></i>
                      </div>
                      <span class="font-medium text-slate-900"><?= htmlspecialchars($r['company_name']) ?></span>
                    </div>
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap">
                    <?php if ($r['status'] == 'pending'): ?>
                      <span class="status-badge status-pending">
                        <i class="fas fa-clock text-xs"></i> Pending
                      </span>
                    <?php elseif ($r['status'] == 'approved'): ?>
                      <span class="status-badge status-approved">
                        <i class="fas fa-check-circle text-xs"></i> Approved
                      </span>
                    <?php else: ?>
                      <span class="status-badge status-rejected">
                        <i class="fas fa-times-circle text-xs"></i> Rejected
                      </span>
                    <?php endif; ?>
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-500">
                    <?= timeAgo($r['created_at']) ?>

                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm">
                    <div class="flex items-center gap-2">
                      <a href="view_request.php?id=<?= $r['id'] ?>"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5
                                rounded-lg text-sm font-medium
                                text-blue-600 bg-blue-50
                                hover:bg-blue-100 hover:text-blue-700
                                transition">
                        <i class="fas fa-eye text-xs"></i>
                        View
                      </a>

                    </div>
                  </td>
                </tr>
              <?php endwhile; ?>
              <?php if ($recent->num_rows === 0): ?>
                <tr>
                  <td colspan="6" class="px-6 py-8 text-center text-slate-500">
                    <div class="flex flex-col items-center justify-center gap-3">
                      <div class="w-16 h-16 rounded-full bg-slate-100 flex items-center justify-center">
                        <i class="fas fa-inbox text-slate-400 text-2xl"></i>
                      </div>
                      <p class="font-medium">No access requests yet</p>
                      <p class="text-sm">When companies request access, they'll appear here</p>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Quick Stats Footer -->
      <div class="mt-8 grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="glass-card p-5">
          <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center">
              <i class="fas fa-bolt text-blue-600 text-xl"></i>
            </div>
            <div>
              <p class="text-sm text-slate-500">Pending Requests</p>
              <p class="text-xl font-bold"><?= $pending_requests ?> awaiting review</p>
            </div>
          </div>
        </div>
        <div class="glass-card p-5">
          <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-100 to-green-200 flex items-center justify-center">
              <i class="fas fa-chart-line text-green-600 text-xl"></i>
            </div>
            <div>
              <p class="text-sm text-slate-500">Approval Rate</p>
              <p class="text-xl font-bold"><?= $approval_rate ?>%</p>
            </div>
          </div>
        </div>
        <div class="glass-card p-5">
          <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-100 to-purple-200 flex items-center justify-center">
              <i class="fas fa-user-check text-purple-600 text-xl"></i>
            </div>
            <div>
              <p class="text-sm text-slate-500">Companies Verified</p>
              <p class="text-xl font-bold">+<?= $verified_this_month ?> this month</p>
            </div>
          </div>
        </div>
      </div>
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
      const ctx = document.getElementById('requestChart').getContext('2d');
      const months = <?= json_encode(array_column($monthly_data, 'month')) ?>;
      const counts = <?= json_encode(array_column($monthly_data, 'count')) ?>;
      const requestChart = new Chart(ctx, {
        type: 'bar',
        data: {
          labels: months,
          datasets: [{
            label: 'Access Requests',
            data: counts,
            backgroundColor: 'rgba(37, 99, 235, 0.6)',
            borderColor: '#2563eb',
            borderWidth: 1,
            borderRadius: 8,     // 👈 rounded bars (nice UI)
            maxBarThickness: 40 // 👈 prevents fat bars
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
                  return `Requests: ${context.parsed.y}`;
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

      // Search functionality
      document.querySelector('input[type="text"]').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
          const searchTerm = this.value.trim();
          if (searchTerm) {
            window.location.href = `admin_access_requests.php?search=${encodeURIComponent(searchTerm)}`;
          }
        }
      });

      // Confirm dialogs with SweetAlert2
      document.querySelectorAll('.confirm-approve').forEach(btn => {
        btn.addEventListener('click', function(e) {
          e.preventDefault();
          const url = this.href;
          const companyName = this.closest('tr').querySelector('td:first-child .font-medium').textContent;
          
          Swal.fire({
            title: 'Approve Access Request?',
            html: `
              <div class="text-center">
                <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-green-100 flex items-center justify-center">
                  <i class="fas fa-check text-green-600 text-2xl"></i>
                </div>
                <p class="text-slate-700 mb-2">Approve access for <strong>${companyName}</strong>?</p>
                <p class="text-sm text-slate-500">This will create HR accounts and grant platform access.</p>
              </div>
            `,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Yes, Approve',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#10b981',
            cancelButtonColor: '#6b7280',
            backdrop: 'rgba(8, 47, 73, 0.3)'
          }).then((result) => {
            if (result.isConfirmed) {
              window.location.href = url;
            }
          });
        });
      });

      document.querySelectorAll('.confirm-reject').forEach(btn => {
        btn.addEventListener('click', function(e) {
          e.preventDefault();
          const url = this.href;
          const companyName = this.closest('tr').querySelector('td:first-child .font-medium').textContent;
          
          Swal.fire({
            title: 'Reject Access Request?',
            html: `
              <div class="text-center">
                <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-red-100 flex items-center justify-center">
                  <i class="fas fa-times text-red-600 text-2xl"></i>
                </div>
                <p class="text-slate-700 mb-2">Reject access for <strong>${companyName}</strong>?</p>
                <p class="text-sm text-slate-500">The company will be notified of this decision.</p>
              </div>
            `,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, Reject',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#6b7280',
            backdrop: 'rgba(8, 47, 73, 0.3)'
          }).then((result) => {
            if (result.isConfirmed) {
              window.location.href = url;
            }
          });
        });
      });
    });

    <?php if (isset($_SESSION['login_success']) && $_SESSION['login_success']): ?>
    document.addEventListener('DOMContentLoaded', function () {
      setTimeout(() => {
        Swal.fire({
          title: 'Welcome Back!',
          html: `
            <div class="text-center">
              <div class="w-20 h-20 mx-auto mb-4 rounded-full bg-gradient-to-br from-blue-500 to-indigo-500 flex items-center justify-center">
                <i class="fas fa-shield-alt text-white text-2xl"></i>
              </div>
              <p class="text-xl font-bold text-slate-900 mb-1">Hello, <?= htmlspecialchars($_SESSION['name']) ?>!</p>
              <p class="text-slate-600">You're logged in as <span class="font-semibold"><?= ucfirst($_SESSION['role']) ?></span></p>
            </div>
          `,
          icon: 'success',
          showConfirmButton: true,
          confirmButtonText: 'Continue to Dashboard',
          confirmButtonColor: '#2563eb',
          timer: 3000,
          timerProgressBar: true,
          backdrop: 'rgba(8, 47, 73, 0.3)'
        });
      }, 500);
    });
    <?php unset($_SESSION['login_success']); ?>
    <?php endif; ?>
  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
