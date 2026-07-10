<?php
session_start();
require '../db_connect.php';

// Protect route - only HR users
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

// Get HR user data
$hr_id = $_SESSION['user_id'];
$hr_name = $_SESSION['name'];
$company_id = $_SESSION['company_id'] ?? null;

// Redirect if no company
if (!$company_id) {
    header("Location: job_postings.php");
    exit;
}

// Get company name
$company_name = $company_id
    ? $conn->query("SELECT company_name FROM companies WHERE id = $company_id")->fetch_assoc()['company_name'] ?? "Your Company"
    : "Your Company";

// Get job ID from URL
$job_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Fetch job data
$job = null;
if ($job_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM job_postings WHERE id = ? AND company_id = ?");
    $stmt->bind_param("ii", $job_id, $company_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $job = $result->fetch_assoc();
    $stmt->close();
    
    // If job doesn't exist or doesn't belong to company
    if (!$job) {
        $_SESSION['error_message'] = "Job posting not found or you don't have permission to edit it.";
        header("Location: job_postings.php");
        exit;
    }
} else {
    $_SESSION['error_message'] = "Invalid job ID.";
    header("Location: job_postings.php");
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $job_title = trim($_POST['job_title']);
    $job_description = trim($_POST['job_description']);
    $job_type = $_POST['job_type'];
    $location = trim($_POST['location']);
    $city = trim($_POST['city']);
    $state = trim($_POST['state']);
    $salary_range = trim($_POST['salary_range']);
    $skills = trim($_POST['skills']);
    $requirements = trim($_POST['requirements']);
    $responsibilities = trim($_POST['responsibilities']);
    $benefits = trim($_POST['benefits'] ?? '');
    $experience_level = $_POST['experience_level'];
    $education = trim($_POST['education'] ?? '');
    $status = $_POST['status'];
    $application_deadline = $_POST['application_deadline'];
    
    // Validate required fields
    $errors = [];
    if (empty($job_title)) $errors[] = "Job title is required.";
    if (empty($job_description)) $errors[] = "Job description is required.";
    if (empty($skills)) $errors[] = "Skills are required.";
    
    if (empty($errors)) {
        // Update job in database
        $stmt = $conn->prepare("
            UPDATE job_postings 
            SET job_title = ?, 
                job_description = ?, 
                job_type = ?, 
                location = ?, 
                city = ?, 
                state = ?, 
                salary_range = ?, 
                skills = ?, 
                requirements = ?, 
                responsibilities = ?, 
                benefits = ?, 
                experience_level = ?, 
                education = ?, 
                status = ?, 
                application_deadline = ?,
                updated_at = NOW()
            WHERE id = ? AND company_id = ?
        ");
        
        $stmt->bind_param(
            "sssssssssssssssii",
            $job_title,
            $job_description,
            $job_type,
            $location,
            $city,
            $state,
            $salary_range,
            $skills,
            $requirements,
            $responsibilities,
            $benefits,
            $experience_level,
            $education,
            $status,
            $application_deadline,
            $job_id,
            $company_id
        );
        
        if ($stmt->execute()) {
            $update_message = $status === 'draft' ? 'Draft saved successfully!' : 'Job updated successfully!';
            $_SESSION['success_message'] = $update_message;
            
            // If status changed to active from draft, show different message
            if ($job['status'] === 'draft' && $status === 'active') {
                $_SESSION['success_message'] = "Job published successfully!";
            }
            
            // Redirect based on action
            if (isset($_POST['action'])) {
                if ($_POST['action'] === 'save_draft') {
                    header("Location: job_postings.php?status=draft_saved");
                    exit;
                } elseif ($_POST['action'] === 'save_publish') {
                    header("Location: job_postings.php");
                    exit;
                }
            }
            
            header("Location: job_postings.php");
            exit;
        } else {
            $_SESSION['error_message'] = "Failed to update job. Please try again.";
        }
        $stmt->close();
    } else {
        $_SESSION['error_message'] = implode("<br>", $errors);
    }
    
    // Refresh to show errors
    header("Location: edit_job.php?id=" . $job_id);
    exit;
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Edit Job | HIRELOCK</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/landing.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  
  <!-- SweetAlert2 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  
  <!-- TinyMCE for rich text editor -->
  <script src="https://cdn.tiny.cloud/1/no-api-key/tinymce/6/tinymce.min.js" referrerpolicy="origin"></script>
  <style>
    .vignette-overlay {
      position: fixed;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: rgba(0, 0, 0, 0.5);
      backdrop-filter: blur(4px);
      z-index: 40;
      opacity: 0;
      transition: opacity 0.3s ease;
    }
    
    .vignette-overlay.active {
      opacity: 1;
    }
    
    .edit-modal {
      position: fixed;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%) scale(0.95);
      background: white;
      border-radius: 1rem;
      box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
      z-index: 50;
      max-height: 90vh;
      overflow-y: auto;
      opacity: 0;
      transition: all 0.3s ease;
      min-width: 320px;
      max-width: 800px;
      width: 90%;
    }
    
    .edit-modal.active {
      opacity: 1;
      transform: translate(-50%, -50%) scale(1);
    }
    
    .edit-modal-header {
      position: sticky;
      top: 0;
      background: white;
      border-bottom: 1px solid #e2e8f0;
      z-index: 10;
      padding: 1.5rem;
      border-radius: 1rem 1rem 0 0;
    }
    
    .tox-tinymce {
      border-radius: 0.75rem !important;
      border-color: #e2e8f0 !important;
    }
    
    .tox-tinymce:hover, .tox-tinymce:focus-within {
      border-color: #3b82f6 !important;
    }
    
    .glass-input {
      background: rgba(255, 255, 255, 0.5);
      backdrop-filter: blur(10px);
      border: 1px solid rgba(226, 232, 240, 0.6);
      transition: all 0.3s ease;
    }
    
    .glass-input:focus {
      border-color: #3b82f6;
      box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
      background: white;
    }
    
    .skill-tag {
      display: inline-flex;
      align-items: center;
      background: #eff6ff;
      color: #1e40af;
      padding: 0.25rem 0.75rem;
      border-radius: 9999px;
      font-size: 0.875rem;
      font-weight: 500;
      margin: 0.25rem;
    }
    
    .skill-tag .remove-skill {
      margin-left: 0.5rem;
      cursor: pointer;
      opacity: 0.7;
    }
    
    .skill-tag .remove-skill:hover {
      opacity: 1;
    }
    
    /* Loading overlay */
    .loading-overlay {
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: rgba(255, 255, 255, 0.8);
      backdrop-filter: blur(4px);
      display: flex;
      align-items: center;
      justify-content: center;
      z-index: 100;
      border-radius: 1rem;
      opacity: 0;
      pointer-events: none;
      transition: opacity 0.3s ease;
    }
    
    .loading-overlay.active {
      opacity: 1;
      pointer-events: all;
    }
    
    /* Status indicator */
    .status-indicator {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      display: inline-block;
      margin-right: 6px;
    }
    
    .status-active { background: #10b981; }
    .status-draft { background: #f59e0b; }
    .status-closed { background: #64748b; }
    
    /* Character counter */
    .char-counter {
      font-size: 0.75rem;
      color: #64748b;
      text-align: right;
      margin-top: 0.25rem;
    }
    
    .char-counter.warning {
      color: #f59e0b;
    }
    
    .char-counter.error {
      color: #ef4444;
    }
  </style>
</head>
<body class="antialiased text-slate-900 overflow-x-hidden bg-slate-50">

  <!-- Sidebar -->
  <div class="sidebar">
    <!-- Logo -->
    <div class="p-6 border-b border-slate-200/60">
      <a href="job_postings.php" class="header-logo">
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
        <a href="job_postings.php" class="header-logo">
          <span class="logo-text">HIRE<span>LOCK</span></span>
        </a>
        <div class="w-10"></div>
      </div>
    </div>

    <!-- Vignette Background Overlay -->
    <div id="vignetteOverlay" class="vignette-overlay active"></div>

    <!-- Edit Job Modal -->
    <div id="editJobModal" class="edit-modal active">
      <div class="edit-modal-header">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-xl font-bold text-slate-900">
              Edit Job Posting
            </h2>
            <div class="flex items-center gap-2 mt-1">
              <span class="text-sm text-slate-600">ID: <?= $job['id'] ?></span>
              <span class="text-slate-400">•</span>
              <span class="text-sm font-medium flex items-center">
                <span class="status-indicator status-<?= $job['status'] ?>"></span>
                <?= ucfirst($job['status']) ?>
              </span>
              <span class="text-slate-400">•</span>
              <span class="text-sm text-slate-500">
                Last updated: <?= date('M d, Y', strtotime($job['updated_at'] ?? $job['created_at'])) ?>
              </span>
            </div>
          </div>
          <button onclick="history.back()" 
                  class="w-8 h-8 rounded-lg flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors">
            <i class="fas fa-times"></i>
          </button>
        </div>
      </div>

      <form id="editJobForm" method="POST" action="" class="p-6">
        <!-- Loading overlay -->
        <div id="loadingOverlay" class="loading-overlay">
          <div class="text-center">
            <div class="w-12 h-12 border-4 border-blue-600 border-t-transparent rounded-full animate-spin mx-auto mb-4"></div>
            <p class="text-slate-700 font-medium">Saving changes...</p>
          </div>
        </div>

        <!-- Basic Information -->
        <div class="mb-8">
          <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
            <div class="w-6 h-6 rounded-lg bg-blue-100 flex items-center justify-center">
              <i class="fas fa-info-circle text-blue-600 text-sm"></i>
            </div>
            Basic Information
          </h3>
          
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Job Title -->
            <div>
              <label for="job_title" class="block text-sm font-medium text-slate-700 mb-2">
                Job Title *
              </label>
              <input type="text" 
                     id="job_title" 
                     name="job_title" 
                     value="<?= htmlspecialchars($job['job_title']) ?>" 
                     required
                     maxlength="100"
                     class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none">
              <div class="char-counter" id="titleCounter">0/100</div>
            </div>

            <!-- Job Type -->
            <div>
              <label for="job_type" class="block text-sm font-medium text-slate-700 mb-2">
                Job Type *
              </label>
              <select id="job_type" 
                      name="job_type" 
                      required
                      class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none appearance-none">
                <option value="full-time" <?= $job['job_type'] === 'full-time' ? 'selected' : '' ?>>Full-time</option>
                <option value="part-time" <?= $job['job_type'] === 'part-time' ? 'selected' : '' ?>>Part-time</option>
                <option value="contract" <?= $job['job_type'] === 'contract' ? 'selected' : '' ?>>Contract</option>
                <option value="internship" <?= $job['job_type'] === 'internship' ? 'selected' : '' ?>>Internship</option>
                <option value="remote" <?= $job['job_type'] === 'remote' ? 'selected' : '' ?>>Remote</option>
                <option value="hybrid" <?= $job['job_type'] === 'hybrid' ? 'selected' : '' ?>>Hybrid</option>
              </select>
            </div>

            <!-- Experience Level -->
            <div>
              <label for="experience_level" class="block text-sm font-medium text-slate-700 mb-2">
                Experience Level *
              </label>
              <select id="experience_level" 
                      name="experience_level" 
                      required
                      class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none appearance-none">
                <option value="entry" <?= $job['experience_level'] === 'entry' ? 'selected' : '' ?>>Entry Level</option>
                <option value="mid" <?= $job['experience_level'] === 'mid' ? 'selected' : '' ?>>Mid Level (2-5 years)</option>
                <option value="senior" <?= $job['experience_level'] === 'senior' ? 'selected' : '' ?>>Senior Level (5+ years)</option>
                <option value="lead" <?= $job['experience_level'] === 'lead' ? 'selected' : '' ?>>Lead / Manager</option>
                <option value="executive" <?= $job['experience_level'] === 'executive' ? 'selected' : '' ?>>Executive</option>
              </select>
            </div>

            <!-- Salary Range -->
            <div>
              <label for="salary_range" class="block text-sm font-medium text-slate-700 mb-2">
                Salary Range
              </label>
              <input type="text" 
                     id="salary_range" 
                     name="salary_range" 
                     value="<?= htmlspecialchars($job['salary_range']) ?>" 
                     placeholder="e.g., $60,000 - $80,000"
                     class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none">
            </div>

            <!-- Location -->
            <div>
              <label for="location" class="block text-sm font-medium text-slate-700 mb-2">
                Location
              </label>
              <input type="text" 
                     id="location" 
                     name="location" 
                     value="<?= htmlspecialchars($job['location']) ?>" 
                     placeholder="e.g., New York, NY"
                     class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none">
            </div>

            <!-- City & State -->
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label for="city" class="block text-sm font-medium text-slate-700 mb-2">
                  City
                </label>
                <input type="text" 
                       id="city" 
                       name="city" 
                       value="<?= htmlspecialchars($job['city']) ?>" 
                       placeholder="City"
                       class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none">
              </div>
              <div>
                <label for="state" class="block text-sm font-medium text-slate-700 mb-2">
                  State
                </label>
                <input type="text" 
                       id="state" 
                       name="state" 
                       value="<?= htmlspecialchars($job['state']) ?>" 
                       placeholder="State"
                       class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none">
              </div>
            </div>

            <!-- Application Deadline -->
            <div>
              <label for="application_deadline" class="block text-sm font-medium text-slate-700 mb-2">
                Application Deadline
              </label>
              <input type="date" 
                     id="application_deadline" 
                     name="application_deadline" 
                     value="<?= htmlspecialchars($job['application_deadline']) ?>" 
                     min="<?= date('Y-m-d') ?>"
                     class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none">
            </div>

            <!-- Education -->
            <div>
              <label for="education" class="block text-sm font-medium text-slate-700 mb-2">
                Education Requirements
              </label>
              <input type="text" 
                     id="education" 
                     name="education" 
                     value="<?= htmlspecialchars($job['education']) ?>" 
                     placeholder="e.g., Bachelor's degree in Computer Science"
                     class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none">
            </div>
          </div>
        </div>

        <!-- Job Description -->
        <div class="mb-8">
          <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
            <div class="w-6 h-6 rounded-lg bg-green-100 flex items-center justify-center">
              <i class="fas fa-file-alt text-green-600 text-sm"></i>
            </div>
            Job Description *
          </h3>
          <textarea id="job_description" 
                    name="job_description" 
                    rows="8"
                    required
                    class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none resize-y min-h-[200px]"
                    placeholder="Describe the job responsibilities, team, culture, and impact..."><?= htmlspecialchars($job['job_description']) ?></textarea>
          <div class="char-counter" id="descCounter">0 characters</div>
        </div>

        <!-- Skills Required -->
        <div class="mb-8">
          <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
            <div class="w-6 h-6 rounded-lg bg-purple-100 flex items-center justify-center">
              <i class="fas fa-code text-purple-600 text-sm"></i>
            </div>
            Skills Required *
          </h3>
          <div class="mb-4">
            <div id="skillsContainer" class="flex flex-wrap gap-2 mb-4">
              <?php 
              $skills_array = !empty($job['skills']) ? explode(',', $job['skills']) : [];
              foreach ($skills_array as $skill): 
                $skill = trim($skill);
                if (!empty($skill)): ?>
                  <div class="skill-tag" data-skill="<?= htmlspecialchars($skill) ?>">
                    <?= htmlspecialchars($skill) ?>
                    <span class="remove-skill" onclick="removeSkill(this)">×</span>
                  </div>
                <?php endif;
              endforeach; ?>
            </div>
            <div class="flex gap-2">
              <input type="text" 
                     id="skillInput" 
                     placeholder="Add a skill (e.g., JavaScript, Project Management)"
                     class="glass-input flex-1 px-4 py-3 rounded-xl text-slate-900 focus:outline-none">
              <button type="button" 
                      onclick="addSkill()"
                      class="px-4 py-3 bg-gradient-to-r from-purple-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
                <i class="fas fa-plus mr-2"></i> Add Skill
              </button>
            </div>
            <input type="hidden" id="skills" name="skills" value="<?= htmlspecialchars($job['skills']) ?>">
            <p class="text-sm text-slate-500 mt-2">Separate multiple skills with commas or add them one by one.</p>
          </div>
        </div>

        <!-- Requirements & Responsibilities -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
          <div>
            <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
              <div class="w-6 h-6 rounded-lg bg-yellow-100 flex items-center justify-center">
                <i class="fas fa-clipboard-check text-yellow-600 text-sm"></i>
              </div>
              Requirements
            </h3>
            <textarea id="requirements" 
                      name="requirements" 
                      rows="6"
                      class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none resize-y min-h-[150px]"
                      placeholder="List the qualifications and requirements..."><?= htmlspecialchars($job['requirements']) ?></textarea>
          </div>

          <div>
            <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
              <div class="w-6 h-6 rounded-lg bg-blue-100 flex items-center justify-center">
                <i class="fas fa-tasks text-blue-600 text-sm"></i>
              </div>
              Responsibilities
            </h3>
            <textarea id="responsibilities" 
                      name="responsibilities" 
                      rows="6"
                      class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none resize-y min-h-[150px]"
                      placeholder="Describe the day-to-day responsibilities..."><?= htmlspecialchars($job['responsibilities']) ?></textarea>
          </div>
        </div>

        <!-- Benefits -->
        <div class="mb-8">
          <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
            <div class="w-6 h-6 rounded-lg bg-green-100 flex items-center justify-center">
              <i class="fas fa-gift text-green-600 text-sm"></i>
            </div>
            Benefits & Perks
          </h3>
          <textarea id="benefits" 
                    name="benefits" 
                    rows="4"
                    class="glass-input w-full px-4 py-3 rounded-xl text-slate-900 focus:outline-none resize-y min-h-[100px]"
                    placeholder="Health insurance, remote work, flexible hours, career development..."><?= htmlspecialchars($job['benefits']) ?></textarea>
        </div>

        <!-- Status -->
        <div class="mb-8">
          <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
            <div class="w-6 h-6 rounded-lg bg-slate-100 flex items-center justify-center">
              <i class="fas fa-flag text-slate-600 text-sm"></i>
            </div>
            Status
          </h3>
          <div class="flex flex-wrap gap-4">
            <label class="inline-flex items-center">
              <input type="radio" 
                     name="status" 
                     value="draft" 
                     <?= $job['status'] === 'draft' ? 'checked' : '' ?>
                     class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-slate-300">
              <span class="ml-2 text-slate-700">
                <span class="font-medium">Draft</span>
                <span class="text-sm text-slate-500 block">Save changes without publishing</span>
              </span>
            </label>
            
            <label class="inline-flex items-center">
              <input type="radio" 
                     name="status" 
                     value="active" 
                     <?= $job['status'] === 'active' ? 'checked' : '' ?>
                     class="h-4 w-4 text-green-600 focus:ring-green-500 border-slate-300">
              <span class="ml-2 text-slate-700">
                <span class="font-medium">Active</span>
                <span class="text-sm text-slate-500 block">Publish and accept applications</span>
              </span>
            </label>
            
            <label class="inline-flex items-center">
              <input type="radio" 
                     name="status" 
                     value="closed" 
                     <?= $job['status'] === 'closed' ? 'checked' : '' ?>
                     class="h-4 w-4 text-slate-600 focus:ring-slate-500 border-slate-300">
              <span class="ml-2 text-slate-700">
                <span class="font-medium">Closed</span>
                <span class="text-sm text-slate-500 block">Stop accepting new applications</span>
              </span>
            </label>
          </div>
        </div>

        <!-- Form Actions -->
        <div class="flex flex-col sm:flex-row justify-between gap-4 pt-6 border-t border-slate-200">
          <div>
            <a href="job_postings.php" 
               class="px-6 py-3 border border-slate-300 text-slate-700 rounded-xl font-medium hover:bg-slate-50 transition-all duration-300 inline-flex items-center">
              <i class="fas fa-arrow-left mr-2"></i> Back to Jobs
            </a>
          </div>
          
          <div class="flex flex-wrap gap-3">
            <button type="button" 
                    onclick="previewJob()"
                    class="px-6 py-3 bg-gradient-to-r from-slate-600 to-slate-700 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
              <i class="fas fa-eye mr-2"></i> Preview
            </button>
            
            <button type="submit" 
                    name="action" 
                    value="save_draft"
                    class="px-6 py-3 bg-gradient-to-r from-yellow-500 to-orange-500 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
              <i class="fas fa-save mr-2"></i> Save Draft
            </button>
            
            <button type="submit" 
                    name="action" 
                    value="save_publish"
                    class="px-6 py-3 bg-gradient-to-r from-green-600 to-emerald-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
              <i class="fas fa-paper-plane mr-2"></i> Save & Publish
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <!-- SweetAlert2 JS -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <script>
    // Initialize TinyMCE for rich text editing
    tinymce.init({
      selector: '#job_description, #requirements, #responsibilities, #benefits',
      plugins: 'link lists help',
      toolbar: 'undo redo | bold italic | alignleft aligncenter alignright | bullist numlist | link',
      menubar: false,
      statusbar: false,
      height: 300,
      content_style: 'body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; font-size: 14px; }',
      skin: 'oxide',
      icons: 'thin',
      branding: false,
      promotion: false,
      placeholder: 'Start typing...'
    });

    // Mobile Menu Toggle
    document.getElementById('menuToggle')?.addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('active');
    });

    // Character counters
    const titleInput = document.getElementById('job_title');
    const titleCounter = document.getElementById('titleCounter');
    const descTextarea = document.getElementById('job_description');
    const descCounter = document.getElementById('descCounter');

    function updateCounters() {
      const titleLength = titleInput.value.length;
      titleCounter.textContent = `${titleLength}/100`;
      titleCounter.className = `char-counter ${titleLength > 80 ? 'warning' : ''} ${titleLength >= 100 ? 'error' : ''}`;
      
      const descLength = descTextarea.value.length;
      descCounter.textContent = `${descLength} characters`;
      descCounter.className = `char-counter ${descLength > 5000 ? 'warning' : ''}`;
    }

    titleInput.addEventListener('input', updateCounters);
    descTextarea.addEventListener('input', updateCounters);
    updateCounters();

    // Skills management
    function updateSkillsInput() {
      const skills = Array.from(document.querySelectorAll('#skillsContainer .skill-tag'))
        .map(tag => tag.dataset.skill)
        .filter(skill => skill.trim() !== '');
      document.getElementById('skills').value = skills.join(',');
    }

    function addSkill() {
      const skillInput = document.getElementById('skillInput');
      const skill = skillInput.value.trim();
      
      if (skill) {
        // Split by commas
        const skills = skill.split(',').map(s => s.trim()).filter(s => s !== '');
        
        skills.forEach(newSkill => {
          // Check if skill already exists
          const existing = Array.from(document.querySelectorAll('#skillsContainer .skill-tag'))
            .some(tag => tag.dataset.skill.toLowerCase() === newSkill.toLowerCase());
          
          if (!existing) {
            const tag = document.createElement('div');
            tag.className = 'skill-tag';
            tag.dataset.skill = newSkill;
            tag.innerHTML = `
              ${newSkill}
              <span class="remove-skill" onclick="removeSkill(this)">×</span>
            `;
            document.getElementById('skillsContainer').appendChild(tag);
          }
        });
        
        skillInput.value = '';
        updateSkillsInput();
      }
    }

    function removeSkill(element) {
      element.closest('.skill-tag').remove();
      updateSkillsInput();
    }

    // Allow pressing Enter to add skill
    document.getElementById('skillInput').addEventListener('keypress', function(e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        addSkill();
      }
    });

    // Initialize skills
    updateSkillsInput();

    // Form submission handling
    document.getElementById('editJobForm').addEventListener('submit', function(e) {
      const loadingOverlay = document.getElementById('loadingOverlay');
      loadingOverlay.classList.add('active');
      
      // Validate required fields
      const title = document.getElementById('job_title').value.trim();
      const skills = document.getElementById('skills').value.trim();
      
      if (!title || !skills) {
        e.preventDefault();
        loadingOverlay.classList.remove('active');
        
        Swal.fire({
          title: 'Missing Information',
          text: 'Please fill in all required fields (marked with *).',
          icon: 'warning',
          confirmButtonText: 'Got it',
          background: '#ffffff',
          color: '#0f172a',
          confirmButtonColor: '#3b82f6',
          customClass: {
            popup: 'rounded-2xl shadow-2xl'
          }
        });
      }
    });

    // Preview function
    function previewJob() {
      const form = document.getElementById('editJobForm');
      const formData = new FormData(form);
      
      Swal.fire({
        title: 'Job Preview',
        html: `
          <div class="text-left">
            <h3 class="font-bold text-lg text-slate-900 mb-2">${formData.get('job_title') || 'Untitled Job'}</h3>
            <div class="space-y-3">
              <div>
                <span class="font-medium text-slate-700">Type:</span>
                <span class="ml-2 text-slate-600">${formData.get('job_type')}</span>
              </div>
              <div>
                <span class="font-medium text-slate-700">Experience:</span>
                <span class="ml-2 text-slate-600">${formData.get('experience_level')}</span>
              </div>
              ${formData.get('salary_range') ? `
                <div>
                  <span class="font-medium text-slate-700">Salary:</span>
                  <span class="ml-2 text-slate-600">${formData.get('salary_range')}</span>
                </div>
              ` : ''}
              <div>
                <span class="font-medium text-slate-700">Description:</span>
                <p class="mt-1 text-slate-600 text-sm line-clamp-3">${formData.get('job_description').substring(0, 200)}...</p>
              </div>
            </div>
          </div>
        `,
        icon: 'info',
        showCancelButton: true,
        confirmButtonText: 'Continue Editing',
        cancelButtonText: 'Close',
        background: '#ffffff',
        color: '#0f172a',
        confirmButtonColor: '#3b82f6',
        cancelButtonColor: '#64748b',
        customClass: {
          popup: 'rounded-2xl shadow-2xl'
        }
      });
    }

    // Keyboard shortcuts
    document.addEventListener('keydown', function(e) {
      // Ctrl/Cmd + S to save draft
      if ((e.ctrlKey || e.metaKey) && e.key === 's') {
        e.preventDefault();
        document.querySelector('button[value="save_draft"]').click();
      }
      
      // Ctrl/Cmd + P to publish
      if ((e.ctrlKey || e.metaKey) && e.key === 'p') {
        e.preventDefault();
        document.querySelector('button[value="save_publish"]').click();
      }
      
      // Escape to go back
      if (e.key === 'Escape') {
        e.preventDefault();
        if (confirm('Are you sure you want to leave? Unsaved changes will be lost.')) {
          history.back();
        }
      }
    });

    // Auto-save draft every 30 seconds
    let autoSaveTimer;
    function startAutoSave() {
      autoSaveTimer = setInterval(() => {
        if (document.querySelector('input[name="status"][value="draft"]').checked) {
          console.log('Auto-saving draft...');
          // Here you could implement auto-save via AJAX
        }
      }, 30000);
    }
    
    // Start auto-save
    startAutoSave();

    // Show success/error messages
    <?php if (isset($_SESSION['success_message'])): ?>
    Swal.fire({
      title: 'Success!',
      text: '<?= addslashes($_SESSION['success_message']) ?>',
      icon: 'success',
      confirmButtonText: 'Continue',
      background: '#ffffff',
      color: '#0f172a',
      confirmButtonColor: '#10b981',
      customClass: {
        popup: 'rounded-2xl shadow-2xl'
      }
    }).then(() => {
      window.location.href = 'job_postings.php';
    });
    <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error_message'])): ?>
    Swal.fire({
      title: 'Error!',
      html: '<?= addslashes($_SESSION['error_message']) ?>',
      icon: 'error',
      confirmButtonText: 'Try Again',
      background: '#ffffff',
      color: '#0f172a',
      confirmButtonColor: '#ef4444',
      customClass: {
        popup: 'rounded-2xl shadow-2xl'
      }
    });
    <?php unset($_SESSION['error_message']); ?>
    <?php endif; ?>

    // Show loading when leaving page if unsaved changes
    let hasUnsavedChanges = false;
    
    const inputs = document.querySelectorAll('input, textarea, select');
    inputs.forEach(input => {
      input.addEventListener('input', () => {
        hasUnsavedChanges = true;
      });
      
      input.addEventListener('change', () => {
        hasUnsavedChanges = true;
      });
    });
    
    window.addEventListener('beforeunload', (e) => {
      if (hasUnsavedChanges) {
        e.preventDefault();
        e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
      }
    });

    // Initialize on load
    document.addEventListener('DOMContentLoaded', function() {
      // Animate modal entrance
      setTimeout(() => {
        document.getElementById('editJobModal').classList.add('active');
        document.getElementById('vignetteOverlay').classList.add('active');
      }, 100);
    });
  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>