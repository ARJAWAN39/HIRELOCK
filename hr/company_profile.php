<?php
session_start();
require '../db_connect.php';
require '../includes/hirelock_schema_helpers.php';

// Protect route - only HR users
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

$hr_id = $_SESSION['user_id'];
$hr_name = $_SESSION['name'];
$hr_email = $_SESSION['email'];
$company_id = $_SESSION['company_id'] ?? null;

// Get company info linked to HR
$stmt = $conn->prepare("SELECT * FROM companies WHERE id = ?");
$stmt->bind_param("i", $company_id);
$stmt->execute();
$company = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$company) {
    $_SESSION['error_message'] = "Company profile not found.";
    header("Location: hr_dashboard.php");
    exit;
}

// Get HR users count for this company
$hr_count_stmt = $conn->prepare("SELECT COUNT(*) as hr_count FROM users WHERE company_id = ? AND role = 'hr'");
$hr_count_stmt->bind_param("i", $company_id);
$hr_count_stmt->execute();
$hr_count_result = $hr_count_stmt->get_result()->fetch_assoc();
$hr_count = $hr_count_result['hr_count'] ?? 0;
$hr_count_stmt->close();

// Get job count for this company
$job_count_stmt = $conn->prepare("SELECT COUNT(*) as job_count FROM job_postings WHERE company_id = ?");
$job_count_stmt->bind_param("i", $company_id);
$job_count_stmt->execute();
$job_count_result = $job_count_stmt->get_result()->fetch_assoc();
$job_count = $job_count_result['job_count'] ?? 0;
$job_count_stmt->close();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error_message'] = "Security token invalid. Please try again.";
        header("Location: company_profile.php");
        exit;
    }
    
    $form_type = $_POST['form_type'] ?? '';
    
    if ($form_type === 'overview') {
        // Handle overview update
        $company_name = trim($_POST['company_name'] ?? '');
        $company_email = trim($_POST['company_email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $industry = trim($_POST['industry'] ?? '');
        $company_size = trim($_POST['company_size'] ?? '');
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $contact_phone = trim($_POST['contact_phone'] ?? '');
        $job_title = trim($_POST['job_title'] ?? '');
        
        $errors = [];
        
        if (empty($company_name)) $errors[] = "Company name is required";
        if (strlen($company_name) > 200) $errors[] = "Company name is too long";
        
        if (empty($company_email)) {
            $errors[] = "Company email is required";
        } elseif (!filter_var($company_email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format";
        }
        
        // Check if email is already in use by another company
        $email_check = $conn->prepare("SELECT id FROM companies WHERE company_email = ? AND id != ?");
        $email_check->bind_param("si", $company_email, $company_id);
        $email_check->execute();
        $email_check->store_result();
        
        if ($email_check->num_rows > 0) {
            $errors[] = "This email is already in use by another company";
        }
        $email_check->close();
        
        if (empty($errors)) {
            $update_stmt = $conn->prepare("
                UPDATE companies 
                SET company_name = ?, company_email = ?, phone = ?, industry = ?, company_size = ?, 
                    first_name = ?, last_name = ?, contact_phone = ?, job_title = ?, updated_at = NOW() 
                WHERE id = ?
            ");
            $update_stmt->bind_param("sssssssssi", $company_name, $company_email, $phone, $industry, $company_size, 
                $first_name, $last_name, $contact_phone, $job_title, $company_id);
            
            if ($update_stmt->execute()) {
                $_SESSION['success_message'] = "Company overview updated successfully!";
            } else {
                $_SESSION['error_message'] = "Failed to update company overview.";
            }
            $update_stmt->close();
        } else {
            $_SESSION['error_message'] = implode("<br>", $errors);
        }
        
    } elseif ($form_type === 'address') {
        // Handle address update
        $address_line1 = trim($_POST['address_line1'] ?? '');
        $address_line2 = trim($_POST['address_line2'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $state = trim($_POST['state'] ?? '');
        $postcode = trim($_POST['postcode'] ?? '');
        $country = trim($_POST['country'] ?? 'Malaysia');
        
        $update_stmt = $conn->prepare("
            UPDATE companies 
            SET address_line1 = ?, address_line2 = ?, city = ?, state = ?, postcode = ?, country = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $update_stmt->bind_param("ssssssi", $address_line1, $address_line2, $city, $state, $postcode, $country, $company_id);
        
        if ($update_stmt->execute()) {
            $_SESSION['success_message'] = "Company address updated successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to update company address.";
        }
        $update_stmt->close();
        
    } elseif ($form_type === 'branding') {
        // Handle branding update
        $description = trim($_POST['description'] ?? '');
        $website = trim($_POST['website'] ?? '');
        
        $errors = [];
        
        if (strlen($description) > 2000) {
            $errors[] = "Description is too long (max 2000 characters)";
        }
        
        if ($website && !filter_var($website, FILTER_VALIDATE_URL)) {
            $errors[] = "Invalid website URL";
        }
        
        if (empty($errors)) {
            // Handle logo upload
            $logo_path = $_POST['existing_logo'] ?? $company['logo'] ?? null;
            
            if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/company_logos/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_extension = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                
                if (in_array($file_extension, $allowed_extensions)) {
                    if ($_FILES['logo']['size'] <= 2 * 1024 * 1024) { // 2MB max
                        $filename = 'company_' . $company_id . '_' . time() . '.' . $file_extension;
                        $target_file = $upload_dir . $filename;
                        
                        if (move_uploaded_file($_FILES['logo']['tmp_name'], $target_file)) {
                            $logo_path = 'uploads/company_logos/' . $filename;
                            
                            // Delete old logo if exists and not default
                            if ($company['logo'] && file_exists('../' . $company['logo'])) {
                                unlink('../' . $company['logo']);
                            }
                        }
                    }
                }
            }
            
            $update_stmt = $conn->prepare("
                UPDATE companies 
                SET description = ?, website = ?, logo = ?, updated_at = NOW() 
                WHERE id = ?
            ");
            $update_stmt->bind_param("sssi", $description, $website, $logo_path, $company_id);
            
            if ($update_stmt->execute()) {
                $_SESSION['success_message'] = "Company branding updated successfully!";
            } else {
                $_SESSION['error_message'] = "Failed to update company branding.";
            }
            $update_stmt->close();
        } else {
            $_SESSION['error_message'] = implode("<br>", $errors);
        }
    }
    
    hirelock_log_report(
        $conn,
        (int) $company_id,
        (int) $hr_id,
        'activity_log',
        'Company profile section updated',
        [
            'action' => 'company_profile_update',
            'section' => $form_type,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? ''
        ],
        'logged',
        'company',
        (int) $company_id
    );
    
    header("Location: company_profile.php");
    exit;
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Company Profile | HIRELOCK</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/landing.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  
  <!-- SweetAlert2 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  
  <style>
    /* Logo upload styles */
    .logo-upload-container {
      position: relative;
      width: 120px;
      height: 120px;
      border-radius: 16px;
      border: 2px dashed #cbd5e1;
      cursor: pointer;
      overflow: hidden;
      background: #f8fafc;
      transition: all 0.3s ease;
    }
    
    .logo-upload-container:hover {
      border-color: #3b82f6;
      background: #eff6ff;
    }
    
    .logo-upload-container.has-logo:hover .logo-overlay {
      opacity: 1;
    }
    
    .logo-preview {
      width: 100%;
      height: 100%;
      object-fit: contain;
      padding: 12px;
    }
    
    .logo-placeholder {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      width: 100%;
      height: 100%;
      color: #64748b;
    }
    
    .logo-overlay {
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: rgba(0, 0, 0, 0.7);
      display: flex;
      align-items: center;
      justify-content: center;
      opacity: 0;
      transition: opacity 0.3s ease;
    }
    
    /* Status badges */
    .status-badge {
      display: inline-flex;
      align-items: center;
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
      gap: 4px;
    }
    
    .status-approved {
      background: #dcfce7;
      color: #166534;
      border: 1px solid #bbf7d0;
    }
    
    /* Character counter */
    .char-counter {
      font-size: 12px;
      text-align: right;
      margin-top: 4px;
      color: #64748b;
    }
    
    .char-counter.warning {
      color: #f59e0b;
    }
    
    .char-counter.error {
      color: #ef4444;
    }
    
    /* Section headers */
    .section-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 24px;
    }
    
    .section-title {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    
    .section-icon {
      width: 48px;
      height: 48px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    
    /* Stats grid */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 16px;
      margin-bottom: 32px;
    }
    
    .stat-card {
      background: white;
      border-radius: 16px;
      padding: 20px;
      border: 1px solid #e2e8f0;
      transition: all 0.3s ease;
    }
    
    .stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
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
        <?php if ($job_count > 0): ?>
          <span class="ml-auto bg-blue-100 text-blue-800 text-xs font-bold px-2 py-1 rounded-full"><?= $job_count ?></span>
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
      <a href="company_profile.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl bg-gradient-to-r from-blue-50 to-blue-100/50 text-blue-700 font-medium">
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
          <span class="text-white font-bold">
            <?= strtoupper(substr($hr_name ?? 'H', 0, 1)) ?>
          </span>
        </div>

        <div class="flex-1 min-w-0">
          <p class="font-medium text-slate-900 truncate"><?= htmlspecialchars($hr_name) ?></p>
          <p class="text-sm text-slate-500 truncate"><?= htmlspecialchars($company['company_name']) ?></p>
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
            Company <span class="gradient-text">Profile</span>
          </h1>
          <p class="text-slate-600">Manage your company information and branding</p>
        </div>
        <div class="flex items-center gap-3"> <a href="hr_dashboard.php" 
             class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
            <i class="fas fa-arrow-left mr-2"></i> Back to Dashboard
          </a>
        </div>
      </div>

      <!-- Success/Error Messages -->

      <!-- Company Stats -->
      <div class="stats-grid">
        <div class="stat-card">
          <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center">
              <i class="fas fa-building text-blue-600 text-xl"></i>
            </div>
            <div>
              <p class="text-sm text-slate-500">Company Status</p>
              <div class="flex items-center gap-2">
                <!-- <p class="text-lg font-bold text-slate-900">Verified</p> -->
                <span class="status-badge status-approved">
                  <i class="fas fa-check-circle"></i> Verified
                </span>
              </div>
            </div>
          </div>
        </div>

        <div class="stat-card">
          <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-100 to-pink-200 flex items-center justify-center">
              <i class="fas fa-briefcase text-purple-600 text-xl"></i>
            </div>
            <div>
              <p class="text-sm text-slate-500">Active Jobs</p>
              <p class="text-lg font-bold text-slate-900"><?= $job_count ?></p>
            </div>
          </div>
        </div>
      </div>

      <!-- Company Overview Section -->
      <div class="glass-card p-6 mb-6">
        <div class="section-header">
          <div class="section-title">
            <div class="section-icon bg-gradient-to-br from-blue-500 to-indigo-500">
              <i class="fas fa-info-circle text-white"></i>
            </div>
            <div>
              <h3 class="text-xl font-bold text-slate-900">Company Overview</h3>
              <p class="text-sm text-slate-500">Basic company information</p>
            </div>
          </div>
          <div class="section-actions">
            <span class="status-badge status-approved">
              <i class="fas fa-shield-alt"></i> SSM Verified
            </span>
          </div>
        </div>

        <form method="POST" action="" class="space-y-6" id="overviewForm">
          <input type="hidden" name="form_type" value="overview">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
          <input type="hidden" name="company_id" value="<?= $company['id'] ?>">
          
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Company Name <span class="text-red-500">*</span>
              </label>
              <input type="text" 
                     name="company_name"
                     value="<?= htmlspecialchars($company['company_name'] ?? '') ?>"
                     required
                     placeholder="Enter company name"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                SSM Number
              </label>
              <div class="relative">
                <input type="text" 
                       value="<?= htmlspecialchars($company['ssm_number'] ?? '') ?>"
                       class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-slate-50 text-slate-600"
                       readonly>
                <div class="absolute right-3 top-1/2 -translate-y-1/2">
                  <i class="fas fa-check-circle text-green-500"></i>
                </div>
              </div>
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Company Email <span class="text-red-500">*</span>
              </label>
              <input type="email" 
                     name="company_email"
                     value="<?= htmlspecialchars($company['company_email'] ?? '') ?>"
                     required
                     placeholder="company@example.com"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Phone Number
              </label>
              <input type="tel" 
                     name="phone"
                     value="<?= htmlspecialchars($company['phone'] ?? '') ?>"
                     placeholder="+60 12-345 6789"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Industry
              </label>
              <select name="industry" 
                      class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
                <option value="">Select Industry</option>
                <option value="Technology" <?= ($company['industry'] ?? '') == 'Technology' ? 'selected' : '' ?>>Technology</option>
                <option value="Finance" <?= ($company['industry'] ?? '') == 'Finance' ? 'selected' : '' ?>>Finance</option>
                <option value="Healthcare" <?= ($company['industry'] ?? '') == 'Healthcare' ? 'selected' : '' ?>>Healthcare</option>
                <option value="Education" <?= ($company['industry'] ?? '') == 'Education' ? 'selected' : '' ?>>Education</option>
                <option value="Manufacturing" <?= ($company['industry'] ?? '') == 'Manufacturing' ? 'selected' : '' ?>>Manufacturing</option>
                <option value="Retail" <?= ($company['industry'] ?? '') == 'Retail' ? 'selected' : '' ?>>Retail</option>
                <option value="Hospitality" <?= ($company['industry'] ?? '') == 'Hospitality' ? 'selected' : '' ?>>Hospitality</option>
                <option value="Construction" <?= ($company['industry'] ?? '') == 'Construction' ? 'selected' : '' ?>>Construction</option>
                <option value="Real Estate" <?= ($company['industry'] ?? '') == 'Real Estate' ? 'selected' : '' ?>>Real Estate</option>
                <option value="Other" <?= ($company['industry'] ?? '') == 'Other' ? 'selected' : '' ?>>Other</option>
              </select>
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Company Size
              </label>
              <select name="company_size" 
                      class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
                <option value="">Select Size</option>
                <option value="1-10" <?= ($company['company_size'] ?? '') == '1-10' ? 'selected' : '' ?>>1-10 employees</option>
                <option value="11-50" <?= ($company['company_size'] ?? '') == '11-50' ? 'selected' : '' ?>>11-50 employees</option>
                <option value="51-200" <?= ($company['company_size'] ?? '') == '51-200' ? 'selected' : '' ?>>51-200 employees</option>
                <option value="201-500" <?= ($company['company_size'] ?? '') == '201-500' ? 'selected' : '' ?>>201-500 employees</option>
                <option value="501-1000" <?= ($company['company_size'] ?? '') == '501-1000' ? 'selected' : '' ?>>501-1,000 employees</option>
                <option value="1000+" <?= ($company['company_size'] ?? '') == '1000+' ? 'selected' : '' ?>>1,000+ employees</option>
              </select>
            </div>
          </div>

          <!-- Divider -->
          <div class="border-t border-slate-200/60 my-6 pt-6">
            <h4 class="text-md font-bold text-slate-800 mb-1 flex items-center gap-2">
              <i class="fas fa-user-tie text-blue-600"></i> Primary Contact Person
            </h4>
            <p class="text-xs text-slate-500">Details of the representative contact for this company</p>
          </div>

          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                First Name
              </label>
              <input type="text" 
                     name="first_name"
                     value="<?= htmlspecialchars($company['first_name'] ?? '') ?>"
                     placeholder="Enter first name"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Last Name
              </label>
              <input type="text" 
                     name="last_name"
                     value="<?= htmlspecialchars($company['last_name'] ?? '') ?>"
                     placeholder="Enter last name"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Contact Phone
              </label>
              <input type="tel" 
                     name="contact_phone"
                     value="<?= htmlspecialchars($company['contact_phone'] ?? '') ?>"
                     placeholder="+60 12-345 6789"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Job Title
              </label>
              <input type="text" 
                     name="job_title"
                     value="<?= htmlspecialchars($company['job_title'] ?? '') ?>"
                     placeholder="e.g. HR Director, Talent Acquisition Manager"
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

      <!-- Company Address Section -->
      <div class="glass-card p-6 mb-6">
        <div class="section-header">
          <div class="section-title">
            <div class="section-icon bg-gradient-to-br from-green-500 to-emerald-500">
              <i class="fas fa-map-marker-alt text-white"></i>
            </div>
            <div>
              <h3 class="text-xl font-bold text-slate-900">Company Address</h3>
              <p class="text-sm text-slate-500">Primary business location</p>
            </div>
          </div>
        </div>

        <form method="POST" action="" class="space-y-6" id="addressForm">
          <input type="hidden" name="form_type" value="address">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
          <input type="hidden" name="company_id" value="<?= $company['id'] ?>">
          
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Address Line 1
              </label>
              <input type="text" 
                     name="address_line1"
                     value="<?= htmlspecialchars($company['address_line1'] ?? '') ?>"
                     placeholder="Street, building, unit number"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Address Line 2
              </label>
              <input type="text" 
                     name="address_line2"
                     value="<?= htmlspecialchars($company['address_line2'] ?? '') ?>"
                     placeholder="Apartment, suite, unit, etc."
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                City
              </label>
              <input type="text" 
                     name="city"
                     value="<?= htmlspecialchars($company['city'] ?? '') ?>"
                     placeholder="Enter city"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                State
              </label>
              <input type="text" 
                     name="state"
                     value="<?= htmlspecialchars($company['state'] ?? '') ?>"
                     placeholder="Enter state"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Postcode
              </label>
              <input type="text" 
                     name="postcode"
                     value="<?= htmlspecialchars($company['postcode'] ?? '') ?>"
                     placeholder="Enter postcode"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none transition-all duration-300">
            </div>

            <div>
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Country
              </label>
              <input type="text" 
                     name="country"
                     value="<?= htmlspecialchars($company['country'] ?? 'Malaysia') ?>"
                     placeholder="Enter country"
                     class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none transition-all duration-300">
            </div>
          </div>

          <div class="pt-4 border-t border-slate-200">
            <button type="submit" 
                    class="px-6 py-3 bg-gradient-to-r from-green-600 to-emerald-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center group">
              <i class="fas fa-save mr-2 group-hover:rotate-12 transition-transform"></i> Save Changes
            </button>
          </div>
        </form>
      </div>

      <!-- Branding & Description Section -->
      <div class="glass-card p-6">
        <div class="section-header">
          <div class="section-title">
            <div class="section-icon bg-gradient-to-br from-purple-500 to-pink-500">
              <i class="fas fa-palette text-white"></i>
            </div>
            <div>
              <h3 class="text-xl font-bold text-slate-900">Branding & Description</h3>
              <p class="text-sm text-slate-500">Company branding and public description</p>
            </div>
          </div>
        </div>

        <form method="POST" action="" enctype="multipart/form-data" class="space-y-6" id="brandingForm">
          <input type="hidden" name="form_type" value="branding">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
          <input type="hidden" name="company_id" value="<?= $company['id'] ?>">
          <input type="hidden" name="existing_logo" value="<?= htmlspecialchars($company['logo'] ?? '') ?>">
          
          <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Logo Upload -->
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-4">
                Company Logo
              </label>
              
              <div class="mb-4">
                <div class="logo-upload-container <?= !empty($company['logo']) ? 'has-logo' : '' ?>" 
                     onclick="document.getElementById('logoUpload').click()">
                  <?php if (!empty($company['logo'])): ?>
                    <img src="../<?= htmlspecialchars($company['logo']) ?>" 
                         alt="Company Logo" 
                         class="logo-preview">
                    <div class="logo-overlay">
                      <span class="text-white text-sm font-medium"><i class="fas fa-edit mr-2"></i>Change</span>
                    </div>
                  <?php else: ?>
                    <div class="logo-placeholder">
                      <i class="fas fa-cloud-upload-alt text-2xl mb-2"></i>
                      <p class="text-xs font-medium">Upload Logo</p>
                    </div>
                  <?php endif; ?>
                </div>
                <input type="file" 
                       id="logoUpload" 
                       name="logo" 
                       accept="image/*" 
                       class="hidden" 
                       onchange="previewLogo(event)">
              </div>
              
              <p class="text-xs text-slate-500">
                <i class="fas fa-info-circle mr-1"></i> 
                Recommended: 256×256px, max 2MB
              </p>
            </div>

            <!-- Description -->
            <div class="lg:col-span-2">
              <label class="block text-sm font-medium text-slate-700 mb-2">
                Company Description
              </label>
              <textarea name="description" 
                        rows="6"
                        id="description"
                        placeholder="Describe your company culture, mission, and values..."
                        class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-purple-500 focus:ring-2 focus:ring-purple-200 outline-none transition-all duration-300 resize-none"><?= htmlspecialchars($company['description'] ?? '') ?></textarea>
              <div id="charCounter" class="char-counter">0/2000 characters</div>
              <p class="text-xs text-slate-500 mt-2">
                <i class="fas fa-lightbulb mr-1"></i> 
                This description appears on your job postings
                &emsp; &emsp;<i class="fas fa-briefcase mr-1"></i>
                  Your logo will be shown on job listings
              </p>
            </div>
          </div>

          <!-- Website -->
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-2">
              Website
            </label>
            <div class="relative">
              <i class="fas fa-link absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
              <input type="url" 
                     name="website"
                     value="<?= htmlspecialchars($company['website'] ?? '') ?>"
                     placeholder="https://example.com"
                     class="w-full pl-12 pr-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
            </div>
          </div>

          <div class="pt-4 border-t border-slate-200">
            <button type="submit" 
                    class="px-6 py-3 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center group">
              <i class="fas fa-save mr-2 group-hover:rotate-12 transition-transform"></i> Save Changes
            </button>
          </div>
        </form>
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

    // Logo preview function
    function previewLogo(event) {
      const input = event.target;
      const previewContainer = input.closest('div').querySelector('.logo-upload-container');
      
      if (input.files && input.files[0]) {
        const file = input.files[0];
        
        // Validate file size (2MB max)
        if (file.size > 2 * 1024 * 1024) {
          Swal.fire({
            icon: 'error',
            title: 'File too large',
            text: 'Please select an image smaller than 2MB',
            confirmButtonColor: '#ef4444'
          });
          input.value = '';
          return;
        }
        
        // Validate file type
        const validTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!validTypes.includes(file.type)) {
          Swal.fire({
            icon: 'error',
            title: 'Invalid file type',
            text: 'Please select a JPEG, PNG, GIF, or WebP image',
            confirmButtonColor: '#ef4444'
          });
          input.value = '';
          return;
        }
        
        const reader = new FileReader();
        
        reader.onload = function(e) {
          previewContainer.innerHTML = `
            <img src="${e.target.result}" alt="Logo Preview" class="logo-preview">
            <div class="logo-overlay">
              <span class="text-white text-sm font-medium"><i class="fas fa-edit mr-2"></i>Change</span>
            </div>
          `;
          previewContainer.classList.add('has-logo');
        };
        
        reader.readAsDataURL(file);
      }
    }

    // Character counter for description
    const descriptionTextarea = document.getElementById('description');
    const charCounter = document.getElementById('charCounter');
    
    if (descriptionTextarea && charCounter) {
      function updateCharCounter() {
        const length = descriptionTextarea.value.length;
        charCounter.textContent = `${length}/2000 characters`;
        
        if (length > 1900 && length <= 2000) {
          charCounter.className = 'char-counter warning';
        } else if (length > 2000) {
          charCounter.className = 'char-counter error';
        } else {
          charCounter.className = 'char-counter';
        }
      }
      
      descriptionTextarea.addEventListener('input', updateCharCounter);
      updateCharCounter(); // Initial count
    }

    // Form submission with AJAX for better UX
    document.querySelectorAll('form').forEach(form => {
      form.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const form = this;
        const formType = form.querySelector('input[name="form_type"]').value;
        const submitBtn = form.querySelector('button[type="submit"]');
        const originalText = submitBtn.innerHTML;
        
        // Show loading state
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Saving...';
        submitBtn.disabled = true;
        
        // Create FormData
        const formData = new FormData(form);
        
        // Send AJAX request
        fetch(window.location.href, {
          method: 'POST',
          body: formData
        })
        .then(response => {
          if (response.redirected) {
            // Reload the page to show success/error message
            window.location.reload();
          } else {
            throw new Error('Network response was not ok');
          }
        })
        .catch(error => {
          console.error('Error:', error);
          submitBtn.innerHTML = originalText;
          submitBtn.disabled = false;
          
          Swal.fire({
            icon: 'error',
            title: 'Error',
            text: 'Failed to save changes. Please try again.',
            confirmButtonColor: '#ef4444'
          });
        });
      });
    });

    // Industry select styling
    document.querySelectorAll('select').forEach(select => {
      select.addEventListener('change', function() {
        if (this.value) {
          this.classList.add('text-slate-900');
        } else {
          this.classList.remove('text-slate-900');
        }
      });
      
      // Trigger on load
      if (select.value) {
        select.classList.add('text-slate-900');
      }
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

    // Show success/error messages with toast
    document.addEventListener('DOMContentLoaded', function() {
      <?php if (isset($_SESSION['success_message'])): ?>
        showToast("<?= addslashes($_SESSION['success_message']) ?>", "success");
      <?php endif; ?>
      
      <?php if (isset($_SESSION['error_message'])): ?>
        showToast("<?= addslashes($_SESSION['error_message']) ?>", "error");
      <?php endif; ?>
    });

    // Toast notification function
    function showToast(message, type = 'success') {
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
        icon: type,
        title: message
      });
    }

    // Auto-save indicator (optional)
    document.querySelectorAll('input, textarea, select').forEach(input => {
      input.addEventListener('input', function() {
        const form = this.closest('form');
        if (form) {
          const submitBtn = form.querySelector('button[type="submit"]');
          if (submitBtn.innerHTML.includes('Save Changes')) {
            submitBtn.innerHTML = '<i class="fas fa-save mr-2"></i> Save Changes';
          }
        }
      });
    });
  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
