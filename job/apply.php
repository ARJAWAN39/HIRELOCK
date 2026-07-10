<?php
require '../db_connect.php';

$job_id = isset($_GET['job_id']) ? (int)$_GET['job_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);

// Fetch job details
$stmt = $conn->prepare("
    SELECT j.*, c.company_name, c.logo, c.description as company_description, c.website as company_website,
           c.industry, c.company_size, c.city as company_city, c.state as company_state
    FROM job_postings j
    JOIN companies c ON j.company_id = c.id
    WHERE j.id = ? AND j.status = 'active'
");
$stmt->bind_param("i", $job_id);
$stmt->execute();
$job = $stmt->get_result()->fetch_assoc();

if (!$job) {
    die("Job not found or is no longer active.");
}

$success = false;
$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $candidate_name = trim($_POST['name']);
    $candidate_email = trim($_POST['email']);
    $candidate_phone = trim($_POST['phone']);
    $nric_passport = trim($_POST['nric']);
    $current_position = trim($_POST['current_position']);
    $current_company = trim($_POST['current_company']);
    $experience_years = (int)$_POST['experience'];
    $notice_period = trim($_POST['notice_period']);
    $expected_salary = trim($_POST['expected_salary']);
    $availability_date = !empty($_POST['availability_date']) ? $_POST['availability_date'] : null;
    
    // Handle File Upload
    $resume_path = "";
    if (isset($_FILES['resume']) && $_FILES['resume']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = "../uploads/resumes/";
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_ext = pathinfo($_FILES['resume']['name'], PATHINFO_EXTENSION);
        $file_name = "resume_" . time() . "_" . bin2hex(random_bytes(4)) . "." . $file_ext;
        $resume_path = "uploads/resumes/" . $file_name;
        
        if (!move_uploaded_file($_FILES['resume']['tmp_name'], $upload_dir . $file_name)) {
            $error = "Failed to upload resume.";
        }
    } else {
        $error = "Please upload your resume (PDF only).";
    }

    if (empty($candidate_name) || empty($candidate_email) || empty($candidate_phone) || empty($nric_passport)) {
        $error = "Required fields (Name, Email, Phone, NRIC) are missing.";
    }

    if (empty($error)) {
        $tracking_token = bin2hex(random_bytes(16));
        $ins = $conn->prepare("
            INSERT INTO applications (
                job_id, candidate_name, candidate_email, candidate_phone, 
                nric_passport, current_position, current_company, 
                experience_years, notice_period, expected_salary, 
                availability_date, resume_path, tracking_token, status, created_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
        ");
        $ins->bind_param(
            "issssssisssss", 
            $job_id, $candidate_name, $candidate_email, $candidate_phone,
            $nric_passport, $current_position, $current_company,
            $experience_years, $notice_period, $expected_salary,
            $availability_date, $resume_path, $tracking_token
        );
        
        if ($ins->execute()) {
            $success = true;
            $tracking_url = BASE_URL . "job/status.php?token=" . $tracking_token;
        } else {
            $error = "System error: " . $conn->error;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Job Application | <?php echo htmlspecialchars($job['job_title']); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
        
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        
        .premium-bg {
            background-color: #f8fafc;
            background-image: radial-gradient(at 0% 0%, hsla(220,100%,95%,1) 0, transparent 50%), 
                              radial-gradient(at 50% 0%, hsla(210,100%,98%,1) 0, transparent 50%),
                              radial-gradient(at 100% 0%, hsla(200,100%,95%,1) 0, transparent 50%);
        }

        .glass-card {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.5);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.05);
        }

        .step-inactive { opacity: 0.3; filter: grayscale(1); }
        .step-active { opacity: 1; filter: none; }
        
        .form-input {
            width: 100%;
            background: white;
            border: 1px solid #e2e8f0;
            padding: 0.875rem 1.25rem;
            border-radius: 1rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            outline: none;
        }

        .form-input:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
        }

        .btn-premium {
            background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%);
            transition: all 0.3s ease;
        }

        .btn-premium:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(37, 99, 235, 0.4);
        }

        .btn-secondary {
            background: white;
            border: 2px solid #e2e8f0;
            color: #64748b;
            transition: all 0.3s ease;
        }

        .btn-secondary:hover {
            border-color: #3b82f6;
            color: #3b82f6;
            background: #f0f9ff;
        }

        .progress-bar {
            height: 4px;
            background: #e2e8f0;
            border-radius: 2px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #2563eb, #4f46e5);
            transition: width 0.5s ease;
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .animate-slide-up { animation: slideUp 0.6s ease forwards; }
    </style>
</head>
<body class="premium-bg min-h-screen py-8 lg:py-16 px-4">
    <div class="max-w-6xl mx-auto">
        <!-- Logo & Brand -->
        <div class="flex items-center justify-center gap-3 mb-12">
            <div class="relative w-11 h-11 bg-gradient-to-br from-blue-600 to-indigo-600 rounded-xl flex items-center justify-center overflow-hidden shadow-sm shrink-0">
                <div class="relative w-9 h-9 bg-white rounded-lg flex items-center justify-center z-10">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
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
            <span class="text-2xl font-black text-slate-800 tracking-tight">HIRE<span class="bg-gradient-to-r from-blue-600 to-indigo-600 bg-clip-text text-transparent">LOCK</span></span>
        </div>

        <?php if ($success): ?>
            <!-- Success View -->
            <div class="glass-card rounded-[2.5rem] p-12 text-center animate-slide-up">
                <div class="w-24 h-24 bg-green-50 text-green-500 rounded-full flex items-center justify-center mx-auto mb-8 border-4 border-white shadow-sm font-bold text-4xl">
                    <i class="fas fa-check"></i>
                </div>
                <h2 class="text-4xl font-extrabold text-slate-900 mb-4 tracking-tight">Application Received</h2>
                <p class="text-slate-600 text-lg mb-8 leading-relaxed">
                    Thank you for applying for the <span class="font-bold text-blue-600"><?php echo htmlspecialchars($job['job_title']); ?></span> position.<br>
                    Our recruitment team at <span class="font-semibold"><?php echo htmlspecialchars($job['company_name']); ?></span> will review your profile shortly.
                </p>

                <div class="bg-blue-50/50 border border-blue-100 rounded-3xl p-8 mb-10 max-w-lg mx-auto">
                    <h3 class="text-sm font-extrabold text-blue-600 uppercase tracking-widest mb-3">Track Your Application</h3>
                    <p class="text-slate-500 text-sm mb-6 font-medium">You can check your application progress at any time using our modern tracking portal. No tracking links or passwords needed.</p>
                    
                    <a href="track.php" class="btn-premium text-white w-full py-4 rounded-xl font-bold flex items-center justify-center gap-2 group">
                        Go to Tracking Portal
                        <i class="fas fa-arrow-right text-xs opacity-50 group-hover:translate-x-1 transition-transform"></i>
                    </a>
                </div>

                <p class="text-xs text-slate-400 font-medium">We have also sent a confirmation step to your email for your records.</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start animate-slide-up">
                <!-- Left Column: Branding, Specs & Details -->
                <div class="space-y-6 lg:col-span-1">
                    <!-- Company Profile -->
                    <div class="glass-card rounded-3xl p-6 md:p-8 space-y-6">
                        <div class="flex items-center gap-4 border-b border-slate-100 pb-4">
                            <?php if (!empty($job['logo'])): ?>
                                <img src="../<?= htmlspecialchars($job['logo']) ?>" alt="Logo" class="w-14 h-14 rounded-xl bg-white p-1.5 border border-slate-100 object-contain shadow-sm shrink-0">
                            <?php else: ?>
                                <div class="w-14 h-14 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white flex items-center justify-center text-xl font-bold shrink-0">
                                    <?= strtoupper(substr($job['company_name'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <div>
                                <h3 class="font-bold text-slate-900 leading-tight"><?= htmlspecialchars($job['company_name']) ?></h3>
                                <?php if (!empty($job['industry'])): ?>
                                    <p class="text-xs text-blue-600 font-semibold mt-0.5"><?= htmlspecialchars($job['industry']) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!empty($job['company_description'])): ?>
                        <div class="text-xs leading-relaxed">
                            <p class="font-extrabold text-slate-700 text-xs mb-2 uppercase tracking-wider">About Company</p>
                            <p class="text-left text-slate-500 leading-relaxed"><?= nl2br(htmlspecialchars($job['company_description'])) ?></p>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($job['company_website'])): ?>
                        <a href="<?= htmlspecialchars($job['company_website']) ?>" target="_blank" class="w-full inline-flex items-center justify-center gap-2 bg-slate-50 border border-slate-200/80 hover:bg-blue-50 hover:text-blue-600 hover:border-blue-300 hover:shadow-md text-slate-600 py-3.5 rounded-xl text-xs font-bold transition-all duration-300 transform hover:-translate-y-0.5">
                            <i class="fas fa-globe"></i> Visit Company Website
                        </a>
                        <?php endif; ?>
                    </div>

                    <!-- Job Specifications -->
                    <div class="glass-card rounded-3xl p-6 md:p-8 space-y-6">
                        <h3 class="text-lg font-bold text-slate-900 border-b border-slate-100 pb-3 flex items-center gap-2">
                            <i class="fas fa-briefcase text-blue-600"></i> Job Specifications
                        </h3>
                        <ul class="space-y-4 text-sm font-medium text-slate-600">
                            <li class="flex items-center gap-3">
                                <div class="w-8 h-8 bg-blue-50 text-blue-600 rounded-lg flex items-center justify-center shrink-0">
                                    <i class="fas fa-map-marker-alt"></i>
                                </div>
                                <div>
                                    <p class="text-xs text-slate-400">Location</p>
                                    <p><?= htmlspecialchars($job['location'] . ($job['state'] ? ', ' . $job['state'] : '')) ?></p>
                                </div>
                            </li>
                            <li class="flex items-center gap-3">
                                <div class="w-8 h-8 bg-indigo-50 text-indigo-600 rounded-lg flex items-center justify-center shrink-0">
                                    <i class="fas fa-clock"></i>
                                </div>
                                <div>
                                    <p class="text-xs text-slate-400">Job Type</p>
                                    <p class="capitalize"><?= htmlspecialchars($job['job_type']) ?></p>
                                </div>
                            </li>
                            <li class="flex items-center gap-3">
                                <div class="w-8 h-8 bg-purple-50 text-purple-600 rounded-lg flex items-center justify-center shrink-0">
                                    <i class="fas fa-money-bill-wave"></i>
                                </div>
                                <div>
                                    <p class="text-xs text-slate-400">Salary Range</p>
                                    <p><?= htmlspecialchars($job['salary_range'] ?: 'Not specified') ?></p>
                                </div>
                            </li>
                            <?php if ($job['experience_years'] > 0): ?>
                            <li class="flex items-center gap-3">
                                <div class="w-8 h-8 bg-pink-50 text-pink-600 rounded-lg flex items-center justify-center shrink-0">
                                    <i class="fas fa-star"></i>
                                </div>
                                <div>
                                    <p class="text-xs text-slate-400">Required Experience</p>
                                    <p><?= htmlspecialchars($job['experience_years']) ?>+ Years</p>
                                </div>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </div>

                    <!-- Job Details -->
                    <?php if (!empty($job['job_description']) || !empty($job['job_requirements'])): ?>
                    <div class="glass-card rounded-3xl p-6 md:p-8 space-y-6">
                        <?php if (!empty($job['job_description'])): ?>
                        <div>
                            <h3 class="text-lg font-bold text-slate-900 mb-3 border-b border-slate-100 pb-2">Job Description</h3>
                            <div class="text-sm text-slate-600 leading-relaxed font-medium prose max-w-none">
                                <?= $job['job_description'] ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($job['job_requirements'])): ?>
                        <div>
                            <h3 class="text-lg font-bold text-slate-900 mb-3 border-b border-slate-100 pb-2">Requirements</h3>
                            <div class="text-sm text-slate-600 leading-relaxed font-medium prose max-w-none">
                                <?= $job['job_requirements'] ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Right Column: Main Application Form (2 cols wide) -->
                <div class="lg:col-span-2 space-y-6">

                    <!-- Main Application View Card -->
                    <div class="glass-card rounded-[2.5rem] overflow-hidden">
                        <!-- Header Status Bar -->
                        <div class="p-8 lg:p-12 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-6">
                            <div>
                                <div class="flex items-center gap-3 mb-2">
                                     <span class="bg-blue-50 text-blue-600 text-[10px] font-extrabold px-2.5 py-1 rounded-md uppercase tracking-widest">
                                        <?php echo htmlspecialchars($job['job_type']); ?>
                                    </span>
                                    <span class="text-slate-300">|</span>
                                    <span class="text-slate-500 text-sm font-medium">Ref: #<?php echo $job['id']; ?></span>
                                </div>
                                <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight leading-none mb-3">
                                    Apply for <?php echo htmlspecialchars($job['job_title']); ?>
                                </h2>
                                <p class="text-slate-500 font-medium">
                                    <i class="fas fa-building mr-1.5 opacity-50"></i> <?php echo htmlspecialchars($job['company_name']); ?>
                                </p>
                            </div>
                        </div>

                <!-- Multistep Progress -->
                <div class="px-8 lg:px-12 pt-8 pb-4">
                    <div class="flex items-center justify-between mb-2">
                         <span id="step-label" class="text-xs font-bold uppercase tracking-widest text-blue-600">Personal Information</span>
                         <span id="step-count" class="text-xs font-bold text-slate-400 uppercase tracking-widest">Step 1 of 3</span>
                    </div>
                    <div class="progress-bar">
                        <div id="progress-fill" class="progress-fill" style="width: 33.33%"></div>
                    </div>
                </div>

                <!-- Form Content -->
                <div class="p-8 lg:p-12">
                    <?php if ($error): ?>
                        <div class="bg-red-50 border border-red-100 text-red-600 p-5 rounded-2xl mb-8 flex items-center gap-4">
                            <div class="w-10 h-10 bg-white rounded-xl flex items-center justify-center shadow-sm">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <p class="font-medium"><?php echo $error; ?></p>
                        </div>
                    <?php endif; ?>

                    <form id="appForm" action="" method="POST" enctype="multipart/form-data">
                        <!-- Step 1: Personal -->
                        <div id="step1" class="space-y-8 animate-slide-up">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-2 px-1">Full Name <span class="text-red-500">*</span></label>
                                    <input type="text" name="name" required class="form-input" placeholder="John Doe">
                                </div>
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-2 px-1">Email <span class="text-red-500">*</span></label>
                                    <input type="email" name="email" required class="form-input" placeholder="john@example.com">
                                </div>
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-2 px-1">Mobile No. <span class="text-red-500">*</span></label>
                                    <input type="tel" name="phone" required class="form-input" placeholder="+60123456789">
                                </div>
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-2 px-1">NRIC / Passport No. <span class="text-red-500">*</span></label>
                                    <input type="text" name="nric" required class="form-input" placeholder="XXXXXX-XX-XXXX">
                                </div>
                            </div>
                            <div class="flex justify-end pt-4">
                                <button type="button" onclick="nextStep(2)" class="btn-premium text-white px-10 py-4 rounded-2xl font-bold flex items-center gap-2">
                                    Next: Career Info
                                    <i class="fas fa-arrow-right text-xs opacity-50"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Step 2: Career Info -->
                        <div id="step2" class="hidden space-y-8">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-2 px-1">Current / Most Recent Position</label>
                                    <input type="text" name="current_position" class="form-input" placeholder="Senior Developer">
                                </div>
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-2 px-1">Company</label>
                                    <input type="text" name="current_company" class="form-input" placeholder="Global Tech Sdn Bhd">
                                </div>
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-2 px-1">Total Experience (Years)</label>
                                    <input type="number" name="experience" class="form-input" min="0" value="0">
                                </div>
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-2 px-1">Expected Monthly Salary (RM)</label>
                                    <input type="text" name="expected_salary" class="form-input" placeholder="5,000.00">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-sm font-bold text-slate-700 mb-2 px-1">Notice Period / Availability</label>
                                    <input type="text" name="notice_period" class="form-input" placeholder="1 month / Immediately">
                                </div>
                            </div>
                            <div class="flex justify-between items-center pt-4">
                                <button type="button" onclick="nextStep(1)" class="text-slate-400 font-bold px-4 py-2 hover:text-slate-600 transition-colors">
                                    <i class="fas fa-chevron-left mr-2"></i> Previous
                                </button>
                                <button type="button" onclick="nextStep(3)" class="btn-premium text-white px-10 py-4 rounded-2xl font-bold flex items-center gap-2">
                                    Next: Resume Upload
                                    <i class="fas fa-arrow-right text-xs opacity-50"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Step 3: Resume -->
                        <div id="step3" class="hidden space-y-8">
                            <div class="bg-blue-50/50 rounded-2xl p-8 border border-blue-100 text-center">
                                <div class="w-16 h-16 bg-white rounded-2xl shadow-sm flex items-center justify-center mx-auto mb-4 border border-white">
                                    <i class="fas fa-file-pdf text-2xl text-red-500"></i>
                                </div>
                                <h3 class="text-lg font-bold text-slate-900 mb-2">Upload Your Curriculum Vitae</h3>
                                <p class="text-sm text-slate-500 mb-6 max-w-sm mx-auto">Please upload your latest resume in PDF format. Certificates can be attached later.</p>
                                
                                <label class="block cursor-pointer group">
                                    <div id="drop-zone" class="bg-white border-2 border-dashed border-slate-200 rounded-3xl p-10 hover:border-blue-500 transition-all duration-300">
                                        <div class="flex flex-col items-center">
                                            <i class="fas fa-cloud-upload-alt text-4xl text-slate-200 group-hover:text-blue-500 mb-4 transition-colors"></i>
                                            <span id="file-name-display" class="font-bold text-slate-700 text-lg">Choose File</span>
                                            <span class="text-xs text-slate-400 uppercase tracking-widest mt-1">PDF Only (Max 5MB)</span>
                                        </div>
                                        <input type="file" name="resume" class="hidden" required accept=".pdf" onchange="handleFile(this)">
                                    </div>
                                </label>
                            </div>

                            <div class="bg-slate-50 rounded-2xl p-6 flex gap-4">
                                <input type="checkbox" required id="declaration" class="mt-1 w-5 h-5 rounded-md border-slate-300 text-blue-600 outline-none">
                                <label for="declaration" class="text-xs text-slate-500 leading-relaxed font-medium">
                                    I hereby declare that the particulars in this application form are true to the best of my knowledge. I understand that any false declaration may lead to dismissal from service if employed.
                                </label>
                            </div>

                            <div class="flex justify-between items-center pt-4">
                                <button type="button" onclick="nextStep(2)" class="text-slate-400 font-bold px-4 py-2 hover:text-slate-600 transition-colors">
                                    <i class="fas fa-chevron-left mr-2"></i> Previous
                                </button>
                                <button type="submit" class="btn-premium text-white px-12 py-4 rounded-2xl font-black text-lg shadow-xl shadow-blue-500/20 active:scale-95 transition-all">
                                    SUBMIT APPLICATION
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div> <!-- Close Form glass-card -->
        </div> <!-- Close right column lg:col-span-2 -->
    </div> <!-- Close grid div -->
        <?php endif; ?>

        <div class="text-center mt-12 text-slate-400 text-[10px] font-bold uppercase tracking-[0.2em]">
            &copy; <?php echo date('Y'); ?> HIRELOCK SECURE RECRUITMENT
        </div>
    </div>

    <script>
        function nextStep(step) {
            // Validate previous step before moving (simple check)
            if (step > 1) {
                const prev = step - 1;
                const inputs = document.querySelectorAll(`#step${prev} [required]`);
                let valid = true;
                inputs.forEach(input => {
                    if (!input.value) {
                        input.classList.add('border-red-500');
                        valid = false;
                    } else {
                        input.classList.remove('border-red-500');
                    }
                });
                if (!valid) return;
            }

            // UI Transitions
            const steps = [1, 2, 3];
            const labels = ["Personal Information", "Career History", "Review & Resume"];
            
            steps.forEach(s => {
                const el = document.getElementById('step' + s);
                if (s === step) {
                    el.classList.remove('hidden');
                    el.classList.add('animate-slide-up');
                } else {
                    el.classList.add('hidden');
                    el.classList.remove('animate-slide-up');
                }
            });

            // Update Progress
            const fill = document.getElementById('progress-fill');
            const label = document.getElementById('step-label');
            const count = document.getElementById('step-count');
            
            fill.style.width = (step / 3 * 100) + '%';
            label.textContent = labels[step-1];
            count.textContent = `Step ${step} of 3`;
            
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function handleFile(input) {
            const display = document.getElementById('file-name-display');
            const dropzone = document.getElementById('drop-zone');
            if (input.files && input.files[0]) {
                const name = input.files[0].name;
                display.textContent = name;
                dropzone.classList.remove('border-slate-200');
                dropzone.classList.add('border-green-500', 'bg-green-50/30');
            }
        }
    </script>
</body>
</html>
