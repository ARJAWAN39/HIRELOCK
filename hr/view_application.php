<?php
session_start();
require '../db_connect.php';

// Protect route - only HR users
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$company_id = $_SESSION['company_id'];

// Handle Status Update
if (isset($_POST['update_status'])) {
    $new_status = $_POST['status'];
    $upd = $conn->prepare("UPDATE applications SET status = ? WHERE id = ?");
    $upd->bind_param("si", $new_status, $id);
    $upd->execute();
    header("Location: view_application.php?id=$id&updated=1");
    exit;
}

// Handle HM Assignment
if (isset($_POST['assign_hm'])) {
    $hm_id = (int)$_POST['hm_id'];
    $assigned_to = $hm_id > 0 ? $hm_id : 'NULL';
    $conn->query("UPDATE applications SET assigned_to = $assigned_to WHERE id = $id");
    header("Location: view_application.php?id=$id&assigned=1");
    exit;
}

// Handle Notes Update
if (isset($_POST['save_notes'])) {
    $notes = $_POST['notes'];
    $upd = $conn->prepare("UPDATE applications SET notes = ? WHERE id = ?");
    $upd->bind_param("si", $notes, $id);
    $upd->execute();
    header("Location: view_application.php?id=$id&noted=1");
    exit;
}

// Fetch application details
$query = "
    SELECT a.*, j.job_title 
    FROM applications a
    JOIN job_postings j ON a.job_id = j.id
    WHERE a.id = ? AND j.company_id = ?
";
$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $id, $company_id);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();

if (!$app) {
    die("Application not found.");
}

// Handle Candidate Ban
if (isset($_POST['ban_candidate'])) {
    $comp = $conn->query("SELECT blacklisted_candidates_json FROM companies WHERE id = " . (int)$company_id)->fetch_assoc();
    $blacklist = json_decode($comp['blacklisted_candidates_json'] ?? '[]', true);
    if (!is_array($blacklist)) $blacklist = [];
    
    $blacklist[] = [
        'email' => $app['candidate_email'],
        'nric' => '',
        'reason' => trim($_POST['ban_reason']),
        'date' => date('Y-m-d H:i:s'),
        'added_by' => $_SESSION['user_id'],
        'added_by_name' => $_SESSION['name']
    ];
    
    $stmt = $conn->prepare("UPDATE companies SET blacklisted_candidates_json = ? WHERE id = ?");
    $json = json_encode($blacklist);
    $stmt->bind_param("si", $json, $company_id);
    $stmt->execute();
    
    $conn->query("UPDATE applications SET is_do_not_hire = 1, status = 'rejected' WHERE id = $id");
    header("Location: view_application.php?id=$id&banned=1");
    exit;
}

// Handle Anonymization
if (isset($_POST['anonymize_candidate'])) {
    $conn->query("UPDATE applications SET candidate_name = 'Anonymized Data', candidate_email = 'anonymized@hirelock.local', candidate_phone = 'Deleted', resume_path = 'Deleted', parsed_resume_json = '{}', is_do_not_hire = 0 WHERE id = $id");
    header("Location: view_application.php?id=$id&anonymized=1");
    exit;
}

