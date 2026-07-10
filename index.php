<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>HIRELOCK — Smart Recruitment Automation</title>
  
  <!-- Tailwind CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="assets/css/landing.css">
  
  <!-- Font Awesome -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  
  <!-- Lottie -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/lottie-web/5.9.6/lottie.min.js" defer></script>
  
  <script>
    tailwind.config = {
      theme: {
        extend: {
          animation: {
            'fade-in': 'fadeIn 0.8s ease-out',
            'slide-up': 'slideUp 0.8s ease-out',
            'slide-left': 'slideInLeft 0.8s ease-out',
            'slide-right': 'slideInRight 0.8s ease-out',
            'float': 'float 6s ease-in-out infinite',
            'pulse-glow': 'pulseGlow 3s ease-in-out infinite',
            'gradient-shift': 'gradient-shift 8s ease infinite',
            'shimmer': 'shimmer 2s infinite',
            'draw-line': 'drawLine 1.5s ease-out forwards',
            'scale-in': 'scaleIn 0.5s ease-out forwards',
            'grow-bar': 'growBar 1s ease-out forwards',
            'rotate': 'rotate 4s linear infinite',
          },
          keyframes: {
            fadeIn: {
              '0%': { opacity: '0' },
              '100%': { opacity: '1' },
            },
            slideUp: {
              '0%': { opacity: '0', transform: 'translateY(40px)' },
              '100%': { opacity: '1', transform: 'translateY(0)' },
            },
            slideInLeft: {
              '0%': { opacity: '0', transform: 'translateX(-40px)' },
              '100%': { opacity: '1', transform: 'translateX(0)' },
            },
            slideInRight: {
              '0%': { opacity: '0', transform: 'translateX(40px)' },
              '100%': { opacity: '1', transform: 'translateX(0)' },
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
            },
            drawLine: {
              'to': { strokeDashoffset: '0' },
            },
            scaleIn: {
              'from': { transform: 'scale(0)' },
              'to': { transform: 'scale(1)' },
            },
            growBar: {
              'from': { transform: 'scaleY(0)' },
              'to': { transform: 'scaleY(1)' },
            },
            rotate: {
              'from': { transform: 'rotate(0deg)' },
              'to': { transform: 'rotate(360deg)' },
            }
          }
        }
      }
    }
  </script>
  
  <style>
    /* Additional inline styles for specific elements */
    /* .section-divider {
      height: 1px;
      background: linear-gradient(to right, transparent, rgba(59, 130, 246, 0.3), transparent);
    } */
    
    .floating-shape {
      position: absolute;
      border-radius: 50%;
      filter: blur(40px);
      opacity: 0.15;
      z-index: 0;
    }
  </style>
