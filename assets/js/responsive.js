document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.querySelector('.sidebar');
    const menuToggle = document.getElementById('menuToggle');
    
    if (!sidebar) return;

    // 1. Inject Backdrop Overlay dynamically if it doesn't exist
    let backdrop = document.getElementById('sidebar-backdrop');
    if (!backdrop) {
        backdrop = document.createElement('div');
        backdrop.id = 'sidebar-backdrop';
        backdrop.className = 'fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-30 opacity-0 pointer-events-none transition-opacity duration-300 print:hidden';
        document.body.appendChild(backdrop);
    }

    // 2. Inject Close Button in Sidebar dynamically if it doesn't exist
    let closeBtn = sidebar.querySelector('.sidebar-close-btn');
    if (!closeBtn) {
        closeBtn = document.createElement('button');
        closeBtn.className = 'sidebar-close-btn absolute top-6 right-6 text-slate-400 hover:text-slate-600 lg:hidden focus:outline-none z-50 print:hidden';
        closeBtn.innerHTML = '<i class="fas fa-times text-xl"></i>';
        
        // Ensure sidebar has relative positioning so absolute close button aligns correctly
        if (window.getComputedStyle(sidebar).position === 'static') {
            sidebar.style.position = 'relative';
        }
        
        sidebar.appendChild(closeBtn);
    }

    // Toggle Sidebar Open
    function openSidebar() {
        sidebar.classList.add('active');
        backdrop.classList.remove('pointer-events-none', 'opacity-0');
        backdrop.classList.add('opacity-100');
        document.body.classList.add('overflow-hidden');
    }

    // Toggle Sidebar Close
    function closeSidebar() {
        sidebar.classList.remove('active');
        backdrop.classList.remove('opacity-100');
        backdrop.classList.add('opacity-0', 'pointer-events-none');
        document.body.classList.remove('overflow-hidden');
    }

    // Event Listeners
    if (menuToggle) {
        menuToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            openSidebar();
        });
    }

    closeBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        closeSidebar();
    });

    backdrop.addEventListener('click', function(e) {
        closeSidebar();
    });

    // Close on Escape Key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeSidebar();
        }
    });
});
