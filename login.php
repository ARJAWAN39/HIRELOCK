<?php
session_start();
require 'db_connect.php';

$error = null;
$login_success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    $stmt = $conn->prepare(
  "SELECT id, email, password, role, name, company_id 
   FROM users 
   WHERE email = ? 
   LIMIT 1"
);

    $stmt->bind_param("s", $email);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        if (password_verify($password, $user['password'])) {

            // Store session data
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['email']   = $user['email'];
            $_SESSION['role']    = $user['role'];
            $_SESSION['name']    = $user['name'];
            $_SESSION['company_id'] = $user['company_id'];
            $_SESSION['login_success'] = true; // Flag for showing success message
            $_SESSION['login_time'] = date('Y-m-d H:i:s');
            $_SESSION['hr_login_success'] = true;

            // Role-based redirect
            switch ($user['role']) {
                case 'admin':
                    header("Location: admin/admin_dashboard.php");
                    exit;

                case 'hr':
                    header("Location: hr/hr_dashboard.php");
                    exit;

                default:
                    header("Location: index.php");
                    exit;
            }

        } else {
            $error = "Invalid email or password.";
        }
    } else {
        $error = "Invalid email or password.";
    }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Login | HIRELOCK — Smart Recruitment Automation</title>
  
  <!-- Tailwind CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="assets/css/register.css">
  <link rel="stylesheet" href="assets/css/landing.css">
  
  <!-- Font Awesome -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  
  <!-- Animate.css -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
  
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
  <main class="min-h-screen flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-6xl">
      
      <!-- Two Column Layout -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center" style="margin-top: 4rem;">
        
        <!-- Left Column: Brand & Info -->
        <div class="space-y-8 animate-slide-up">
          <div>
            <a href="#" class="header-logo">
              <div class="logo-icon animate-pulse-glow">
                <div class="logo-icon-inner">
                  <!-- Custom HIRELOCK Logo -->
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
            
            <h1 class="text-5xl font-bold text-slate-900 mb-6" style="margin-top:1rem;">
              Welcome to <span class="gradient-text">HIRELOCK</span>
            </h1>
     
            <p class="text-xl text-slate-600 mb-8 leading-relaxed">
              Sign in to manage your recruitment workflows, review candidates, and access your company dashboard securely.
            </p>

          </div>
          
          <!-- Login Benefits -->
          <div class="glass-card p-8 rounded-2xl border border-slate-200">
            <h3 class="text-xl font-bold text-slate-900 mb-6 flex items-center gap-3">
              <i class="fas fa-right-to-bracket text-blue-600"></i>
              Why sign in to HIRELOCK
            </h3>

            <div class="space-y-6">

              <!-- Dashboard Access -->
              <div class="flex items-start gap-4">
                <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0">
                  <i class="fas fa-chart-line text-blue-600"></i>
                </div>
                <div>
                  <h4 class="font-bold text-slate-900 mb-1">Centralized HR Dashboard</h4>
                  <p class="text-sm text-slate-600">
                    View applicants, shortlists, and recruitment insights in one secure place.
                  </p>
                </div>
              </div>

              <!-- Secure Access -->
              <div class="flex items-start gap-4">
                <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0">
                  <i class="fas fa-shield-alt text-blue-600"></i>
                </div>
                <div>
                  <h4 class="font-bold text-slate-900 mb-1">Secure & Role-Based Access</h4>
                  <p class="text-sm text-slate-600">
                    Only authorized users can access company data and recruitment tools.
                  </p>
                </div>
              </div>

              <!-- Faster Hiring -->
              <div class="flex items-start gap-4">
                <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0">
                  <i class="fas fa-bolt text-blue-600"></i>
                </div>
                <div>
                  <h4 class="font-bold text-slate-900 mb-1">Faster Hiring Decisions</h4>
                  <p class="text-sm text-slate-600">
                    Manage candidates efficiently with smart filtering and automation tools.
                  </p>
                </div>
              </div>

            </div>

            <!-- Footer Info -->
            <div class="mt-8 pt-6 border-t border-slate-200">
              <div class="flex items-center justify-between text-sm">
                <span class="text-slate-600">Session security:</span>
                <span class="font-bold text-blue-600 flex items-center gap-2">
                  <i class="fas fa-lock"></i>
                  Encrypted Login
                </span>
              </div>
            </div>
          </div>

        </div>
        
        <!-- Right Column: Form -->
        <div class="animate-fade-in-up">
          <div class="glass-card p-10 rounded-3xl border border-slate-200 shadow-2xl relative overflow-hidden">
            <!-- Shimmer effect -->
            <div class="absolute top-0 left-0 w-full h-1 bg-gradient-to-r from-blue-500 via-indigo-500 to-blue-500 animate-gradient"></div>
            
            <div class="mb-8 text-center">
              <div class="w-20 h-20 mx-auto mb-6 rounded-2xl bg-gradient-to-br from-blue-100 to-indigo-100 flex items-center justify-center">
                <i class="fas fa-lock text-blue-600 text-3xl"></i>
              </div>
              <h2 class="text-3xl font-bold text-slate-900 mb-3">Sign in to your account</h2>
              <p class="text-slate-600">Access your recruitment dashboard securely</p>
            </div>
            
              <?php if ($error): ?>
                <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start gap-3">
                  <i class="fas fa-exclamation-circle text-red-500 text-xl mt-0.5"></i>
                  <div>
                    <h4 class="font-bold text-red-700 mb-1">Login Failed</h4>
                    <p class="text-red-600 text-sm"><?= htmlspecialchars($error) ?></p>
                  </div>
                </div>
              <?php endif; ?>
            
            <form method="POST" class="space-y-6">

              <!-- Login Credentials Box -->
              <div class="bg-blue-50/50 p-5 rounded-xl border border-blue-100">
                <h3 class="font-bold text-slate-900 mb-4 flex items-center gap-2">
                  <i class="fas fa-user-shield text-blue-600"></i>
                  Account Credentials
                </h3>

                <div class="space-y-4">

                  <!-- Email -->
                  <div>
                    <label class="block text-sm font-medium text-slate-700 mb-2">
                      Email Address
                    </label>
                    <div class="relative">
                      <input type="email" name="email" required
                        class="w-full px-4 py-3 pl-12 rounded-xl border-2 border-slate-200 bg-white focus:border-blue-500 outline-none transition-all duration-300"
                        placeholder="you@company.com">
                      <i class="fas fa-envelope absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    </div>
                  </div>

                <!-- Password -->
                <div>
                  <label class="block text-sm font-medium text-slate-700 mb-2">
                    Password
                  </label>

                  <div class="relative">
                    <input
                      type="password"
                      name="password"
                      id="password"
                      required
                      class="w-full px-4 py-3 pl-12 pr-12 rounded-xl border-2 border-slate-200 bg-white focus:border-blue-500 outline-none transition-all duration-300"
                      placeholder="••••••••"
                    >

                    <!-- Left icon -->
                    <i class="fas fa-lock absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>

                    <!-- Toggle button -->
                    <button
                      type="button"
                      id="togglePassword"
                      class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 transition"
                    >
                      <i class="fas fa-eye"></i>
                    </button>
                  </div>
                </div>
                </div>
              </div>
              <button type="submit"
                class="w-full group relative overflow-hidden px-8 py-4 
                      bg-gradient-to-r from-blue-600 to-indigo-600 
                      text-white font-bold rounded-xl shadow-lg 
                      hover:-translate-y-0.5 hover:shadow-xl transition-all duration-300">

                <span class="relative flex items-center justify-center gap-3">
                  Login to Dashboard
                  <i class="fas fa-arrow-right"></i>
                </span>
              </button>
              <p class="text-center text-sm text-slate-500">
                Don’t have an account?
                <a href="request_access.php"
                  class="text-blue-600 hover:text-blue-800 font-medium">
                  Request company access
                </a>
              </p>


          </div>
          
          <div class="mt-8 text-center">
            <div class="inline-flex items-center gap-6 text-sm text-slate-500">
              <span class="flex items-center gap-2">
                <i class="fas fa-shield-alt text-blue-500"></i>
                SSL Encrypted
              </span>
              <span class="flex items-center gap-2">
                <i class="fas fa-lock text-blue-500"></i>
                PDPA Compliant
              </span>
              <span class="flex items-center gap-2">
                <i class="fas fa-bolt text-blue-500"></i>
                Fast Processing
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </main>

  <script>
    // Form enhancement
    document.addEventListener('DOMContentLoaded', function() {
      // Add focus styles to form inputs
      // const inputs = document.querySelectorAll('input, select, textarea');
      // inputs.forEach(input => {
      //   input.addEventListener('focus', function() {
      //     this.parentElement.classList.add('ring-2', 'ring-blue-200');
      //   });
        
      //   input.addEventListener('blur', function() {
      //     this.parentElement.classList.remove('ring-2', 'ring-blue-200');
      //   });
      // });
      
      // File input styling
      const fileInput = document.querySelector('input[type="file"]');
      if (fileInput) {
        fileInput.addEventListener('change', function(e) {
          const fileName = e.target.files[0]?.name || 'No file chosen';
          const label = this.nextElementSibling;
          if (label && label.classList.contains('custom-file-label')) {
            label.textContent = fileName;
          }
        });
      }
    });
  </script>

  <script>
  const passwordInput = document.getElementById('password');
  const toggleBtn = document.getElementById('togglePassword');
  const icon = toggleBtn.querySelector('i');

  toggleBtn.addEventListener('click', () => {
    const isPassword = passwordInput.type === 'password';

    passwordInput.type = isPassword ? 'text' : 'password';

    icon.classList.toggle('fa-eye');
    icon.classList.toggle('fa-eye-slash');
  });
</script>


</body>
</html>