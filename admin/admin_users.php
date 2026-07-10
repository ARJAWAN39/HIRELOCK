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

// Fetch all approved companies for user creations/editing
$companies_list = [];
$comp_res = $conn->query("SELECT id, company_name FROM companies WHERE status = 'approved' ORDER BY company_name ASC");
while ($r = $comp_res->fetch_assoc()) {
    $companies_list[] = $r;
}

// Handle Add User Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_user') {
    $name       = trim($_POST['name'] ?? '');
    $email      = strtolower(trim($_POST['email'] ?? ''));
    $password   = trim($_POST['password'] ?? '');
    $role       = $_POST['role'] ?? 'hr';
    $company_id = intval($_POST['company_id'] ?? 0);
    $job_title  = trim($_POST['job_title'] ?? '');
    
    if ($role === 'admin') {
        $company_id = null; // Admins are not tied to a specific tenant company
    }
    
    if (!empty($name) && !empty($email) && !empty($password)) {
        // Email check
        $email_exists = scalar($conn, "SELECT COUNT(*) FROM users WHERE email = ? AND deleted_at IS NULL", "s", [$email]);
        if ($email_exists > 0) {
            $_SESSION['toast_error'] = "The email " . htmlspecialchars($email) . " is already in use by an active user.";
        } else {
            $hashed = password_hash($password, PASSWORD_ARGON2ID);
            
            $stmt = $conn->prepare("
                INSERT INTO users (name, email, password, role, company_id, job_title, is_active, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 1, NOW())
            ");
            $stmt->bind_param("ssssis", $name, $email, $hashed, $role, $company_id, $job_title);
            
            if ($stmt->execute()) {
                $new_id = $conn->insert_id;
                hirelock_log_report(
                    $conn,
                    $company_id ?: 0,
                    $_SESSION['user_id'],
                    'user_created',
                    "New user account created: " . $name,
                    ['name' => $name, 'email' => $email, 'role' => $role],
                    'logged',
                    'user',
                    $new_id
                );
                $_SESSION['toast_success'] = "Account for <strong>" . htmlspecialchars($name) . "</strong> created successfully.";
            } else {
                $_SESSION['toast_error'] = "Failed to create new user account.";
            }
            $stmt->close();
        }
    } else {
        $_SESSION['toast_error'] = "Required fields are missing.";
    }
    header("Location: admin_users.php");
    exit;
}

// Handle Edit User Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_user') {
    $user_id    = intval($_POST['user_id'] ?? 0);
    $name       = trim($_POST['name'] ?? '');
    $email      = strtolower(trim($_POST['email'] ?? ''));
    $role       = $_POST['role'] ?? 'hr';
    $company_id = intval($_POST['company_id'] ?? 0);
    $job_title  = trim($_POST['job_title'] ?? '');
    
    if ($role === 'admin') {
        $company_id = null;
    }
    
    if ($user_id > 0 && !empty($name) && !empty($email)) {
        // Email check
        $email_exists = scalar($conn, "SELECT COUNT(*) FROM users WHERE email = ? AND id != ? AND deleted_at IS NULL", "si", [$email, $user_id]);
        if ($email_exists > 0) {
            $_SESSION['toast_error'] = "The email " . htmlspecialchars($email) . " is already in use by another user.";
        } else {
            $stmt = $conn->prepare("
                UPDATE users 
                SET name = ?, 
                    email = ?, 
                    role = ?, 
                    company_id = ?, 
                    job_title = ?, 
                    updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->bind_param("sssiis", $name, $email, $role, $company_id, $job_title, $user_id);
            
            if ($stmt->execute()) {
                hirelock_log_report(
                    $conn,
                    $company_id ?: 0,
                    $_SESSION['user_id'],
                    'user_edited',
                    "User account updated: " . $name,
                    ['name' => $name, 'email' => $email, 'role' => $role],
                    'logged',
                    'user',
                    $user_id
                );
                $_SESSION['toast_success'] = "User details for <strong>" . htmlspecialchars($name) . "</strong> updated successfully.";
            } else {
                $_SESSION['toast_error'] = "Failed to update user details.";
            }
            $stmt->close();
        }
    } else {
        $_SESSION['toast_error'] = "Required fields are missing.";
    }
    header("Location: admin_users.php");
    exit;
}

