<?php
session_start();
require '../db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

if (isset($_GET['new']) && $_GET['new'] == 1) {
    // HARD RESET job creation flow
    unset($_SESSION['editing_job_id']);
    unset($_SESSION['step2_data']);
    unset($_SESSION['step3_data']);
    unset($_SESSION['form_errors']);
}

// Store job_id in session for editing flow
if (isset($_GET['job_id'])) {
    $_SESSION['editing_job_id'] = (int) $_GET['job_id'];
}

// Get HR user data
$company_id = $_SESSION['company_id'] ?? null;

// Get job_id from session if editing
$job_id = isset($_SESSION['editing_job_id']) ? $_SESSION['editing_job_id'] : (isset($_GET['job_id']) ? (int) $_GET['job_id'] : null);
$job = null;

if ($job_id) {
    $stmt = $conn->prepare("
        SELECT * FROM job_postings 
        WHERE id = ? AND company_id = ?
    ");
    $stmt->bind_param("ii", $job_id, $company_id);
    $stmt->execute();
    $job = $stmt->get_result()->fetch_assoc();

    if (!$job) {
        header("Location: job_postings.php");
        exit;
    }
}

// Check for form errors from session
$form_errors = $_SESSION['form_errors'] ?? '';
unset($_SESSION['form_errors']);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $job_title = trim($_POST['job_title']);
    $job_type = $_POST['job_type'];
    $location_type = $_POST['location_type'];
    $closing_date = $_POST['closing_date'];
    
    // Validation
    $errors = [];
    
    if (empty($job_title)) {
        $errors[] = "Job title is required";
    }
    
    if (empty($job_type)) {
        $errors[] = "Job type is required";
    }
    
    if (empty($location_type)) {
        $errors[] = "Location type is required";
    }
    
    if (empty($closing_date)) {
        $errors[] = "Closing date is required";
    } elseif (strtotime($closing_date) < strtotime(date('Y-m-d'))) {
        $errors[] = "Closing date must be in the future";
    }
    
    if (empty($errors)) {
        if ($job_id) {
            // UPDATE EXISTING JOB
            $stmt = $conn->prepare("
                UPDATE job_postings
                SET job_title = ?, job_type = ?, location = ?, closing_date = ?, last_updated = NOW()
                WHERE id = ? AND company_id = ?
            ");
            $stmt->bind_param(
                "ssssii",
                $job_title,
                $job_type,
                $location_type,
                $closing_date,
                $job_id,
                $company_id
            );
            $stmt->execute();
        } else {
            // CREATE NEW DRAFT
            $stmt = $conn->prepare("
                INSERT INTO job_postings (company_id, job_title, job_type, location, closing_date, status, created_at)
                VALUES (?, ?, ?, ?, ?, 'draft', NOW())
            ");
            $stmt->bind_param(
                "issss",
                $company_id,
                $job_title,
                $job_type,
                $location_type,
                $closing_date
            );
            $stmt->execute();
            $job_id = $stmt->insert_id;
        }
        
        if ($job_id) {
            $_SESSION['editing_job_id'] = $job_id;
            // Clear any previous step data from session
            unset($_SESSION['step2_data']);
            unset($_SESSION['step3_data']);
            
            header("Location: job_create_step2.php?job_id=" . $job_id);
            exit;
        }
    } else {
        // Store errors in session
        $_SESSION['form_errors'] = implode('<br>', $errors);
        header("Location: job_create_step1.php" . ($job_id ? "?job_id=" . $job_id : ""));
        exit;
    }
}

// Get company name
$company_name = $company_id
    ? $conn->query("SELECT company_name FROM companies WHERE id = $company_id")->fetch_assoc()['company_name'] ?? "Your Company"
    : "Your Company";

$currentStep = 1;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Create New Job - Step 1 | HIRELOCK</title>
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
                        <?= $job_id ? 'Edit' : 'Create' ?> <span class="gradient-text">New Job</span>
                    </h1>
                    <p class="text-slate-600">Step-by-step wizard for creating a job posting for <?= htmlspecialchars($company_name) ?>.</p>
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

            <!-- Step 1 Form -->
            <form action="job_create_step1.php<?= $job_id ? '?job_id=' . $job_id : '' ?>" method="POST" id="step1Form" class="space-y-8">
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
                                    <h3 class="text-lg font-bold text-slate-900">Job Title & Type</h3>
                                    <p class="text-sm text-slate-500">Basic information to create a draft</p>
                                </div>
                            </div>
                            
                            <div class="space-y-6">
                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2 required-field">
                                        Job Title
                                    </label>
                                    <input type="text"
                                           name="job_title"
                                           required
                                           value="<?= htmlspecialchars($job['job_title'] ?? '') ?>"
                                           placeholder="e.g., Senior Frontend Developer"
                                           class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
                                    <p class="text-xs text-slate-500 mt-2">Be specific. Include seniority level and main technology.</p>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2 required-field">
                                        Job Type
                                    </label>
                                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                        <?php 
                                        $job_types = ['Full-time', 'Part-time', 'Contract', 'Internship', 'Remote', 'Hybrid'];
                                        foreach ($job_types as $type): 
                                            $type_lower = strtolower($type);
                                            $is_checked = (isset($job['job_type']) && $job['job_type'] === $type_lower) ? 'checked' : '';
                                        ?>
                                        <label class="relative">
                                            <input type="radio"
                                                   name="job_type"
                                                   value="<?= $type_lower ?>"
                                                   required
                                                   class="sr-only peer"
                                                   <?= $is_checked ?>>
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
                    </div>

                    <!-- Right Column -->
                    <div class="space-y-8">
                        <!-- Work Mode Card -->
                        <div class="glass-card p-6">
                            <div class="flex items-center gap-3 mb-6">
                                <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-50 to-green-100 flex items-center justify-center">
                                    <i class="fas fa-map-marker-alt text-green-600"></i>
                                </div>
                                <div>
                                    <h3 class="text-lg font-bold text-slate-900">Work Mode & Timeline</h3>
                                    <p class="text-sm text-slate-500">How and when will this role be performed?</p>
                                </div>
                            </div>
                            
                            <div class="space-y-6">
                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2 required-field">
                                        Work Location Type
                                    </label>
                                    <div class="grid grid-cols-3 gap-3">
                                        <?php
                                        $location_types = [
                                            'office' => ['icon' => 'fa-building', 'label' => 'On-site'],
                                            'hybrid' => ['icon' => 'fa-random', 'label' => 'Hybrid'],
                                            'remote' => ['icon' => 'fa-home', 'label' => 'Remote']
                                        ];
                                        foreach ($location_types as $value => $data):
                                            $is_checked = (isset($job['location']) && $job['location'] === $value) ? 'checked' : '';
                                        ?>
                                        <label class="relative">
                                            <input type="radio"
                                                   name="location_type"
                                                   value="<?= $value ?>"
                                                   required
                                                   class="sr-only peer"
                                                   <?= $is_checked ?>>
                                            <div class="p-3 text-center rounded-xl border-2 border-slate-200 peer-checked:border-green-500 peer-checked:bg-green-50 cursor-pointer transition-all duration-300">
                                                <i class="fas <?= $data['icon'] ?> text-slate-600 mb-2"></i>
                                                <p class="text-sm font-medium text-slate-900"><?= $data['label'] ?></p>
                                            </div>
                                        </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-slate-900 mb-2 required-field">
                                        Closing Date
                                    </label>
                                    <div class="relative">
                                        <input type="date"
                                               name="closing_date"
                                               required
                                               value="<?= isset($job['closing_date']) ? date('Y-m-d', strtotime($job['closing_date'])) : date('Y-m-d', strtotime('+30 days')) ?>"
                                               min="<?= date('Y-m-d') ?>"
                                               class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-300">
                                    </div>
                                    <p class="text-xs text-slate-500 mt-2">Job will automatically close on this date</p>
                                </div>
                            </div>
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
                                <p class="font-medium text-slate-900">Quick Start Tips</p>
                                <p class="text-sm text-slate-500">You can edit all details in the next steps</p>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-4">
                            <a href="job_postings.php" 
                               class="px-6 py-3 border-2 border-slate-300 text-slate-700 rounded-xl font-medium hover:bg-slate-50 hover:border-slate-400 hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
                                <i class="fas fa-times mr-2"></i> Cancel
                            </a>
                            <button type="submit" 
                                    class="px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center group">
                                <i class="fas fa-arrow-right mr-2 group-hover:translate-x-1 transition-transform"></i> Continue to Step 2
                            </button>
                        </div>
                    </div>
                    
                    <div class="mt-6 p-4 bg-white rounded-xl border border-slate-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-info-circle text-blue-500 mt-1"></i>
                            <div class="text-sm text-slate-600">
                                <p class="font-medium text-slate-900 mb-1">What happens next:</p>
                                <ul class="list-disc list-inside space-y-1">
                                    <li>A draft job will be created with basic information</li>
                                    <li>You can add detailed descriptions in Step 2</li>
                                    <li>Skills and location details in Step 3</li>
                                    <li>Final review and publishing in Step 4</li>
                                    <li>You can go back and edit any step at any time</li>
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
        // Mobile Menu Toggle
        document.getElementById('menuToggle')?.addEventListener('click', function() {
            document.querySelector('.sidebar').classList.toggle('active');
        });

        const closingDateInput = document.querySelector('input[name="closing_date"]');

        closingDateInput.addEventListener('change', () => {
            const selected = new Date(closingDateInput.value);
            const today = new Date();
            today.setHours(0,0,0,0);

            if (selected < today) {
                closingDateInput.value = '';
                closingDateInput.classList.add('border-red-500', 'ring-2', 'ring-red-200');

                Swal.fire({
                    icon: 'warning',
                    title: 'Invalid date',
                    text: 'Closing date cannot be in the past.',
                    confirmButtonColor: '#2563eb'
                });
            } else {
                closingDateInput.classList.remove('border-red-500', 'ring-2', 'ring-red-200');
            }
        });


        // Form Validation
        document.getElementById('step1Form').addEventListener('submit', function(e) {
            const form = e.target;
            let isValid = true;
            const errors = [];
            
            // Check job title
            const jobTitle = form.querySelector('input[name="job_title"]').value.trim();
            if (!jobTitle) {
                errors.push("Job title is required");
                form.querySelector('input[name="job_title"]').classList.add('input-error');
                isValid = false;
            }
            
            // Check job type
            const jobType = form.querySelector('input[name="job_type"]:checked');
            if (!jobType) {
                errors.push("Please select a job type");
                isValid = false;
            }
            
            // Check location type
            const locationType = form.querySelector('input[name="location_type"]:checked');
            if (!locationType) {
                errors.push("Please select a work location type");
                isValid = false;
            }
            
            // Check closing date
            const closingDate = form.querySelector('input[name="closing_date"]').value;
            const today = new Date().toISOString().split('T')[0];
            if (!closingDate) {
                errors.push("Closing date is required");
                form.querySelector('input[name="closing_date"]').classList.add('input-error');
                isValid = false;
            } else if (closingDate < today) {
                errors.push("Closing date must be in the future");
                form.querySelector('input[name="closing_date"]').classList.add('input-error');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                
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
                
                // Remove existing error messages
                const existingError = document.querySelector('.error-message');
                if (existingError) {
                    existingError.remove();
                }
                
                // Insert error at the top
                const formElement = document.getElementById('step1Form');
                formElement.insertAdjacentHTML('afterbegin', errorHtml);
                
                // Scroll to top
                window.scrollTo({ top: 0, behavior: 'smooth' });
            } else {
                // Show loading state
                const submitBtn = form.querySelector('button[type="submit"]');
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Creating Draft...';
                submitBtn.disabled = true;
            }
        });

        // Remove error class on input
        document.querySelectorAll('input, select').forEach(input => {
            input.addEventListener('input', function() {
                this.classList.remove('input-error');
            });
        });

        // Set minimum date to today for closing date
        document.querySelector('input[name="closing_date"]').min = new Date().toISOString().split('T')[0];
    </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>