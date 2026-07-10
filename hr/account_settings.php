<?php
session_start();
require '../db_connect.php';
require '../includes/credential_crypto.php';
require '../includes/hirelock_schema_helpers.php';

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

// Get company name
$company_name = $company_id
    ? $conn->query("SELECT company_name FROM companies WHERE id = $company_id")->fetch_assoc()['company_name'] ?? "Your Company"
    : "Your Company";

// Get user details for form
$user_stmt = $conn->prepare("SELECT name, email, job_title, password_attempts, last_password_attempt FROM users WHERE id = ?");
$user_stmt->bind_param("i", $hr_id);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$user_data = $user_result->fetch_assoc();
$user_stmt->close();

// Fetch saved job board credentials from the Company table
$savedCreds = [];
$credStmt = $conn->prepare("
    SELECT jobisite_username, postjobfree_username, blacklisted_candidates_json, data_compliance_settings_json
    FROM companies
    WHERE id = ?
");
$credStmt->bind_param("i", $company_id);
$credStmt->execute();
$res = $credStmt->get_result()->fetch_assoc();
$savedCreds['jobisite'] = $res['jobisite_username'] ?? '';
$savedCreds['postjobfree'] = $res['postjobfree_username'] ?? '';
$blacklisted_candidates = json_decode($res['blacklisted_candidates_json'] ?? '[]', true);
if (!is_array($blacklisted_candidates)) $blacklisted_candidates = [];
$compliance_settings = json_decode($res['data_compliance_settings_json'] ?? '{"retention_months": 12, "auto_anonymize": 0}', true);
$credStmt->close();


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_job_board_credentials'])) {

    $company_id = $_SESSION['company_id'];

    $boards = [
        'jobisite' => [
            $_POST['jobisite_username'] ?? '',
            $_POST['jobisite_password'] ?? ''
        ],
        'postjobfree' => [
            $_POST['postjobfree_username'] ?? '',
            $_POST['postjobfree_password'] ?? ''
        ]
    ];

    $jobisiteUsername = $boards['jobisite'][0] ?: null;
    $jobisitePassword = $boards['jobisite'][1] ? encryptCredential($boards['jobisite'][1]) : null;
    $postjobfreeUsername = $boards['postjobfree'][0] ?: null;
    $postjobfreePassword = $boards['postjobfree'][1] ? encryptCredential($boards['postjobfree'][1]) : null;

    $stmt = $conn->prepare("
        UPDATE companies
        SET
            jobisite_username = COALESCE(?, jobisite_username),
            jobisite_password_encrypted = COALESCE(?, jobisite_password_encrypted),
            postjobfree_username = COALESCE(?, postjobfree_username),
            postjobfree_password_encrypted = COALESCE(?, postjobfree_password_encrypted),
            updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->bind_param("ssssi", $jobisiteUsername, $jobisitePassword, $postjobfreeUsername, $postjobfreePassword, $company_id);
    $stmt->execute();

    $_SESSION['success_message'] = "Job board credentials saved.";
    header("Location: account_settings.php");
    exit;
}

// Handle Account Settings Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_account'])) {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $job_title = trim($_POST['job_title'] ?? '');
    
    // CSRF token validation
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error_message'] = "Security token invalid. Please try again.";
        header("Location: account_settings.php");
        exit;
    }
    
    // Validation
    $errors = [];

    if (empty($name)) $errors[] = "Name is required";
    if (strlen($name) > 100) $errors[] = "Name is too long";

    if (empty($email)) {
        $errors[] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }

    if (strlen($job_title) > 100) $errors[] = "Job title too long";

    $email_check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    $email_check->bind_param("si", $email, $hr_id);
    $email_check->execute();
    $email_check->store_result();

    if ($email_check->num_rows > 0) {
        $_SESSION['error_message'] = "This email is already in use by another account.";
        header("Location: account_settings.php");
        exit;
    }
    $email_check->close();
    
    if (empty($errors)) {
        $update_stmt = $conn->prepare("
            UPDATE users 
            SET name = ?, email = ?, job_title = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $update_stmt->bind_param("sssi", $name, $email, $job_title, $hr_id);
        
        if ($update_stmt->execute()) {
            // Update session name
            $_SESSION['name'] = $name;
            $_SESSION['email'] = $email;
            $_SESSION['success_message'] = "Account updated successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to update account. Please try again.";
        }
        $update_stmt->close();
    } else {
        $_SESSION['error_message'] = implode("<br>", $errors);
    }
    
    header("Location: account_settings.php");
    exit;
}

// Handle Password Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_password'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // CSRF token validation
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error_message'] = "Security token invalid. Please try again.";
        header("Location: account_settings.php");
        exit;
    }
    
    // Get current password hash
    $pass_stmt = $conn->prepare("SELECT password, password_attempts, last_password_attempt FROM users WHERE id = ?");
    $pass_stmt->bind_param("i", $hr_id);
    $pass_stmt->execute();
    $pass_result = $pass_stmt->get_result();
    $user = $pass_result->fetch_assoc();
    $pass_stmt->close();
    
    // Check if rate limited (use password_attempts column if exists)
    $attempts = $user['password_attempts'] ?? 0;
    $last_attempt = $user['last_password_attempt'] ?? null;
    
    if ($attempts >= 5 && $last_attempt && strtotime($last_attempt) > time() - 900) {
        $_SESSION['error_message'] = "Too many password attempts. Please try again in 15 minutes.";
        header("Location: account_settings.php");
        exit;
    }
    
    // Verify current password
    if (!password_verify($current_password, $user['password'])) {
        // Increment attempt counter (update column if exists)
        $conn->query("UPDATE users SET password_attempts = password_attempts + 1, last_password_attempt = NOW() WHERE id = $hr_id");
        $_SESSION['error_message'] = "Current password is incorrect.";
        header("Location: account_settings.php");
        exit;
    }
    
    // Validate new password
    $errors = [];
    if (strlen($new_password) < 8) $errors[] = "Password must be at least 8 characters";
    if (!preg_match('/[A-Z]/', $new_password)) $errors[] = "Password must contain at least one uppercase letter";
    if (!preg_match('/[0-9]/', $new_password)) $errors[] = "Password must contain at least one number";
    if ($new_password !== $confirm_password) $errors[] = "New passwords do not match";
    
    if (empty($errors)) {
        $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Check if password_attempts column exists
        $check_column = $conn->query("SHOW COLUMNS FROM users LIKE 'password_attempts'");
        if ($check_column->num_rows > 0) {
            $update_pass_stmt = $conn->prepare("UPDATE users SET password = ?, password_attempts = 0, last_password_attempt = NULL, updated_at = NOW() WHERE id = ?");
        } else {
            $update_pass_stmt = $conn->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
        }
        
        $update_pass_stmt->bind_param("si", $new_password_hash, $hr_id);
        
        if ($update_pass_stmt->execute()) {
            $_SESSION['success_message'] = "Password updated successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to update password. Please try again.";
        }
        $update_pass_stmt->close();
    } else {
        $_SESSION['error_message'] = implode("<br>", $errors);
    }
    
    header("Location: account_settings.php");
    exit;
}