// Handle Password Reset Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reset_password') {
    $user_id = intval($_POST['user_id'] ?? 0);
    
    if ($user_id > 0) {
        $rawPass = substr(str_shuffle("ABCDEFGHJKLMNPQRSTUVWXYZ23456789abcdefghjkmnpqrstuvwxyz0123456789"), 0, 10);
        $hashed  = password_hash($rawPass, PASSWORD_ARGON2ID);
        
        // Fetch user info for logs & presentation
        $user_info = null;
        $u_stmt = $conn->prepare("SELECT name, email, company_id FROM users WHERE id = ?");
        $u_stmt->bind_param("i", $user_id);
        $u_stmt->execute();
        $u_res = $u_stmt->get_result();
        if ($u_row = $u_res->fetch_assoc()) {
            $user_info = $u_row;
        }
        $u_stmt->close();
        
        if ($user_info) {
            $stmt = $conn->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("si", $hashed, $user_id);
            
            if ($stmt->execute()) {
                hirelock_log_report(
                    $conn,
                    $user_info['company_id'] ?: 0,
                    $_SESSION['user_id'],
                    'user_password_reset',
                    "Password reset for: " . $user_info['name'],
                    ['email' => $user_info['email']],
                    'logged',
                    'user',
                    $user_id
                );
                $_SESSION['reset_username'] = $user_info['name'];
                $_SESSION['reset_useremail'] = $user_info['email'];
                $_SESSION['reset_newpass'] = $rawPass;
            } else {
                $_SESSION['toast_error'] = "Failed to reset password.";
            }
            $stmt->close();
        }
    }
    header("Location: admin_users.php");
    exit;
}

// Handle User Status Toggle Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_user_status') {
    $user_id = intval($_POST['user_id'] ?? 0);
    $active_state = intval($_POST['is_active'] ?? 1);
    
    if ($user_id > 0) {
        // Prevent admins from suspending themselves
        if ($user_id === intval($_SESSION['user_id'])) {
            $_SESSION['toast_error'] = "Security Block: You cannot suspend your own admin account!";
        } else {
            $user_name = scalar($conn, "SELECT name FROM users WHERE id = ?", "i", [$user_id]);
            $company_id = scalar($conn, "SELECT company_id FROM users WHERE id = ?", "i", [$user_id]);
            
            $stmt = $conn->prepare("UPDATE users SET is_active = ?, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("ii", $active_state, $user_id);
            
            if ($stmt->execute()) {
                hirelock_log_report(
                    $conn,
                    $company_id ?: 0,
                    $_SESSION['user_id'],
                    'user_status_toggle',
                    "User status " . ($active_state ? 'activated' : 'suspended') . " for: " . $user_name,
                    ['name' => $user_name, 'is_active' => $active_state],
                    'logged',
                    'user',
                    $user_id
                );
                $_SESSION['toast_success'] = "Account status for <strong>" . htmlspecialchars($user_name) . "</strong> has been set to " . ($active_state ? 'Active' : 'Suspended') . ".";
            } else {
                $_SESSION['toast_error'] = "Failed to update user status.";
            }
            $stmt->close();
        }
    }
    header("Location: admin_users.php");
    exit;
}

// Handle Soft Delete User Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_user') {
    $user_id = intval($_POST['user_id'] ?? 0);
    
    if ($user_id > 0) {
        if ($user_id === intval($_SESSION['user_id'])) {
            $_SESSION['toast_error'] = "Security Block: You cannot delete your own admin account!";
        } else {
            $user_name = scalar($conn, "SELECT name FROM users WHERE id = ?", "i", [$user_id]);
            $company_id = scalar($conn, "SELECT company_id FROM users WHERE id = ?", "i", [$user_id]);
            
            $stmt = $conn->prepare("UPDATE users SET deleted_at = NOW(), is_active = 0 WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            
            if ($stmt->execute()) {
                hirelock_log_report(
                    $conn,
                    $company_id ?: 0,
                    $_SESSION['user_id'],
                    'user_deleted',
                    "User account soft-deleted: " . $user_name,
                    ['name' => $user_name],
                    'logged',
                    'user',
                    $user_id
                );
                $_SESSION['toast_success'] = "Account for <strong>" . htmlspecialchars($user_name) . "</strong> deleted successfully.";
            } else {
                $_SESSION['toast_error'] = "Failed to delete user account.";
            }
            $stmt->close();
        }
    }
    header("Location: admin_users.php");
    exit;
}

