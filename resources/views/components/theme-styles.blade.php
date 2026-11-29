@php
    $appThemeColor = auth()->check() ? auth()->user()->getThemeColor() : '#4472c4';
@endphp
<script>
    (function() {
        const initialTheme = localStorage.getItem('app_theme_color') || '{{ $appThemeColor }}';
        if (initialTheme && initialTheme.startsWith('#')) {
            const root = document.documentElement;
            root.style.setProperty('--primary', initialTheme);
            root.style.setProperty('--primary-color', initialTheme);
            root.style.setProperty('--primary-hover', initialTheme);
            root.style.setProperty('--sidebar-active-bg', initialTheme + '26');
            root.style.setProperty('--sidebar-active-text', initialTheme);
            root.style.setProperty('--primary-15', initialTheme + '26');
            root.style.setProperty('--primary-10', initialTheme + '1a');
            root.style.setProperty('--primary-light', initialTheme + '14');
            root.style.setProperty('--primary-focus-shadow', initialTheme + '33');
        }
        window.applyGlobalTheme = function(hex) {
            if (!hex || !hex.startsWith('#')) return;
            const root = document.documentElement;
            root.style.setProperty('--primary', hex);
            root.style.setProperty('--primary-color', hex);
            root.style.setProperty('--primary-hover', hex);
            root.style.setProperty('--sidebar-active-bg', hex + '26');
            root.style.setProperty('--sidebar-active-text', hex);
            root.style.setProperty('--primary-15', hex + '26');
            root.style.setProperty('--primary-10', hex + '1a');
            root.style.setProperty('--primary-light', hex + '14');
            root.style.setProperty('--primary-focus-shadow', hex + '33');
            localStorage.setItem('app_theme_color', hex);
        };

        // Universal Topbar Profile Dropdown Toggle
        document.addEventListener('click', function(e) {
            // Allow clicking links inside the dropdown without blocking navigation
            if (e.target.closest('.profile-dropdown a')) {
                return;
            }

            const wrapper = e.target.closest('.profile-wrapper');
            if (wrapper) {
                const dropdown = wrapper.querySelector('.profile-dropdown');
                if (dropdown) {
                    e.stopPropagation();
                    const isOpen = dropdown.classList.contains('show');
                    // Close any other open dropdowns
                    document.querySelectorAll('.profile-dropdown.show').forEach(function(d) {
                        d.classList.remove('show');
                    });
                    if (!isOpen) {
                        dropdown.classList.add('show');
                    }
                }
            } else {
                // Clicked outside any profile wrapper
                document.querySelectorAll('.profile-dropdown.show').forEach(function(d) {
                    d.classList.remove('show');
                });
            }
        });

        // Instant Page Prefetch & Seamless SPA-like Navigation
        document.addEventListener('mouseover', function(e) {
            const a = e.target.closest('a[href^="/"]');
            if (a && !a.hasAttribute('target') && !a.getAttribute('href').startsWith('/logout') && !a.getAttribute('href').startsWith('/api')) {
                const url = a.getAttribute('href');
                if (!window._prefetchedUrls) window._prefetchedUrls = new Set();
                if (!window._prefetchedUrls.has(url)) {
                    window._prefetchedUrls.add(url);
                    const link = document.createElement('link');
                    link.rel = 'prefetch';
                    link.href = url;
                    document.head.appendChild(link);
                }
            }
        }, { passive: true });

        // Instant Page Navigation (SPA Router - No Page Blink / No White Flash)
        let isNavigating = false;
        async function navigateSPA(url, pushState = true) {
            if (isNavigating) return;
            isNavigating = true;

            // Visual top loading bar
            let bar = document.getElementById('spa-progress-bar');
            if (!bar) {
                bar = document.createElement('div');
                bar.id = 'spa-progress-bar';
                bar.style.cssText = 'position:fixed;top:0;left:0;height:3px;background:var(--primary);width:0%;z-index:99999;transition:width 0.2s ease;box-shadow:0 0 10px var(--primary);';
                document.body.appendChild(bar);
            }
            bar.style.opacity = '1';
            bar.style.width = '40%';

            try {
                const res = await fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!res.ok) {
                    window.location.href = url;
                    return;
                }
                const htmlText = await res.text();
                bar.style.width = '80%';

                const parser = new DOMParser();
                const newDoc = parser.parseFromString(htmlText, 'text/html');

                // 1. Update Title
                document.title = newDoc.title;

                // 2. Update Main Content smoothly without touching sidebar
                const currentMain = document.querySelector('.main-content');
                const newMain = newDoc.querySelector('.main-content');
                if (currentMain && newMain) {
                    currentMain.innerHTML = newMain.innerHTML;
                    // Copy attributes or classes if any
                    currentMain.className = newMain.className;
                } else {
                    window.location.href = url;
                    return;
                }

                // 3. Update Modals if any
                const newBookingModal = newDoc.getElementById('bookingModal');
                const currentBookingModal = document.getElementById('bookingModal');
                if (currentBookingModal && newBookingModal) {
                    currentBookingModal.innerHTML = newBookingModal.innerHTML;
                }

                // 4. Update Active Nav Items
                const newPath = new URL(url, window.location.origin).pathname;
                document.querySelectorAll('.nav-menu .nav-item').forEach(function(el) {
                    const href = el.getAttribute('href');
                    if (href) {
                        const hrefPath = href.split('?')[0];
                        if (hrefPath === newPath || (newPath.startsWith(hrefPath) && hrefPath !== '/')) {
                            el.classList.add('active');
                        } else {
                            el.classList.remove('active');
                        }
                    }
                });

                // 5. Update History State
                if (pushState) {
                    window.history.pushState({ url: url }, newDoc.title, url);
                }

                // 6. Execute Scripts in new document
                const scripts = newDoc.querySelectorAll('script');
                scripts.forEach(function(s) {
                    if (s.textContent && !s.src && !s.textContent.includes('applyGlobalTheme')) {
                        try {
                            const newScript = document.createElement('script');
                            newScript.textContent = s.textContent;
                            document.body.appendChild(newScript);
                            setTimeout(() => newScript.remove(), 500);
                        } catch (err) {
                            console.error('SPA script exec error:', err);
                        }
                    }
                });

                // Dispatch DOMContentLoaded-like event for page initializers
                document.dispatchEvent(new Event('DOMContentLoaded'));
                window.dispatchEvent(new Event('load'));

                bar.style.width = '100%';
                setTimeout(() => {
                    bar.style.opacity = '0';
                    setTimeout(() => { bar.style.width = '0%'; }, 200);
                }, 150);

            } catch (e) {
                console.warn('SPA Navigation fallback to normal redirect:', e);
                window.location.href = url;
            } finally {
                isNavigating = false;
            }
        }

        // Handle Browser Back / Forward Button
        window.addEventListener('popstate', function(e) {
            if (e.state && e.state.url) {
                navigateSPA(e.state.url, false);
            } else {
                navigateSPA(window.location.pathname + window.location.search, false);
            }
        });

        // Intercept internal navigation clicks
        document.addEventListener('click', function(e) {
            const a = e.target.closest('a[href^="/"]');
            if (!a) return;
            const href = a.getAttribute('href');

            // Skip special links
            if (a.hasAttribute('target') || 
                href.startsWith('/logout') || 
                href.startsWith('/api') || 
                href.startsWith('/q/') || 
                href.startsWith('/inv/') || 
                href.startsWith('/i/') ||
                href.startsWith('/hris') ||
                href.startsWith('#') ||
                a.hasAttribute('download')) {
                return;
            }

            e.preventDefault();
            navigateSPA(href, true);
        });

        // Restore Sidebar Scroll Position on DOM Ready
        function restoreSidebarScroll() {
            const navTop = sessionStorage.getItem('nav_menu_scroll_top');
            const sideTop = sessionStorage.getItem('sidebar_scroll_top');
            const navMenuEl = document.querySelector('.nav-menu');
            const sidebarEl = document.querySelector('.sidebar');

            if (navMenuEl && navTop !== null) {
                navMenuEl.scrollTop = parseInt(navTop, 10);
            }
            if (sidebarEl && sideTop !== null) {
                sidebarEl.scrollTop = parseInt(sideTop, 10);
            }

            // Also ensure the active item is visible in view if not already
            const activeItem = document.querySelector('.nav-menu .nav-item.active');
            if (activeItem && navTop === null) {
                activeItem.scrollIntoView({ block: 'nearest' });
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', restoreSidebarScroll);
        } else {
            restoreSidebarScroll();
        }
    })();
