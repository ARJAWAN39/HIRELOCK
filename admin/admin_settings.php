<?php
session_start();
require '../db_connect.php';
require '../includes/hirelock_schema_helpers.php';

function scalar($conn, $sql, $types = null, $params = []) {
    $stmt = $conn->prepare($sql);
    if ($types && $params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_row();
    $stmt->close();
    return $row ? $row[0] : null;
}

// Protect admin-only access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// 1. Initialize and Seed Settings Table if not exists
$conn->query("
    CREATE TABLE IF NOT EXISTS `settings` (
      `setting_key` varchar(100) NOT NULL,
      `setting_value` text,
      `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`setting_key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
");

// Seed default settings if empty
$seed_defaults = [
    'platform_name' => 'HIRELOCK',
    'support_email' => 'proravin30@gmail.com',
    'allow_public_registration' => '1',
    'require_email_verification' => '1',
    'gemini_api_key' => getenv('GEMINI_API_KEY') ?: 'YOUR_GEMINI_API_KEY',
    'blocked_domains' => 'gmail.com,googlemail.com,yahoo.com,ymail.com,rocketmail.com,outlook.com,hotmail.com,live.com,msn.com,icloud.com,me.com,mac.com,aol.com,proton.me,protonmail.com,zoho.com,mail.com,gmx.com,gmx.net,yandex.com,tutanota.com,tuta.com,fastmail.com,hey.com,mailinator.com,tempmail.com,10minutemail.com,guerrillamail.com,trashmail.com'
];

foreach ($seed_defaults as $key => $val) {
    $check = $conn->prepare("SELECT COUNT(*) FROM settings WHERE setting_key = ?");
    $check->bind_param("s", $key);
    $check->execute();
    $check_res = $check->get_result()->fetch_row();
    $check->close();
    
    if ($check_res[0] == 0) {
        $insert = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)");
        $insert->bind_param("ss", $key, $val);
        $insert->execute();
        $insert->close();
    }
}

// Helper to fetch setting value
function get_setting($conn, $key, $default = '') {
    $stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    if (!$stmt) return $default;
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_row();
    $stmt->close();
    return $row ? $row[0] : $default;
}

// Helper to set setting value
function set_setting($conn, $key, $val) {
    $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?, updated_at = NOW()");
    if ($stmt) {
        $stmt->bind_param("sss", $key, $val, $val);
        $stmt->execute();
        $stmt->close();
        return true;
    }
    return false;
}

// Handle POST actions for Settings
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'save_general') {
        $platform_name = trim($_POST['platform_name'] ?? 'HIRELOCK');
        $support_email = trim($_POST['support_email'] ?? 'support@hirelock.com');
        $allow_reg     = isset($_POST['allow_public_registration']) ? '1' : '0';
        $req_verif     = isset($_POST['require_email_verification']) ? '1' : '0';
        $gemini_key    = trim($_POST['gemini_api_key'] ?? '');
        
        set_setting($conn, 'platform_name', $platform_name);
        set_setting($conn, 'support_email', $support_email);
        set_setting($conn, 'allow_public_registration', $allow_reg);
        set_setting($conn, 'require_email_verification', $req_verif);
        set_setting($conn, 'gemini_api_key', $gemini_key);
        
        hirelock_log_report(
            $conn,
            NULL,
            $_SESSION['user_id'],
            'settings_update_general',
            "General administrative settings modified",
            ['platform_name' => $platform_name, 'support_email' => $support_email],
            'logged',
            'settings'
        );
        
        $_SESSION['toast_success'] = "General platform settings saved successfully.";
        header("Location: admin_settings.php");
        exit;
    }
    
    if ($action === 'add_blocked_domain') {
        $new_domain = strtolower(trim($_POST['new_domain'] ?? ''));
        // Clean input
        $new_domain = preg_replace('/^@/', '', $new_domain); // remove @ if typed
        
        if (!empty($new_domain) && filter_var('test@' . $new_domain, FILTER_VALIDATE_EMAIL)) {
            $current_blocked = get_setting($conn, 'blocked_domains', '');
            $domains = empty($current_blocked) ? [] : array_map('trim', explode(',', $current_blocked));
            
            if (in_array($new_domain, $domains, true)) {
                $_SESSION['toast_error'] = "The domain <strong>" . htmlspecialchars($new_domain) . "</strong> is already blocked.";
            } else {
                $domains[] = $new_domain;
                $updated_val = implode(',', $domains);
                set_setting($conn, 'blocked_domains', $updated_val);
                
                hirelock_log_report(
                    $conn,
                    NULL,
                    $_SESSION['user_id'],
                    'settings_add_blocked_domain',
                    "Blocked domain added: " . $new_domain,
                    ['domain' => $new_domain],
                    'logged',
                    'settings'
                );
                
                $_SESSION['toast_success'] = "Domain <strong>" . htmlspecialchars($new_domain) . "</strong> successfully added to blocklist.";
            }
        } else {
            $_SESSION['toast_error'] = "Invalid domain extension name provided.";
        }
        header("Location: admin_settings.php");
        exit;
    }
    
    if ($action === 'delete_blocked_domain') {
        $domain_to_remove = strtolower(trim($_POST['domain_to_remove'] ?? ''));
        
        if (!empty($domain_to_remove)) {
            $current_blocked = get_setting($conn, 'blocked_domains', '');
            $domains = empty($current_blocked) ? [] : array_map('trim', explode(',', $current_blocked));
            
            if (($key = array_search($domain_to_remove, $domains, true)) !== false) {
                unset($domains[$key]);
                $updated_val = implode(',', $domains);
                set_setting($conn, 'blocked_domains', $updated_val);
                
                hirelock_log_report(
                    $conn,
                    NULL,
                    $_SESSION['user_id'],
                    'settings_remove_blocked_domain',
                    "Blocked domain removed: " . $domain_to_remove,
                    ['domain' => $domain_to_remove],
                    'logged',
                    'settings'
                );
                
                $_SESSION['toast_success'] = "Domain <strong>" . htmlspecialchars($domain_to_remove) . "</strong> successfully removed from blocklist.";
            } else {
                $_SESSION['toast_error'] = "Domain not found in the blocklist.";
            }
        }
        header("Location: admin_settings.php");
        exit;
    }
}