</head>
<body class="antialiased bg-slate-50 text-slate-900 overflow-x-hidden">
  
  <!-- Animated Background Elements -->
  <div class="floating-shape w-96 h-96 bg-blue-400 top-20 left-10 animate-float"></div>
  <div class="floating-shape w-80 h-80 bg-indigo-400 bottom-40 right-10 animate-float" style="animation-delay: 2s;"></div>
  <div class="floating-shape w-64 h-64 bg-blue-300 top-1/2 left-1/3 animate-float" style="animation-delay: 4s;"></div>

  <!-- HEADER -->
  <header class="fixed w-full z-50 bg-white/95 backdrop-blur-md border-b border-slate-200/60">
    <div class="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between">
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

      <nav class="hidden md:flex gap-8 text-sm font-medium">
        <a href="#problems" class="relative text-slate-700 hover:text-blue-600 transition-colors duration-300 after:absolute after:bottom-0 after:left-0 after:h-0.5 after:w-0 after:bg-blue-600 hover:after:w-full after:transition-all after:duration-300">Why It Matters</a>
        <a href="#workflow" class="relative text-slate-700 hover:text-blue-600 transition-colors duration-300 after:absolute after:bottom-0 after:left-0 after:h-0.5 after:w-0 after:bg-blue-600 hover:after:w-full after:transition-all after:duration-300">How It Works</a>
        <a href="#highlights" class="relative text-slate-700 hover:text-blue-600 transition-colors duration-300 after:absolute after:bottom-0 after:left-0 after:h-0.5 after:w-0 after:bg-blue-600 hover:after:w-full after:transition-all after:duration-300">Features</a>
        <a href="#insights" class="relative text-slate-700 hover:text-blue-600 transition-colors duration-300 after:absolute after:bottom-0 after:left-0 after:h-0.5 after:w-0 after:bg-blue-600 hover:after:w-full after:transition-all after:duration-300">Insights</a>
      </nav>

      <div class="flex items-center gap-3">
        <a href="job/track.php" class="text-sm font-bold text-blue-600 hover:text-blue-800 transition-colors mr-2 flex items-center gap-1"><i class="fas fa-search text-xs"></i> Track Application</a>
        <a href="login.php" class="text-sm px-4 py-2 rounded-lg border border-slate-300 hover:border-blue-500 hover:bg-blue-50 transition-all duration-300">Login</a>
        <a href="request_access.php" class="text-sm px-4 py-2 rounded-lg bg-gradient-to-r from-blue-600 to-indigo-600 text-white font-medium shadow-lg hover:shadow-xl hover:-translate-y-0.5 transition-all duration-300 animate-pulse-glow">Get Started</a>
      </div>
    </div>
  </header>

  <main class="pt-20">

    <!-- HERO SECTION - Enhanced -->
    <section class="relative overflow-hidden hero-gradient">
      <div class="max-w-7xl mx-auto px-6 py-20 md:py-32 grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
        <!-- TEXT -->
        <div class="space-y-8 animate-slide-up z-10">
          <div class="inline-flex items-center gap-2 px-4 py-2 bg-blue-100 text-blue-700 rounded-full text-sm font-medium mb-4 animate-fade-in">
            <i class="fas fa-bolt text-blue-600"></i>
            <span>AI-Powered Recruitment Platform</span>
          </div>
          
          <h1 class="hero-title animate-slide-up" style="animation-delay: 0.2s">
            <span class="block">Recruit Smarter.</span>
            <span class="block">Hire Faster.</span>
            <span class="text-slate-800 text-4xl md:text-5xl mt-4">Designed for Modern HR Teams.</span>
          </h1>

          <p class="text-slate-700 text-xl max-w-xl leading-relaxed animate-slide-up" style="animation-delay: 0.4s">
            HIRELOCK streamlines your hiring process with intelligent automation — from posting jobs to shortlisting candidates — so HR teams can focus on what truly matters: people.
          </p>

          <div class="flex flex-wrap gap-4 mt-8 animate-slide-up" style="animation-delay: 0.6s">
            <!-- Login Button - For existing users -->
            <a href="login.php" class="group inline-flex items-center gap-3 px-8 py-4 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl shadow-lg hover:shadow-2xl font-medium transition-all duration-300 hover:-translate-y-1">
              <i class="fas fa-sign-in-alt"></i>
              <span>Login to Dashboard</span>
              <i class="fas fa-arrow-right group-hover:translate-x-1 transition-transform"></i>
            </a>
            
            <!-- Request Access Button - For new users -->
            <a href="request_access.php" class="group inline-flex items-center gap-2 px-8 py-4 bg-white border-2 border-blue-500 text-blue-600 rounded-xl hover:bg-blue-50 font-medium transition-all duration-300 hover:-translate-y-1">
              <i class="fas fa-user-plus"></i>
              <span>Request Access</span>
              <i class="fas fa-arrow-right group-hover:translate-x-1 transition-transform"></i>
            </a>
          </div>

          <div class="pt-6 border-t border-slate-200 mt-8 animate-fade-in" style="animation-delay: 0.8s">
            <p class="text-sm text-slate-600 mb-4">Trusted by HR teams at leading companies</p>
            <div class="flex flex-wrap gap-6 items-center">
              <div class="flex items-center gap-2">
                <i class="fas fa-shield-alt text-blue-500"></i>
                <span class="text-sm font-medium text-slate-800">Verified Company Onboarding</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fas fa-lock text-blue-500"></i>
                <span class="text-sm font-medium text-slate-800">Argon2id Secure Logins</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fas fa-brain text-blue-500"></i>
                <span class="text-sm font-medium text-slate-800">AI Resume Intelligence</span>
              </div>
            </div>
          </div>
        </div>

    <!-- Lottie container - Using your local animation -->
    <div class="relative flex items-center justify-center lottie-container">
      <div class="gradient-border p-2 rounded-2xl bg-white shadow-2xl animate-slide-right">
        <!-- Using your local ai-scan.json file -->
        <div id="lottie-hero" class="w-full h-[500px]" aria-hidden="true"></div>
      </div>
      <!-- Floating elements around Lottie -->
      <div class="absolute -top-4 -right-4 w-20 h-20 bg-blue-100 rounded-full animate-float"></div>
      <div class="absolute -bottom-4 -left-4 w-16 h-16 bg-indigo-100 rounded-full animate-float" style="animation-delay: 1s;"></div>
    </div>
    </section>

    <!-- PROBLEMS SECTION - Enhanced -->
    <section id="problems" class="bg-white py-24 relative">
      <div class="section-divider"></div>
      <div class="max-w-7xl mx-auto px-6">
        <div class="text-center max-w-3xl mx-auto mb-16">
          <h2 class="text-4xl md:text-5xl font-bold text-slate-900 mb-6 animate-slide-up">
            Built for <span class="gradient-text">Modern HR Challenges</span>
          </h2>
          <p class="text-xl text-slate-600 animate-slide-up" style="animation-delay: 0.2s">Hiring today is fragmented: multiple tools, manual reviews, and lost context. HIRELOCK brings clarity — not noise.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
          <!-- Problem Card 1 -->
          <div class="feature-card glass-card p-8 rounded-2xl border border-slate-200 animate-slide-up" style="animation-delay: 0.3s">
            <div class="w-16 h-16 rounded-xl bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center mb-6 animate-float">
              <i class="fas fa-tasks text-white text-2xl"></i>
            </div>
            <h3 class="text-2xl font-bold text-slate-900 mb-4">Repetitive admin tasks slow hiring down</h3>
            <p class="text-slate-600 leading-relaxed">HIRELOCK automates postings, follow-ups, and candidate sorting — reducing manual work without compromising accuracy.</p>
            <!-- Custom Lottie for Task Management -->
            <div class="mt-6 h-40" id="lottie-task"></div>
          </div>

          <!-- Problem Card 2 -->
          <div class="feature-card glass-card p-8 rounded-2xl border border-slate-200 animate-slide-up" style="animation-delay: 0.4s">
            <div class="w-16 h-16 rounded-xl bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center mb-6 animate-float" style="animation-delay: 1s">
              <i class="fas fa-file-alt text-white text-2xl"></i>
            </div>
            <h3 class="text-2xl font-bold text-slate-900 mb-4">Resumes pile up faster than HR can review</h3>
            <p class="text-slate-600 leading-relaxed">Our AI engine analyzes resumes, highlights relevant experience, and ranks candidates so HR knows who to review first.</p>
            <!-- Custom Lottie for Time/Resume Management -->
            <div class="mt-6 h-40" id="lottie-resume"></div>
          </div>

          <!-- Problem Card 3 -->
          <div class="feature-card glass-card p-8 rounded-2xl border border-slate-200 animate-slide-up" style="animation-delay: 0.5s">
            <div class="w-16 h-16 rounded-xl bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center mb-6 animate-float" style="animation-delay: 2s">
              <i class="fas fa-chart-line text-white text-2xl"></i>
            </div>
            <h3 class="text-2xl font-bold text-slate-900 mb-4">Tracking applicants across emails and spreadsheets gets messy</h3>
            <p class="text-slate-600 leading-relaxed">A centralized dashboard keeps every application organized, searchable, and actionable from one single source of truth.</p>
            <!-- Custom Lottie for Email/Dashboard -->
            <div class="mt-6 h-40" id="lottie-dashboard"></div>
          </div>
        </div>
      </div>
    </section>

    <!-- WORKFLOW SECTION - Enhanced -->
    <section id="workflow" class="bg-gradient-to-b from-white to-blue-50 py-24 relative">
      <div class="section-divider"></div>
      <div class="max-w-7xl mx-auto px-6">
        <div class="text-center max-w-3xl mx-auto mb-16">
          <h2 class="text-4xl md:text-5xl font-bold text-slate-900 mb-6 animate-slide-up">
            How <span class="gradient-text">HIRELOCK Works</span>
          </h2>
          <p class="text-xl text-slate-600 animate-slide-up" style="animation-delay: 0.2s">A simple flow designed to reduce friction and improve hiring outcomes. Each step is optimized for efficiency.</p>
        </div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-16 items-center">
  <div class="animate-slide-left">
    <ol class="space-y-8">
      <!-- Keep your existing list items -->
      <li class="flex items-start gap-6 group">
        <div class="flex-shrink-0 w-16 h-16 rounded-full bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center group-hover:scale-110 transition-transform duration-300">
          <span class="text-blue-700 font-bold text-2xl">1</span>
        </div>
        <div>
          <h3 class="text-2xl font-bold text-slate-900 mb-3">Company Onboards Securely</h3>
          <p class="text-slate-600">HR creates an account, company gets verified with secure protocols, and access is granted with role-based permissions.</p>
        </div>
      </li>
      <li class="flex items-start gap-6 group">
        <div class="flex-shrink-0 w-16 h-16 rounded-full bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center group-hover:scale-110 transition-transform duration-300">
          <span class="text-blue-700 font-bold text-2xl">2</span>
        </div>
        <div>
          <h3 class="text-2xl font-bold text-slate-900 mb-3">HR Posts a Job Once</h3>
          <p class="text-slate-600">Single job form with reusable templates, instant publishing to multiple platforms, and automated distribution.</p>
        </div>
      </li>
      <li class="flex items-start gap-6 group">
        <div class="flex-shrink-0 w-16 h-16 rounded-full bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center group-hover:scale-110 transition-transform duration-300">
          <span class="text-blue-700 font-bold text-2xl">3</span>
        </div>
        <div>
          <h3 class="text-2xl font-bold text-slate-900 mb-3">Candidates Apply & AI Analyzes</h3>
          <p class="text-slate-600">Resumes enter the system, AI extracts skills and experience, and matching scores are generated automatically.</p>
        </div>
      </li>
      <li class="flex items-start gap-6 group">
        <div class="flex-shrink-0 w-16 h-16 rounded-full bg-gradient-to-br from-blue-100 to-blue-200 flex items-center justify-center group-hover:scale-110 transition-transform duration-300">
          <span class="text-blue-700 font-bold text-2xl">4</span>
        </div>
        <div>
          <h3 class="text-2xl font-bold text-slate-900 mb-3">HR Manages Candidates</h3>
          <p class="text-slate-600">Applicants are sorted by match score, status updates are tracked, and shortlists are generated for final review.</p>
        </div>
      </li>
    </ol>
  </div>

    <div class="bg-white p-10 rounded-2xl shadow-2xl">
      <div class="text-center mb-10">
        <h3 class="text-2xl font-bold text-slate-900">HR Hiring Journey</h3>
        <p class="text-slate-600">From discovery to hiring — fully automated</p>
      </div>

      <div class="flex items-center justify-between max-w-5xl mx-auto">

        <!-- STEP 1 -->
        <div class="journey-step" style="animation-delay:0s">
          <div class="journey-icon">
            <i class="fas fa-search"></i>
          </div>
          <span>Discover</span>
        </div>

        <div class="journey-arrow">➜</div>

        <!-- STEP 2 -->
        <div class="journey-step" style="animation-delay:0.2s">
          <div class="journey-icon">
            <i class="fas fa-user-plus"></i>
          </div>
          <span>Apply</span>
        </div>

        <div class="journey-arrow">➜</div>

        <!-- STEP 3 -->
        <div class="journey-step" style="animation-delay:0.4s">
          <div class="journey-icon">
            <i class="fas fa-brain"></i>
          </div>
          <span>Analyze</span>
        </div>

        <div class="journey-arrow">➜</div>

        <!-- STEP 4 -->
        <div class="journey-step" style="animation-delay:0.6s">
          <div class="journey-icon">
            <i class="fas fa-list-check"></i>
          </div>
          <span>Shortlist</span>
        </div>

        <div class="journey-arrow">➜</div>

        <!-- STEP 5 -->
        <div class="journey-step" style="animation-delay:0.8s">
          <div class="journey-icon">
            <i class="fas fa-handshake"></i>
          </div>
          <span>Hire</span>
        </div>

      </div>
    </div>

      </div>
    </section>

    <!-- HIGHLIGHTS SECTION -->
    <section id="highlights" class="bg-white py-24 relative">
      <div class="section-divider"></div>
      <div class="max-w-7xl mx-auto px-6">
        <div class="text-center max-w-3xl mx-auto mb-16">
          <h2 class="text-4xl md:text-5xl font-bold text-slate-900 mb-6 animate-slide-up">
            Why HR Teams <span class="gradient-text">Love HIRELOCK</span>
          </h2>
          <p class="text-xl text-slate-600 animate-slide-up" style="animation-delay: 0.2s">Four powerful features that transform how you hire</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
          <!-- Highlight 1 -->
          <div class="feature-card bg-white p-8 rounded-2xl border border-slate-200 shadow-sm animate-slide-up" style="animation-delay: 0.3s">
            <div class="w-14 h-14 rounded-xl bg-gradient-to-br from-blue-50 to-blue-100 flex items-center justify-center mb-6 animate-float">
              <i class="fas fa-brain text-blue-600 text-2xl"></i>
            </div>
            <h3 class="text-xl font-bold text-slate-900 mb-4">Smart Resume Intelligence</h3>
            <p class="text-slate-600">Reads, extracts, and evaluates resumes with NLP-driven matching algorithms for accurate candidate ranking.</p>
            <div class="mt-6" id="lottie-ai"></div>
          </div>

          <!-- Highlight 2 -->
          <div class="feature-card bg-white p-8 rounded-2xl border border-slate-200 shadow-sm animate-slide-up" style="animation-delay: 0.4s">
            <div class="w-14 h-14 rounded-xl bg-gradient-to-br from-blue-50 to-blue-100 flex items-center justify-center mb-6 animate-float" style="animation-delay: 1s">
              <i class="fas fa-mouse-pointer text-blue-600 text-2xl"></i>
            </div>
            <h3 class="text-xl font-bold text-slate-900 mb-4">One-Click Job Management</h3>
            <p class="text-slate-600">Post once, reuse everywhere. Create templates and publish jobs across platforms with a single click.</p>
            <div class="mt-6" id="lottie-click"></div>
          </div>

          <!-- Highlight 3 -->
          <div class="feature-card bg-white p-8 rounded-2xl border border-slate-200 shadow-sm animate-slide-up" style="animation-delay: 0.5s">
            <div class="w-14 h-14 rounded-xl bg-gradient-to-br from-blue-50 to-blue-100 flex items-center justify-center mb-6 animate-float" style="animation-delay: 2s">
              <i class="fas fa-chart-line text-blue-600 text-2xl"></i>
            </div>
            <h3 class="text-xl font-bold text-slate-900 mb-4">Organized Candidate Tracking</h3>
            <p class="text-slate-600">A centralized pipeline that keeps everything structured and searchable, eliminating spreadsheet chaos.</p>
            <div class="mt-6" id="lottie-tracking"></div>
          </div>

          <!-- Highlight 4 -->
          <div class="feature-card bg-white p-8 rounded-2xl border border-slate-200 shadow-sm animate-slide-up" style="animation-delay: 0.6s">
            <div class="w-14 h-14 rounded-xl bg-gradient-to-br from-blue-50 to-blue-100 flex items-center justify-center mb-6 animate-float" style="animation-delay: 3s">
              <i class="fas fa-chart-pie text-blue-600 text-2xl"></i>
            </div>
            <h3 class="text-xl font-bold text-slate-900 mb-4">Insights That Guide Decisions</h3>
            <p class="text-slate-600">Dynamic dashboards show patterns, trends, and performance metrics to inform strategic hiring decisions.</p>
            <div class="mt-6" id="lottie-insights"></div>
          </div>
        </div>
      </div>
    </section>

    <!-- INSIGHTS DASHBOARD PREVIEW -->
    <section id="insights" class="bg-gradient-to-b from-blue-50 to-white py-24 relative">
      <div class="section-divider"></div>
      <div class="max-w-7xl mx-auto px-6">
        <div class="text-center max-w-3xl mx-auto mb-16">
          <h2 class="text-4xl md:text-5xl font-bold text-slate-900 mb-6 animate-slide-up">
            Insights That <span class="gradient-text">Actually Help</span>
          </h2>
          <p class="text-xl text-slate-600 animate-slide-up" style="animation-delay: 0.2s">Visualize hiring trends, measure channel performance, and export reports for stakeholders.</p>
        </div>

