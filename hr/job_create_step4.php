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
$stmt = $conn->prepare("
    SELECT 
        jp.*,
        c.company_name,
        c.website
    FROM job_postings jp
    LEFT JOIN companies c ON jp.company_id = c.id
    WHERE jp.id = ? AND jp.company_id = ?
");
$stmt->bind_param("ii", $job_id, $company_id);
$stmt->execute();
$job = $stmt->get_result()->fetch_assoc();

if (!$job) {
    header("Location: job_create_step1.php");
    exit;
}

// Handle publish action
// if ($_SERVER['REQUEST_METHOD'] === 'POST') {
//     $platforms = $_POST['platforms'] ?? [];
    
//     // Update job status to published
//     $stmt = $conn->prepare("UPDATE job_postings SET status = 'active' WHERE id = ? AND company_id = ?");
//     $stmt->bind_param("ii", $job_id, $company_id);
    
//     if ($stmt->execute()) {
//         // Here you would integrate with external platforms
//         // For now, we'll just return success
//         header('Content-Type: application/json');
//         echo json_encode(['success' => true]);
//          unset($_SESSION['editing_job_id']);
//             unset($_SESSION['step2_data']);
//             unset($_SESSION['step3_data']);
//         exit;
//     }
// }

// Get skills from the Job table
$skills = hirelock_parse_skills($job['skills'] ?? '');


$currentStep = 4;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Review & Publish - Step 4 | HIRELOCK</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/landing.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    
    <style>
        .platform-card {
            transition: all 0.3s ease;
            cursor: pointer;
        }
        .platform-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }
        .platform-card.selected {
            border-color: #3b82f6;
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.05), rgba(99, 102, 241, 0.05));
        }
        .platform-logo {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 16px;
        }
        .job-preview-card {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.9), rgba(255, 255, 255, 0.7));
            backdrop-filter: blur(10px);
        }
        .pricing-badge {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        .estimated-applicants {
            background: linear-gradient(135deg, #8b5cf6, #7c3aed);
            color: white;
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 12px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .glow-effect {
            box-shadow: 0 0 30px rgba(59, 130, 246, 0.3);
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
        }        .step-indicator.active {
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

        .platform-card.selected .platform-inner {
            border-color: #22c55e;
            background: linear-gradient(135deg, #f0fdf4, #ecfdf5);
        }

        .platform-card.selected .platform-icon {
            background: linear-gradient(135deg, #22c55e, #16a34a);
            color: white;
        }

        .platform-card.selected .selected-badge {
            display: block;
        }

        /* Animated overlay gradient shifting background */
        @keyframes meshShift {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        .animated-bg {
            background: radial-gradient(circle at 10% 20%, rgba(37, 99, 235, 0.18) 0%, transparent 45%),
                        radial-gradient(circle at 90% 80%, rgba(79, 70, 229, 0.18) 0%, transparent 45%),
                        radial-gradient(circle at 50% 50%, rgba(15, 23, 42, 0.96) 0%, rgba(8, 12, 24, 0.98) 100%);
            background-size: 200% 200%;
            animation: meshShift 12s ease infinite;
        }

        /* Sonar ripple rings */
        @keyframes ripple {
            0% { transform: scale(0.85); opacity: 0.85; }
            100% { transform: scale(1.75); opacity: 0; }
        }
        .ripple-ring {
            animation: ripple 3s cubic-bezier(0.1, 0.8, 0.3, 1) infinite;
        }

        /* Typewriter log items cursor animation */
        @keyframes blink {
            50% { opacity: 0; }
        }
        .console-cursor {
            animation: blink 0.8s step-end infinite;
        }

        /* Slide & Fade-in transitions */
        .fade-in-slide {
            animation: slideUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }
        @keyframes slideUp {
            from { transform: translateY(15px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
    </style>
</head>
<body class="antialiased text-slate-900 overflow-x-hidden">

    <!-- Sidebar - Same as all steps -->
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
                    <p class="text-sm text-slate-500 truncate"><?= htmlspecialchars($job['company_name']) ?></p>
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
                    <p class="text-slate-600">Final step: Review and publish your job posting</p>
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

            <!-- Job Preview Card -->
            <div class="glass-card p-6 mb-8 job-preview-card border-2 border-blue-100">
                <div class="flex items-center justify-between mb-6">
                    <div class="flex items-center gap-4">
                        <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-500 flex items-center justify-center">
                            <i class="fas fa-briefcase text-white text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-slate-900"><?= htmlspecialchars($job['job_title']) ?></h3>
                            <p class="text-slate-600">Ready to publish • <?= htmlspecialchars($job['company_name']) ?></p>
                        </div>
                    </div>
                <a href="job_create_step1.php?job_id=<?= $job_id ?>" class="...">
                    <i class="fas fa-edit mr-2"></i> Edit Job
                </a>

                </div>
                
                <!-- Core Job Info -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">

                <!-- Job Type -->
                <div class="bg-white p-4 rounded-xl border border-slate-100">
                    <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center">
                        <i class="fas fa-user-tag text-blue-600"></i>
                    </div>
                    <div>
                        <p class="text-sm text-slate-500">Job Type</p>
                        <p class="font-medium text-slate-900">
                        <?= htmlspecialchars(ucwords(str_replace('-', ' ', $job['job_type']))) ?>
                        </p>
                    </div>
                    </div>
                </div>

                <!-- Job Category -->
                <div class="bg-white p-4 rounded-xl border border-slate-100">
                    <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-lg bg-indigo-50 flex items-center justify-center">
                        <i class="fas fa-layer-group text-indigo-600"></i>
                    </div>
                    <div>
                        <p class="text-sm text-slate-500">Job Category</p>
                        <p class="font-medium text-slate-900"><?= htmlspecialchars($job['job_category'] ?? '—') ?></p>
                    </div>
                    </div>
                </div>

                <!-- Location -->
                <div class="bg-white p-4 rounded-xl border border-slate-100">
                    <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-lg bg-green-50 flex items-center justify-center">
                        <i class="fas fa-map-marker-alt text-green-600"></i>
                    </div>
                    <div>
                        <p class="text-sm text-slate-500">Location</p>
                        <p class="font-medium text-slate-900">
                        <?= htmlspecialchars($job['city'] ?: '—') ?>, <?= htmlspecialchars($job['state']) ?>
                        </p>
                    </div>
                    </div>
                </div>

                <!-- Salary -->
                <div class="bg-white p-4 rounded-xl border border-slate-100">
                    <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-lg bg-yellow-50 flex items-center justify-center">
                        <i class="fas fa-money-bill-wave text-yellow-600"></i>
                    </div>
                    <div>
                        <p class="text-sm text-slate-500">Salary Range</p>
                        <p class="font-medium text-slate-900">
                        <?= !empty($job['salary_range']) ? htmlspecialchars($job['salary_range']) : 'Not specified' ?>
                        </p>
                    </div>
                    </div>
                </div>

                </div>

                <!-- Contact & Skills -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">

                <!-- Contact Email -->
                <div class="bg-white p-5 rounded-xl border border-slate-100">
                    <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-lg bg-purple-50 flex items-center justify-center">
                        <i class="fas fa-envelope text-purple-600"></i>
                    </div>
                    <div>
                        <p class="text-sm text-slate-500">Contact Email</p>
                        <p class="font-medium text-slate-900 break-all">
                        <?= htmlspecialchars($job['company_email']) ?>
                        </p>
                    </div>
                    </div>
                </div>

                <!-- Required Skills -->
                <div class="bg-white p-5 rounded-xl border border-slate-100">
                    <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center">
                        <i class="fas fa-tags text-blue-600"></i>
                    </div>
                    <div>
                        <p class="text-sm text-slate-500">Required Skills</p>
                        <p class="font-medium text-slate-900">Key competencies</p>
                    </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                    <?php foreach ($skills as $skill): ?>
                        <span class="px-3 py-1 bg-blue-50 text-blue-700 rounded-full text-sm border border-blue-200">
                        <?= htmlspecialchars(trim($skill)) ?>
                        </span>
                    <?php endforeach; ?>
                    </div>
                </div>

                </div>

                <!-- Closing Date -->
                <div class="bg-white p-5 rounded-xl border border-slate-100 mb-6">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-lg bg-red-50 flex items-center justify-center">
                    <i class="fas fa-calendar-times text-red-600"></i>
                    </div>
                    <div>
                    <p class="text-sm text-slate-500">Closing Date</p>
                    <p class="font-semibold text-slate-900">
                        <?= !empty($job['closing_date']) 
                            ? date('d M Y', strtotime($job['closing_date'])) 
                            : '—' ?>
                    </p>
                    </div>
                </div>
                </div>

                <!-- Job Content -->
                <div class="space-y-6">

                <!-- Job Description -->
                <div class="bg-white p-6 rounded-xl border border-slate-100">
                    <p class="text-sm font-semibold text-slate-700 mb-2">Job Description</p>
                    <div class="text-slate-700 leading-relaxed text-sm">
                    <?= !empty($job['job_description']) 
                        ? $job['job_description'] 
                        : '<span class="text-slate-500 italic">No description provided</span>' ?>
                    </div>
                </div>

                <!-- Requirements & Qualifications -->
                    <div class="bg-white p-6 rounded-xl border border-slate-100">
                        <p class="text-sm font-semibold text-slate-700 mb-2">Requirements & Qualifications</p>

                        <div class="text-slate-700 leading-relaxed text-sm
                                    [&_ul]:list-disc
                                    [&_ul]:pl-6
                                    [&_ol]:list-decimal
                                    [&_ol]:pl-6
                                    [&_li]:mb-1">
                            <?= !empty($job['job_requirements']) 
                                ? $job['job_requirements'] 
                                : '<span class="text-slate-500 italic">No requirements specified</span>' ?>
                        </div>
                    </div>

                </div>

            </div>

            <!-- Platform Selection -->
            <div class="glass-card p-6 mb-8">
                <div class="flex items-center gap-3 mb-8">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-purple-50 to-purple-100 flex items-center justify-center">
                        <i class="fas fa-rocket text-purple-600 text-xl"></i>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-slate-900">Distribute to Job Boards</h3>
                        <p class="text-slate-600">Select external platforms to publish your job listing</p>
                    </div>
                </div>

                <div class="mb-6 bg-blue-50 border border-blue-200 rounded-xl p-4 text-sm">
                    <div class="flex items-start gap-3">
                        <i class="fas fa-info-circle text-blue-600 mt-0.5"></i>
                        <div>
                            <p class="font-semibold text-blue-900 mb-1">
                                Important Information
                            </p>
                            <ul class="list-disc list-inside text-blue-800 space-y-1">
                                <li>
                                    Make sure your <strong>Jobisite</strong> and 
                                    <strong>Post Job Free</strong> credentials are configured in
                                    <a href="account_settings.php" 
                                    class="underline font-semibold">
                                        Account Settings
                                    </a>
                                    before publishing.
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                
                <form method="POST" action="job_create_step4.php?job_id=<?= $job_id ?>" id="publishForm">
                    <input type="hidden" name="job_id" value="<?= $job_id ?>">
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8" id="platformsContainer">
                        <!-- Platform Card 1 -->
                        <label class="platform-card">
                            <input type="checkbox" name="platforms[]" value="jobisite" class="sr-only platform-checkbox" data-platform="jobisite">
                            <div class="relative bg-white p-6 rounded-xl border-2 border-slate-200 hover:border-blue-300 transition-all h-full">
                                <div class="platform-logo bg-gradient-to-br from-blue-100 to-blue-200">
                                    <i class="fas fa-globe-asia text-blue-600 text-2xl"></i>
                                </div>
                                <h4 class="font-bold text-slate-900 mb-2">Jobisite</h4>
                                <p class="text-sm text-slate-600 mb-4">
                                    Your job will be published on Jobisite and applications will be collected via HIRELOCK
                                </p>
                                
                            </div>
                            <div class="absolute top-4 right-4 hidden selected-badge">
                                <span class="px-3 py-1 text-xs font-semibold rounded-full
                                            bg-green-500 text-white flex items-center gap-1">
                                    <i class="fas fa-check-circle"></i> Selected
                                </span>
                            </div>

                        </label>

                        <!-- Platform Card: Post Job Free -->
                        <label class="platform-card">
                            <input type="checkbox"
                                name="platforms[]"
                                value="postjobfree"
                                class="sr-only platform-checkbox"
                                data-platform="postjobfree">

                            <div class="relative bg-white p-6 rounded-xl border-2 border-slate-200
                                        hover:border-green-400 transition-all h-full">

                                <div class="platform-logo bg-gradient-to-br from-green-100 to-green-200">
                                    <i class="fas fa-leaf text-green-600 text-2xl"></i>
                                </div>

                                <h4 class="font-bold text-slate-900 mb-2">Post Job Free</h4>

                                <p class="text-sm text-slate-600 mb-4">
                                    Your job will be published on Post Job Free and managed through HIRELOCK
                                </p>

                                <div class="mt-3 text-xs text-slate-500 leading-relaxed">
                                    <i class="fas fa-clock mr-1 text-green-600"></i>
                                    Listings on <strong>Post Job Free</strong> may take 
                                    <strong>10–15 minutes</strong> to appear publicly.
                                </div>

                            </div>

                            <div class="absolute top-4 right-4 hidden selected-badge">
                                <span class="px-3 py-1 text-xs font-semibold rounded-full
                                            bg-green-500 text-white flex items-center gap-1">
                                    <i class="fas fa-check-circle"></i> Selected
                                </span>
                            </div>

                        </label>
                    </div>
                    
                    <!-- Application Handling Notice -->
                    <div class="bg-gradient-to-r from-blue-50/50 to-indigo-50/50 p-6 rounded-xl border border-blue-100 mb-8">
                        <div class="flex items-start gap-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-sync-alt text-blue-600 text-xl"></i>
                            </div>
                            <div>
                                <h4 class="text-lg font-bold text-slate-900 mb-2">Centralized Application Management</h4>
                                <div class="space-y-3">
                                    <div class="flex items-start gap-3">
                                        <i class="fas fa-check-circle text-green-500 mt-1"></i>
                                        <div>
                                            <p class="font-medium text-slate-900">Single Application Portal</p>
                                            <p class="text-sm text-slate-600">All candidates apply through HIRELOCK, regardless of platform</p>
                                        </div>
                                    </div>
                                    <div class="flex items-start gap-3">
                                        <i class="fas fa-check-circle text-green-500 mt-1"></i>
                                        <div>
                                            <p class="font-medium text-slate-900">Unified Candidate Dashboard</p>
                                            <p class="text-sm text-slate-600">Track and manage all applicants in one place</p>
                                        </div>
                                    </div>
                                    <div class="flex items-start gap-3">
                                        <i class="fas fa-check-circle text-green-500 mt-1"></i>
                                        <div>
                                            <p class="font-medium text-slate-900">AI-Powered Screening</p>
                                            <p class="text-sm text-slate-600">Automatically rank candidates based on job requirements</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center">
                                <i class="fas fa-shield-alt text-blue-600"></i>
                            </div>
                            <div>
                                <p class="font-medium text-slate-900">100% Free Distribution</p>
                                <p class="text-sm text-slate-500">No charges for Job posting</p>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-4">
                            <a href="job_create_step3.php?job_id=<?= $job_id ?>" 
                               class="px-6 py-3 border-2 border-slate-300 text-slate-700 rounded-xl font-medium hover:bg-slate-50 hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
                                <i class="fas fa-arrow-left mr-2"></i> Back
                            </a>
                            <button type="submit" 
                                    id="publishButton"
                                    class="px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center group relative overflow-hidden glow-effect">
                                <span class="relative z-10 flex items-center">
                                    <i class="fas fa-rocket mr-2 group-hover:rotate-12 transition-transform"></i>
                                    <span id="buttonText">Publish to Job Boards</span>
                                </span>
                                <div class="absolute inset-0 bg-gradient-to-r from-blue-700 to-indigo-700 transform -translate-x-full group-hover:translate-x-0 transition-transform duration-300"></div>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Preview & Timeline -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- Estimated Timeline -->
                <div class="glass-card p-6">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-orange-50 to-orange-100 flex items-center justify-center">
                            <i class="fas fa-clock text-orange-600"></i>
                        </div>
                        <div>
                            <h4 class="text-lg font-bold text-slate-900">Estimated Timeline</h4>
                            <p class="text-sm text-slate-500">What happens after publishing</p>
                        </div>
                    </div>
                    
                    <div class="space-y-4">
                        <div class="flex items-center gap-4 p-3 rounded-lg bg-slate-50/50">
                            <div class="w-8 h-8 rounded-full bg-gradient-to-br from-green-100 to-green-200 flex items-center justify-center">
                                <i class="fas fa-bolt text-green-600 text-sm"></i>
                            </div>
                            <div class="flex-1">
                                <p class="font-medium text-slate-900">Instant Posting</p>
                                <p class="text-sm text-slate-600">Job goes live within 5 minutes</p>
                            </div>
                            <span class="text-xs font-medium text-slate-500">~5 min</span>
                        </div>
                        
                        <div class="flex items-center gap-4 p-3 rounded-lg bg-slate-50/50">
                            <div class="w-8 h-8 rounded-full bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center">
                                <i class="fas fa-user-clock text-blue-600 text-sm"></i>
                            </div>
                            <div class="flex-1">
                                <p class="font-medium text-slate-900">First Applications</p>
                                <p class="text-sm text-slate-600">Expect applications within 24 hours</p>
                            </div>
                            <span class="text-xs font-medium text-slate-500">24-48 hrs</span>
                        </div>
                    </div>
                </div>
                
                <!-- Success Preview -->
                <div class="glass-card p-6 bg-gradient-to-br from-green-50/50 to-emerald-50/50 border border-green-100">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-100 to-green-200 flex items-center justify-center">
                            <i class="fas fa-check-circle text-green-600"></i>
                        </div>
                        <div>
                            <h4 class="text-lg font-bold text-slate-900">Ready to Go Live!</h4>
                            <p class="text-sm text-slate-600">Your job is ready for candidates</p>
                        </div>
                    </div>
                    
                    <div class="text-center py-4">
                        <div class="w-20 h-20 mx-auto rounded-full bg-gradient-to-br from-green-100 to-emerald-100 flex items-center justify-center mb-4">
                            <i class="fas fa-broadcast-tower text-green-600 text-2xl"></i>
                        </div>
                        <h5 class="text-lg font-bold text-slate-900 mb-2">Reach Thousands of Candidates</h5>
                        <p class="text-slate-600 mb-6">
                            Your job will be visible to qualified candidates across selected platforms
                        </p>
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

        // Platform Selection
        document.querySelectorAll('.platform-card:not(.cursor-not-allowed)').forEach(card => {
            card.addEventListener('click', function() {
                const checkbox = this.querySelector('.platform-checkbox');
                checkbox.checked = !checkbox.checked;
                
                if (checkbox.checked) {
                    this.classList.add('selected');
                    this.style.transform = 'translateY(-4px)';
                } else {
                    this.classList.remove('selected');
</span>
                            </div>

                        </label>

                        <!-- Platform Card: Post Job Free -->
                        <label class="platform-card">
                            <input type="checkbox"
                                name="platforms[]"
                                value="postjobfree"
                                class="sr-only platform-checkbox"
                                data-platform="postjobfree">

                            <div class="relative bg-white p-6 rounded-xl border-2 border-slate-200
                                        hover:border-green-400 transition-all h-full">

                                <div class="platform-logo bg-gradient-to-br from-green-100 to-green-200">
                                    <i class="fas fa-leaf text-green-600 text-2xl"></i>
                                </div>

                                <h4 class="font-bold text-slate-900 mb-2">Post Job Free</h4>

                                <p class="text-sm text-slate-600 mb-4">
                                    Your job will be published on Post Job Free and managed through HIRELOCK
                                </p>

                                <div class="mt-3 text-xs text-slate-500 leading-relaxed">
                                    <i class="fas fa-clock mr-1 text-green-600"></i>
                                    Listings on <strong>Post Job Free</strong> may take 
                                    <strong>10–15 minutes</strong> to appear publicly.
                                </div>

                            </div>

                            <div class="absolute top-4 right-4 hidden selected-badge">
                                <span class="px-3 py-1 text-xs font-semibold rounded-full
                                            bg-green-500 text-white flex items-center gap-1">
                                    <i class="fas fa-check-circle"></i> Selected
                                </span>
                            </div>

                        </label>
                    </div>
                    
                    <!-- Application Handling Notice -->
                    <div class="bg-gradient-to-r from-blue-50/50 to-indigo-50/50 p-6 rounded-xl border border-blue-100 mb-8">
                        <div class="flex items-start gap-4">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-sync-alt text-blue-600 text-xl"></i>
                            </div>
                            <div>
                                <h4 class="text-lg font-bold text-slate-900 mb-2">Centralized Application Management</h4>
                                <div class="space-y-3">
                                    <div class="flex items-start gap-3">
                                        <i class="fas fa-check-circle text-green-500 mt-1"></i>
                                        <div>
                                            <p class="font-medium text-slate-900">Single Application Portal</p>
                                            <p class="text-sm text-slate-600">All candidates apply through HIRELOCK, regardless of platform</p>
                                        </div>
                                    </div>
                                    <div class="flex items-start gap-3">
                                        <i class="fas fa-check-circle text-green-500 mt-1"></i>
                                        <div>
                                            <p class="font-medium text-slate-900">Unified Candidate Dashboard</p>
                                            <p class="text-sm text-slate-600">Track and manage all applicants in one place</p>
                                        </div>
                                    </div>
                                    <div class="flex items-start gap-3">
                                        <i class="fas fa-check-circle text-green-500 mt-1"></i>
                                        <div>
                                            <p class="font-medium text-slate-900">AI-Powered Screening</p>
                                            <p class="text-sm text-slate-600">Automatically rank candidates based on job requirements</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center">
                                <i class="fas fa-shield-alt text-blue-600"></i>
                            </div>
                            <div>
                                <p class="font-medium text-slate-900">100% Free Distribution</p>
                                <p class="text-sm text-slate-500">No charges for Job posting</p>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-4">
                            <a href="job_create_step3.php?job_id=<?= $job_id ?>" 
                               class="px-6 py-3 border-2 border-slate-300 text-slate-700 rounded-xl font-medium hover:bg-slate-50 hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
                                <i class="fas fa-arrow-left mr-2"></i> Back
                            </a>
                            <button type="submit" 
                                    id="publishButton"
                                    class="px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center group relative overflow-hidden glow-effect">
                                <span class="relative z-10 flex items-center">
                                    <i class="fas fa-rocket mr-2 group-hover:rotate-12 transition-transform"></i>
                                    <span id="buttonText">Publish to Job Boards</span>
                                </span>
                                <div class="absolute inset-0 bg-gradient-to-r from-blue-700 to-indigo-700 transform -translate-x-full group-hover:translate-x-0 transition-transform duration-300"></div>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Preview & Timeline -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- Estimated Timeline -->
                <div class="glass-card p-6">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-orange-50 to-orange-100 flex items-center justify-center">
                            <i class="fas fa-clock text-orange-600"></i>
                        </div>
                        <div>
                            <h4 class="text-lg font-bold text-slate-900">Estimated Timeline</h4>
                            <p class="text-sm text-slate-500">What happens after publishing</p>
                        </div>
                    </div>
                    
                    <div class="space-y-4">
                        <div class="flex items-center gap-4 p-3 rounded-lg bg-slate-50/50">
                            <div class="w-8 h-8 rounded-full bg-gradient-to-br from-green-100 to-green-200 flex items-center justify-center">
                                <i class="fas fa-bolt text-green-600 text-sm"></i>
                            </div>
                            <div class="flex-1">
                                <p class="font-medium text-slate-900">Instant Posting</p>
                                <p class="text-sm text-slate-600">Job goes live within 5 minutes</p>
                            </div>
                            <span class="text-xs font-medium text-slate-500">~5 min</span>
                        </div>
                        
                        <div class="flex items-center gap-4 p-3 rounded-lg bg-slate-50/50">
                            <div class="w-8 h-8 rounded-full bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center">
                                <i class="fas fa-user-clock text-blue-600 text-sm"></i>
                            </div>
                            <div class="flex-1">
                                <p class="font-medium text-slate-900">First Applications</p>
                                <p class="text-sm text-slate-600">Expect applications within 24 hours</p>
                            </div>
                            <span class="text-xs font-medium text-slate-500">24-48 hrs</span>
                        </div>
                    </div>
                </div>
                
                <!-- Success Preview -->
                <div class="glass-card p-6 bg-gradient-to-br from-green-50/50 to-emerald-50/50 border border-green-100">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-100 to-green-200 flex items-center justify-center">
                            <i class="fas fa-check-circle text-green-600"></i>
                        </div>
                        <div>
                            <h4 class="text-lg font-bold text-slate-900">Ready to Go Live!</h4>
                            <p class="text-sm text-slate-600">Your job is ready for candidates</p>
                        </div>
                    </div>
                    
                    <div class="text-center py-4">
                        <div class="w-20 h-20 mx-auto rounded-full bg-gradient-to-br from-green-100 to-emerald-100 flex items-center justify-center mb-4">
                            <i class="fas fa-broadcast-tower text-green-600 text-2xl"></i>
                        </div>
                        <h5 class="text-lg font-bold text-slate-900 mb-2">Reach Thousands of Candidates</h5>
                        <p class="text-slate-600 mb-6">
                            Your job will be visible to qualified candidates across selected platforms
                        </p>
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

        // Platform Selection
        document.querySelectorAll('.platform-card:not(.cursor-not-allowed)').forEach(card => {
            card.addEventListener('click', function() {
                const checkbox = this.querySelector('.platform-checkbox');
                checkbox.checked = !checkbox.checked;
                
                if (checkbox.checked) {
                    this.classList.add('selected');
                    this.style.transform = 'translateY(-4px)';
                } else {
                    this.classList.remove('selected');
                    this.style.transform = 'translateY(0)';
                }
                
                updatePublishButton();
            });
        });

        // Function to dynamically disable/enable publish button
        function updatePublishButton() {
            const checked = document.querySelectorAll('.platform-checkbox:checked').length;
            const btn = document.getElementById('publishButton');
            if (btn) {
                if (checked > 0) {
                    btn.disabled = false;
                    btn.classList.remove('opacity-60', 'cursor-not-allowed');
                } else {
                    btn.disabled = true;
                    btn.classList.add('opacity-60', 'cursor-not-allowed');
                }
            }        
        }

        // Intercept form submit and trigger premium parallel pipeline
        document.getElementById('publishForm').addEventListener('submit', async function (e) {
            e.preventDefault();

            const platforms = [...document.querySelectorAll('.platform-checkbox:checked')]
                                .map(cb => cb.value);

            if (platforms.length === 0) {
                Swal.fire('Select Platform', 'Please select at least one platform', 'warning');
                return;
            }

            const publishBtn = document.getElementById('publishButton');
            publishBtn.disabled = true;
            publishBtn.classList.add('opacity-60', 'cursor-not-allowed');

            // Open modal and show platform tags in footer
            const modal = document.getElementById('publishingModal');
            const platformPillsContainer = document.getElementById('modalPlatformPills');
            if (platformPillsContainer) {
                platformPillsContainer.innerHTML = platforms.map(p => `
                    <span class="inline-flex items-center gap-1.5 bg-blue-500/10 text-blue-500 text-[10px] px-2.5 py-1 rounded-full border border-blue-500/20 font-bold uppercase tracking-wider">
                        <i class="fas fa-share-alt text-[9px]"></i> ${p === 'jobisite' ? 'Jobisite' : 'Post Job Free'}
                    </span>
                `).join('');
            }

            modal.classList.remove('hidden');
            // Trigger animation frame for transition
            requestAnimationFrame(() => {
                modal.classList.add('show');
            });

            // Dynamically generate guided steps based on selected platforms
            initGuidedSteps(platforms);

            // Build vertical timeline
            buildTimeline();

            // 1. START BACKEND POST REQUEST IN BACKGROUND IMMEDIATELY!
            const formData = new FormData(this);
            const publishPromise = fetch('job_publish.php', {
                method: 'POST',
                body: formData
            }).then(async (res) => {
                if (!res.ok) {
                    throw new Error('Server returned status: ' + res.status);
                }
                const data = await res.json();
                return data;
            });

            // 2. RUN HIGH-FIDELITY SIMULATED STEPS FOR 40 SECONDS IN PARALLEL!
            try {
                await runGuidedSteps(platforms, publishPromise);
            } catch (err) {
                console.error(err);
            }
        });
    </script>

    <!-- Premium Synchronized Simulated Steps & Parallel Backend Runner -->
    <script>
        let guidedSteps = [];

        function initGuidedSteps(platforms) {
            const platformNames = platforms.map(p => p === 'jobisite' ? 'Jobisite' : 'Post Job Free');
            const platformStr = platformNames.join(' & ');
            
            guidedSteps = [
                {
                    name: "Prepare job package",
                    meta: "STEP 1 / 4",
                    title: `Preparing job package for ${platformStr}`,
                    description: `The AI reviews job title, description, skills, location, and contact details to ensure compatibility with ${platformStr}.`,
                    aiActions: [
                        "Parsing job description and requirements",
                        "Extracting key skills and formatting",
                        `Generating tracking URL for ${platformStr}`,
                        "Validating company email and contact info"
                    ]
                },
                {
                    name: "Connect to platforms",
                    meta: "STEP 2 / 4",
                    title: `Establishing secure connections to ${platformStr}`,
                    description: `The AI uses saved credentials to authenticate with selected job boards (${platformStr}).`,
                    aiActions: platforms.map(p => {
                        const name = p === 'jobisite' ? 'Jobisite' : 'Post Job Free';
                        return [
                            `Loading ${name} API profile`,
                            `Authenticating ${name} session`,
                            `Verifying ${name} permissions`,
                            `Preparing ${name} field mapping`
                        ];
                    }).flat().slice(0, 4)
                },
                {
                    name: "Submit listing",
                    meta: "STEP 3 / 4",
                    title: `Publishing listing to ${platformStr}`,
                    description: `The AI submits the job posting package to ${platformStr} and waits for confirmation.`,
                    aiActions: platforms.map(p => {
                        const name = p === 'jobisite' ? 'Jobisite' : 'Post Job Free';
                        return [
                            `Sending job details to ${name}`,
                            `Attaching tracking URL to ${name}`,
                            `Monitoring ${name} submission response`,
                            `Verifying active status on ${name}`
                        ];
                    }).flat().slice(0, 4)
                },
                {
                    name: "Finalize & track",
                    meta: "STEP 4 / 4",
                    title: `Activating candidate tracking for ${platformStr}`,
                    description: `The AI marks the job as active and connects the candidate pipeline for ${platformStr}.`,
                    aiActions: [
                        "Updating job status to 'active' in HIRELOCK",
                        "Enabling application dashboard",
                        "Sending HR notification email",
                        `Preparing real-time analytics for ${platformStr}`
                    ]
                }
            ];
        }

        function buildTimeline() {
            const container = document.getElementById('stepTimeline');
            if (!container) return;
            container.innerHTML = `
                <div class="timeline-track-bg"></div>
                <div class="timeline-track-fill" id="timelineTrackFill"></div>
            `;
            guidedSteps.forEach((step, idx) => {
                const stepDiv = document.createElement('div');
                stepDiv.className = `step-timeline-item flex items-start gap-4 p-3.5 rounded-2xl transition-all duration-300 ${idx === 0 ? 'active' : 'pending'}`;
                stepDiv.setAttribute('data-step-idx', idx);
                stepDiv.innerHTML = `
                    <div class="step-icon-wrap flex-shrink-0">
                        <i class="fas ${idx === 0 ? 'fa-spinner fa-pulse' : 'fa-circle-notch'} text-xs"></i>
                    </div>
                    <div class="flex-1">
                        <div class="font-bold text-slate-800 text-sm leading-tight">${step.name}</div>
                        <div class="text-[10px] text-slate-400 font-bold uppercase mt-0.5 tracking-wider">${step.meta}</div>
                    </div>
                `;
                container.appendChild(stepDiv);
            });

            // Calculate precise track layout dynamically after DOM renders
            setTimeout(() => {
                const items = container.querySelectorAll('.step-timeline-item');
                if (items.length > 0) {
                    const firstIcon = items[0].querySelector('.step-icon-wrap');
                    const lastIcon = items[items.length - 1].querySelector('.step-icon-wrap');
                    if (firstIcon && lastIcon) {
                        const firstCenter = firstIcon.offsetTop + firstIcon.offsetHeight / 2;
                        const lastCenter = lastIcon.offsetTop + lastIcon.offsetHeight / 2;
                        const trackHeight = lastCenter - firstCenter;
                        
                        container.dataset.trackHeight = trackHeight;
                        container.dataset.firstCenter = firstCenter;
                        
                        const trackBg = container.querySelector('.timeline-track-bg');
                        const trackFill = container.querySelector('.timeline-track-fill');
                        if (trackBg && trackFill) {
                            trackBg.style.top = `${firstCenter}px`;
                            trackBg.style.height = `${trackHeight}px`;
                            trackBg.style.bottom = 'auto';
                            
                            trackFill.style.top = `${firstCenter}px`;
                            trackFill.style.height = '0px';
                        }
                    }
                }
            }, 50);
        }

        function updateTimelineStatus(activeIndex, isCompletedAll = false) {
            const container = document.getElementById('stepTimeline');
            const items = document.querySelectorAll('.step-timeline-item');
            const trackFill = document.getElementById('timelineTrackFill');
            
            // Update line fill height
            if (trackFill && container) {
                const trackHeight = parseFloat(container.dataset.trackHeight || 0);
                if (isCompletedAll) {
                    trackFill.style.height = `${trackHeight}px`;
                } else {
                    const basePercent = (activeIndex > 0) ? ((activeIndex - 1) / 3) * 100 : 0;
                    trackFill.style.height = `${(basePercent / 100) * trackHeight}px`;
                }
            }

            items.forEach((item, idx) => {
                item.classList.remove('active', 'completed', 'pending');
                const icon = item.querySelector('.step-icon-wrap i');
                
                if (idx < activeIndex || isCompletedAll) {
                    // completed
                    item.classList.add('completed');
                    if (icon) {
                        icon.className = 'fas fa-check text-[10px]';
                    }
                } else if (idx === activeIndex) {
                    // active
                    item.classList.add('active');
                    if (icon) {
                        icon.className = 'fas fa-spinner fa-pulse text-xs';
                    }
                } else {
                    // pending
                    item.classList.add('pending');
                    if (icon) {
                        icon.className = 'fas fa-lock text-[8px]';
                    }
                }
            });
        }

        function renderStepContent(step, progressPercent = 0, secondsLeft = 20) {
            // We return standard wrapper, but logs console will be appended / modified dynamically in runGuidedSteps
            return `
                <div class="step-content-enter flex flex-col h-full justify-between">
                    <div>
                        <div class="flex items-start justify-between">
                            <div class="w-12 h-12 rounded-2xl bg-blue-500/10 flex items-center justify-center border border-blue-500/20 shadow-sm">
                                <i class="fas fa-brain text-xl text-blue-600 animate-pulse"></i>
                            </div>
                            <div class="text-right">
                                <div class="text-[9px] text-slate-400 font-bold uppercase tracking-wider">Time remaining</div>
                                <div class="countdown-number text-2xl font-mono font-black text-slate-800" id="stepCountdown">${secondsLeft}s</div>
                            </div>
                        </div>
                        <div class="mt-4">
                            <span class="text-[9px] font-bold text-blue-600 bg-blue-500/10 border border-blue-500/20 px-2.5 py-1 rounded-full uppercase tracking-wider">${step.meta}</span>
                            <h3 class="text-xl md:text-2xl font-black text-slate-900 mt-2 tracking-tight">${step.title}</h3>
                            <p class="text-slate-500 text-sm mt-1.5 leading-relaxed font-medium">${step.description}</p>
                        </div>
                        <div class="mt-5">
                            <div class="text-[9px] font-bold text-slate-400 uppercase tracking-widest flex items-center gap-2 mb-2.5">
                                <i class="fas fa-terminal text-blue-500 text-[10px]"></i> AI Processing Logs
                            </div>
                            <div class="ai-console p-4 min-h-[160px] flex flex-col justify-start gap-2.5 text-xs text-emerald-400 overflow-y-auto max-h-[180px] shadow-inner" id="aiConsoleLogs">
                                <!-- Console items injected here dynamically -->
                            </div>
                        </div>
                    </div>
                    <div class="mt-6 pt-3 border-t border-slate-100">
                        <div class="flex justify-between text-xs font-bold text-slate-500 mb-1.5">
                            <span>Step Progress</span>
                            <span id="stepProgressPercent">${Math.round(progressPercent)}%</span>
                        </div>
                        <div class="h-2.5 bg-slate-100 rounded-full overflow-hidden shadow-inner border border-slate-200/50">
                            <div id="stepProgressFill" class="progress-bar-shimmer h-full rounded-full transition-all duration-100" style="width: ${progressPercent}%"></div>
                        </div>
                    </div>
                </div>
            `;
        }

        async function runGuidedSteps(platforms, publishPromise) {
            const stepContentDiv = document.getElementById('stepDynamicContent');
            const publishBtn = document.getElementById('publishButton');
            
            const stepDuration = (platforms.length === 2) ? 30000 : 20000; // 30s per step for 2 platforms, 20s per step for 1 platform
            const stepSeconds = stepDuration / 1000;
            
            for (let idx = 0; idx < guidedSteps.length; idx++) {
                updateTimelineStatus(idx, false);
                const step = guidedSteps[idx];
                if (!stepContentDiv) continue;
                
                // Animate out previous content
                const oldContent = stepContentDiv.querySelector('.step-content-enter');
                if (oldContent) {
                    oldContent.classList.add('step-content-exit');
                    await new Promise(r => setTimeout(r, 250));
                }
                
                // Render base step layout
                stepContentDiv.innerHTML = renderStepContent(step, 0, stepSeconds);
                
                const startTime = Date.now();
                const actionsInjected = [false, false, false, false];
                const consoleLogs = document.getElementById('aiConsoleLogs');
                
                while (Date.now() - startTime < stepDuration) {
                    const elapsed = Date.now() - startTime;
                    const percent = (elapsed / stepDuration) * 100;
                    const secondsLeft = Math.ceil((stepDuration - elapsed) / 1000);
                    
                    // Update progress elements
                    const fillBar = document.getElementById('stepProgressFill');
                    const percentSpan = document.getElementById('stepProgressPercent');
                    const countdownSpan = document.getElementById('stepCountdown');
                    
                    if (fillBar) fillBar.style.width = `${percent}%`;
                    if (percentSpan) percentSpan.textContent = `${Math.round(percent)}%`;
                    if (countdownSpan) countdownSpan.textContent = `${secondsLeft}s`;
                    
                    // Smoothly animate the left vertical connector fill line slightly during step
                    const trackFill = document.getElementById('timelineTrackFill');
                    const timelineContainer = document.getElementById('stepTimeline');
                    if (trackFill && timelineContainer) {
                        const trackHeight = parseFloat(timelineContainer.dataset.trackHeight || 0);
                        let fillPercent = 0;
                        if (idx > 0) {
                            fillPercent = ((idx - 1) / 3) * 100 + (percent / 100) * (100 / 3);
                        } else {
                            fillPercent = 0;
                        }
                        trackFill.style.height = `${(fillPercent / 100) * trackHeight}px`;
                    }
                    
                    // Add console logs sequentially
                    if (consoleLogs) {
                        const logInterval = stepDuration / 4;
                        const actionIndex = Math.floor(elapsed / logInterval); // 0, 1, 2, 3
                        for (let j = 0; j <= actionIndex && j < step.aiActions.length; j++) {
                            if (!actionsInjected[j]) {
                                // Mark previous as completed (if exists)
                                const prevLine = consoleLogs.querySelector(`[data-action-id="${j-1}"]`);
                                if (prevLine) {
                                    const icon = prevLine.querySelector('i');
                                    if (icon) icon.className = 'fas fa-check-circle text-emerald-400';
                                }
                                
                                // Insert new active action
                                const lineDiv = document.createElement('div');
                                lineDiv.className = 'console-line';
                                lineDiv.setAttribute('data-action-id', j);
                                lineDiv.innerHTML = `
                                    <i class="fas fa-spinner fa-spin text-blue-400"></i>
                                    <span>${step.aiActions[j]}...</span>
                                `;
                                consoleLogs.appendChild(lineDiv);
                                consoleLogs.scrollTop = consoleLogs.scrollHeight;
                                actionsInjected[j] = true;
                            }
                        }
                    }
                    
                    await new Promise(r => setTimeout(r, 100));
                }
                
                // Ensure 100% completed state at end of step
                const fillBar = document.getElementById('stepProgressFill');
                const percentSpan = document.getElementById('stepProgressPercent');
                if (fillBar) fillBar.style.width = '100%';
                if (percentSpan) percentSpan.textContent = '100%';
                
                // Make sure all logs in this step are marked green check
                if (consoleLogs) {
                    step.aiActions.forEach((_, j) => {
                        const line = consoleLogs.querySelector(`[data-action-id="${j}"]`);
                        if (line) {
                            const icon = line.querySelector('i');
                            if (icon) icon.className = 'fas fa-check-circle text-emerald-400';
                        }
                    });
                }
            }
            
            // All steps completed - transition to the final synchronization visual
            updateTimelineStatus(guidedSteps.length, true);
            
            if (stepContentDiv) {
                // Animate out previous
                const oldContent = stepContentDiv.querySelector('.step-content-enter');
                if (oldContent) {
                    oldContent.classList.add('step-content-exit');
                    await new Promise(r => setTimeout(r, 250));
                }
                
                // Final verification loader state
                stepContentDiv.innerHTML = `
                    <div class="step-content-enter text-center py-10 flex flex-col items-center justify-center h-full">
                        <div class="holo-container mb-6">
                            <div class="holo-ring"></div>
                            <div class="holo-ring-inner"></div>
                            <div class="holo-brain">
                                <i class="fas fa-sync fa-spin"></i>
                            </div>
                        </div>
                        <h3 class="text-xl md:text-2xl font-black text-slate-900">Synchronizing Job Listings</h3>
                        <p class="text-slate-500 font-medium mt-2 max-w-sm">Finalizing transmission and securing listing endpoints with job boards...</p>
                    </div>
                `;
            }
            
            // Wait brief moment, then check background promise status
            try {
                const data = await publishPromise;
                
                // Successfully received response
                await new Promise(r => setTimeout(r, 1200));
                
                // Show stunning success animation in the content area
                if (stepContentDiv && data.success === true) {
                    const oldContent = stepContentDiv.querySelector('.step-content-enter');
                    if (oldContent) {
                        oldContent.classList.add('step-content-exit');
                        await new Promise(r => setTimeout(r, 250));
                    }
                    
                    stepContentDiv.innerHTML = `
                        <div class="step-content-enter text-center py-10 flex flex-col items-center justify-center h-full">
                            <div class="w-20 h-20 mx-auto rounded-full bg-green-500/10 flex items-center justify-center mb-6 border border-green-500/30 shadow-[0_0_20px_rgba(16,185,129,0.2)]">
                                <i class="fas fa-check text-4xl text-green-500 animate-bounce"></i>
                            </div>
                            <h3 class="text-2xl font-black text-slate-900">Successfully Broadcasted!</h3>
                            <p class="text-slate-500 font-medium mt-2 max-w-sm">HIRELOCK Orchestrator completed the job board distribution pipeline successfully.</p>
                        </div>
                    `;
                    
                    await new Promise(r => setTimeout(r, 1000));
                }
                
                // Close modal
                const modal = document.getElementById('publishingModal');
                if (modal) {
                    modal.classList.remove('show');
                    await new Promise(r => setTimeout(r, 300));
                    modal.classList.add('hidden');
                }
                
                // Show the SweetAlert
                if (data.success === true) {
                    Swal.fire({
                        icon: 'success',
                        title: '🎉 Job Published!',
                        text: 'Your job is now live on selected platforms.',
                        confirmButtonText: 'Go to Job List',
                        confirmButtonColor: '#2563eb'
                    }).then(() => {
                        window.location.href = 'job_postings.php';
                    });
                } else if (data.failed && data.failed.length > 0) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Job Published with Warnings',
                        html: `
                        <p>Your job is live.</p>
                        <p class="mt-2 text-sm text-slate-600">
                            Failed platforms: <strong>${data.failed.join(', ')}</strong>
                        </p>
                        `,
                        confirmButtonText: 'Go to Job List',
                        confirmButtonColor: '#2563eb'
                    }).then(() => {
                        window.location.href = 'job_postings.php';
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Publishing Failed',
                        text: data.message || 'Could not publish job. Please try again.',
                        confirmButtonColor: '#2563eb'
                    });
                    publishBtn.disabled = false;
                    publishBtn.classList.remove('opacity-60', 'cursor-not-allowed');
                }
                
            } catch (err) {
                console.error("Publish Promise Failed:", err);
                const modal = document.getElementById('publishingModal');
                if (modal) {
                    modal.classList.remove('show');
                    await new Promise(r => setTimeout(r, 300));
                    modal.classList.add('hidden');
                }
                
                Swal.fire({
                    icon: 'error',
                    title: 'Publishing Error',
                    text: 'Unable to publish listings. Server or network issue.',
                    confirmButtonColor: '#2563eb'
                });
                publishBtn.disabled = false;
                publishBtn.classList.remove('opacity-60', 'cursor-not-allowed');
            }
        }
    </script>

    <!-- Custom CSS Styles for Premium Modal Popup -->
    <style>
        /* Modal backdrop & container styling */
        #publishingModal {
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s ease, visibility 0.3s ease;
        }
        #publishingModal.show {
            opacity: 1;
            visibility: visible;
        }
        .modal-container {
            transform: scale(0.95);
            opacity: 0;
            transition: transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1), opacity 0.3s ease;
        }
        #publishingModal.show .modal-container {
            transform: scale(1);
            opacity: 1;
        }

        /* Left timeline dynamic connectors */
        #stepTimeline {
            position: relative;
            height: fit-content;
        }
        .timeline-track-bg {
            position: absolute;
            left: 31px;
            width: 3px;
            background: #f1f5f9;
            z-index: 0;
            border-radius: 9px;
        }
        .timeline-track-fill {
            position: absolute;
            left: 31px;
            width: 3px;
            background: linear-gradient(to bottom, #3b82f6, #8b5cf6, #10b981);
            z-index: 1;
            border-radius: 9px;
            transition: height 0.4s ease;
            height: 0px;
        }

        /* Step timeline items */
        .step-timeline-item {
            position: relative;
            z-index: 2;
            transition: all 0.4s cubic-bezier(0.25, 1, 0.5, 1);
            border: 1px solid transparent;
        }
        .step-timeline-item.active {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.05), rgba(255, 255, 255, 0.9));
            border: 1px solid rgba(59, 130, 246, 0.15);
            box-shadow: 0 10px 25px -5px rgba(59, 130, 246, 0.08), 0 8px 10px -6px rgba(59, 130, 246, 0.03);
            transform: translateX(4px);
        }
        .step-timeline-item.completed {
            background: rgba(248, 250, 252, 0.6);
            border: 1px solid rgba(241, 245, 249, 0.8);
        }
        .step-timeline-item.pending {
            opacity: 0.45;
            filter: grayscale(40%);
        }

        /* Icon wraps */
        .step-icon-wrap {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: white;
            border: 2px solid #e2e8f0;
            color: #94a3b8;
            transition: all 0.3s ease;
            z-index: 3;
        }
        .step-timeline-item.active .step-icon-wrap {
            border-color: #3b82f6;
            background: #3b82f6;
            color: white;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.15), 0 4px 10px rgba(59, 130, 246, 0.3);
        }
        .step-timeline-item.completed .step-icon-wrap {
            border-color: #10b981;
            background: #10b981;
            color: white;
            box-shadow: 0 4px 10px rgba(16, 185, 129, 0.2);
        }

        /* Holographic center AI graphics */
        .holo-container {
            position: relative;
            width: 100px;
            height: 100px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .holo-ring {
            position: absolute;
            inset: 0;
            border: 2px dashed rgba(59, 130, 246, 0.4);
            border-radius: 50%;
            animation: rotateRing 10s linear infinite;
        }
        .holo-ring-inner {
            position: absolute;
            inset: 12px;
            border: 2px dotted rgba(139, 92, 246, 0.5);
            border-radius: 50%;
            animation: rotateRingReverse 8s linear infinite;
        }
        .holo-brain {
            position: absolute;
            inset: 24px;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.15) 0%, transparent 70%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #3b82f6;
            font-size: 26px;
            animation: pulseBrain 2s ease-in-out infinite;
        }
        @keyframes rotateRing {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        @keyframes rotateRingReverse {
            0% { transform: rotate(360deg); }
            100% { transform: rotate(0deg); }
        }
        @keyframes pulseBrain {
            0%, 100% { transform: scale(1); filter: drop-shadow(0 0 5px rgba(59, 130, 246, 0.5)); }
            50% { transform: scale(1.15); filter: drop-shadow(0 0 15px rgba(59, 130, 246, 0.8)); }
        }

        /* AI Log Terminal */
        .ai-console {
            background: #0b0f19;
            border: 1px solid rgba(51, 65, 85, 0.6);
            border-radius: 12px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Courier New", monospace;
            box-shadow: inset 0 2px 10px rgba(0,0,0,0.9);
        }
        .console-line {
            display: flex;
            align-items: center;
            gap: 10px;
            opacity: 0;
            transform: translateY(4px);
            animation: consoleLineIn 0.35s forwards ease-out;
        }
        @keyframes consoleLineIn {
            to { opacity: 1; transform: translateY(0); }
        }

        /* Progress bar shimmers */
        .progress-bar-shimmer {
            background: linear-gradient(90deg, #2563eb, #8b5cf6, #10b981, #2563eb);
            background-size: 200% 100%;
            animation: shimmerProgress 2s infinite linear;
            box-shadow: 0 0 10px rgba(99, 102, 241, 0.5);
        }
        @keyframes shimmerProgress {
            0% { background-position: 0% 0%; }
            100% { background-position: -200% 0%; }
        }

        /* Transitions */
        .step-content-enter {
            animation: slideInRight 0.4s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }
        .step-content-exit {
            animation: slideOutLeft 0.25s ease-in forwards;
        }
        @keyframes slideInRight {
            from { opacity: 0; transform: translateX(20px); }
            to { opacity: 1; transform: translateX(0); }
        }
        @keyframes slideOutLeft {
            from { opacity: 1; transform: translateX(0); }
            to { opacity: 0; transform: translateX(-20px); }
        }
    </style>

    <!-- NEW GUIDED MODAL (Rich, 4 steps, 15s each) -->
    <div id="publishingModal" class="fixed inset-0 z-[9999] bg-slate-950/80 backdrop-blur-sm flex items-center justify-center p-4 hidden select-none">
        <div class="modal-container w-full max-w-4xl bg-white rounded-3xl shadow-2xl overflow-hidden border border-slate-100 flex flex-col">
            <!-- Header -->
            <div class="bg-gradient-to-r from-blue-50/50 to-indigo-50/50 px-6 py-5 border-b border-slate-100 flex items-center justify-between">
                <div class="flex items-center gap-3.5">
                    <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-600 flex items-center justify-center shadow-md shadow-blue-500/20">
                        <i class="fas fa-robot text-white text-base"></i>
                    </div>
                    <div>
                        <h3 class="text-lg md:text-xl font-black text-slate-900 leading-tight">AI Publishing Orchestrator</h3>
                        <p class="text-xs text-slate-500 font-semibold mt-0.5">HIRELOCK intelligent multi-platform job distribution</p>
                    </div>
                </div>
                <div class="hidden sm:flex items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[10px] font-bold tracking-wider uppercase bg-blue-500/10 text-blue-600 border border-blue-500/20">
                        <span class="w-1.5 h-1.5 bg-blue-500 rounded-full animate-ping"></span> Live simulation
                    </span>
                </div>
            </div>

            <!-- Layout -->
            <div class="flex flex-col md:flex-row flex-1 min-h-[460px]">
                <!-- Left Sidebar timeline -->
                <div class="md:w-80 bg-slate-50/50 p-6 border-r border-slate-100 space-y-4 flex flex-col justify-start">
                    <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1 pl-2">Workflow steps</div>
                    <div id="stepTimeline" class="space-y-2 relative">
                        <!-- Dynamic timeline steps loaded here -->
                    </div>
                </div>

                <!-- Right showcase dynamic area -->
                <div class="flex-1 p-6 md:p-8 bg-white flex flex-col justify-between" id="stepDynamicContent">
                    <!-- Content filled via JavaScript -->
                </div>
            </div>

            <!-- Footer platform tags -->
            <div class="bg-slate-50 px-6 py-4 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center gap-3 text-xs text-slate-500">
                <div class="flex items-center gap-2 flex-wrap" id="modalPlatformPills">
                    <!-- Pills filled via submit trigger -->
                </div>
                <div class="flex items-center gap-1.5 font-semibold text-[11px] text-slate-400">
                    <i class="fas fa-microchip text-xs"></i> AI simulated workflow
                </div>
            </div>
        </div>
    </div>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
