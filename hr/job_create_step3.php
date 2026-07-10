<?php
session_start();
require '../db_connect.php';
require '../includes/hirelock_schema_helpers.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

if (!isset($_GET['job_id'])) {
    header("Location: job_create_step1.php");
    exit;
}

$job_id = (int) $_GET['job_id'];
$company_id = $_SESSION['company_id'] ?? null;

// Verify job belongs to company
$stmt = $conn->prepare("SELECT * FROM job_postings WHERE id = ? AND company_id = ?");
$stmt->bind_param("ii", $job_id, $company_id);
$stmt->execute();
$job = $stmt->get_result()->fetch_assoc();

if (!$job) {
    header("Location: job_create_step1.php");
    exit;
}

// Get skill categories from helper catalog
$skill_categories = hirelock_skill_categories();

// Get existing skills for this job
$existing_skills = hirelock_parse_skills($job['skills'] ?? '');

// Check for session data (for editing flow)
$session_step3 = $_SESSION['step3_data'] ?? null;
$state = $session_step3['state'] ?? $job['state'] ?? '';
$city = $session_step3['city'] ?? $job['city'] ?? '';
$salary_min = $session_step3['salary_min'] ?? $job['salary_min'] ?? '';
$salary_max = $session_step3['salary_max'] ?? $job['salary_max'] ?? '';
$company_email = $session_step3['company_email'] ?? $job['company_email'] ?? '';
$job_category = $session_step3['job_category'] ?? $job['job_category'] ?? 'IT & Software';

// Get company name and email
$company_info = $conn->query("SELECT company_name, company_email FROM companies WHERE id = $company_id")->fetch_assoc();
$company_name = $company_info['company_name'] ?? "Your Company";
$default_company_email = $company_info['company_email'] ?? '';