// Retrieve settings
$platform_name = get_setting($conn, 'platform_name', 'HIRELOCK');
$support_email = get_setting($conn, 'support_email', 'proravin30@gmail.com');
$allow_public_reg = get_setting($conn, 'allow_public_registration', '1') === '1';
$require_email_verif = get_setting($conn, 'require_email_verification', '1') === '1';
$gemini_api_key = get_setting($conn, 'gemini_api_key', '');

$blocked_domains_str = get_setting($conn, 'blocked_domains', '');
$blocked_domains_list = empty($blocked_domains_str) ? [] : array_map('trim', explode(',', $blocked_domains_str));
sort($blocked_domains_list);

// Stats variables
$pending_companies_count = intval(scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'pending' AND email_verified_at IS NOT NULL"));
$total_settings_count = intval(scalar($conn, "SELECT COUNT(*) FROM settings"));
$total_blocked_count = count($blocked_domains_list);
$gemini_configured = !empty($gemini_api_key);

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>System Settings | HIRELOCK Admin</title>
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
    .gradient-text {
      background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }
    .settings-card {
      background: rgba(255, 255, 255, 0.95);
      border: 1px solid rgba(226, 232, 240, 0.8);
      border-radius: 18px;
      box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05);
    }
    .domain-tag {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background-color: #f1f5f9;
      color: #334155;
      padding: 4px 10px;
      border-radius: 8px;
      font-size: 13px;
      font-weight: 600;
      border: 1px solid #e2e8f0;
      transition: all 0.2s ease;
    </div>
    .domain-tag:hover {
      background-color: #fee2e2;
      color: #991b1b;
      border-color: #fca5a5;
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
      <a href="admin_users.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-users w-5"></i>
        <span>HR Users</span>
      </a>
      <a href="admin_settings.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl text-blue-700 font-medium" style="background: linear-gradient(to right, #eff6ff, rgba(219, 234, 254, 0.5));">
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

    <div class="p-6 lg:p-10 max-w-[1400px] mx-auto">
      
      <!-- Top Title Bar -->
      <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-8">
        <div>
          <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mb-2">
            System <span class="gradient-text">Settings</span>
          </h1>
          <p class="text-slate-600">Configure global parameters, security credentials, registration rules, and email blocklists.</p>
        </div>
      </div>

      <!-- Settings Overview Cards -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="settings-card p-5 border-l-4 border-l-blue-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">System Variables</span>
            <div class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center"><i class="fas fa-sliders text-blue-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $total_settings_count ?></div>
        </div>

        <div class="settings-card p-5 border-l-4 border-l-indigo-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">Public Registration</span>
            <div class="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center"><i class="fas fa-user-plus text-indigo-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $allow_public_reg ? 'Enabled' : 'Disabled' ?></div>
        </div>

        <div class="settings-card p-5 border-l-4 border-l-amber-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">Blocked Domains</span>
            <div class="w-8 h-8 rounded-lg bg-amber-50 flex items-center justify-center"><i class="fas fa-shield-halved text-amber-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $total_blocked_count ?></div>
        </div>

        <div class="settings-card p-5 border-l-4 border-l-emerald-500">
          <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-semibold text-slate-500">Gemini Key Integration</span>
            <div class="w-8 h-8 rounded-lg bg-emerald-50 flex items-center justify-center"><i class="fas fa-brain text-emerald-600"></i></div>
          </div>
          <div class="text-2xl font-bold text-slate-900"><?= $gemini_configured ? 'Active (Ready)' : 'Inactive' ?></div>
        </div>
      </div>

      <div class="grid grid-cols-1 xl:grid-cols-3 gap-8">
        
        <!-- Left 2 Cols: General Config Form -->
        <div class="xl:col-span-2 space-y-8">
          <div class="settings-card p-6 lg:p-8">
            <h2 class="text-xl font-bold text-slate-900 mb-6 flex items-center gap-2">
              <i class="fas fa-sliders-h text-blue-600"></i> Global Configurations
            </h2>

            <form method="POST" class="space-y-6">
              <input type="hidden" name="action" value="save_general">

              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Platform Name -->
                <div>
                  <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-2">Platform Branding Name</label>
                  <input type="text" name="platform_name" value="<?= htmlspecialchars($platform_name) ?>" required
                         class="w-full px-4 py-2.5 rounded-xl border border-slate-200 focus:border-blue-500 outline-none transition text-sm">
                </div>

                <!-- Support Email -->
                <div>
                  <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-2">Support Contact Email</label>
                  <input type="email" name="support_email" value="<?= htmlspecialchars($support_email) ?>" required
                         class="w-full px-4 py-2.5 rounded-xl border border-slate-200 focus:border-blue-500 outline-none transition text-sm">
                </div>

                <!-- Gemini API Key -->
                <div class="md:col-span-2">
                  <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-2">
                    Gemini AI Integration API Key
                  </label>
                  <div class="relative">
                    <input type="password" name="gemini_api_key" id="gemini_api_key" value="<?= htmlspecialchars($gemini_api_key) ?>" placeholder="Enter API Key"
                           class="w-full pl-4 pr-10 py-2.5 rounded-xl border border-slate-200 focus:border-blue-500 outline-none transition text-sm font-mono">
                    <button type="button" onclick="togglePasswordVisibility()" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                      <i class="fas fa-eye" id="eyeIcon"></i>
                    </button>
                  </div>
                  <p class="text-xs text-slate-500 mt-1.5"><i class="fas fa-circle-info"></i> Used for real-time resume parsing, profile matching scores, and candidate insights generation.</p>
                </div>
              </div>

              <div class="border-t border-slate-100 pt-6 space-y-4">
                <h3 class="text-sm font-bold text-slate-700 uppercase tracking-wider">Registration & Security Settings</h3>
                
                <div class="flex items-start gap-3">
                  <div class="flex items-center h-5">
                    <input type="checkbox" name="allow_public_registration" id="allow_public_registration" <?= $allow_public_reg ? 'checked' : '' ?>
                           class="h-4 w-4 rounded border-slate-350 text-blue-600 focus:ring-blue-500">
                  </div>
                  <div>
                    <label for="allow_public_registration" class="text-sm font-bold text-slate-800">Allow Public Registration</label>
                    <p class="text-xs text-slate-500">Enable recruiters to self-register via the request access page. If disabled, access requests will be rejected by default.</p>
                  </div>
                </div>

                <div class="flex items-start gap-3">
                  <div class="flex items-center h-5">
                    <input type="checkbox" name="require_email_verification" id="require_email_verification" <?= $require_email_verif ? 'checked' : '' ?>
                           class="h-4 w-4 rounded border-slate-350 text-blue-600 focus:ring-blue-500">
                  </div>
                  <div>
                    <label for="require_email_verification" class="text-sm font-bold text-slate-800">Require Email Verification</label>
                    <p class="text-xs text-slate-500">Require registered recruiters to verify their email address before access requests can be evaluated by administrators.</p>
                  </div>
                </div>
              </div>

              <!-- Submit Buttons -->
              <div class="flex justify-end gap-2 pt-6 border-t border-slate-100">
                <button type="submit"
                        class="px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white font-bold rounded-xl text-sm shadow hover:shadow-lg transition flex items-center gap-2">
                  <i class="fas fa-save"></i> Save Global Configurations
                </button>
              </div>

            </form>
          </div>
        </div>

        <!-- Right 1 Col: Blocked Email Domains Manager -->
        <div class="xl:col-span-1">
          <div class="settings-card p-6 flex flex-col h-full">
            <h2 class="text-xl font-bold text-slate-900 mb-2 flex items-center gap-2">
              <i class="fas fa-shield-alt text-amber-600"></i> Domain Blocklist
            </h2>
            <p class="text-xs text-slate-500 mb-6">Restricts recruiters from using generic public email extensions (e.g. gmail.com) to register.</p>

            <!-- Add new domain form -->
            <form method="POST" class="mb-6">
              <input type="hidden" name="action" value="add_blocked_domain">
              <div class="flex gap-2">
                <div class="relative flex-1">
                  <input type="text" name="new_domain" required placeholder="e.g. trashmail.com"
                         class="w-full pl-8 pr-3 py-2 border border-slate-200 focus:border-blue-500 rounded-xl outline-none text-sm transition font-semibold">
                  <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 font-bold text-xs">@</span>
                </div>
                <button type="submit" 
                        class="px-4 py-2.5 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl text-xs transition flex-shrink-0">
                  Add Domain
                </button>
              </div>
            </form>

            <!-- Blocked domain tags list -->
            <div class="flex-1 overflow-y-auto max-h-[380px] pr-2 space-y-2 border border-slate-100 bg-slate-50/50 p-4 rounded-xl">
              <?php if (count($blocked_domains_list) === 0): ?>
                <div class="text-center py-10 text-slate-400 font-semibold text-xs">
                  <i class="fas fa-shield text-slate-300 text-xl mb-1.5 block"></i> No domains blocked
                </div>
              <?php else: ?>
                <div class="flex flex-wrap gap-2">
                  <?php foreach ($blocked_domains_list as $dm): ?>
                    <button type="button" onclick="confirmRemoveDomain('<?= htmlspecialchars($dm, ENT_QUOTES) ?>')"
                            class="domain-tag" title="Click to remove from Blocklist">
                      <span><?= htmlspecialchars($dm) ?></span>
                      <i class="fas fa-times text-[10px] text-slate-400"></i>
                    </button>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

      </div>

    </div>
  </div>

  <!-- Remove Domain form submit helper -->
  <form id="removeDomainForm" method="POST" class="hidden">
    <input type="hidden" name="action" value="delete_blocked_domain">
    <input type="hidden" name="domain_to_remove" id="remove_domain_value">
  </form>

  <script>
    // Toggle Mobile Sidebar
    document.getElementById('menuToggle')?.addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('active');
    });

    // Load SweetAlert toasts on load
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

    // Password Visibility toggle
    function togglePasswordVisibility() {
      const input = document.getElementById('gemini_api_key');
      const icon = document.getElementById('eyeIcon');
      if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
      } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
      }
    }

    // Confirm removing a blocked domain
    function confirmRemoveDomain(domainName) {
      Swal.fire({
        title: 'Unblock Domain?',
        html: `Are you sure you want to allow registrations from email addresses using <strong>@${domainName}</strong>?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, Remove Block',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#d97706',
        cancelButtonColor: '#6b7280'
      }).then((result) => {
        if (result.isConfirmed) {
          document.getElementById('remove_domain_value').value = domainName;
          document.getElementById('removeDomainForm').submit();
        }
      });
    }
  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
