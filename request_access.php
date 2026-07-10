<?php
require 'db_connect.php';
require 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

function get_blocked_public_email_domains(): array
{
    global $conn;
    
    // Check if the settings table has blocked_domains configured
    try {
        $result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'blocked_domains'");
        if ($result && $row = $result->fetch_row()) {
            $domains_str = $row[0] ?? '';
            if (!empty($domains_str)) {
                return array_map('trim', explode(',', $domains_str));
            }
        }
    } catch (Exception $e) {
        // Fallback to default array if settings table doesn't exist yet
    }

    return [
        'gmail.com',
        'googlemail.com',
        'yahoo.com',
        'ymail.com',
        'rocketmail.com',
        'outlook.com',
        'hotmail.com',
        'live.com',
        'msn.com',
        'icloud.com',
        'me.com',
        'mac.com',
        'aol.com',
        'proton.me',
        'protonmail.com',
        'zoho.com',
        'mail.com',
        'gmx.com',
        'gmx.net',
        'yandex.com',
        'tutanota.com',
        'tuta.com',
        'fastmail.com',
        'hey.com',
        'mailinator.com',
        'tempmail.com',
        '10minutemail.com',
        'guerrillamail.com',
        'trashmail.com',
    ];
}

function get_email_domain(string $email): string
{
    $parts = explode('@', $email);
    return strtolower(trim(end($parts)));
}

function is_public_email_domain(string $domain): bool
{
    return in_array($domain, get_blocked_public_email_domains(), true);
}

function has_mail_exchange_record(string $domain): bool
{
    return checkdnsrr($domain, 'MX');
}

function send_company_email_verification(string $email, string $name, string $verification_url): void
{
    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = SMTP_AUTH;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = SMTP_SECURE;
    $mail->Port       = SMTP_PORT;

    $mail->setFrom(SMTP_USER, 'HIRELOCK System');
    $mail->addAddress($email, $name);
    $mail->isHTML(true);
    $mail->CharSet = 'UTF-8';
    $mail->Subject = 'Verify your HIRELOCK company email';

    $safe_name = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $safe_url = htmlspecialchars($verification_url, ENT_QUOTES, 'UTF-8');

    $mail->Body = "
        <div style='font-family:Arial,Helvetica,sans-serif;background:#f8fafc;padding:32px;'>
            <div style='max-width:560px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;'>
                <div style='background:#2563eb;color:#ffffff;padding:24px;text-align:center;'>
                    <div style='font-size:26px;font-weight:800;'>HIRELOCK</div>
                    <div style='font-size:14px;margin-top:6px;color:#dbeafe;'>Company Email Verification</div>
                </div>
                <div style='padding:28px;color:#0f172a;'>
                    <h2 style='margin:0 0 12px;font-size:20px;'>Hi {$safe_name},</h2>
                    <p style='margin:0 0 18px;line-height:1.6;color:#475569;'>
                        Please verify that you own this company email before your access request can be reviewed.
                    </p>
                    <p style='text-align:center;margin:28px 0;'>
                        <a href='{$safe_url}' style='display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;padding:13px 22px;border-radius:10px;font-weight:700;'>
                            Verify Company Email
                        </a>
                    </p>
                    <p style='font-size:13px;line-height:1.6;color:#64748b;'>
                        This verification link expires in 24 hours. If you did not request access to HIRELOCK, you can ignore this email.
                    </p>
                </div>
            </div>
        </div>
    ";

    $mail->AltBody = "Hi {$name},\n\nVerify your HIRELOCK company email using this link:\n{$verification_url}\n\nThis link expires in 24 hours.";
    $mail->send();
}

