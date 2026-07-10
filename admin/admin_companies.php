<?php
session_start();
require '../db_connect.php';
require '../includes/hirelock_schema_helpers.php';

// Protect admin-only access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Helper to get scalar values
function scalar($conn, $sql, $types = null, $params = []) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0;
    if ($types) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_row();
    $stmt->close();
    return $row ? $row[0] : 0;
}

// Handle Status Changes (Approve, Suspend/Reject)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_status') {
    $company_id = intval($_POST['company_id'] ?? 0);
    $new_status = $_POST['status'] ?? '';
    
    if ($company_id > 0 && in_array($new_status, ['approved', 'rejected', 'pending'], true)) {
        // Fetch company name first for logging
        $comp_name = scalar($conn, "SELECT company_name FROM companies WHERE id = ?", "i", [$company_id]);
        
        $stmt = $conn->prepare("UPDATE companies SET status = ?, updated_at = NOW(), updated_by = ? WHERE id = ?");
        $stmt->bind_param("sii", $new_status, $_SESSION['user_id'], $company_id);
        
        if ($stmt->execute()) {
            hirelock_log_report(
                $conn,
                $company_id,
                $_SESSION['user_id'],
                'company_status_change',
                "Company status updated to " . ucfirst($new_status),
                ['company_name' => $comp_name, 'new_status' => $new_status],
                'logged',
                'company',
                $company_id
            );
            $_SESSION['toast_success'] = "Company status for <strong>" . htmlspecialchars($comp_name) . "</strong> has been set to " . ucfirst($new_status) . ".";
        } else {
            $_SESSION['toast_error'] = "Failed to update company status.";
        }
        $stmt->close();
    }
    header("Location: admin_companies.php");
    exit;
}

// Handle Editing Company Details
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_company') {
    $company_id    = intval($_POST['company_id'] ?? 0);
    $company_name  = trim($_POST['company_name'] ?? '');
    $company_email = strtolower(trim($_POST['company_email'] ?? ''));
    $phone         = trim($_POST['phone'] ?? '');
    $ssm_number    = trim($_POST['ssm_number'] ?? '');
    $company_size  = trim($_POST['company_size'] ?? '');
    $industry      = trim($_POST['industry'] ?? '');
    $website       = trim($_POST['website'] ?? '');
    $notes         = trim($_POST['notes'] ?? '');
    $first_name    = trim($_POST['first_name'] ?? '');
    $last_name     = trim($_POST['last_name'] ?? '');
    $contact_phone = trim($_POST['contact_phone'] ?? '');
    $job_title     = trim($_POST['job_title'] ?? '');
    $state         = trim($_POST['state'] ?? '');
    
    if ($company_id > 0 && !empty($company_name) && !empty($company_email)) {
        // Check email uniqueness, ignoring current company
        $email_check = scalar($conn, "SELECT COUNT(*) FROM companies WHERE company_email = ? AND id != ?", "si", [$company_email, $company_id]);
        
        if ($email_check > 0) {
            $_SESSION['toast_error'] = "The email " . htmlspecialchars($company_email) . " is already in use by another company.";
        } else {
            $stmt = $conn->prepare("
                UPDATE companies 
                SET company_name = ?, 
                    company_email = ?, 
                    phone = ?, 
                    ssm_number = ?, 
                    company_size = ?, 
                    industry = ?, 
                    website = ?, 
                    notes = ?, 
                    first_name = ?,
                    last_name = ?,
                    contact_phone = ?,
                    job_title = ?,
                    state = ?,
                    updated_at = NOW(), 
                    updated_by = ? 
                WHERE id = ?
            ");
            
            $stmt->bind_param(
                "sssssssssssssii", 
                $company_name, 
                $company_email, 
                $phone, 
                $ssm_number, 
                $company_size, 
                $industry, 
                $website, 
                $notes, 
                $first_name,
                $last_name,
                $contact_phone,
                $job_title,
                $state,
                $_SESSION['user_id'], 
                $company_id
            );
            
            if ($stmt->execute()) {
                hirelock_log_report(
                    $conn,
                    $company_id,
                    $_SESSION['user_id'],
                    'company_edit',
                    "Company details modified",
                    ['company_name' => $company_name, 'company_email' => $company_email],
                    'logged',
                    'company',
                    $company_id
                );
                $_SESSION['toast_success'] = "Company details for <strong>" . htmlspecialchars($company_name) . "</strong> updated successfully.";
            } else {
                $_SESSION['toast_error'] = "Failed to update company details.";
            }
            $stmt->close();
        }
    } else {
        $_SESSION['toast_error'] = "Invalid parameters provided for editing company.";
    }
    header("Location: admin_companies.php");
    exit;
}