<!-- Dashboard Preview -->
<div class="dashboard-preview p-8 border border-slate-200 shadow-2xl animate-slide-up relative">

  <!-- TWO-SIDED GRID -->
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 mb-8">

    <!-- ================= LEFT SIDE : MAIN ANALYTICS ================= -->
    <div class="lg:col-span-8 space-y-6">

      <!-- Total Applicants -->
      <div class="insight-block">
        <div class="text-sm text-slate-500">Total Applicants</div>
        <div class="text-4xl font-bold text-slate-900 insight-number">1,248</div>
        <div class="text-sm text-green-600 flex items-center gap-1">
          <i class="fas fa-arrow-up"></i>
          <span>12% from last month</span>
        </div>
      </div>

      <!-- Chart -->
      <div class="chart-container insight-block">
        <div class="relative h-44 flex gap-2 items-end">

          <div class="flex-1 flex flex-col items-center">
            <div class="relative w-full h-32 flex items-end">
              <div class="chart-bar w-full h-[75%]"></div>
            </div>
            <div class="text-xs text-slate-500 mt-2">Mon</div>
          </div>

          <div class="flex-1 flex flex-col items-center">
            <div class="relative w-full h-32 flex items-end">
              <div class="chart-bar w-full h-[100%]"></div>
            </div>
            <div class="text-xs text-slate-500 mt-2">Tue</div>
          </div>

          <div class="flex-1 flex flex-col items-center">
            <div class="relative w-full h-32 flex items-end">
              <div class="chart-bar w-full h-[66%]"></div>
            </div>
            <div class="text-xs text-slate-500 mt-2">Wed</div>
          </div>

          <div class="flex-1 flex flex-col items-center">
            <div class="relative w-full h-32 flex items-end">
              <div class="chart-bar w-full h-[80%]"></div>
            </div>
            <div class="text-xs text-slate-500 mt-2">Thu</div>
          </div>

          <div class="flex-1 flex flex-col items-center">
            <div class="relative w-full h-32 flex items-end">
              <div class="chart-bar w-full h-[50%]"></div>
            </div>
            <div class="text-xs text-slate-500 mt-2">Fri</div>
          </div>

        </div>
      </div>

    </div>

    <!-- ================= RIGHT SIDE : INSIGHTS PANEL ================= -->
    <div class="lg:col-span-4 space-y-8">

      <!-- Shortlisted Candidates -->
      <div class="insight-block">
        <div class="flex items-start justify-between">
          <div>
            <div class="text-sm text-slate-500">Shortlisted Candidates</div>
            <div class="text-4xl font-bold text-slate-900">132</div>
            <div class="text-sm text-blue-600">10.6% conversion rate</div>
          </div>
          <i class="fas fa-user-check text-blue-500 text-xl"></i>
        </div>

        <div class="relative h-40 flex items-center justify-center mt-6">
          <div class="relative w-36 h-36 overflow-visible">

            <svg class="w-full h-full" viewBox="0 0 100 100">
  <defs>
    <linearGradient id="circleGradient" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#2563eb"/>
      <stop offset="100%" stop-color="#4f46e5"/>
    </linearGradient>
  </defs>

  <!-- FULL BLUE RING (BASE) -->
  <circle
    cx="50"
    cy="50"
    r="40"
    fill="none"
    stroke="url(#circleGradient)"
    stroke-width="10"
    stroke-linecap="round"
  />

  <!-- GREY MASK (HIDES 22%) -->
