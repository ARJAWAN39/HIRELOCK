<?php
session_start();
require '../db_connect.php';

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

// Check for session data (for editing flow)
$session_step2 = $_SESSION['step2_data'] ?? null;
$job_description = $session_step2['job_description'] ?? $job['job_description'] ?? '';
$job_requirements = $session_step2['job_requirements'] ?? $job['job_requirements'] ?? '';

// Check for form errors
$form_errors = $_SESSION['form_errors'] ?? '';
unset($_SESSION['form_errors']);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $job_description = trim($_POST['job_description']);
    $job_requirements = trim($_POST['job_requirements']);
    
    // Validation
    $errors = [];
    
    if (empty($job_description)) {
        $errors[] = "Job description is required";
    } elseif (strlen(strip_tags($job_description)) < 100) {
        $errors[] = "Job description must be at least 100 characters";
    }

        if (empty($job_requirements)) {
            $errors[] = "Requirements & qualifications are required";
        }

    if (empty($errors)) {
        // Store in session for editing flow
        $_SESSION['step2_data'] = [
            'job_description' => $job_description,
            'job_requirements' => $job_requirements
        ];
        
        $stmt = $conn->prepare("UPDATE job_postings 
                                SET job_description = ?, job_requirements = ?, last_updated = NOW()
                                WHERE id = ? AND company_id = ?");
        $stmt->bind_param("ssii", $job_description, $job_requirements, $job_id, $company_id);
        
        if ($stmt->execute()) {
            header("Location: job_create_step3.php?job_id=" . $job_id);
            exit;
        } else {
            $errors[] = "Failed to save job details. Please try again.";
        }
    }
    
    if (!empty($errors)) {
        $_SESSION['form_errors'] = implode('<br>', $errors);
        $_SESSION['step2_data'] = [
            'job_description' => $job_description,
            'job_requirements' => $job_requirements
        ];
        header("Location: job_create_step2.php?job_id=" . $job_id);
        exit;
    }
}

