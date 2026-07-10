<?php
session_start();
require '../db_connect.php';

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

// Get company email for default value
$company_email = $conn->query("SELECT company_email FROM companies WHERE id = $company_id")->fetch_assoc()['email'] ?? '';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Create New Job | HIRELOCK</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/landing.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    
    <!-- Quill Editor CSS -->
    <link href="https://cdn.quilljs.com/1.3.7/quill.snow.css" rel="stylesheet">
    
    <style>
        .ql-container {
            font-family: inherit;
            font-size: 14px;
            border-bottom-left-radius: 0.75rem;
            border-bottom-right-radius: 0.75rem;
        }
        .ql-toolbar {
            border-top-left-radius: 0.75rem;
            border-top-right-radius: 0.75rem;
        }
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
                        Create <span class="gradient-text">New Job</span>
                    </h1>
                    <p class="text-slate-600">Fill in the details to create an attractive job posting for <?= htmlspecialchars($company_name) ?>.</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="job_postings.php" 
                       class="px-4 py-2.5 border border-slate-200 text-slate-700 rounded-xl font-medium hover:bg-slate-50 transition-all duration-300 flex items-center">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Jobs
                    </a>
                </div>
            </div>

            <!-- Creation Steps -->
            <div class="glass-card p-6 mb-8">
                <div class="flex items-center justify-between mb-8">
                    <div class="flex items-center">
                        <div class="step-indicator completed">
                            <i class="fas fa-check"></i>
                        </div>
                        <div class="step-line active"></div>
                        <div class="step-indicator active">
                            2
                        </div>
                        <div class="step-line"></div>
                        <div class="step-indicator inactive">
                            3
                        </div>
                        <div class="step-line"></div>
                        <div class="step-indicator inactive">
                            4
                        </div>
                    </div>
                    <div class="text-sm text-slate-600">
                        <span class="font-medium text-blue-600">Step 2 of 4</span> • Job Details
                    </div>
                </div>
                
                <div class="text-center mb-2">
                    <h3 class="text-xl font-bold text-slate-900">Job Details & Requirements</h3>
                    <p class="text-slate-600">Tell candidates about the role and what you're looking for</p>
                </div>
            </div>

            <!-- Job Creation Form -->
            <form action="job_store.php" method="POST" id="jobForm" class="space-y-8">
                <input type="hidden" name="action" id="actionField" value="draft">

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- Left Column -->
                    <div class="space-y-8">
                        <!-- Job Title Card -->
                        <div class="glass-card p-6">
                            <div class="flex items-center gap-3 mb-6">
                                <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-blue-50 to-blue-100 flex items-center justify-center">
                                    <i class="fas fa-heading text-blue-600"></i>
                                </div>
                                <div>
                                    <h3 class="text-lg font-bold text-slate-900">Job Title & Overview</h3>
                                    <p class="text-sm text-slate-500">Make it clear and searchable</p>
                                </div>
                            </div>
                            
                            <div class="space-y-6">
                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2">
                                        Job Title <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text" 
                                           name="job_title" 
                                           required
                                           placeholder="e.g., Senior Frontend Developer"
                                           class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white">
                                    <p class="text-xs text-slate-500 mt-2">Be specific. Include seniority level and main technology.</p>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2">
                                        Job Type <span class="text-red-500">*</span>
                                    </label>
                                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                        <?php 
                                        $job_types = ['Full-time', 'Part-time', 'Contract', 'Internship', 'Remote', 'Hybrid'];
                                        foreach ($job_types as $type): 
                                        ?>
                                        <label class="relative">
                                            <input type="radio" 
                                                   name="job_type" 
                                                   value="<?= strtolower($type) ?>" 
                                                   required
                                                   class="sr-only peer">
                                            <div class="p-3 text-center rounded-xl border-2 border-slate-200 peer-checked:border-blue-500 peer-checked:bg-blue-50 cursor-pointer transition-all duration-300 hover:border-blue-300">
                                                <i class="fas 
                                                    <?= $type === 'Full-time' ? 'fa-calendar-day' : 
                                                       ($type === 'Part-time' ? 'fa-clock' : 
                                                       ($type === 'Contract' ? 'fa-file-contract' : 
                                                       ($type === 'Internship' ? 'fa-graduation-cap' : 
                                                       ($type === 'Remote' ? 'fa-globe' : 'fa-building')))) ?> 
                                                    text-slate-600 mb-2"></i>
                                                <p class="font-medium text-slate-900"><?= $type ?></p>
                                            </div>
                                        </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Location Card -->
                        <div class="glass-card p-6">
                            <div class="flex items-center gap-3 mb-6">
                                <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-50 to-green-100 flex items-center justify-center">
                                    <i class="fas fa-map-marker-alt text-green-600"></i>
                                </div>
                                <div>
                                    <h3 class="text-lg font-bold text-slate-900">Location</h3>
                                    <p class="text-sm text-slate-500">Where is this role based?</p>
                                </div>
                            </div>
                            
                            <div class="space-y-6">
                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2">
                                        State <span class="text-red-500">*</span>
                                    </label>
                                    <select name="state" 
                                            required
                                            class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white appearance-none">
                                        <option value="">Select State</option>
                                        <option value="Johor">Johor</option>
                                        <option value="Kedah">Kedah</option>
                                        <option value="Kelantan">Kelantan</option>
                                        <option value="Melaka">Melaka</option>
                                        <option value="Negeri Sembilan">Negeri Sembilan</option>
                                        <option value="Pahang">Pahang</option>
                                        <option value="Penang">Penang</option>
                                        <option value="Perak">Perak</option>
                                        <option value="Perlis">Perlis</option>
                                        <option value="Sabah">Sabah</option>
                                        <option value="Sarawak">Sarawak</option>
                                        <option value="Selangor">Selangor</option>
                                        <option value="Terengganu">Terengganu</option>
                                        <option value="Kuala Lumpur">Kuala Lumpur</option>
                                        <option value="Labuan">Labuan</option>
                                        <option value="Putrajaya">Putrajaya</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2">
                                        City (Optional)
                                    </label>
                                    <input type="text" 
                                           name="city" 
                                           placeholder="e.g., Petaling Jaya, Cyberjaya"
                                           class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2">
                                        Work Location Type
                                    </label>
                                    <div class="grid grid-cols-3 gap-3">
                                        <label class="relative">
                                            <input type="radio" 
                                                   name="location_type" 
                                                   value="office" 
                                                   class="sr-only peer" checked>
                                            <div class="p-3 text-center rounded-xl border-2 border-slate-200 peer-checked:border-green-500 peer-checked:bg-green-50 cursor-pointer transition-all duration-300">
                                                <i class="fas fa-building text-slate-600 mb-2"></i>
                                                <p class="text-sm font-medium text-slate-900">On-site</p>
                                            </div>
                                        </label>
                                        <label class="relative">
                                            <input type="radio" 
                                                   name="location_type" 
                                                   value="hybrid" 
                                                   class="sr-only peer">
                                            <div class="p-3 text-center rounded-xl border-2 border-slate-200 peer-checked:border-green-500 peer-checked:bg-green-50 cursor-pointer transition-all duration-300">
                                                <i class="fas fa-random text-slate-600 mb-2"></i>
                                                <p class="text-sm font-medium text-slate-900">Hybrid</p>
                                            </div>
                                        </label>
                                        <label class="relative">
                                            <input type="radio" 
                                                   name="location_type" 
                                                   value="remote" 
                                                   class="sr-only peer">
                                            <div class="p-3 text-center rounded-xl border-2 border-slate-200 peer-checked:border-green-500 peer-checked:bg-green-50 cursor-pointer transition-all duration-300">
                                                <i class="fas fa-home text-slate-600 mb-2"></i>
                                                <p class="text-sm font-medium text-slate-900">Remote</p>
                                            </div>
                                        </label>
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
                                    <p class="text-sm text-slate-500">Salary & benefits information</p>
                                </div>
                            </div>
                            
                            <div class="space-y-6">
                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2">
                                        Salary Range (Optional)
                                    </label>
                                    <input type="text" 
                                           name="salary_range" 
                                           placeholder="e.g., RM 5,000 - RM 8,000 per month"
                                           class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white">
                                    <p class="text-xs text-slate-500 mt-2">Transparent salaries attract better candidates</p>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2">
                                        Application Email <span class="text-red-500">*</span>
                                    </label>
                                    <input type="email" 
                                           name="company_email" 
                                           required
                                           value="<?= htmlspecialchars($company_email) ?>"
                                           placeholder="careers@company.com"
                                           class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white">
                                </div>
                            </div>
                        </div>

                        <!-- Skills Card -->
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
                                <div id="skillsContainer" class="min-h-[100px] p-4 rounded-xl border-2 border-dashed border-slate-200 bg-slate-50">
                                    <div id="skillTags" class="flex flex-wrap gap-2 mb-4">
                                        <!-- Skill tags will appear here -->
                                    </div>
                                    
                                    <div class="flex gap-2">
                                        <input type="text" 
                                               id="skillInput" 
                                               placeholder="Type a skill and press Enter (e.g., Python, React, MySQL)"
                                               class="flex-1 px-4 py-2 rounded-lg border border-slate-300 focus:border-purple-500 focus:ring-2 focus:ring-purple-200 outline-none">
                                        <button type="button" 
                                                onclick="addSkill()"
                                                class="px-4 py-2 bg-gradient-to-r from-purple-600 to-pink-600 text-white rounded-lg font-medium hover:shadow-lg transition-all duration-300">
                                            <i class="fas fa-plus"></i> Add
                                        </button>
                                    </div>
                                    <p class="text-xs text-slate-500 mt-3">Add at least 3 key skills for better candidate matching</p>
                                </div>
                                
                                <input type="hidden" name="skills" id="skillsHidden">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Description Card - Full Width -->
                <div class="glass-card p-6">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-indigo-50 to-indigo-100 flex items-center justify-center">
                            <i class="fas fa-align-left text-indigo-600"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-slate-900">Job Description & Requirements</h3>
                            <p class="text-sm text-slate-500">Detailed information about the role</p>
                        </div>
                    </div>
                    
                    <div class="space-y-6">
                        <div>
                            <label class="block text-sm font-medium text-slate-900 mb-2">
                                Job Description <span class="text-red-500">*</span>
                            </label>
                            <div id="descriptionEditor" class="h-64">
                                <!-- Quill Editor will be inserted here -->
                            </div>
                            <input type="hidden" name="job_description" id="descriptionHidden">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-slate-900 mb-2">
                                Requirements & Qualifications
                            </label>
                            <textarea name="job_requirements" 
                                      rows="4"
                                      placeholder="List the requirements (one per line):