// -----------------------------
// PROCESS FORM SUBMISSION
// -----------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check if public registration is disabled in settings
    try {
        $chk_reg = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'allow_public_registration'");
        if ($chk_reg && $r = $chk_reg->fetch_row()) {
            if ($r[0] === '0') {
                $error = "Public company registration is currently closed by the platform administrators. Please contact support.";
            }
        }
    } catch (Exception $e) {
        // Table settings might not exist yet; default to allowing registration
    }

    $company_name   = trim($_POST['company_name'] ?? '');
    $company_email  = strtolower(trim($_POST['company_email'] ?? ''));
    $company_phone  = trim($_POST['company_phone'] ?? '');
    $ssm_number     = trim($_POST['ssm_number'] ?? '');
    $first_name     = trim($_POST['first_name'] ?? '');
    $last_name      = trim($_POST['last_name'] ?? '');
    $contact_phone = trim($_POST['contact_phone'] ?? '');
    $job_title      = trim($_POST['job_title'] ?? '');
    $company_size   = trim($_POST['company_size'] ?? '');
    $notes          = trim($_POST['notes'] ?? '') ?: null;
    $filePath = NULL;
    $company_email_domain = get_email_domain($company_email);

    if (!filter_var($company_email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid company email address.";
    } elseif (is_public_email_domain($company_email_domain)) {
        $error = "Please use your official company email address. Public email providers such as Gmail, Yahoo, Outlook, and similar services are not accepted.";
    } elseif (!has_mail_exchange_record($company_email_domain)) {
        $error = "Please use a company email domain that can receive email. We could not verify mail records for " . $company_email_domain . ".";
    }

    $existing_unverified_request_id = null;
    if (!isset($error)) {
        $existing_check = $conn->prepare("
            SELECT id, status, email_verified_at
            FROM companies
            WHERE company_email = ?
            LIMIT 1
        ");
        $existing_check->bind_param("s", $company_email);
        $existing_check->execute();
        $existing_result = $existing_check->get_result();
        $existing_request = $existing_result->fetch_assoc();
        $existing_check->close();

        if ($existing_request) {
            if ($existing_request['status'] === 'pending' && empty($existing_request['email_verified_at'])) {
                $existing_unverified_request_id = (int) $existing_request['id'];
            } else {
                $error = "An access request already exists for this company email.";
            }
        }
    }

    if (!isset($error) && !empty($_FILES['ssm_document']['name'])) {
        $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
        $ext = strtolower(pathinfo($_FILES['ssm_document']['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed)) {
            $error = "Only PDF, JPG, JPEG, PNG allowed.";
        } else {
            if (!is_dir("assets/uploads/ssm_docs")) {
                mkdir("assets/uploads/ssm_docs", 0777, true);
            }

            $newFileName = "ssm_" . time() . "_" . rand(1000, 9999) . "." . $ext;
            $uploadPath = "assets/uploads/ssm_docs/" . $newFileName;

            move_uploaded_file($_FILES['ssm_document']['tmp_name'], $uploadPath);
            $filePath = $newFileName;
        }
    }

    if (!isset($error)) {
        $verification_token = bin2hex(random_bytes(32));
        $verification_token_hash = hash('sha256', $verification_token);
        $verification_expires_at = date('Y-m-d H:i:s', time() + 86400);
        $requester_name = trim($first_name . ' ' . $last_name);
        $verification_url = rtrim(BASE_URL, '/') . '/verify_company_email.php?token=' . urlencode($verification_token);

        if ($existing_unverified_request_id) {
            $stmt = $conn->prepare("
                UPDATE companies
                SET company_name = ?,
                    phone = ?,
                    ssm_number = ?,
                    ssm_document = COALESCE(?, ssm_document),
                    first_name = ?,
                    last_name = ?,
                    contact_phone = ?,
                    job_title = ?,
                    company_size = ?,
                    notes = ?,
                    email_verification_token_hash = ?,
                    email_verification_expires_at = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");

            $stmt->bind_param(
                "ssssssssssssi",
                $company_name,
                $company_phone,
                $ssm_number,
                $filePath,
                $first_name,
                $last_name,
                $contact_phone,
                $job_title,
                $company_size,
                $notes,
                $verification_token_hash,
                $verification_expires_at,
                $existing_unverified_request_id
            );
        } else {
            $stmt = $conn->prepare("
                INSERT INTO companies
                (company_name, company_email, phone, ssm_number, ssm_document, first_name, last_name, contact_phone, job_title, company_size, notes, status, email_verification_token_hash, email_verification_expires_at, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, NOW())
            ");

            $stmt->bind_param(
                "sssssssssssss",
                $company_name,
                $company_email,
                $company_phone,
                $ssm_number,
                $filePath,
                $first_name,
                $last_name,
                $contact_phone,
                $job_title,
                $company_size,
                $notes,
                $verification_token_hash,
                $verification_expires_at
            );
        }

        if ($stmt->execute()) {
            try {
                send_company_email_verification($company_email, $requester_name, $verification_url);
                $success = true;
            } catch (Throwable $mail_error) {
                $error = "Your request was saved, but we could not send the verification email. Please contact support.";
            }
        } else {
            if ($conn->errno === 1062) {
                $error = "An access request already exists for this company email.";
            } else {
                $error = "Database error occurred.";
            }
        }
    }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Request Access | HIRELOCK — Smart Recruitment Automation</title>
  
  <!-- Tailwind CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="assets/css/register.css">
  <link rel="stylesheet" href="assets/css/landing.css">
  
  <!-- Font Awesome -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  
  <!-- Animate.css -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
  
  <style>
    /* Custom scrollbar */
    .custom-scrollbar::-webkit-scrollbar {
      width: 6px;
    }
    .custom-scrollbar::-webkit-scrollbar-track {
      background: #f1f5f9;
    }
    .custom-scrollbar::-webkit-scrollbar-thumb {
      background: #cbd5e1;
      border-radius: 3px;
    }
    .custom-scrollbar::-webkit-scrollbar-thumb:hover {
      background: #94a3b8;
    }
  </style>
  
  <script>
    tailwind.config = {
      theme: {
        extend: {
          animation: {
            'fade-in': 'fadeIn 0.8s ease-out',
            'fade-in-up': 'fadeInUp 0.8s ease-out',
            'slide-up': 'slideUp 0.8s ease-out',
            'float': 'float 6s ease-in-out infinite',
            'pulse-glow': 'pulseGlow 3s ease-in-out infinite',
            'gradient-shift': 'gradient-shift 8s ease infinite',
            'shimmer': 'shimmer 2s infinite',
          },
          keyframes: {
            fadeIn: {
              '0%': { opacity: '0' },
              '100%': { opacity: '1' },
            },
            fadeInUp: {
              '0%': { opacity: '0', transform: 'translateY(20px)' },
              '100%': { opacity: '1', transform: 'translateY(0)' },
            },
            slideUp: {
              '0%': { opacity: '0', transform: 'translateY(40px)' },
              '100%': { opacity: '1', transform: 'translateY(0)' },
            },
            float: {
              '0%, 100%': { transform: 'translateY(0)' },
              '50%': { transform: 'translateY(-15px)' },
            },
            pulseGlow: {
              '0%, 100%': { boxShadow: '0 0 20px rgba(37, 99, 235, 0.4)' },
              '50%': { boxShadow: '0 0 35px rgba(37, 99, 235, 0.7)' },
            },
            'gradient-shift': {
              '0%, 100%': { backgroundPosition: '0% 50%' },
              '50%': { backgroundPosition: '100% 50%' },
            },
            shimmer: {
              '0%': { transform: 'translateX(-100%)' },
              '100%': { transform: 'translateX(100%)' },
            }
          }
        }
      }
    }
  </script>
</head>
<body class="antialiased bg-slate-50 text-slate-900 overflow-x-hidden">

  <!-- Back Button -->
  <a href="index.php" class="fixed top-8 left-8 z-50 group flex items-center gap-3 px-5 py-3 bg-white/90 backdrop-blur-sm rounded-xl shadow-lg hover:shadow-xl hover:-translate-y-0.5 transition-all duration-300 border border-slate-200/60">
    <i class="fas fa-arrow-left text-blue-600 group-hover:-translate-x-1 transition-transform"></i>
    <span class="font-medium text-slate-800">Back to Home</span>
  </a>

  <!-- Animated Background -->
  <div class="fixed inset-0 overflow-hidden pointer-events-none">
    <div class="absolute top-20 left-10 w-96 h-96 bg-blue-400 rounded-full filter blur-[100px] opacity-10 animate-float"></div>
    <div class="absolute bottom-40 right-10 w-80 h-80 bg-indigo-400 rounded-full filter blur-[100px] opacity-10 animate-float" style="animation-delay: 2s;"></div>
    <div class="absolute top-1/2 left-1/3 w-64 h-64 bg-blue-300 rounded-full filter blur-[80px] opacity-10 animate-float" style="animation-delay: 4s;"></div>
  </div>

  <!-- Main Content -->
  <main class="min-h-screen flex items-center justify-center px-4 py-8">
    <div class="w-full max-w-6xl mx-auto">
      <!-- Header for mobile -->
      <div class="lg:hidden text-center mb-8 animate-fade-in-up">
        <div class="flex items-center justify-center gap-3 mb-4">
          <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-100 to-indigo-100 flex items-center justify-center">
            <i class="fas fa-building text-blue-600 text-xl"></i>
          </div>
          <span class="text-2xl font-bold text-slate-900">HIRE<span class="text-blue-600">LOCK</span></span>
        </div>
        <h1 class="text-3xl font-bold text-slate-900 mb-3">
          Request <span class="gradient-text">Company Access</span>
        </h1>
        <p class="text-slate-600">
          Join hundreds of HR teams using HIRELOCK to streamline their recruitment.
        </p>
      </div>

      <!-- Two‑column layout -->
      <div class="grid grid-cols-1 lg:grid-cols-10 gap-6 lg:gap-8 items-start">
        <!-- LEFT INFO (Desktop only) -->
        <div class="lg:col-span-4 hidden lg:block mt-20">
          <div class="sticky top-8 custom-scrollbar max-h-[calc(100vh-4rem)] overflow-y-auto pr-2">
            <div class="animate-slide-up">
              <div class="flex items-center gap-3 mb-8">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-100 to-indigo-100 flex items-center justify-center">
                  <i class="fas fa-building text-blue-600 text-xl"></i>
                </div>
                <span class="text-2xl font-bold text-slate-900">HIRE<span class="text-blue-600">LOCK</span></span>
              </div>

              <h1 class="text-4xl font-bold text-slate-900 mb-4">
                Request <span class="text-blue-600">Company Access</span>
              </h1>

              <p class="text-lg text-slate-600 mb-8 leading-relaxed">
                Complete this form to request platform access for your company. Our team will review and activate your account within 24-48 hours.
              </p>

              <!-- Benefits -->
              <div class="glass-card p-6 rounded-2xl border border-slate-200 mb-6">
                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                  <i class="fas fa-shield-check text-blue-600"></i>
                  Why verification matters
                </h3>

                <div class="space-y-4">
                  <div class="flex items-start gap-3">
                    <div class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0 mt-0.5">
                      <i class="fas fa-user-lock text-blue-600 text-sm"></i>
                    </div>
                    <div>
                      <h4 class="font-bold text-slate-900 mb-1 text-sm">Secure Company Access</h4>
                      <p class="text-xs text-slate-600">Role‑based permissions ensure only authorized HR personnel can access sensitive data.</p>
                    </div>
                  </div>

                  <div class="flex items-start gap-3">
                    <div class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0 mt-0.5">
                      <i class="fas fa-bolt text-blue-600 text-sm"></i>
                    </div>
                    <div>
                      <h4 class="font-bold text-slate-900 mb-1 text-sm">AI‑Powered Onboarding</h4>
                      <p class="text-xs text-slate-600">Get your team up and running with automated setup.</p>
                    </div>
                  </div>

                  <div class="flex items-start gap-3">
                    <div class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0 mt-0.5">
                      <i class="fas fa-headset text-blue-600 text-sm"></i>
                    </div>
                    <div>
                      <h4 class="font-bold text-slate-900 mb-1 text-sm">Dedicated Support</h4>
                      <p class="text-xs text-slate-600">Priority support during onboarding.</p>
                    </div>
                  </div>
                </div>

                <div class="mt-6 pt-4 border-t border-slate-200">
                  <div class="flex items-center justify-between text-xs">
                    <span class="text-slate-600">Typical approval time:</span>
                    <span class="font-bold text-blue-600 flex items-center gap-1">
                      <i class="fas fa-clock text-xs"></i>24‑48 hours
                    </span>
                  </div>
                </div>
              </div>

              <!-- Security badges -->
              <div class="glass-card p-4 rounded-xl border border-slate-200">
                <div class="flex items-center justify-between text-xs text-slate-600">
                  <span class="flex items-center gap-2">
                    <i class="fas fa-shield-alt text-blue-500"></i>
                    <span>SSL Encrypted</span>
                  </span>
                  <span class="flex items-center gap-2">
                    <i class="fas fa-lock text-blue-500"></i>
                    <span>PDPA Compliant</span>
                  </span>
                  <span class="flex items-center gap-2">
                    <i class="fas fa-bolt text-blue-500"></i>
                    <span>Fast Processing</span>
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- RIGHT FORM -->
        <div class="lg:col-span-6">
          <div class="animate-fade-in-up">
            <div class="glass-card w-full p-6 lg:p-8 rounded-2xl border border-slate-200 shadow-lg relative overflow-hidden">
              <!-- Shimmer top line -->
              <div class="absolute top-0 left-0 w-full h-1 bg-gradient-to-r from-blue-500 via-indigo-500 to-blue-500 animate-gradient"></div>

              <!-- Form header -->
              <div class="mb-6">
                <h2 class="text-2xl font-bold text-slate-900 mb-2">Company Verification Form</h2>
                <p class="text-slate-600 text-sm">Fill in your company details for platform access</p>
              </div>

              <?php if (isset($error)): ?>
                <div class="mb-6 p-3 rounded-lg bg-red-50 border border-red-200 flex items-start gap-3 text-sm">
                  <i class="fas fa-exclamation-circle text-red-500 text-lg mt-0.5"></i>
                  <div>
                    <h4 class="font-bold text-red-700 mb-1">Submission Error</h4>
                    <p class="text-red-600"><?= htmlspecialchars($error) ?></p>
                  </div>
                </div>
              <?php endif; ?>

              <?php if (isset($success)): ?>
                <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start gap-3">
                  <i class="fas fa-check-circle text-green-500 text-xl mt-0.5"></i>
                  <div>
                    <h4 class="font-bold text-green-700 mb-1">Request Submitted!</h4>
                    <p class="text-green-600 text-sm">We sent a verification link to your company email. Please verify it before admin review can continue.</p>
                  </div>
                </div>
              <?php endif; ?>

              <form class="space-y-5" method="POST" enctype="multipart/form-data">
                <!-- ==== COMPANY INFORMATION ==== -->
                <div class="bg-blue-50/30 p-4 rounded-xl border border-blue-100">
                  <h3 class="font-bold text-slate-900 mb-3 text-sm flex items-center gap-2">
                    <i class="fas fa-building text-blue-600"></i>Company Information
                  </h3>

                  <div class="space-y-3">
                    <!-- Company Name -->
                    <div>
                      <label class="block text-xs font-medium text-slate-700 mb-1">
                        Company Name <span class="text-red-500">*</span>
                      </label>
                      <div class="relative">
                        <input type="text" name="company_name" required
                              class="w-full px-3 py-2 pl-10 rounded-lg border border-slate-300 bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-200 text-sm"
                              placeholder="Enter your company name">
                        <i class="fas fa-building absolute left-3 top-1/2 transform -translate-y-1/2 text-slate-400 text-sm"></i>
                      </div>
                    </div>

                    <!-- Email + Phone -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                      <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">
                          Company Email <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                          <input type="email" name="company_email" id="companyEmail" required
                                class="w-full px-3 py-2 pl-10 rounded-lg border border-slate-300 bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-200 text-sm"
                                placeholder="name@company.com">
                          <i class="fas fa-envelope absolute left-3 top-1/2 transform -translate-y-1/2 text-slate-400 text-sm"></i>
                        </div>
                        <p id="companyEmailHelp" class="mt-1 text-xs text-slate-500">
                          Use an official company email. Public providers like Gmail, Yahoo, and Outlook are not accepted.
                        </p>
                      </div>

                      <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">
                          Company Phone <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                          <input type="text" name="company_phone" required
                                class="w-full px-3 py-2 pl-10 rounded-lg border border-slate-300 bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-200 text-sm"
                                placeholder="+1234567890">
                          <i class="fas fa-phone absolute left-3 top-1/2 transform -translate-y-1/2 text-slate-400 text-sm"></i>
                        </div>
                      </div>
                    </div>

                    <!-- SSM Number + Document -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                      <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">
                          SSM Number <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                          <input type="text" name="ssm_number" required
                                class="w-full px-3 py-2 pl-10 rounded-lg border border-slate-300 bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-200 text-sm"
                                placeholder="Enter SSM number">
                          <i class="fas fa-file-lines absolute left-3 top-1/2 transform -translate-y-1/2 text-slate-400 text-sm"></i>
                        </div>
                      </div>

                      <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">
                          SSM Document (Optional)
                        </label>
                        <div class="relative">
                          <input type="file" name="ssm_document" accept=".pdf,.jpg,.jpeg,.png"
                                class="w-full px-3 py-2 pl-10 rounded-lg border border-slate-300 bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-200 text-sm file:text-xs">
                          <i class="fas fa-upload absolute left-3 top-1/2 transform -translate-y-1/2 text-slate-400 text-sm"></i>
                        </div>
                        <p class="text-xs text-slate-500 mt-1">PDF, JPG, PNG (Max 5 MB)</p>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- ==== PRIMARY CONTACT PERSON ==== -->
                <div class="bg-indigo-50/30 p-4 rounded-xl border border-indigo-100">
                  <h3 class="font-bold text-slate-900 mb-3 text-sm flex items-center gap-2">
                    <i class="fas fa-user-tie text-indigo-600"></i>Primary Contact Person
                  </h3>

                  <div class="space-y-3">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                      <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">
                          First Name <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                          <input type="text" name="first_name" required
                                class="w-full px-3 py-2 pl-10 rounded-lg border border-slate-300 bg-white focus:border-blue-500 outline-none transition-all duration-200 text-sm"
                                placeholder="John">
                          <i class="fas fa-user absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                        </div>
                      </div>

                      <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">
                          Last Name <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                          <input type="text" name="last_name" required
                                class="w-full px-3 py-2 pl-10 rounded-lg border border-slate-300 bg-white focus:border-blue-500 outline-none transition-all duration-200 text-sm"
                                placeholder="Doe">
                          <i class="fas fa-user absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                        </div>
                      </div>
                    </div>

                    <!-- Phone + Job Title -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                      <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">
                          Contact Phone <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                          <input type="tel" name="contact_phone" required
                                class="w-full px-3 py-2 pl-10 rounded-lg border border-slate-300 bg-white focus:border-blue-500 outline-none transition-all duration-200 text-sm"
                                placeholder="+60 12‑345 6789">
                          <i class="fas fa-phone absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                        </div>
                      </div>

                      <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">
                          Job Title <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                          <select name="job_title" required
                                  class="w-full px-3 py-2 pl-10 rounded-lg border border-slate-300 bg-white focus:border-blue-500 outline-none transition-all duration-200 text-sm appearance-none">
                            <option value="">Select your role</option>
                            <option value="HR Manager">HR Manager</option>
                            <option value="HR Executive">HR Executive</option>
                            <option value="Recruiter">Recruiter</option>
                            <option value="Hiring Manager">Hiring Manager</option>
                            <option value="Director / Founder">Director / Founder</option>
                            <option value="Other">Other</option>
                          </select>
                          <i class="fas fa-briefcase absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                          <i class="fas fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- ==== COMPANY DETAILS ==== -->
                <div class="bg-slate-50/30 p-4 rounded-xl border border-slate-200">
                  <h3 class="font-bold text-slate-900 mb-3 text-sm flex items-center gap-2">
                    <i class="fas fa-chart-line text-slate-600"></i>Company Details
                  </h3>

                  <div class="space-y-3">
                    <div>
                      <label class="block text-xs font-medium text-slate-700 mb-1">
                        Company Size <span class="text-red-500">*</span>
                      </label>
                      <div class="relative">
                        <select name="company_size" required
                                class="w-full px-3 py-2 pl-10 rounded-lg border border-slate-300 bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-200 text-sm appearance-none">
                          <option value="">Select company size</option>
                          <option value="1-10">1–10 employees</option>
                          <option value="11-50">11–50 employees</option>
                          <option value="51-200">51–200 employees</option>
                          <option value="201-500">201–500 employees</option>
                          <option value="500+">500+ employees</option>
                        </select>
                        <i class="fas fa-users absolute left-3 top-1/2 transform -translate-y-1/2 text-slate-400 text-sm"></i>
                        <i class="fas fa-chevron-down absolute right-3 top-1/2 transform -translate-y-1/2 text-slate-400 text-xs"></i>
                      </div>
                    </div>

                    <div>
                      <label class="block text-xs font-medium text-slate-700 mb-1">
                        Additional Notes (Optional)
                      </label>
                      <div class="relative">
                        <textarea name="notes" rows="2"
                                class="w-full px-3 py-2 pl-10 rounded-lg border border-slate-300 bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none transition-all duration-200 text-sm resize-none"
                                placeholder="Any special requirements or questions…"></textarea>
                        <i class="fas fa-sticky-note absolute left-3 top-3 text-slate-400 text-sm"></i>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- ==== TERMS & SUBMIT ==== -->
                <div class="space-y-4">
                  <div class="flex items-start gap-2">
                    <input type="checkbox" id="terms" required class="mt-0.5 w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                    <label for="terms" class="text-xs text-slate-600">
                      I confirm that I have the authority to request access on behalf of my company and agree to the 
                      <a href="#" class="text-blue-600 hover:text-blue-800 font-medium">Terms</a> and 
                      <a href="#" class="text-blue-600 hover:text-blue-800 font-medium">Privacy Policy</a>.
                    </label>
                  </div>

                  <button type="submit" id="submitBtn"
                          disabled
                          class="w-full group relative overflow-hidden px-6 py-3 
                                bg-gradient-to-r from-blue-600 to-indigo-600 
                                text-white font-semibold rounded-lg shadow 
                                transition-all duration-300 opacity-50 cursor-not-allowed text-sm">
                    <span class="absolute inset-0 bg-gradient-to-r from-transparent via-white/20 to-transparent animate-shimmer"></span>
                    <span class="relative flex items-center justify-center gap-2">
                      Submit Access Request <i class="fas fa-arrow-right text-xs"></i>
                    </span>
                  </button>

                  <p class="text-center text-xs text-slate-500">
                    Already have an account? 
                    <a href="login.php" class="text-blue-600 hover:text-blue-800 font-medium flex items-center gap-1 justify-center group">
                      <i class="fas fa-sign-in-alt text-xs"></i>Login here
                      <i class="fas fa-arrow-right text-xs group-hover:translate-x-0.5 transition-transform"></i>
                    </a>
                  </p>
                </div>
              </form>
            </div>

            <!-- Mobile footer -->
            <div class="mt-6 text-center lg:hidden">
              <div class="inline-flex items-center gap-4 text-xs text-slate-500">
                <span class="flex items-center gap-1"><i class="fas fa-shield-alt text-blue-500"></i>SSL Encrypted</span>
                <span class="flex items-center gap-1"><i class="fas fa-lock text-blue-500"></i>PDPA Compliant</span>
                <span class="flex items-center gap-1"><i class="fas fa-bolt text-blue-500"></i>Fast Processing</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </main>

  <script>
    document.addEventListener('DOMContentLoaded', function () {
      const termsCheckbox = document.getElementById('terms');
      const submitBtn = document.getElementById('submitBtn');
      const companyEmail = document.getElementById('companyEmail');
      const companyEmailHelp = document.getElementById('companyEmailHelp');
      const blockedPublicDomains = new Set([
        'gmail.com',
        'googlemail.com',
        'yahoo.com',
        'ymail.com',
        'rocketmail.com',
        'outlook.com',
        'hotmail.com',
        'live.com',
        'msn.com',
        'icloud.com',
        'me.com',
        'mac.com',
        'aol.com',
        'proton.me',
        'protonmail.com',
        'zoho.com',
        'mail.com',
        'gmx.com',
        'gmx.net',
        'yandex.com',
        'tutanota.com',
        'tuta.com',
        'fastmail.com',
        'hey.com',
        'mailinator.com',
        'tempmail.com',
        '10minutemail.com',
        'guerrillamail.com',
        'trashmail.com',
      ]);

      // Ensure disabled on load
      submitBtn.disabled = true;

      termsCheckbox.addEventListener('change', function () {
        if (this.checked) {
          submitBtn.disabled = false;
          submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
          submitBtn.classList.add('hover:-translate-y-0.5', 'hover:shadow-md', 'active:scale-95');
        } else {
          submitBtn.disabled = true;
          submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
          submitBtn.classList.remove('hover:-translate-y-0.5', 'hover:shadow-md', 'active:scale-95');
        }
      });

      companyEmail.addEventListener('input', function () {
        const domain = this.value.trim().toLowerCase().split('@').pop();
        const isBlocked = this.value.includes('@') && blockedPublicDomains.has(domain);

        if (isBlocked) {
          this.setCustomValidity('Please use an official company email address.');
          companyEmailHelp.textContent = 'Public email providers are not accepted. Please use an official company domain.';
          companyEmailHelp.classList.remove('text-slate-500');
          companyEmailHelp.classList.add('text-red-600');
        } else {
          this.setCustomValidity('');
          companyEmailHelp.textContent = 'Use an official company email. Public providers like Gmail, Yahoo, and Outlook are not accepted.';
          companyEmailHelp.classList.add('text-slate-500');
          companyEmailHelp.classList.remove('text-red-600');
        }
      });

      // Form input enhancements
      const inputs = document.querySelectorAll('input, select, textarea');
      inputs.forEach(input => {
        input.addEventListener('focus', function() {
          this.parentElement.classList.add('ring-1', 'ring-blue-300');
        });
        
        input.addEventListener('blur', function() {
          this.parentElement.classList.remove('ring-1', 'ring-blue-300');
        });
      });
    });
  </script>

</body>
</html>