// Statistics
$total_companies = scalar($conn, "SELECT COUNT(*) FROM companies");
$active_companies= scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'approved'");
$pending_companies= scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'pending' AND email_verified_at IS NOT NULL");
$rejected_companies= scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'rejected'");

// Filtering parameters
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$size_filter   = isset($_GET['size']) ? $_GET['size'] : 'all';
$search_query  = isset($_GET['search']) ? trim($_GET['search']) : '';

$where_clauses = [];
$bind_types = "";
$bind_params = [];

if ($status_filter !== 'all') {
    $where_clauses[] = "status = ?";
    $bind_types .= "s";
    $bind_params[] = $status_filter;
}
if ($size_filter !== 'all') {
    $where_clauses[] = "company_size = ?";
    $bind_types .= "s";
    $bind_params[] = $size_filter;
}
if (!empty($search_query)) {
    $term = "%" . $search_query . "%";
    $where_clauses[] = "(company_name LIKE ? OR company_email LIKE ? OR ssm_number LIKE ? OR industry LIKE ?)";
    $bind_types .= "ssss";
    $bind_params = array_merge($bind_params, [$term, $term, $term, $term]);
}

$where_sql = "";
if (!empty($where_clauses)) {
    $where_sql = "WHERE " . implode(" AND ", $where_clauses);
}

// Pagination
$per_page = 10;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $per_page;

// Count total matching
$total_rows = scalar($conn, "SELECT COUNT(*) FROM companies $where_sql", $bind_types ?: null, $bind_params);
$total_pages = ceil($total_rows / $per_page);

// Fetch data
$sql = "SELECT * FROM companies $where_sql ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);

$all_params = $bind_params;
$all_params[] = $per_page;
$all_params[] = $offset;
$all_types = $bind_types . "ii";

$stmt->bind_param($all_types, ...$all_params);
$stmt->execute();
$companies_res = $stmt->get_result();
$companies = [];
while ($row = $companies_res->fetch_assoc()) {
    $companies[] = $row;
}
$stmt->close();

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Manage Companies | HIRELOCK Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/landing.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  
  <!-- SweetAlert2 CSS & JS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <style>
    body {
      background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%);
    }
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
    .gradient-text {
      background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }
    .company-card {
      background: rgba(255, 255, 255, 0.95);
      border: 1px solid rgba(226, 232, 240, 0.8);
      border-radius: 18px;
      box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05);
    }
  </style>