• Bachelor's degree in Computer Science or related field
• 3+ years of experience in web development
• Strong understanding of JavaScript and React
• Experience with REST APIs
• Excellent problem-solving skills"
                                      class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300 bg-white"></textarea>
                        </div>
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
                                <p class="font-medium text-slate-900">Need inspiration?</p>
                                <p class="text-sm text-slate-500">Check out our job description templates</p>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-4">
                            <button type="submit" 
                                    onclick="document.getElementById('actionField').value='draft'"
                                    class="px-6 py-3 border-2 border-slate-300 text-slate-700 rounded-xl font-medium hover:bg-slate-50 hover:border-slate-400 hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
                                <i class="fas fa-save mr-2"></i> Save as Draft
                            </button>
                            <button type="submit" 
                                    onclick="document.getElementById('actionField').value='publish'"
                                    class="px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center group">
                                <i class="fas fa-rocket mr-2 group-hover:rotate-12 transition-transform"></i> Publish Job
                            </button>
                        </div>
                    </div>
                    
                    <div class="mt-6 p-4 bg-white rounded-xl border border-slate-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-info-circle text-blue-500 mt-1"></i>
                            <div class="text-sm text-slate-600">
                                <p class="font-medium text-slate-900 mb-1">Pro Tips for Better Job Postings:</p>
                                <ul class="list-disc list-inside space-y-1">
                                    <li>Use clear, specific job titles that candidates search for</li>
                                    <li>Include salary ranges to attract more qualified applicants</li>
                                    <li>List both required and preferred qualifications separately</li>
                                    <li>Highlight company culture and growth opportunities</li>
                                    <li>Use bullet points for better readability</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Quill Editor JS -->
    <script src="https://cdn.quilljs.com/1.3.7/quill.min.js"></script>
    
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        // Mobile Menu Toggle
        document.getElementById('menuToggle')?.addEventListener('click', function() {
            document.querySelector('.sidebar').classList.toggle('active');
        });

        // Initialize Quill Editor
        const quill = new Quill('#descriptionEditor', {
            theme: 'snow',
            modules: {
                toolbar: [
                    [{ 'header': [1, 2, 3, false] }],
                    ['bold', 'italic', 'underline'],
                    [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                    ['link', 'clean']
                ]
            },
            placeholder: 'Describe the role, responsibilities, and what makes this job exciting...'
        });

        // Skills Management
        let skills = [];
        
        function addSkill() {
            const input = document.getElementById('skillInput');
            const skill = input.value.trim();
            
            if (skill && !skills.includes(skill)) {
                skills.push(skill);
                updateSkillTags();
                input.value = '';
                input.focus();
            }
        }
        
        function removeSkill(skill) {
            skills = skills.filter(s => s !== skill);
            updateSkillTags();
        }
        
        function updateSkillTags() {
            const container = document.getElementById('skillTags');
            const hiddenInput = document.getElementById('skillsHidden');
            
            container.innerHTML = '';
            skills.forEach(skill => {
                const tag = document.createElement('div');
                tag.className = 'skill-tag';
                tag.innerHTML = `
                    ${skill}
                    <span class="skill-tag-remove" onclick="removeSkill('${skill}')">
                        <i class="fas fa-times"></i>
                    </span>
                `;
                container.appendChild(tag);
            });
            
            hiddenInput.value = skills.join(',');
        }
        
        // Enter key adds skill
        document.getElementById('skillInput').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                addSkill();
            }
        });
        
        // Form Submission
        document.getElementById('jobForm').addEventListener('submit', function(e) {
            // Update hidden description field
            document.getElementById('descriptionHidden').value = quill.root.innerHTML;
            
            // Update hidden skills field
            document.getElementById('skillsHidden').value = skills.join(',');
            
            // Show loading state
            const publishBtn = document.querySelector('button[value="publish"]');
            const draftBtn = document.querySelector('button[value="draft"]');
            
            if (e.submitter.value === 'publish') {
                publishBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Publishing...';
                publishBtn.disabled = true;
                draftBtn.disabled = true;
            } else {
                draftBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Saving...';
                publishBtn.disabled = true;
                draftBtn.disabled = true;
            }
        });
        
        // Auto-save draft functionality (optional)
        let autoSaveTimeout;
        function autoSaveDraft() {
            clearTimeout(autoSaveTimeout);
            autoSaveTimeout = setTimeout(() => {
                console.log('Auto-saving draft...');
                // Implement auto-save functionality here
            }, 5000);
        }
        
        // Track form changes for auto-save
        document.querySelectorAll('#jobForm input, #jobForm textarea, #jobForm select').forEach(element => {
            element.addEventListener('input', autoSaveDraft);
            element.addEventListener('change', autoSaveDraft);
        });
        
        // Pre-populate with sample data for demo (remove in production)
        document.addEventListener('DOMContentLoaded', function() {
            // Add some sample skills
            setTimeout(() => {
                ['JavaScript', 'React', 'Node.js', 'MySQL', 'REST API'].forEach(skill => {
                    skills.push(skill);
                });
                updateSkillTags();
                
                // Set sample description
                quill.root.innerHTML = `
                    <h2>About the Role</h2>
                    <p>We are looking for an experienced Frontend Developer to join our dynamic team. You will be responsible for building modern, responsive web applications that provide exceptional user experiences.</p>
                    <h2>Responsibilities</h2>
                    <ul>
                        <li>Develop new user-facing features using React.js</li>
                        <li>Build reusable components and front-end libraries</li>
                        <li>Optimize applications for maximum performance</li>
                        <li>Collaborate with backend developers and UX designers</li>
                        <li>Participate in code reviews and team meetings</li>
                    </ul>
                    <h2>What We Offer</h2>
                    <p>Join a passionate team, work with cutting-edge technologies, and make a real impact on our products.</p>
                `;
            }, 1000);
        });
        
        // State selection enhancement
        const stateSelect = document.querySelector('select[name="state"]');
        stateSelect.addEventListener('focus', function() {
            this.size = 8;
        });
        
        stateSelect.addEventListener('blur', function() {
            this.size = 1;
        });
        
        stateSelect.addEventListener('change', function() {
            this.size = 1;
            this.blur();
        });
    </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>