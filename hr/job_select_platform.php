<?php
session_start();
require '../db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

if (!isset($_GET['job_id'])) {
    die("Job ID missing.");
}

$job_id = (int) $_GET['job_id'];
$company_id = $_SESSION['company_id'];

// Fetch job details
$stmt = $conn->prepare("
    SELECT 
        jp.job_title,
        jp.job_description,
        jp.skills,
        jp.job_type,
        jp.state,
        jp.city,
        jp.company_email,
        jp.salary_range,
        jp.apply_url,
        jp.status,
        c.company_name,
        c.website
    FROM job_postings jp
    LEFT JOIN companies c ON jp.company_id = c.id
    WHERE jp.id = ? AND jp.company_id = ?
");
$stmt->bind_param("ii", $job_id, $company_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Job not found or access denied.");
}

$job = $result->fetch_assoc();
$skills = !empty($job['skills']) ? explode(',', $job['skills']) : [];
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Confirm & Publish Job | HIRELOCK</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/landing.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    
<!-- ========== REPLACE THE EXISTING <style> SECTION WITH THIS ========== -->
<style>
    /* Modal base */
    .publish-swal-popup {
        border-radius: 32px !important;
        padding: 0 !important;
        overflow: hidden;
        width: min(1000px, calc(100vw - 28px)) !important;
        background: transparent !important;
        box-shadow: 0 32px 70px rgba(0, 0, 0, 0.25);
    }

    /* Modal inner layout */
    .publish-modal {
        background: #ffffff;
        border-radius: 32px;
        overflow: hidden;
    }

    .publish-shell {
        display: flex;
        flex-direction: row;
        min-height: 560px;
    }

    /* Left timeline */
    .publish-timeline {
        width: 280px;
        background: #f8fafc;
        padding: 28px 20px;
        border-right: 1px solid #eef2f6;
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    .publish-step-item {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        padding: 12px 16px;
        border-radius: 20px;
        transition: all 0.3s ease;
        opacity: 0.7;
    }

    .publish-step-item.active {
        background: linear-gradient(135deg, #f0f4fe, #ffffff);
        box-shadow: 0 8px 20px rgba(37, 99, 235, 0.08);
        opacity: 1;
        transform: translateX(4px);
        border-left: 3px solid #3b82f6;
    }

    .publish-step-item.completed {
        opacity: 1;
        background: #ffffff;
    }

    .publish-step-item.pending {
        opacity: 0.5;
        filter: grayscale(0.1);
    }

    .step-icon-circle {
        width: 42px;
        height: 42px;
        border-radius: 30px;
        background: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        font-weight: 700;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
        transition: all 0.2s;
    }

    .publish-step-item.active .step-icon-circle {
        background: #3b82f6;
        color: white;
        box-shadow: 0 6px 14px rgba(59,130,246,0.3);
        transform: scale(1.05);
    }

    .publish-step-item.completed .step-icon-circle {
        background: #10b981;
        color: white;
    }

    .step-text h4 {
        font-size: 1rem;
        font-weight: 700;
        margin: 0;
        color: #0f172a;
    }

    .step-text p {
        font-size: 0.75rem;
        color: #475569;
        margin: 4px 0 0;
    }

    /* Right content panel */
    .publish-content {
        flex: 1;
        padding: 32px 28px;
        background: white;
        position: relative;
        overflow: hidden;
    }

    .publish-hero-icon {
        width: 64px;
        height: 64px;
        background: linear-gradient(145deg, #eef2ff, #ffffff);
        border-radius: 24px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 28px;
        color: #3b82f6;
        margin-bottom: 24px;
        box-shadow: 0 10px 20px rgba(0, 0, 0, 0.05);
    }

    .publish-step-badge {
        display: inline-block;
        background: #eef2ff;
        padding: 4px 12px;
        border-radius: 50px;
        font-size: 0.7rem;
        font-weight: 800;
        letter-spacing: 1px;
        color: #2563eb;
        margin-bottom: 16px;
    }

    .publish-title {
        font-size: 1.8rem;
        font-weight: 800;
        margin-bottom: 12px;
        color: #0f172a;
    }

    .publish-desc {
        color: #334155;
        line-height: 1.5;
        margin-bottom: 28px;
    }

    .ai-panel {
        background: #f1f5f9;
        border-radius: 24px;
        padding: 20px;
        margin: 20px 0;
    }

    .ai-line {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 8px 0;
        font-size: 0.9rem;
        color: #0f172a;
        border-bottom: 1px solid #e2e8f0;
    }

    .ai-line i {
        color: #3b82f6;
        width: 20px;
    }

    .progress-track {
        background: #e2e8f0;
        border-radius: 40px;
        height: 8px;
        margin: 16px 0;
        overflow: hidden;
    }

    .progress-fill {
        background: linear-gradient(90deg, #2563eb, #8b5cf6, #10b981);
        width: 0%;
        height: 100%;
        border-radius: 40px;
        transition: width 0.1s linear;
        box-shadow: 0 0 10px rgba(99, 102, 241, 0.5);
    }

    .countdown-row {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        margin-top: 12px;
    }

    .countdown-number {
        font-size: 2rem;
        font-weight: 800;
        font-family: monospace;
        color: #1e293b;
    }

    /* Animations */
    .stage-enter {
        animation: slideUpFade 0.45s cubic-bezier(0.2, 0.9, 0.4, 1.1) forwards;
    }

    .stage-exit {
        animation: slideDownFade 0.3s ease forwards;
    }

    @keyframes slideUpFade {
        from {
            opacity: 0;
            transform: translateY(24px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes slideDownFade {
        from {
            opacity: 1;
            transform: translateY(0);
        }
        to {
            opacity: 0;
            transform: translateY(-20px);
        }
    }

    @media (max-width: 720px) {
        .publish-shell {
            flex-direction: column;
        }
        .publish-timeline {
            width: 100%;
            flex-direction: row;
            overflow-x: auto;
            border-right: 0;
            border-bottom: 1px solid #eef2f6;
            padding: 16px;
        }
        .publish-step-item {
            min-width: 140px;
        }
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

        <!-- Creation Flow -->
        <div id="dashboardContent" class="p-6 lg:p-8">
            <!-- Header with Steps -->
            <div class="glass-card p-6 mb-8 bg-gradient-to-r from-blue-50/50 to-indigo-50/50">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                    <div>
                        <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mb-2">
                            Publish <span class="gradient-text">Job</span>
                        </h1>
                        <p class="text-slate-600">Final step: Review & distribute your job posting</p>
                    </div>
                    
                    <div class="flex items-center">
                        <div class="flex items-center">
                            <div class="step-circle completed">
                                <i class="fas fa-check"></i>
                            </div>
                            <div class="text-xs text-slate-600 ml-2 mr-4">Create</div>
                            
                            <div class="w-8 h-0.5 bg-gradient-to-r from-blue-500 to-blue-400"></div>
                            
                            <div class="step-circle completed">
                                <i class="fas fa-check"></i>
                            </div>
                            <div class="text-xs text-slate-600 ml-2 mr-4">Details</div>
                            
                            <div class="w-8 h-0.5 bg-gradient-to-r from-blue-500 to-blue-400"></div>
                            
                            <div class="step-circle active">
                                3
                            </div>
                            <div class="text-xs font-medium text-blue-600 ml-2">Publish</div>
                        </div>
                    </div>
                </div>
            </div>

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
                    <a href="job_edit.php?job_id=<?= $job_id ?>" 
                       class="px-4 py-2 border border-slate-300 text-slate-700 rounded-xl font-medium hover:bg-slate-50 transition-all duration-300 flex items-center">
                        <i class="fas fa-edit mr-2"></i> Edit Job
                    </a>
                </div>
                
                <!-- Job Details Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="bg-white p-4 rounded-xl border border-slate-100">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center">
                                <i class="fas fa-user-tag text-blue-600"></i>
                            </div>
                            <div>
                                <p class="text-sm text-slate-500">Job Type</p>
                                <p class="font-medium text-slate-900"><?= htmlspecialchars($job['job_type']) ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white p-4 rounded-xl border border-slate-100">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 rounded-lg bg-green-50 flex items-center justify-center">
                                <i class="fas fa-map-marker-alt text-green-600"></i>
                            </div>
                            <div>
                                <p class="text-sm text-slate-500">Location</p>
                                <p class="font-medium text-slate-900">
                                    <?= htmlspecialchars($job['city'] ?: '—') ?>, 
                                    <?= htmlspecialchars($job['state']) ?>
                                </p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white p-4 rounded-xl border border-slate-100">
                        <div class="flex items-center gap-3 mb-3">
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
                    
                    <div class="bg-white p-4 rounded-xl border border-slate-100">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 rounded-lg bg-purple-50 flex items-center justify-center">
                                <i class="fas fa-envelope text-purple-600"></i>
                            </div>
                            <div>
                                <p class="text-sm text-slate-500">Contact Email</p>
                                <p class="font-medium text-slate-900"><?= htmlspecialchars($job['company_email']) ?></p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Skills Tags -->
                <div class="mb-6">
                    <p class="text-sm font-medium text-slate-700 mb-3">Required Skills</p>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($skills as $skill): ?>
                            <span class="px-4 py-2 bg-gradient-to-r from-blue-100 to-blue-50 text-blue-700 rounded-full text-sm font-medium border border-blue-200">
                                <?= htmlspecialchars(trim($skill)) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Application URL -->
                <div class="bg-gradient-to-r from-green-50 to-emerald-50 p-4 rounded-xl border border-green-100">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center">
                                <i class="fas fa-link text-green-600"></i>
                            </div>
                            <div>
                                <p class="font-medium text-slate-900">HIRELOCK Application Portal</p>
                                <p class="text-sm text-slate-600">All applications will be managed through our system</p>
                            </div>
                        </div>
                        <?php if (!empty($job['apply_url'])): ?>
                            <a href="<?= htmlspecialchars($job['apply_url']) ?>" 
                               target="_blank"
                               class="apply-url-badge hover:shadow-md transition-all">
                                <i class="fas fa-external-link-alt"></i>
                                View Application Page
                            </a>
                        <?php endif; ?>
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
                
                <form method="POST" action="job_publish.php" id="publishForm">
                    <input type="hidden" name="job_id" value="<?= $job_id ?>">
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8" id="platformsContainer">
                        <!-- Platform Card 1 -->
                        <label class="platform-card">
                            <input type="checkbox" name="platforms[]" value="jobisite" class="sr-only platform-checkbox" data-platform="jobisite">
                            <div class="bg-white p-6 rounded-xl border-2 border-slate-200 hover:border-blue-300 transition-all h-full">
                                <div class="platform-logo bg-gradient-to-br from-blue-100 to-blue-200">
                                    <i class="fas fa-globe-asia text-blue-600 text-2xl"></i>
                                </div>
                                <h4 class="font-bold text-slate-900 mb-2">Jobisite</h4>
                                <p class="text-sm text-slate-600 mb-4">
                                    Popular Malaysian job portal with strong local reach
                                </p>
                                <div class="flex items-center justify-between">
                                    <span class="pricing-badge">Free</span>
                                    <span class="estimated-applicants">
                                        <i class="fas fa-users"></i> 50-100
                                    </span>
                                </div>
                                <div class="mt-4 pt-4 border-t border-slate-100">
                                    <div class="flex items-center gap-2 text-sm text-slate-500">
                                        <i class="fas fa-bolt text-blue-500"></i>
                                        <span>Automated via Selenium</span>
                                    </div>
                                </div>
                            </div>
                        </label>
                        
                        <!-- Platform Card 2 (Coming Soon) -->
                        <div class="platform-card opacity-70 cursor-not-allowed">
                            <div class="bg-white p-6 rounded-xl border-2 border-slate-200 h-full relative">
                                <div class="absolute top-4 right-4">
                                    <span class="px-3 py-1 bg-slate-100 text-slate-600 rounded-full text-xs font-medium">
                                        Coming Soon
                                    </span>
                                </div>
                                <div class="platform-logo bg-gradient-to-br from-slate-100 to-slate-200">
                                    <i class="fas fa-search text-slate-400 text-2xl"></i>
                                </div>
                                <h4 class="font-bold text-slate-900 mb-2">LinkedIn</h4>
                                <p class="text-sm text-slate-600 mb-4">
                                    Network with premium candidate pool
                                </p>
                                <div class="flex items-center justify-between">
                                    <span class="px-3 py-1 bg-slate-100 text-slate-600 rounded-full text-xs font-medium">
                                        Premium
                                    </span>
                                    <span class="text-sm text-slate-500">
                                        <i class="fas fa-users"></i> 100-200
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Platform Card 3 (Coming Soon) -->
                        <div class="platform-card opacity-70 cursor-not-allowed">
                            <div class="bg-white p-6 rounded-xl border-2 border-slate-200 h-full relative">
                                <div class="absolute top-4 right-4">
                                    <span class="px-3 py-1 bg-slate-100 text-slate-600 rounded-full text-xs font-medium">
                                        Coming Soon
                                    </span>
                                </div>
                                <div class="platform-logo bg-gradient-to-br from-slate-100 to-slate-200">
                                    <i class="fas fa-briefcase text-slate-400 text-2xl"></i>
                                </div>
                                <h4 class="font-bold text-slate-900 mb-2">Indeed</h4>
                                <p class="text-sm text-slate-600 mb-4">
                                    Global job search engine with massive reach
                                </p>
                                <div class="flex items-center justify-between">
                                    <span class="px-3 py-1 bg-slate-100 text-slate-600 rounded-full text-xs font-medium">
                                        Contact Sales
                                    </span>
                                    <span class="text-sm text-slate-500">
                                        <i class="fas fa-users"></i> 150-300
                                    </span>
                                </div>
                            </div>
                        </div>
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
                                <p class="text-sm text-slate-500">No charges for Jobisite posting</p>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-4">
                            <a href="job_postings.php" 
                               class="px-6 py-3 border-2 border-slate-300 text-slate-700 rounded-xl font-medium hover:bg-slate-50 hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
                                <i class="fas fa-times mr-2"></i> Cancel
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
                        <div id="publishProgress" class="hidden mt-6">
                            <div class="mb-2 text-sm font-medium text-slate-700" id="progressText">
                                Preparing job...
                            </div>
                            <div class="w-full bg-slate-200 rounded-full h-3 overflow-hidden">
                                <div id="progressBar"
                                    class="h-3 bg-gradient-to-r from-blue-500 to-indigo-600 transition-all duration-500"
                                    style="width: 0%">
                                </div>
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
                        
                        <div class="flex items-center gap-4 p-3 rounded-lg bg-slate-50/50">
                            <div class="w-8 h-8 rounded-full bg-gradient-to-br from-purple-100 to-purple-200 flex items-center justify-center">
                                <i class="fas fa-chart-line text-purple-600 text-sm"></i>
                            </div>
                            <div class="flex-1">
                                <p class="font-medium text-slate-900">Peak Applications</p>
                                <p class="text-sm text-slate-600">Most applications in first week</p>
                            </div>
                            <span class="text-xs font-medium text-slate-500">3-7 days</span>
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
                        
                        <div class="grid grid-cols-3 gap-3">
                            <div class="text-center p-3 bg-white/50 rounded-lg">
                                <div class="text-2xl font-bold text-slate-900">1K+</div>
                                <div class="text-xs text-slate-600">Daily Views</div>
                            </div>
                            <div class="text-center p-3 bg-white/50 rounded-lg">
                                <div class="text-2xl font-bold text-slate-900">50+</div>
                                <div class="text-xs text-slate-600">Avg. Applicants</div>
                            </div>
                            <div class="text-center p-3 bg-white/50 rounded-lg">
                                <div class="text-2xl font-bold text-slate-900">24h</div>
                                <div class="text-xs text-slate-600">First Review</div>
                            </div>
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

        function updatePublishButton() {
            const checked = document.querySelectorAll('.platform-checkbox:checked');
            const button = document.getElementById('publishButton');
            const buttonText = document.getElementById('buttonText');
            
            if (checked.length > 0) {
                button.disabled = false;
                buttonText.textContent = `Publish to ${checked.length} Platform${checked.length > 1 ? 's' : ''}`;
            } else {
                button.disabled = true;
                buttonText.textContent = 'Select at least one platform';
            }
        }

        let guidedPublishStepDuration = 10000;
        let guidedPublishSteps = [];

        function initGuidedPublishSteps(platforms) {
            const platformNames = platforms.map(p => p === 'jobisite' ? 'Jobisite' : 'Post Job Free');
            const platformStr = platformNames.join(' & ');

            guidedPublishStepDuration = (platforms.length === 2) ? 40000 : 20000; // 40s per step for 2 platforms, 20s per step for 1 platform

            guidedPublishSteps = [
                {
                    stage: 1,
                    icon: 'fa-clipboard-check',
                    meta: 'STEP 1 / 5',
                    shortTitle: 'Requisition Check',
                    title: `AI validates job requisition for ${platformStr}`,
                    detail: `The AI reviews job title, skill tags, location, salary visibility and application route for ${platformStr} compatibility.`,
                    lines: [
                        'Reads mandatory HR fields and job ownership',
                        'Checks skill tags and candidate-facing clarity',
                        `Prepares the posting packet for ${platformStr}`
                    ]
                },
                {
                    stage: 2,
                    icon: 'fa-shield-halved',
                    meta: 'STEP 2 / 5',
                    shortTitle: 'Secure Access',
                    title: `Preparing secure access to ${platformStr}`,
                    detail: `The AI opens the saved publishing channel and prepares the authentication session for ${platformStr}.`,
                    lines: [
                        `Loads the company ${platformStr} profile`,
                        'Prepares protected platform credentials',
                        `Checks selected boards can receive this listing`
                    ]
                },
                {
                    stage: 3,
                    icon: 'fa-wand-magic-sparkles',
                    meta: 'STEP 3 / 5',
                    shortTitle: 'Field Mapping',
                    title: `Mapping job details to ${platformStr} fields`,
                    detail: `The AI translates HIRELOCK fields into platform-ready sections for ${platformStr}.`,
                    lines: [
                        'Maps location, contact email and application URL',
                        'Formats requirements into candidate-friendly blocks',
                        'Keeps the application funnel inside HIRELOCK'
                    ]
                },
                {
                    stage: 4,
                    icon: 'fa-paper-plane',
                    meta: 'STEP 4 / 5',
                    shortTitle: 'Board Submission',
                    title: `Submitting listing to ${platformStr}`,
                    detail: `The AI sends the approved posting package to ${platformStr} and waits for the external response.`,
                    lines: [
                        'Posts title, description and required skills',
                        'Attaches the HIRELOCK apply route',
                        `Monitors the ${platformStr} response window`
                    ]
                },
                {
                    stage: 5,
                    icon: 'fa-chart-line',
                    meta: 'STEP 5 / 5',
                    shortTitle: 'Tracking Active',
                    title: `Activating candidate tracking for ${platformStr}`,
                    detail: `The AI completes internal activation so new applicants from ${platformStr} route back into HIRELOCK.`,
                    lines: [
                        `Marks the job as active in HIRELOCK`,
                        `Connects candidate tracking to the ${platformStr} post`,
                        'Prepares HR dashboard visibility for applications'
                    ]
                }
            ];
        }

        function guidedPlatformLabel(value) {
            const names = {
                jobisite: 'Jobisite',
                postjobfree: 'Post Job Free'
            };

            return names[value] || value.replace(/[-_]/g, ' ').replace(/\b\w/g, char => char.toUpperCase());
        }

        // ========== REPLACE THE FOLLOWING FUNCTIONS INSIDE YOUR SCRIPT TAG ==========

// Updated rendering of the whole modal (left timeline + right content shell)
function renderGuidedPublishModal(platforms) {
    const platformPills = platforms.map(name => `
        <span class="inline-flex items-center gap-1 bg-blue-50 text-blue-700 text-xs font-semibold px-3 py-1 rounded-full">
            <i class="fas fa-share-alt text-[10px]"></i> ${name}
        </span>
    `).join('');

    // Build left timeline items dynamically from guidedPublishSteps
    let timelineHtml = '';
    guidedPublishSteps.forEach((step, idx) => {
        const stepNumber = idx + 1;
        timelineHtml += `
            <div class="publish-step-item" data-guided-step="${step.stage}" data-step-index="${idx}">
                <div class="step-icon-circle">
                    <i class="fas ${step.icon} step-icon-default"></i>
                    <span class="step-number-default" style="display:none;">${stepNumber}</span>
                </div>
                <div class="step-text">
                    <h4>${step.shortTitle}</h4>
                    <p>${step.meta}</p>
                </div>
            </div>
        `;
    });

    return `
        <div class="publish-modal">
            <div class="publish-shell">
                <div class="publish-timeline">
                    ${timelineHtml}
                </div>
                <div class="publish-content" id="guidedPublishStageContent">
                    <!-- dynamic content will be injected here -->
                </div>
            </div>
            <div class="px-6 pb-5 pt-2 border-t border-slate-100 text-xs text-slate-400 flex justify-between items-center">
                <div class="flex gap-2">${platformPills}</div>
                <div><i class="fas fa-microchip mr-1"></i> AI orchestrated workflow · ${Math.round(guidedPublishStepDuration / 1000)}s per step</div>
            </div>
        </div>
    `;
}

// Renders the active step's right panel with rich UI + countdown/progress
function renderGuidedActiveStage(step, secondsRemaining, progressPercent = 0) {
    const bulletLines = step.lines.map(line => `
        <div class="ai-line">
            <i class="fas fa-arrow-right"></i>
            <span>${line}</span>
        </div>
    `).join('');

    return `
        <div class="stage-enter" id="activeStageContainer">
            <div class="publish-hero-icon">
                <i class="fas ${step.icon}"></i>
            </div>
            <div class="publish-step-badge">${step.meta}</div>
            <div class="publish-title">${step.title}</div>
            <div class="publish-desc">${step.detail}</div>

            <div class="ai-panel">
                <div class="text-xs font-black uppercase tracking-wider text-slate-500 mb-2 flex items-center gap-2">
                    <i class="fas fa-brain text-blue-500"></i> AI currently doing
                </div>
                ${bulletLines}
            </div>

            <div>
                <div class="flex justify-between text-sm font-medium mb-1">
                    <span>Simulated progress</span>
                    <span id="guidedPublishPercent">${Math.round(progressPercent)}%</span>
                </div>
                <div class="progress-track">
                    <div id="guidedPublishBar" class="progress-fill" style="width: ${progressPercent}%;"></div>
                </div>
                <div class="countdown-row">
                    <span class="text-slate-500 text-sm"><i class="far fa-clock"></i> Next step in</span>
                    <span id="guidedPublishCountdown" class="countdown-number">${secondsRemaining}s</span>
                </div>
            </div>
        </div>
    `;
}

// Update left step status (active/completed/pending) based on current step index and fill progress bar
function setGuidedPublishState(activeIndex, stepProgress) {
    const totalSteps = guidedPublishSteps.length;
    for (let i = 0; i < totalSteps; i++) {
        const stepDiv = document.querySelector(`.publish-step-item[data-step-index="${i}"]`);
        if (!stepDiv) continue;
        const iconDiv = stepDiv.querySelector('.step-icon-circle');
        const iconElem = iconDiv?.querySelector('.step-icon-default');
        const numberSpan = iconDiv?.querySelector('.step-number-default');
        
        if (i < activeIndex) {
            // completed
            stepDiv.classList.add('completed');
            stepDiv.classList.remove('active', 'pending');
            if (iconElem) {
                iconElem.style.display = 'none';
                if (numberSpan) numberSpan.style.display = 'none';
                const checkSpan = document.createElement('i');
                checkSpan.className = 'fas fa-check';
                checkSpan.style.fontSize = '18px';
                if (!iconDiv.querySelector('.completed-check')) {
                    const oldCheck = iconDiv.querySelector('.completed-check');
                    if(oldCheck) oldCheck.remove();
                    iconDiv.appendChild(checkSpan);
                    checkSpan.classList.add('completed-check');
                }
            }
        } else if (i === activeIndex) {
            // active
            stepDiv.classList.add('active');
            stepDiv.classList.remove('completed', 'pending');
            if (iconElem) {
                iconElem.style.display = 'flex';
                if (numberSpan) numberSpan.style.display = 'none';
                const oldCheck = iconDiv.querySelector('.completed-check');
                if(oldCheck) oldCheck.remove();
            }
        } else {
            // pending
            stepDiv.classList.add('pending');
            stepDiv.classList.remove('active', 'completed');
            if (iconElem) {
                iconElem.style.display = 'flex';
                if (numberSpan) numberSpan.style.display = 'none';
                const oldCheck = iconDiv.querySelector('.completed-check');
                if(oldCheck) oldCheck.remove();
            }
        }
    }

    // update progress bar and percentage inside right panel if visible
    const bar = document.getElementById('guidedPublishBar');
    const percentSpan = document.getElementById('guidedPublishPercent');
    if (bar) bar.style.width = stepProgress + '%';
    if (percentSpan) percentSpan.textContent = Math.round(stepProgress) + '%';
}

// Animation loop with 10s per step
async function runGuidedPublishAnimation() {
    for (let index = 0; index < guidedPublishSteps.length; index++) {
        const step = guidedPublishSteps[index];
        const contentContainer = document.getElementById('guidedPublishStageContent');
        
        // animate exit of previous content (except first)
        if (index > 0 && contentContainer) {
            const currentDiv = contentContainer.querySelector('#activeStageContainer');
            if (currentDiv) {
                currentDiv.classList.remove('stage-enter');
                currentDiv.classList.add('stage-exit');
                await guidedSleep(280);
                currentDiv.remove();
            }
        }
        
        // render new active stage
        if (contentContainer) {
            const initialProgress = 0;
            const secondsTotal = Math.ceil(guidedPublishStepDuration / 1000);
            contentContainer.innerHTML = renderGuidedActiveStage(step, secondsTotal, initialProgress);
        }
        
        const startedAt = Date.now();
        let elapsed = 0;
        
        while (elapsed < guidedPublishStepDuration) {
            elapsed = Date.now() - startedAt;
            const progress = Math.min(100, (elapsed / guidedPublishStepDuration) * 100);
            const secondsRemaining = Math.max(0, Math.ceil((guidedPublishStepDuration - elapsed) / 1000));
            const countdownSpan = document.getElementById('guidedPublishCountdown');
            if (countdownSpan) countdownSpan.textContent = `${secondsRemaining}s`;
            setGuidedPublishState(index, progress);
            await guidedSleep(100);
        }
        
        setGuidedPublishState(index, 100);
    }
    // all steps finished, final completed state
    setGuidedPublishState(guidedPublishSteps.length, 100);
}

        document.getElementById('publishForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            const checked = Array.from(document.querySelectorAll('.platform-checkbox:checked'));
            if (checked.length === 0) {
                Swal.fire('Select Platform', 'Please select at least one platform', 'warning');
                return;
            }

            const button = document.getElementById('publishButton');
            const buttonText = document.getElementById('buttonText');
            const originalButtonText = buttonText.textContent;
            button.disabled = true;
            buttonText.textContent = 'Publishing in progress';

            const platformNames = checked.map(input => guidedPlatformLabel(input.value));
            const platforms = checked.map(input => input.value);
            initGuidedPublishSteps(platforms);
            const formData = new FormData(this);
            const publishRequest = fetch('job_publish.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .catch(() => ({
                success: false,
                message: 'The publishing request could not be completed. Please try again.'
            }));

            Swal.fire({
                html: renderGuidedPublishModal(platformNames),
                showConfirmButton: false,
                allowOutsideClick: false,
                allowEscapeKey: false,
                width: 920,
                customClass: {
                    popup: 'publish-swal-popup'
                },
                didOpen: () => {
                    setGuidedPublishState(0, 0);
                    const content = document.getElementById('guidedPublishStageContent');
                    if (content) {
                        content.innerHTML = renderGuidedActiveStage(guidedPublishSteps[0], Math.ceil(guidedPublishStepDuration / 1000));
                    }
                }
            });

            try {
                await runGuidedPublishAnimation();
                const data = await publishRequest;

                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Job Published',
                        text: 'Your job is live and candidate applications will route back into HIRELOCK.',
                        confirmButtonText: 'Back to Job List',
                        confirmButtonColor: '#10b981'
                    }).then(() => {
                        window.location.href = 'job_postings.php';
                    });
                } else {
                    button.disabled = false;
                    buttonText.textContent = originalButtonText;
                    Swal.fire({
                        icon: 'error',
                        title: 'Publishing Stopped',
                        text: data.message || 'The selected platform did not complete the posting workflow.',
                        confirmButtonColor: '#ef4444'
                    });
                }
            } catch (error) {
                button.disabled = false;
                buttonText.textContent = originalButtonText;
                Swal.fire({
                    icon: 'error',
                    title: 'Server Error',
                    text: 'The publishing request could not be completed. Please try again.',
                    confirmButtonColor: '#ef4444'
                });
            }
        }, true);



        // Add animation on load
        document.addEventListener('DOMContentLoaded', function() {
            // Animate cards in sequence
            const cards = document.querySelectorAll('.glass-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    card.style.transition = 'all 0.6s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, 100 * index);
            });

            // Update button initially
            updatePublishButton();
        });

        // Confetti animation on success (for demo)
        function showSuccessAnimation() {
            if (typeof confetti === 'function') {
                confetti({
                    particleCount: 100,
                    spread: 70,
                    origin: { y: 0.6 }
                });
            }
        }

        // Check if we have success message from previous page
        <?php if (isset($_SESSION['publish_success'])): ?>
        setTimeout(() => {
            showSuccessAnimation();
            Swal.fire({
                title: '🎉 Success!',
                html: `
                    <div class="text-center py-4">
                        <div class="w-20 h-20 mx-auto rounded-full bg-gradient-to-br from-green-100 to-emerald-100 flex items-center justify-center mb-4">
                            <i class="fas fa-check text-green-600 text-2xl"></i>
                        </div>
                        <h3 class="text-xl font-bold text-slate-900 mb-2">Job Published Successfully!</h3>
                        <p class="text-slate-600">Your job is now live and accepting applications.</p>
                    </div>
                `,
                icon: 'success',
                confirmButtonText: 'View Job Posting',
                confirmButtonColor: '#10b981',
                backdrop: 'rgba(16, 185, 129, 0.1)'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'job_postings.php';
                }
            });
        }, 1000);
        <?php unset($_SESSION['publish_success']); ?>
        <?php endif; ?>
    </script>
    
    <!-- Optional: Confetti library for celebration -->
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.5.1/dist/confetti.browser.min.js"></script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