// Check for form errors
$form_errors = $_SESSION['form_errors'] ?? '';
unset($_SESSION['form_errors']);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $state = $_POST['state'];
    $city = $_POST['city'];
    $salary_min = $_POST['salary_min'];
    $salary_max = $_POST['salary_max'];
    $company_email = $_POST['company_email'];
    $job_category = $_POST['job_category'];
    $skills = $_POST['skills'] ?? '';
    
    // Validation
    $errors = [];
    
    if (empty($state)) $errors[] = "State is required";
    if (empty($city)) $errors[] = "City is required";
    if (empty($salary_min) || empty($salary_max)) $errors[] = "Both minimum and maximum salary are required";
    if (!empty($salary_min) && !empty($salary_max) && $salary_min > $salary_max) {
        $errors[] = "Minimum salary cannot be greater than maximum salary";
    }
    if (empty($company_email)) $errors[] = "Company email is required";
    if (!empty($company_email) && !filter_var($company_email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email address format";
    }
    if (empty($job_category)) $errors[] = "Job category is required";
    
    // Parse skills
    $skill_array = !empty($skills) ? explode(',', $skills) : [];
    if (count($skill_array) < 3) {
        $errors[] = "At least 3 skills are required";
    }
    
    if (empty($errors)) {
        // Store in session for editing flow
        $_SESSION['step3_data'] = [
            'state' => $state,
            'city' => $city,
            'salary_min' => $salary_min,
            'salary_max' => $salary_max,
            'company_email' => $company_email,
            'job_category' => $job_category,
            'skills' => $skills
        ];
        
        // Calculate salary range
        $salary_range = "RM " . number_format($salary_min, 0) . " - RM " . number_format($salary_max, 0) . " per month";
        
        $stmt = $conn->prepare("UPDATE job_postings 
                                SET state = ?, city = ?, salary_min = ?, salary_max = ?, salary_range = ?, 
                                    company_email = ?, job_category = ?, last_updated = NOW()
                                WHERE id = ? AND company_id = ?");
        $stmt->bind_param(
            "ssddsssii",
            $state,
            $city,
            $salary_min,
            $salary_max,
            $salary_range,
            $company_email,
            $job_category,
            $job_id,
            $company_id
        );
        
        if ($stmt->execute()) {
            $skills_string = hirelock_skills_string($skill_array);
            $skills_update = $conn->prepare("UPDATE job_postings SET skills = ? WHERE id = ? AND company_id = ?");
            $skills_update->bind_param("sii", $skills_string, $job_id, $company_id);
            $skills_update->execute();
            $skills_update->close();
            
            header("Location: job_create_step4.php?job_id=" . $job_id);
            exit;
        } else {
            $errors[] = "Failed to save job details. Please try again.";
        }
    }
    
    if (!empty($errors)) {
        $_SESSION['form_errors'] = implode('<br>', $errors);
        $_SESSION['step3_data'] = [
            'state' => $state,
            'city' => $city,
            'salary_min' => $salary_min,
            'salary_max' => $salary_max,
            'company_email' => $company_email,
            'job_category' => $job_category,
            'skills' => $skills
        ];
        header("Location: job_create_step3.php?job_id=" . $job_id);
        exit;
    }
}

$currentStep = 3;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Skills & Location - Step 3 | HIRELOCK</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/landing.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    
    <style>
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
            transition: all 0.2s ease;
        }
        .skill-tag:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.2);
        }
        .skill-tag-remove {
            cursor: pointer;
            opacity: 0.8;
        }
        .skill-tag-remove:hover {
            opacity: 1;
        }
        .step-indicator {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        .step-indicator.active {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            transform: scale(1.1);
        }
        .step-indicator.completed {
            background: linear-gradient(135deg, #3b82f6, #6366f1);
            color: white;
        }
        .step-indicator.inactive {
            background: #f1f5f9;
            color: #64748b;
        }
        .step-line {
            flex: 1;
            height: 2px;
            background: #e2e8f0;
            margin: 0 10px;
        }
        .step-line.active {
            background: linear-gradient(135deg, #3b82f6, #6366f1);
        }
        .error-message {
            background: linear-gradient(135deg, #fee, #fff5f5);
            border-left: 4px solid #ef4444;
            padding: 12px 16px;
            margin-bottom: 20px;
            border-radius: 8px;
            color: #b91c1c;
        }
        .required-field::after {
            content: " *";
            color: #ef4444;
        }
        .input-error {
            border-color: #ef4444 !important;
            background-color: #fef2f2 !important;
        }
        .input-success {
            border-color: #10b981 !important;
            background-color: #f0fdf4 !important;
        }
        .skill-count {
            font-size: 12px;
            color: #64748b;
            margin-top: 4px;
        }
        .skill-count.warning {
            color: #f59e0b;
        }
        .skill-count.error {
            color: #ef4444;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-in {
            animation: fadeIn 0.3s ease-out;
        }
        .loading-spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid #f3f3f3;
            border-top: 3px solid #3b82f6;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Enhanced Select Styling */
        .custom-select {
            position: relative;
            width: 100%;
        }
        
        .custom-select select {
            width: 100%;
            padding: 12px 16px;
            padding-right: 48px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            background-color: white;
            font-size: 14px;
            color: #1e293b;
            cursor: pointer;
            appearance: none;
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }
        
        .custom-select select:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
            background-color: #f8fafc;
        }
        
        .custom-select select:hover {
            border-color: #cbd5e1;
            background-color: #f8fafc;
        }
        
        .custom-select select.input-error {
            border-color: #ef4444 !important;
            background-color: #fef2f2 !important;
        }
        
        .custom-select::after {
            content: '';
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            width: 20px;
            height: 20px;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%236b7280' stroke-width='2'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: center;
            pointer-events: none;
            transition: transform 0.3s ease;
        }
        
        .custom-select:focus-within::after {
            transform: translateY(-50%) rotate(180deg);
        }
        
        /* State dropdown options styling */
        .custom-select option {
            padding: 12px 16px;
            font-size: 14px;
            color: #1e293b;
            background-color: white;
            border-bottom: 1px solid #f1f5f9;
        }
        
        .custom-select option:checked {
            background: linear-gradient(135deg, #3b82f6, #6366f1);
            color: white;
            font-weight: 600;
        }
        
        .custom-select option:hover {
            background-color: #f1f5f9;
        }
        
        .custom-select option:first-child {
            color: #64748b;
            font-style: italic;
        }
        
        /* Enhanced focus state */
        .custom-select select:focus + .select-highlight {
            position: absolute;
            top: -2px;
            left: -2px;
            right: -2px;
            bottom: -2px;
            border: 2px solid #3b82f6;
            border-radius: 14px;
            pointer-events: none;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% { opacity: 0.5; }
            50% { opacity: 0.8; }
        }
        
        /* State flags/indicators (optional) */
        .state-option {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .state-flag {
            width: 20px;
            height: 20px;
            border-radius: 4px;
            background: linear-gradient(135deg, #3b82f6, #6366f1);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 10px;
            font-weight: bold;
        }
        
        /* Searchable select enhancements */
        .select-search-container {
            position: relative;
        }
        
        .select-search-input {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            padding: 12px 16px;
            border: 2px solid #3b82f6;
            border-radius: 12px 12px 0 0;
            background: white;
            z-index: 20;
            display: none;
        }
        
        .select-search-input:focus {
            outline: none;
        }
        
        /* Group styling for options */
        optgroup {
            font-weight: 600;
            color: #3b82f6;
            background-color: #f8fafc;
            padding: 8px 0;
        }
        
        optgroup option {
            padding-left: 24px;
            font-weight: normal;
            color: #1e293b;
        }
        
        /* Scrollbar styling for select dropdown */
        select::-webkit-scrollbar {
            width: 8px;
        }
        
        select::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 4px;
        }
        
        select::-webkit-scrollbar-thumb {
            background: linear-gradient(135deg, #3b82f6, #6366f1);
            border-radius: 4px;
        }
        
        select::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(135deg, #2563eb, #4f46e5);
        }
        
        /* Floating label for better UX */
        .floating-label {
            position: relative;
            margin-bottom: 24px;
        }
        
        .floating-label select {
            padding-top: 20px;
            padding-bottom: 12px;
        }
        
        .floating-label label {
            position: absolute;
            top: 12px;
            left: 16px;
            font-size: 12px;
            color: #64748b;
            pointer-events: none;
            transition: all 0.3s ease;
            background: white;
            padding: 0 4px;
        }
        
        .floating-label select:focus + label,
        .floating-label select:not(:placeholder-shown) + label {
            top: -8px;
            font-size: 11px;
            color: #3b82f6;
            font-weight: 600;
        }
        
        /* Premium select variant */
        .premium-select {
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
            background: white;
            position: relative;
        }
        
        .premium-select::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(135deg, #3b82f6, #6366f1, #8b5cf6);
            z-index: 1;
        }
        
        .premium-select select {
            border: none;
            padding: 16px;
            padding: 28px 16px 14px; /* TOP | LEFT-RIGHT | BOTTOM */
        }
        
        .premium-select label {
            position: absolute;
            top: 8px;
            left: 16px;
            font-size: 12px;
            color: #64748b;
            background: white;
            padding: 0 6px;
            pointer-events: none;
            z-index: 5;
        }

    </style>
</head>
<body class="antialiased text-slate-900 overflow-x-hidden">

    <!-- Sidebar -->
    <div class="sidebar">
        <!-- Logo -->
        <div class="p-6 border-b border-slate-200/60">
            <a href="hr_dashboard.php" class="header-logo">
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
                    <span class="text-white font-bold"><?= strtoupper(substr($_SESSION['name'] ?? 'H', 0, 1)) ?></span>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="font-medium text-slate-900 truncate"><?= htmlspecialchars($_SESSION['name']) ?></p>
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
                <a href="hr_dashboard.php" class="header-logo">
                    <span class="logo-text">HIRE<span>LOCK</span></span>
                </a>
                <div class="w-10"></div>
            </div>
        </div>

        <!-- Create Job Content -->
        <div id="dashboardContent" class="p-6 lg:p-8">
            <!-- Header -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-8">
                <div>
                    <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mb-2">
                        <?= htmlspecialchars($job['job_title']) ?>
                    </h1>
                    <p class="text-slate-600">Define candidate requirements and location details</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="job_postings.php" 
                       class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Jobs
                    </a>
                </div>
            </div>

            <!-- Stepper Component -->
            <?php include('partials/job_stepper.php'); ?>

            <!-- Error Messages -->
            <?php if (!empty($form_errors)): ?>
            <div class="error-message mb-6 animate-fade-in">
                <div class="flex items-start gap-3">
                    <i class="fas fa-exclamation-circle mt-1"></i>
                    <div>
                        <p class="font-bold mb-1">Please fix the following errors:</p>
                        <p><?= $form_errors ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Step 3 Form -->
            <form action="job_create_step3.php?job_id=<?= $job_id ?>" method="POST" id="step3Form" class="space-y-8">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- Left Column -->
                    <div class="space-y-8">
                        <!-- Location Card -->
                        <div class="glass-card p-6">
                            <div class="flex items-center gap-3 mb-6">
                                <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-50 to-green-100 flex items-center justify-center">
                                    <i class="fas fa-map-marker-alt text-green-600"></i>
                                </div>
                                <div>
                                    <h3 class="text-lg font-bold text-slate-900">Location Details</h3>
                                    <p class="text-sm text-slate-500">Where is this role based?</p>
                                </div>
                            </div>
                            
                            <div class="space-y-6">
                                <!-- Enhanced State Select -->
                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2 required-field">
                                        State
                                    </label>
                                    <div class="custom-select">
                                        <select name="state" 
                                                novalidate
                                                class="w-full <?= !empty($state) ? 'selected' : '' ?>"
                                                id="stateSelect">
                                            <option value="">Select your state</option>
                                            <optgroup label="West Malaysia">
                                                <option value="Johor" <?= $state == 'Johor' ? 'selected' : '' ?>>Johor</option>
                                                <option value="Kedah" <?= $state == 'Kedah' ? 'selected' : '' ?>>Kedah</option>
                                                <option value="Kelantan" <?= $state == 'Kelantan' ? 'selected' : '' ?>>Kelantan</option>
                                                <option value="Melaka" <?= $state == 'Melaka' ? 'selected' : '' ?>>Melaka</option>
                                                <option value="Negeri Sembilan" <?= $state == 'Negeri Sembilan' ? 'selected' : '' ?>>Negeri Sembilan</option>
                                                <option value="Pahang" <?= $state == 'Pahang' ? 'selected' : '' ?>>Pahang</option>
                                                <option value="Penang" <?= $state == 'Penang' ? 'selected' : '' ?>>Penang</option>
                                                <option value="Perak" <?= $state == 'Perak' ? 'selected' : '' ?>>Perak</option>
                                                <option value="Perlis" <?= $state == 'Perlis' ? 'selected' : '' ?>>Perlis</option>
                                                <option value="Selangor" <?= $state == 'Selangor' ? 'selected' : '' ?>>Selangor</option>
                                                <option value="Terengganu" <?= $state == 'Terengganu' ? 'selected' : '' ?>>Terengganu</option>
                                            </optgroup>
                                            <optgroup label="East Malaysia">
                                                <option value="Sabah" <?= $state == 'Sabah' ? 'selected' : '' ?>>Sabah</option>
                                                <option value="Sarawak" <?= $state == 'Sarawak' ? 'selected' : '' ?>>Sarawak</option>
                                            </optgroup>
                                            <optgroup label="Federal Territories">
                                                <option value="Kuala Lumpur" <?= $state == 'Kuala Lumpur' ? 'selected' : '' ?>>Kuala Lumpur</option>
                                                <option value="Labuan" <?= $state == 'Labuan' ? 'selected' : '' ?>>Labuan</option>
                                                <option value="Putrajaya" <?= $state == 'Putrajaya' ? 'selected' : '' ?>>Putrajaya</option>
                                            </optgroup>
                                        </select>
                                        <div class="select-highlight hidden"></div>
                                    </div>
                                    <div class="flex items-center gap-2 mt-2 text-sm text-slate-500">
                                        <i class="fas fa-info-circle text-blue-500"></i>
                                        <span>Select the state where this job is located</span>
                                    </div>
                                </div>

                                <!-- City Input -->
                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2 required-field">
                                        City
                                    </label>

                                    <div class="custom-select relative">
                                        <select name="city" id="citySelect" novalidate disabled>
                                            <option value="">Select city</option>
                                        </select>

                                        <!-- Search City Button -->
                                        <button type="button"
                                                id="citySearchBtn"
                                                class="absolute right-10 top-1/2 -translate-y-1/2 text-slate-400 hover:text-blue-500"
                                                title="Search or add city">
                                            <i class="fas fa-search"></i>
                                        </button>
                                    </div>


                                    <div class="flex items-center gap-2 mt-2 text-sm text-slate-500">
                                        <i class="fas fa-lightbulb text-yellow-500"></i>
                                        <span>City options depend on selected state</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column -->
                    <div class="space-y-8">
                        <!-- Compensation Card -->
                        <div class="glass-card p-6">
                            <div class="flex items-center gap-3 mb-6">
                                <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-yellow-50 to-yellow-100 flex items-center justify-center">
                                    <i class="fas fa-money-bill-wave text-yellow-600"></i>
                                </div>
                                <div>
                                    <h3 class="text-lg font-bold text-slate-900">Compensation</h3>
                                    <p class="text-sm text-slate-500">Salary & contact information</p>
                                </div>
                            </div>
                            
                            <div class="space-y-6">
                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2 required-field">
                                        Salary Range (RM)
                                    </label>
                                    <div class="grid grid-cols-2 gap-4">
                                        <div class="relative">
                                            <input type="number" 
                                                   name="salary_min" 
                                                   novalidate
                                                   min="0"
                                                   step="500"
                                                   value="<?= htmlspecialchars($salary_min) ?>"
                                                   placeholder="Min"
                                                   class="w-full px-4 py-3 pl-12 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white">
                                            <div class="absolute left-4 top-1/2 -translate-y-[87%] text-slate-400">
                                                <i class="fas fa-arrow-down"></i>
                                            </div>
                                            <p class="text-xs text-slate-500 mt-1">Minimum</p>
                                        </div>
                                        <div class="relative">
                                            <input type="number" 
                                                   name="salary_max" 
                                                   novalidate
                                                   min="0"
                                                   step="500"
                                                   value="<?= htmlspecialchars($salary_max) ?>"
                                                   placeholder="Max"
                                                   class="w-full px-4 py-3 pl-12 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white">
                                            <div class="absolute left-4 top-1/2 -translate-y-[87%] text-slate-400">
                                                <i class="fas fa-arrow-up"></i>
                                            </div>
                                            <p class="text-xs text-slate-500 mt-1">Maximum</p>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 mt-2 text-sm text-slate-500">
                                        <i class="fas fa-chart-line text-green-500"></i>
                                        <span>Transparent salaries attract 30% more applications</span>
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2 required-field">
                                        Application Email
                                    </label>
                                    <div class="relative">
                                        <input type="email" 
                                               name="company_email" 
                                               novalidate
                                               value="<?= htmlspecialchars(!empty($company_email) ? $company_email : $default_company_email) ?>"
                                               placeholder="careers@company.com"
                                               class="w-full px-4 py-3 pl-12 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white">
                                        <div class="absolute left-4 top-1/2 -translate-y-[55%] text-slate-400">
                                            <i class="fas fa-envelope"></i>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 mt-2 text-sm text-slate-500">
                                        <i class="fas fa-shield-alt text-blue-500"></i>
                                        <span>You’ll be notified of new applications via email</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Skills Card - Full Width -->
                <div class="glass-card p-6">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-purple-50 to-purple-100 flex items-center justify-center">
                            <i class="fas fa-code text-purple-600"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-slate-900">Required Skills</h3>
                            <p class="text-sm text-slate-500">What skills are you looking for?</p>
                        </div>
                    </div>
                    
                    <div class="space-y-6">
                        <!-- Enhanced Job Category Select -->

                        <div>
                            <label class="block text-sm font-medium text-slate-900 mb-2 required-field">
                                Job Category
                            </label>

                            <div class="custom-select">
                                <select name="job_category" id="jobCategory" novalidate>
                                    <option value="">Select a job category</option>
                                    <?php foreach ($skill_categories as $category): ?>
                                        <option value="<?= htmlspecialchars($category['category_name']) ?>"
                                            <?= $job_category === $category['category_name'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($category['category_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        
                        <!-- Skills Container -->
                        <div id="skillsContainer" class="min-h-[100px] p-4 rounded-xl border-2 border-dashed border-slate-200 bg-slate-50">
                            <div id="skillTags" class="flex flex-wrap gap-2 mb-4">
                                <!-- Skill tags will appear here -->
                            </div>
                            
                            <!-- Predefined Skills -->
                            <div class="flex gap-2 mb-4">
                                <div class="custom-select flex-1">
                                    <select id="skillSelect" 
                                            class="w-full">
                                        <option value="">Select a skill from list</option>
                                        <!-- Skills will be loaded dynamically -->
                                    </select>
                                </div>
                                <button type="button" 
                                        onclick="addSelectedSkill()"
                                        class="px-4 py-2 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-lg font-medium hover:shadow-lg transition-all duration-300 flex items-center justify-center min-w-[100px]"
                                        id="addSkillBtn">
                                    <i class="fas fa-plus mr-2"></i> Add
                                </button>
                            </div>
                            
                            <!-- Custom Skill -->
                            <div class="flex gap-2">
                                <div class="relative flex-1">
                                    <input type="text" 
                                           id="customSkillInput" 
                                           placeholder="Or type a custom skill and press Enter"
                                           class="w-full px-4 py-2 pl-10 rounded-lg border border-slate-300 focus:border-purple-500 focus:ring-2 focus:ring-purple-200 outline-none">
                                    <div class="absolute left-3 top-1/2 transform -translate-y-1/2 text-slate-400">
                                        <i class="fas fa-edit"></i>
                                    </div>
                                </div>
                                <button type="button" 
                                        onclick="addCustomSkill()"
                                        class="px-4 py-2 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-lg font-medium hover:shadow-lg transition-all duration-300 flex items-center justify-center min-w-[120px]">
                                    <i class="fas fa-plus-circle mr-2"></i> Add Custom
                                </button>
                            </div>
                            
                            <!-- Skill Count -->
                            <div id="skillCount" class="skill-count mt-3">
                                <i class="fas fa-tags mr-2"></i>
                                Skills added: <span id="skillCountValue">0</span>
                            </div>
                        </div>
                        
                        <input type="hidden" name="skills" id="skillsHidden" value="<?= htmlspecialchars(implode(',', $existing_skills)) ?>">
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="glass-card p-6 bg-gradient-to-r from-slate-50 to-blue-50/50 border border-blue-100">
                    <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center">
                                <i class="fas fa-lightbulb text-blue-600 text-xl"></i>
                            </div>
                            <div>
                                <p class="font-medium text-slate-900">Almost There!</p>
                                <p class="text-sm text-slate-500">Next step: Review and publish</p>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-4">
                            <a href="job_create_step2.php?job_id=<?= $job_id ?>" 
                               class="px-6 py-3 border-2 border-slate-300 text-slate-700 rounded-xl font-medium hover:bg-slate-50 hover:border-slate-400 hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
                                <i class="fas fa-arrow-left mr-2"></i> Back
                            </a>
                            <button type="submit" 
                                    class="px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center group">
                                <i class="fas fa-arrow-right mr-2 group-hover:translate-x-1 transition-transform"></i> Continue to Step 4
                            </button>
                        </div>
                    </div>
                    
                    <div class="mt-6 p-4 bg-white rounded-xl border border-slate-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-info-circle text-blue-500 mt-1"></i>
                            <div class="text-sm text-slate-600">
                                <p class="font-medium text-slate-900 mb-1">Tips for Skills & Location:</p>
                                <ul class="list-disc list-inside space-y-1">
                                    <li>Add both technical and soft skills</li>
                                    <li>Be specific with locations to attract local candidates</li>
                                    <li>Salary ranges increase application rates by 30%</li>
                                    <li>Use an appropriate email for applications</li>
                                    <li>Skills help our AI match better candidates</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        const cityMap = {
            "Johor": ["Johor Bahru", "Skudai", "Kulai", "Pasir Gudang", "Batu Pahat", "Muar", "Kluang", "Pontian"],
            "Selangor": ["Petaling Jaya", "Shah Alam", "Subang Jaya", "Cyberjaya", "Kajang", "Puchong", "Ampang"],
            "Penang": ["George Town", "Bayan Lepas", "Butterworth", "Bukit Mertajam"],
            "Kuala Lumpur": ["KL City Centre", "Bangsar", "Cheras", "Setapak", "Kepong"],
            "Melaka": ["Melaka City", "Ayer Keroh", "Alor Gajah"],
            "Perak": ["Ipoh", "Taiping", "Teluk Intan", "Sitiawan"],
            "Negeri Sembilan": ["Seremban", "Nilai", "Port Dickson"],
            "Sabah": ["Kota Kinabalu", "Sandakan", "Tawau"],
            "Sarawak": ["Kuching", "Miri", "Sibu", "Bintulu"]
        };

        const stateSelect = document.getElementById('stateSelect');
        const citySelect  = document.getElementById('citySelect');

        document.getElementById('citySearchBtn').addEventListener('click', function () {
        const state = stateSelect.value;

        if (!state) {
            Swal.fire({
                icon: 'warning',
                title: 'Select State First',
                text: 'Please select a state before choosing a city.'
            });
            return;
        }

        Swal.fire({
            title: 'Search or Add City',
            input: 'text',
            inputPlaceholder: 'Type city name...',
            showCancelButton: true,
            confirmButtonText: 'Select / Add',
            preConfirm: (inputCity) => {
                if (!inputCity) {
                    Swal.showValidationMessage('City name cannot be empty');
                    return false;
                }

                inputCity = inputCity.trim();

                // Check if city exists in dropdown
                const options = [...citySelect.options];
                const existingOption = options.find(
                    opt => opt.value.toLowerCase() === inputCity.toLowerCase()
                );

                if (existingOption) {
                    citySelect.value = existingOption.value;
                } else {
                    // Add new city dynamically
                    const newOption = document.createElement('option');
                    newOption.value = inputCity;
                    newOption.textContent = inputCity;
                    newOption.selected = true;
                    citySelect.appendChild(newOption);
                }

                citySelect.disabled = false;
                citySelect.classList.remove('input-error');
            }
        });
    });


        stateSelect.addEventListener('change', function () {
            const state = this.value;

            citySelect.innerHTML = '<option value="">Select city</option>';
            citySelect.disabled = true;

            if (cityMap[state]) {
                cityMap[state].forEach(city => {
                    const opt = document.createElement('option');
                    opt.value = city;
                    opt.textContent = city;
                    citySelect.appendChild(opt);
                });

                citySelect.disabled = false;
            }
        });


        // Mobile Menu Toggle
        document.getElementById('menuToggle')?.addEventListener('click', function() {
            document.querySelector('.sidebar').classList.toggle('active');
        });

        // Skills Management
        let skills = <?= json_encode($existing_skills) ?>;
        
        // Function to load skills via AJAX
        function loadSkillsByCategory(category) {
            const skillSelect = document.getElementById('skillSelect');
            const addSkillBtn = document.getElementById('addSkillBtn');
            
            // Clear existing options except the first one
            while (skillSelect.options.length > 1) {
                skillSelect.remove(1);
            }
            
            // Show loading state
            const loadingOption = document.createElement('option');
            loadingOption.value = '';
            loadingOption.textContent = 'Loading skills...';
            loadingOption.disabled = true;
            skillSelect.appendChild(loadingOption);
            skillSelect.disabled = true;
            addSkillBtn.disabled = true;
            addSkillBtn.innerHTML = '<div class="loading-spinner"></div>';
            
            if (category) {
                // Make AJAX request to get skills for the category
                fetch('get_skills_by_category.php?category=' + encodeURIComponent(category) + '&job_id=<?= $job_id ?>')
                    .then(response => response.json())
                    .then(data => {
                        // Clear loading option
                        skillSelect.remove(skillSelect.options.length - 1);
                        
                        if (data.success && data.skills.length > 0) {
                            // Add skills to dropdown
                            data.skills.forEach(skill => {
                                const option = document.createElement('option');
                                option.value = skill;
                                option.textContent = skill;
                                skillSelect.appendChild(option);
                            });
                            
                            skillSelect.disabled = false;
                            addSkillBtn.disabled = false;
                            addSkillBtn.innerHTML = '<i class="fas fa-plus mr-2"></i> Add';
                        } else {
                            const option = document.createElement('option');
                            option.value = '';
                            option.textContent = 'No predefined skills found for this category';
                            option.disabled = true;
                            skillSelect.appendChild(option);
                            skillSelect.disabled = true;
                            addSkillBtn.disabled = true;
                            addSkillBtn.innerHTML = '<i class="fas fa-plus mr-2"></i> Add';
                        }
                    })
                    .catch(error => {
                        console.error('Error loading skills:', error);
                        skillSelect.remove(skillSelect.options.length - 1);
                        
                        const option = document.createElement('option');
                        option.value = '';
                        option.textContent = 'Error loading skills';
                        option.disabled = true;
                        skillSelect.appendChild(option);
                        skillSelect.disabled = true;
                        addSkillBtn.disabled = true;
                        addSkillBtn.innerHTML = '<i class="fas fa-plus mr-2"></i> Add';
                    });
            } else {
                skillSelect.remove(skillSelect.options.length - 1);
                skillSelect.disabled = true;
                addSkillBtn.disabled = true;
                addSkillBtn.innerHTML = '<i class="fas fa-plus mr-2"></i> Add';
            }
        }
        
        function addSelectedSkill() {
            const skillSelect = document.getElementById('skillSelect');
            const skill = skillSelect.value.trim();
            
            if (skill && !skills.includes(skill)) {
                skills.push(skill);
                updateSkillTags();
                skillSelect.value = '';
                
                // Show success animation
                const btn = document.getElementById('addSkillBtn');
                btn.innerHTML = '<i class="fas fa-check mr-2"></i> Added!';
                btn.classList.remove('from-purple-600', 'to-pink-600');
                btn.classList.add('from-green-500', 'to-emerald-500');
                
                setTimeout(() => {
                    btn.innerHTML = '<i class="fas fa-plus mr-2"></i> Add';
                    btn.classList.remove('from-green-500', 'to-emerald-500');
                    btn.classList.add('from-purple-600', 'to-pink-600');
                }, 1000);
            }
        }
        
        function addCustomSkill() {
            const input = document.getElementById('customSkillInput');
            const skill = input.value.trim();
            
            if (skill && !skills.includes(skill)) {
                skills.push(skill);
                updateSkillTags();
                input.value = '';
                input.focus();
                
                // Show success animation
                Swal.fire({
                    toast: true,
                    icon: 'success',
                    title: 'Skill added',
                    html: `<span style="opacity:.85">"${skill}" added to the list</span>`,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 1800,
                    timerProgressBar: true,
                    background: '#ecfdf5',        // soft green
                    color: '#064e3b',
                    iconColor: '#16a34a',
                    customClass: {
                        popup: 'rounded-xl shadow-lg'
                    }
                });

            } else if (skills.includes(skill)) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Skill Already Added',
                    text: 'This skill is already in the list.',
                    timer: 2000,
                    showConfirmButton: false,
                    position: 'top-end'
                });
                input.value = '';
                input.focus();
            }
        }
        
        function removeSkill(skill) {
            skills = skills.filter(s => s !== skill);
            updateSkillTags();
            
            // Show removal feedback
            Swal.fire({
                toast: true,
                icon: 'info',
                title: 'Skill removed',
                html: `<span style="opacity:.85">"${skill}" was removed</span>`,
                position: 'top-end',
                showConfirmButton: false,
                timer: 1800,
                timerProgressBar: true,
                background: '#f0f9ff',        // soft blue
                color: '#0f172a',
                iconColor: '#0284c7',         // info blue
                customClass: {
                    popup: 'rounded-xl shadow-lg'
                }
            });

        }
        
        function updateSkillTags() {
            const container = document.getElementById('skillTags');
            const hiddenInput = document.getElementById('skillsHidden');
            const skillCountElement = document.getElementById('skillCountValue');
            const skillCountContainer = document.getElementById('skillCount');

            // Safety checks (important)
            if (!container || !hiddenInput || !skillCountElement || !skillCountContainer) {
                console.error('updateSkillTags: Required DOM elements missing');
                return;
            }

            // Clear tags
            container.innerHTML = '';

            // Render skill tags
            skills.forEach(skill => {
                if (!skill || !skill.trim()) return;

                const tag = document.createElement('div');
                tag.className = 'skill-tag animate-fade-in';
                tag.innerHTML = `
                    <i class="fas fa-tag"></i>
                    ${skill}
                    <span class="skill-tag-remove ml-2" onclick="removeSkill('${skill.replace(/'/g, "\\'")}')">
                        <i class="fas fa-times"></i>
                    </span>
                `;
                container.appendChild(tag);
            });

            // Update hidden input
            hiddenInput.value = skills.join(',');

            // Update count number ONLY
            const count = skills.length;
            skillCountElement.textContent = count;

            // Reset state
            skillCountContainer.classList.remove('error', 'warning');
            skillCountContainer.querySelectorAll('.status-text')?.forEach(e => e.remove());

            // Status message (without destroying span)
            const status = document.createElement('span');
            status.className = 'status-text ml-1';

            if (count < 3) {
                skillCountContainer.classList.add('error');
                status.textContent = '(Minimum: 3)';
            } else if (count < 5) {
                skillCountContainer.classList.add('warning');
                status.textContent = '(Good, add more!)';
            } else {
                status.textContent = '(Excellent!)';
            }

            skillCountContainer.appendChild(status);
        }

        
        // Enter key adds custom skill
        document.getElementById('customSkillInput').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                addCustomSkill();
            }
        });
        
        // Category change handler
        document.getElementById('jobCategory').addEventListener('change', function() {
            const category = this.value;
            loadSkillsByCategory(category);
            this.classList.remove('input-error');
            
            // Update UI feedback
            if (category) {
                const selectContainer = this.closest('.custom-select');
                selectContainer.style.borderColor = '#10b981';
                selectContainer.style.boxShadow = '0 0 0 3px rgba(16, 185, 129, 0.1)';
                
                setTimeout(() => {
                    selectContainer.style.borderColor = '';
                    selectContainer.style.boxShadow = '';
                }, 1000);
            }
        });
        
        // Enhanced state select interactions
        const stateSelectContainer = stateSelect.closest('.custom-select');
        
        stateSelect.addEventListener('focus', function() {
            stateSelectContainer.style.transform = 'translateY(-2px)';
            stateSelectContainer.style.boxShadow = '0 10px 25px rgba(0, 0, 0, 0.1)';
        });
        
        stateSelect.addEventListener('blur', function() {
            stateSelectContainer.style.transform = '';
            stateSelectContainer.style.boxShadow = '';
        });
        
        stateSelect.addEventListener('change', function() {
            if (this.value) {
                this.classList.add('selected');
                this.classList.remove('input-error');
                
                // Visual feedback
                stateSelectContainer.style.borderColor = '#10b981';
                stateSelectContainer.style.boxShadow = '0 0 0 3px rgba(16, 185, 129, 0.1)';
                
                setTimeout(() => {
                    stateSelectContainer.style.borderColor = '';
                    stateSelectContainer.style.boxShadow = '';
                }, 1000);
            }
        });
        
        // Form Submission
        document.getElementById('step3Form').addEventListener('submit', function(e) {
            // Update hidden skills field
            document.getElementById('skillsHidden').value = skills.join(',');
            
            // Validation
            let isValid = true;
            const errors = [];
            
            // Validate required fields
            const city = document.querySelector('select[name="city"]').value;
            const state = document.querySelector('select[name="state"]').value;
            const salaryMin = document.querySelector('input[name="salary_min"]').value;
            const salaryMax = document.querySelector('input[name="salary_max"]').value;
            const email = document.querySelector('input[name="company_email"]').value;
            const jobCategory = document.querySelector('select[name="job_category"]').value;
            
            if (!city.trim()) {
                errors.push("City is required");
                document.querySelector('select[name="city"]').classList.add('input-error');
            }
            
            if (!state) {
                errors.push("State is required");
                document.querySelector('select[name="state"]').classList.add('input-error');
            }
            
            if (!salaryMin || !salaryMax) {
                errors.push("Both minimum and maximum salary are required");
                if (!salaryMin) document.querySelector('input[name="salary_min"]').classList.add('input-error');
                if (!salaryMax) document.querySelector('input[name="salary_max"]').classList.add('input-error');
            } else if (parseFloat(salaryMin) > parseFloat(salaryMax)) {
                errors.push("Minimum salary cannot be greater than maximum salary");
                document.querySelector('input[name="salary_min"]').classList.add('input-error');
                document.querySelector('input[name="salary_max"]').classList.add('input-error');
            }
            
            if (!email || !validateEmail(email)) {
                errors.push("Valid email is required");
                document.querySelector('input[name="company_email"]').classList.add('input-error');
            }
            
            if (!jobCategory) {
                errors.push("Job category is required");
                document.querySelector('select[name="job_category"]').classList.add('input-error');
            }
            
            if (skills.length < 3) {
                errors.push("At least 3 skills are required");
            }
            
            if (errors.length > 0) {
                e.preventDefault();
                
                // Remove any existing error message (always)
                document.querySelectorAll('.error-message').forEach(err => err.remove());
                
                // Show error message
                let errorHtml = '<div class="error-message animate-fade-in">';
                errorHtml += '<div class="flex items-start gap-3">';
                errorHtml += '<i class="fas fa-exclamation-circle mt-1"></i>';
                errorHtml += '<div>';
                errorHtml += '<p class="font-bold mb-1">Please fix the following errors:</p>';
                errorHtml += '<ul class="list-disc list-inside ml-2">';
                errors.forEach(error => {
                    errorHtml += `<li>${error}</li>`;
                });
                errorHtml += '</ul>';
                errorHtml += '</div>';
                errorHtml += '</div>';
                errorHtml += '</div>';
                
                // Insert error at the top of form
                const formElement = document.getElementById('step3Form');
                formElement.insertAdjacentHTML('afterbegin', errorHtml);
                
                // Scroll to top
                window.scrollTo({ top: 0, behavior: 'smooth' });
            } else {
                // Show loading state
                const submitBtn = document.querySelector('button[type="submit"]');
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Saving...';
                submitBtn.disabled = true;
                
                // Disable back button too
                document.querySelector('a[href="job_create_step2.php"]').style.pointerEvents = 'none';
            }
        });
        
        function validateEmail(email) {
            const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return re.test(email);
        }
        
        // Remove error class on input
        document.querySelectorAll('input, select').forEach(input => {
            input.addEventListener('input', function() {
                this.classList.remove('input-error');
            });
        });
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            const existingState = "<?= htmlspecialchars($state) ?>";
            const existingCity  = "<?= htmlspecialchars($city) ?>";

            if (existingState && cityMap[existingState]) {
                citySelect.innerHTML = '<option value="">Select city</option>';

                cityMap[existingState].forEach(city => {
                    const opt = document.createElement('option');
                    opt.value = city;
                    opt.textContent = city;
                    if (city === existingCity) opt.selected = true;
                    citySelect.appendChild(opt);
                });

                citySelect.disabled = false;
            }

            // Initialize skills display
            updateSkillTags();
            
            // Load skills for initial category
            const initialCategory = document.getElementById('jobCategory').value;
            if (initialCategory) {
                loadSkillsByCategory(initialCategory);
            }
            
            // Add visual feedback for selected state
            if (stateSelect.value) {
                stateSelect.classList.add('selected');
            }
            
            // Add hover effects for all custom selects
            document.querySelectorAll('.custom-select').forEach(select => {
                const selectElement = select.querySelector('select');
                select.addEventListener('mouseenter', () => {
                    select.style.transform = 'translateY(-2px)';
                    select.style.transition = 'transform 0.2s ease';
                });
                
                select.addEventListener('mouseleave', () => {
                    select.style.transform = '';
                });
            });
            
            // Add search functionality for state select (optional enhancement)
            const stateSearchBtn = document.createElement('button');
            stateSearchBtn.type = 'button';
            stateSearchBtn.className = 'absolute right-10 top-1/2 transform -translate-y-1/2 text-slate-400 hover:text-blue-500';
            stateSearchBtn.innerHTML = '<i class="fas fa-search"></i>';
            stateSearchBtn.title = 'Search states';
            stateSelectContainer.appendChild(stateSearchBtn);
            
            stateSearchBtn.addEventListener('click', function() {
                Swal.fire({
                    title: 'Search State',
                    input: 'text',
                    inputPlaceholder: 'Type to search states...',
                    showCancelButton: true,
                    inputAttributes: {
                        autocapitalize: 'off'
                    },
                    preConfirm: (searchTerm) => {
                        if (!searchTerm) return;
                        
                        const options = stateSelect.options;
                        for (let i = 0; i < options.length; i++) {
                            if (options[i].text.toLowerCase().includes(searchTerm.toLowerCase())) {
                                stateSelect.selectedIndex = i;
                                stateSelect.dispatchEvent(new Event('change'));
                                return;
                            }
                        }
                        Swal.showValidationMessage('No matching state found');
                    }
                });
            });
        });
    </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
