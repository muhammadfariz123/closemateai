@php
    $appThemeColor = auth()->check() ? auth()->user()->getThemeColor() : '#4472c4';
@endphp
<script nonce="{{ $cspNonce ?? '' }}">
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

        // Smooth Page Transition Indicator & Save Sidebar Scroll (Without Breaking Page Styles)
        document.addEventListener('click', function(e) {
            const a = e.target.closest('.nav-menu a, .sidebar a, a[href^="/"]');
            if (a && a.getAttribute('href') && !a.hasAttribute('target') && !a.hasAttribute('download')) {
                const href = a.getAttribute('href');
                if (href.startsWith('#') || href.startsWith('/logout') || href.startsWith('/api')) return;

                // 1. Save exact sidebar & nav-menu scroll position before navigating
                const sidebarEl = document.querySelector('.sidebar');
                const navMenuEl = document.querySelector('.nav-menu');
                if (navMenuEl) {
                    sessionStorage.setItem('nav_menu_scroll_top', navMenuEl.scrollTop);
                }
                if (sidebarEl) {
                    sessionStorage.setItem('sidebar_scroll_top', sidebarEl.scrollTop);
                }

                // 2. Update active indicator immediately so UI responds instantly
                document.querySelectorAll('.nav-menu .nav-item').forEach(function(el) {
                    el.classList.remove('active');
                });
                a.classList.add('active');

                // 3. Visual sleek top loading progress bar
                let bar = document.getElementById('spa-progress-bar');
                if (!bar) {
                    bar = document.createElement('div');
                    bar.id = 'spa-progress-bar';
                    bar.style.cssText = 'position:fixed;top:0;left:0;height:3px;background:var(--primary);width:0%;z-index:99999;transition:width 0.25s ease;box-shadow:0 0 10px var(--primary);';
                    document.body.appendChild(bar);
                }
                bar.style.opacity = '1';
                bar.style.width = '75%';
            }
        }, { capture: true });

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

            // Finish and hide top loading bar
            const bar = document.getElementById('spa-progress-bar');
            if (bar) {
                bar.style.width = '100%';
                setTimeout(() => {
                    bar.style.opacity = '0';
                    setTimeout(() => { bar.remove(); }, 300);
                }, 100);
            }

            // Also ensure the active item is visible in view if not already
            const activeItem = document.querySelector('.nav-menu .nav-item.active');
            if (activeItem && navTop === null) {
                activeItem.scrollIntoView({ block: 'nearest' });
            }
        }

        // Restore immediately when DOM elements appear
        restoreSidebarScroll();
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', restoreSidebarScroll);
        }
        window.addEventListener('load', restoreSidebarScroll);

        const scrollObserver = new MutationObserver(function() {
            if (document.querySelector('.nav-menu')) {
                restoreSidebarScroll();
                scrollObserver.disconnect();
            }
        });
        scrollObserver.observe(document.documentElement, { childList: true, subtree: true });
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
    .sidebar-header {
        padding: 20px 16px !important;
        display: flex !important;
        align-items: center !important;
        gap: 12px !important;
    }
    .sidebar-logo-icon {
        min-width: 42px !important;
        width: 42px !important;
        height: 42px !important;
        flex-shrink: 0 !important;
        background: linear-gradient(135deg, var(--primary), var(--primary-hover, var(--primary))) !important;
        color: #ffffff !important;
        box-shadow: 0 4px 12px var(--primary-focus-shadow) !important;
        border: 2px solid rgba(255, 255, 255, 0.15) !important;
        overflow: hidden !important;
    }
    .sidebar-logo-icon.has-custom-logo {
        background: #ffffff !important;
        border: 2px solid rgba(255, 255, 255, 0.4) !important;
        padding: 2px !important;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15) !important;
    }
    .sidebar-logo-icon i {
        color: #ffffff !important;
    }
    .sidebar-logo-img {
        width: 100% !important;
        height: 100% !important;
        object-fit: contain !important;
        border-radius: 50% !important;
        display: block !important;
    }
    .sidebar-title {
        white-space: normal !important;
        word-break: break-word !important;
        overflow-wrap: break-word !important;
        flex: 1 !important;
        min-width: 0 !important;
    }
    .sidebar-title h2 {
        white-space: normal !important;
        word-break: break-word !important;
        overflow-wrap: break-word !important;
        line-height: 1.3 !important;
        font-size: 14.5px !important;
        color: #ffffff !important;
        margin-bottom: 3px !important;
    }
    .sidebar-title p {
        color: var(--primary) !important;
        font-weight: 600 !important;
        letter-spacing: 0.2px !important;
        font-size: 11.5px !important;
        line-height: 1.35 !important;
        white-space: normal !important;
        word-break: break-word !important;
        overflow-wrap: break-word !important;
        margin: 0 !important;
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

    /* UI-02: Toast sits cleanly below header and modals/pickers stay within viewport */
    .toast-notification, .toast, #toast, .toast-notif, #invoiceToast {
        top: 72px !important;
        max-width: calc(100vw - 32px) !important;
        z-index: 10500 !important;
    }
    .daterangepicker, .flatpickr-calendar {
        max-width: calc(100vw - 32px) !important;
        overflow-x: auto !important;
        box-sizing: border-box !important;
    }
    @media (max-width: 768px) {
        .toast-notification, .toast, #toast, .toast-notif, #invoiceToast {
            top: 128px !important;
            right: 16px !important;
        }
        .flatpickr-calendar.open {
            left: 16px !important;
            right: 16px !important;
            width: auto !important;
        }
        #customRangePickerPopover {
            position: fixed !important;
            left: 16px !important;
            right: 16px !important;
            top: 136px !important;
            width: auto !important;
            max-width: calc(100vw - 32px) !important;
            max-height: 75vh !important;
            overflow: auto !important;
        }
    }
