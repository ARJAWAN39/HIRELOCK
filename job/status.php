<?php
require '../db_connect.php';

$token = isset($_GET['token']) ? trim($_GET['token']) : '';
$app = null;
$job = null;
$error = "";

if (!empty($token)) {
    $stmt = $conn->prepare("
        SELECT a.*, j.job_title, j.job_type, j.state, j.city, j.location, j.salary_range,
               c.company_name, c.logo 
        FROM applications a
        JOIN job_postings j ON a.job_id = j.id
        JOIN companies c ON j.company_id = c.id
        WHERE a.tracking_token = ?
    ");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $app = $stmt->get_result()->fetch_assoc();
    
    if (!$app) {
        $error = "Invalid or expired tracking link. Please check your link and try again.";
    }
} else {
    $error = "No tracking token provided. Please use the link provided after your application submission.";
}

$status_steps = [
    'pending' => ['label' => 'Application Received', 'desc' => 'Your application has been successfully submitted and is waiting for HR review.'],
    'reviewed' => ['label' => 'Under Review', 'desc' => 'The HR team is currently reviewing your profile and resume.'],
    'shortlisted' => ['label' => 'Shortlisted', 'desc' => 'Congratulations! You have been shortlisted for the next round.'],
    'hired' => ['label' => 'Hired', 'desc' => 'Welcome aboard! You have been selected for this position.'],
    'rejected' => ['label' => 'Not Selected', 'desc' => 'The team has completed their review and decided not to progress this application further.']
];

$current_status = $app['status'] ?? 'pending';
$status_theme = [
    'pending' => ['badge' => 'bg-amber-50 text-amber-700 border border-amber-200', 'accent' => 'bg-amber-500', 'text' => 'text-amber-700', 'soft' => 'bg-amber-50'],
    'reviewed' => ['badge' => 'bg-blue-50 text-blue-700 border border-blue-200', 'accent' => 'bg-blue-600', 'text' => 'text-blue-700', 'soft' => 'bg-blue-50'],
    'shortlisted' => ['badge' => 'bg-emerald-50 text-emerald-700 border border-emerald-200', 'accent' => 'bg-emerald-600', 'text' => 'text-emerald-700', 'soft' => 'bg-emerald-50'],
    'hired' => ['badge' => 'bg-green-50 text-green-700 border border-green-200', 'accent' => 'bg-green-600', 'text' => 'text-green-700', 'soft' => 'bg-green-50'],
    'rejected' => ['badge' => 'bg-red-50 text-red-700 border border-red-200', 'accent' => 'bg-red-600', 'text' => 'text-red-700', 'soft' => 'bg-red-50']
];
$current_theme = $status_theme[$current_status] ?? $status_theme['pending'];
$status_headline = [
    'pending' => 'Application received successfully',
    'reviewed' => 'Your profile is being actively reviewed',
    'shortlisted' => 'You have moved into the shortlist',
    'hired' => 'You have been selected for this role',
    'rejected' => 'A final decision has been made'
];
$status_message = [
    'pending' => 'Your application is in the queue for recruiter review. No action is needed from you right now.',
    'reviewed' => 'The hiring team is reviewing your background, resume, and fit for the role.',
    'shortlisted' => 'This application has progressed positively. Keep an eye on your email for the next step.',
    'hired' => 'This application has reached a successful outcome. The hiring team may contact you with onboarding details.',
    'rejected' => 'This application is no longer progressing, but your profile may still be considered for future opportunities if relevant.'
];
$status_order = ['pending', 'reviewed', 'shortlisted', 'hired'];
$display_statuses = $current_status === 'rejected' ? ['pending', 'reviewed', 'rejected'] : $status_order;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Progress | HIRELOCK</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .premium-bg {
            background-color: #f8fafc;
            background-image: radial-gradient(at 0% 0%, hsla(220,100%,95%,1) 0, transparent 50%), 
                              radial-gradient(at 100% 0%, hsla(200,100%,95%,1) 0, transparent 50%);
        }
        .glass-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.6);
            box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.05);
        }
        .step-line {
            width: 2px;
            background: #e2e8f0;
            position: absolute;
            top: 2.5rem;
            bottom: 0;
            left: 1.25rem;
        }
        .info-card {
            background: rgba(248, 250, 252, 0.88);
            border: 1px solid #e2e8f0;
            border-radius: 1.25rem;
            padding: 1rem 1.1rem;
        }
    </style>