// Stats
$total_users = scalar($conn, "SELECT COUNT(*) FROM users WHERE deleted_at IS NULL");
$active_hr   = scalar($conn, "SELECT COUNT(*) FROM users WHERE role = 'hr' AND deleted_at IS NULL AND is_active = 1");
$active_adm  = scalar($conn, "SELECT COUNT(*) FROM users WHERE role = 'admin' AND deleted_at IS NULL AND is_active = 1");
$suspended_u = scalar($conn, "SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND is_active = 0");

// Filtering
$role_filter    = isset($_GET['role']) ? $_GET['role'] : 'all';
$company_filter = isset($_GET['company']) ? $_GET['company'] : 'all';
$search_query   = isset($_GET['search']) ? trim($_GET['search']) : '';

$where_clauses = ["u.deleted_at IS NULL"];
$bind_types = "";
$bind_params = [];

if ($role_filter !== 'all') {
    $where_clauses[] = "u.role = ?";
    $bind_types .= "s";
    $bind_params[] = $role_filter;
}
if ($company_filter !== 'all') {
    $where_clauses[] = "u.company_id = ?";
    $bind_types .= "i";
    $bind_params[] = intval($company_filter);
}
if (!empty($search_query)) {
    $term = "%" . $search_query . "%";
    $where_clauses[] = "(u.name LIKE ? OR u.email LIKE ? OR u.job_title LIKE ?)";
    $bind_types .= "sss";
    $bind_params = array_merge($bind_params, [$term, $term, $term]);
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Pagination
$per_page = 10;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $per_page;

$total_rows = scalar(
    $conn, 
    "SELECT COUNT(*) FROM users u $where_sql", 
    $bind_types ?: null, 
    $bind_params
);
$total_pages = ceil($total_rows / $per_page);

// Fetch users with company details
$sql = "
    SELECT u.*, c.company_name 
    FROM users u 
    LEFT JOIN companies c ON u.company_id = c.id
    $where_sql 
    ORDER BY u.created_at DESC 
    LIMIT ? OFFSET ?
";
$stmt = $conn->prepare($sql);

$all_params = $bind_params;
$all_params[] = $per_page;
$all_params[] = $offset;
$all_types = $bind_types . "ii";

$stmt->bind_param($all_types, ...$all_params);
$stmt->execute();
$users_res = $stmt->get_result();
$users = [];
while ($row = $users_res->fetch_assoc()) {
    $users[] = $row;
}
$stmt->close();

$pending_companies_count = scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'pending' AND email_verified_at IS NOT NULL");

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Manage HR Users | HIRELOCK Admin</title>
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
    .role-badge {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 2px 8px;
      border-radius: 12px;
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    .role-admin {
      background-color: #e0e7ff;
      color: #3730a3;
      border: 1px solid #c7d2fe;
    }
    .role-hr {
      background-color: #f0fdf4;
      color: #166534;
      border: 1px solid #bbf7d0;
    }
    .status-active {
      background-color: #d1fae5;
      color: #065f46;
      border: 1px solid #10b981;
      padding: 3px 10px;
      border-radius: 12px;
      font-size: 11px;
      font-weight: 600;
      text-transform: uppercase;
    }
    .status-inactive {
      background-color: #fee2e2;
      color: #991b1b;
      border: 1px solid #ef4444;
      padding: 3px 10px;
      border-radius: 12px;
      font-size: 11px;
      font-weight: 600;
      text-transform: uppercase;
    }
    .gradient-text {
      background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }
    .user-card {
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
        <?php if ($pending_companies_count > 0): ?>
          <span class="ml-auto bg-blue-100 text-blue-800 text-xs font-bold px-2 py-1 rounded-full"><?= $pending_companies_count ?></span>
        <?php endif; ?>
      </a>
      <a href="admin_companies.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-building w-5"></i>
        <span>Companies</span>
      </a>
      <a href="admin_users.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl text-blue-700 font-medium" style="background: linear-gradient(to right, #eff6ff, rgba(219, 234, 254, 0.5));">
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

  <!-- Main Content -->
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
            Manage <span class="gradient-text">HR Users</span>
          </h1>
          <p class="text-slate-600">Register new recruiters, change roles, suspend access, and reset passwords.</p>
        </div>
        <div>
          <button onclick="openAddModal()" 
                  class="px-5 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-bold shadow hover:shadow-lg transition flex items-center gap-2 text-sm">
            <i class="fas fa-user-plus"></i> Add New User
          </button>
        </div>
      </div>

      <!-- Stats Grid -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="user-card p-5 border-l-4 border-l-blue-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">Total Accounts</span>
            <div class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center"><i class="fas fa-users text-blue-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $total_users ?></div>
        </div>

        <div class="user-card p-5 border-l-4 border-l-green-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">Active HR Users</span>
            <div class="w-8 h-8 rounded-lg bg-green-50 flex items-center justify-center"><i class="fas fa-user-tie text-green-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $active_hr ?></div>
        </div>

        <div class="user-card p-5 border-l-4 border-l-indigo-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">Active Admins</span>
            <div class="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center"><i class="fas fa-user-shield text-indigo-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $active_adm ?></div>
        </div>

        <div class="user-card p-5 border-l-4 border-l-red-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">Suspended Users</span>
            <div class="w-8 h-8 rounded-lg bg-red-50 flex items-center justify-center"><i class="fas fa-user-slash text-red-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $suspended_u ?></div>
        </div>
      </div>

      <!-- Filters Panel -->
      <div class="user-card p-6 mb-8">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
          
          <!-- Search field -->
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Search User</label>
            <div class="relative">
              <input type="text" name="search" value="<?= htmlspecialchars($search_query) ?>" placeholder="Search name, email..."
                     class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-150 outline-none transition text-sm">
              <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
            </div>
          </div>

          <!-- Role Filter -->
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Role</label>
            <select name="role" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 outline-none text-sm focus:border-blue-500 transition">
              <option value="all" <?= $role_filter === 'all' ? 'selected' : '' ?>>All Roles</option>
              <option value="admin" <?= $role_filter === 'admin' ? 'selected' : '' ?>>Admin</option>
              <option value="hr" <?= $role_filter === 'hr' ? 'selected' : '' ?>>HR Recruiter</option>
            </select>
          </div>

          <!-- Company Filter -->
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Associated Company</label>
            <select name="company" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 outline-none text-sm focus:border-blue-500 transition">
              <option value="all" <?= $company_filter === 'all' ? 'selected' : '' ?>>All Companies</option>
              <?php foreach ($companies_list as $cl): ?>
                <option value="<?= $cl['id'] ?>" <?= $company_filter == $cl['id'] ? 'selected' : '' ?>><?= htmlspecialchars($cl['company_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Buttons -->
          <div class="flex gap-2">
            <button type="submit" class="flex-1 px-5 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-bold shadow hover:shadow-lg transition text-sm">
              <i class="fas fa-filter mr-1"></i> Filter
            </button>
            <?php if (!empty($search_query) || $role_filter !== 'all' || $company_filter !== 'all'): ?>
              <a href="admin_users.php" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl font-bold transition text-sm flex items-center justify-center">
                <i class="fas fa-rotate-left"></i>
              </a>
            <?php endif; ?>
          </div>

        </form>
      </div>

      <!-- Users Table Card -->
      <div class="user-card overflow-hidden mb-8">
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200">
            <thead>
              <tr class="bg-slate-50/60">
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">User</th>
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Role</th>
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Company</th>
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Job Title</th>
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Status</th>
                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Actions</th>
              </tr>
            </thead>
            <tbody class="bg-white divide-y divide-slate-100">
              <?php foreach ($users as $usr): ?>
                <tr class="hover:bg-slate-50/50 transition-colors">
                  
                  <!-- User Basic -->
                  <td class="px-6 py-4 whitespace-nowrap">
                    <div class="flex items-center gap-3">
                      <div class="w-10 h-10 rounded-full bg-gradient-to-br from-blue-500 to-indigo-500 flex items-center justify-center text-white font-bold border border-slate-200">
                        <?= strtoupper(substr($usr['name'], 0, 1)) ?>
                      </div>
                      <div>
                        <div class="font-bold text-slate-900 text-sm flex items-center gap-1.5">
                          <?= htmlspecialchars($usr['name']) ?>
                          <?php if (intval($usr['id']) === intval($_SESSION['user_id'])): ?>
                            <span class="text-[9px] bg-blue-100 text-blue-800 font-bold px-1.5 py-0.5 rounded-full">You</span>
                          <?php endif; ?>
                        </div>
                        <div class="text-xs text-slate-500"><?= htmlspecialchars($usr['email']) ?></div>
                      </div>
                    </div>
                  </td>

                  <!-- Role -->
                  <td class="px-6 py-4 whitespace-nowrap">
                    <?php if ($usr['role'] === 'admin'): ?>
                      <span class="role-badge role-admin">
                        <i class="fas fa-user-shield text-[10px]"></i> Admin
                      </span>
                    <?php else: ?>
                      <span class="role-badge role-hr">
                        <i class="fas fa-user-tie text-[10px]"></i> HR Recruiter
                      </span>
                    <?php endif; ?>
                  </td>

                  <!-- Company -->
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-slate-700">
                    <?php if ($usr['role'] === 'admin'): ?>
                      <span class="text-slate-400 italic font-normal">System-Wide</span>
                    <?php else: ?>
                      <div class="flex items-center gap-1.5">
                        <i class="fas fa-building text-slate-400 text-xs"></i>
                        <span><?= htmlspecialchars($usr['company_name'] ?: 'Independent / Unlinked') ?></span>
                      </div>
                    <?php endif; ?>
                  </td>

                  <!-- Job Title -->
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-slate-700">
                    <?= htmlspecialchars($usr['job_title'] ?: '—') ?>
                  </td>

                  <!-- Status -->
                  <td class="px-6 py-4 whitespace-nowrap">
                    <?php if (intval($usr['is_active']) === 1): ?>
                      <span class="status-active">Active</span>
                    <?php else: ?>
                      <span class="status-inactive">Suspended</span>
                    <?php endif; ?>
                  </td>

                  <!-- Actions -->
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                    <div class="flex items-center gap-1.5">
                      <button onclick='openEditModal(<?= json_encode($usr) ?>)'
                              class="p-2 text-blue-600 hover:text-blue-800 hover:bg-blue-50 rounded-lg transition" title="Edit Profile Details">
                        <i class="fas fa-edit"></i>
                      </button>

                      <button onclick="confirmPasswordReset(<?= $usr['id'] ?>, '<?= htmlspecialchars($usr['name'], ENT_QUOTES) ?>')"
                              class="p-2 text-indigo-600 hover:text-indigo-800 hover:bg-indigo-50 rounded-lg transition" title="Reset User Password">
                        <i class="fas fa-key"></i>
                      </button>

                      <?php if (intval($usr['id']) !== intval($_SESSION['user_id'])): ?>
                        <!-- Active / suspend status toggle -->
                        <?php if (intval($usr['is_active']) === 1): ?>
                          <button onclick="confirmStatusToggle(<?= $usr['id'] ?>, 0, '<?= htmlspecialchars($usr['name'], ENT_QUOTES) ?>')"
                                  class="p-2 text-amber-600 hover:text-amber-800 hover:bg-amber-50 rounded-lg transition" title="Suspend User Account">
                            <i class="fas fa-user-slash"></i>
                          </button>
                        <?php else: ?>
                          <button onclick="confirmStatusToggle(<?= $usr['id'] ?>, 1, '<?= htmlspecialchars($usr['name'], ENT_QUOTES) ?>')"
                                  class="p-2 text-emerald-600 hover:text-emerald-800 hover:bg-emerald-50 rounded-lg transition" title="Activate User Account">
                            <i class="fas fa-user-check"></i>
                          </button>
                        <?php endif; ?>

                        <!-- Soft Delete -->
                        <button onclick="confirmDelete(<?= $usr['id'] ?>, '<?= htmlspecialchars($usr['name'], ENT_QUOTES) ?>')"
                                class="p-2 text-red-600 hover:text-red-800 hover:bg-red-50 rounded-lg transition" title="Delete User Account">
                          <i class="fas fa-trash"></i>
                        </button>
                      <?php endif; ?>
                    </div>
                  </td>

                </tr>
              <?php endforeach; ?>
              
              <?php if (count($users) === 0): ?>
                <tr>
                  <td colspan="6" class="px-6 py-10 text-center text-slate-500">
                    <div class="flex flex-col items-center justify-center gap-3">
                      <div class="w-16 h-16 rounded-full bg-slate-100 flex items-center justify-center">
                        <i class="fas fa-users text-slate-400 text-2xl"></i>
                      </div>
                      <p class="font-bold text-slate-800">No matching user accounts</p>
                      <p class="text-sm text-slate-500">Try modifying your filter parameters or search term.</p>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
          <div class="p-5 bg-slate-50/50 border-t border-slate-100 flex items-center justify-between">
            <div class="text-sm text-slate-600">
              Showing page <span class="font-bold text-slate-800"><?= $page ?></span> of <span class="font-bold text-slate-800"><?= $total_pages ?></span> (<?= $total_rows ?> matching users)
            </div>
            <div class="flex gap-1">
              <?php if ($page > 1): ?>
                <a href="admin_users.php?page=<?= $page - 1 ?>&role=<?= $role_filter ?>&company=<?= $company_filter ?>&search=<?= urlencode($search_query) ?>"
                   class="px-3.5 py-1.5 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg text-sm font-semibold transition">
                  <i class="fas fa-chevron-left"></i> Previous
                </a>
              <?php endif; ?>
              
              <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <a href="admin_users.php?page=<?= $i ?>&role=<?= $role_filter ?>&company=<?= $company_filter ?>&search=<?= urlencode($search_query) ?>"
                   class="px-3.5 py-1.5 rounded-lg text-sm font-semibold transition border <?= $i === $page ? 'bg-blue-600 border-blue-600 text-white font-bold' : 'bg-white border-slate-200 hover:bg-slate-50 text-slate-700' ?>">
                  <?= $i ?>
                </a>
              <?php endfor; ?>

              <?php if ($page < $total_pages): ?>
                <a href="admin_users.php?page=<?= $page + 1 ?>&role=<?= $role_filter ?>&company=<?= $company_filter ?>&search=<?= urlencode($search_query) ?>"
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

  <!-- Add User Modal -->
  <div id="addUserModal" class="fixed inset-0 z-50 overflow-y-auto hidden">
    <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" onclick="closeAddModal()"></div>
    
    <div class="flex min-h-full items-center justify-center p-4">
      <div class="relative w-full max-w-lg bg-white rounded-2xl shadow-xl overflow-hidden border border-slate-100 transform transition-all duration-300 scale-95 opacity-0 modal-box">
        
        <div class="bg-gradient-to-r from-blue-600 to-indigo-600 px-6 py-4 text-white flex justify-between items-center">
          <h3 class="text-lg font-bold flex items-center gap-2">
            <i class="fas fa-user-plus"></i> Add New User
          </h3>
          <button onclick="closeAddModal()" class="text-white/80 hover:text-white transition">
            <i class="fas fa-times text-lg"></i>
          </button>
        </div>

        <form method="POST" class="p-6 space-y-4">
          <input type="hidden" name="action" value="add_user">

          <div>
            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Full Name <span class="text-red-500">*</span></label>
            <input type="text" name="name" required placeholder="Enter full name"
                   class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Email Address <span class="text-red-500">*</span></label>
            <input type="email" name="email" required placeholder="user@example.com"
                   class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Role <span class="text-red-500">*</span></label>
            <select name="role" id="add_role" onchange="toggleAddCompanyField()" required
                    class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition appearance-none bg-white">
              <option value="hr">HR Recruiter / Employer</option>
              <option value="admin">Administrator (System-Wide)</option>
            </select>
          </div>

          <div id="add_company_field">
            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Associate Company <span class="text-red-500">*</span></label>
            <select name="company_id" id="add_company_select" required
                    class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition appearance-none bg-white">
              <option value="">Select Company</option>
              <?php foreach ($companies_list as $cl): ?>
                <option value="<?= $cl['id'] ?>"><?= htmlspecialchars($cl['company_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Job Title</label>
            <input type="text" name="job_title" placeholder="e.g. HR Manager, Recruiter..."
                   class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Account Password <span class="text-red-500">*</span></label>
            <div class="flex gap-2">
              <input type="text" name="password" id="add_password" required placeholder="Choose or generate a password"
                     class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
              <button type="button" onclick="generateRandomAddPass()"
                      class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl text-xs transition border border-slate-200 flex-shrink-0">
                <i class="fas fa-magic"></i> Gen
              </button>
            </div>
          </div>

          <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
            <button type="button" onclick="closeAddModal()"
                    class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl text-sm transition">
              Cancel
            </button>
            <button type="submit"
                    class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white font-bold rounded-xl text-sm shadow hover:shadow-lg transition">
              Create Account
            </button>
          </div>
        </form>

      </div>
    </div>
  </div>

  <!-- Edit User Modal -->
  <div id="editUserModal" class="fixed inset-0 z-50 overflow-y-auto hidden">
    <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" onclick="closeEditModal()"></div>
    
    <div class="flex min-h-full items-center justify-center p-4">
      <div class="relative w-full max-w-lg bg-white rounded-2xl shadow-xl overflow-hidden border border-slate-100 transform transition-all duration-300 scale-95 opacity-0 modal-box">
        
        <div class="bg-gradient-to-r from-blue-600 to-indigo-600 px-6 py-4 text-white flex justify-between items-center">
          <h3 class="text-lg font-bold flex items-center gap-2">
            <i class="fas fa-edit"></i> Edit User Details
          </h3>
          <button onclick="closeEditModal()" class="text-white/80 hover:text-white transition">
            <i class="fas fa-times text-lg"></i>
          </button>
        </div>

        <form method="POST" class="p-6 space-y-4">
          <input type="hidden" name="action" value="edit_user">
          <input type="hidden" name="user_id" id="edit_user_id">

          <div>
            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Full Name <span class="text-red-500">*</span></label>
            <input type="text" name="name" id="edit_name" required
                   class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Email Address <span class="text-red-500">*</span></label>
            <input type="email" name="email" id="edit_email" required
                   class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Role <span class="text-red-500">*</span></label>
            <select name="role" id="edit_role" onchange="toggleEditCompanyField()" required
                    class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition appearance-none bg-white">
              <option value="hr">HR Recruiter / Employer</option>
              <option value="admin">Administrator (System-Wide)</option>
            </select>
          </div>

          <div id="edit_company_field">
            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Associate Company <span class="text-red-500">*</span></label>
            <select name="company_id" id="edit_company_select" required
                    class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition appearance-none bg-white">
              <option value="">Select Company</option>
              <?php foreach ($companies_list as $cl): ?>
                <option value="<?= $cl['id'] ?>"><?= htmlspecialchars($cl['company_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Job Title</label>
            <input type="text" name="job_title" id="edit_job_title"
                   class="w-full px-3.5 py-2 border border-slate-200 rounded-xl outline-none focus:border-blue-500 text-sm transition">
          </div>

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

  <!-- Form for POST actions -->
  <form id="actionSubmitForm" method="POST" class="hidden">
    <input type="hidden" name="action" id="action_type">
    <input type="hidden" name="user_id" id="action_user_id">
    <input type="hidden" name="is_active" id="action_active_state">
  </form>

  <script>
    // Toggle Mobile Sidebar
    document.getElementById('menuToggle')?.addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('active');
    });

    // Load Toasts / Notifications on Page Load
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

      // Check if a password reset just completed and show popup dialog
      <?php if (isset($_SESSION['reset_newpass'])): ?>
        Swal.fire({
          title: '🔑 Password Reset Complete',
          icon: 'success',
          html: `
            <div class="text-left mt-3 bg-slate-50 border border-slate-200 p-4 rounded-xl space-y-2">
              <p class="text-sm text-slate-700"><strong>User:</strong> <?= htmlspecialchars($_SESSION['reset_username']) ?></p>
              <p class="text-sm text-slate-700"><strong>Email:</strong> <?= htmlspecialchars($_SESSION['reset_useremail']) ?></p>
              <div class="mt-4 border-t border-slate-200 pt-3">
                <p class="text-xs text-slate-500 font-semibold uppercase tracking-wider mb-1">Temporary Password</p>
                <div class="flex items-center justify-between bg-blue-50 border border-blue-200 px-3 py-2 rounded-lg font-mono text-blue-700 font-bold select-all">
                  <span><?= htmlspecialchars($_SESSION['reset_newpass']) ?></span>
                </div>
              </div>
            </div>
            <p class="text-xs text-red-500 font-semibold mt-3 text-center"><i class="fas fa-exclamation-triangle mr-1"></i> Copy this password now! It will not be shown again.</p>
          `,
          confirmButtonText: 'I Have Copied It',
          confirmButtonColor: '#2563eb',
          backdrop: 'rgba(8, 47, 73, 0.4)'
        });
        <?php 
          unset($_SESSION['reset_username']);
          unset($_SESSION['reset_useremail']);
          unset($_SESSION['reset_newpass']);
        ?>
      <?php endif; ?>
    });

    // Confirm password reset dialog
    function confirmPasswordReset(userId, userName) {
      Swal.fire({
        title: 'Reset Password?',
        html: `Are you sure you want to generate a new temporary password for <strong>${userName}</strong>?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, Reset',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#4f46e5',
        cancelButtonColor: '#6b7280'
      }).then((result) => {
        if (result.isConfirmed) {
          document.getElementById('action_type').value = 'reset_password';
          document.getElementById('action_user_id').value = userId;
          document.getElementById('actionSubmitForm').submit();
        }
      });
    }

    // Confirm status suspension / activation toggle
    function confirmStatusToggle(userId, newState, userName) {
      const verb = newState ? 'activate' : 'suspend';
      const icon = newState ? 'question' : 'warning';
      const btnText = newState ? 'Yes, Activate' : 'Yes, Suspend';
      const btnColor = newState ? '#10b981' : '#ef4444';
      
      Swal.fire({
        title: `${newState ? 'Activate' : 'Suspend'} Account?`,
        html: `Are you sure you want to <strong>${verb}</strong> access for <strong>${userName}</strong>?`,
        icon: icon,
        showCancelButton: true,
        confirmButtonText: btnText,
        cancelButtonText: 'Cancel',
        confirmButtonColor: btnColor,
        cancelButtonColor: '#6b7280'
      }).then((result) => {
        if (result.isConfirmed) {
          document.getElementById('action_type').value = 'toggle_user_status';
          document.getElementById('action_user_id').value = userId;
          document.getElementById('action_active_state').value = newState;
          document.getElementById('actionSubmitForm').submit();
        }
      });
    }

    // Confirm soft-delete
    function confirmDelete(userId, userName) {
      Swal.fire({
        title: 'Delete User Account?',
        html: `Are you sure you want to <strong>permanently delete</strong> <strong>${userName}</strong>'s access?<br><span class="text-xs text-red-500 font-semibold">This action cannot be undone.</span>`,
        icon: 'error',
        showCancelButton: true,
        confirmButtonText: 'Yes, Delete',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#6b7280'
      }).then((result) => {
        if (result.isConfirmed) {
          document.getElementById('action_type').value = 'delete_user';
          document.getElementById('action_user_id').value = userId;
          document.getElementById('actionSubmitForm').submit();
        }
      });
    }

    // Add User Modal toggle
    function openAddModal() {
      const modal = document.getElementById('addUserModal');
      const box = modal.querySelector('.modal-box');
      modal.classList.remove('hidden');
      generateRandomAddPass();
      toggleAddCompanyField();
      
      setTimeout(() => {
        box.classList.remove('scale-95', 'opacity-0');
        box.classList.add('scale-100', 'opacity-100');
      }, 50);
    }

    function closeAddModal() {
      const modal = document.getElementById('addUserModal');
      const box = modal.querySelector('.modal-box');
      
      box.classList.remove('scale-100', 'opacity-100');
      box.classList.add('scale-95', 'opacity-0');
      
      setTimeout(() => {
        modal.classList.add('hidden');
      }, 200);
    }

    function generateRandomAddPass() {
      const chars = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789abcdefghjkmnpqrstuvwxyz0123456789";
      let pass = "";
      for (let i = 0; i < 10; i++) {
        pass += chars.charAt(Math.floor(Math.random() * chars.length));
      }
      document.getElementById('add_password').value = pass;
    }

    function toggleAddCompanyField() {
      const role = document.getElementById('add_role').value;
      const compField = document.getElementById('add_company_field');
      const compSelect = document.getElementById('add_company_select');
      
      if (role === 'admin') {
        compField.classList.add('hidden');
        compSelect.removeAttribute('required');
      } else {
        compField.classList.remove('hidden');
        compSelect.setAttribute('required', 'required');
      }
    }

    // Edit User Modal toggle
    function openEditModal(user) {
      document.getElementById('edit_user_id').value = user.id;
      document.getElementById('edit_name').value = user.name;
      document.getElementById('edit_email').value = user.email;
      document.getElementById('edit_role').value = user.role;
      document.getElementById('edit_job_title').value = user.job_title || '';
      
      const compSelect = document.getElementById('edit_company_select');
      compSelect.value = user.company_id || '';
      
      toggleEditCompanyField();

      const modal = document.getElementById('editUserModal');
      const box = modal.querySelector('.modal-box');
      modal.classList.remove('hidden');
      
      setTimeout(() => {
        box.classList.remove('scale-95', 'opacity-0');
        box.classList.add('scale-100', 'opacity-100');
      }, 50);
    }

    function closeEditModal() {
      const modal = document.getElementById('editUserModal');
      const box = modal.querySelector('.modal-box');
      
      box.classList.remove('scale-100', 'opacity-100');
      box.classList.add('scale-95', 'opacity-0');
      
      setTimeout(() => {
        modal.classList.add('hidden');
      }, 200);
    }

    function toggleEditCompanyField() {
      const role = document.getElementById('edit_role').value;
      const compField = document.getElementById('edit_company_field');
      const compSelect = document.getElementById('edit_company_select');
      
      if (role === 'admin') {
        compField.classList.add('hidden');
        compSelect.removeAttribute('required');
      } else {
        compField.classList.remove('hidden');
        compSelect.setAttribute('required', 'required');
      }
    }
  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