</script>
<style>
    :root {
        --primary: {{ $appThemeColor }};
        --primary-color: {{ $appThemeColor }};
        --primary-hover: {{ $appThemeColor }};
        --sidebar-active-bg: {{ $appThemeColor }}26; /* ~15% opacity */
        --sidebar-active-text: {{ $appThemeColor }};
        --primary-15: {{ $appThemeColor }}26;
        --primary-10: {{ $appThemeColor }}1a;
        --primary-light: {{ $appThemeColor }}14;
        --primary-focus-shadow: {{ $appThemeColor }}33;
    }

    /* Universal Theme Overrides - Buttons */
    .btn-primary, .btn.btn-primary, button.btn-primary, a.btn-primary,
    .btn-purple, button.btn-purple,
    .btn-gradient-primary,
    #btn-save-profile, #btn-save-notifications, #btn-save-theme-color {
        background-color: var(--primary) !important;
        border-color: var(--primary) !important;
        color: #ffffff !important;
    }
    .btn-primary:hover, .btn.btn-primary:hover, button.btn-primary:hover, a.btn-primary:hover,
    .btn-purple:hover,
    #btn-save-profile:hover, #btn-save-notifications:hover, #btn-save-theme-color:hover {
        filter: brightness(0.92) !important;
        background-color: var(--primary) !important;
        color: #ffffff !important;
    }
    .btn-primary:active, .btn.btn-primary:active {
        filter: brightness(0.85) !important;
    }

    /* Sidebar Header & Brand Icon */
    .sidebar-logo-icon {
        background: linear-gradient(135deg, var(--primary), var(--primary-hover, var(--primary))) !important;
        color: #ffffff !important;
        box-shadow: 0 4px 12px var(--primary-focus-shadow) !important;
        border: 2px solid rgba(255, 255, 255, 0.15) !important;
    }
    .sidebar-logo-icon i {
        color: #ffffff !important;
    }
    .sidebar-title p {
        color: var(--primary) !important;
        font-weight: 600 !important;
        letter-spacing: 0.3px !important;
    }

    /* Sidebar Navigation Items */
    .nav-item {
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1) !important;
    }
    .nav-item:hover {
        background-color: var(--sidebar-active-bg) !important;
        color: #ffffff !important;
    }
    .nav-item:hover i {
        color: var(--primary) !important;
        transform: scale(1.1) !important;
    }
    .nav-item.active {
        background: linear-gradient(90deg, var(--sidebar-active-bg), rgba(255, 255, 255, 0.02)) !important;
        color: #ffffff !important;
        border-left: 4px solid var(--primary) !important;
        font-weight: 600 !important;
    }
    .nav-item.active i {
        color: var(--primary) !important;
    }

    /* Sidebar & Nav Scrollbar */
    .sidebar::-webkit-scrollbar, .nav-menu::-webkit-scrollbar {
        width: 4px !important;
    }
    .sidebar::-webkit-scrollbar-thumb, .nav-menu::-webkit-scrollbar-thumb {
        background: var(--primary) !important;
        border-radius: 4px !important;
        opacity: 0.6 !important;
    }

    /* Progress Steps & Onboarding */
    .progress-line-active {
        background: var(--primary) !important;
    }
    .step.active .step-icon {
        border-color: var(--primary) !important;
        color: var(--primary) !important;
        background-color: var(--sidebar-active-bg) !important;
        box-shadow: 0 0 0 3px var(--primary-focus-shadow) !important;
    }
    .step.completed .step-icon {
        border-color: var(--primary) !important;
        color: var(--primary) !important;
    }

    /* Toggle Switches & Checkboxes */
    
    /* Global Clean Modals - No horizontal scrolling, smooth vertical scroll only */
    div[id$="Modal"] > div, .modal-box, .modal-content {
        box-sizing: border-box !important;
        max-width: 95vw !important;
    }
    div[id$="Modal"] *, .modal-box *, .modal-content * {
        box-sizing: border-box !important;
    }
    div[id$="Modal"] input, div[id$="Modal"] select, div[id$="Modal"] textarea,
    .modal-box input, .modal-box select, .modal-box textarea,
    .modal-content input, .modal-content select, .modal-content textarea {
        max-width: 100% !important;
    }
    .switch input:checked + .slider,
    input:checked + .slider,
    .form-check-input:checked {
        background-color: var(--primary) !important;
        border-color: var(--primary) !important;
    }
    input[type="checkbox"]:checked, input[type="radio"]:checked {
        accent-color: var(--primary) !important;
    }

    /* Topbar & Header icons */
    .header-icon {
        background-color: var(--sidebar-active-bg) !important;
        color: var(--primary) !important;
        border: 1px solid var(--primary-15) !important;
    }
    .avatar, .topbar .avatar {
        background-color: var(--primary) !important;
        color: #ffffff !important;
    }

    /* Form Inputs on Focus */
    .form-control:focus, input.form-control:focus, select.form-control:focus, textarea.form-control:focus,
    input[type="text"]:focus, input[type="email"]:focus, input[type="password"]:focus,
    input[type="number"]:focus, input[type="date"]:focus, textarea:focus {
        border-color: var(--primary) !important;
        box-shadow: 0 0 0 3px var(--primary-focus-shadow) !important;
        outline: none !important;
    }

    /* Active Tabs, Filters, Segmented Buttons */
    .filter-tab.active, .report-view-tab.active, .btn-group .btn.active,
    .badge-tab.active-purple, .tab-btn.active, .status-filter-pill.active,
    .tab.active, .segment-btn.active, .segmented-tab-btn.active {
        background-color: var(--primary) !important;
        color: #ffffff !important;
        border-color: var(--primary) !important;
    }
    .filter-tab.active i, .report-view-tab.active i, .badge-tab.active-purple i, .tab-btn.active i {
        color: #ffffff !important;
    }

    /* Underline style active tabs */
    .tab-btn.tab-underline.active, .nav-tabs .nav-link.active, .nav-item-tab.active {
        color: var(--primary) !important;
        border-bottom-color: var(--primary) !important;
    }

    /* Calendar */
    .calendar-day.today {
        border: 2px solid var(--primary) !important;
    }
    .calendar-day.today .calendar-day-num {
        color: var(--primary) !important;
        font-weight: 700 !important;
    }

    /* Badges, Tags, Tinted Boxes & Icons */
    .badge-primary, .tag-purple, .badge.bg-primary, .badge-lunas, .badge-active {
        background-color: var(--primary) !important;
        color: #ffffff !important;
    }
    .badge-light-primary, .badge-purple-light, .tag-primary, .faq-badge,
    .icon-purple, .fu-icon, .handler-badge, .status-terkirim,
    .badge-soft-primary {
        background-color: var(--sidebar-active-bg) !important;
        color: var(--primary) !important;
        border: 1px solid var(--primary-15) !important;
    }

    /* Links & Accents */
    a.text-primary, .text-primary {
        color: var(--primary) !important;
    }
    .action-icons i:hover, .action-btn:hover {
        color: var(--primary) !important;
    }

    /* User Profile Hover & Header Accents */
    .user-profile:hover, .profile-wrapper:hover .user-profile {
        background-color: var(--primary-10) !important;
    }
    .profile-wrapper { 
        position: relative; 
        cursor: pointer; 
        user-select: none;
        z-index: 9999;
    }
    .profile-dropdown { 
        position: absolute !important; 
        top: calc(100% + 10px) !important; 
        right: 0 !important; 
        background: #ffffff !important; 
        border: 1px solid var(--border-color, #e4e6ef) !important; 
        border-radius: 12px !important; 
        box-shadow: 0 10px 30px rgba(0,0,0,0.12) !important; 
        width: 220px !important; 
        opacity: 0 !important; 
        visibility: hidden !important; 
        pointer-events: none !important;
        transform: translateY(-8px) !important; 
        transition: opacity 0.2s ease, transform 0.2s ease, visibility 0.2s ease !important; 
        z-index: 100000 !important; 
        padding: 8px 0 !important; 
        text-align: left !important; 
        display: block !important;
    }
    .profile-dropdown.show { 
        opacity: 1 !important; 
        visibility: visible !important; 
        pointer-events: auto !important;
        transform: translateY(0) !important; 
        display: block !important;
    }
    .dropdown-header { padding: 12px 20px; font-weight: 600; font-size: 14px; color: var(--text-dark, #181c32) !important; border-bottom: 1px solid var(--border-color, #f1f1f4) !important; margin-bottom: 6px; }
    .dropdown-item { display: flex; align-items: center; gap: 12px; padding: 10px 20px; color: var(--text-dark, #181c32) !important; text-decoration: none; font-size: 14px; font-weight: 500; transition: 0.2s; cursor: pointer; }
    .dropdown-item:hover { background-color: var(--sidebar-active-bg, rgba(68,114,196,0.1)) !important; color: var(--primary) !important; }
    .dropdown-item i { width: 16px; text-align: center; font-size: 14px; }
    .dropdown-item.text-danger { color: #f1416c !important; }
    .dropdown-item.text-danger:hover { background-color: #fff5f8 !important; }
    .chat-item.active {
        background: var(--primary-light) !important;
        border-left: 3px solid var(--primary) !important;
    }
    .theme-btn.active {
        border-color: var(--primary) !important;
        background: var(--primary-light) !important;
        color: var(--primary) !important;
    }

    /* Flatpickr Date Picker Ranges */
    .flatpickr-day.selected, .flatpickr-day.startRange, .flatpickr-day.endRange {
        background: var(--primary) !important;
        border-color: var(--primary) !important;
        color: #ffffff !important;
    }
    .flatpickr-day.inRange {
        background: var(--primary-15) !important;
        box-shadow: -5px 0 0 var(--primary-15), 5px 0 0 var(--primary-15) !important;
        border-color: transparent !important;
    }

    /* Simulator & Floating elements */
    .btn-simulator {
        background: var(--primary) !important;
        color: #ffffff !important;
    }
    .btn-simulator:hover {
        box-shadow: 0 6px 20px var(--primary-focus-shadow) !important;
    }

    /* Global Horizontal Scroll Prevention */
    html, body {
        overflow-x: hidden !important;
        max-width: 100vw !important;
        width: 100% !important;
    }
    .main-content {
        min-width: 0 !important;
        max-width: calc(100vw - 260px) !important;
        box-sizing: border-box !important;
    }
    body.sidebar-collapsed .main-content {
        max-width: calc(100vw - 80px) !important;
    }
    @media (max-width: 768px) {
        .main-content {
            margin-left: 0 !important;
            max-width: 100vw !important;
            width: 100% !important;
        }
    }
    .table-responsive {
        width: 100% !important;
        overflow-x: auto !important;
        -webkit-overflow-scrolling: touch !important;
    }

    ::selection {
        background-color: var(--primary) !important;
        color: #ffffff !important;
    }
</style>