<circle
  cx="50"
  cy="50"
  r="40"
  fill="none"
  stroke="#e2e8f0"
  stroke-width="10"
  stroke-dasharray="251.2"
  stroke-dashoffset="196.0"
  transform="rotate(190 50 50)"
/>

</svg>


            <div class="absolute inset-0 flex items-center justify-center flex-col">
              <div class="text-3xl font-bold text-slate-900 insight-number">78%</div>
              <div class="text-sm text-slate-500">Avg. Match</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Top Matching Skills -->
      <div class="insight-block">
        <div class="flex items-center justify-between mb-4">
          <div class="text-sm text-slate-500">Top Matching Skills</div>
          <i class="fas fa-brain text-indigo-500"></i>
        </div>

        <div class="space-y-4">

          <div>
            <div class="flex justify-between text-sm mb-2">
              <span class="font-medium">JavaScript</span>
              <span class="font-bold text-blue-600">92%</span>
            </div>
            <div class="h-2 bg-slate-200 rounded-full overflow-hidden">
              <div class="h-full bg-gradient-to-r from-blue-500 to-blue-600 rounded-full animate-grow-bar"
                   style="width:92%"></div>
            </div>
          </div>

          <div>
            <div class="flex justify-between text-sm mb-2">
              <span class="font-medium">Project Management</span>
              <span class="font-bold text-blue-600">87%</span>
            </div>
            <div class="h-2 bg-slate-200 rounded-full overflow-hidden">
              <div class="h-full bg-gradient-to-r from-blue-500 to-blue-600 rounded-full animate-grow-bar"
                   style="width:87%"></div>
            </div>
          </div>

          <div>
            <div class="flex justify-between text-sm mb-2">
              <span class="font-medium">UI/UX Design</span>
              <span class="font-bold text-blue-600">81%</span>
            </div>
            <div class="h-2 bg-slate-200 rounded-full overflow-hidden">
              <div class="h-full bg-gradient-to-r from-blue-500 to-blue-600 rounded-full animate-grow-bar"
                   style="width:81%"></div>
            </div>
          </div>

        </div>
      </div>

    </div>
  </div>

  <!-- FOOTER NOTE -->
  <div class="text-center pt-8 border-t border-slate-200">
    <p class="text-sm text-slate-600 flex items-center justify-center gap-2">
      <i class="fas fa-sync-alt text-blue-500"></i>
      <span>Real-time dashboard updates • Export to PDF/Excel • Customizable metrics</span>
    </p>
  </div>