// Handle Delete Account
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_account'])) {
    $password = $_POST['delete_password'] ?? '';
    $confirmation = $_POST['delete_confirmation'] ?? '';
    
    // CSRF token validation
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error_message'] = "Security token invalid. Please try again.";
        header("Location: account_settings.php");
        exit;
    }
    
    if ($confirmation !== 'DELETE') {
        $_SESSION['error_message'] = "Please type 'DELETE' to confirm account deletion.";
        header("Location: account_settings.php");
        exit;
    }
    
    // Verify password
    $pass_stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $pass_stmt->bind_param("i", $hr_id);
    $pass_stmt->execute();
    $pass_result = $pass_stmt->get_result();
    $user = $pass_result->fetch_assoc();
    $pass_stmt->close();
    
    if (!password_verify($password, $user['password'])) {
        $_SESSION['error_message'] = "Incorrect password.";
        header("Location: account_settings.php");
        exit;
    }
    
    // Soft delete the account (anonymize data)
    $delete_stmt = $conn->prepare("
        UPDATE users SET 
            name = 'Deleted User',
            email = CONCAT('deleted_', UNIX_TIMESTAMP(), '@hirelock.com'),
            job_title = '',
            password = '',
            is_active = 0,
            deleted_at = NOW()
        WHERE id = ?
    ");
    $delete_stmt->bind_param("i", $hr_id);
    
    if ($delete_stmt->execute()) {
        // Destroy session and redirect to login
        session_destroy();
        header("Location: ../login.php?message=account_deleted");
        exit;
    } else {
        $_SESSION['error_message'] = "Failed to delete account. Please contact support.";
        header("Location: account_settings.php");
        exit;
    }
}

// Handle Compliance Settings Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_compliance'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error_message'] = "Security token invalid.";
        header("Location: account_settings.php");
        exit;
    }
    
    $settings = [
        'retention_months' => (int)$_POST['retention_months'],
        'auto_anonymize' => isset($_POST['auto_anonymize']) ? 1 : 0
    ];
    
    $stmt = $conn->prepare("UPDATE companies SET data_compliance_settings_json = ? WHERE id = ?");
    $json = json_encode($settings);
    $stmt->bind_param("si", $json, $company_id);
    $stmt->execute();
    
    $_SESSION['success_message'] = "Data compliance settings updated successfully!";
    header("Location: account_settings.php");
    exit;
}

// Handle Add to Blacklist
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_blacklist'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error_message'] = "Security token invalid.";
        header("Location: account_settings.php");
        exit;
    }
    
    $email = trim($_POST['blacklist_email'] ?? '');
    $nric = trim($_POST['blacklist_nric'] ?? '');
    $reason = trim($_POST['blacklist_reason'] ?? '');
    
    if (empty($email) && empty($nric)) {
        $_SESSION['error_message'] = "Please provide an Email or NRIC/Passport.";
    } else {
        $blacklisted_candidates[] = [
            'email' => $email,
            'nric' => $nric,
            'reason' => $reason,
            'date' => date('Y-m-d H:i:s'),
            'added_by' => $hr_id,
            'added_by_name' => $hr_name
        ];
        
        $stmt = $conn->prepare("UPDATE companies SET blacklisted_candidates_json = ? WHERE id = ?");
        $json = json_encode($blacklisted_candidates);
        $stmt->bind_param("si", $json, $company_id);
        $stmt->execute();
        $_SESSION['success_message'] = "Candidate added to Do Not Hire list.";
    }
    header("Location: account_settings.php");
    exit;
}

// Handle Remove from Blacklist
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_blacklist'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error_message'] = "Security token invalid.";
        header("Location: account_settings.php");
        exit;
    }
    
    $index = (int)$_POST['blacklist_index'];
    if (isset($blacklisted_candidates[$index])) {
        unset($blacklisted_candidates[$index]);
        $blacklisted_candidates = array_values($blacklisted_candidates); // reindex
        
        $stmt = $conn->prepare("UPDATE companies SET blacklisted_candidates_json = ? WHERE id = ?");
        $json = json_encode($blacklisted_candidates);
        $stmt->bind_param("si", $json, $company_id);
        $stmt->execute();
        $_SESSION['success_message'] = "Candidate removed from Do Not Hire list.";
    }
    header("Location: account_settings.php");
    exit;
}