</head>
<body class="antialiased text-slate-900 overflow-x-hidden">

  <!-- Sidebar -->
  <div class="sidebar">
    <div class="p-6 border-b border-slate-200/60">
      <a href="#" class="header-logo">
        <div class="logo-icon animate-pulse-glow">
          <div class="logo-icon-inner">
            <i class="fas fa-shield-alt text-blue-600"></i>
          </div>
        </div>
        <span class="logo-text">HIRE<span>LOCK</span></span>
      </a>
    </div>

    <nav class="p-6 space-y-2">
      <a href="admin_dashboard.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-chart-line w-5"></i>
        <span>Dashboard</span>
      </a>
      <a href="admin_access_requests.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-inbox w-5"></i>
        <span>Access Requests</span>
        <?php if ($pending_companies > 0): ?>
          <span class="ml-auto bg-blue-100 text-blue-800 text-xs font-bold px-2 py-1 rounded-full"><?= $pending_companies ?></span>
        <?php endif; ?>
      </a>
      <a href="admin_companies.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl text-blue-700 font-medium" style="background: linear-gradient(to right, #eff6ff, rgba(219, 234, 254, 0.5));">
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

  <!-- Main Content Area -->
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

    <div class="p-6 lg:p-10 max-w-[1600px] mx-auto">
      
      <!-- Top Title Bar -->
      <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-8">
        <div>
          <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mb-2">
            Manage <span class="gradient-text">Companies</span>
          </h1>
          <p class="text-slate-600">Review, configure, edit, and audit all tenant companies onboarded on the HireLock platform.</p>
        </div>
      </div>

      <!-- Stats Grid -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="company-card p-5 border-l-4 border-l-blue-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">Total Onboarded</span>
            <div class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center"><i class="fas fa-building text-blue-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $total_companies ?></div>
        </div>

        <div class="company-card p-5 border-l-4 border-l-emerald-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">Approved & Active</span>
            <div class="w-8 h-8 rounded-lg bg-emerald-50 flex items-center justify-center"><i class="fas fa-check-circle text-emerald-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $active_companies ?></div>
        </div>

        <div class="company-card p-5 border-l-4 border-l-amber-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">Awaiting Review</span>
            <div class="w-8 h-8 rounded-lg bg-amber-50 flex items-center justify-center"><i class="fas fa-clock text-amber-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $pending_companies ?></div>
        </div>

        <div class="company-card p-5 border-l-4 border-l-red-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">Suspended / Rejected</span>
            <div class="w-8 h-8 rounded-lg bg-red-50 flex items-center justify-center"><i class="fas fa-times-circle text-red-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $rejected_companies ?></div>
        </div>
      </div>

      <!-- Filters & Actions Card -->
      <div class="company-card p-6 mb-8">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
          
          <!-- Search field -->
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Search Query</label>
            <div class="relative">
              <input type="text" name="search" value="<?= htmlspecialchars($search_query) ?>" placeholder="Search name, email, SSM..."
                     class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-150 outline-none transition text-sm">
              <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
            </div>
          </div>

          <!-- Status Filter -->
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Status</label>
            <select name="status" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 outline-none text-sm focus:border-blue-500 transition">
              <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>All Statuses</option>
              <option value="approved" <?= $status_filter === 'approved' ? 'selected' : '' ?>>Approved & Active</option>
              <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending Review</option>
              <option value="rejected" <?= $status_filter === 'rejected' ? 'selected' : '' ?>>Rejected / Suspended</option>
            </select>
          </div>

          <!-- Size Filter -->
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Company Size</label>
            <select name="size" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 outline-none text-sm focus:border-blue-500 transition">
              <option value="all" <?= $size_filter === 'all' ? 'selected' : '' ?>>All Sizes</option>
              <option value="1-10" <?= $size_filter === '1-10' ? 'selected' : '' ?>>1-10 employees</option>
              <option value="11-50" <?= $size_filter === '11-50' ? 'selected' : '' ?>>11-50 employees</option>
              <option value="51-200" <?= $size_filter === '51-200' ? 'selected' : '' ?>>51-200 employees</option>
              <option value="201-500" <?= $size_filter === '201-500' ? 'selected' : '' ?>>201-500 employees</option>
              <option value="500+" <?= $size_filter === '500+' ? 'selected' : '' ?>>500+ employees</option>
            </select>
          </div>

          <!-- Buttons -->
          <div class="flex gap-2">
            <button type="submit" class="flex-1 px-5 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-bold shadow hover:shadow-lg transition text-sm">
              <i class="fas fa-filter mr-1"></i> Filter
            </button>
            <?php if (!empty($search_query) || $status_filter !== 'all' || $size_filter !== 'all'): ?>
              <a href="admin_companies.php" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl font-bold transition text-sm flex items-center justify-center">
                <i class="fas fa-rotate-left"></i>
              </a>
            <?php endif; ?>
          </div>

        </form>
      </div>

      <!-- Companies Table Card -->
      <div class="company-card overflow-hidden mb-8">
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200">
            <thead>
              <tr class="bg-slate-50/60">
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Company</th>
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Verification (SSM)</th>
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Contact Person</th>
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Location / Size</th>
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Status</th>
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Actions</th>
              </tr>
            </thead>
            <tbody class="bg-white divide-y divide-slate-100">
              <?php foreach ($companies as $comp): ?>
                <tr class="hover:bg-slate-50/50 transition-colors">
                  
                  <!-- Company Basic -->
                  <td class="px-6 py-4 whitespace-nowrap">
                    <div class="flex items-center gap-3">
                      <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-50 to-indigo-50 flex items-center justify-center text-blue-600 font-bold border border-slate-150">
                        <?php if (!empty($comp['logo'])): ?>
                          <img src="../assets/uploads/logos/<?= htmlspecialchars($comp['logo']) ?>" class="w-full h-full object-cover rounded-xl">
                        <?php else: ?>
                          <i class="fas fa-building"></i>
                        <?php endif; ?>
                      </div>
                      <div>
                        <div class="font-bold text-slate-900 text-sm"><?= htmlspecialchars($comp['company_name']) ?></div>
                        <div class="text-xs text-slate-500"><?= htmlspecialchars($comp['company_email']) ?></div>
                        <?php if (!empty($comp['website'])): ?>
                          <a href="<?= htmlspecialchars($comp['website']) ?>" target="_blank" class="text-[11px] text-blue-500 hover:underline">
                            <i class="fas fa-link mr-0.5"></i> Website
                          </a>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>

                  <!-- SSM Info -->
                  <td class="px-6 py-4 whitespace-nowrap">
                    <div class="text-sm font-semibold text-slate-800"><?= htmlspecialchars($comp['ssm_number'] ?: 'N/A') ?></div>
                    <?php if (!empty($comp['ssm_document'])): ?>
                      <a href="../assets/uploads/ssm_docs/<?= htmlspecialchars($comp['ssm_document']) ?>" target="_blank"
                         class="inline-flex items-center gap-1 mt-1 text-xs text-red-600 bg-red-50 hover:bg-red-100 px-2 py-0.5 rounded border border-red-200">
                        <i class="fas fa-file-pdf"></i> View SSM PDF
                      </a>
                    <?php else: ?>
                      <span class="text-xs text-slate-400">No document attached</span>
                    <?php endif; ?>
                  </td>

                  <!-- Contact Person -->
                  <td class="px-6 py-4 whitespace-nowrap">
                    <div class="text-sm font-bold text-slate-800">
                      <?= htmlspecialchars($comp['first_name'] . ' ' . $comp['last_name']) ?>
                    </div>
                    <div class="text-xs text-slate-500"><?= htmlspecialchars($comp['job_title'] ?: 'Representative') ?></div>
                    <div class="text-xs text-slate-600 mt-0.5">
                      <i class="fas fa-phone text-slate-400 text-[10px]"></i> <?= htmlspecialchars($comp['contact_phone'] ?: ($comp['phone'] ?: 'N/A')) ?>
                    </div>
                  </td>

                  <!-- Size & Industry -->
                  <td class="px-6 py-4 whitespace-nowrap">
                    <div class="text-sm font-bold text-slate-800"><?= htmlspecialchars($comp['industry'] ?: 'Not specified') ?></div>
                    <div class="text-xs text-slate-500">Size: <?= htmlspecialchars($comp['company_size'] ?: 'N/A') ?></div>
                    <div class="text-[11px] text-slate-600 mt-0.5">
                      <i class="fas fa-map-marker-alt text-slate-400 text-[10px]"></i> <?= htmlspecialchars($comp['state'] ?: 'Malaysia') ?>
                    </div>
                  </td>

                  <!-- Status -->
                  <td class="px-6 py-4 whitespace-nowrap">
                    <?php if ($comp['status'] === 'approved'): ?>
                      <span class="status-badge status-approved">
                        <i class="fas fa-check-circle"></i> Active
                      </span>
                    <?php elseif ($comp['status'] === 'pending'): ?>
                      <span class="status-badge status-pending">
                        <i class="fas fa-clock"></i> Pending
                      </span>
                    <?php else: ?>
                      <span class="status-badge status-rejected">
                        <i class="fas fa-times-circle"></i> Suspended
                      </span>
                    <?php endif; ?>
                  </td>

                  <!-- Actions -->
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                    <div class="flex items-center gap-1.5">
                      <button onclick='openEditModal(<?= json_encode($comp) ?>)'
                              class="p-2 text-blue-600 hover:text-blue-800 hover:bg-blue-50 rounded-lg transition" title="Edit Company Details">
                        <i class="fas fa-edit"></i>
                      </button>
                      
                      <!-- Status Toggle actions -->
                      <?php if ($comp['status'] === 'approved'): ?>
                        <button onclick="confirmStatusChange(<?= $comp['id'] ?>, 'rejected', '<?= htmlspecialchars($comp['company_name'], ENT_QUOTES) ?>')"
                                class="p-2 text-red-600 hover:text-red-800 hover:bg-red-50 rounded-lg transition" title="Suspend Company">
                          <i class="fas fa-ban"></i>
                        </button>
                      <?php else: ?>
                        <button onclick="confirmStatusChange(<?= $comp['id'] ?>, 'approved', '<?= htmlspecialchars($comp['company_name'], ENT_QUOTES) ?>')"
                                class="p-2 text-emerald-600 hover:text-emerald-800 hover:bg-emerald-50 rounded-lg transition" title="Activate Company">
                          <i class="fas fa-check"></i>
                        </button>
                      <?php endif; ?>

                      <a href="view_request.php?id=<?= $comp['id'] ?>"
                         class="p-2 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded-lg transition" title="View Full Access Record">
                        <i class="fas fa-eye"></i>
                      </a>
                    </div>
                  </td>

                </tr>
              <?php endforeach; ?>
              
              <?php if (count($companies) === 0): ?>
                <tr>
                  <td colspan="6" class="px-6 py-10 text-center text-slate-500">
                    <div class="flex flex-col items-center justify-center gap-3">
                      <div class="w-16 h-16 rounded-full bg-slate-100 flex items-center justify-center">
                        <i class="fas fa-building text-slate-400 text-2xl"></i>
                      </div>
                      <p class="font-bold text-slate-800">No companies found</p>
                      <p class="text-sm text-slate-500">Try modifying your filtering criteria or search terms.</p>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <!-- Pagination Footer -->
        <?php if ($total_pages > 1): ?>
          <div class="p-5 bg-slate-50/50 border-t border-slate-100 flex items-center justify-between">
            <div class="text-sm text-slate-600">
              Showing page <span class="font-bold text-slate-800"><?= $page ?></span> of <span class="font-bold text-slate-800"><?= $total_pages ?></span> (<?= $total_rows ?> matching companies)
            </div>
            <div class="flex gap-1">
              <?php if ($page > 1): ?>
                <a href="admin_companies.php?page=<?= $page - 1 ?>&status=<?= $status_filter ?>&size=<?= $size_filter ?>&search=<?= urlencode($search_query) ?>"
                   class="px-3.5 py-1.5 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg text-sm font-semibold transition">
                  <i class="fas fa-chevron-left"></i> Previous
                </a>
              <?php endif; ?>
              
              <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <a href="admin_companies.php?page=<?= $i ?>&status=<?= $status_filter ?>&size=<?= $size_filter ?>&search=<?= urlencode($search_query) ?>"
                   class="px-3.5 py-1.5 rounded-lg text-sm font-semibold transition border <?= $i === $page ? 'bg-blue-600 border-blue-600 text-white font-bold' : 'bg-white border-slate-200 hover:bg-slate-50 text-slate-700' ?>">
                  <?= $i ?>
                </a>
              <?php endfor; ?>

              <?php if ($page < $total_pages): ?>
                <a href="admin_companies.php?page=<?= $page + 1 ?>&status=<?= $status_filter ?>&size=<?= $size_filter ?>&search=<?= urlencode($search_query) ?>"
                   class="px-3.5 py-1.5 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg text-sm font-semibold transition">
                  Next <i class="fas fa-chevron-right"></i>
                </a>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>

    </div>
  </div>

  <!-- Edit Company Modal -->
  <div id="editCompanyModal" class="fixed inset-0 z-50 overflow-y-auto hidden">
    <!-- Overlay -->
    <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" onclick="closeEditModal()"></div>
    
    <!-- Modal container -->
    <div class="flex min-h-full items-center justify-center p-4">
      <div class="relative w-full max-w-2xl bg-white rounded-2xl shadow-xl overflow-hidden border border-slate-100 transform transition-all duration-300 scale-95 opacity-0 modal-box">
        
        <!-- Header -->
        <div class="bg-gradient-to-r from-blue-600 to-indigo-600 px-6 py-4 text-white flex justify-between items-center">
          <h3 class="text-lg font-bold flex items-center gap-2">
            <i class="fas fa-edit"></i> Edit Company Details
          </h3>
          <button onclick="closeEditModal()" class="text-white/80 hover:text-white transition">
            <i class="fas fa-times text-lg"></i>
          </button>
        </div>

        <!-- Form Content -->
        <form method="POST" class="p-6 space-y-4">
          <input type="hidden" name="action" value="edit_company">
          <input type="hidden" name="company_id" id="edit_company_id">

          <!-- Section 1: Company Details -->
          <div class="border-b border-slate-100 pb-3 mb-3">
            <h4 class="text-sm font-bold text-slate-800 flex items-center gap-1.5">
              <i class="fas fa-building text-blue-600 text-xs"></i> Company Information
            </h4>
          </div>
          
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <!-- Company Name -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Company Name <span class="text-red-500">*</span></label>
              <input type="text" name="company_name" id="edit_company_name" required
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
            </div>

            <!-- Company Email -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Company Email <span class="text-red-500">*</span></label>
              <input type="email" name="company_email" id="edit_company_email" required
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
            </div>

            <!-- Phone -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Company Phone Number</label>
              <input type="text" name="phone" id="edit_phone"
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
            </div>

            <!-- SSM Number -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">SSM Number</label>
              <input type="text" name="ssm_number" id="edit_ssm_number"
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
            </div>

            <!-- Industry -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Industry</label>
              <input type="text" name="industry" id="edit_industry" placeholder="e.g. IT, Healthcare..."
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
            </div>

            <!-- Company Size -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Company Size</label>
              <select name="company_size" id="edit_company_size"
                      class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition appearance-none bg-white">
                <option value="">Select size</option>
                <option value="1-10">1-10 employees</option>
                <option value="11-50">11-50 employees</option>
                <option value="51-200">51-200 employees</option>
                <option value="201-500">201-500 employees</option>
                <option value="500+">500+ employees</option>
              </select>
            </div>

            <!-- State -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">State</label>
              <input type="text" name="state" id="edit_state" placeholder="e.g. Selangor, Kuala Lumpur..."
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
            </div>

            <!-- Website -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Website URL</label>
              <input type="url" name="website" id="edit_website" placeholder="https://example.com"
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
            </div>
          </div>

          <!-- Section 2: Contact Person Details -->
          <div class="border-b border-slate-100 pb-3 mt-6 mb-3">
            <h4 class="text-sm font-bold text-slate-800 flex items-center gap-1.5">
              <i class="fas fa-user-tie text-indigo-600 text-xs"></i> Representative Details
            </h4>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <!-- First Name -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">First Name</label>
              <input type="text" name="first_name" id="edit_first_name"
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
            </div>

            <!-- Last Name -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Last Name</label>
              <input type="text" name="last_name" id="edit_last_name"
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
            </div>

            <!-- Contact Phone -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Contact Phone</label>
              <input type="text" name="contact_phone" id="edit_contact_phone"
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
            </div>

            <!-- Job Title -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Representative Job Title</label>
              <input type="text" name="job_title" id="edit_job_title"
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
            </div>
          </div>

          <!-- Section 3: Internal Admin Notes -->
          <div class="border-b border-slate-100 pb-3 mt-6 mb-3">
            <h4 class="text-sm font-bold text-slate-800 flex items-center gap-1.5">
              <i class="fas fa-sticky-note text-amber-600 text-xs"></i> Administration
            </h4>
          </div>

          <div class="grid grid-cols-1 gap-4">
            <!-- Notes -->
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Internal Notes</label>
              <textarea name="notes" id="edit_notes" rows="3" placeholder="Add administrative annotations here..."
                        class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition resize-none"></textarea>
            </div>
          </div>

          <!-- Footer Buttons -->
          <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
            <button type="button" onclick="closeEditModal()"
                    class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl text-sm transition">
              Cancel
            </button>
            <button type="submit"
                    class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white font-bold rounded-xl text-sm shadow hover:shadow-lg transition">
              Save Changes
            </button>
          </div>
        </form>

      </div>
    </div>
  </div>

  <!-- Action Form for Post submission -->
  <form id="actionSubmitForm" method="POST" class="hidden">
    <input type="hidden" name="action" id="action_type">
    <input type="hidden" name="company_id" id="action_company_id">
    <input type="hidden" name="status" id="action_status_value">
  </form>

  <script>
    // Mobile Sidebar toggle
    document.getElementById('menuToggle')?.addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('active');
    });

    // Handle toast messages via SweetAlert2
    document.addEventListener('DOMContentLoaded', function() {
      <?php if (isset($_SESSION['toast_success'])): ?>
        Swal.fire({
          icon: 'success',
          title: 'Success!',
          html: <?= json_encode($_SESSION['toast_success']) ?>,
          confirmButtonColor: '#2563eb',
          timer: 3500,
          timerProgressBar: true
        });
        <?php unset($_SESSION['toast_success']); ?>
      <?php endif; ?>

      <?php if (isset($_SESSION['toast_error'])): ?>
        Swal.fire({
          icon: 'error',
          title: 'Error!',
          html: <?= json_encode($_SESSION['toast_error']) ?>,
          confirmButtonColor: '#ef4444'
        });
        <?php unset($_SESSION['toast_error']); ?>
      <?php endif; ?>
    });

    // Status Change Confirmation
    function confirmStatusChange(companyId, targetStatus, companyName) {
      const verb = targetStatus === 'approved' ? 'approve' : 'suspend';
      const icon = targetStatus === 'approved' ? 'question' : 'warning';
      const btnText = targetStatus === 'approved' ? 'Yes, Activate' : 'Yes, Suspend';
      const btnColor = targetStatus === 'approved' ? '#10b981' : '#ef4444';
      
      Swal.fire({
        title: `${targetStatus === 'approved' ? 'Activate' : 'Suspend'} Company?`,
        html: `Are you sure you want to <strong>${verb}</strong> access for <strong>${companyName}</strong>?`,
        icon: icon,
        showCancelButton: true,
        confirmButtonText: btnText,
        cancelButtonText: 'Cancel',
        confirmButtonColor: btnColor,
        cancelButtonColor: '#6b7280'
      }).then((result) => {
        if (result.isConfirmed) {
          document.getElementById('action_type').value = 'toggle_status';
          document.getElementById('action_company_id').value = companyId;
          document.getElementById('action_status_value').value = targetStatus;
          document.getElementById('actionSubmitForm').submit();
        }
      });
    }

    // Modal management
    function openEditModal(company) {
      document.getElementById('edit_company_id').value = company.id;
      document.getElementById('edit_company_name').value = company.company_name;
      document.getElementById('edit_company_email').value = company.company_email;
      document.getElementById('edit_phone').value = company.phone || '';
      document.getElementById('edit_ssm_number').value = company.ssm_number || '';
      document.getElementById('edit_industry').value = company.industry || '';
      document.getElementById('edit_company_size').value = company.company_size || '';
      document.getElementById('edit_website').value = company.website || '';
      document.getElementById('edit_notes').value = company.notes || '';
      document.getElementById('edit_first_name').value = company.first_name || '';
      document.getElementById('edit_last_name').value = company.last_name || '';
      document.getElementById('edit_contact_phone').value = company.contact_phone || '';
      document.getElementById('edit_job_title').value = company.job_title || '';
      document.getElementById('edit_state').value = company.state || '';

      const modal = document.getElementById('editCompanyModal');
      const box = modal.querySelector('.modal-box');
      modal.classList.remove('hidden');
      
      // Animate modal entry
      setTimeout(() => {
        box.classList.remove('scale-95', 'opacity-0');
        box.classList.add('scale-100', 'opacity-100');
      }, 50);
    }

    function closeEditModal() {
      const modal = document.getElementById('editCompanyModal');
      const box = modal.querySelector('.modal-box');
      
      // Animate exit
      box.classList.remove('scale-100', 'opacity-100');
      box.classList.add('scale-95', 'opacity-0');
      
      setTimeout(() => {
        modal.classList.add('hidden');
      }, 200);
    }
  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
