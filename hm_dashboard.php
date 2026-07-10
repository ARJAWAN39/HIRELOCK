<?php
session_start();
require 'db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hiring_manager') {
    header("Location: login.php");
    exit;
}

$hm_id = $_SESSION['user_id'];
$hm_name = $_SESSION['name'];

// Handle rating
if (isset($_POST['submit_rating'])) {
    $app_id = (int)$_POST['app_id'];
    $rating = (int)$_POST['hm_rating'];
    $notes = $_POST['hm_notes'];
    
    $stmt = $conn->prepare("UPDATE applications SET hm_rating = ?, hm_notes = ? WHERE id = ? AND assigned_to = ?");
    $stmt->bind_param("isii", $rating, $notes, $app_id, $hm_id);
    $stmt->execute();
    header("Location: hm_dashboard.php?rated=1");
    exit;
}

// Fetch assigned candidates
$stmt = $conn->prepare("
    SELECT a.*, j.job_title 
    FROM applications a 
    JOIN job_postings j ON a.job_id = j.id 
    WHERE a.assigned_to = ?
    ORDER BY a.created_at DESC
");
$stmt->bind_param("i", $hm_id);
$stmt->execute();
$assigned_candidates = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hiring Manager Dashboard | HIRELOCK</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800">
    <nav class="bg-indigo-700 text-white p-4 shadow-lg flex justify-between items-center">
        <h1 class="text-xl font-bold flex items-center gap-2">
            <div class="w-8 h-8 bg-white text-indigo-700 rounded flex items-center justify-center">
                <i class="fas fa-users-cog"></i>
            </div>
            Hiring Manager Portal
        </h1>
        <div class="flex items-center gap-4">
            <span class="text-indigo-200 text-sm">Welcome, <span class="font-bold text-white"><?= htmlspecialchars($hm_name) ?></span></span>
            <a href="logout.php" class="bg-indigo-800 px-4 py-2 rounded text-sm font-bold hover:bg-indigo-900 transition-colors">Logout <i class="fas fa-sign-out-alt ml-1"></i></a>
        </div>
    </nav>

    <div class="max-w-7xl mx-auto p-6 mt-6">
        <div class="flex justify-between items-center mb-8">
            <h2 class="text-2xl font-bold text-slate-900">Candidates Pending Your Review</h2>
            <span class="bg-indigo-100 text-indigo-800 font-bold px-3 py-1 rounded-full text-sm"><?= count($assigned_candidates) ?> Assigned</span>
        </div>
        
        <?php if (isset($_GET['rated'])): ?>
            <div class="bg-green-100 text-green-700 p-4 rounded-xl mb-6 shadow-sm flex items-center gap-3">
                <i class="fas fa-check-circle text-xl"></i> Feedback successfully submitted to HR.
            </div>
        <?php endif; ?>

        <?php if (empty($assigned_candidates)): ?>
            <div class="bg-white p-12 rounded-2xl shadow-sm border border-slate-200 text-center text-slate-500">
                <i class="fas fa-inbox text-5xl mb-4 text-slate-300"></i>
                <h3 class="text-xl font-bold text-slate-700 mb-2">You're all caught up!</h3>
                <p>No candidates are currently assigned to you for review.</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                <?php foreach ($assigned_candidates as $cand): ?>
                    <div class="bg-white p-6 rounded-2xl shadow-sm hover:shadow-xl transition-shadow border border-slate-200 flex flex-col">
                        <div class="flex justify-between items-start mb-4 border-b border-slate-100 pb-4">
                            <div>
                                <h3 class="font-bold text-xl text-slate-900"><?= htmlspecialchars($cand['candidate_name']) ?></h3>
                                <p class="text-[10px] font-bold text-indigo-600 uppercase tracking-widest mt-1"><?= htmlspecialchars($cand['job_title']) ?></p>
                            </div>
                            <?php if ($cand['hm_rating'] > 0): ?>
                                <span class="bg-green-100 text-green-700 text-xs px-2.5 py-1 rounded-full font-bold">Reviewed</span>
                            <?php else: ?>
                                <span class="bg-amber-100 text-amber-700 text-xs px-2.5 py-1 rounded-full font-bold shadow-sm animate-pulse">Action Required</span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="mb-4 text-sm text-slate-600 space-y-2">
                            <p><i class="fas fa-envelope w-5 text-slate-400"></i> <?= htmlspecialchars($cand['candidate_email']) ?></p>
                            <p><i class="fas fa-briefcase w-5 text-slate-400"></i> <?= htmlspecialchars($cand['experience_years']) ?> Years Experience</p>
                            <?php if (!empty($cand['expected_salary'])): ?>
                                <p><i class="fas fa-money-bill-wave w-5 text-slate-400"></i> Expected: RM <?= htmlspecialchars($cand['expected_salary']) ?></p>
                            <?php endif; ?>
                        </div>
                        
                        <a href="<?= htmlspecialchars($cand['resume_path']) ?>" target="_blank" class="text-sm bg-slate-50 border border-slate-200 text-slate-700 hover:bg-slate-100 hover:text-indigo-600 px-4 py-2 rounded-lg font-medium inline-flex items-center gap-2 mb-6 self-start transition-colors">
                            <i class="fas fa-file-pdf text-red-500"></i> View Full Resume
                        </a>
                        
                        <form action="" method="POST" class="mt-auto bg-slate-50 p-4 rounded-xl border border-slate-100">
                            <input type="hidden" name="app_id" value="<?= $cand['id'] ?>">
                            <label class="block text-xs font-bold mb-1.5 text-slate-700">Your Rating</label>
                            <select name="hm_rating" class="w-full border border-slate-300 p-2.5 rounded-lg mb-3 text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 outline-none bg-white">
                                <option value="0">Select Rating...</option>
                                <option value="5" <?= $cand['hm_rating'] == 5 ? 'selected' : '' ?>>⭐⭐⭐⭐⭐ (5) - Excellent Hire</option>
                                <option value="4" <?= $cand['hm_rating'] == 4 ? 'selected' : '' ?>>⭐⭐⭐⭐ (4) - Strong Candidate</option>
                                <option value="3" <?= $cand['hm_rating'] == 3 ? 'selected' : '' ?>>⭐⭐⭐ (3) - Acceptable</option>
                                <option value="2" <?= $cand['hm_rating'] == 2 ? 'selected' : '' ?>>⭐⭐ (2) - Weak</option>
                                <option value="1" <?= $cand['hm_rating'] == 1 ? 'selected' : '' ?>>⭐ (1) - Do Not Hire</option>
                            </select>
                            
                            <label class="block text-xs font-bold mb-1.5 text-slate-700">Interview/Screening Notes</label>
                            <textarea name="hm_notes" rows="3" class="w-full border border-slate-300 p-2.5 rounded-lg mb-4 text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 outline-none resize-none" placeholder="Provide justification for HR..."><?= htmlspecialchars($cand['hm_notes'] ?? '') ?></textarea>
                            
                            <button type="submit" name="submit_rating" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white py-2.5 rounded-lg font-bold text-sm transition-colors shadow-md">
                                Submit Feedback to HR
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
