<?php
session_start();
require '../db_connect.php';

// Protect admin-only access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Helper function for single value queries
function scalar($conn, $sql, $types = null, $params = []) {
    $stmt = $conn->prepare($sql);
    if ($types) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_row();
    $stmt->close();
    return $row ? $row[0] : 0;
}

// Get stats
$total_requests = scalar($conn, "SELECT COUNT(*) FROM companies");
$pending_count = scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'pending' AND email_verified_at IS NOT NULL");
$unverified_count = scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'pending' AND email_verified_at IS NULL");
$approved_count = scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'approved'");
$rejected_count = scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'rejected'");

// Status filter
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$where_clause = "";
$params = [];

if ($status_filter === 'pending') {
    $where_clause = "WHERE status = 'pending' AND email_verified_at IS NOT NULL";
} elseif ($status_filter === 'unverified') {
    $where_clause = "WHERE status = 'pending' AND email_verified_at IS NULL";
} elseif (in_array($status_filter, ['approved', 'rejected'], true)) {
    $where_clause = "WHERE status = ?";
    $params = [$status_filter];
}

// Search functionality
$search_query = "";
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = "%" . $_GET['search'] . "%";
    $where_clause = empty($where_clause) ? "WHERE" : $where_clause . " AND";
    $where_clause .= " (company_name LIKE ? OR company_email LIKE ? OR ssm_number LIKE ?)";
    $params = array_merge($params, [$search, $search, $search]);
    $search_query = $_GET['search'];
}

// Pagination
$per_page = 15;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $per_page;

