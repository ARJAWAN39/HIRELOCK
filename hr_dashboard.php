<?php
session_start();
require_once "db_connect.php";

// Check if user is logged in and is HR
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>HR Dashboard | H.I.R.E.L.O.C.K</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            primary: {
              50: '#f0f9ff',
              100: '#e0f2fe',
              500: '#0ea5e9',
              600: '#0284c7',
              700: '#0369a1',
            },
            slate: {
              50: '#f8fafc',
              100: '#f1f5f9',
              200: '#e2e8f0',
              300: '#cbd5e1',
              400: '#94a3b8',
              500: '#64748b',
              600: '#475569',
              700: '#334155',
              800: '#1e293b',
              900: '#0f172a',
            }
          },
          fontFamily: {
            'sans': ['Inter', 'system-ui', 'sans-serif'],
          },
          boxShadow: {
            'soft': '0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03)',
            'medium': '0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.025)',
          }
        },
      },
    };
  </script>
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
    body { font-family: 'Inter', sans-serif; }
    .gradient-bg { background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); }
    .sidebar { background: linear-gradient(180deg, #1e293b 0%, #334155 100%); }
  </style>
</head>
<body class="gradient-bg min-h-screen">
  <div class="flex">
    <!-- Sidebar -->
    <div class="sidebar w-64 min-h-screen text-white p-6">
      <div class="mb-8">
        <h1 class="text-2xl font-bold">H.I.R.E.L.O.C.K</h1>
        <p class="text-slate-300 text-sm">HR Panel</p>
      </div>
      
      <nav class="space-y-2">
        <a href="#" class="flex items-center space-x-3 p-3 bg-primary-600 rounded-lg">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
          </svg>
          <span>Dashboard</span>
        </a>
        <a href="#" class="flex items-center space-x-3 p-3 hover:bg-slate-700 rounded-lg transition-colors">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
          </svg>
          <span>Job Postings</span>
        </a>
        <a href="#" class="flex items-center space-x-3 p-3 hover:bg-slate-700 rounded-lg transition-colors">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
          </svg>
          <span>Applications</span>
        </a>
        <a href="#" class="flex items-center space-x-3 p-3 hover:bg-slate-700 rounded-lg transition-colors">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
          </svg>
          <span>Candidates</span>
        </a>
        <a href="#" class="flex items-center space-x-3 p-3 hover:bg-slate-700 rounded-lg transition-colors">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
          </svg>
          <span>Reports</span>
        </a>

                <!-- Logout Button -->
        <form method="POST" action="logout.php" class="pt-4 mt-4 border-t border-slate-600">
            <button type="submit" name="logout" class="flex items-center space-x-3 p-3 w-full text-left hover:bg-red-600 hover:text-white rounded-lg transition-colors text-slate-300">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
            </svg>
            <span>Logout</span>
            </button>
        </form>
      </nav>
    </div>

    <!-- Main Content -->
    <div class="flex-1 p-8">
      <!-- Header -->
      <div class="flex justify-between items-center mb-8">
        <div>
          <h1 class="text-3xl font-bold text-slate-800">HR Dashboard</h1>
          <p class="text-slate-600">Welcome back, <?php echo htmlspecialchars($user_name); ?>!</p>
        </div>
        <div class="flex items-center space-x-4">
          <div class="text-right">
            <p class="font-medium text-slate-800"><?php echo htmlspecialchars($user_name); ?></p>
            <p class="text-sm text-slate-500">HR Manager</p>
          </div>
          <div class="w-10 h-10 bg-primary-500 rounded-full flex items-center justify-center text-white font-semibold">
            <?php echo strtoupper(substr($user_name, 0, 1)); ?>
          </div>
        </div>
      </div>

      <!-- Stats Grid -->
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-2xl p-6 shadow-soft border border-slate-100">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-slate-500 text-sm">Active Jobs</p>
              <p class="text-2xl font-bold text-slate-800">15</p>
            </div>
            <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center">
              <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
              </svg>
            </div>
          </div>
        </div>

        <div class="bg-white rounded-2xl p-6 shadow-soft border border-slate-100">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-slate-500 text-sm">New Applications</p>
              <p class="text-2xl font-bold text-slate-800">47</p>
            </div>
            <div class="w-12 h-12 bg-green-100 rounded-xl flex items-center justify-center">
              <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
              </svg>
            </div>
          </div>
        </div>

        <div class="bg-white rounded-2xl p-6 shadow-soft border border-slate-100">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-slate-500 text-sm">Interviews</p>
              <p class="text-2xl font-bold text-slate-800">8</p>
            </div>
            <div class="w-12 h-12 bg-purple-100 rounded-xl flex items-center justify-center">
              <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
              </svg>
            </div>
          </div>
        </div>

        <div class="bg-white rounded-2xl p-6 shadow-soft border border-slate-100">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-slate-500 text-sm">Hired This Month</p>
              <p class="text-2xl font-bold text-slate-800">12</p>
            </div>
            <div class="w-12 h-12 bg-orange-100 rounded-xl flex items-center justify-center">
              <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
              </svg>
            </div>
          </div>
        </div>
      </div>

      <!-- Content Grid -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        <div class="bg-white rounded-2xl p-6 shadow-soft border border-slate-100">
          <h2 class="text-xl font-semibold text-slate-800 mb-4">Recent Applications</h2>
          <div class="space-y-4">
            <div class="flex items-center justify-between p-3 hover:bg-slate-50 rounded-lg">
              <div>
                <p class="font-medium text-slate-800">Senior Developer</p>
                <p class="text-sm text-slate-500">John Smith • 2 hours ago</p>
              </div>
              <span class="px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-full">New</span>
            </div>
            <div class="flex items-center justify-between p-3 hover:bg-slate-50 rounded-lg">
              <div>
                <p class="font-medium text-slate-800">Product Manager</p>
                <p class="text-sm text-slate-500">Sarah Johnson • 1 day ago</p>
              </div>
              <span class="px-2 py-1 bg-yellow-100 text-yellow-700 text-xs rounded-full">Review</span>
            </div>
          </div>
        </div>

        <div class="bg-white rounded-2xl p-6 shadow-soft border border-slate-100">
          <h2 class="text-xl font-semibold text-slate-800 mb-4">Upcoming Interviews</h2>
          <div class="space-y-4">
            <div class="flex items-center justify-between p-3 hover:bg-slate-50 rounded-lg">
              <div>
                <p class="font-medium text-slate-800">Technical Interview</p>
                <p class="text-sm text-slate-500">Today, 2:00 PM</p>
              </div>
              <span class="px-2 py-1 bg-green-100 text-green-700 text-xs rounded-full">Confirmed</span>
            </div>
            <div class="flex items-center justify-between p-3 hover:bg-slate-50 rounded-lg">
              <div>
                <p class="font-medium text-slate-800">HR Interview</p>
                <p class="text-sm text-slate-500">Tomorrow, 10:00 AM</p>
              </div>
              <span class="px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-full">Scheduled</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <script src="assets/js/responsive.js"></script>
</body>
</html>