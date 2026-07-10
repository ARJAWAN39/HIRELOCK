<?php
// c:\laragon\www\hirelock\careers.php
require 'db_connect.php';

$company_id = isset($_GET['company_id']) ? (int)$_GET['company_id'] : 0;

// Fetch company details
$stmt = $conn->prepare("SELECT * FROM companies WHERE id = ?");
$stmt->bind_param("i", $company_id);
$stmt->execute();
$company = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$company) {
    die("Careers page not found.");
}

// Fetch active jobs
$jobs_stmt = $conn->prepare("
    SELECT id, job_title, job_type, location, salary_range, experience_years, created_at 
    FROM job_postings 
    WHERE company_id = ? AND status = 'active'
    ORDER BY created_at DESC
");
$jobs_stmt->bind_param("i", $company_id);
$jobs_stmt->execute();
$jobs = $jobs_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$jobs_stmt->close();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Careers at <?= htmlspecialchars($company['company_name']) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
    body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }
    .glass-card { background: white; border: 1px solid #e2e8f0; border-radius: 1rem; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05); }
    .hero-gradient { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); }
  </style>
</head>
<body class="text-slate-800">
  
  <!-- Hero Section -->
  <header class="hero-gradient text-white py-20 px-6 relative overflow-hidden">
    <div class="absolute inset-0 opacity-10 bg-[url('https://www.transparenttextures.com/patterns/carbon-fibre.png')]"></div>
    <div class="max-w-5xl mx-auto relative z-10 flex flex-col items-center text-center">
      <?php if (!empty($company['logo'])): ?>
        <img src="<?= htmlspecialchars($company['logo']) ?>" alt="Logo" class="w-24 h-24 rounded-2xl bg-white p-2 shadow-xl mb-6 object-contain">
      <?php else: ?>
        <div class="w-24 h-24 rounded-2xl bg-white text-blue-600 flex items-center justify-center text-4xl font-bold shadow-xl mb-6">
          <?= strtoupper(substr($company['company_name'], 0, 1)) ?>
        </div>
      <?php endif; ?>
      <h1 class="text-4xl md:text-5xl font-extrabold mb-4">Careers at <?= htmlspecialchars($company['company_name']) ?></h1>
      <p class="text-lg md:text-xl text-slate-300 max-w-2xl mx-auto leading-relaxed">
        <?= nl2br(htmlspecialchars($company['description'] ?? 'Join our team and help us build the future. View our open positions below.')) ?>
      </p>
      
      <?php if (!empty($company['website'])): ?>
      <a href="<?= htmlspecialchars($company['website']) ?>" target="_blank" class="mt-6 inline-flex items-center gap-2 text-blue-400 hover:text-blue-300 transition-colors">
        <i class="fas fa-globe"></i> Visit our Website
      </a>
      <?php endif; ?>
    </div>
  </header>

  <!-- Job Listings Section -->
  <main class="max-w-5xl mx-auto px-6 py-16 min-h-[50vh]">
    <div class="flex items-center justify-between mb-8 pb-4 border-b border-slate-200">
      <h2 class="text-2xl font-bold text-slate-900">Open Positions</h2>
      <span class="bg-blue-100 text-blue-700 px-3 py-1 rounded-full text-sm font-bold"><?= count($jobs) ?> Jobs</span>
    </div>

    <?php if (empty($jobs)): ?>
      <div class="text-center py-20 glass-card">
        <div class="w-20 h-20 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-4">
          <i class="fas fa-briefcase text-3xl text-slate-300"></i>
        </div>
        <h3 class="text-xl font-bold text-slate-700 mb-2">No open positions right now</h3>
        <p class="text-slate-500">Check back later or follow us on our website for updates.</p>
      </div>
    <?php else: ?>
      <div class="grid grid-cols-1 gap-6">
        <?php foreach ($jobs as $job): ?>
          <a href="job/apply.php?job_id=<?= $job['id'] ?>" class="glass-card p-6 md:p-8 hover:border-blue-500 hover:shadow-2xl transition-all duration-300 group block relative overflow-hidden">
            <div class="absolute top-0 left-0 w-1 h-full bg-blue-500 transform -translate-x-full group-hover:translate-x-0 transition-transform"></div>
            
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
              <div>
                <h3 class="text-xl font-bold text-slate-900 group-hover:text-blue-600 transition-colors mb-2">
                  <?= htmlspecialchars($job['job_title']) ?>
                </h3>
                
                <div class="flex flex-wrap gap-4 text-sm text-slate-500">
                  <?php if (!empty($job['location'])): ?>
                  <span class="flex items-center gap-1.5"><i class="fas fa-map-marker-alt text-slate-400"></i> <?= htmlspecialchars($job['location']) ?></span>
                  <?php endif; ?>
                  
                  <?php if (!empty($job['job_type'])): ?>
                  <span class="flex items-center gap-1.5"><i class="fas fa-clock text-slate-400"></i> <?= htmlspecialchars($job['job_type']) ?></span>
                  <?php endif; ?>
                  
                  <?php if (!empty($job['salary_range'])): ?>
                  <span class="flex items-center gap-1.5"><i class="fas fa-money-bill-wave text-slate-400"></i> <?= htmlspecialchars($job['salary_range']) ?></span>
                  <?php endif; ?>
                  
                  <?php if ($job['experience_years'] > 0): ?>
                  <span class="flex items-center gap-1.5"><i class="fas fa-star text-slate-400"></i> <?= htmlspecialchars($job['experience_years']) ?>+ Years Exp</span>
                  <?php endif; ?>
                </div>
              </div>
              
              <div class="shrink-0 flex items-center gap-4 mt-4 md:mt-0">
                <span class="text-xs text-slate-400">Posted <?= date('M j, Y', strtotime($job['created_at'])) ?></span>
                <button class="bg-slate-100 group-hover:bg-blue-600 text-slate-600 group-hover:text-white px-6 py-2.5 rounded-lg text-sm font-bold transition-colors">
                  Apply Now <i class="fas fa-arrow-right ml-1"></i>
                </button>
              </div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>

  <!-- Footer -->
  <footer class="bg-slate-900 text-slate-400 py-8 text-center text-sm">
    <p>Powered by <strong>HIRELOCK</strong> Applicant Tracking System</p>
  </footer>

</body>
</html>