// Get total pages
$total_sql = "SELECT COUNT(*) FROM companies $where_clause";
$stmt = $conn->prepare($total_sql);
if (!empty($params)) {
    $types = str_repeat('s', count($params));
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$stmt->bind_result($total_rows);
$stmt->fetch();
$stmt->close();

$total_pages = ceil($total_rows / $per_page);

// Stats
$approved_requests= scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'approved'");
$total_requests   = scalar($conn, "SELECT COUNT(*) FROM companies");

// Calculate real approval rate
$approval_rate = $total_requests > 0 ? round(($approved_requests / $total_requests) * 100, 1) : 0;

$verified_this_month = scalar($conn,"
  SELECT COUNT(*) FROM companies
  WHERE status='approved'
  AND MONTH(created_at)=MONTH(CURRENT_DATE())
  AND YEAR(created_at)=YEAR(CURRENT_DATE())
");

// Get filtered requests with pagination
$sql = "SELECT id, company_name, company_email, ssm_number, status, email_verified_at, created_at 
        FROM companies
        $where_clause 
        ORDER BY created_at DESC 
        LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $types = str_repeat('s', count($params)) . 'ii';
    $all_params = array_merge($params, [$per_page, $offset]);
    $stmt->bind_param($types, ...$all_params);
} else {
    $stmt->bind_param('ii', $per_page, $offset);
}
$stmt->execute();
$result = $stmt->get_result();
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Access Requests | HIRELOCK Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/landing.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  
  <!-- SweetAlert2 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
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
      <a href="admin_dashboard.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-chart-line w-5"></i>
        <span>Dashboard</span>
      </a>
      <a href="admin_access_requests.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl bg-gradient-to-r from-blue-50 to-blue-100/50 text-blue-700 font-medium">
        <i class="fas fa-inbox w-5"></i>
        <span>Access Requests</span>
        <span class="ml-auto bg-blue-600 text-white text-xs font-bold px-2 py-1 rounded-full"><?= $pending_count ?></span>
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

    <!-- Page Content -->
    <div class="p-6 lg:p-8">
      <!-- Header -->
      <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-8">
        <div>
          <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mb-2">
            Access <span class="gradient-text">Requests</span>
          </h1>
          <p class="text-slate-600">Review and manage company access requests to HIRELOCK platform.</p>
        </div>
        <div class="flex items-center gap-3">
          <a href="admin_dashboard.php"
            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
            <i class="fas fa-arrow-left mr-2"></i>
            Back to Dashboard
          </a>
        </div>
      </div>

      <!-- Stats Cards -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 lg:gap-6 mb-8">
        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-50 to-blue-100 flex items-center justify-center">
              <i class="fas fa-inbox text-blue-600 text-xl"></i>
            </div>
          </div>

          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1">
            <?= $total_requests ?>
          </div>

          <div class="text-sm text-slate-500">Total Requests</div>

          <div class="mt-1 text-xs text-green-600">
            +<?= $verified_this_month ?> this month
          </div>
        </div>

        <!-- Pending -->
        <div class="stat-card glass-card p-5 <?= $pending_count > 0 ? 'ring-2 ring-yellow-400/40' : '' ?>">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-yellow-50 to-yellow-100 flex items-center justify-center">
              <i class="fas fa-clock text-yellow-600 text-xl"></i>
            </div>
          </div>

          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1">
            <?= $pending_count ?>
          </div>

          <div class="text-sm text-slate-500">Pending</div>

          <?php if ($pending_count > 0): ?>
            <div class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-yellow-700 bg-yellow-50 px-2 py-0.5 rounded-full">
              <i class="fas fa-exclamation-circle"></i>
              Requires attention
            </div>
          <?php else: ?>
            <div class="mt-2 text-xs font-medium text-green-600">
              All Clear
            </div>
          <?php endif; ?>
        </div>

        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-green-50 to-green-100 flex items-center justify-center">
              <i class="fas fa-check-circle text-green-600 text-xl"></i>
            </div>
          </div>

          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1">
            <?= $approved_count ?>
          </div>

          <div class="text-sm text-slate-500">Approved</div>

          <div class="mt-1 text-xs text-green-600">
            <?= $approval_rate ?>% approval rate
          </div>
        </div>

        <div class="stat-card glass-card p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-red-50 to-red-100 flex items-center justify-center">
              <i class="fas fa-times-circle text-red-600 text-xl"></i>
            </div>
          </div>

          <div class="text-2xl lg:text-3xl font-bold text-slate-900 mb-1">
            <?= $rejected_count ?>
          </div>

          <div class="text-sm text-slate-500">Rejected</div>

          <div class="mt-1 text-xs text-slate-400">
            Low rejection rate
          </div>
        </div>

      </div>

      <!-- Filters & Search -->
      <div class="glass-card p-6 mb-8">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <div class="flex flex-wrap items-center gap-3">
            <a href="?status=all" 
               class="px-4 py-2 rounded-lg font-medium transition-all duration-300 <?= $status_filter === 'all' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
              All (<?= $total_requests ?>)
            </a>
            <a href="?status=pending" 
               class="px-4 py-2 rounded-lg font-medium transition-all duration-300 <?= $status_filter === 'pending' ? 'bg-yellow-100 text-yellow-800 border border-yellow-200' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
              <i class="fas fa-clock mr-2"></i>Pending (<?= $pending_count ?>)
            </a>
            <a href="?status=unverified" 
               class="px-4 py-2 rounded-lg font-medium transition-all duration-300 <?= $status_filter === 'unverified' ? 'bg-amber-100 text-amber-800 border border-amber-200' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
              <i class="fas fa-envelope mr-2"></i>Email Unverified (<?= $unverified_count ?>)
            </a>
            <a href="?status=approved" 
               class="px-4 py-2 rounded-lg font-medium transition-all duration-300 <?= $status_filter === 'approved' ? 'bg-green-100 text-green-800 border border-green-200' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
              <i class="fas fa-check mr-2"></i>Approved (<?= $approved_count ?>)
            </a>
            <a href="?status=rejected" 
               class="px-4 py-2 rounded-lg font-medium transition-all duration-300 <?= $status_filter === 'rejected' ? 'bg-red-100 text-red-800 border border-red-200' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
              <i class="fas fa-times mr-2"></i>Rejected (<?= $rejected_count ?>)
            </a>
          </div>
          
          <form method="GET" class="relative w-full lg:w-auto">
            <div class="flex items-center gap-3">
              <div class="relative flex-1 lg:w-80">
                <input type="text"
                      name="search"
                      value="<?= htmlspecialchars($search_query) ?>"
                      placeholder="Search company, email, SSM..."
                      class="pl-10 pr-4 py-2.5 rounded-xl border border-slate-200
                              focus:border-blue-500 focus:ring-2 focus:ring-blue-200
                              outline-none transition-all duration-300 w-full">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
              </div>
              <button type="submit" 
                      class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300">
                <i class="fas fa-search mr-2"></i> Search
              </button>
              <?php if (!empty($search_query) || $status_filter !== 'all'): ?>
                <a href="admin_access_requests.php" 
                   class="px-4 py-2.5 bg-slate-100 text-slate-700 rounded-xl font-medium hover:bg-slate-200 transition-all duration-300">
                  <i class="fas fa-times mr-2"></i> Clear
                </a>
              <?php endif; ?>
            </div>
          </form>
        </div>
      </div>

      <!-- Requests Table -->
      <div class="glass-card p-6">
        <div class="flex items-center justify-between mb-6">
          <div>
            <h3 class="text-xl font-bold text-slate-900 mb-1">Company Access Requests</h3>
            <p class="text-sm text-slate-500">Showing <?= $result->num_rows ?> of <?= $total_rows ?> requests</p>
          </div>
          <div class="flex items-center gap-3">
            <button onclick="exportToCSV()" 
                    class="px-4 py-2.5 bg-green-50 text-green-700 rounded-xl font-medium hover:bg-green-100 transition-all duration-300">
              <i class="fas fa-download mr-2"></i> Export
            </button>
          </div>
        </div>

        <?php if ($result->num_rows > 0): ?>
          <div class="relative max-w-full overflow-hidden rounded-xl border border-slate-200">
            <table class="min-w-full divide-y divide-slate-200">
              <thead>
                <tr class="bg-slate-50">
                  <th class="px-6 py-3 text-left text-xs font-semibold text-slate-700 uppercase tracking-wider">
                    <div class="flex items-center gap-2">
                      <span>Company</span>
                      <i class="fas fa-sort text-slate-400 cursor-pointer hover:text-blue-600"></i>
                    </div>
                  </th>
                  <th class="px-6 py-3 text-left text-xs font-semibold text-slate-700 uppercase tracking-wider">Contact Email</th>
                  <th class="px-6 py-3 text-left text-xs font-semibold text-slate-700 uppercase tracking-wider">SSM Number</th>
                  <th class="px-6 py-3 text-left text-xs font-semibold text-slate-700 uppercase tracking-wider">Status</th>
                  <th class="px-6 py-3 text-left text-xs font-semibold text-slate-700 uppercase tracking-wider">Submitted</th>
                  <th class="px-6 py-3 text-left text-xs font-semibold text-slate-700 uppercase tracking-wider">Actions</th>
                </tr>
              </thead>
              <tbody class="bg-white divide-y divide-slate-200">
                <?php while ($row = $result->fetch_assoc()): ?>
                  <tr class="table-row <?= $row['status']=='pending' ? 'bg-yellow-50/50' : '' ?>">
                    <td class="px-6 py-4">
                      <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-50 to-indigo-50 flex items-center justify-center">
                          <i class="fas fa-building text-blue-600"></i>
                        </div>
                        <div>
                          <div class="font-medium text-slate-900"><?= htmlspecialchars($row['company_name']) ?></div>
                          <div class="text-sm text-slate-500">ID: <?= $row['id'] ?></div>
                        </div>
                      </div>
                    </td>
                    <td class="px-6 py-4">
                      <div class="flex items-center gap-2">
                        <i class="fas fa-envelope text-slate-400"></i>
                        <a href="mailto:<?= htmlspecialchars($row['company_email']) ?>" 
                           class="text-sm text-slate-700 hover:text-blue-600 transition-colors">
                          <?= htmlspecialchars($row['company_email']) ?>
                        </a>
                      </div>
                    </td>
                    <td class="px-6 py-4">
                      <div class="font-mono text-sm bg-slate-50 px-3 py-1 rounded-lg inline-block">
                        <?= htmlspecialchars($row['ssm_number']) ?>
                      </div>
                    </td>
                    <td class="px-6 py-4">
                      <?php if ($row['status'] == 'pending'): ?>
                        <?php if (!empty($row['email_verified_at'])): ?>
                          <span class="status-badge status-pending">
                            <i class="fas fa-clock"></i> Pending
                          </span>
                        <?php else: ?>
                          <span class="status-badge status-pending">
                            <i class="fas fa-envelope"></i> Email Unverified
                          </span>
                        <?php endif; ?>
                      <?php elseif ($row['status'] == 'approved'): ?>
                        <span class="status-badge status-approved">
                          <i class="fas fa-check-circle"></i> Approved
                        </span>
                      <?php else: ?>
                        <span class="status-badge status-rejected">
                          <i class="fas fa-times-circle"></i> Rejected
                        </span>
                      <?php endif; ?>
                    </td>
                    <td class="px-6 py-4">
                      <div class="text-sm text-slate-700"><?= date('M d, Y', strtotime($row['created_at'])) ?></div>
                      <div class="text-xs text-slate-500"><?= date('h:i A', strtotime($row['created_at'])) ?></div>
                    </td>
                    <td class="px-6 py-4">
                      <div class="flex items-center gap-2">
                        <a href="view_request.php?id=<?= $row['id'] ?>" 
                           class="action-btn px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100 transition-all duration-300 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100 font-medium transition-all duration-300">
                          <i class="fas fa-eye mr-1"></i> View Details
                        </a>
                        <!-- <?php if ($row['status'] === 'pending'): ?>
                          <button onclick="approveRequest(<?= $row['id'] ?>)" 
                                  class="action-btn px-3 py-1.5 rounded-lg
       bg-blue-50 text-blue-700
       hover:bg-blue-100 transition-all duration-300"
 bg-green-50 text-green-700 rounded-lg hover:bg-green-100 font-medium transition-all duration-300">
                            <i class="fas fa-check mr-1"></i> Approve
                          </button>
                          <button onclick="rejectRequest(<?= $row['id'] ?>)" 
                                  class="action-btn px-3 py-1.5 rounded-lg
       bg-blue-50 text-blue-700
       hover:bg-blue-100 transition-all duration-300"
 bg-red-50 text-red-700 rounded-lg hover:bg-red-100 font-medium transition-all duration-300">
                            <i class="fas fa-times mr-1"></i> Reject
                          </button>
                        <?php endif; ?> -->
                      </div>
                    </td>
                  </tr>
                <?php endwhile; ?>
              </tbody>
            </table>
          </div>

          <!-- Pagination -->
          <?php if ($total_pages > 1): ?>
            <div class="mt-6 flex items-center justify-between">
              <div class="text-sm text-slate-500">
                Showing <?= ($offset + 1) ?> to <?= min($offset + $per_page, $total_rows) ?> of <?= $total_rows ?> entries
              </div>
              <div class="flex items-center gap-2">
                <?php if ($page > 1): ?>
                  <a href="?page=<?= $page - 1 ?>&status=<?= $status_filter ?>&search=<?= urlencode($search_query) ?>" 
                     class="px-3 py-2 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50">
                    <i class="fas fa-chevron-left"></i>
                  </a>
                <?php endif; ?>

                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                  <a href="?page=<?= $i ?>&status=<?= $status_filter ?>&search=<?= urlencode($search_query) ?>" 
                     class="px-3 py-2 rounded-lg <?= $i == $page ? 'bg-blue-600 text-white' : 'border border-slate-200 text-slate-700 hover:bg-slate-50' ?>">
                    <?= $i ?>
                  </a>
                <?php endfor; ?>

                <?php if ($page < $total_pages): ?>
                  <a href="?page=<?= $page + 1 ?>&status=<?= $status_filter ?>&search=<?= urlencode($search_query) ?>" 
                     class="px-3 py-2 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50">
                    <i class="fas fa-chevron-right"></i>
                  </a>
                <?php endif; ?>
              </div>
            </div>
          <?php endif; ?>

        <?php else: ?>
          <!-- Empty State -->
          <div class="text-center py-16">
            <div class="w-24 h-24 mx-auto mb-6 rounded-full bg-gradient-to-br from-blue-50 to-indigo-50 flex items-center justify-center">
              <i class="fas fa-inbox text-blue-400 text-4xl"></i>
            </div>
            <h3 class="text-2xl font-bold text-slate-900 mb-2">No Requests Found</h3>
            <p class="text-slate-600 mb-8 max-w-md mx-auto">
              <?php if (!empty($search_query) || $status_filter !== 'all'): ?>
                Try adjusting your search or filter to find what you're looking for.
              <?php else: ?>
                No company has requested access yet. When they do, requests will appear here.
              <?php endif; ?>
            </p>
            <?php if (!empty($search_query) || $status_filter !== 'all'): ?>
              <a href="admin_access_requests.php" 
                 class="inline-flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg transition-all duration-300">
                <i class="fas fa-times"></i> Clear Filters
              </a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Quick Actions Panel -->
      <div class="mt-8 grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="glass-card p-6">
          <h4 class="text-lg font-bold text-slate-900 mb-4">Bulk Actions</h4>
          <div class="space-y-3">
            <button onclick="bulkApprove()" class="w-full px-4 py-2.5 bg-green-50 text-green-700 rounded-lg font-medium hover:bg-green-100 transition-all duration-300 flex items-center justify-center gap-2">
              <i class="fas fa-check-double"></i> Approve All Pending
            </button>
            <button onclick="exportToCSV()" class="w-full px-4 py-2.5 bg-blue-50 text-blue-700 rounded-lg font-medium hover:bg-blue-100 transition-all duration-300 flex items-center justify-center gap-2">
              <i class="fas fa-file-export"></i> Export to CSV
            </button>
          </div>
        </div>

            <div class="glass-card p-6 lg:col-span-2">
            <h4 class="text-lg font-bold text-slate-900 mb-4">Recent Activity</h4>
            <div class="space-y-4">
                <?php
                $recent_activity = $conn->query("
                    SELECT ar.company_name, ar.status, ar.created_at, u.name as admin_name
                    FROM companies ar
                    LEFT JOIN users u ON ar.updated_by = u.id
                    WHERE ar.status != 'pending'
                    ORDER BY ar.updated_at DESC
                    LIMIT 3
                ");

                if ($recent_activity && $recent_activity->num_rows > 0):
                while($activity = $recent_activity->fetch_assoc()):
                ?>
                    <div class="flex items-center gap-3 p-3 rounded-lg hover:bg-slate-50 transition-colors">
                    <div class="w-8 h-8 rounded-full bg-gradient-to-br from-blue-50 to-indigo-50 flex items-center justify-center">
                        <i class="fas fa-<?= $activity['status'] == 'approved' ? 'check' : 'times' ?> text-<?= $activity['status'] == 'approved' ? 'green' : 'red' ?>-600"></i>
                    </div>

                    <div class="flex-1">
                        <p class="text-sm text-slate-900">
                        <span class="font-medium"><?= htmlspecialchars($activity['company_name']) ?></span>
                        request was <?= htmlspecialchars($activity['status']) ?>
                        </p>
                        <p class="text-xs text-slate-500">
                        <?= date('M d, h:i A', strtotime($activity['created_at'])) ?>
                        </p>
                    </div>

                    <!-- UPDATED: handle NULL admin_name -->
                    <div class="text-xs text-slate-500">
                        <?php if (!empty($activity['admin_name'])): ?>
                        by <?= htmlspecialchars($activity['admin_name']) ?>
                        <?php else: ?>
                        by <span class="italic text-slate-400">System</span>
                        <?php endif; ?>
                    </div>
                    </div>
                <?php
                endwhile;
                else:
                ?>
                <!-- ADDED: empty state -->
                <div class="text-center py-6 text-slate-500">
                    <i class="fas fa-clock text-2xl mb-2"></i>
                    <p class="font-medium">No recent admin actions</p>
                    <p class="text-sm">Approved or rejected requests will appear here</p>
                </div>
                <?php endif; ?>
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

    // Approve Request
    function approveRequest(id) {
      Swal.fire({
        title: 'Approve Request?',
        html: `
          <div class="text-center">
            <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-green-100 flex items-center justify-center">
              <i class="fas fa-check text-green-600 text-2xl"></i>
            </div>
            <p class="text-slate-700">This will approve the request and create HR accounts for the company.</p>
          </div>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, Approve',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#6b7280',
        backdrop: 'rgba(8, 47, 73, 0.3)',
        customClass: { popup: 'animate__animated animate__zoomIn' }
      }).then((result) => {
        if (result.isConfirmed) {
          window.location.href = `approve_request.php?id=${id}`;
        }
      });
    }

    // Reject Request
    function rejectRequest(id) {
      Swal.fire({
        title: 'Reject Request?',
        html: `
          <div class="text-center">
            <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-red-100 flex items-center justify-center">
              <i class="fas fa-times text-red-600 text-2xl"></i>
            </div>
            <p class="text-slate-700">This will reject the access request. The company will be notified.</p>
          </div>
        `,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, Reject',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#6b7280',
        backdrop: 'rgba(8, 47, 73, 0.3)',
        customClass: { popup: 'animate__animated animate__zoomIn' }
      }).then((result) => {
        if (result.isConfirmed) {
          window.location.href = `reject_request.php?id=${id}`;
        }
      });
    }

    // Bulk Approve
    function bulkApprove() {
      Swal.fire({
        title: 'Approve All Pending?',
        html: `
          <div class="text-center">
            <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-green-100 flex items-center justify-center">
              <i class="fas fa-check-double text-green-600 text-2xl"></i>
            </div>
            <p class="text-slate-700">This will approve all pending requests (<?= $pending_count ?> requests).</p>
            <p class="text-sm text-slate-500 mt-2">This action cannot be undone.</p>
          </div>
        `,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Approve All',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#6b7280',
        backdrop: 'rgba(8, 47, 73, 0.3)',
        customClass: { popup: 'animate__animated animate__zoomIn' }
      }).then((result) => {
        if (result.isConfirmed) {
          window.location.href = 'bulk_approve.php';
        }
      });
    }

    // Export to CSV
    function exportToCSV() {
      const status = '<?= $status_filter ?>';
      const search = '<?= $search_query ?>';
      
      Swal.fire({
        title: 'Export Options',
        html: `
          <div class="text-left space-y-4">
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">Export Format</label>
              <select id="exportFormat" class="w-full px-3 py-2 border border-slate-200 rounded-lg">
                <option value="csv">CSV (Excel)</option>
                <option value="json">JSON</option>
                <option value="pdf">PDF Report</option>
              </select>
            </div>
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">Data Range</label>
              <select id="exportRange" class="w-full px-3 py-2 border border-slate-200 rounded-lg">
                <option value="current">Current View (Filtered)</option>
                <option value="all">All Requests</option>
                <option value="last30">Last 30 Days</option>
              </select>
            </div>
          </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'Export',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#2563eb',
        cancelButtonColor: '#6b7280',
        backdrop: 'rgba(8, 47, 73, 0.3)',
        preConfirm: () => {
          const format = document.getElementById('exportFormat').value;
          const range = document.getElementById('exportRange').value;
          
          // In a real implementation, this would trigger the export
          Swal.fire({
            title: 'Exporting...',
            html: 'Preparing your download...',
            timer: 1500,
            timerProgressBar: true,
            didOpen: () => {
              Swal.showLoading();
            },
            willClose: () => {
              // Simulate download
              const link = document.createElement('a');
              link.href = `export_requests.php?format=${format}&range=${range}&status=${status}&search=${encodeURIComponent(search)}`;
              link.click();
              
              Swal.fire({
                title: '✅ Export Complete!',
                text: 'Your download will start shortly.',
                icon: 'success',
                confirmButtonText: 'OK'
              });
            }
          });
        }
      });
    }

    // Table row click handler
    document.querySelectorAll('.table-row').forEach(row => {
      const viewLink = row.querySelector('a[href*="view_request.php"]');
      row.addEventListener('click', (e) => {
        // Only navigate if not clicking on buttons
        if (!e.target.closest('a') && !e.target.closest('button')) {
          viewLink.click();
        }
      });
    });

    // Real-time updates simulation
    function checkForUpdates() {
      // In a real app, you would use WebSockets or AJAX polling
      // This is just for demonstration
      const pendingBadge = document.querySelector('.nav-item.active .bg-blue-600');
      if (pendingBadge && Math.random() > 0.8) {
        // Simulate new request notification
        const current = parseInt(pendingBadge.textContent);
        pendingBadge.textContent = current + 1;
        pendingBadge.classList.add('animate-pulse');
        setTimeout(() => pendingBadge.classList.remove('animate-pulse'), 2000);
      }
    }

    // Check for updates every 30 seconds
    setInterval(checkForUpdates, 30000);
  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