$template_jobs = [];
if ($company_id) {
    $stmt = $conn->prepare("
        SELECT id, job_title, job_description, job_requirements, status, created_at, last_updated
        FROM job_postings
        WHERE company_id = ?
          AND id <> ?
          AND job_description IS NOT NULL
          AND TRIM(job_description) <> ''
        ORDER BY COALESCE(last_updated, created_at) DESC
        LIMIT 12
    ");
    $stmt->bind_param("ii", $company_id, $job_id);
    $stmt->execute();
    $template_jobs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Get company name
$company_name = $company_id
    ? $conn->query("SELECT company_name FROM companies WHERE id = $company_id")->fetch_assoc()['company_name'] ?? "Your Company"
    : "Your Company";

$currentStep = 2;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Job Details - Step 2 | HIRELOCK</title>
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
            min-height: 200px;
        }
        .ql-toolbar {
            border-top-left-radius: 0.75rem;
            border-top-right-radius: 0.75rem;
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
        .char-count {
            font-size: 12px;
            color: #64748b;
            text-align: right;
            margin-top: 4px;
        }
        .char-count.warning {
            color: #f59e0b;
        }
        .char-count.error {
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
                    <p class="text-slate-600">Describe the role and requirements for candidates</p>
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

            <!-- Step 2 Form -->
            <form action="job_create_step2.php?job_id=<?= $job_id ?>" method="POST" id="step2Form" class="space-y-8">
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
                        <div class="rounded-xl border border-indigo-100 bg-indigo-50/60 p-4">
                            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                                <div class="flex items-start gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-white flex items-center justify-center shadow-sm">
                                        <i class="fas fa-copy text-indigo-600"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-slate-900">Template Reuse</h4>
                                        <p class="text-sm text-slate-600">Pull a description and requirements from a previously created job posting.</p>
                                    </div>
                                </div>

                                <?php if (!empty($template_jobs)): ?>
                                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 lg:min-w-[460px]">
                                    <select id="templateSelect"
                                            class="w-full px-4 py-3 rounded-xl border border-indigo-200 bg-white text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 outline-none">
                                        <option value="">Choose a previous job posting</option>
                                        <?php foreach ($template_jobs as $template): ?>
                                            <?php
                                                $updatedAt = $template['last_updated'] ?: $template['created_at'];
                                                $dateLabel = $updatedAt ? date('M j, Y', strtotime($updatedAt)) : 'No date';
                                                $statusLabel = $template['status'] ? ucfirst($template['status']) : 'Draft';
                                            ?>
                                            <option value="<?= (int) $template['id'] ?>">
                                                <?= htmlspecialchars($template['job_title']) ?> - <?= htmlspecialchars($statusLabel) ?> - <?= htmlspecialchars($dateLabel) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button"
                                            id="applyTemplateBtn"
                                            class="px-5 py-3 bg-white border border-indigo-200 text-indigo-700 rounded-xl font-medium hover:bg-indigo-600 hover:text-white hover:shadow-lg transition-all duration-300 flex items-center justify-center whitespace-nowrap">
                                        <i class="fas fa-wand-magic-sparkles mr-2"></i> Use Template
                                    </button>
                                </div>
                                <?php else: ?>
                                <div class="px-4 py-3 rounded-xl bg-white border border-indigo-100 text-sm text-slate-500">
                                    No reusable job descriptions yet.
                                </div>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($template_jobs)): ?>
                            <div id="templatePreview" class="hidden mt-4 rounded-xl bg-white border border-indigo-100 p-4">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                                    <p id="templatePreviewTitle" class="font-semibold text-slate-900"></p>
                                    <span id="templatePreviewMeta" class="text-xs font-medium text-indigo-700 bg-indigo-50 px-3 py-1 rounded-full"></span>
                                </div>
                                <p id="templatePreviewText" class="text-sm text-slate-600 line-clamp-3"></p>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-slate-900 mb-2 required-field">
                                Job Description
                            </label>
                            <div id="descriptionEditor" class="h-64">
                                <!-- Quill Editor will be inserted here -->
                            </div>
                            <input type="hidden" name="job_description" id="descriptionHidden" value="<?= htmlspecialchars($job_description) ?>">
                            <div id="charCount" class="char-count">
                                Characters: <span id="charCountValue">0</span> (Minimum: 100)
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-slate-900 mb-2 required-field">
                                Requirements & Qualifications
                            </label>

                            <div id="requirementsEditor" class="h-56"></div>

                            <input type="hidden"
                                name="job_requirements"
                                id="requirementsHidden"
                                value="<?= htmlspecialchars($job_requirements) ?>">

                            <div id="reqCharCount" class="char-count">
                                Characters: <span id="reqCharCountValue">0</span>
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
                                <p class="font-medium text-slate-900">Writing Tips</p>
                                <p class="text-sm text-slate-500">Clear descriptions attract better candidates</p>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-4">
                            <a href="job_create_step1.php?job_id=<?= $job_id ?>" 
                               class="px-6 py-3 border-2 border-slate-300 text-slate-700 rounded-xl font-medium hover:bg-slate-50 hover:border-slate-400 hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
                                <i class="fas fa-arrow-left mr-2"></i> Back
                            </a>
                            <button type="submit" 
                                    class="px-6 py-3 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center group">
                                <i class="fas fa-arrow-right mr-2 group-hover:translate-x-1 transition-transform"></i> Continue to Step 3
                            </button>
                        </div>
                    </div>
                    
                    <div class="mt-6 p-4 bg-white rounded-xl border border-slate-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-info-circle text-blue-500 mt-1"></i>
                            <div class="text-sm text-slate-600">
                                <p class="font-medium text-slate-900 mb-1">Best Practices for Job Descriptions:</p>
                                <ul class="list-disc list-inside space-y-1">
                                    <li>Start with an engaging overview of the role</li>
                                    <li>Use bullet points for better readability</li>
                                    <li>Separate required vs preferred qualifications</li>
                                    <li>Highlight company culture and growth opportunities</li>
                                    <li>Include specific technologies or tools used</li>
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

        const templateJobs = <?= json_encode($template_jobs, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const templateMap = new Map(templateJobs.map((job) => [String(job.id), job]));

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

        const quillRequirements = new Quill('#requirementsEditor', {
            theme: 'snow',
            modules: {
                toolbar: [
                    [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                    ['bold', 'italic'],
                    ['clean']
                ]
            },
            placeholder: 'List qualifications, skills, education, experience...'
        });

        // Load existing content
        const existingReq = document.getElementById('requirementsHidden').value;
        if (existingReq) {
            quillRequirements.root.innerHTML = existingReq;
            updateReqCharCount();
        }

        function updateReqCharCount() {
            const text = quillRequirements.getText().trim();
            document.getElementById('reqCharCountValue').textContent = text.length;
        }

        quillRequirements.on('text-change', updateReqCharCount);


        // Set existing content if any
        const existingContent = document.getElementById('descriptionHidden').value;
        if (existingContent) {
            quill.root.innerHTML = existingContent;
            updateCharCount();
        }

        // Character count
        function updateCharCount() {
            const text = quill.getText().trim();
            const charCount = text.length;
            const charCountElement = document.getElementById('charCountValue');
            const charCountContainer = document.getElementById('charCount');
            
            charCountElement.textContent = charCount;
            
            if (charCount < 100) {
                charCountContainer.classList.add('error');
                charCountContainer.classList.remove('warning');
            } else if (charCount < 200) {
                charCountContainer.classList.add('warning');
                charCountContainer.classList.remove('error');
            } else {
                charCountContainer.classList.remove('warning', 'error');
            }
        }

        quill.on('text-change', updateCharCount);

        const templateSelect = document.getElementById('templateSelect');
        const templatePreview = document.getElementById('templatePreview');
        const templatePreviewTitle = document.getElementById('templatePreviewTitle');
        const templatePreviewMeta = document.getElementById('templatePreviewMeta');
        const templatePreviewText = document.getElementById('templatePreviewText');
        const applyTemplateBtn = document.getElementById('applyTemplateBtn');

        function stripHtml(html) {
            const element = document.createElement('div');
            element.innerHTML = html || '';
            return element.textContent || element.innerText || '';
        }

        function formatTemplateDate(value) {
            if (!value) return 'No date';
            const date = new Date(value.replace(' ', 'T'));
            if (Number.isNaN(date.getTime())) return value;
            return date.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
        }

        function updateTemplatePreview() {
            if (!templateSelect || !templatePreview) return;

            const selectedTemplate = templateMap.get(templateSelect.value);
            if (!selectedTemplate) {
                templatePreview.classList.add('hidden');
                return;
            }

            const status = selectedTemplate.status
                ? selectedTemplate.status.charAt(0).toUpperCase() + selectedTemplate.status.slice(1)
                : 'Draft';
            const updatedAt = selectedTemplate.last_updated || selectedTemplate.created_at;

            templatePreviewTitle.textContent = selectedTemplate.job_title || 'Untitled job posting';
            templatePreviewMeta.textContent = `${status} - ${formatTemplateDate(updatedAt)}`;
            templatePreviewText.textContent = stripHtml(selectedTemplate.job_description).slice(0, 260) || 'No preview available.';
            templatePreview.classList.remove('hidden');
        }

        templateSelect?.addEventListener('change', updateTemplatePreview);

        applyTemplateBtn?.addEventListener('click', function() {
            const selectedTemplate = templateMap.get(templateSelect?.value);
            if (!selectedTemplate) {
                Swal.fire({
                    icon: 'info',
                    title: 'Choose a template first',
                    text: 'Select a previous job posting to reuse its description.'
                });
                return;
            }

            const applyTemplate = () => {
                quill.root.innerHTML = selectedTemplate.job_description || '';
                quillRequirements.root.innerHTML = selectedTemplate.job_requirements || '';
                document.getElementById('descriptionHidden').value = quill.root.innerHTML;
                document.getElementById('requirementsHidden').value = quillRequirements.root.innerHTML;
                updateCharCount();
                updateReqCharCount();

                Swal.fire({
                    icon: 'success',
                    title: 'Template applied',
                    text: 'You can now edit the reused content for this role.',
                    timer: 1800,
                    showConfirmButton: false
                });
            };

            const hasDescription = quill.getText().trim().length > 0;
            const hasRequirements = quillRequirements.getText().trim().length > 0;

            if (hasDescription || hasRequirements) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Replace current content?',
                    text: 'Using this template will replace the current description and requirements in the editors.',
                    showCancelButton: true,
                    confirmButtonText: 'Use Template',
                    cancelButtonText: 'Keep Editing',
                    confirmButtonColor: '#4f46e5'
                }).then((result) => {
                    if (result.isConfirmed) {
                        applyTemplate();
                    }
                });
            } else {
                applyTemplate();
            }
        });

        // Form Submission
        document.getElementById('step2Form').addEventListener('submit', function(e) {
            // Update hidden description field
            const description = quill.root.innerHTML;
            document.getElementById('descriptionHidden').value = description;
            
            // Get plain text for validation
            const plainText = quill.getText().trim();
            
            // Validation
            let isValid = true;
            const errors = [];
            
            if (!description || plainText.length < 100) {
                errors.push("Job description must be at least 100 characters");
                isValid = false;
            }

            // Get requirements from Quill
            const requirementsHtml = quillRequirements.root.innerHTML;
            const requirementsText = quillRequirements.getText().trim();

            // Sync hidden input for backend
            document.getElementById('requirementsHidden').value = requirementsHtml;

            // Validate
            if (!requirementsText) {
                errors.push("Requirements & qualifications are required");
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
                const formElement = document.getElementById('step2Form');
                formElement.insertAdjacentHTML('afterbegin', errorHtml);
                
                // Scroll to top
                window.scrollTo({ top: 0, behavior: 'smooth' });
            } else {
                // Show loading state
                const submitBtn = document.querySelector('button[type="submit"]');
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Saving...';
                submitBtn.disabled = true;
                
                // Disable back button too
                document.querySelector('a[href^="job_create_step1.php"]')?.style.setProperty('pointer-events', 'none');
            }
        });

        // Initialize character count
        updateCharCount();
    </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