// Generate CSRF token
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Account Settings | HIRELOCK</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/landing.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  
  <!-- SweetAlert2 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  
  <style>
    /* Custom toggle switch */
    .toggle-switch {
      position: relative;
      display: inline-block;
      width: 60px;
      height: 32px;
    }
    
    .toggle-switch input {
      opacity: 0;
      width: 0;
      height: 0;
    }
    
    .toggle-slider {
      position: absolute;
      cursor: pointer;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background-color: #cbd5e1;
      transition: .4s;
      border-radius: 34px;
    }
    
    .toggle-slider:before {
      position: absolute;
      content: "";
      height: 24px;
      width: 24px;
      left: 4px;
      bottom: 4px;
      background-color: white;
      transition: .4s;
      border-radius: 50%;
    }
    
    input:checked + .toggle-slider {
      background-color: #3b82f6;
    }
    
    input:checked + .toggle-slider:before {
      transform: translateX(28px);
    }
    
    /* Eye toggle for password */
    .password-toggle {
      cursor: pointer;
      transition: color 0.2s;
    }
    
    .password-toggle:hover {
      color: #4f46e5;
    }
    
    /* Modal styles */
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
      max-width: 500px;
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
    
    /* Checkbox styles */
    .modern-checkbox {
      position: relative;
      display: inline-flex;
      align-items: center;
      cursor: pointer;
      user-select: none;
    }
    
    .modern-checkbox input {
      position: absolute;
      opacity: 0;
      cursor: pointer;
      height: 0;
      width: 0;
    }
    
    .checkmark {
      position: relative;
      height: 22px;
      width: 22px;
      background-color: #f1f5f9;
      border: 2px solid #cbd5e1;
      border-radius: 6px;
      transition: all 0.2s;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    
    .modern-checkbox:hover .checkmark {
      border-color: #94a3b8;
    }
    
    .modern-checkbox input:checked ~ .checkmark {
      background-color: #3b82f6;
      border-color: #3b82f6;
    }
    
    .checkmark:after {
      content: "";
      position: absolute;
      display: none;
    }
    
    .modern-checkbox input:checked ~ .checkmark:after {
      display: block;
      width: 5px;
      height: 10px;
      border: solid white;
      border-width: 0 2px 2px 0;
      transform: rotate(45deg);
      margin-top: -2px;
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
      <a href="account_settings.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl bg-gradient-to-r from-blue-50 to-blue-100/50 text-blue-700 font-medium">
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
            Account <span class="gradient-text">Settings</span>
          </h1>
          <p class="text-slate-600">Manage your personal account, security, and notification preferences.</p>
        </div>
        <div class="flex items-center gap-3">
          <!-- <div class="relative">
            <input type="text" placeholder="Search settings..." 
                   class="pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 w-full lg:w-64">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
          </div> -->
          <a href="hr_dashboard.php" 
             class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
            <i class="fas fa-arrow-left mr-2"></i> Back to Dashboard
          </a>
        </div>
      </div>

      <!-- Success/Error Messages -->
      <?php if (isset($_SESSION['success_message'])): ?>
        <div class="mb-6 glass-card p-4 border border-green-200 bg-green-50/50 rounded-xl animate-fade-in">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center">
              <i class="fas fa-check text-green-600"></i>
            </div>
            <div>
              <p class="font-medium text-green-800"><?= htmlspecialchars($_SESSION['success_message']) ?></p>
            </div>
          </div>
        </div>
        <?php unset($_SESSION['success_message']); ?>
      <?php endif; ?>

      <?php if (isset($_SESSION['error_message'])): ?>
        <div class="mb-6 glass-card p-4 border border-red-200 bg-red-50/50 rounded-xl animate-fade-in">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-full bg-red-100 flex items-center justify-center">
              <i class="fas fa-exclamation-triangle text-red-600"></i>
            </div>
            <div>
              <p class="font-medium text-red-800"><?= htmlspecialchars($_SESSION['error_message']) ?></p>
            </div>
          </div>
        </div>
        <?php unset($_SESSION['error_message']); ?>
      <?php endif; ?>

      <!-- Account Settings Card -->
      <div class="glass-card p-6 mb-8">
        <div class="flex items-center gap-3 mb-6">
          <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-500 flex items-center justify-center">
            <i class="fas fa-user text-white"></i>
          </div>
          <div>
            <h3 class="text-xl font-bold text-slate-900">Account Settings</h3>
            <p class="text-sm text-slate-500">Update your personal information</p>
          </div>
        </div>

        <form method="POST" action="" class="space-y-6">
          <input type="hidden" name="update_account" value="1">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
          
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Full Name <span class="text-red-500">*</span>
              </label>
              <input type="text"
                    name="name"
                    value="<?= htmlspecialchars($user_data['name'] ?? '') ?>"
                    required
                    placeholder="Enter your full name"
                    class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
            </div>
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Email Address
              </label>
              <input type="email"
                name="email"
                value="<?= htmlspecialchars($user_data['email'] ?? '') ?>"
                required
                placeholder="Enter your email address"
                class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">

              <!-- <p class="text-xs text-slate-500 mt-2">Contact support to change your email address</p> -->
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Job Title
              </label>
              <input type="text" 
                     name="job_title" 
                     value="<?= htmlspecialchars($user_data['job_title'] ?? '') ?>"
                     placeholder="e.g., HR Manager"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
            </div>
          </div>

          <div class="pt-4 border-t border-slate-200">
            <button type="submit" 
                    class="px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center group">
              <i class="fas fa-save mr-2 group-hover:rotate-12 transition-transform"></i> Save Changes
            </button>
          </div>
        </form>
      </div>

      <div class="glass-card p-6 mb-8">
        <!-- Header -->
        <div class="flex items-center gap-3 mb-6">
          <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-500 flex items-center justify-center">
            <i class="fas fa-network-wired text-white"></i>
          </div>
          <div>
            <h3 class="text-xl font-bold text-slate-900">Job Board Integrations</h3>
            <p class="text-sm text-slate-500">
              Securely connect external job platforms for automated posting
            </p>
          </div>
        </div>

        <form method="POST" class="space-y-6">
          <input type="hidden" name="save_job_board_credentials" value="1">

          <!-- Platforms Grid -->
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

          <?php $jobisiteSaved = !empty($savedCreds['jobisite']); ?>

          <div class="p-5 rounded-xl border 
              <?= $jobisiteSaved ? 'border-green-300 bg-green-50/30' : 'border-slate-200' ?> 
              hover:border-blue-300 transition-all">

            <!-- Header -->
            <div class="flex items-center gap-3 mb-4">
              <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center">
                <i class="fas fa-briefcase text-blue-600"></i>
              </div>
              <div>
                <p class="font-semibold text-slate-900">Jobisite</p>
                <p class="text-xs text-slate-500">Automated job publishing</p>
              </div>
            </div>

            <!-- Form Fields -->
            <div class="space-y-3">

              <!-- Username -->
              <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">
                  Username
                </label>
                <input
                  type="text"
                  name="jobisite_username"
                  value="<?= htmlspecialchars($savedCreds['jobisite'] ?? '') ?>"
                  placeholder="Jobisite Username"
                  class="w-full px-4 py-3 rounded-xl border border-slate-200 
                        focus:border-blue-500 focus:ring-2 focus:ring-blue-200 
                        outline-none transition-all"
                >
              </div>

              <!-- Password -->
              <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">
                  Password
                </label>

                <div class="relative">
                  <input
                    type="password"
                    id="jobisitePassword"
                    name="jobisite_password"
                    placeholder="<?= $jobisiteSaved ? '•••••••• (saved)' : 'Jobisite Password' ?>"
                    class="w-full px-4 py-3 rounded-xl border border-slate-200 
                          focus:border-blue-500 focus:ring-2 focus:ring-blue-200 
                          outline-none transition-all pr-12"
                  >

                  <button
                    type="button"
                    onclick="togglePassword('jobisitePassword', this)"
                    class="absolute right-3 top-1/2 -translate-y-1/2 password-toggle text-slate-400"
                  >
                    <i class="fas fa-eye"></i>
                  </button>
                </div>

                <?php if ($jobisiteSaved): ?>
                  <p class="text-xs text-green-600 mt-1 flex items-center gap-1">
                    <i class="fas fa-check-circle"></i> Credentials saved
                  </p>
                <?php endif; ?>
              </div>

            </div>
          </div>



            <?php $postJobFreeSaved = !empty($savedCreds['postjobfree']); ?>

            <div class="p-5 rounded-xl border 
                <?= $postJobFreeSaved ? 'border-green-300 bg-green-50/30' : 'border-slate-200' ?> 
                hover:border-indigo-300 transition-all">

              <!-- Header -->
              <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 rounded-lg bg-indigo-100 flex items-center justify-center">
                  <i class="fas fa-globe text-indigo-600"></i>
                </div>
                <div>
                  <p class="font-semibold text-slate-900">PostJobFree</p>
                  <p class="text-xs text-slate-500">Free global job distribution</p>
                </div>
              </div>

              <!-- Form Fields -->
              <div class="space-y-3">
                
                <!-- Username -->
                <div>
                  <label class="block text-sm font-medium text-slate-700 mb-1">
                    Username
                  </label>
                  <input
                    type="text"
                    name="postjobfree_username"
                    value="<?= htmlspecialchars($savedCreds['postjobfree'] ?? '') ?>"
                    placeholder="PostJobFree Username"
                    class="w-full px-4 py-3 rounded-xl border border-slate-200 
                          focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 
                          outline-none transition-all"
                  >
                </div>

                <!-- Password -->
                <div>
                  <label class="block text-sm font-medium text-slate-700 mb-1">
                    Password
                  </label>

                  <div class="relative">
                    <input
                      type="password"
                      id="postjobfreePassword"
                      name="postjobfree_password"
                      placeholder="<?= $postJobFreeSaved ? '•••••••• (saved)' : 'PostJobFree Password' ?>"
                      class="w-full px-4 py-3 rounded-xl border border-slate-200 
                            focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 
                            outline-none transition-all pr-12"
                    >

                    <button
                      type="button"
                      onclick="togglePassword('postjobfreePassword', this)"
                      class="absolute right-3 top-1/2 -translate-y-1/2 password-toggle text-slate-400"
                    >
                      <i class="fas fa-eye"></i>
                    </button>
                  </div>

                  <?php if ($postJobFreeSaved): ?>
                    <p class="text-xs text-green-600 mt-1 flex items-center gap-1">
                      <i class="fas fa-check-circle"></i> Credentials saved
                    </p>
                  <?php endif; ?>
                </div>

              </div>
            </div>


          </div>

          <!-- Footer -->
          <div class="flex flex-col sm:flex-row items-center justify-between gap-4 pt-4 border-t border-slate-200">
            <p class="text-sm text-slate-500 flex items-center gap-2">
              <i class="fas fa-lock text-green-600"></i>
              Credentials are encrypted and never shared
            </p>

            <button
              type="submit"
              class="px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all flex items-center"
            >
              <i class="fas fa-save mr-2"></i>
                <?= count($savedCreds) === 0 ? 'Save Credentials' : 'Update Credentials' ?>
            </button>
          </div>
        </form>
      </div>



      <!-- Password & Security Card -->
      <div class="glass-card p-6 mb-8">
        <div class="flex items-center gap-3 mb-6">
          <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-purple-500 to-pink-500 flex items-center justify-center">
            <i class="fas fa-lock text-white"></i>
          </div>
          <div>
            <h3 class="text-xl font-bold text-slate-900">Password & Security</h3>
            <p class="text-sm text-slate-500">Update your password and security settings</p>
          </div>
        </div>

        <form method="POST" action="" class="space-y-6">
          <input type="hidden" name="update_password" value="1">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
          
          <div class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Current Password <span class="text-red-500">*</span>
              </label>
              <div class="relative">
                <input type="password" 
                       name="current_password" 
                       id="currentPassword"
                       required
                       placeholder="Enter your current password"
                       class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 pr-12">
                <button type="button" 
                        onclick="togglePassword('currentPassword', this)"
                        class="absolute right-3 top-1/2 -translate-y-1/2 password-toggle text-slate-400">
                  <i class="fas fa-eye"></i>
                </button>
              </div>
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                New Password <span class="text-red-500">*</span>
              </label>
              <div class="relative">
                <input type="password" 
                       name="new_password" 
                       id="newPassword"
                       required
                       placeholder="Enter new password"
                       class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 pr-12">
                <button type="button" 
                        onclick="togglePassword('newPassword', this)"
                        class="absolute right-3 top-1/2 -translate-y-1/2 password-toggle text-slate-400">
                  <i class="fas fa-eye"></i>
                </button>
              </div>
              <div class="mt-2 space-y-1">
                <p class="text-xs text-slate-500">Password must contain:</p>
                <div id="passwordRules" class="space-y-1">
                  <div class="flex items-center gap-2">
                    <div id="ruleLength" class="w-4 h-4 rounded-full bg-slate-200 flex items-center justify-center">
                      <i class="fas fa-times text-xs text-slate-600"></i>
                    </div>
                    <span class="text-xs text-slate-600">At least 8 characters</span>
                  </div>
                  <div class="flex items-center gap-2">
                    <div id="ruleUppercase" class="w-4 h-4 rounded-full bg-slate-200 flex items-center justify-center">
                      <i class="fas fa-times text-xs text-slate-600"></i>
                    </div>
                    <span class="text-xs text-slate-600">At least one uppercase letter</span>
                  </div>
                  <div class="flex items-center gap-2">
                    <div id="ruleNumber" class="w-4 h-4 rounded-full bg-slate-200 flex items-center justify-center">
                      <i class="fas fa-times text-xs text-slate-600"></i>
                    </div>
                    <span class="text-xs text-slate-600">At least one number</span>
                  </div>
                </div>
              </div>
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Confirm New Password <span class="text-red-500">*</span>
              </label>
              <div class="relative">
                <input type="password" 
                       name="confirm_password" 
                       id="confirmPassword"
                       required
                       placeholder="Confirm new password"
                       class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 pr-12">
                <button type="button" 
                        onclick="togglePassword('confirmPassword', this)"
                        class="absolute right-3 top-1/2 -translate-y-1/2 password-toggle text-slate-400">
                  <i class="fas fa-eye"></i>
                </button>
              </div>
              <div class="mt-2">
                <div id="passwordMatch" class="flex items-center gap-2 opacity-0 transition-opacity">
                  <div class="w-4 h-4 rounded-full bg-slate-200 flex items-center justify-center">
                    <i class="fas fa-times text-xs text-slate-600"></i>
                  </div>
                  <span class="text-xs text-slate-600">Passwords match</span>
                </div>
              </div>
            </div>
          </div>

          <div class="pt-4 border-t border-slate-200">
            <button type="submit" 
                    class="px-6 py-3 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center group">
              <i class="fas fa-key mr-2 group-hover:rotate-12 transition-transform"></i> Update Password
            </button>
          </div>
        </form>
      </div>

      <!-- Compliance & Data Controls Card -->
      <div class="glass-card p-6 mb-8">
        <div class="flex items-center gap-3 mb-6">
          <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-red-500 to-rose-600 flex items-center justify-center">
            <i class="fas fa-shield-alt text-white"></i>
          </div>
          <div>
            <h3 class="text-xl font-bold text-slate-900">Compliance & Data Controls</h3>
            <p class="text-sm text-slate-500">Manage data retention policies and Do Not Hire (DNH) list.</p>
          </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
          <!-- Data Retention Settings -->
          <div>
            <h4 class="font-bold text-slate-800 mb-4 flex items-center gap-2">
              <i class="fas fa-database text-slate-400"></i> Data Retention Policy (PDPA/GDPR)
            </h4>
            <form method="POST" action="" class="space-y-4">
              <input type="hidden" name="update_compliance" value="1">
              <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
              
              <div>
                <label class="block text-sm font-medium text-slate-700 mb-2">Retain Candidate Data For</label>
                <select name="retention_months" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-red-500 focus:ring-2 focus:ring-red-200 outline-none transition-all">
                  <option value="6" <?= ($compliance_settings['retention_months'] ?? 12) == 6 ? 'selected' : '' ?>>6 Months</option>
                  <option value="12" <?= ($compliance_settings['retention_months'] ?? 12) == 12 ? 'selected' : '' ?>>1 Year</option>
                  <option value="24" <?= ($compliance_settings['retention_months'] ?? 12) == 24 ? 'selected' : '' ?>>2 Years</option>
                  <option value="999" <?= ($compliance_settings['retention_months'] ?? 12) == 999 ? 'selected' : '' ?>>Indefinitely (Not Recommended)</option>
                </select>
              </div>
              
              <label class="modern-checkbox flex items-start gap-3 p-3 border border-slate-200 rounded-xl hover:bg-slate-50 transition-colors">
                <input type="checkbox" name="auto_anonymize" value="1" <?= !empty($compliance_settings['auto_anonymize']) ? 'checked' : '' ?>>
                <span class="checkmark mt-0.5"></span>
                <div>
                  <span class="text-sm font-medium text-slate-700 block">Auto-Anonymize Expired Data</span>
                  <span class="text-xs text-slate-500">Automatically delete PII (Name, Email, Phone, Resume) but keep application stats for reporting.</span>
                </div>
              </label>

              <button type="submit" class="px-4 py-2 bg-slate-800 text-white rounded-xl text-sm font-medium hover:bg-slate-700 transition-colors">
                <i class="fas fa-save mr-2"></i> Save Compliance Settings
              </button>
            </form>
          </div>

          <!-- Do Not Hire List -->
          <div>
            <h4 class="font-bold text-slate-800 mb-4 flex items-center gap-2">
              <i class="fas fa-ban text-red-500"></i> Do Not Hire (DNH) List
            </h4>
            <div class="bg-red-50/50 border border-red-100 rounded-xl p-4 mb-4 h-48 overflow-y-auto">
              <?php if (empty($blacklisted_candidates)): ?>
                <div class="text-center text-slate-500 py-6">
                  <i class="fas fa-user-check text-3xl mb-2 opacity-50"></i>
                  <p class="text-sm">No candidates currently blacklisted.</p>
                </div>
              <?php else: ?>
                <ul class="space-y-3">
                  <?php foreach ($blacklisted_candidates as $index => $candidate): ?>
                    <li class="bg-white p-3 rounded-lg border border-red-200 shadow-sm flex justify-between items-start">
                      <div>
                        <p class="text-sm font-bold text-slate-800"><?= htmlspecialchars($candidate['email'] ?: $candidate['nric']) ?></p>
                        <p class="text-xs text-red-600 mt-1">Reason: <?= htmlspecialchars($candidate['reason']) ?></p>
                        <p class="text-xs text-slate-400 mt-1">Added by <?= htmlspecialchars($candidate['added_by_name'] ?? 'Unknown') ?> on <?= date('M d, Y', strtotime($candidate['date'])) ?></p>
                      </div>
                      <form method="POST" action="" onsubmit="return confirm('Remove this candidate from the Do Not Hire list?');">
                        <input type="hidden" name="remove_blacklist" value="1">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <input type="hidden" name="blacklist_index" value="<?= $index ?>">
                        <button type="submit" class="text-slate-400 hover:text-red-600 p-1" title="Revoke Ban">
                          <i class="fas fa-times"></i>
                        </button>
                      </form>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </div>

            <form method="POST" action="" class="space-y-3 p-4 border border-slate-200 rounded-xl bg-slate-50">
              <p class="text-xs font-bold text-slate-600 uppercase mb-2">Manually Add to Blacklist</p>
              <input type="hidden" name="add_blacklist" value="1">
              <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
              
              <div class="flex gap-3">
                <input type="email" name="blacklist_email" placeholder="Candidate Email" class="w-1/2 px-3 py-2 rounded-lg border border-slate-200 text-sm outline-none focus:border-red-500">
                <input type="text" name="blacklist_nric" placeholder="NRIC / Passport" class="w-1/2 px-3 py-2 rounded-lg border border-slate-200 text-sm outline-none focus:border-red-500">
              </div>
              <input type="text" name="blacklist_reason" required placeholder="Reason for ban (e.g. Failed Background Check)" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm outline-none focus:border-red-500">
              
              <button type="submit" class="w-full px-4 py-2 bg-red-600 text-white rounded-lg text-sm font-medium hover:bg-red-700 transition-colors flex items-center justify-center gap-2">
                <i class="fas fa-user-slash"></i> Ban Candidate
              </button>
            </form>
          </div>
        </div>
      </div>

      <!-- Notification Preferences Card (Simplified - Using Cookies/Session) -->
      <div class="glass-card p-6 mb-8">
        <div class="flex items-center gap-3 mb-6">
          <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-green-500 to-emerald-500 flex items-center justify-center">
            <i class="fas fa-bell text-white"></i>
          </div>
          <div>
            <h3 class="text-xl font-bold text-slate-900">Notification Preferences</h3>
            <p class="text-sm text-slate-500">Choose how you want to be notified</p>
          </div>
        </div>

        <div class="space-y-8">
          <!-- Email Notifications -->
          <div>
            <div class="flex items-center gap-3 mb-4">
              <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-blue-50 to-blue-100 flex items-center justify-center">
                <i class="fas fa-envelope text-blue-600"></i>
              </div>
              <h4 class="font-bold text-slate-900">Email Notifications</h4>
            </div>
            
            <div class="space-y-4 pl-11">
              <div class="flex items-center justify-between p-3 rounded-lg hover:bg-slate-50 transition-colors">
                <div>
                  <p class="font-medium text-slate-900">New application received</p>
                  <p class="text-sm text-slate-500">Get notified when a candidate applies</p>
                </div>
                <label class="toggle-switch">
                  <input type="checkbox" 
                         id="emailNewApp"
                         checked
                         onchange="saveNotificationPref('email_new_application', this.checked)">
                  <span class="toggle-slider"></span>
                </label>
              </div>
              
              <!-- <div class="flex items-center justify-between p-3 rounded-lg hover:bg-slate-50 transition-colors">
                <div>
                  <p class="font-medium text-slate-900">Candidate shortlisted</p>
                  <p class="text-sm text-slate-500">Notifications for shortlisted candidates</p>
                </div>
                <label class="toggle-switch">
                  <input type="checkbox" 
                         id="emailShortlisted"
                         checked
                         onchange="saveNotificationPref('email_candidate_shortlisted', this.checked)">
                  <span class="toggle-slider"></span>
                </label>
              </div> -->
              
              <div class="flex items-center justify-between p-3 rounded-lg hover:bg-slate-50 transition-colors">
                <div>
                  <p class="font-medium text-slate-900">Job posting expiring soon</p>
                  <p class="text-sm text-slate-500">Reminders for expiring job postings</p>
                </div>
                <label class="toggle-switch">
                  <input type="checkbox" 
                         id="emailJobExpiring"
                         checked
                         onchange="saveNotificationPref('email_job_expiring', this.checked)">
                  <span class="toggle-slider"></span>
                </label>
              </div>
            </div>
          </div>

          <!-- In-App Notifications -->
          <div>
            <!-- <div class="flex items-center gap-3 mb-4">
              <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-purple-50 to-purple-100 flex items-center justify-center">
                <i class="fas fa-bell text-purple-600"></i>
              </div>
              <h4 class="font-bold text-slate-900">In-App Notifications</h4>
            </div>
            
            <div class="space-y-4 pl-11">
              <div class="flex items-center justify-between p-3 rounded-lg hover:bg-slate-50 transition-colors">
                <div>
                  <p class="font-medium text-slate-900">New application received</p>
                  <p class="text-sm text-slate-500">In-app notifications for new applications</p>
                </div>
                <label class="toggle-switch">
                  <input type="checkbox" 
                         id="pushNewApp"
                         checked
                         onchange="saveNotificationPref('push_new_application', this.checked)">
                  <span class="toggle-slider"></span>
                </label>
              </div> -->
              
              <!-- <div class="flex items-center justify-between p-3 rounded-lg hover:bg-slate-50 transition-colors">
                <div>
                  <p class="font-medium text-slate-900">Candidate shortlisted</p>
                  <p class="text-sm text-slate-500">In-app notifications for shortlists</p>
                </div>
                <label class="toggle-switch">
                  <input type="checkbox" 
                         id="pushShortlisted"
                         checked
                         onchange="saveNotificationPref('push_candidate_shortlisted', this.checked)">
                  <span class="toggle-slider"></span>
                </label>
              </div> -->
            </div>
          </div>
        </div>

        <!-- Saving indicator -->
        <div id="savingIndicator" class="mt-4 p-3 bg-blue-50 rounded-lg flex items-center gap-3 hidden">
          <div class="w-6 h-6 rounded-full border-2 border-blue-500 border-t-transparent animate-spin"></div>
          <span class="text-sm text-blue-700">Saving preferences...</span>
        </div>
      </div>

      <!-- Session & Security Card (Simplified)
      <div class="glass-card p-6 mb-8">
        <div class="flex items-center gap-3 mb-6">
          <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-yellow-500 to-orange-500 flex items-center justify-center">
            <i class="fas fa-shield-alt text-white"></i>
          </div>
          <div>
            <h3 class="text-xl font-bold text-slate-900">Session & Security</h3>
            <p class="text-sm text-slate-500">Manage your account security</p>
          </div>
        </div>

        <div class="space-y-6">
          Current Session
          <div class="p-4 rounded-xl border border-green-200 bg-green-50">
            <div class="flex items-center gap-3 mb-2">
              <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center">
                <i class="fas fa-desktop text-green-600"></i>
              </div>
              <div>
                <p class="font-medium text-slate-900">Current Session</p>
                <p class="text-sm text-green-600">This device (<?= $_SERVER['REMOTE_ADDR'] ?>)</p>
              </div>
            </div>
            <div class="grid grid-cols-2 gap-2 text-sm">
              <div>
                <span class="text-slate-500">Browser:</span>
                <span class="font-medium text-slate-700 ml-2"><?= htmlspecialchars($_SERVER['HTTP_USER_AGENT']) ?></span>
              </div>
              <div>
                <span class="text-slate-500">Last Active:</span>
                <span class="font-medium text-slate-700 ml-2">Just now</span>
              </div>
            </div>
          </div>

          Two-Factor Authentication
          <div class="p-4 rounded-xl border border-slate-200">
            <div class="flex items-center justify-between">
              <div>
                <p class="font-medium text-slate-900">Two-Factor Authentication</p>
                <p class="text-sm text-slate-500">Add an extra layer of security to your account</p>
              </div>
              <button onclick="enable2FA()" 
                      class="px-4 py-2 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-lg font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300">
                <i class="fas fa-lock mr-2"></i> Enable 2FA
              </button>
            </div>
          </div>

          Sign Out All Devices
          <div class="pt-4 border-t border-slate-200">
            <form method="POST" action="../logout.php">
              <button type="submit" 
                      class="px-4 py-2 border border-red-300 text-red-600 rounded-lg font-medium hover:bg-red-50 transition-all duration-300">
                <i class="fas fa-sign-out-alt mr-2"></i> Sign Out
              </button>
            </form>
          </div>
        </div>
      </div> -->

      <!-- Danger Zone -->
      <!-- <div class="glass-card p-6 border border-red-200 bg-red-50/30">
        <div class="flex items-center gap-3 mb-6">
          <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-red-500 to-pink-500 flex items-center justify-center">
            <i class="fas fa-exclamation-triangle text-white"></i>
          </div>
          <div>
            <h3 class="text-xl font-bold text-slate-900">Danger Zone</h3>
            <p class="text-sm text-slate-500">Irreversible and destructive actions</p>
          </div>
        </div>

        <div class="p-4 rounded-xl border border-red-300 bg-white">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
              <p class="font-bold text-red-700">Delete Account</p>
              <p class="text-sm text-slate-600">Permanently delete your account and all associated data</p>
            </div>
            <button onclick="showDeleteModal()" 
                    class="px-6 py-3 bg-gradient-to-r from-red-600 to-pink-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 whitespace-nowrap">
              <i class="fas fa-trash mr-2"></i> Delete Account
            </button>
          </div>
        </div>
      </div> -->
    </div>
  </div>

  <!-- Delete Account Modal -->
  <div id="deleteModal" class="modal-overlay">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="text-2xl font-bold text-slate-900">Delete Account</h2>
        <button class="close-modal" onclick="closeDeleteModal()">×</button>
      </div>
      <form method="POST" action="" onsubmit="return validateDelete()">
        <input type="hidden" name="delete_account" value="1">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        
        <div class="modal-body">
          <div class="mb-6 p-4 rounded-xl border border-red-200 bg-red-50">
            <div class="flex items-start gap-3">
              <div class="w-10 h-10 rounded-full bg-red-100 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-exclamation-triangle text-red-600"></i>
              </div>
              <div>
                <p class="font-bold text-red-800 mb-2">Warning: This action cannot be undone</p>
                <p class="text-sm text-red-700">All your data, including job postings, candidates, and settings will be permanently deleted.</p>
              </div>
            </div>
          </div>

          <div class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Enter your password to confirm <span class="text-red-500">*</span>
              </label>
              <input type="password" 
                     name="delete_password" 
                     id="deletePassword"
                     required
                     placeholder="Enter your current password"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-red-500 focus:ring-2 focus:ring-red-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Type "DELETE" to confirm <span class="text-red-500">*</span>
              </label>
              <input type="text" 
                     name="delete_confirmation" 
                     id="deleteConfirmation"
                     required
                     placeholder="Type DELETE"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-red-500 focus:ring-2 focus:ring-red-200 outline-none transition-all duration-300">
            </div>

            <div class="flex items-start gap-3 p-3 bg-slate-50 rounded-lg">
              <div class="mt-0.5">
                <label class="modern-checkbox">
                  <input type="checkbox" id="deleteConfirmCheckbox" required>
                  <span class="checkmark"></span>
                </label>
              </div>
              <div>
                <p class="text-sm text-slate-700">
                  I understand that this will permanently delete my account and all associated data. I am responsible for backing up any important information before proceeding.
                </p>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" onclick="closeDeleteModal()" 
                  class="px-4 py-2 border border-slate-300 text-slate-700 rounded-lg font-medium hover:bg-slate-50 transition-all duration-300">
            Cancel
          </button>
          <button type="submit" 
                  class="px-4 py-2 bg-gradient-to-r from-red-600 to-pink-600 text-white rounded-lg font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300">
            <i class="fas fa-trash mr-2"></i> Delete Account Permanently
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- SweetAlert2 JS -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <script>
    // Mobile Menu Toggle
    document.getElementById('menuToggle')?.addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('active');
    });

    // Password toggle function
    function togglePassword(inputId, button) {
      const input = document.getElementById(inputId);
      if (!input) return;

      const icon = button.querySelector('i');

      if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
      } else {
        input.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
      }
    }

    // Password validation
    document.getElementById('newPassword')?.addEventListener('input', function() {
      const password = this.value;
      const lengthCheck = document.getElementById('ruleLength');
      const uppercaseCheck = document.getElementById('ruleUppercase');
      const numberCheck = document.getElementById('ruleNumber');
      
      // Length check
      if (password.length >= 8) {
        lengthCheck.innerHTML = '<i class="fas fa-check text-xs text-green-600"></i>';
        lengthCheck.className = 'w-4 h-4 rounded-full bg-green-100 flex items-center justify-center';
      } else {
        lengthCheck.innerHTML = '<i class="fas fa-times text-xs text-slate-600"></i>';
        lengthCheck.className = 'w-4 h-4 rounded-full bg-slate-200 flex items-center justify-center';
      }
      
      // Uppercase check
      if (/[A-Z]/.test(password)) {
        uppercaseCheck.innerHTML = '<i class="fas fa-check text-xs text-green-600"></i>';
        uppercaseCheck.className = 'w-4 h-4 rounded-full bg-green-100 flex items-center justify-center';
      } else {
        uppercaseCheck.innerHTML = '<i class="fas fa-times text-xs text-slate-600"></i>';
        uppercaseCheck.className = 'w-4 h-4 rounded-full bg-slate-200 flex items-center justify-center';
      }
      
      // Number check
      if (/[0-9]/.test(password)) {
        numberCheck.innerHTML = '<i class="fas fa-check text-xs text-green-600"></i>';
        numberCheck.className = 'w-4 h-4 rounded-full bg-green-100 flex items-center justify-center';
      } else {
        numberCheck.innerHTML = '<i class="fas fa-times text-xs text-slate-600"></i>';
        numberCheck.className = 'w-4 h-4 rounded-full bg-slate-200 flex items-center justify-center';
      }
      
      // Check password match
      checkPasswordMatch();
    });

    // Confirm password validation
    document.getElementById('confirmPassword')?.addEventListener('input', checkPasswordMatch);
    
    function checkPasswordMatch() {
      const newPass = document.getElementById('newPassword')?.value;
      const confirmPass = document.getElementById('confirmPassword')?.value;
      const matchElement = document.getElementById('passwordMatch');
      
      if (newPass && confirmPass) {
        if (newPass === confirmPass && newPass.length >= 8) {
          matchElement.innerHTML = `
            <div class="w-4 h-4 rounded-full bg-green-100 flex items-center justify-center">
              <i class="fas fa-check text-xs text-green-600"></i>
            </div>
            <span class="text-xs text-green-600">Passwords match</span>
          `;
          matchElement.className = 'flex items-center gap-2 opacity-100 transition-opacity';
        } else {
          matchElement.innerHTML = `
            <div class="w-4 h-4 rounded-full bg-red-100 flex items-center justify-center">
              <i class="fas fa-times text-xs text-red-600"></i>
            </div>
            <span class="text-xs text-red-600">Passwords don't match</span>
          `;
          matchElement.className = 'flex items-center gap-2 opacity-100 transition-opacity';
        }
      }
    }

    // Notification preferences using localStorage
    function saveNotificationPref(type, value) {
      const indicator = document.getElementById('savingIndicator');
      indicator.classList.remove('hidden');
      
      // Save to localStorage
      const prefs = JSON.parse(localStorage.getItem('notification_prefs') || '{}');
      prefs[type] = value;
      localStorage.setItem('notification_prefs', JSON.stringify(prefs));
      
      // Simulate API call
      setTimeout(() => {
        indicator.classList.add('hidden');
        showToast('Preferences saved!');
      }, 800);
    }
    
    // Load notification preferences from localStorage
    function loadNotificationPrefs() {
      const prefs = JSON.parse(localStorage.getItem('notification_prefs') || '{}');
      
      // Set checkboxes based on saved preferences
      document.getElementById('emailNewApp').checked = prefs.email_new_application !== false;
      document.getElementById('emailShortlisted').checked = prefs.email_candidate_shortlisted !== false;
      document.getElementById('emailJobExpiring').checked = prefs.email_job_expiring !== false;
      document.getElementById('pushNewApp').checked = prefs.push_new_application !== false;
      document.getElementById('pushShortlisted').checked = prefs.push_candidate_shortlisted !== false;
    }

    // Modal functions
    function showDeleteModal() {
      document.getElementById('deleteModal').style.display = 'flex';
      document.body.style.overflow = 'hidden';
    }
    
    function closeDeleteModal() {
      document.getElementById('deleteModal').style.display = 'none';
      document.body.style.overflow = 'auto';
    }

    // Validation for delete
    function validateDelete() {
      const confirmation = document.getElementById('deleteConfirmation').value;
      const checkbox = document.getElementById('deleteConfirmCheckbox');
      
      if (confirmation !== 'DELETE') {
        Swal.fire({
          icon: 'error',
          title: 'Confirmation Required',
          text: 'Please type "DELETE" exactly to confirm account deletion.',
          confirmButtonColor: '#ef4444'
        });
        return false;
      }
      
      if (!checkbox.checked) {
        Swal.fire({
          icon: 'error',
          title: 'Checkbox Required',
          text: 'Please check the confirmation checkbox.',
          confirmButtonColor: '#ef4444'
        });
        return false;
      }
      
      function validateDelete() {
        const confirmation = document.getElementById('deleteConfirmation').value;
        const checkbox = document.getElementById('deleteConfirmCheckbox');

        if (confirmation !== 'DELETE') {
          showToast('Please type DELETE exactly to confirm', 'error');
          return false;
        }

        if (!checkbox.checked) {
          showToast('Please confirm the checkbox before deleting', 'error');
          return false;
        }

        return true; // submit form
      }

    }

    // Enable 2FA function
    function enable2FA() {
      Swal.fire({
        title: 'Enable Two-Factor Authentication',
        html: `
          <div class="text-center py-4">
            <div class="w-20 h-20 mx-auto mb-4 rounded-full bg-blue-100 flex items-center justify-center">
              <i class="fas fa-lock text-blue-600 text-2xl"></i>
            </div>
            <p class="text-slate-600 mb-4">Two-factor authentication adds an extra layer of security to your account.</p>
            <p class="text-sm text-slate-500">This feature will be available in the next update.</p>
          </div>
        `,
        icon: 'info',
        confirmButtonText: 'Got it',
        confirmButtonColor: '#2563eb',
      });
    }

    // Close modal when clicking outside
    window.addEventListener('click', function(e) {
      if (e.target.id === 'deleteModal') closeDeleteModal();
    });

    // Toast notification
    function showToast(message) {
      const Toast = Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true,
        didOpen: (toast) => {
          toast.onmouseenter = Swal.stopTimer;
          toast.onmouseleave = Swal.resumeTimer;
        }
      });
      Toast.fire({
        icon: 'success',
        title: message
      });
    }

    // Load notification preferences on page load
    document.addEventListener('DOMContentLoaded', function() {
      loadNotificationPrefs();
      
    });

          // Show success/error messages
      document.addEventListener('DOMContentLoaded', function () {

        loadNotificationPrefs();

        <?php if (isset($_SESSION['success_message'])): ?>
          showToast("<?= addslashes($_SESSION['success_message']) ?>", "success");
          <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
          showToast("<?= addslashes($_SESSION['error_message']) ?>", "error");
          <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>

      });

  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