// Fetch Candidate History
$history_stmt = $conn->prepare("
    SELECT a.id, j.job_title, a.status, a.created_at 
    FROM applications a 
    JOIN job_postings j ON a.job_id = j.id 
    WHERE a.candidate_email = ? AND a.id != ? AND j.company_id = ? 
    ORDER BY a.created_at DESC
");
$history_stmt->bind_param("sii", $app['candidate_email'], $id, $company_id);
$history_stmt->execute();
$candidate_history = $history_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$history_stmt->close();

// Fetch Hiring Managers
$hm_res = $conn->query("SELECT id, name FROM users WHERE company_id = " . (int)$company_id . " AND role = 'hiring_manager'");
$hiring_managers = $hm_res ? $hm_res->fetch_all(MYSQLI_ASSOC) : [];

$has_insights = !empty($app['match_score']);
$insights = json_decode($app['ai_insights'] ?? '{}', true);
$parsed_profile = json_decode($app['parsed_resume_json'] ?? '{}', true);
$parsed_skills = isset($parsed_profile['skills']) && is_array($parsed_profile['skills']) ? $parsed_profile['skills'] : [];
$parsed_education = isset($parsed_profile['education']) && is_array($parsed_profile['education']) ? $parsed_profile['education'] : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Application Details | HIRELOCK</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background-color: #f8fafc; }
        .glass-card { background: white; border: 1px solid #e2e8f0; border-radius: 1rem; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); }
    </style>
</head>
<body class="text-slate-800">
    <div class="max-w-5xl mx-auto p-4 md:p-8">
        <?php if (isset($_GET['updated'])): ?>
        <div class="bg-green-100 border border-green-200 text-green-700 px-4 py-3 rounded-xl mb-6 flex items-center gap-3 animate-bounce">
            <i class="fas fa-check-circle"></i> Candidate status updated successfully.
        </div>
        <?php endif; ?>
        <?php if (isset($_GET['noted'])): ?>
        <div class="bg-blue-100 border border-blue-200 text-blue-700 px-4 py-3 rounded-xl mb-6 flex items-center gap-3">
            <i class="fas fa-info-circle"></i> Note saved for this candidate.
        </div>
        <?php endif; ?>
        
        <?php if (isset($_GET['assigned'])): ?>
        <div class="bg-indigo-100 border border-indigo-200 text-indigo-700 px-4 py-3 rounded-xl mb-6 flex items-center gap-3">
            <i class="fas fa-user-tie"></i> Candidate successfully assigned to a Hiring Manager.
        </div>
        <?php endif; ?>
        
        <?php if (isset($_GET['banned'])): ?>
        <div class="bg-red-100 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-6 flex items-center gap-3">
            <i class="fas fa-ban"></i> Candidate added to Do Not Hire list and rejected.
        </div>
        <?php endif; ?>
        <?php if (isset($_GET['anonymized'])): ?>
        <div class="bg-slate-100 border border-slate-300 text-slate-700 px-4 py-3 rounded-xl mb-6 flex items-center gap-3">
            <i class="fas fa-user-secret"></i> Candidate data has been permanently anonymized.
        </div>
        <?php endif; ?>
        
        <?php if ($app['is_do_not_hire']): ?>
        <div class="bg-red-600 text-white shadow-lg px-6 py-4 rounded-xl mb-6 flex items-center gap-4 animate-pulse">
            <i class="fas fa-exclamation-triangle text-3xl"></i>
            <div>
                <h3 class="font-bold text-lg">DO NOT HIRE</h3>
                <p class="text-sm opacity-90">This candidate is on your company's Blacklist. Review with extreme caution.</p>
            </div>
        </div>
        <?php endif; ?>

        <a href="candidates.php" class="inline-flex items-center text-slate-500 hover:text-blue-600 mb-6 transition-colors font-medium">
            <i class="fas fa-arrow-left mr-2"></i> Back to Candidates
        </a>

        <!-- Candidate Header -->
        <div class="glass-card p-6 mb-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 border-l-4 border-l-blue-600">
            <div class="flex items-center gap-4">
                <div class="w-16 h-16 rounded-full bg-slate-100 flex items-center justify-center text-2xl font-bold text-slate-400">
                    <?php echo strtoupper(substr($app['candidate_name'], 0, 1)); ?>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-slate-900"><?php echo htmlspecialchars($app['candidate_name']); ?></h1>
                    <div class="text-slate-500 font-medium text-sm mt-0.5">
                        <?php echo htmlspecialchars($app['job_title']); ?>
                    </div>
                    <div class="flex items-center gap-3 mt-2 text-xs text-slate-400">
                        <span><i class="far fa-envelope mr-1"></i><?php echo htmlspecialchars($app['candidate_email']); ?></span>
                        <span><i class="fas fa-phone mr-1"></i><?php echo htmlspecialchars($app['candidate_phone'] ?: '-'); ?></span>
                    </div>
                </div>
            </div>
            <div class="text-right">
                <?php 
                $badge_class = 'bg-slate-100 text-slate-600';
                if ($app['status'] == 'shortlisted') $badge_class = 'bg-green-100 text-green-700';
                if ($app['status'] == 'hired') $badge_class = 'bg-blue-100 text-blue-700';
                if ($app['status'] == 'rejected') $badge_class = 'bg-red-100 text-red-700';
                ?>
                <span class="<?php echo $badge_class; ?> px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider">
                    <?php echo ucfirst($app['status']); ?>
                </span>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
            <!-- Left Info Pane (Optional minor details) -->
            <div class="lg:col-span-4 space-y-6">
                <div class="glass-card p-6">
                    <h3 class="font-bold text-slate-900 mb-4 pb-2 border-b border-slate-100">Candidate Details</h3>
                    <div class="space-y-4 text-sm">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Experience</p>
                            <p class="font-medium text-slate-900"><?php echo htmlspecialchars($app['experience_years']); ?> Years</p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Current Role</p>
                            <p class="font-medium text-slate-900"><?php echo htmlspecialchars($app['current_position'] ?: '-'); ?></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Current Company</p>
                            <p class="font-medium text-slate-900"><?php echo htmlspecialchars($app['current_company'] ?: '-'); ?></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Expected Salary</p>
                            <p class="font-medium text-blue-600">RM <?php echo htmlspecialchars($app['expected_salary'] ?: '-'); ?></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Notice Period</p>
                            <p class="font-medium text-slate-900"><?php echo htmlspecialchars($app['notice_period'] ?: 'Immediately'); ?></p>
                        </div>
                    </div>
                </div>

                <div class="glass-card p-6">
                    <h3 class="font-bold text-slate-900 mb-4 pb-2 border-b border-slate-100">Parsed Resume Profile</h3>
                    <?php if (!empty($parsed_profile)): ?>
                    <div class="space-y-4 text-sm">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">AI Summary</p>
                            <p class="font-medium text-slate-900"><?php echo htmlspecialchars($parsed_profile['summary'] ?? '-'); ?></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Detected Name</p>
                            <p class="font-medium text-slate-900"><?php echo htmlspecialchars($parsed_profile['full_name'] ?? '-'); ?></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Detected Email</p>
                            <p class="font-medium text-slate-900"><?php echo htmlspecialchars($parsed_profile['email'] ?? '-'); ?></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Detected Phone</p>
                            <p class="font-medium text-slate-900"><?php echo htmlspecialchars($parsed_profile['phone'] ?? '-'); ?></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Detected Role</p>
                            <p class="font-medium text-slate-900"><?php echo htmlspecialchars($parsed_profile['current_role'] ?? '-'); ?></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Detected Experience</p>
                            <p class="font-medium text-slate-900"><?php echo !empty($parsed_profile['years_experience']) ? htmlspecialchars($parsed_profile['years_experience']) . ' Years' : '-'; ?></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Education</p>
                            <p class="font-medium text-slate-900"><?php echo !empty($parsed_education) ? htmlspecialchars(implode(' | ', $parsed_education)) : '-'; ?></p>
                        </div>
                    </div>
                    <?php else: ?>
                    <p class="text-slate-400 text-sm italic">Run the analyzer to generate a structured resume profile.</p>
                    <?php endif; ?>
                </div>
                
                <!-- Candidate History Card -->
                <div class="glass-card p-6 border-t-4 border-indigo-500">
                    <h3 class="font-bold text-slate-900 mb-4 pb-2 border-b border-slate-100 flex items-center gap-2">
                        <i class="fas fa-history text-indigo-500"></i> Past Applications
                    </h3>
                    <?php if (empty($candidate_history)): ?>
                        <p class="text-xs text-slate-400 italic">No previous applications found for this candidate.</p>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($candidate_history as $hist): ?>
                            <a href="view_application.php?id=<?= $hist['id'] ?>" class="block p-3 rounded-lg border border-slate-100 hover:border-indigo-300 hover:bg-indigo-50/30 transition-colors">
                                <p class="text-sm font-bold text-slate-800"><?= htmlspecialchars($hist['job_title']) ?></p>
                                <div class="flex items-center justify-between mt-1">
                                    <span class="text-[10px] text-slate-400"><?= date('M d, Y', strtotime($hist['created_at'])) ?></span>
                                    <span class="text-[10px] font-bold uppercase tracking-wider <?= $hist['status'] == 'rejected' ? 'text-red-500' : ($hist['status'] == 'hired' ? 'text-blue-500' : 'text-slate-500') ?>">
                                        <?= htmlspecialchars($hist['status']) ?>
                                    </span>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Compliance & Security Card -->
                <div class="glass-card p-6 border-t-4 border-red-500 bg-red-50/10 mt-6">
                    <h3 class="font-bold text-slate-900 mb-4 pb-2 border-b border-red-100 flex items-center gap-2">
                        <i class="fas fa-shield-alt text-red-500"></i> Compliance & Security
                    </h3>
                    
                    <?php if (!$app['is_do_not_hire'] && $app['candidate_name'] !== 'Anonymized Data'): ?>
                    <form action="" method="POST" class="mb-4" onsubmit="return confirm('Are you sure you want to ban this candidate? They will be added to the company Do Not Hire list.');">
                        <input type="text" name="ban_reason" required placeholder="Reason for ban..." class="w-full text-xs p-2 border border-red-200 rounded mb-2 outline-none focus:border-red-500">
                        <button type="submit" name="ban_candidate" class="w-full bg-red-100 hover:bg-red-600 text-red-700 hover:text-white py-2 rounded text-xs font-bold transition-colors flex items-center justify-center gap-2">
                            <i class="fas fa-user-slash"></i> Ban Candidate (DNH)
                        </button>
                    </form>
                    <?php endif; ?>
                    
                    <?php if ($app['candidate_name'] !== 'Anonymized Data'): ?>
                    <form action="" method="POST" onsubmit="return confirm('WARNING: This will permanently wipe all personal info (Right to Erasure) to comply with data privacy laws. Resume will be deleted. Proceed?');">
                        <button type="submit" name="anonymize_candidate" class="w-full border border-slate-300 text-slate-600 hover:bg-slate-800 hover:text-white py-2 rounded text-xs font-bold transition-colors flex items-center justify-center gap-2">
                            <i class="fas fa-user-secret"></i> Anonymize Data (PDPA)
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Main Pane (Wireframe Match) -->
            <div class="lg:col-span-8 space-y-6">
                
                <!-- Skills Card -->
                <div class="glass-card px-8 py-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-sm text-slate-500 font-medium">Skills</h3>
                        <?php if ($has_insights): ?>
                            <span class="text-sm font-bold <?php echo $app['match_score'] >= 75 ? 'text-green-600' : ($app['match_score'] >= 50 ? 'text-amber-500' : 'text-red-500'); ?>">
                                Score: <?php echo htmlspecialchars($app['match_score']); ?>%
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if ($has_insights && !empty($insights['strengths'])): ?>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach($insights['strengths'] as $skill): ?>
                                <span class="bg-blue-50 text-blue-600 px-4 py-1.5 rounded-full text-xs font-semibold">
                                    <?php echo htmlspecialchars($skill); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php elseif (!$has_insights): ?>
                        <p class="text-slate-400 text-sm italic">Analyze resume to extract skills.</p>
                    <?php else: ?>
                        <p class="text-slate-400 text-sm italic">No exact matching skills found.</p>
                    <?php endif; ?>

                    <?php if (!empty($parsed_skills)): ?>
                    <div class="mt-5 pt-5 border-t border-slate-100">
                        <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-2">Parsed Resume Skills</p>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach($parsed_skills as $skill): ?>
                                <span class="bg-slate-100 text-slate-700 px-4 py-1.5 rounded-full text-xs font-semibold">
                                    <?php echo htmlspecialchars($skill); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Resume Summary Placeholder -->
                <div class="glass-card p-8 relative overflow-hidden flex flex-col h-auto min-h-[180px] justify-between">
                    <div>
                        <div class="flex items-center gap-3 mb-4">
                            <i class="far fa-file-alt text-slate-400 text-lg"></i>
                            <h3 class="text-slate-700 font-medium text-sm">Resume Summary Placeholder</h3>
                        </div>
                        
                        <div id="ai-loading" class="hidden py-4 text-center">
                            <i class="fas fa-spinner fa-spin text-2xl text-blue-500 mb-2"></i>
                            <p class="text-xs font-medium text-slate-600 animate-pulse">Running Candidate Analyzer Engine...</p>
                        </div>

                        <div id="ai-results" class="<?php echo $has_insights ? '' : 'hidden'; ?> mb-8">
                            <p class="text-slate-600 leading-relaxed text-sm">
                                <?php echo htmlspecialchars($insights['summary'] ?? ''); ?>
                            </p>
                            
                            <?php if ($has_insights && !empty($insights['weaknesses'])): ?>
                            <div class="mt-4">
                                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1.5">Missing Requirements</p>
                                <p class="text-sm text-slate-500"><?php echo htmlspecialchars(implode(', ', $insights['weaknesses'])); ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="flex items-center gap-4 mt-auto">
                        <a href="../<?php echo htmlspecialchars($app['resume_path']); ?>" target="_blank" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded text-sm font-medium flex items-center gap-2 transition-colors">
                            <i class="fas fa-download opacity-75"></i> Download Resume
                        </a>
                        <button id="btn-analyze" onclick="analyzeResume(<?php echo $app['id']; ?>)" class="text-slate-400 hover:text-blue-600 text-xs font-semibold flex items-center gap-1.5 px-2 py-2 transition-colors ml-auto underline decoration-slate-300 underline-offset-4">
                            <i class="fas fa-sync-alt opacity-75"></i> <?php echo $has_insights ? 'Re-Analyze' : 'Run Analyzer'; ?>
                        </button>
                    </div>
                    <p id="ai-error" class="text-xs text-red-500 mt-2 font-medium hidden text-right"></p>
                </div>

                <!-- Actions Card -->
                <div class="glass-card p-8">
                    <h3 class="text-sm text-slate-500 font-medium mb-6">Actions</h3>
                    
                    <div class="flex flex-col sm:flex-row gap-4 mb-2">
                        <!-- Reviewed Action -->
                        <form action="" method="POST" class="flex-1">
                            <input type="hidden" name="status" value="reviewed">
                            <button type="submit" name="update_status" class="w-full bg-[#2563eb] hover:bg-[#1d4ed8] text-white py-3 rounded font-medium flex items-center justify-center gap-2 transition-all <?php echo $app['status'] == 'reviewed' ? 'ring-2 ring-blue-600 ring-offset-2' : ''; ?>">
                                <i class="far fa-eye opacity-75"></i> Reviewed
                            </button>
                        </form>
                        <!-- Shortlist Action -->
                        <form action="" method="POST" class="flex-1">
                            <input type="hidden" name="status" value="shortlisted">
                            <button type="submit" name="update_status" class="w-full bg-[#16a34a] hover:bg-[#15803d] text-white py-3 rounded font-medium flex items-center justify-center gap-2 transition-all <?php echo $app['status'] == 'shortlisted' ? 'ring-2 ring-green-600 ring-offset-2' : ''; ?>">
                                <i class="far fa-thumbs-up opacity-75"></i> Shortlist
                            </button>
                        </form>
                        <!-- Reject Action -->
                        <form action="" method="POST" class="flex-1">
                            <input type="hidden" name="status" value="rejected">
                            <button type="submit" name="update_status" class="w-full bg-[#dc2626] hover:bg-[#b91c1c] text-white py-3 rounded font-medium flex items-center justify-center gap-2 transition-all <?php echo $app['status'] == 'rejected' ? 'ring-2 ring-red-600 ring-offset-2' : ''; ?>">
                                <i class="far fa-thumbs-down opacity-75"></i> Reject
                            </button>
                        </form>
                    </div>
                    <?php if ($app['status'] == 'hired'): ?>
                    <form action="" method="POST">
                        <input type="hidden" name="status" value="pending">
                        <button type="submit" name="update_status" class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 py-2 rounded text-xs font-medium transition-colors mt-2">
                            Revert Hired Status
                        </button>
                    </form>
                    <?php endif; ?>

                    <!-- Assign Hiring Manager -->
                    <?php if (!empty($hiring_managers)): ?>
                    <form action="" method="POST" class="mt-4 pt-4 border-t border-slate-100">
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-2">Assign to Hiring Manager</label>
                        <div class="flex gap-2">
                            <select name="hm_id" class="flex-1 text-sm border border-slate-200 rounded p-2 outline-none focus:border-indigo-500">
                                <option value="0">-- Unassigned --</option>
                                <?php foreach ($hiring_managers as $hm): ?>
                                    <option value="<?= $hm['id'] ?>" <?= ($app['assigned_to'] ?? 0) == $hm['id'] ? 'selected' : '' ?>><?= htmlspecialchars($hm['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" name="assign_hm" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded text-sm font-bold transition-colors">
                                Assign
                            </button>
                        </div>
                        <?php if (($app['hm_rating'] ?? 0) > 0): ?>
                        <div class="mt-4 p-4 bg-indigo-50 rounded-xl border border-indigo-100">
                            <p class="text-xs font-bold uppercase text-indigo-900 mb-2 flex items-center gap-2">
                                <i class="fas fa-star text-indigo-500"></i> HM Feedback
                            </p>
                            <div class="flex text-amber-400 mb-2 text-sm">
                                <?php for($i=1; $i<=5; $i++) echo $i <= $app['hm_rating'] ? '<i class="fas fa-star"></i>' : '<i class="far fa-star text-amber-200"></i>'; ?>
                            </div>
                            <p class="text-indigo-800 italic text-sm border-l-2 border-indigo-300 pl-3">"<?= htmlspecialchars($app['hm_notes']) ?>"</p>
                        </div>
                        <?php endif; ?>
                    </form>
                    <?php endif; ?>
                </div>

                <!-- Notes Card -->
                <div class="glass-card p-8">
                    <h3 class="text-sm text-slate-500 font-medium mb-4 flex items-center gap-2">
                        <i class="far fa-comment-dots"></i> Notes
                    </h3>
                    
                    <?php if (!empty($app['notes'])): ?>
                    <div class="bg-[#fffae6] border border-[#fef08a] p-4 rounded mb-5 text-slate-700 text-sm">
                        <?php echo nl2br(htmlspecialchars($app['notes'])); ?>
                    </div>
                    <?php endif; ?>

                    <form action="" method="POST">
                        <textarea name="notes" rows="4" placeholder="Add notes about this candidate..." class="w-full border border-slate-200 rounded-md p-4 text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all mb-4 resize-y"><?php echo htmlspecialchars($app['notes'] ?? ''); ?></textarea>
                        <button type="submit" name="save_notes" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded text-sm font-medium transition-colors">
                            Save Note
                        </button>
                    </form>
                </div>
                
            </div>
        </div>
    </div>

    <script>
    async function analyzeResume(appId) {
        const btn = document.getElementById('btn-analyze');
        const loading = document.getElementById('ai-loading');
        const results = document.getElementById('ai-results');
        const errorMsg = document.getElementById('ai-error');

        btn.disabled = true;
        btn.classList.add('opacity-50', 'cursor-not-allowed');
        loading.classList.remove('hidden');
        if (results) results.classList.add('hidden');
        errorMsg.classList.add('hidden');

        try {
            const response = await fetch('analyze_resume.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ application_id: appId })
            });

            const data = await response.json();

            if (data.success) {
                window.location.reload();
            } else {
                throw new Error(data.message || 'Analysis failed. Please try again.');
            }
        } catch (error) {
            errorMsg.textContent = error.message;
            errorMsg.classList.remove('hidden');
            loading.classList.add('hidden');
            btn.disabled = false;
            btn.classList.remove('opacity-50', 'cursor-not-allowed');
        }
    }
    </script>
</body>
</html>
