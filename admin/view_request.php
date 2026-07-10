<?php

session_start();
require '../db_connect.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// helper to get single value
function scalar($conn, $sql, $types = null, $params = []) {
    $stmt = $conn->prepare($sql);
    if ($types) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_row();
    $stmt->close();
    return $row ? $row[0] : 0;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = $conn->prepare("SELECT * FROM companies WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$req = $res->fetch_assoc();
$stmt->close();

if (!$req) {
    die("Request not found.");
}

$email_verified = !empty($req['email_verified_at']);

// Get related requests from same company
$company_requests = [];
if ($req['company_name']) {
    $stmt = $conn->prepare("SELECT id, status, created_at FROM companies WHERE company_name = ? AND id != ? ORDER BY created_at DESC LIMIT 5");
    $stmt->bind_param("si", $req['company_name'], $id);
    $stmt->execute();
    $related_res = $stmt->get_result();
    while ($row = $related_res->fetch_assoc()) {
        $company_requests[] = $row;
    }
    $stmt->close();
}

// Get status counts
$pending_count = scalar($conn, "SELECT COUNT(*) FROM companies WHERE status = 'pending' AND email_verified_at IS NOT NULL");
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>View Request | HIRELOCK</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/landing.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  <!-- SweetAlert2 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  <style>
    .status-badge {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .status-pending {
      background-color: #fef3c7;
      color: #92400e;
      border: 1px solid #fbbf24;
    }

    .status-approved {
      background-color: #d1fae5;
      color: #065f46;
      border: 1px solid #10b981;
    }

    .status-rejected {
      background-color: #fee2e2;
      color: #991b1b;
      border: 1px solid #ef4444;
    }
  </style>

</head>
<body class="antialiased text-slate-900 overflow-x-hidden">

  <!-- Sidebar -->
  <div class="sidebar">
    <!-- Logo -->
    <div class="p-6 border-b border-slate-200/60">
      <a href="#" class="header-logo">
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
    <nav class="p-6 space-y-2">
      <a href="admin_dashboard.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-chart-line w-5"></i>
        <span>Dashboard</span>
      </a>
      <a href="admin_access_requests.php" class="nav-item active flex items-center gap-3 p-3 rounded-xl bg-gradient-to-r from-blue-50 to-blue-100/50 text-blue-700 font-medium">
        <i class="fas fa-inbox w-5"></i>
        <span>Access Requests</span>
        <?php if ($pending_count > 0): ?>
          <span class="ml-auto bg-blue-100 text-blue-800 text-xs font-bold px-2 py-1 rounded-full animate-pulse"><?= $pending_count ?></span>
        <?php endif; ?>
      </a>
      <a href="admin_companies.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-building w-5"></i>
        <span>Companies</span>
      </a>
      <a href="admin_users.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-users w-5"></i>
        <span>HR Users</span>
      </a>
      <a href="admin_settings.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-cog w-5"></i>
        <span>Settings</span>
      </a>
      <a href="admin_reports.php" class="nav-item flex items-center gap-3 p-3 rounded-xl text-slate-700 hover:text-blue-600 hover:bg-slate-50 font-medium">
        <i class="fas fa-chart-bar w-5"></i>
        <span>Reports</span>
      </a>
    </nav>

    <!-- User Profile -->
    <div class="absolute bottom-0 left-0 right-0 p-6 border-t border-slate-200/60">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-500 flex items-center justify-center">
          <span class="text-white font-bold"><?= strtoupper(substr($_SESSION['name'] ?? 'A', 0, 1)) ?></span>
        </div>
        <div class="flex-1 min-w-0">
          <p class="font-medium text-slate-900 truncate"><?= htmlspecialchars($_SESSION['name'] ?? 'Admin') ?></p>
          <p class="text-sm text-slate-500 truncate"><?= htmlspecialchars($_SESSION['email'] ?? 'admin@hirelock.com') ?></p>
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
        <a href="#" class="header-logo">
          <span class="logo-text">HIRE<span>LOCK</span></span>
        </a>
        <div class="w-10"></div>
      </div>
    </div>

    <!-- Request Details Content -->
    <div id="requestContent" class="p-6 lg:p-8">
      <!-- Header with Breadcrumb -->
      <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-8">
        <div>
          <div class="flex items-center gap-2 text-sm text-slate-500 mb-3">
            <a href="admin_dashboard.php" class="hover:text-blue-600 transition-colors">
              <i class="fas fa-home"></i>
            </a>
            <i class="fas fa-chevron-right text-xs"></i>
            <a href="admin_access_requests.php" class="hover:text-blue-600 transition-colors">Access Requests</a>
            <i class="fas fa-chevron-right text-xs"></i>
            <span class="text-slate-700 font-medium">Request #<?= $req['id'] ?></span>
          </div>
          <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mb-2">
            Company <span class="gradient-text">Request Details</span>
          </h1>
          <p class="text-slate-600">View and manage access request for <?= htmlspecialchars($req['company_name']) ?></p>
        </div>
        <div class="flex items-center gap-3">
          <a href="admin_access_requests.php"
            class="px-4 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300 flex items-center">
            <i class="fas fa-arrow-left mr-2"></i>
            Back to List
          </a>
          <!-- <?php if ($req['status'] === 'pending'): ?>
            <button id="printRequest" class="px-4 py-2.5 bg-gradient-to-r from-blue-100 to-indigo-100 text-blue-700 rounded-xl font-medium hover:shadow-md transition-all duration-300">
              <i class="fas fa-print mr-2"></i> Print
            </button>
          <?php endif; ?> -->
        </div>
      </div>

      <!-- Main Content Grid -->
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:gap-8">
        <!-- Left Column: Request Info -->
        <div class="lg:col-span-2 space-y-6">
          <?php if (isset($_GET['error']) && $_GET['error'] === 'email_not_verified'): ?>
            <div class="glass-card p-4 border border-amber-200 bg-amber-50 text-amber-800 flex items-start gap-3">
              <i class="fas fa-triangle-exclamation mt-1"></i>
              <div>
                <p class="font-bold">Email verification required</p>
                <p class="text-sm">This request cannot be approved until the requester verifies the company email link sent to their inbox.</p>
              </div>
            </div>
          <?php endif; ?>

          <!-- Company Card -->
          <div class="glass-card p-6">
            <div class="flex items-center justify-between mb-6">
              <div class="flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center relative group">
                  <i class="fas fa-building text-white text-2xl"></i>
                  <div class="absolute inset-0 rounded-2xl border-2 border-blue-200/30 animate-ping-slow opacity-70"></div>
                </div>
                <div>
                  <h2 class="text-2xl font-bold text-slate-900"><?= htmlspecialchars($req['company_name']) ?></h2>
                  <p class="text-slate-600">Requested by <?= htmlspecialchars($req['first_name'].' '.$req['last_name']) ?></p>
                </div>
              </div>
              <div class="relative">
                <?php if ($req['status'] == 'pending'): ?>
                  <div class="relative">
                    <span class="status-badge status-pending">
                      <i class="fas fa-clock mr-2"></i> Pending Review
                    </span>
                    <div class="absolute -top-1 -right-1 w-3 h-3 bg-yellow-500 rounded-full animate-ping"></div>
                  </div>
                <?php elseif ($req['status'] == 'approved'): ?>
                  <span class="status-badge status-approved px-4 py-2">
                    <i class="fas fa-check-circle mr-2"></i> Approved
                  </span>
                <?php else: ?>
                  <span class="status-badge status-rejected px-4 py-2">
                    <i class="fas fa-times-circle mr-2"></i> Rejected
                  </span>
                <?php endif; ?>
              </div>
            </div>

            <!-- Request Details Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
              <div class="bg-gradient-to-br from-slate-50 to-blue-50/30 rounded-xl p-5 border border-slate-100">
                <div class="flex items-center gap-3 mb-3">
                  <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center">
                    <i class="fas fa-user-tie text-blue-600"></i>
                  </div>
                  <div>
                    <p class="text-sm text-slate-500">Requester Info</p>
                    <p class="font-medium text-slate-900"><?= htmlspecialchars($req['first_name'].' '.$req['last_name']) ?></p>
                  </div>
                </div>
                <div class="space-y-2">
                  <div class="flex items-center gap-2 text-sm">
                    <i class="fas fa-briefcase text-slate-400 w-4"></i>
                    <span class="text-slate-700"><?= htmlspecialchars($req['job_title']) ?></span>
                  </div>
                  <div class="flex items-center gap-2 text-sm">
                    <i class="fas fa-envelope text-slate-400 w-4"></i>
                    <a href="mailto:<?= htmlspecialchars($req['company_email']) ?>" class="text-blue-600 hover:text-blue-800 transition-colors">
                      <?= htmlspecialchars($req['company_email']) ?>
                    </a>
                  </div>
                  <div class="flex items-center gap-2 text-sm">
                    <i class="fas fa-shield-halved text-slate-400 w-4"></i>
                    <?php if ($email_verified): ?>
                      <span class="text-green-700 font-medium">Email verified <?= date('M d, Y', strtotime($req['email_verified_at'])) ?></span>
                    <?php else: ?>
                      <span class="text-amber-700 font-medium">Email not verified yet</span>
                    <?php endif; ?>
                  </div>
                  <div class="flex items-center gap-2 text-sm">
                    <i class="fas fa-phone text-slate-400 w-4"></i>
                    <a href="tel:<?= htmlspecialchars($req['phone'] ?? '') ?>" class="text-slate-700">
                      <?= htmlspecialchars($req['phone'] ?? '') ?>
                    </a>
                  </div>
                </div>
              </div>

              <div class="bg-gradient-to-br from-slate-50 to-blue-50/30 rounded-xl p-5 border border-slate-100">
                <div class="flex items-center gap-3 mb-3">
                  <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-100 to-green-200 flex items-center justify-center">
                    <i class="fas fa-file-contract text-green-600"></i>
                  </div>
                  <div>
                    <p class="text-sm text-slate-500">Company Details</p>
                    <p class="font-medium text-slate-900"><?= htmlspecialchars($req['company_name']) ?></p>
                  </div>
                </div>
                <div class="space-y-2">
                  <div class="flex items-center gap-2 text-sm">
                    <i class="fas fa-hashtag text-slate-400 w-4"></i>
                    <span class="font-mono text-slate-700"><?= htmlspecialchars($req['ssm_number']) ?></span>
                  </div>
                  <div class="flex items-center gap-2 text-sm">
                    <i class="fas fa-users text-slate-400 w-4"></i>
                    <span class="text-slate-700"><?= htmlspecialchars($req['company_size']) ?> employees</span>
                  </div>
                  <div class="flex items-center gap-2 text-sm">
                    <i class="fas fa-calendar text-slate-400 w-4"></i>
                    <span class="text-slate-700">Submitted <?= date('M d, Y', strtotime($req['created_at'])) ?></span>
                  </div>
                </div>
              </div>
            </div>

            <!-- Notes Section -->
            <?php if (!empty($req['notes'])): ?>
              <div class="mb-6">
                <h3 class="text-lg font-semibold text-slate-900 mb-3 flex items-center gap-2">
                  <i class="fas fa-sticky-note text-blue-500"></i>
                  Additional Notes
                </h3>
                <div class="bg-gradient-to-br from-slate-50 to-blue-50/30 rounded-xl p-5 border border-slate-100">
                  <div class="prose prose-sm max-w-none">
                    <?= nl2br(htmlspecialchars($req['notes'])) ?>
                  </div>
                </div>
              </div>
            <?php endif; ?>

            <!-- Document Section -->
            <?php if (!empty($req['ssm_document'])): ?>
              <div>
                <h3 class="text-lg font-semibold text-slate-900 mb-3 flex items-center gap-2">
                  <i class="fas fa-file-pdf text-red-500"></i>
                  Attached Documents
                </h3>
                <div class="bg-gradient-to-br from-slate-50 to-blue-50/30 rounded-xl p-5 border border-slate-100">
                  <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                      <div class="w-12 h-12 rounded-lg bg-gradient-to-br from-red-100 to-red-200 flex items-center justify-center">
                        <i class="fas fa-file-pdf text-red-600 text-xl"></i>
                      </div>
                      <div>
                        <p class="font-medium text-slate-900">SSM Document</p>
                        <p class="text-sm text-slate-500"><?= htmlspecialchars($req['ssm_document']) ?></p>
                      </div>
                    </div>
                    <div class="flex items-center gap-2">
                      <a href="../assets/uploads/ssm_docs/<?= rawurlencode($req['ssm_document']) ?>" 
                         target="_blank" 
                         class="group flex items-center gap-2 px-4 py-2 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-lg font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300">
                        <i class="fas fa-eye group-hover:scale-110 transition-transform"></i>
                        View
                      </a>
                      <a href="../assets/uploads/ssm_docs/<?= rawurlencode($req['ssm_document']) ?>" 
                         download 
                         class="group flex items-center gap-2 px-4 py-2 bg-gradient-to-r from-green-600 to-emerald-600 text-white rounded-lg font-medium hover:shadow-lg hover:-translate-y-0.5 transition-all duration-300">
                        <i class="fas fa-download group-hover:translate-y-0.5 transition-transform"></i>
                        Download
                      </a>
                    </div>
                  </div>
                </div>
              </div>
            <?php endif; ?>
          </div>

          <!-- Timeline -->
          <div class="glass-card p-6">
            <h3 class="text-lg font-semibold text-slate-900 mb-6 flex items-center gap-2">
              <i class="fas fa-history text-purple-500"></i>
              Request Timeline
            </h3>
            <div class="relative pl-8">
              <!-- Timeline line -->
              <div class="absolute left-4 top-0 bottom-0 w-px bg-slate-200"></div>
              
              <!-- Timeline items -->
              <div class="relative mb-8">
                <div class="absolute left-4 -translate-x-1/2 w-8 h-8 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center -translate-x-1/2">
                  <i class="fas fa-plus text-white text-sm"></i>
                </div>
                <div class="ml-12">
                  <p class="font-medium text-slate-900">Request Created</p>
                  <p class="text-sm text-slate-500"><?= date('F j, Y \a\t g:i A', strtotime($req['created_at'])) ?></p>
                </div>
              </div>

              <?php if ($req['status'] !== 'pending'): ?>
                <div class="relative mb-8">
                  <div class="absolute left-4 -translate-x-1/2 w-8 h-8 rounded-full bg-gradient-to-br from-green-500 to-emerald-600 flex items-center justify-center -translate-x-1/2">
                    <i class="fas fa-check text-white text-sm"></i>
                  </div>
                  <div class="ml-12">
                    <p class="font-medium text-slate-900">Request <?= ucfirst($req['status']) ?></p>
                    <p class="text-sm text-slate-500">Status updated to <?= $req['status'] ?></p>
                  </div>
                </div>
              <?php else: ?>
                <div class="relative">
                  <div class="absolute left-4 -translate-x-1/2 w-8 h-8 rounded-full bg-gradient-to-br from-yellow-500 to-orange-600 flex items-center justify-center -translate-x-1/2 animate-pulse">
                    <i class="fas fa-clock text-white text-sm"></i>
                  </div>
                  <div class="ml-12">
                    <p class="font-medium text-slate-900">Awaiting Review</p>
                    <p class="text-sm text-slate-500">Pending admin approval</p>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <!-- Right Column: Actions & Related -->
        <div class="space-y-6">
          <!-- Action Panel -->
          <div class="glass-card p-6">
            <h3 class="text-lg font-semibold text-slate-900 mb-6 flex items-center gap-2">
              <i class="fas fa-bolt text-yellow-500"></i>
              Quick Actions
            </h3>
            
            <div class="space-y-3">
              <?php if ($req['status'] === 'pending'): ?>
                <?php if ($email_verified): ?>
                  <a href="approve_request.php?id=<?= $req['id'] ?>" 
                     id="approveBtn"
                     class="group w-full flex items-center justify-between p-4 bg-green-50 text-green-700 hover:bg-green-100 rounded-lg border border-green-200 rounded-xl hover:shadow-md hover:border-green-300 transition-all duration-300">
                    <div class="flex items-center gap-3">
                      <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-green-500 to-emerald-600 flex items-center justify-center">
                        <i class="fas fa-check text-white"></i>
                      </div>
                      <div>
                        <p class="font-semibold text-slate-900">Approve Request</p>
                        <p class="text-sm text-slate-500">Grant access to company</p>
                      </div>
                    </div>
                    <i class="fas fa-chevron-right text-green-600 group-hover:translate-x-1 transition-transform"></i>
                  </a>
                <?php else: ?>
                  <div class="w-full flex items-center justify-between p-4 bg-amber-50 text-amber-700 rounded-xl border border-amber-200">
                    <div class="flex items-center gap-3">
                      <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-amber-500 to-orange-500 flex items-center justify-center">
                        <i class="fas fa-envelope-circle-check text-white"></i>
                      </div>
                      <div>
                        <p class="font-semibold text-slate-900">Waiting for Email Verification</p>
                        <p class="text-sm text-slate-500">Approve unlocks after the requester clicks the email link</p>
                      </div>
                    </div>
                    <i class="fas fa-lock text-amber-600"></i>
                  </div>
                <?php endif; ?>

                <a href="reject_request.php?id=<?= $req['id'] ?>" 
                   id="rejectBtn"
                   class="group w-full flex items-center justify-between p-4 bg-red-50 text-red-700 hover:bg-red-100 rounded-lg border border-red-200 rounded-xl hover:shadow-md hover:border-red-300 transition-all duration-300">
                  <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-red-500 to-pink-600 flex items-center justify-center">
                      <i class="fas fa-times text-white"></i>
                    </div>
                    <div>
                      <p class="font-semibold text-slate-900">Reject Request</p>
                      <p class="text-sm text-slate-500">Deny access request</p>
                    </div>
                  </div>
                  <i class="fas fa-chevron-right text-red-600 group-hover:translate-x-1 transition-transform"></i>
                </a>
              <?php else: ?>
                <div class="p-4 bg-gradient-to-r from-slate-50 to-blue-50/30 border border-slate-200 rounded-xl">
                  <div class="flex items-center gap-3 mb-3">
                    <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-<?= $req['status']=='approved' ? 'green' : 'red' ?>-500 to-<?= $req['status']=='approved' ? 'emerald' : 'pink' ?>-600 flex items-center justify-center">
                      <i class="fas fa-<?= $req['status']=='approved' ? 'check' : 'times' ?> text-white"></i>
                    </div>
                    <div>
                      <p class="font-semibold text-slate-900">Request <?= ucfirst($req['status']) ?></p>
                      <p class="text-sm text-slate-500">No further action required</p>
                    </div>
                  </div>
                  <div class="text-sm text-slate-600 p-3 bg-white/50 rounded-lg">
                    This request was <?= $req['status'] ?> on <?= date('M d, Y', strtotime($req['updated_at'] ?? $req['created_at'])) ?>
                  </div>
                </div>
              <?php endif; ?>

                  <?php
                  $to = $req['company_email'];
                  $subject = "Regarding Your Access Request #".$req['id'];
                  $body =
                    "Hello ".$req['first_name'].",\n\n".
                    "We are contacting you from the HIRELOCK platform regarding your access request (Request #".$req['id'].") ".
                    "for ".$req['company_name'].".\n\n".
                    "Best regards,\nHIRELOCK Admin Team";
                  ?>

                  <a href="https://mail.google.com/mail/?view=cm&fs=1&to=<?= rawurlencode($to) ?>&su=<?= rawurlencode($subject) ?>&body=<?= rawurlencode($body) ?>"
                  target="_blank"
                 class="group w-full flex items-center justify-between p-4 bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-xl hover:shadow-md hover:border-blue-300 transition-all duration-300">
                <div class="flex items-center gap-3">
                  <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center">
                    <i class="fas fa-envelope text-white"></i>
                  </div>
                  <div>
                    <p class="font-semibold text-slate-900">Contact Requester</p>
                    <p class="text-sm text-slate-500">Send email to <?= htmlspecialchars($req['first_name']) ?></p>
                  </div>
                </div>
                <i class="fas fa-chevron-right text-blue-600 group-hover:translate-x-1 transition-transform"></i>
              </a>

              <a href="javascript:window.print()" 
                    class="group w-full flex items-center justify-between p-4
                            bg-gradient-to-r from-purple-50 to-violet-50
                            border border-purple-200 rounded-xl
                            hover:shadow-md hover:border-purple-300
                            transition-all duration-300">
                <div class="flex items-center gap-3">
                 <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-purple-500 to-violet-600 flex items-center justify-center">
                    <i class="fas fa-print fa-fw text-white"></i>
                  </div>
                  <div>
                    <p class="font-semibold text-slate-900">Print Details</p>
                    <p class="text-sm text-slate-500">Generate PDF/printable version</p>
                  </div>
                </div>
                <i class="fas fa-chevron-right text-purple-600 group-hover:translate-x-1 transition-transform"></i>
              </a>
            </div>
          </div>

          <!-- Related Requests -->
          <?php if (!empty($company_requests)): ?>
            <div class="glass-card p-6">
              <h3 class="text-lg font-semibold text-slate-900 mb-6 flex items-center gap-2">
                <i class="fas fa-link text-indigo-500"></i>
                Related Requests
              </h3>
              <div class="space-y-3">
                <?php foreach ($company_requests as $related): ?>
                  <a href="view_request.php?id=<?= $related['id'] ?>" 
                     class="group flex items-center justify-between p-3 rounded-lg hover:bg-slate-50 transition-colors">
                    <div class="flex items-center gap-3">
                      <div class="w-8 h-8 rounded-lg <?= $related['status']=='approved' ? 'bg-green-100 text-green-600' : ($related['status']=='rejected' ? 'bg-red-100 text-red-600' : 'bg-yellow-100 text-yellow-600') ?> flex items-center justify-center">
                        <i class="fas fa-<?= $related['status']=='approved' ? 'check' : ($related['status']=='rejected' ? 'times' : 'clock') ?> text-xs"></i>
                      </div>
                      <div>
                        <p class="text-sm font-medium text-slate-900">Request #<?= $related['id'] ?></p>
                        <p class="text-xs text-slate-500"><?= date('M d, Y', strtotime($related['created_at'])) ?></p>
                      </div>
                    </div>
                    <i class="fas fa-chevron-right text-slate-400 group-hover:text-blue-600 group-hover:translate-x-1 transition-all"></i>
                  </a>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>

          <!-- Request Meta -->
          <div class="glass-card p-6">
            <h3 class="text-lg font-semibold text-slate-900 mb-6 flex items-center gap-2">
              <i class="fas fa-info-circle text-blue-500"></i>
              Request Information
            </h3>
            <div class="space-y-3">
              <div class="flex justify-between">
                <span class="text-sm text-slate-500">Request ID</span>
                <span class="text-sm font-medium text-slate-900 font-mono">#<?= $req['id'] ?></span>
              </div>
              <div class="flex justify-between">
                <span class="text-sm text-slate-500">Created</span>
                <span class="text-sm font-medium text-slate-900"><?= date('M d, Y', strtotime($req['created_at'])) ?></span>
              </div>
              <div class="flex justify-between">
                <span class="text-sm text-slate-500">Last Updated</span>
                <span class="text-sm font-medium text-slate-900"><?= date('M d, Y', strtotime($req['updated_at'] ?? $req['created_at'])) ?></span>
              </div>
              <div class="flex justify-between">
                <span class="text-sm text-slate-500">Status</span>
                <span class="text-sm font-medium <?= $req['status']=='approved' ? 'text-green-600' : ($req['status']=='rejected' ? 'text-red-600' : 'text-yellow-600') ?>">
                  <?= ucfirst($req['status']) ?>
                </span>
              </div>
              <div class="flex justify-between">
                <span class="text-sm text-slate-500">Review Priority</span>
                <span class="text-sm font-medium text-<?= $req['status']=='pending' ? 'yellow' : 'green' ?>-600">
                  <?= $req['status']=='pending' ? 'High' : 'Completed' ?>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- SweetAlert2 JS -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <script>
    // Mobile Menu Toggle
    document.getElementById('menuToggle')?.addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('active');
    });

    // Confirmation dialogs for actions
    document.addEventListener('DOMContentLoaded', function() {
      const approveBtn = document.getElementById('approveBtn');
      const rejectBtn = document.getElementById('rejectBtn');

      if (approveBtn) {
        approveBtn.addEventListener('click', function(e) {
          e.preventDefault();
          const url = this.href;
          
          Swal.fire({
            title: 'Approve This Request?',
            html: `
              <div class="text-center">
                <div class="w-20 h-20 mx-auto mb-4 rounded-full bg-gradient-to-br from-green-100 to-emerald-200 flex items-center justify-center animate-pulse">
                  <i class="fas fa-check text-green-600 text-3xl"></i>
                </div>
                <p class="text-lg font-medium text-slate-900 mb-2">${<?= json_encode($req['company_name']) ?>}</p>
                <p class="text-slate-600 mb-4">This will grant access to the company portal and create HR accounts.</p>
                <div class="bg-green-50 border border-green-200 rounded-lg p-3 text-left">
                  <p class="text-sm font-medium text-green-800 mb-1">What happens next:</p>
                  <ul class="text-sm text-green-700 space-y-1">
                    <li class="flex items-center gap-2"><i class="fas fa-check-circle"></i> Company gets portal access</li>
                    <li class="flex items-center gap-2"><i class="fas fa-user-plus"></i> HR accounts are created</li>
                    <li class="flex items-center gap-2"><i class="fas fa-envelope"></i> Welcome email sent</li>
                  </ul>
                </div>
              </div>
            `,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: '<i class="fas fa-check-circle mr-2"></i> Yes, Approve',
            cancelButtonText: '<i class="fas fa-times mr-2"></i> Cancel',
            confirmButtonColor: '#10b981',
            cancelButtonColor: '#6b7280',
            backdrop: 'rgba(8, 47, 73, 0.3)',
            customClass: {
              popup: 'animate__animated animate__zoomIn'
            },
            width: 500
          }).then((result) => {
            if (result.isConfirmed) {
              // Add loading state
              Swal.fire({
                title: 'Processing...',
                html: `
                  <div class="text-center">
                    <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-gradient-to-br from-blue-100 to-indigo-200 flex items-center justify-center">
                      <i class="fas fa-spinner fa-spin text-blue-600 text-2xl"></i>
                    </div>
                    <p class="text-slate-700">Approving request and setting up company access...</p>
                  </div>
                `,
                showConfirmButton: false,
                allowOutsideClick: false,
                backdrop: 'rgba(255, 255, 255, 0.9)'
              });
              
              setTimeout(() => {
                window.location.href = url;
              }, 1000);
            }
          });
        });
      }

      if (rejectBtn) {
        rejectBtn.addEventListener('click', function(e) {
          e.preventDefault();
          const url = this.href;
          
          Swal.fire({
            title: 'Reject This Request?',
            html: `
              <div class="text-center">
                <div class="w-20 h-20 mx-auto mb-4 rounded-full bg-gradient-to-br from-red-100 to-pink-200 flex items-center justify-center">
                  <i class="fas fa-times text-red-600 text-3xl"></i>
                </div>
                <p class="text-lg font-medium text-slate-900 mb-2">${<?= json_encode($req['company_name']) ?>}</p>
                <p class="text-slate-600 mb-4">This will deny access to the company portal.</p>
                <div class="bg-red-50 border border-red-200 rounded-lg p-3 text-left">
                  <p class="text-sm font-medium text-red-800 mb-1">Important:</p>
                  <ul class="text-sm text-red-700 space-y-1">
                    <li class="flex items-center gap-2"><i class="fas fa-ban"></i> Company access will be denied</li>
                    <li class="flex items-center gap-2"><i class="fas fa-envelope"></i> Rejection email will be sent</li>
                    <li class="flex items-center gap-2"><i class="fas fa-history"></i> Request marked as rejected</li>
                  </ul>
                </div>
              </div>
            `,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: '<i class="fas fa-times-circle mr-2"></i> Yes, Reject',
            cancelButtonText: '<i class="fas fa-arrow-left mr-2"></i> Go Back',
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#6b7280',
            backdrop: 'rgba(8, 47, 73, 0.3)',
            customClass: {
              popup: 'animate__animated animate__zoomIn'
            },
            width: 500
          }).then((result) => {
            if (result.isConfirmed) {
              window.location.href = url;
            }
          });
        });
      }

      document.getElementById('printRequest')?.addEventListener('click', function() {
        Swal.fire({
          title: 'Print Request Details',
          html: `
            <div class="text-center">
              <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-gradient-to-br from-blue-100 to-indigo-200 flex items-center justify-center">
                <i class="fas fa-print text-blue-600 text-2xl"></i>
              </div>
              <p class="text-slate-700">Generate a printable version of this request?</p>
            </div>
          `,
          showCancelButton: true,
          confirmButtonText: 'Print',
          cancelButtonText: 'Cancel',
          confirmButtonColor: '#2563eb',
        }).then((result) => {
          if (result.isConfirmed) {
            window.print();
          }
        });
      });

      }); // ✅ THIS was missing

      

    // Print styles
    const style = document.createElement('style');
    style.innerHTML = `
      @media print {
        .sidebar, .main-content > div:first-child, .glass-card > div:first-child, button, a[href*="approve"], a[href*="reject"] {
          display: none !important;
        }
        .glass-card {
          box-shadow: none !important;
          border: 1px solid #ddd !important;
          break-inside: avoid;
        }
        body {
          background: white !important;
          color: black !important;
        }
        .gradient-text {
          background: none !important;
          color: black !important;
        }
        .status-badge {
          background: #f3f4f6 !important;
          color: black !important;
          border: 1px solid #ddd !important;
        }
      }
    `;
    document.head.appendChild(style);
  </script>
  <script src="../assets/js/responsive.js"></script>
</body>
</html>