</head>
<body class="premium-bg min-h-screen py-10 px-4">
    <div class="max-w-2xl mx-auto">
        <!-- Logo -->
        <div class="flex flex-col items-center mb-10 text-center">
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight uppercase">
                HIRE<span class="text-blue-600">LOCK</span> <span class="text-slate-400 font-normal ml-1">Tracker</span>
            </h1>
        </div>

        <?php if ($error): ?>
            <div class="glass-card rounded-[2rem] p-10 text-center">
                <div class="w-16 h-16 bg-red-50 text-red-500 rounded-2xl flex items-center justify-center mx-auto mb-6 shadow-sm border border-red-100">
                    <i class="fas fa-search text-2xl"></i>
                </div>
                <h2 class="text-2xl font-extrabold text-slate-900 mb-2 tracking-tight">Search Failed</h2>
                <p class="text-slate-500 mb-8"><?php echo $error; ?></p>
                <a href="<?php echo BASE_URL; ?>" class="inline-block bg-slate-900 text-white px-8 py-3 rounded-xl font-bold hover:bg-slate-800 transition-all">
                    Return to Portal
                </a>
            </div>
        <?php else: ?>
            <div class="glass-card rounded-[2.5rem] overflow-hidden mb-6">
                <!-- App Header -->
                <div class="p-8 lg:p-10 border-b border-slate-100 bg-white/50">
                    <div class="flex flex-wrap items-center gap-3 mb-4">
                         <span class="<?php echo $current_theme['badge']; ?> text-[10px] font-black px-3 py-1.5 rounded-xl uppercase tracking-widest leading-none">
                            <?php echo strtoupper($app['status'] === 'pending' ? 'received' : $app['status']); ?>
                        </span>
                        <?php if (!empty($app['match_score'])): ?>
                            <span class="bg-slate-900 text-white text-[10px] font-black px-3 py-1.5 rounded-xl uppercase tracking-widest leading-none">
                                <?php echo htmlspecialchars($app['match_score']); ?>% Match Score
                            </span>
                        <?php endif; ?>
                    </div>
                    <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight mb-2"><?php echo htmlspecialchars($app['job_title']); ?></h2>
                    <p class="text-slate-500 font-medium text-sm">
                        <i class="fas fa-building mr-1.5 opacity-50"></i> <?php echo htmlspecialchars($app['company_name']); ?>
                    </p>
                    <p class="mt-4 text-base font-bold <?php echo $current_theme['text']; ?>">
                        <?php echo $status_headline[$current_status] ?? 'Application update available'; ?>
                    </p>
                    <p class="mt-2 text-sm text-slate-600 leading-relaxed max-w-2xl">
                        <?php echo $status_message[$current_status] ?? 'Your application status has been updated.'; ?>
                    </p>
                </div>

                <div class="p-8 lg:p-10 border-b border-slate-100">
                    <div class="grid md:grid-cols-2 xl:grid-cols-4 gap-4">
                        <div class="info-card">
                            <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-2">Current Status</p>
                            <p class="text-lg font-black <?php echo $current_theme['text']; ?>">
                                <?php echo htmlspecialchars($status_steps[$current_status]['label'] ?? ucfirst($current_status)); ?>
                            </p>
                        </div>
                        <div class="info-card">
                            <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-2">Applied Role</p>
                            <p class="text-lg font-black text-slate-900"><?php echo htmlspecialchars($app['job_title']); ?></p>
                        </div>
                        <div class="info-card">
                            <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-2">Location</p>
                            <p class="text-lg font-black text-slate-900">
                                <?php echo htmlspecialchars(trim(($app['city'] ?? '') . (!empty($app['state']) ? ', ' . $app['state'] : '')) ?: ($app['location'] ?? 'Not specified')); ?>
                            </p>
                        </div>
                        <div class="info-card">
                            <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-2">Applied On</p>
                            <p class="text-lg font-black text-slate-900"><?php echo date('M d, Y', strtotime($app['created_at'])); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Timeline -->
                <div class="p-8 lg:p-10 border-b border-slate-100">
                    <div class="flex items-center justify-between mb-8">
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-2">Progress Timeline</p>
                            <h3 class="text-xl font-extrabold text-slate-900">Live application progress</h3>
                        </div>
                        <div class="hidden md:flex items-center gap-2 px-4 py-2 rounded-xl <?php echo $current_theme['soft']; ?>">
                            <div class="w-2.5 h-2.5 rounded-full <?php echo $current_theme['accent']; ?>"></div>
                            <span class="text-xs font-black uppercase tracking-widest <?php echo $current_theme['text']; ?>">Current stage</span>
                        </div>
                    </div>
                    <div class="space-y-10">
                        <?php 
                        foreach ($display_statuses as $index => $s): 
                            $is_done = false;
                            $is_current = false;
                            
                            if ($app['status'] === 'rejected' && $s === 'rejected') {
                                $is_current = true;
                                $is_done = true;
                            } elseif ($app['status'] !== 'rejected') {
                                $current_index = array_search($app['status'], $status_order);
                                $this_index = array_search($s, $status_order);
                                
                                if ($this_index < $current_index) $is_done = true;
                                if ($this_index === $current_index) { $is_current = true; $is_done = true; }
                            }
                        ?>
                            <div class="relative flex gap-6">
                                <?php if ($index < count($display_statuses)-1): ?>
                                    <div class="step-line <?php echo $is_done ? $current_theme['accent'] : ''; ?>"></div>
                                <?php endif; ?>
                                
                                <div class="relative z-10">
                                    <div class="w-10 h-10 rounded-full flex items-center justify-center border-4 border-white shadow-sm font-bold text-sm
                                        <?php echo $is_current ? $current_theme['accent'] . ' text-white' : ($is_done ? $current_theme['soft'] . ' ' . $current_theme['text'] : 'bg-slate-100 text-slate-300'); ?>">
                                        <?php if ($is_done && !$is_current): ?><i class="fas fa-check text-xs"></i><?php else: ?><?php echo $index + 1; ?><?php endif; ?>
                                    </div>
                                </div>
                                <div class="<?php echo $is_done ? '' : 'opacity-40'; ?>">
                                    <h4 class="font-extrabold text-lg <?php echo $is_current ? $current_theme['text'] : 'text-slate-900'; ?> tracking-tight mb-1">
                                        <?php echo $status_steps[$s]['label']; ?>
                                    </h4>
                                    <p class="text-sm text-slate-500 font-medium leading-relaxed">
                                        <?php echo $status_steps[$s]['desc']; ?>
                                    </p>
                                    <?php if ($is_current): ?>
                                        <span class="inline-block mt-3 px-3 py-1 <?php echo $current_theme['soft']; ?> <?php echo $current_theme['text']; ?> text-[10px] font-extrabold rounded-lg uppercase tracking-widest">Current Status</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="p-8 lg:p-10">
                    <div class="grid lg:grid-cols-2 gap-6">
                        <div class="info-card">
                            <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-3">Recruiter Note</p>
                            <p class="text-sm font-semibold text-slate-600 leading-7">
                                <?php echo !empty($app['notes']) ? nl2br(htmlspecialchars($app['notes'])) : 'No additional note has been shared yet. Check back later for any recruiter updates.'; ?>
                            </p>
                        </div>
                        <div class="info-card">
                            <p class="text-[10px] font-black uppercase tracking-[0.24em] text-slate-400 mb-3">Application Details</p>
                            <div class="space-y-3 text-sm font-semibold text-slate-600">
                                <p><span class="text-slate-400">Tracking ID:</span> #<?php echo strtoupper(substr($app['tracking_token'], 0, 8)); ?></p>
                                <p><span class="text-slate-400">Job Type:</span> <?php echo htmlspecialchars($app['job_type'] ?: 'Not specified'); ?></p>
                                <p><span class="text-slate-400">Salary Range:</span> <?php echo htmlspecialchars($app['salary_range'] ?: 'Not specified'); ?></p>
                                <?php if (!empty($app['match_score'])): ?>
                                    <p><span class="text-slate-400">Fit Score:</span> <?php echo htmlspecialchars($app['match_score']); ?>%</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer Info -->
                <div class="bg-slate-50 p-6 text-center border-t border-slate-100 text-[10px] font-bold text-slate-400 uppercase tracking-[.2em]">
                    Updates can take up to 24-48 hours to reflect
                </div>
            </div>

            <div class="px-6 flex justify-between items-center text-slate-400 text-xs font-semibold">
                <span>Applied: <?php echo date('M d, Y', strtotime($app['created_at'])); ?></span>
                <span>ID: #<?php echo strtoupper(substr($app['tracking_token'], 0, 8)); ?></span>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
