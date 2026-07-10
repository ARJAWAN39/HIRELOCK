<?php
require '../db_connect.php';

$applications = [];
$error = '';
$searched = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $nric = trim($_POST['nric']);

    if (empty($email) || empty($nric)) {
        $error = "Please provide both Email and NRIC/Passport No.";
    } else {
        $searched = true;
        $stmt = $conn->prepare("
            SELECT a.*, j.job_title, j.job_type, j.state, j.city, c.company_name, c.logo 
            FROM applications a
            JOIN job_postings j ON a.job_id = j.id
            JOIN companies c ON j.company_id = c.id
            WHERE a.candidate_email = ? AND a.nric_passport = ?
            ORDER BY a.created_at DESC
        ");
        $stmt->bind_param("ss", $email, $nric);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $applications[] = $row;
        }

        if (empty($applications)) {
            $error = "No applications found matching these details. Please check your email and NRIC/Passport No.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Candidate Tracking Portal | HIRELOCK</title>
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
        .form-input {
            width: 100%;
            background: white;
            border: 1px solid #e2e8f0;
            padding: 0.875rem 1.25rem;
            border-radius: 1rem;
            transition: all 0.3s ease;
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
    </style>
</head>
<body class="premium-bg min-h-screen py-10 px-4 flex flex-col items-center">

    <!-- Header / Logo -->
    <div class="mb-10 text-center w-full max-w-4xl mx-auto flex justify-center items-center px-4 animate-fade-in relative z-10">
        <a href="<?php echo defined('BASE_URL') ? BASE_URL : '../index.php'; ?>" class="flex items-center gap-3 hover:opacity-90 transition-opacity">
            <div class="w-[50px] h-[50px] rounded-[14px] bg-gradient-to-br from-blue-600 to-indigo-600 p-[3px] flex items-center justify-center relative shadow-[0_0_20px_rgba(37,99,235,0.4)] animate-pulse-glow">
                <div class="w-full h-full bg-white rounded-[11px] flex items-center justify-center">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" class="relative z-10">
                        <path d="M12 2L3 7V17C3 21.5 6.5 24 12 24C17.5 24 21 21.5 21 17V7L12 2Z" fill="url(#headerShieldGrad)"/>
                        <path d="M8 10H16V12H8V10ZM8 14H14V16H8V14Z" fill="white"/>
                        <defs>
                            <linearGradient id="headerShieldGrad" x1="0" y1="0" x2="24" y2="24">
                                <stop offset="0%" stop-color="#3b82f6"/>
                                <stop offset="100%" stop-color="#4f46e5"/>
                            </linearGradient>
                        </defs>
                    </svg>
                </div>
            </div>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight uppercase">
                HIRE<span class="text-blue-600">LOCK</span>
            </h1>
        </a>
    </div>

    <div class="w-full max-w-3xl">
        <?php if (!$searched || !empty($error)): ?>
            <!-- Login Form -->
            <div class="glass-card rounded-[2.5rem] p-10 lg:p-14 max-w-lg mx-auto animate-slide-up text-center relative overflow-hidden">
                <div class="absolute top-0 right-0 w-64 h-64 bg-blue-100 rounded-full mix-blend-multiply filter blur-3xl opacity-30 pointer-events-none -mr-32 -mt-32"></div>
                <div class="absolute bottom-0 left-0 w-64 h-64 bg-indigo-100 rounded-full mix-blend-multiply filter blur-3xl opacity-30 pointer-events-none -ml-32 -mb-32"></div>
                
                <div class="w-20 h-20 bg-blue-50 rounded-2xl flex items-center justify-center mx-auto mb-8 shadow-sm border border-blue-100 relative z-10">
                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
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
                
                <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight mb-3 relative z-10">Track Application</h1>
                <p class="text-slate-500 font-medium mb-8 relative z-10">Enter your core details to view the status of all your applications securely.</p>

                <!-- Highly Visible Bookmark CTA -->
                <div class="bg-blue-50 text-blue-800 border-2 border-blue-200 p-5 rounded-2xl mb-8 flex flex-col sm:flex-row items-center sm:items-start text-center sm:text-left relative z-10 shadow-sm transition-all hover:bg-blue-100">
                    <div class="w-12 h-12 bg-white rounded-xl text-blue-600 flex items-center justify-center flex-shrink-0 sm:mr-4 mb-3 sm:mb-0 shadow-sm border border-blue-100">
                        <i class="fas fa-bookmark text-xl"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-sm mb-1 uppercase tracking-wider">Crucial: Save This Page</h3>
                        <p class="text-sm font-medium opacity-90 leading-relaxed text-blue-700">Don't lose track of your progress! Bookmark this portal right now by pressing <kbd class="px-2 py-1 rounded bg-white text-blue-800 font-bold shadow-sm mx-1 border border-blue-200">Ctrl + D</kbd> or <kbd class="px-2 py-1 rounded bg-white text-blue-800 font-bold shadow-sm mx-1 border border-blue-200">Cmd + D</kbd>.</p>
                    </div>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="bg-red-50 text-red-600 border border-red-200 text-sm font-semibold p-4 rounded-xl mb-6 flex items-start text-left relative z-10">
                        <i class="fas fa-exclamation-circle mt-0.5 mr-2"></i>
                        <span><?php echo $error; ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" class="space-y-6 text-left relative z-10">
                    <div>
                        <label class="block text-sm font-bold text-slate-900 mb-2">Email Address <span class="text-red-500">*</span></label>
                        <input type="email" name="email" required class="form-input" placeholder="john@example.com" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-slate-900 mb-2">NRIC / Passport No. <span class="text-red-500">*</span></label>
                        <input type="text" name="nric" required class="form-input" placeholder="XXXXXX-XX-XXXX" value="<?php echo isset($_POST['nric']) ? htmlspecialchars($_POST['nric']) : ''; ?>">
                    </div>

                    <button type="submit" class="btn-premium w-full text-white py-4 rounded-xl font-bold flex items-center justify-center gap-2 mt-2">
                        View Applications
                        <i class="fas fa-arrow-right text-sm"></i>
                    </button>
                </form>
            </div>
            
            <p class="text-center text-slate-400 font-medium text-xs mt-8">Your details are used strictly for tracking purposes and authenticated securely.</p>

        <?php else: ?>
            <!-- Dashboard View -->
            <div class="mb-8 flex items-center justify-between">
                <div>
                    <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Your Applications</h2>
                    <p class="text-slate-500 font-medium mt-1">Found <?php echo count($applications); ?> application(s) for <?php echo htmlspecialchars($email); ?></p>
                </div>
                <a href="track.php" class="text-sm font-bold text-slate-500 hover:text-blue-600 transition-colors bg-white px-4 py-2 rounded-lg border border-slate-200 shadow-sm">
                    <i class="fas fa-sign-out-alt mr-1"></i> Exit
                </a>
            </div>

            <div class="space-y-6">
                <?php foreach ($applications as $app): ?>
                    <?php 
                        $status_colors = [
                            'pending' => 'bg-slate-100 text-slate-600',
                            'reviewed' => 'bg-blue-50 text-blue-600',
                            'shortlisted' => 'bg-purple-50 text-purple-600',
                            'hired' => 'bg-green-50 text-green-600',
                            'rejected' => 'bg-red-50 text-red-600'
                        ];
                        $status_color = $status_colors[$app['status']] ?? $status_colors['pending'];
                    ?>
                    <div class="glass-card rounded-3xl p-6 lg:p-8 flex flex-col md:flex-row md:items-center justify-between gap-6 transition-transform hover:scale-[1.01] duration-300">
                        <div class="flex items-center gap-6">
                            <?php if ($app['logo']): ?>
                                 <?php 
                                     $logo_src = htmlspecialchars($app['logo']);
                                     if (strpos($logo_src, 'uploads/company_logos/') === false) {
                                         $logo_src = 'uploads/company_logos/' . $logo_src;
                                     }
                                 ?>
                                 <img src="../<?php echo $logo_src; ?>" alt="Company Logo" class="w-16 h-16 rounded-2xl object-cover border border-slate-100 shadow-sm hidden sm:block">
                            <?php else: ?>
                                <div class="w-16 h-16 bg-blue-50 text-blue-600 rounded-2xl flex items-center justify-center border border-blue-100 hidden sm:flex font-bold text-xl">
                                    <i class="fas fa-building"></i>
                                </div>
                            <?php endif; ?>
                            
                            <div>
                                <h3 class="text-xl font-bold text-slate-900 mb-1"><?php echo htmlspecialchars($app['job_title']); ?></h3>
                                <p class="text-slate-500 font-medium text-sm flex gap-3 items-center">
                                    <span><i class="fas fa-building opacity-50 mr-1"></i> <?php echo htmlspecialchars($app['company_name']); ?></span>
                                    <span class="w-1 h-1 rounded-full bg-slate-300"></span>
                                    <span><?php echo date('M j, Y', strtotime($app['created_at'])); ?></span>
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-col sm:flex-row items-center gap-4 w-full md:w-auto mt-4 md:mt-0 pt-4 border-t border-slate-100 md:pt-0 md:border-none">
                            <span class="<?php echo $status_color; ?> px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest whitespace-nowrap min-w-[120px] text-center w-full md:w-auto">
                                <?php echo strtoupper($app['status']); ?>
                            </span>
                            
                            <!-- Direct link to detailed roadmap status -->
                            <a href="status.php?token=<?php echo htmlspecialchars($app['tracking_token']); ?>" class="bg-slate-900 text-white hover:bg-slate-800 px-6 py-2.5 rounded-xl text-sm font-bold transition-all whitespace-nowrap text-center w-full md:w-auto">
                                View Details <i class="fas fa-angle-right ml-1"></i>
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <div class="mt-12 text-center text-slate-400 text-[10px] font-bold uppercase tracking-[0.2em] w-full pb-8">
        &copy; <?php echo date('Y'); ?> HIRELOCK SECURE RECRUITMENT
    </div>

</body>
</html>