</div>

      </div>
    </section>

    <!-- CTA SECTION -->
    <section class="cta-gradient text-white py-20 relative overflow-hidden">
      <div class="absolute top-0 left-0 w-full h-full overflow-hidden">
        <div class="absolute -top-20 -right-20 w-80 h-80 bg-white/10 rounded-full blur-3xl"></div>
        <div class="absolute -bottom-20 -left-20 w-80 h-80 bg-white/10 rounded-full blur-3xl"></div>
      </div>
      
      <div class="max-w-4xl mx-auto px-6 text-center relative z-10">
        <h2 class="text-4xl md:text-5xl font-bold mb-8 animate-slide-up">Ready to simplify your hiring process?</h2>
        <p class="text-xl opacity-90 mb-12 max-w-2xl mx-auto animate-slide-up" style="animation-delay: 0.2s">HIRELOCK brings clarity, structure, and intelligence to modern recruitment.</p>
        
        <div class="flex flex-col sm:flex-row gap-6 justify-center animate-slide-up" style="animation-delay: 0.4s">

          <!-- LOGIN -->
          <a href="login.php" class="group px-10 py-5 bg-white text-blue-700 font-bold rounded-xl shadow-2xl hover:shadow-3xl transition-all duration-300 hover:-translate-y-1">
            <span class="flex items-center justify-center gap-3">
              Access Your Dashboard
              <i class="fas fa-arrow-right group-hover:translate-x-2 transition-transform"></i>
            </span>
          </a>

          <!-- REGISTER -->
          <a href="request_access.php" class="group px-10 py-5 border-2 border-white/30 text-white font-bold rounded-xl hover:bg-white/10 transition-all duration-300 hover:-translate-y-1">
            <span class="flex items-center justify-center gap-3">
              Create a New Account
              <i class="fas fa-user-plus group-hover:scale-110 transition-transform"></i>
            </span>
          </a>

        </div>
        
        <p class="mt-12 text-sm opacity-80 flex items-center justify-center gap-2 animate-fade-in" style="animation-delay: 0.6s">
          <i class="fas fa-check-circle"></i>
          <span>Secure authentication • Access control • Intelligent recruitment insights</span>
        </p>

      </div>
    </section>
  </main>

  <!-- FOOTER -->
  <footer class="bg-white border-t border-slate-200">
    <div class="max-w-7xl mx-auto px-6 py-12">
      <div class="flex flex-col md:flex-row items-center justify-between">
        <div class="mb-8 md:mb-0">
          <div class="flex items-center gap-3 mb-6">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-600 flex items-center justify-center shadow-lg">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" class="text-white">
                <path d="M12 1.5L3 6.75v6.75c0 5.25 3.75 9.75 9 9.75s9-4.5 9-9.75V6.75L12 1.5z" fill="currentColor"/>
              </svg>
            </div>
            <span class="font-bold text-2xl text-slate-900">HIRE<span class="text-blue-600">LOCK</span></span>
          </div>
          <p class="text-sm text-slate-600">© 2026 HIRELOCK — Designed for Modern HR Teams</p>
          <div class="flex gap-4 mt-6">
            <a href="#" class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center hover:bg-blue-100 transition-colors">
              <i class="fab fa-twitter"></i>
            </a>
            <a href="#" class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center hover:bg-blue-100 transition-colors">
              <i class="fab fa-linkedin-in"></i>
            </a>
            <a href="#" class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center hover:bg-blue-100 transition-colors">
              <i class="fab fa-facebook-f"></i>
            </a>
          </div>
        </div>
        
        <div class="flex flex-wrap gap-8 footer-links">
        <a href="#problems"
            class="relative text-sm font-medium text-slate-600 hover:text-blue-600
                    transition-colors duration-300
                    after:absolute after:bottom-0 after:left-0
                    after:h-0.5 after:w-0 after:bg-blue-600
                    hover:after:w-full after:transition-all after:duration-300">
            Why It Matters
          </a>

          <a href="#workflow"
            class="relative text-sm font-medium text-slate-600 hover:text-blue-600
                    transition-colors duration-300
                    after:absolute after:bottom-0 after:left-0
                    after:h-0.5 after:w-0 after:bg-blue-600
                    hover:after:w-full after:transition-all after:duration-300">
            How It Works
          </a>

          <a href="#highlights"
            class="relative text-sm font-medium text-slate-600 hover:text-blue-600
                    transition-colors duration-300
                    after:absolute after:bottom-0 after:left-0
                    after:h-0.5 after:w-0 after:bg-blue-600
                    hover:after:w-full after:transition-all after:duration-300">
            Features
          </a>

          <a href="#insights"
            class="relative text-sm font-medium text-slate-600 hover:text-blue-600
                    transition-colors duration-300
                    after:absolute after:bottom-0 after:left-0
                    after:h-0.5 after:w-0 after:bg-blue-600
                    hover:after:w-full after:transition-all after:duration-300">
            Insights
          </a>

        </div>
      </div>
    </div>
  </footer>

  <!-- Landing Page JavaScript -->
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      // Initialize Lottie animations
      if (typeof lottie !== 'undefined') {
        // Main hero animation
        // Update this part in your JavaScript
        const heroAnimation = lottie.loadAnimation({
          container: document.getElementById('lottie-hero'),
          renderer: 'svg',
          loop: true,
          autoplay: true,
          // Changed to your local file path
          path: 'assets/animations/ai-scan.json'
        });
        
        // In your JavaScript initialization
        const taskAnimation = lottie.loadAnimation({
          container: document.getElementById('lottie-task'),
          renderer: 'svg',
          loop: true,
          autoplay: true,
          // Your custom task management animation
          path: 'assets/animations/task-management.json'
        });

        const resumeAnimation = lottie.loadAnimation({
          container: document.getElementById('lottie-resume'),
          renderer: 'svg',
          loop: true,
          autoplay: true,
          // Your custom time/resume animation
          path: 'assets/animations/time.json'
        });

        const dashboardAnimation = lottie.loadAnimation({
          container: document.getElementById('lottie-dashboard'),
          renderer: 'svg',
          loop: true,
          autoplay: true,
          // Your custom email/dashboard animation
          path: 'assets/animations/email-sent.json'
        });
        
        // const workflowAnimation = lottie.loadAnimation({
        //   container: document.getElementById('lottie-workflow'),
        //   renderer: 'svg',
        //   loop: true,
        //   autoplay: true,
        //   path: 'https://assets8.lottiefiles.com/packages/lf20_bzgbs6xh.json' // Workflow
        // });
        
          const aiAnimation = lottie.loadAnimation({
            container: document.getElementById('lottie-ai'),
            renderer: 'svg',
            loop: true,
            autoplay: true,
          path: 'https://assets10.lottiefiles.com/packages/lf20_qp1q7mct.json'

          });

          const clickAnimation = lottie.loadAnimation({
            container: document.getElementById('lottie-click'),
            renderer: 'svg',
            loop: true,
            autoplay: true,
          path: 'https://assets4.lottiefiles.com/packages/lf20_3rwasyjy.json'

          });

        const trackingAnimation = lottie.loadAnimation({
          container: document.getElementById('lottie-tracking'),
          renderer: 'svg',
          loop: true,
          autoplay: true,
          path: 'https://assets8.lottiefiles.com/packages/lf20_49rdyysj.json'

        });
        
        const insightsAnimation = lottie.loadAnimation({
          container: document.getElementById('lottie-insights'),
          renderer: 'svg',
          loop: true,
          autoplay: true,
          path: 'https://assets10.lottiefiles.com/packages/lf20_jcikwtux.json'

        });
      }
      
      // Add scroll animations
      const observerOptions = {
        threshold: 0.1,
        rootMargin: '0px 0px -50px 0px'
      };
      
      const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            entry.target.classList.add('animate-fade-in');
          }
        });
      }, observerOptions);
      
      // Observe all feature cards
      document.querySelectorAll('.feature-card').forEach(card => {
        observer.observe(card);
      });

      document.querySelectorAll('.step-card, .pulse-animation').forEach(el => {
        observer.observe(el);
      });

    });
    
    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
      anchor.addEventListener('click', function (e) {
        e.preventDefault();
        const targetId = this.getAttribute('href');
        if (targetId === '#') return;
        
        const targetElement = document.querySelector(targetId);
        if (targetElement) {
          window.scrollTo({
            top: targetElement.offsetTop - 80,
            behavior: 'smooth'
          });
        }
      });
    });
  </script>

</body>
</html>