</style>
<script nonce="{{ $cspNonce ?? '' }}">
    // SEC-06 / SEC-07: Global HTML escaping helper
    window.escapeHtml = function(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    };

    // RT-23: Unregister stale root-scoped (/) service workers on non-HRIS pages so Dashboard never gets "Network offline"
    if ('serviceWorker' in navigator && !window.location.pathname.startsWith('/hris')) {
        navigator.serviceWorker.getRegistrations().then(function(regs) {
            regs.forEach(function(reg) {
                try {
                    const scopePath = new URL(reg.scope).pathname;
                    if (scopePath === '/' || !scopePath.startsWith('/hris')) {
                        reg.unregister();
                    }
                } catch (e) {}
            });
        }).catch(function() {});
    }

    // Format WhatsApp input strictly for phone numbers (digits + optional leading '+')
    window.sanitizeWaInput = function(raw) {
        const s = String(raw ?? '').trim();
        if (!s) return '';
        const hasPlus = s.startsWith('+');
        const digits = s.replace(/[^0-9]/g, '');
        return hasPlus ? ('+' + digits) : digits;
    };

    // Normalize 08..., +62..., +6208..., 62..., 8... consistently into 62...
    window.normalizeWaNumber = function(raw) {
        let s = String(raw ?? '').trim();
        if (!s || s === '-') return '';
        s = s.replace(/@.*$/, '');
        let digits = s.replace(/[^0-9]/g, '');
        if (!digits) return '';
        if (digits.startsWith('0')) {
            return '62' + digits.slice(1);
        }
        if (digits.startsWith('620')) {
            return '62' + digits.slice(2).replace(/^0+/, '');
        }
        if (digits.startsWith('8')) {
            return '62' + digits;
        }
        return digits;
    };

    window.isValidWaNumber = function(raw) {
        const norm = window.normalizeWaNumber(raw);
        return /^62[0-9]{7,13}$/.test(norm);
    };

    // BUG-29: Format Date in local timezone (YYYY-MM-DD), never UTC toISOString()
    window.formatLocalDateYmd = function(d) {
        if (!d) d = new Date();
        if (!(d instanceof Date)) d = new Date(d);
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
    };

    // UI-01: Format Indonesian 24h time
    window.formatIdTime24 = function(dateInput) {
        if (!dateInput) return '';
        try {
            return new Date(dateInput).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', hour12: false });
        } catch (e) {
            return '';
        }
    };

    // BUG-21 & AMB-09: Promise-based global confirmation modal replacing native alert/confirm/prompt
    window.confirmModal = function(opts) {
        const cfg = Object.assign({
            title: 'Konfirmasi Tindakan',
            message: 'Apakah Anda yakin ingin melanjutkan?',
            confirmText: 'Ya, Lanjutkan',
            cancelText: 'Batal',
            danger: false,
            requireText: null,
            placeholder: ''
        }, opts || {});

        return new Promise((resolve) => {
            let overlay = document.getElementById('globalConfirmModalOverlay');
            if (overlay) overlay.remove();

            overlay = document.createElement('div');
            overlay.id = 'globalConfirmModalOverlay';
            overlay.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,0.55);z-index:99999;display:flex;align-items:center;justify-content:center;padding:16px;';

            const card = document.createElement('div');
            card.style.cssText = 'background:#fff;border-radius:14px;max-width:440px;width:100%;padding:22px 24px;box-shadow:0 20px 50px rgba(0,0,0,0.2);font-family:inherit;';

            const titleEl = document.createElement('h3');
            titleEl.style.cssText = 'margin:0 0 8px 0;font-size:16px;font-weight:700;color:#181c32;';
            titleEl.textContent = cfg.title;

            const msgEl = document.createElement('p');
            msgEl.style.cssText = 'margin:0 0 16px 0;font-size:13px;color:#475569;line-height:1.55;white-space:pre-line;';
            msgEl.textContent = cfg.message;

            let inputEl = null;
            if (cfg.requireText) {
                const lbl = document.createElement('div');
                lbl.style.cssText = 'font-size:12px;font-weight:600;color:#b91c1c;margin-bottom:6px;';
                lbl.textContent = `Ketik "${cfg.requireText}" untuk konfirmasi:`;
                card.appendChild(titleEl);
                card.appendChild(msgEl);
                card.appendChild(lbl);

                inputEl = document.createElement('input');
                inputEl.type = 'text';
                inputEl.placeholder = cfg.placeholder || cfg.requireText;
                inputEl.style.cssText = 'width:100%;height:38px;border:1px solid #cbd5e1;border-radius:8px;padding:0 12px;font-size:13px;margin-bottom:16px;box-sizing:border-box;';
                card.appendChild(inputEl);
            } else {
                card.appendChild(titleEl);
                card.appendChild(msgEl);
            }

            const btnRow = document.createElement('div');
            btnRow.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';

            const cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.textContent = cfg.cancelText || 'Batal';
            cancelBtn.style.cssText = 'height:36px;padding:0 16px;border:1px solid #e2e8f0;background:#fff;color:#334155;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;';
            if (cfg.cancelText === null) {
                cancelBtn.style.display = 'none';
            }
            cancelBtn.onclick = () => { overlay.remove(); resolve(false); };

            const okBtn = document.createElement('button');
            okBtn.type = 'button';
            okBtn.textContent = cfg.confirmText;
            okBtn.style.cssText = `height:36px;padding:0 16px;border:none;border-radius:8px;font-size:13px;font-weight:600;color:#fff;cursor:pointer;background:${cfg.danger ? '#dc2626' : 'var(--primary, #4472c4)'};`;
            if (inputEl) {
                okBtn.disabled = true;
                okBtn.style.opacity = '0.5';
                inputEl.addEventListener('input', () => {
                    const match = inputEl.value.trim().toUpperCase() === cfg.requireText.toUpperCase();
                    okBtn.disabled = !match;
                    okBtn.style.opacity = match ? '1' : '0.5';
                });
            }
            okBtn.onclick = () => {
                if (inputEl && inputEl.value.trim().toUpperCase() !== cfg.requireText.toUpperCase()) return;
                const val = inputEl ? inputEl.value.trim() : true;
                overlay.remove();
                resolve(val);
            };

            btnRow.appendChild(cancelBtn);
            btnRow.appendChild(okBtn);
            card.appendChild(btnRow);
            overlay.appendChild(card);
            overlay.addEventListener('click', (e) => { if (e.target === overlay) { overlay.remove(); resolve(false); } });
            document.body.appendChild(overlay);
        });
    };

    window.appAlert = function(message, title = 'Informasi') {
        return window.confirmModal({
            title: title,
            message: String(message || ''),
            confirmText: 'OK',
            cancelText: null,
        });
    };

    window.appCopyModal = function(title, url) {
        return new Promise((resolve) => {
            let overlay = document.getElementById('globalConfirmModalOverlay');
            if (overlay) overlay.remove();

            overlay = document.createElement('div');
            overlay.id = 'globalConfirmModalOverlay';
            overlay.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,0.55);z-index:99999;display:flex;align-items:center;justify-content:center;padding:16px;';

            const card = document.createElement('div');
            card.style.cssText = 'background:#fff;border-radius:14px;max-width:460px;width:100%;padding:22px 24px;box-shadow:0 20px 50px rgba(0,0,0,0.2);font-family:inherit;';

            const titleEl = document.createElement('h3');
            titleEl.style.cssText = 'margin:0 0 10px 0;font-size:16px;font-weight:700;color:#181c32;';
            titleEl.textContent = title || 'Salin Link';

            const inputEl = document.createElement('input');
            inputEl.type = 'text';
            inputEl.readOnly = true;
            inputEl.value = String(url || '');
            inputEl.style.cssText = 'width:100%;height:38px;border:1px solid #cbd5e1;border-radius:8px;padding:0 12px;font-size:13px;margin-bottom:14px;box-sizing:border-box;background:#f8fafc;';

            const btnRow = document.createElement('div');
            btnRow.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';

            const copyBtn = document.createElement('button');
            copyBtn.type = 'button';
            copyBtn.textContent = 'Salin';
            copyBtn.style.cssText = 'height:36px;padding:0 16px;border:none;border-radius:8px;font-size:13px;font-weight:600;color:#fff;cursor:pointer;background:var(--primary, #4472c4);';
            copyBtn.onclick = () => {
                inputEl.select();
                try { navigator.clipboard?.writeText(inputEl.value); } catch (e) {}
                overlay.remove();
                resolve(true);
            };

            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.textContent = 'Tutup';
            closeBtn.style.cssText = 'height:36px;padding:0 16px;border:1px solid #e2e8f0;background:#fff;color:#334155;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;';
            closeBtn.onclick = () => { overlay.remove(); resolve(false); };

            btnRow.appendChild(closeBtn);
            btnRow.appendChild(copyBtn);
            card.appendChild(titleEl);
            card.appendChild(inputEl);
            card.appendChild(btnRow);
            overlay.appendChild(card);
            overlay.addEventListener('click', (e) => { if (e.target === overlay) { overlay.remove(); resolve(false); } });
            document.body.appendChild(overlay);
            setTimeout(() => inputEl.select(), 20);
        });
    };

    // BUG-11: Synchronize WhatsApp header pill across all authenticated pages from single endpoint
    window.syncWaStatusHeader = async function(forceRefresh = false) {
        const pills = document.querySelectorAll('.status-pill');
        if (!pills.length) return;
        try {
            const url = forceRefresh ? '/api/wa/status?refresh=1' : '/api/wa/status';
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            pills.forEach(pill => {
                const isConn = !!data.connected;
                const label = isConn ? 'WhatsApp Connected' : 'WhatsApp Disconnected';
                pill.innerHTML = `<div class="status-dot" style="background-color:${isConn ? '#50cd89' : '#f1416c'};"></div> ${label}`;
                pill.title = data.message || label;
                pill.style.background = isConn ? 'rgba(80,205,137,0.12)' : 'rgba(241,65,108,0.1)';
                pill.style.color = isConn ? '#047857' : '#be123c';
                pill.style.borderColor = isConn ? 'rgba(80,205,137,0.25)' : 'rgba(241,65,108,0.22)';
            });
        } catch (e) {}
    };
    document.addEventListener('DOMContentLoaded', () => {
        if (document.querySelector('.status-pill')) {
            window.syncWaStatusHeader();
        }
    });
</script>
