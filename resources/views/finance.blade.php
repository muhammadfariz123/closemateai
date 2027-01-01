<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Laporan Keuangan - {{ $sharedAppTitle ?? config('app.name', 'PENAPICT App') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    @include('components.theme-styles')
    <style>
        :root {
            --sidebar-bg: #1e1e2d;
            --sidebar-text: #cbd5e1;
            --sidebar-active-bg: {{ auth()->check() ? auth()->user()->getThemeColor() : '#4472c4' }}26;
            --sidebar-active-text: {{ auth()->check() ? auth()->user()->getThemeColor() : '#4472c4' }};
            --primary: {{ auth()->check() ? auth()->user()->getThemeColor() : '#4472c4' }};
            --primary-hover: {{ auth()->check() ? auth()->user()->getThemeColor() : '#4472c4' }};
            --bg-light: #f8f9fa;
            --card-bg: #ffffff;
            --border-color: #f1f1f4;
            --text-dark: #181c32;
            --text-muted: #a1a5b7;
            --success: #50cd89;
            --danger: #f1416c;
            --warning: #ffc700;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        html, body { background-color: var(--bg-light); display: flex; min-height: 100vh; color: var(--text-dark); overflow-x: hidden; width: 100%; max-width: 100vw; }

        /* Sidebar */
        .sidebar { width: 260px; background-color: var(--sidebar-bg); display: flex; flex-direction: column; height: 100vh; position: fixed; left: 0; top: 0; transition: width 0.3s ease; overflow-x: hidden; z-index: 10; }
        .sidebar-header { padding: 20px 16px; display: flex; align-items: center; gap: 12px; transition: 0.3s ease; }
        .sidebar-logo-icon { min-width: 42px; width: 42px; height: 42px; flex-shrink: 0; background-color: rgba(255,255,255,0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 18px; }
        .sidebar-title { white-space: normal; flex: 1; min-width: 0; }
        .sidebar-title h2 { color: white; font-size: 14.5px; font-weight: 600; margin-bottom: 3px; line-height: 1.3; white-space: normal; word-break: break-word; overflow-wrap: break-word; }
        .sidebar-title p { color: var(--sidebar-text); font-size: 11.5px; line-height: 1.35; white-space: normal; word-break: break-word; overflow-wrap: break-word; margin: 0; }
        
        .nav-menu { flex: 1; overflow-y: auto; padding: 12px; }
        .nav-item { display: flex; align-items: center; gap: 12px; padding: 12px 16px; color: var(--sidebar-text); text-decoration: none; border-radius: 8px; font-size: 14px; font-weight: 500; margin-bottom: 4px; transition: 0.2s; white-space: nowrap; cursor: pointer; }
        .nav-item:hover { color: white; background-color: rgba(255,255,255,0.05); }
        .nav-item.active { background-color: var(--sidebar-active-bg); color: var(--sidebar-active-text); }
        .nav-item i { font-size: 16px; width: 20px; text-align: center; }

        /* Sidebar Collapsed State */
        body.sidebar-collapsed .sidebar { width: 80px; }
        body.sidebar-collapsed .main-content { margin-left: 80px; max-width: calc(100vw - 80px); width: calc(100% - 80px); }
        body.sidebar-collapsed .sidebar-title { display: none; }
        body.sidebar-collapsed .sidebar-header { justify-content: center; padding: 24px 0; }
        body.sidebar-collapsed .nav-item span { display: none; }
        body.sidebar-collapsed .nav-item { justify-content: center; padding-left: 0; padding-right: 0; }
        body.sidebar-collapsed #collapse-icon { transform: rotate(180deg); }

        /* Main Content */
        .main-content { margin-left: 260px; flex: 1; min-width: 0; max-width: calc(100vw - 260px); width: calc(100% - 260px); padding: 24px 30px; display: flex; flex-direction: column; box-sizing: border-box; overflow-x: hidden; transition: margin-left 0.3s ease; }
        .topbar { display: flex; justify-content: space-between; align-items: center; margin: -24px -30px 24px -30px; padding: 16px 30px; background-color: white; border-bottom: 1px solid var(--border-color); }
        .page-title h1 { font-size: 20px; font-weight: 600; margin-bottom: 6px; }
        .page-title p { font-size: 14px; color: var(--text-muted); }
        
        .top-actions { display: flex; align-items: center; gap: 20px; }
        .status-pill { display: flex; align-items: center; gap: 8px; background-color: rgba(80, 205, 137, 0.1); color: var(--success); padding: 8px 16px; border-radius: 20px; font-size: 13px; font-weight: 600; border: 1px solid rgba(80, 205, 137, 0.2); }
        .status-dot { width: 8px; height: 8px; background-color: var(--success); border-radius: 50%; }
        
        .profile-wrapper { position: relative; cursor: pointer; }
        .user-profile { display: flex; align-items: center; gap: 12px; padding: 6px 16px 6px 6px; border-radius: 30px; transition: background-color 0.2s; }
        .user-profile:hover { background-color: rgba(107, 92, 216, 0.08); }
        .avatar { width: 36px; height: 36px; background-color: var(--primary); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 14px; }
        .user-info h4 { font-size: 14px; font-weight: 600; }
        .user-info p { font-size: 12px; color: var(--text-muted); }

        /* Filter Row */
        .filter-row { display: flex; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; align-items: center; }
        .filter-tabs { display: flex; gap: 8px; background: white; padding: 6px; border-radius: 30px; border: 1px solid var(--border-color); }
        .filter-tab { padding: 6px 16px; font-size: 13px; font-weight: 500; color: var(--text-muted); cursor: pointer; border-radius: 20px; transition: 0.2s; }
        .filter-tab:hover { color: var(--text-dark); }
        .filter-tab.active { background: var(--bg-light); color: var(--text-dark); border: 1px solid #e4e6ef; }
        
        .btn { padding: 10px 20px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: 0.2s; border: none; display: inline-flex; align-items: center; gap: 8px; }
        .btn-primary { background-color: var(--primary); color: white; }
        .btn-primary:hover { background-color: var(--primary-hover); }
        .btn-outline { background-color: white; border: 1px solid var(--border-color); color: var(--text-dark); }
        .btn-outline:hover { background-color: var(--bg-light); }
        .btn-date { background-color: var(--primary); color: white; border-radius: 30px; padding: 8px 20px; font-size: 13px; font-weight: 500; }

        .date-info { font-size: 13px; color: var(--text-muted); margin-bottom: 24px; font-weight: 500; }
        .date-info strong { color: var(--text-dark); }

        /* Stat Cards */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-bottom: 24px; }
        .stat-card { background: white; border: 1px solid var(--border-color); border-radius: 12px; padding: 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.02); display: flex; flex-direction: column; gap: 12px; position: relative; }
        .stat-title { font-size: 11px; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-value { font-size: 24px; font-weight: 700; color: var(--text-dark); }
        .stat-desc { font-size: 11px; color: var(--text-muted); line-height: 1.4; margin-top: auto; }
        
        .stat-icon { position: absolute; top: 16px; right: 16px; width: 32px; height: 32px; border-radius: 8px; display: flex; justify-content: center; align-items: center; font-size: 14px; background: var(--bg-light); color: var(--primary); }
        .stat-card.green .stat-value { color: var(--success); }
        .stat-card.red .stat-value { color: var(--danger); }
        .stat-card.green .stat-icon { background: rgba(80, 205, 137, 0.1); color: var(--success); }
        .stat-card.red .stat-icon { background: rgba(241, 65, 108, 0.1); color: var(--danger); }

        /* Content Sections */
        .content-section { background: white; border: 1px solid var(--border-color); border-radius: 12px; padding: 24px; box-shadow: 0 2px 10px rgba(0,0,0,0.02); margin-bottom: 24px; }
        .section-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; }
        .section-title h3 { font-size: 16px; font-weight: 600; color: var(--text-dark); margin-bottom: 4px; }
        .section-title p { font-size: 12px; color: var(--text-muted); }
        .section-meta { font-size: 12px; color: var(--text-muted); }

        /* Chart Placeholder */
        .chart-placeholder { height: 300px; display: flex; flex-direction: column; justify-content: space-between; position: relative; padding: 20px 0 20px 40px; margin-bottom: 20px; }
        .y-axis { position: absolute; left: 0; top: 20px; bottom: 20px; display: flex; flex-direction: column; justify-content: space-between; font-size: 11px; color: var(--text-muted); }
        .grid-line { width: 100%; border-top: 1px dashed var(--border-color); height: 0; }
        .grid-line.solid { border-top: 1px solid #ddd; }
        .x-axis { text-align: center; font-size: 11px; color: var(--text-muted); margin-top: 8px; }
        
        .chart-legend { display: flex; justify-content: center; gap: 24px; font-size: 12px; font-weight: 500; }
        .legend-item { display: flex; align-items: center; gap: 6px; }
        .legend-color { width: 12px; height: 12px; border-radius: 2px; }
        
        /* Table Styles & Responsive Table Container */
        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            margin-bottom: 8px;
        }
        .table-responsive::-webkit-scrollbar {
            height: 6px;
        }
        .table-responsive::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 4px;
        }
        .table-responsive::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }
        .table-responsive::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        .data-table { width: 100%; border-collapse: collapse; min-width: 600px; }
        .data-table th { text-align: left; padding: 10px 14px; border-bottom: 1px solid var(--border-color); font-size: 11px; font-weight: 600; color: var(--text-muted); white-space: nowrap; }
        .data-table td { padding: 12px 14px; border-bottom: 1px solid var(--border-color); font-size: 12px; color: var(--text-dark); white-space: nowrap; }
        
        .empty-row { text-align: center; padding: 40px !important; color: var(--text-muted); font-size: 13px; border-bottom: none !important; white-space: normal !important; }
        
        .select-filter { padding: 8px 12px; border: 1px solid var(--border-color); border-radius: 8px; font-size: 13px; color: var(--text-dark); outline: none; background: white; cursor: pointer; }

        @media (max-width: 1200px) {
            .grid-two-col,
            .grid-two-equal {
                grid-template-columns: 1fr !important;
            }
        }

        /* Modal Styles */
        .modal-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            justify-content: center; align-items: center;
            z-index: 1000;
        }
        .modal-content {
            background: white; border-radius: 12px; width: 500px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            display: flex; flex-direction: column; overflow: hidden;
        }
        .modal-header {
            padding: 20px 24px; border-bottom: 1px solid var(--border-color);
            display: flex; justify-content: space-between; align-items: center;
        }
        .modal-header h2 { font-size: 16px; font-weight: 600; margin-bottom: 4px; }
        .modal-header p { font-size: 12px; color: var(--text-muted); }
        .close-btn { font-size: 20px; color: var(--text-muted); cursor: pointer; }
        .modal-body { padding: 24px; }
        .form-group { margin-bottom: 16px; }
        .form-label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 8px; }
        .form-control { width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 8px; font-size: 13px; outline: none; }
        .form-control:focus { border-color: var(--primary); }
        
        .action-btn { background: none; border: none; cursor: pointer; color: var(--text-muted); transition: 0.2s; font-size: 14px; display: inline-flex; justify-content: center; align-items: center; width: 28px; height: 28px; border-radius: 4px; }
        .action-btn:hover { background: var(--bg-light); color: var(--text-dark); }
        .action-btn.delete:hover { background: rgba(241, 65, 108, 0.1); color: var(--danger); }
        
        .chart-tooltip { position: absolute; left: 48%; top: 40%; background: white; border: 1px solid var(--border-color); border-radius: 12px; padding: 16px; box-shadow: 0 5px 20px rgba(0,0,0,0.08); z-index: 10; display: none; flex-direction: column; gap: 10px; font-size: 12px; pointer-events: none; }
        .chart-tooltip-title { font-weight: 600; color: var(--text-dark); margin-bottom: 2px; }
        .chart-interactive-area { position: absolute; top: 0; left: 0; right: 0; bottom: 0; z-index: 5; cursor: pointer; }
        .chart-interactive-area:hover ~ .chart-tooltip { display: flex; }
        
        /* Toasts */
        .toast-container { position: fixed; top: 72px; right: 20px; z-index: 9999; display: flex; flex-direction: column; gap: 10px; }
        .toast { background: white; border-left: 4px solid var(--success); padding: 12px 20px; border-radius: 4px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); font-size: 13px; font-weight: 500; display: flex; align-items: center; gap: 12px; animation: slideIn 0.3s ease; }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }

        /* Flatpickr Custom Theme */
        .flatpickr-calendar { box-shadow: 0 10px 40px rgba(0,0,0,0.1) !important; border: 1px solid var(--border-color) !important; border-radius: 12px !important; padding: 10px !important; }
        .flatpickr-day.selected, .flatpickr-day.startRange, .flatpickr-day.endRange, .flatpickr-day.selected.inRange, .flatpickr-day.startRange.inRange, .flatpickr-day.endRange.inRange, .flatpickr-day.selected:focus, .flatpickr-day.startRange:focus, .flatpickr-day.endRange:focus, .flatpickr-day.selected:hover, .flatpickr-day.startRange:hover, .flatpickr-day.endRange:hover, .flatpickr-day.selected.prevMonthDay, .flatpickr-day.startRange.prevMonthDay, .flatpickr-day.endRange.prevMonthDay, .flatpickr-day.selected.nextMonthDay, .flatpickr-day.startRange.nextMonthDay, .flatpickr-day.endRange.nextMonthDay { background: var(--primary) !important; border-color: var(--primary) !important; }
        .flatpickr-day.inRange, .flatpickr-day.prevMonthDay.inRange, .flatpickr-day.nextMonthDay.inRange, .flatpickr-day.today.inRange, .flatpickr-day.prevMonthDay.today.inRange, .flatpickr-day.nextMonthDay.today.inRange, .flatpickr-day:hover, .flatpickr-day.prevMonthDay:hover, .flatpickr-day.nextMonthDay:hover, .flatpickr-day:focus, .flatpickr-day.prevMonthDay:focus, .flatpickr-day.nextMonthDay:focus { background: rgba(107,92,216,0.1) !important; border-color: transparent !important; }
        
        .flatpickr-footer { display: flex; justify-content: space-between; align-items: center; padding: 12px 10px 4px; border-top: 1px solid var(--border-color); margin-top: 8px; }
        .flatpickr-footer-text { font-size: 12px; color: var(--text-muted); }
        .flatpickr-footer-btns { display: flex; gap: 8px; align-items: center; }
        .flatpickr-btn-reset { background: none; border: none; color: var(--text-dark); font-size: 13px; font-weight: 500; cursor: pointer; padding: 4px 8px; }
        .flatpickr-btn-apply { background: var(--primary); color: white; border: none; border-radius: 20px; font-size: 13px; font-weight: 500; padding: 6px 16px; cursor: pointer; }


        /* Responsive Mobile Layout */
        @media (max-width: 768px) {
            .sidebar {
                width: 100% !important;
                height: 64px !important;
                position: fixed;
                top: 72px; /* Height of topbar */
                left: 0;
                z-index: 90;
                background: white;
                border-bottom: 1px solid var(--border-color);
                box-shadow: 0 4px 12px rgba(0,0,0,0.03);
            }
            .sidebar-header { display: none; }
            
            .nav-menu {
                display: flex;
                flex-direction: row;
                overflow-x: auto;
                padding: 10px 16px;
                gap: 8px;
                -webkit-overflow-scrolling: touch;
                height: 64px;
                align-items: center;
            }
                        .nav-menu::-webkit-scrollbar { 
                height: 4px; /* Scrollbar horizontal yang tipis */
                display: block;
            }
            .nav-menu::-webkit-scrollbar-track {
                background: transparent;
            }
            .nav-menu::-webkit-scrollbar-thumb {
                background: #d1d5db;
                border-radius: 4px;
            }
            .nav-menu::-webkit-scrollbar-thumb:hover {
                background: #9ca3af;
            }
            
            .nav-item {
                padding: 8px 16px;
                background: transparent;
                color: var(--text-muted);
                border-radius: 30px;
                margin: 0;
                font-size: 13px;
                font-weight: 600;
                white-space: nowrap;
            }
            .nav-item.active {
                background: var(--primary);
                color: white;
            }
            .nav-item:hover { color: var(--primary); background: transparent; }
            #btn-collapse, .nav-menu div[style*="margin-top: 30px"] { display: none !important; }
            
            .main-content {
                margin-left: 0 !important;
                padding: 160px 16px 24px 16px !important; /* Force padding */
            }
            
            .topbar {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                height: 72px;
                margin: 0 !important;
                padding: 0 16px !important;
                z-index: 100;
                display: flex;
                align-items: center;
                justify-content: space-between;
                background: white;
                border-bottom: 1px solid var(--border-color);
            }
            
            .page-title h1 { font-size: 16px; margin-bottom: 2px; }
            .page-title p { font-size: 11px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 150px; }
            .status-pill { padding: 4px 10px; font-size: 10px; }
            .user-info { display: none; } /* Hide user text, show only avatar */
            .avatar { width: 32px; height: 32px; font-size: 12px; }
            .top-actions { gap: 10px; }
            
            /* Grids */
            .settings-grid, .form-grid, .grid-stats, .grid-main, .mini-stats-grid { 
                grid-template-columns: 1fr !important; 
                gap: 16px; 
            }
            
            .card, .panel { padding: 16px; margin-bottom: 16px; }
            .card-header, .panel-header { flex-direction: column; gap: 12px; align-items: flex-start; margin-bottom: 16px; }
            .progress-steps { flex-direction: column; align-items: flex-start; gap: 16px; }
            .progress-line, .progress-line-active { display: none; }
            .step { flex-direction: row; text-align: left; padding: 0; }
            .step-text { text-align: left; }
            .qr-placeholder { width: 100%; max-width: 240px; }
            .alert-box { flex-direction: column; align-items: flex-start; gap: 12px; }

            /* UI-02 Mobile 375px: toast clears topbar & Custom Range calendar never clips viewport */
            .toast-container { top: 76px !important; left: 16px !important; right: 16px !important; z-index: 99999; }
            .flatpickr-calendar.open { left: 16px !important; right: 16px !important; width: auto !important; max-width: calc(100vw - 32px) !important; z-index: 10050 !important; box-sizing: border-box !important; }
            .flatpickr-months { justify-content: center; }
            .flatpickr-innerContainer, .flatpickr-rContainer, .flatpickr-days { width: 100% !important; max-width: 100% !important; }
            .dayContainer { width: 100% !important; min-width: 0 !important; max-width: 100% !important; }
            .flatpickr-day { max-width: none !important; }
            .flatpickr-footer { flex-wrap: wrap; gap: 8px; }
        }
    </style>
    <link rel="stylesheet" href="/css/responsive.css">
</head>
<body>

    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <div class="sidebar-logo-icon {{ (auth()->check() && auth()->user()->getEffectiveLogoUrl()) ? 'has-custom-logo' : '' }}">
                @if(auth()->check() && auth()->user()->getEffectiveLogoUrl())
                    <img class="sidebar-logo-img" src="{{ auth()->user()->getEffectiveLogoUrl() }}" alt="Logo">
                @else
                    <i class="fa-solid fa-heart"></i>
                @endif
            </div>
            <div class="sidebar-title">
                <h2>{{ auth()->check() ? (auth()->user()->getEffectiveOwner()->business_name ?: auth()->user()->getEffectiveOwner()->name) : 'PENAPICT' }}</h2>
                <p>{{ auth()->check() ? auth()->user()->getEffectiveTagline() : 'Elevate Your Moment Beyond Special' }}</p>
            </div>
        </div>
        
        @include('components.sidebar-nav')
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="topbar">
            <button class="mobile-menu-btn" style="display:none; background:none; border:none; font-size:20px; cursor:pointer; margin-right:16px; color:var(--text-dark);"><i class="fa-solid fa-bars"></i></button>
            <div class="page-title">
                <h1>Laporan Keuangan & Cash Flow</h1>
                <p>Pantau omset, pengeluaran, dan profit bisnis kamu</p>
            </div>
            
            <div class="top-actions">
                                @php
                    $currentUser = auth()->user() ?? \App\Models\User::first();
                    $isWaConnected = $currentUser && $currentUser->wa_status == 'connected' ? true : false;
                @endphp
                @if($isWaConnected)
                <div class="status-pill">
                    <div class="status-dot"></div>
                    WhatsApp Connected
                </div>
                @else
                <div class="status-pill" style="background-color: #f1f1f4; color: var(--text-muted); border-color: #e4e6ef;">
                    <div class="status-dot" style="background-color: var(--text-muted);"></div>
                    WhatsApp Disconnected
                </div>
                @endif
                
                <div class="profile-wrapper">
                    <div class="user-profile">
                        <div class="avatar">
                            {{ auth()->check() ? substr(auth()->user()->name, 0, 1) : 'P' }}
                        </div>
                        <div class="user-info">
                            <h4>{{ auth()->check() ? auth()->user()->name : 'Vendor' }} <i class="fa-solid fa-chevron-down" style="font-size: 10px; color: #a1a5b7; margin-left: 4px;"></i></h4>
                        </div>
                    </div>
                    <div class="profile-dropdown">
                        <div class="dropdown-header">{{ auth()->check() ? auth()->user()->name : 'Vendor' }}</div>
                        <a href="/settings" class="dropdown-item"><i class="fa-regular fa-user"></i> Profile</a>
                        <a href="/logout" class="dropdown-item text-danger"><i class="fa-solid fa-arrow-right-from-bracket"></i> Logout</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="filter-row">
            <div class="filter-tabs">
                <div class="filter-tab active" onclick="setFilter('Bulan Ini', this)">Bulan Ini</div>
                <div class="filter-tab" onclick="setFilter('Bulan Lalu', this)">Bulan Lalu</div>
                <div class="filter-tab" onclick="setFilter('30 Hari Terakhir', this)">30 Hari Terakhir</div>
                <div class="filter-tab" onclick="setFilter('Tahun Ini', this)">Tahun Ini</div>
            </div>
            <button class="btn btn-date" id="btn_custom_range_wrapper"><i class="fa-regular fa-calendar"></i> <span id="btn_custom_range">Custom Range</span></button>
        </div>
        
        <div class="filter-row" style="margin-bottom: 24px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
            <select id="filter_business_unit" class="select-filter" onchange="onBusinessUnitFilterChange()" style="height: 38px; border-radius: 8px; padding: 0 12px; font-weight: 600;">
                <option value="all">Semua Unit Usaha</option>
                <option value="PENAPICT">PENAPICT</option>
                <option value="Teras Studio">Teras Studio</option>
                <option value="PENAPICT Studio">PENAPICT Studio</option>
            </select>
            <button class="btn btn-outline" onclick="exportLaporanExcel()" style="font-weight: 600; display: inline-flex; align-items: center; gap: 8px;"><i class="fa-solid fa-file-excel" style="color: #10b981; font-size: 1.1rem;"></i> Export Excel (.xlsx)</button>
            <button class="btn btn-outline" onclick="exportPenaplusExcel()" style="font-weight: 600; display: inline-flex; align-items: center; gap: 8px; border-color: #10b981; color: #047857;"><i class="fa-solid fa-table" style="color: #10b981;"></i> Export PENAPLUS (.xlsx)</button>
            <button class="btn btn-outline" onclick="exportPenaplusCsv()" style="font-weight: 600; display: inline-flex; align-items: center; gap: 8px; border-color: #3b82f6; color: #1d4ed8;"><i class="fa-solid fa-file-csv" style="color: #3b82f6;"></i> Export PENAPLUS (.csv)</button>
            <button class="btn btn-outline" onclick="exportLaporanCsvFile()" style="font-weight: 600; display: inline-flex; align-items: center; gap: 8px;"><i class="fa-solid fa-file-csv" style="color: #3b82f6; font-size: 1.1rem;"></i> Export CSV (.csv)</button>
            <button class="btn btn-outline" onclick="openMasterModal()" style="font-weight: 600; display: inline-flex; align-items: center; gap: 8px;"><i class="fa-solid fa-sliders" style="color: #6366f1;"></i> Master Biaya &amp; Gaji</button>
            <button class="btn btn-primary" onclick="openExpenseModal()"><i class="fa-solid fa-plus"></i> Catat Pengeluaran Baru</button>
            @if(auth()->user()?->isOwner())
            <button class="btn btn-outline" id="btnResetSampleData" onclick="resetSampleDataPrompt()" style="display: none; font-weight: 600; align-items: center; gap: 8px; color: #ef4444; border-color: #fca5a5;">
                <i class="fa-solid fa-broom"></i> Bersihkan Data Sampel (<span id="sampleDataCountBadge">0</span>)
            </button>
            @endif
        </div>
        
        <div class="date-info">
            Menampilkan data: <strong id="report_period">27 September 2026 - 28 September 2026</strong>
        </div>

        <!-- Analytical Report Modules Navigation -->
        <div style="display: flex; gap: 10px; margin-bottom: 24px; overflow-x: auto; padding-bottom: 4px;">
            <button class="report-view-tab" id="tab_btn_overview" onclick="switchReportTab('overview')" style="padding: 10px 18px; border-radius: 10px; border: none; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; background: var(--primary); color: white; white-space: nowrap;">
                <i class="fa-solid fa-chart-pie"></i> Arus Kas &amp; Finansial
            </button>
            <button class="report-view-tab" id="tab_btn_team" onclick="switchReportTab('team')" style="padding: 10px 18px; border-radius: 10px; border: 1px solid #e2e8f0; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; background: white; color: var(--text-dark); white-space: nowrap;">
                <i class="fa-solid fa-users-gear"></i> 1. Tim &amp; Gaji (Kinerja Karyawan)
            </button>
            <button class="report-view-tab" id="tab_btn_packages" onclick="switchReportTab('packages')" style="padding: 10px 18px; border-radius: 10px; border: 1px solid #e2e8f0; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; background: white; color: var(--text-dark); white-space: nowrap;">
                <i class="fa-solid fa-camera"></i> 2. Paket &amp; Penjualan (Performa Produk)
            </button>
            <button class="report-view-tab" id="tab_btn_operations" onclick="switchReportTab('operations')" style="padding: 10px 18px; border-radius: 10px; border: 1px solid #e2e8f0; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; background: white; color: var(--text-dark); white-space: nowrap;">
                <i class="fa-solid fa-store"></i> 3. Keuangan &amp; Operasional Studio
            </button>
            <button class="report-view-tab" id="tab_btn_penaplus" onclick="switchReportTab('penaplus')" style="padding: 10px 18px; border-radius: 10px; border: 1px solid #e2e8f0; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; background: white; color: var(--text-dark); white-space: nowrap;">
                <i class="fa-solid fa-calculator"></i> 4. PENAPLUS (Setoran, Cetak &amp; Bagi Laba)
            </button>
        </div>

        <div id="panel_report_overview" style="width: 100%; min-width: 0; box-sizing: border-box;">
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-title">TOTAL OMSET</div>
                    <div class="stat-value" id="val_omset"><span style="font-size:14px;color:var(--text-muted);font-weight:500;"><i class="fa-solid fa-spinner fa-spin"></i> Memuat...</span></div>
                    <div class="stat-icon"><i class="fa-solid fa-wallet"></i></div>
                </div>
                <div class="stat-card green">
                    <div class="stat-title">UANG MASUK</div>
                    <div class="stat-value" id="val_masuk"><span style="font-size:14px;color:var(--text-muted);font-weight:500;"><i class="fa-solid fa-spinner fa-spin"></i> Memuat...</span></div>
                    <div class="stat-icon"><i class="fa-solid fa-arrow-trend-up"></i></div>
                </div>
                <div class="stat-card">
                    <div class="stat-title">SISA PIUTANG KLIEN</div>
                    <div class="stat-value" id="val_piutang"><span style="font-size:14px;color:var(--text-muted);font-weight:500;"><i class="fa-solid fa-spinner fa-spin"></i> Memuat...</span></div>
                    <div class="stat-icon"><i class="fa-solid fa-hand-holding-dollar"></i></div>
                </div>
                <div class="stat-card red">
                    <div class="stat-title">TOTAL PENGELUARAN</div>
                    <div class="stat-value" id="val_pengeluaran"><span style="font-size:14px;color:var(--text-muted);font-weight:500;"><i class="fa-solid fa-spinner fa-spin"></i> Memuat...</span></div>
                    <div class="stat-desc">Pengeluaran manual + biaya operasional + vendor (HPP)</div>
                    <div class="stat-icon"><i class="fa-solid fa-arrow-trend-down"></i></div>
                </div>
                <div class="stat-card green">
                    <div class="stat-title" title="Rumus: Nilai kontrak paket - biaya HPP & pengeluaran acara">LABA (NILAI KONTRAK) <i class="fa-regular fa-circle-question" style="font-size: 11px; color: #94a3b8; cursor: help;" title="Rumus: Nilai kontrak paket - biaya HPP & pengeluaran acara"></i></div>
                    <div class="stat-value" id="val_profit"><span style="font-size:14px;color:var(--text-muted);font-weight:500;"><i class="fa-solid fa-spinner fa-spin"></i> Memuat...</span></div>
                    <div class="stat-desc">Rumus: Nilai kontrak paket &minus; seluruh biaya HPP &amp; acara</div>
                    <div class="stat-icon"><i class="fa-solid fa-piggy-bank"></i></div>
                </div>
            </div>

        <div class="content-section">
            <div class="section-header">
                <div class="section-title">
                    <h3>Grafik Keuangan Bulanan</h3>
                    <p>Uang masuk vs pengeluaran vs kas bersih</p>
                </div>
                <div class="section-meta">Periode: 27 September 2026 - 28 September 2026</div>
            </div>
            
            <div class="chart-placeholder">
                <div class="y-axis" id="chart_y_axis">
                    <div>0jt -</div>
                    <div>0jt -</div>
                    <div>0jt -</div>
                    <div>0jt -</div>
                    <div>0jt -</div>
                </div>
                <div class="grid-line"></div>
                <div class="grid-line"></div>
                <div class="grid-line"></div>
                <div class="grid-line"></div>
                <div class="grid-line solid"></div>
                
                <div style="position: absolute; left: 40px; right: 0; bottom: 20px; top: 20px; display: flex; flex-direction: column; justify-content: flex-end; align-items: center;">
                    <div style="position: relative; width: 100%; height: 100%;">
                        <!-- Uang Masuk Line -->
                        <div id="chart_line_masuk" style="position: absolute; bottom: 0%; left: 10%; width: 40%; height: 2px; background: var(--success);"></div>
                        
                        <!-- Pengeluaran Bar -->
                        <div id="chart_bar_keluar" style="position: absolute; bottom: 0; left: 50%; width: 40%; height: 0%; background: #dc2626; border-radius: 4px 4px 0 0;"></div>
                        
                        <!-- Kas Bersih Line -->
                        <div id="chart_line_profit" style="position: absolute; bottom: 0%; left: 50%; width: 40%; height: 0px; border-top: 1px dashed #3b82f6;"></div>
                        <div id="chart_dot_profit" style="position: absolute; bottom: 0%; left: 50%; width: 8px; height: 8px; border-radius: 50%; border: 2px solid #3b82f6; background: white; transform: translate(-50%, 4px);"></div>
                    </div>
                    
                    <div class="chart-interactive-area"></div>
                    <div class="chart-tooltip" id="chart_tooltip">
                        <div class="chart-tooltip-title" id="tooltip_title">Okt 26</div>
                        <div style="color: var(--success);">Uang Masuk: <span id="tooltip_masuk">Rp 0</span></div>
                        <div style="color: #dc2626;">Pengeluaran: <span id="tooltip_keluar">Rp 0</span></div>
                        <div style="color: #3b82f6;" title="Rumus: Uang masuk aktual dikurangi total pengeluaran">Kas Bersih: <span id="tooltip_profit">Rp 0</span><div style="font-size: 10px; color: #64748b; font-weight: 400;">Rumus: Uang masuk &minus; pengeluaran</div></div>
                    </div>
                </div>
                
            </div>
            <div class="x-axis">Sep 26</div>
            
            <div class="chart-legend">
                <div class="legend-item">
                    <div class="legend-color" style="background: var(--success);"></div>
                    <span style="color: var(--success);">Uang Masuk</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color" style="background: var(--danger);"></div>
                    <span style="color: var(--danger);">Pengeluaran</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color" style="border: 2px solid #3b82f6; width: 14px; height: 4px; border-radius: 4px; background: white; position: relative;">
                        <div style="position: absolute; width: 4px; height: 4px; background: #3b82f6; border-radius: 50%; top: -2px; left: 3px;"></div>
                    </div>
                    <span style="color: #3b82f6; cursor: help;" title="Rumus: Uang masuk aktual dikurangi total pengeluaran">Kas Bersih <i class="fa-regular fa-circle-question" style="font-size: 11px;"></i></span>
                </div>
            </div>
        </div>

        <div class="content-section">
            <div class="section-header">
                <div class="section-title">
                    <h3>Riwayat Pengeluaran</h3>
                </div>
                <select class="select-filter" id="filter_kategori" onchange="calculateFinance()">
                    <option value="Semua Kategori">Semua Kategori</option>
                    <option value="Fee Tim">Fee Tim</option>
                    <option value="Sewa Alat">Sewa Alat</option>
                    <option value="Transport">Transport</option>
                    <option value="Akomodasi">Akomodasi</option>
                    <option value="Cetak & Album">Cetak & Album</option>
                    <option value="Marketing">Marketing</option>
                    <option value="Gaji">Gaji</option>
                    <option value="Operasional">Operasional</option>
                    <option value="Lainnya">Lainnya</option>
                </select>
            </div>
            
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Judul</th>
                            <th>Kategori</th>
                            <th>Acara</th>
                            <th>Nominal</th>
                        </tr>
                    </thead>
                    <tbody id="expense_table_body">
                        <tr>
                            <td colspan="5" class="empty-row">Belum ada pengeluaran pada periode ini.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="content-section">
            <div class="section-header">
                <div class="section-title">
                    <h3>Profitabilitas per Acara</h3>
                    <p>Performa keuangan tiap proyek booking</p>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Klien</th>
                            <th>Tanggal Acara</th>
                            <th>Paket</th>
                            <th>Harga Paket</th>
                            <th>Total Biaya</th>
                            <th>Profit Margin</th>
                        </tr>
                    </thead>
                    <tbody id="profit_table_body">
                        <tr>
                            <td colspan="6" class="empty-row">Belum ada booking untuk dihitung.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        </div> <!-- End panel_report_overview -->

        <!-- PANEL 1: LAPORAN TIM & GAJI (KINERJA KARYAWAN) -->
        <div id="panel_report_team" style="display: none; width: 100%; min-width: 0; box-sizing: border-box;">
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-title">TOTAL CREW &amp; TIM</div>
                    <div class="stat-value" id="stat_team_crew">0 Orang</div>
                    <div class="stat-desc">FG, VG, Editor, Cetak, Admin &amp; Marketing</div>
                    <div class="stat-icon"><i class="fa-solid fa-users"></i></div>
                </div>
                <div class="stat-card green">
                    <div class="stat-title">TOTAL GAJI &amp; KOMISI</div>
                    <div class="stat-value" id="stat_team_salary">Rp 0</div>
                    <div class="stat-desc">Gaji Pokok + Uang Jalan + Lembur + Bonus</div>
                    <div class="stat-icon"><i class="fa-solid fa-money-check-dollar"></i></div>
                </div>
                <div class="stat-card">
                    <div class="stat-title">RATA-RATA RATING KRU</div>
                    <div class="stat-value" id="stat_team_rating" style="color: #f59e0b;"><i class="fa-regular fa-star"></i> 0.0 <span style="font-size: 14px; color: var(--text-muted); font-weight: 500;">/ 5.0</span></div>
                    <div class="stat-desc">Dari ulasan kepuasan klien lapangan</div>
                    <div class="stat-icon"><i class="fa-regular fa-star"></i></div>
                </div>
                <div class="stat-card green">
                    <div class="stat-title">CLOSING MARKETING</div>
                    <div class="stat-value" id="stat_team_closing">0 Leads</div>
                    <div class="stat-desc">Closing dari leads WhatsApp &amp; Sales</div>
                    <div class="stat-icon"><i class="fa-solid fa-bullseye"></i></div>
                </div>
            </div>

            <!-- Rincian Pendapatan & Beban Kerja Kru -->
            <div class="content-section">
                <div class="section-header">
                    <div class="section-title">
                        <h3>1. Rincian Pendapatan &amp; Beban Kerja Kru</h3>
                        <p>Sumber resmi: HRIS Payroll (tampilan baca saja) &bull; Gaji diterbitkan otomatis masuk kategori &ldquo;Gaji&rdquo; di Pengeluaran &amp; Ekspor</p>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <a href="/hris" class="btn btn-primary" style="font-size: 12px; display: inline-flex; align-items: center; gap: 6px; text-decoration: none;">
                            <i class="fa-solid fa-up-right-from-square"></i> Kelola di HRIS Payroll
                        </a>
                        <button class="btn btn-outline" onclick="exportTeamPayrollCsv()" style="font-size: 12px; display: inline-flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-file-csv" style="color: #10b981;"></i> Ekspor Payroll (.csv)
                        </button>
                        <button class="btn btn-outline" onclick="printAllCrewRecap()" style="font-size: 12px; display: inline-flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-print"></i> Cetak Rekap Gaji Bulanan
                        </button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Nama Kru</th>
                                <th>Divisi</th>
                                <th style="text-align: center;">Beban Sesi (Event)</th>
                                <th style="text-align: right;">Gaji Pokok</th>
                                <th style="text-align: right;">Uang Jalan / Makan</th>
                                <th style="text-align: right;">Uang Lembur</th>
                                <th style="text-align: right;">Bonus / Fee Proyek</th>
                                <th style="text-align: right;">Total Gaji Bersih</th>
                                <th style="text-align: center; width: 120px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_team_crews">
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Kecepatan & Ketepatan Kerja Tim Editor & Cetak -->
            <div class="content-section">
                <div class="section-header">
                    <div class="section-title">
                        <h3>2. Kecepatan &amp; Kualitas Kerja Tim Editor &amp; Cetak</h3>
                        <p>Pemantauan Same Day Edit, Fast Edit, Deadline Cetak, dan Waktu Siap Diambil Klien</p>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button class="btn btn-primary" onclick="openOfficeEvalModal()" style="font-size: 12px;"><i class="fa-solid fa-plus"></i> Catat Evaluasi Kantor</button>
                        <a href="/api/office-evaluations/export/csv" class="btn btn-outline" style="font-size: 12px;"><i class="fa-solid fa-download"></i> Unduh CSV Evaluasi</a>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Editor</th>
                                <th>Staff Cetak</th>
                                <th>Layanan</th>
                                <th>Durasi Selesai</th>
                                <th>Ketepatan Waktu</th>
                                <th>Status Cetak &amp; Ambil</th>
                                <th style="text-align: right;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_office_evals">
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Kepuasan Klien Lapangan & Feedback Form -->
            <div class="grid-two-col" style="display: grid; grid-template-columns: 1fr 2fr; gap: 20px; margin-bottom: 24px;">
                <div class="content-section" style="margin-bottom: 0;">
                    <div class="section-title" style="margin-bottom: 16px;">
                        <h3>Penilaian Kepuasan Klien Lapangan</h3>
                        <p>Feedback langsung lewat Form Review 5-Bintang</p>
                    </div>
                    <div style="text-align: center; padding: 20px 0; border-bottom: 1px solid var(--border-color);">
                        <div style="font-size: 48px; font-weight: 800; color: #181c32;" id="score_client_reviews">0.0</div>
                        <div style="color: #f59e0b; font-size: 20px; margin: 4px 0;" id="score_client_stars">
                            <i class="fa-regular fa-star"></i><i class="fa-regular fa-star"></i><i class="fa-regular fa-star"></i><i class="fa-regular fa-star"></i><i class="fa-regular fa-star"></i>
                        </div>
                        <div style="font-size: 13px; color: var(--text-muted);" id="score_client_pct">Belum ada ulasan masuk</div>
                    </div>
                    <div style="padding-top: 16px;">
                        <div style="font-size: 12px; font-weight: 600; color: var(--text-muted); margin-bottom: 8px;">TAG PUJIAN POPULER:</div>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                            <span class="badge" style="background:#f0fdf4; color:#16a34a; border:1px solid #bbf7d0; padding:4px 8px; font-size:11px;">Ramah &amp; Sabar</span>
                            <span class="badge" style="background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; padding:4px 8px; font-size:11px;">Hasil Foto Keren</span>
                            <span class="badge" style="background:#fef3c7; color:#b45309; border:1px solid #fde68a; padding:4px 8px; font-size:11px;">Arahan Gaya Bagus</span>
                            <span class="badge" style="background:#f3e8ff; color:#7e22ce; border:1px solid #e9d5ff; padding:4px 8px; font-size:11px;">Tepat Waktu</span>
                        </div>
                    </div>
                </div>

                <div class="content-section" style="margin-bottom: 0;">
                    <div class="section-header">
                        <div class="section-title">
                            <h3>Ulasan Klien Terbaru untuk Kru</h3>
                            <p>Ulasan masuk dari form review publik</p>
                        </div>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <button class="btn btn-primary" onclick="openClientReviewModal()" style="font-size: 12px; display: inline-flex; align-items: center; gap: 6px;"><i class="fa-solid fa-plus"></i> Catat Ulasan Klien</button>
                            <a href="/review" target="_blank" class="btn btn-outline" style="font-size: 12px; display: inline-flex; align-items: center; gap: 6px;"><i class="fa-solid fa-arrow-up-right-from-square"></i> Buka Form Review (Sisi Klien)</a>
                            <button class="btn btn-outline" onclick="copyClientReviewLink()" style="font-size: 12px; display: inline-flex; align-items: center; gap: 6px;"><i class="fa-solid fa-copy"></i> Salin Link Review Klien</button>
                            <a href="/api/reviews/export/csv" class="btn btn-outline" style="font-size: 12px; display: inline-flex; align-items: center; gap: 6px;"><i class="fa-solid fa-download"></i> Unduh CSV Review</a>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Klien</th>
                                    <th>Kru Bertugas</th>
                                    <th>Rating</th>
                                    <th>Komentar Klien</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="tbody_client_reviews">
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Hasil Kerja Marketing -->
            <div class="content-section">
                <div class="section-header">
                    <div class="section-title">
                        <h3>3. Hasil Kerja Tim Marketing</h3>
                        <p>Pencapaian konversi leads prospek menjadi booking aktif</p>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Marketer / Channel</th>
                                <th>Total Leads Masuk</th>
                                <th>Booking Closing</th>
                                <th>Conversion Rate</th>
                                <th>Total Omset Dihasilkan</th>
                                <th>Fee / Komisi</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_team_marketing">
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- PANEL 2: LAPORAN PAKET FOTO & PENJUALAN (PERFORMA PRODUK) -->
        <div id="panel_report_packages" style="display: none; width: 100%; min-width: 0; box-sizing: border-box;">
            <div class="stats-grid">
                <div class="stat-card green">
                    <div class="stat-title">PAKET PALING LAKU</div>
                    <div class="stat-value" id="stat_pkg_most_popular" style="font-size: 18px;">-</div>
                    <div class="stat-desc" id="stat_pkg_most_popular_desc">Volume booking tertinggi dalam sistem</div>
                    <div class="stat-icon"><i class="fa-solid fa-trophy"></i></div>
                </div>
                <div class="stat-card green">
                    <div class="stat-title">PAKET PALING UNTUNG</div>
                    <div class="stat-value" id="stat_pkg_most_profitable" style="font-size: 18px;">-</div>
                    <div class="stat-desc" id="stat_pkg_most_profitable_desc">Margin keuntungan &amp; laba bersih tertinggi</div>
                    <div class="stat-icon"><i class="fa-solid fa-chart-line"></i></div>
                </div>
                <div class="stat-card red">
                    <div class="stat-title">PAKET KURANG LAKU</div>
                    <div class="stat-value" id="stat_pkg_least_popular" style="font-size: 18px;">-</div>
                    <div class="stat-desc" id="stat_pkg_least_popular_desc">Peminat rendah (Evaluasi harga / jadikan bonus)</div>
                    <div class="stat-icon"><i class="fa-solid fa-triangle-exclamation"></i></div>
                </div>
                <div class="stat-card">
                    <div class="stat-title">ADD-ON TERLARIS</div>
                    <div class="stat-value" id="stat_pkg_top_addon" style="font-size: 18px;">-</div>
                    <div class="stat-desc" id="stat_pkg_top_addon_desc">Produk tambahan paling sering dipesan klien</div>
                    <div class="stat-icon"><i class="fa-solid fa-layer-group"></i></div>
                </div>
            </div>

            <!-- Tabel Analisis Performa Paket -->
            <div class="content-section">
                <div class="section-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <div class="section-title">
                        <h3>Analisis Penjualan &amp; Rincian Modal (HPP) Tiap Paket</h3>
                        <p>Evaluasi paket terlaris, paling menguntungkan, dan rincian biaya langsung (cetak, bingkai, album, honor kru)</p>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button class="btn btn-primary" onclick="openPackageModal()"><i class="fa-solid fa-plus"></i> + Tambah Paket &amp; HPP</button>
                        <button class="btn btn-outline" onclick="openAddonModal()"><i class="fa-solid fa-layer-group"></i> + Tambah Add-On</button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Nama Paket Foto</th>
                                <th>Kategori</th>
                                <th>Harga Jual</th>
                                <th>Rincian Modal HPP</th>
                                <th>Total HPP &amp; Biaya</th>
                                <th style="text-align: center;">Jumlah Terjual</th>
                                <th>Total Omset</th>
                                <th title="Rumus: Total omset paket dikurangi modal HPP & biaya acara">Laba (Nilai Kontrak)</th>
                                <th>Margin %</th>
                                <th>Evaluasi &amp; Rekomendasi</th>
                                <th style="text-align: center;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_packages_list">
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Produk Tambahan (Add-On) Terlaris -->
            <div class="content-section" style="margin-bottom: 24px; width: 100%; box-sizing: border-box;">
                <div class="section-header" style="margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <div class="section-title">
                        <h3>Produk Tambahan (Add-On) Terlaris</h3>
                        <p>Penghasil keuntungan tambahan di luar paket dasar (cetak, bingkai, album, dll)</p>
                    </div>
                    <button class="btn btn-outline" style="font-size: 12px; padding: 6px 14px;" onclick="openAddonModal()"><i class="fa-solid fa-plus"></i> + Tambah Add-On</button>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Item Add-On</th>
                                <th>Kategori</th>
                                <th>Harga Satuan</th>
                                <th>Modal HPP</th>
                                <th style="text-align: center;">Terjual</th>
                                <th>Total Revenue</th>
                                <th>Profit</th>
                                <th style="text-align: center;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_addons_list">
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tren Penjualan & Pola Musiman -->
            <div class="content-section" style="margin-bottom: 24px; width: 100%; box-sizing: border-box;">
                <div class="section-title" style="margin-bottom: 16px;">
                    <h3>Tren Penjualan &amp; Pola Musiman</h3>
                    <p>Antisipasi periode ramai (peak) vs periode sepi (low) dihitung dinamis dari tanggal acara booking</p>
                </div>
                <div id="container_seasonal_trends">
                </div>
            </div>
        </div>

        <!-- PANEL 3: LAPORAN KEUANGAN & OPERASIONAL STUDIO -->
        <div id="panel_report_operations" style="display: none; width: 100%; min-width: 0; box-sizing: border-box;">
            <!-- Top Stat Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-title">UTILISASI JADWAL STUDIO</div>
                    <div class="stat-value" id="stat_ops_utilization">0%</div>
                    <div class="stat-desc" id="stat_ops_utilization_desc">0 sesi terisi dari kuota</div>
                    <button type="button" class="btn btn-outline" onclick="openOpsSettingsModal()" style="font-size: 11px; padding: 4px 10px; margin-top: 8px; border-radius: 6px; display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                        <i class="fa-solid fa-sliders"></i> Atur Kuota &amp; Jam
                    </button>
                    <div class="stat-icon"><i class="fa-solid fa-clock"></i></div>
                </div>
                <div class="stat-card green">
                    <div class="stat-title">HARI TERAMAI</div>
                    <div class="stat-value" id="stat_ops_busiest_day" style="font-size: 20px;">-</div>
                    <div class="stat-desc" id="stat_ops_busiest_day_desc">Belum ada booking</div>
                    <div class="stat-icon"><i class="fa-solid fa-calendar-week"></i></div>
                </div>
                <div class="stat-card red">
                    <div class="stat-title">SISA PIUTANG TERTUNDA</div>
                    <div class="stat-value" id="stat_unpaid_receivables">Rp 0</div>
                    <div class="stat-desc" id="stat_unpaid_receivables_desc">Klien yang belum melunasi sisa tagihan</div>
                    <div class="stat-icon"><i class="fa-solid fa-hand-holding-dollar"></i></div>
                </div>
                <div class="stat-card">
                    <div class="stat-title">LEAD SOURCE TERBESAR</div>
                    <div class="stat-value" id="stat_ops_top_lead_source" style="font-size: 20px;">-</div>
                    <div class="stat-desc" id="stat_ops_top_lead_source_desc">Belum ada data sumber klien</div>
                    <div class="stat-icon"><i class="fa-solid fa-bullhorn"></i></div>
                </div>
            </div>

            <!-- Ringkasan Arus Kas Masuk & Keluar (Cash Flow Studio) -->
            <div class="content-section" style="margin-bottom: 24px; border-left: 4px solid var(--primary);">
                <div class="section-title" style="margin-bottom: 16px;">
                    <h3>Arus Kas Studio (Cash Flow Overview)</h3>
                    <p>Total pendapatan kotor, uang masuk aktual, beban operasional bulanan, dan sisa laba bersih kas</p>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px;">
                        <div style="font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase;">Total Nilai Kontrak (Omset)</div>
                        <div style="font-size: 18px; font-weight: 700; color: #0f172a; margin-top: 4px;" id="cf_gross_revenue">Rp 0</div>
                        <div style="font-size: 11px; color: #64748b; margin-top: 2px;">Akumulasi seluruh paket acara</div>
                    </div>
                    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 14px 16px;">
                        <div style="font-size: 11px; font-weight: 600; color: #166534; text-transform: uppercase;">Uang Masuk Kas Riil (Inflow)</div>
                        <div style="font-size: 18px; font-weight: 700; color: #15803d; margin-top: 4px;" id="cf_cash_inflow">Rp 0</div>
                        <div style="font-size: 11px; color: #166534; margin-top: 2px;">DP &amp; pembayaran yang sudah diterima</div>
                    </div>
                    <div style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: 14px 16px;">
                        <div style="font-size: 11px; font-weight: 600; color: #991b1b; text-transform: uppercase;">Total Biaya &amp; Beban (Outflow)</div>
                        <div style="font-size: 18px; font-weight: 700; color: #dc2626; margin-top: 4px;" id="cf_total_outflow">Rp 0</div>
                        <div style="font-size: 11px; color: #991b1b; margin-top: 2px;">Operasional bulanan &amp; beban studio</div>
                    </div>
                    <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 14px 16px;" title="Rumus: Uang masuk aktual dikurangi total pengeluaran">
                        <div style="font-size: 11px; font-weight: 600; color: #1e40af; text-transform: uppercase;">Kas Bersih (Net Cash)</div>
                        <div style="font-size: 18px; font-weight: 700; color: #2563eb; margin-top: 4px;" id="cf_net_cash_flow">Rp 0</div>
                        <div style="font-size: 11px; color: #1e40af; margin-top: 2px;">Uang masuk aktual &minus; total pengeluaran</div>
                    </div>
                </div>
            </div>

            <!-- Jam Operasional & Utilisasi Studio + Asal Kedatangan Klien -->
            <div class="grid-two-equal" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 20px; margin-bottom: 24px; width: 100%; box-sizing: border-box;">
                <!-- Jam & Hari Teramai Studio -->
                <div class="content-section" style="margin-bottom: 0; min-width: 0; box-sizing: border-box;">
                    <div class="section-title" style="margin-bottom: 16px;">
                        <h3>Hari &amp; Jam Teramai Studio</h3>
                        <p>Analisis jadwal paling sibuk untuk optimasi penugasan kru &amp; promosi di jam sepi</p>
                    </div>

                    <div style="margin-bottom: 16px;">
                        <h4 style="font-size: 12px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 10px;">
                            <i class="fa-solid fa-calendar-day" style="color: var(--primary);"></i> Beban Booking Hari (Senin - Minggu)
                        </h4>
                        <div id="container_busiest_days">
                            <!-- Populated dynamically -->
                        </div>
                    </div>

                    <div style="margin-bottom: 16px;">
                        <h4 style="font-size: 12px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 10px;">
                            <i class="fa-solid fa-clock" style="color: var(--primary);"></i> Distribusi Slot Jam Sesi
                        </h4>
                        <div id="container_busiest_slots">
                            <!-- Populated dynamically -->
                        </div>
                    </div>

                    <div id="container_busiest_tips">
                        <!-- Populated dynamically -->
                    </div>
                </div>

                <!-- Asal Kedatangan Klien (Lead Sources) -->
                <div class="content-section" style="margin-bottom: 0; min-width: 0; box-sizing: border-box;">
                    <div class="section-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px;">
                        <div class="section-title">
                            <h3>Asal Kedatangan Klien (Lead Sources)</h3>
                            <p>Channel pemasaran yang paling banyak mendatangkan klien ke studio</p>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Sumber Pemasaran</th>
                                    <th style="text-align: center;">Jumlah Klien</th>
                                    <th style="text-align: center;">Closing %</th>
                                    <th>Kontribusi Omset</th>
                                    <th style="text-align: center;">Pangsa %</th>
                                </tr>
                            </thead>
                            <tbody id="tbody_lead_sources">
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Arus Kas & Sisa Tagihan Piutang Klien -->
            <div class="content-section">
                <div class="section-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                    <div class="section-title">
                        <h3>Sisa Tagihan Klien (Piutang Usaha)</h3>
                        <p>Daftar klien yang belum melunasi pembayaran sebelum atau sesudah acara, lengkap dengan reminder WhatsApp dan opsi catat pelunasan</p>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Klien</th>
                                <th>Tanggal Acara</th>
                                <th>Paket Booking</th>
                                <th>Asal Klien</th>
                                <th>Total Nilai</th>
                                <th>Sudah Dibayar</th>
                                <th>Sisa Piutang</th>
                                <th title="Dihitung dari tanggal acara dikurangi batas H pelunasan di Aturan Bisnis Settings">Jatuh Tempo Pelunasan</th>
                                <th style="text-align: center;">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_unpaid_clients">
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 4: PENAPLUS (Setoran, Cetak, Tarif Kru & Pembagian Laba) -->
        <div id="panel_report_penaplus" style="display: none; width: 100%; min-width: 0; box-sizing: border-box;">
            <div class="stats-grid" style="margin-bottom: 20px;">
                <div class="stat-card">
                    <div class="stat-title">OMZET (HARGA PAKET)</div>
                    <div class="stat-value" id="pp_omzet">Rp 0</div>
                    <div class="stat-desc" id="pp_client_count">0 Klien · Extras tidak masuk omzet</div>
                </div>
                <div class="stat-card red">
                    <div class="stat-title">TOTAL HPP KLIEN</div>
                    <div class="stat-value" id="pp_hpp">Rp 0</div>
                    <div class="stat-desc">Biaya langsung per klien</div>
                </div>
                <div class="stat-card green">
                    <div class="stat-title">LABA BERSIH</div>
                    <div class="stat-value" id="pp_laba">Rp 0</div>
                    <div class="stat-desc" id="pp_margin">Margin 0%</div>
                </div>
                <div class="stat-card">
                    <div class="stat-title">EXTRAS (MASUK SETORAN)</div>
                    <div class="stat-value" id="pp_extras">Rp 0</div>
                    <div class="stat-desc">Uang tambahan dari klien</div>
                </div>
                <div class="stat-card green">
                    <div class="stat-title">JUMLAH SETORAN FIX</div>
                    <div class="stat-value" id="pp_setoran_fix">Rp 0</div>
                    <div class="stat-desc" id="pp_setoran_plus_saldo">Termasuk sisa saldo cetak: Rp 0</div>
                </div>
            </div>

            <div class="grid-two-equal" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px; margin-bottom: 20px;">
                <!-- Form Setoran, Kasbon & Saldo Cetak -->
                <div class="content-section" style="margin-bottom: 0;">
                    <div class="section-title" style="margin-bottom: 14px;">
                        <h3>Setoran Owner, Kasbon &amp; Saldo Cetak/Frame</h3>
                        <p>Atur saldo awal, saldo cetak &amp; frame, kasbon owner, serta koreksi tagihan manual</p>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                        <div>
                            <label class="form-label" style="font-size: 12px;">Saldo Awal (Rp)</label>
                            <input type="number" id="pp_inp_saldo_awal" class="form-control" value="0">
                        </div>
                        <div>
                            <label class="form-label" style="font-size: 12px;">Saldo Cetak &amp; Frame dari Owner (Rp)</label>
                            <input type="number" id="pp_inp_saldo_cetak" class="form-control" value="0">
                        </div>
                        <div>
                            <label class="form-label" style="font-size: 12px;">Potongan Kasbon Owner (Rp)</label>
                            <input type="number" id="pp_inp_kasbon" class="form-control" value="0" min="0">
                        </div>
                        <div>
                            <label class="form-label" style="font-size: 12px;">Album Magnetik Setoran (Opsional)</label>
                            <input type="number" id="pp_inp_album_mag" class="form-control" placeholder="Otomatis dari HPP Album">
                        </div>
                        <div>
                            <label class="form-label" style="font-size: 12px;">Koreksi Tagihan Cetak (Opsional)</label>
                            <input type="number" id="pp_inp_kor_cetak" class="form-control" placeholder="Otomatis dari HPP Cetak">
                        </div>
                        <div>
                            <label class="form-label" style="font-size: 12px;">Koreksi Tagihan Frame (Opsional)</label>
                            <input type="number" id="pp_inp_kor_frame" class="form-control" placeholder="Otomatis dari HPP Frame">
                        </div>
                    </div>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; font-size: 12px; margin-bottom: 12px; display: grid; grid-template-columns: 1fr 1fr; gap: 6px;">
                        <div>Tagihan Cetak: <strong id="pp_tagihan_cetak">Rp 0</strong></div>
                        <div>Tagihan Frame: <strong id="pp_tagihan_frame">Rp 0</strong></div>
                        <div>Sisa Saldo Cetak: <strong id="pp_sisa_saldo">Rp 0</strong></div>
                        <div>Setoran + Sisa Saldo: <strong id="pp_setoran_final">Rp 0</strong></div>
                    </div>
                    <button type="button" class="btn btn-primary" onclick="savePenaplusSettlement()" style="width: 100%;"><i class="fa-regular fa-floppy-disk"></i> Simpan Setoran, Kasbon &amp; Saldo Cetak</button>
                </div>

                <!-- Pembagian Laba -->
                <div class="content-section" style="margin-bottom: 0;">
                    <div class="section-title" style="margin-bottom: 14px;">
                        <h3>Pembagian Laba</h3>
                        <p>Perhitungan otomatis insentif &amp; bagi hasil dari Laba Bersih</p>
                    </div>
                    <div class="table-responsive" style="margin-bottom: 12px;">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Nama Pembagian</th>
                                    <th>Penerima</th>
                                    <th style="text-align: center;">Persen (%)</th>
                                    <th style="text-align: right;">Nominal (Rp)</th>
                                </tr>
                            </thead>
                            <tbody id="tbody_pp_profit_sharing"></tbody>
                        </table>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 700; padding: 10px 12px; background: #f0fdf4; border-radius: 8px; color: #166534;">
                        <span>Laba Bersih Akhir (Setelah Bagi Hasil)</span>
                        <span id="pp_laba_akhir">Rp 0</span>
                    </div>
                </div>
            </div>

            <div class="grid-two-equal" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px; margin-bottom: 20px;">
                <!-- DB Tarif Fee Kru -->
                <div class="content-section" style="margin-bottom: 0;">
                    <div class="section-title" style="margin-bottom: 12px;">
                        <h3>Tarif Fee Standar Kru (Penugasan Kru)</h3>
                        <p>Otomatis mengisi tarif saat menugaskan kru di modal Booking</p>
                    </div>
                    <div style="display: grid; grid-template-columns: 1.2fr 1.2fr 1fr auto; gap: 8px; margin-bottom: 12px;">
                        <input type="text" id="pp_tariff_name" class="form-control" placeholder="Nama Kru (mis. Itah)">
                        <select id="pp_tariff_role" class="form-control">
                            <option value="Fotografer">Fotografer</option>
                            <option value="Sinematografer">Sinematografer</option>
                            <option value="Liputan Video">Liputan Video</option>
                            <option value="Wedding Content Creator">Wedding Content Creator</option>
                        </select>
                        <input type="number" id="pp_tariff_fee" class="form-control" placeholder="Tarif (Rp)" min="0">
                        <button type="button" class="btn btn-primary" onclick="saveCrewTariff()">Tambah</button>
                    </div>
                    <div class="table-responsive" style="max-height: 220px; overflow-y: auto;">
                        <table class="data-table">
                            <thead><tr><th>Kru</th><th>Peran</th><th style="text-align: right;">Tarif Standar</th><th></th></tr></thead>
                            <tbody id="tbody_pp_tariffs"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Harga Cetak per Bulan -->
                <div class="content-section" style="margin-bottom: 0;">
                    <div class="section-title" style="margin-bottom: 12px;">
                        <h3>Master Harga Cetak &amp; Frame per Bulan</h3>
                        <p>Menghitung otomatis HPP cetak 4R, Jumbo &amp; Tagihan Cetak dari komposisi paket</p>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; margin-bottom: 12px;">
                        <div><label class="form-label" style="font-size: 11px;">4R / lembar</label><input type="number" id="pc_4r" class="form-control" value="1200"></div>
                        <div><label class="form-label" style="font-size: 11px;">Cetak 10R</label><input type="number" id="pc_10r" class="form-control" value="8500"></div>
                        <div><label class="form-label" style="font-size: 11px;">Wedding Book</label><input type="number" id="pc_wb" class="form-control" value="395000"></div>
                        <div><label class="form-label" style="font-size: 11px;">Cetak 12R Jumbo</label><input type="number" id="pc_12c" class="form-control" value="24000"></div>
                        <div><label class="form-label" style="font-size: 11px;">Frame 12R Jumbo</label><input type="number" id="pc_12f" class="form-control" value="48000"></div>
                        <div><label class="form-label" style="font-size: 11px;">Cetak 16R</label><input type="number" id="pc_16c" class="form-control" value="50000"></div>
                        <div><label class="form-label" style="font-size: 11px;">Frame 16R</label><input type="number" id="pc_16f" class="form-control" value="65000"></div>
                        <div><label class="form-label" style="font-size: 11px;">Cetak 20R</label><input type="number" id="pc_20c" class="form-control" value="0"></div>
                        <div><label class="form-label" style="font-size: 11px;">Frame 20R</label><input type="number" id="pc_20f" class="form-control" value="0"></div>
                    </div>
                    <button type="button" class="btn btn-outline" onclick="savePrintConfig()" style="width: 100%; border-color: #2563eb; color: #2563eb;"><i class="fa-regular fa-floppy-disk"></i> Simpan Harga Cetak Bulan Ini</button>
                </div>
            </div>
        </div>
    </div> <!-- End main-content -->

    <!-- Catat Pengeluaran Baru Modal -->
    <div class="modal-overlay" id="expenseModal">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 id="modal_title" style="font-size: 18px; font-weight: 600; margin-bottom: 4px;">Catat Pengeluaran Baru</h2>
                    <p style="font-size: 13px; color: var(--text-muted); margin: 0;">Catat biaya operasional agar profit per acara terhitung otomatis.</p>
                </div>
                <button onclick="closeExpenseModal()" style="background: none; border: none; font-size: 20px; color: var(--text-muted); cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="exp_id" value="">
                <div class="form-group">
                    <label class="form-label">Acara (opsional)</label>
                    <select id="exp_acara" class="form-control">
                        <option value="">— Pengeluaran umum —</option>
                    </select>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label class="form-label">Kategori</label>
                        <select id="exp_kategori" class="form-control">
                            <option>Fee Tim</option>
                            <option>Sewa Alat</option>
                            <option>Transport</option>
                            <option>Akomodasi</option>
                            <option>Cetak & Album</option>
                            <option>Marketing</option>
                            <option>Operasional</option>
                            <option>Lainnya</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Tanggal</label>
                        <input type="date" id="exp_tanggal" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Judul Pengeluaran</label>
                    <input type="text" id="exp_judul" class="form-control" placeholder="Fee fotografer, sewa lensa, transport...">
                </div>

                <div class="form-group">
                    <label class="form-label">Nominal (Rp)</label>
                    <input type="text" id="exp_nominal" class="form-control" placeholder="0" oninput="formatRupiahInput(this)" onblur="if(!this.value.trim()) this.value = '0';" onfocus="if(this.value === '0') this.select();">
                </div>

                <div class="form-group" style="margin-bottom: 24px;">
                    <label class="form-label">Catatan</label>
                    <textarea id="exp_catatan" class="form-control" rows="3" placeholder=""></textarea>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 12px;">
                    <button class="btn btn-outline" onclick="closeExpenseModal()">Batal</button>
                    <button class="btn btn-primary" onclick="saveExpense()">Simpan</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Evaluasi Kerja Kantor -->
    <div class="modal-overlay" id="officeEvalModal" style="display: none; align-items: center; justify-content: center; z-index: 1060;">
        <div class="modal-content" style="max-width: 600px; width: 95%; max-height: 90vh; overflow-y: auto; background: white; border-radius: 12px; padding: 24px;">
            <div class="modal-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
                <div>
                    <h2 style="font-size: 18px; font-weight: 600; margin-bottom: 4px;">Catat Penilaian Kerja Kantor</h2>
                    <p style="font-size: 13px; color: var(--text-muted); margin: 0;">Monitoring Same Day Edit, Fast Edit, Deadline Cetak &amp; Ready to Pick Up</p>
                </div>
                <button onclick="closeOfficeEvalModal()" style="background: none; border: none; font-size: 20px; color: var(--text-muted); cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="oe_id" value="">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Nama Editor</label>
                        <input type="text" id="oe_editor_name" class="form-control" placeholder="Faris, Bagus, Fauzan...">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Staff Produksi / Cetak</label>
                        <input type="text" id="oe_prod_staff" class="form-control" placeholder="Angga...">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Tipe Layanan Edit</label>
                        <select id="oe_service_type" class="form-control">
                            <option>Same Day Edit</option>
                            <option>Fast Edit 24 Jam</option>
                            <option>Fast Edit 3 Hari</option>
                            <option>Normal</option>
                            <option>Rush</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Status Ketepatan Waktu</label>
                        <select id="oe_edit_status" class="form-control">
                            <option>On Time</option>
                            <option>Ahead of Schedule</option>
                            <option>Delayed</option>
                        </select>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Durasi Jam Selesai</label>
                        <input type="number" step="0.5" id="oe_completion_hours" class="form-control" placeholder="Contoh: 3.5">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Skor Kualitas (1 - 5)</label>
                        <select id="oe_quality_score" class="form-control">
                            <option value="5">5 Bintang (Sempurna)</option>
                            <option value="4">4 Bintang (Bagus)</option>
                            <option value="3">3 Bintang (Cukup)</option>
                            <option value="2">2 Bintang (Kurang)</option>
                            <option value="1">1 Bintang (Revisi Banyak)</option>
                        </select>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Deadline Cetak Album/Box</label>
                        <input type="date" id="oe_print_deadline" class="form-control">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Tanggal Siap Diambil (Ready)</label>
                        <input type="date" id="oe_ready_pickup" class="form-control">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label">Status Cetak &amp; Pengambilan</label>
                    <select id="oe_print_status" class="form-control">
                        <option>Ready to Pick Up</option>
                        <option>On Schedule</option>
                        <option>In Printing Process</option>
                        <option>Picked Up by Client</option>
                        <option>Delayed</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label class="form-label">Catatan / Evaluasi</label>
                    <textarea id="oe_notes" class="form-control" rows="2" placeholder="Catatan kualitas render, revisi klien, kelengkapan cetak..."></textarea>
                </div>

                <div style="display: flex; gap: 10px; justify-content: flex-end; border-top: 1px solid #e2e8f0; padding-top: 14px;">
                    <button type="button" class="btn btn-outline" onclick="closeOfficeEvalModal()">Batal</button>
                    <button type="button" class="btn btn-primary" onclick="saveOfficeEvaluation()"><i class="fa-regular fa-floppy-disk"></i> Simpan Penilaian</button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL SLIP GAJI GENERATOR -->
    <div class="modal-overlay" id="crewSlipModal" style="display: none; align-items: center; justify-content: center; z-index: 1070;">
        <div class="modal-content" style="max-width: 580px; width: 95%; max-height: 90vh; overflow-y: auto; background: white; border-radius: 16px; padding: 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.2);">
            <div class="modal-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px; border-bottom: 2px solid #f1f5f9; padding-bottom: 14px;">
                <div>
                    <span style="font-size: 10px; font-weight: 800; background: var(--sidebar-active-bg); color: var(--primary); padding: 3px 8px; border-radius: 6px; letter-spacing: 1px;">SLIP GAJI GENERATOR</span>
                    <h2 style="font-size: 20px; font-weight: 700; margin: 6px 0 2px; color: #0f172a;" id="modal_slip_crew_name">Nama Karyawan</h2>
                    <p style="font-size: 12px; color: var(--text-muted); margin: 0;"><span id="modal_slip_crew_pos">Divisi</span> &bull; Periode: <span id="modal_slip_period">Bulan Berjalan</span></p>
                </div>
                <button onclick="closeCrewSlipModal()" style="background: none; border: none; font-size: 20px; color: var(--text-muted); cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>
            
            <div id="printableSlipArea" style="background: #ffffff; padding: 4px 0;">
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 18px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <div style="font-size: 11px; color: #64748b; font-weight: 600; text-transform: uppercase;">Beban Kerja Bulan Ini</div>
                        <div style="font-size: 18px; font-weight: 800; color: #0f172a;" id="modal_slip_sessions">0 Sesi Foto / Proyek</div>
                    </div>
                    <div style="text-align: right;">
                        <span class="badge" style="background: #dcfce7; color: #15803d; font-size: 12px; font-weight: 700; padding: 5px 12px; border-radius: 20px;">
                            <i class="fa-solid fa-circle-check"></i> Siap Dibayarkan
                        </span>
                    </div>
                </div>

                <div style="border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; margin-bottom: 16px;">
                    <div style="background: #f1f5f9; padding: 10px 16px; font-size: 12px; font-weight: 700; color: #475569; letter-spacing: 0.5px;">
                        RINCIAN KOMPONEN PENDAPATAN
                    </div>
                    <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                        <tbody>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 12px 16px; color: #334155;">Gaji Pokok / Standar</td>
                                <td style="padding: 12px 16px; text-align: right; font-weight: 600;" id="modal_slip_base">Rp 0</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 12px 16px; color: #334155;">Uang Makan &amp; Operasional Jalan</td>
                                <td style="padding: 12px 16px; text-align: right; font-weight: 600;" id="modal_slip_meal">Rp 0</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 12px 16px; color: #334155;">Uang Lembur (Overtime)</td>
                                <td style="padding: 12px 16px; text-align: right; font-weight: 600;" id="modal_slip_overtime">Rp 0</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 12px 16px; color: #10b981; font-weight: 600;">Bonus / Fee Per Proyek</td>
                                <td style="padding: 12px 16px; text-align: right; font-weight: 600; color: #10b981;" id="modal_slip_bonus">Rp 0</td>
                            </tr>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 10px 16px; color: #64748b; font-size: 12px;">Transfer ke Rekening</td>
                                <td style="padding: 10px 16px; text-align: right; font-weight: 600; font-size: 12px; color: #1e293b;" id="modal_slip_bank">-</td>
                            </tr>
                            <tr style="background: var(--sidebar-active-bg);">
                                <td style="padding: 14px 16px; font-size: 14px; font-weight: 700; color: #0f172a;">TOTAL GAJI BERSIH (TAKE HOME PAY)</td>
                                <td style="padding: 14px 16px; text-align: right; font-size: 18px; font-weight: 800; color: var(--primary);" id="modal_slip_total">Rp 0</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div style="font-size: 11px; color: #94a3b8; text-align: center; margin-bottom: 8px;">
                    Dokumen ini digenerate secara otomatis oleh sistem PENAPICT App Studio Management.
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; border-top: 1px solid #e2e8f0; padding-top: 16px;">
                <button type="button" class="btn btn-secondary" onclick="closeCrewSlipModal()" style="font-size: 13px; padding: 8px 18px;">Tutup</button>
                <button type="button" class="btn btn-primary" onclick="printCrewSlip()" style="font-size: 13px; padding: 8px 20px; display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-print"></i> Cetak PDF / Print
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL TAMBAH & EDIT KRU / KARYAWAN -->
    <div class="modal-overlay" id="employeeModal" style="display: none; align-items: center; justify-content: center; z-index: 1060;">
        <div class="modal-content" style="max-width: 580px; width: 95%; max-height: 90vh; overflow-y: auto; background: white; border-radius: 16px; padding: 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.2);">
            <div class="modal-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
                <div>
                    <h2 style="font-size: 18px; font-weight: 700; margin: 0 0 4px; color: #0f172a;" id="employeeModalTitle">
                        <i class="fa-solid fa-user-plus" style="color: var(--primary); margin-right: 6px;"></i> Tambah Personal Kru &amp; Gaji
                    </h2>
                    <p style="font-size: 12px; color: var(--text-muted); margin: 0;">Input data kru, tarif operasional, lembur, bonus, dan nomor rekening.</p>
                </div>
                <button onclick="closeEmployeeModal()" style="background: none; border: none; font-size: 20px; color: var(--text-muted); cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <form id="employeeForm" onsubmit="saveEmployee(event)">
                <input type="hidden" id="emp_id" value="">
                
                <div style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 12px; font-weight: 600; margin-bottom: 6px; color: #334155;">Nama Personal / Kru <span style="color: #ef4444;">*</span></label>
                    <input type="text" id="emp_name" class="form-control" style="width: 100%; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px;" placeholder="Contoh: Dimas Wicaksono" required>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; font-size: 12px; font-weight: 600; margin-bottom: 6px; color: #334155;">Divisi <span style="color: #ef4444;">*</span></label>
                        <select id="emp_division" class="form-control" style="width: 100%; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px;" required>
                            <option value="Fotografer">Fotografer</option>
                            <option value="Videografer">Videografer</option>
                            <option value="Tim Editing">Tim Editing</option>
                            <option value="Cetak">Cetak &amp; Produksi</option>
                            <option value="Admin CS">Admin CS</option>
                            <option value="Marketing">Marketing</option>
                            <option value="Studio">Studio</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; font-weight: 600; margin-bottom: 6px; color: #334155;">Jabatan / Posisi</label>
                        <input type="text" id="emp_position" class="form-control" style="width: 100%; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px;" placeholder="Contoh: Lead Photographer / SDE Editor">
                    </div>
                </div>

                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; margin-bottom: 14px;">
                    <div style="font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 10px; letter-spacing: 0.5px;">
                        <i class="fa-solid fa-coins"></i> Rincian Standar Tarif &amp; Honor
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px;">
                        <div>
                            <label style="display: block; font-size: 11px; font-weight: 600; margin-bottom: 4px; color: #475569;">Gaji Pokok / Bulan (Rp)</label>
                            <input type="number" id="emp_base_salary" class="form-control" style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;" placeholder="0" value="2500000">
                        </div>
                        <div>
                            <label style="display: block; font-size: 11px; font-weight: 600; margin-bottom: 4px; color: #475569;">Uang Makan &amp; Jalan / Sesi (Rp)</label>
                            <input type="number" id="emp_meal_rate" class="form-control" style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;" placeholder="50000" value="50000">
                        </div>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <div>
                            <label style="display: block; font-size: 11px; font-weight: 600; margin-bottom: 4px; color: #475569;">Tarif Lembur (Rp)</label>
                            <input type="number" id="emp_overtime_rate" class="form-control" style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;" placeholder="75000" value="75000">
                        </div>
                        <div>
                            <label style="display: block; font-size: 11px; font-weight: 600; margin-bottom: 4px; color: #475569;">Bonus / Fee per Proyek (Rp)</label>
                            <input type="number" id="emp_bonus_rate" class="form-control" style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px;" placeholder="100000" value="100000">
                        </div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 18px;">
                    <div>
                        <label style="display: block; font-size: 12px; font-weight: 600; margin-bottom: 6px; color: #334155;">Nama Bank Transfer</label>
                        <select id="emp_bank_name" class="form-control" style="width: 100%; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px;">
                            <option value="BCA">BCA</option>
                            <option value="Mandiri">Mandiri</option>
                            <option value="BRI">BRI</option>
                            <option value="BNI">BNI</option>
                            <option value="BSI">BSI</option>
                            <option value="Bank Jatim">Bank Jatim</option>
                            <option value="Seabank">Seabank</option>
                            <option value="Jago">Bank Jago</option>
                            <option value="Cash / Tunai">Cash / Tunai</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; font-weight: 600; margin-bottom: 6px; color: #334155;">Nomor Rekening</label>
                        <input type="text" id="emp_bank_account" class="form-control" style="width: 100%; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px;" placeholder="Contoh: 8450123456">
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid #e2e8f0; padding-top: 16px;">
                    <button type="button" class="btn btn-outline" onclick="closeEmployeeModal()">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveEmployee" style="display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-floppy-disk"></i> Simpan Data Kru
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL CATAT ULASAN KEPUASAN KLIEN -->
    <div class="modal-overlay" id="clientReviewModal" style="display: none; align-items: center; justify-content: center; z-index: 1070;">
        <div class="modal-content" style="max-width: 540px; width: 95%; max-height: 90vh; overflow-y: auto; background: white; border-radius: 16px; padding: 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.2);">
            <div class="modal-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
                <div>
                    <h2 style="font-size: 18px; font-weight: 700; margin-bottom: 4px; color: #0f172a;">Catat Ulasan &amp; Penilaian Klien</h2>
                    <p style="font-size: 12px; color: var(--text-muted); margin: 0;">Rating kepuasan pelayanan kru lapangan (skor bintang 1 - 5 ala Grab)</p>
                </div>
                <button onclick="closeClientReviewModal()" style="background: none; border: none; font-size: 20px; color: var(--text-muted); cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="modal-body">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">Nama Klien</label>
                        <input type="text" id="cr_client_name" class="form-control" placeholder="Contoh: Sarah &amp; Dimas">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">No WhatsApp Klien</label>
                        <input type="text" id="cr_client_phone" class="form-control" placeholder="08xxxxxxxx">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label">Kru Lapangan yang Bertugas</label>
                    <input type="text" id="cr_field_crew_names" class="form-control" placeholder="Contoh: Dika (FG) &amp; Arya (VG)">
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label">Rating Kepuasan Klien</label>
                    <select id="cr_rating_overall" class="form-control" style="font-weight: 600;">
                        <option value="5">⭐⭐⭐⭐⭐ 5.0 - Sangat Puas / Istimewa</option>
                        <option value="4">⭐⭐⭐⭐ 4.0 - Puas / Bagus</option>
                        <option value="3">⭐⭐⭐ 3.0 - Cukup Baik</option>
                        <option value="2">⭐⭐ 2.0 - Kurang Memuaskan</option>
                        <option value="1">⭐ 1.0 - Kecewa</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label">Tag Pujian (Pilih beberapa)</label>
                    <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-top: 6px;">
                        <label style="font-size: 12px; display: inline-flex; align-items: center; gap: 4px; background: #f1f5f9; padding: 4px 10px; border-radius: 20px; cursor: pointer;">
                            <input type="checkbox" name="cr_tags" value="Ramah &amp; Sabar" checked> Ramah &amp; Sabar
                        </label>
                        <label style="font-size: 12px; display: inline-flex; align-items: center; gap: 4px; background: #f1f5f9; padding: 4px 10px; border-radius: 20px; cursor: pointer;">
                            <input type="checkbox" name="cr_tags" value="Hasil Foto Keren" checked> Hasil Foto Keren
                        </label>
                        <label style="font-size: 12px; display: inline-flex; align-items: center; gap: 4px; background: #f1f5f9; padding: 4px 10px; border-radius: 20px; cursor: pointer;">
                            <input type="checkbox" name="cr_tags" value="Arahan Gaya Bagus"> Arahan Gaya Bagus
                        </label>
                        <label style="font-size: 12px; display: inline-flex; align-items: center; gap: 4px; background: #f1f5f9; padding: 4px 10px; border-radius: 20px; cursor: pointer;">
                            <input type="checkbox" name="cr_tags" value="Tepat Waktu"> Tepat Waktu
                        </label>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label class="form-label">Komentar / Ulasan Klien</label>
                    <textarea id="cr_review_comment" class="form-control" rows="3" placeholder="Contoh: Pelayanan fotografer sangat ramah, sabar mengarahkan gaya, dan hasil fotonya sangat memuaskan!"></textarea>
                </div>

                <div style="display: flex; gap: 10px; justify-content: flex-end; border-top: 1px solid #e2e8f0; padding-top: 14px;">
                    <button type="button" class="btn btn-outline" onclick="closeClientReviewModal()">Batal</button>
                    <button type="button" class="btn btn-primary" onclick="saveClientReview()"><i class="fa-regular fa-floppy-disk"></i> Simpan Ulasan</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Master Biaya & Gaji Modal -->
    <div class="modal-overlay" id="masterModal" style="display: none; align-items: center; justify-content: center; z-index: 1050;">
        <div class="modal-content" style="max-width: 800px; width: 95%; max-height: 90vh; overflow-y: auto; background: white; border-radius: 12px; padding: 24px;">
            <div class="modal-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
                <div>
                    <h2 style="font-size: 18px; font-weight: 600; margin-bottom: 4px; color: #1e293b;">
                        <i class="fa-solid fa-sliders" style="color: #6366f1; margin-right: 6px;"></i> Kelola Master Biaya &amp; Gaji
                    </h2>
                    <p style="font-size: 13px; color: var(--text-muted); margin: 0;">Pengaturan biaya operasional bulanan &amp; referensi Excel. <strong>Sumber gaji resmi karyawan dikelola di HRIS Payroll.</strong></p>
                </div>
                <button onclick="closeMasterModal()" style="background: none; border: none; font-size: 20px; color: var(--text-muted); cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <!-- Tabs -->
            <div style="display: flex; gap: 8px; border-bottom: 2px solid #e2e8f0; margin-bottom: 16px;">
                <button type="button" class="master-tab-btn active" id="mtab_btn_ops" onclick="switchMasterTab('ops')" style="padding: 8px 16px; font-size: 13px; font-weight: 600; border: none; background: none; border-bottom: 2px solid #2563eb; color: #2563eb; cursor: pointer;">Operasional Bulanan</button>
                <button type="button" class="master-tab-btn" id="mtab_btn_studio" onclick="switchMasterTab('studio')" style="padding: 8px 16px; font-size: 13px; font-weight: 600; border: none; background: none; border-bottom: 2px solid transparent; color: #64748b; cursor: pointer;">Referensi Gaji Studio</button>
                <button type="button" class="master-tab-btn" id="mtab_btn_sosmed" onclick="switchMasterTab('sosmed')" style="padding: 8px 16px; font-size: 13px; font-weight: 600; border: none; background: none; border-bottom: 2px solid transparent; color: #64748b; cursor: pointer;">Referensi Gaji Sosmed</button>
                <button type="button" class="master-tab-btn" id="mtab_btn_album" onclick="switchMasterTab('album')" style="padding: 8px 16px; font-size: 13px; font-weight: 600; border: none; background: none; border-bottom: 2px solid transparent; color: #64748b; cursor: pointer;">Info Album</button>
            </div>

            <div id="master_tab_content">
                <!-- Studio Tab -->
                <div id="master_content_studio" style="display: none;">
                    <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 10px 14px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <span style="font-size: 12px; color: #1e40af;"><i class="fa-solid fa-circle-info"></i> <strong>Sumber gaji resmi karyawan dikelola di HRIS Payroll.</strong> Slip gaji yang diterbitkan di HRIS otomatis masuk ke kategori &ldquo;Gaji&rdquo; di Pengeluaran &amp; Ekspor.</span>
                        <a href="/hris" class="btn btn-primary" style="font-size: 11px; padding: 5px 10px; text-decoration: none;">Buka HRIS Payroll</a>
                    </div>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <p style="font-size: 12px; color: #64748b; margin: 0;">Pos referensi tambahan staf studio {{ $sharedBusinessName ?? 'PENAPICT' }} (opsional untuk sheet <strong>BEBAN GAJI DIVISI STUDIO</strong> di Excel):</p>
                        <button type="button" class="btn btn-outline" onclick="addMasterStudioRow()" style="font-size: 12px; padding: 6px 14px; font-weight: 600; border-color: #2563eb; color: #2563eb; display: inline-flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-plus"></i> Tambah Staf Baru
                        </button>
                    </div>
                    <div id="master_studio_table_container" style="overflow-x: auto; margin-bottom: 16px;">
                        <!-- Table injected via JS -->
                    </div>
                </div>

                <!-- Sosmed Tab -->
                <div id="master_content_sosmed" style="display: none;">
                    <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 10px 14px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <span style="font-size: 12px; color: #1e40af;"><i class="fa-solid fa-circle-info"></i> <strong>Sumber gaji resmi karyawan dikelola di HRIS Payroll.</strong></span>
                        <a href="/hris" class="btn btn-primary" style="font-size: 11px; padding: 5px 10px; text-decoration: none;">Buka HRIS Payroll</a>
                    </div>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <p style="font-size: 12px; color: #64748b; margin: 0;">Daftar channel sosmed (tab <strong>BEBAN GAJI DIVISI SOSMED</strong> di Excel):</p>
                        <button type="button" class="btn btn-outline" onclick="addMasterSosmedRow()" style="font-size: 12px; padding: 6px 14px; font-weight: 600; border-color: #2563eb; color: #2563eb; display: inline-flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-plus"></i> Tambah Channel / Pos
                        </button>
                    </div>
                    <div id="master_sosmed_table_container" style="overflow-x: auto; margin-bottom: 16px;">
                        <!-- Table injected via JS -->
                    </div>
                </div>

                <!-- Ops Tab (Default) -->
                <div id="master_content_ops">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <p style="font-size: 12px; color: #64748b; margin: 0;">Biaya operasional rutin tetap (tab <strong>OPERASIONAL BULANAN</strong> di Excel):</p>
                        <button type="button" class="btn btn-outline" onclick="addMasterOpsRow()" style="font-size: 12px; padding: 6px 14px; font-weight: 600; border-color: #2563eb; color: #2563eb; display: inline-flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-plus"></i> Tambah Pengeluaran Rutin
                        </button>
                    </div>
                    <div id="master_ops_table_container" style="overflow-x: auto; margin-bottom: 16px;">
                        <!-- Table injected via JS -->
                    </div>
                </div>

                <!-- Album Tab -->
                <div id="master_content_album" style="display: none;">
                    <div style="padding: 16px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; color: #166534; font-size: 13px;">
                        <h4 style="font-weight: 700; margin-bottom: 6px;"><i class="fa-solid fa-boxes-stacked"></i> Tab ALBUM Terhubung ke Stock Opname</h4>
                        <p style="margin-bottom: 8px;">Semua data pada tab <strong>ALBUM</strong> di file Excel diambil langsung secara otomatis dari menu <strong>Stock Opname &amp; Inventaris</strong> (kategori Album).</p>
                        <p style="margin: 0;">Untuk menambah, mengubah stok fisik, atau harga persediaan album, Anda dapat langsung mengaturnya di menu <strong>Stock Opname</strong>.</p>
                        <div style="margin-top: 12px;">
                            <a href="/stock" class="btn btn-primary" style="font-size: 12px; padding: 6px 14px; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-arrow-up-right-from-square"></i> Buka Menu Stock Opname
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 20px; border-top: 1px solid #e2e8f0; padding-top: 16px;">
                <button class="btn btn-outline" onclick="closeMasterModal()">Tutup</button>
                <button class="btn btn-primary" id="btnSaveMaster" onclick="saveMasterData()">
                    <i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan
                </button>
            </div>
        </div>
    </div>

    <!-- Master Paket Foto & Rincian Modal (HPP) Modal -->
    <div class="modal-overlay" id="packageModal" style="display: none; align-items: center; justify-content: center; z-index: 1060;">
        <div class="modal-content" style="max-width: 680px; width: 95%; max-height: 90vh; overflow-y: auto; background: white; border-radius: 12px; padding: 24px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);">
            <div class="modal-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
                <div>
                    <h2 style="font-size: 18px; font-weight: 700; margin: 0 0 4px; color: #0f172a;" id="packageModalTitle">
                        <i class="fa-solid fa-camera-retro" style="color: #6366f1; margin-right: 6px;"></i> Tambah Paket Foto &amp; Rincian HPP
                    </h2>
                    <p style="font-size: 12px; color: var(--text-muted); margin: 0;">Rincian biaya langsung (modal cetak, bingkai, album, honor kru) untuk mengukur profit bersih &amp; margin.</p>
                </div>
                <button type="button" onclick="closePackageModal()" style="background: none; border: none; font-size: 20px; color: var(--text-muted); cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <form id="formPackage" onsubmit="savePackage(event)">
                <input type="hidden" id="pkg_id">
                
                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600; font-size: 13px;">Nama Paket Foto <span style="color:#ef4444;">*</span></label>
                        <input type="text" id="pkg_name" class="form-control" placeholder="Contoh: Wedding Diamond 1 Day, Prewed Exclusive" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600; font-size: 13px;">Kategori <span style="color:#ef4444;">*</span></label>
                        <select id="pkg_category" class="form-control" required>
                            <option value="Wedding">Wedding</option>
                            <option value="Prewedding">Prewedding</option>
                            <option value="Wisuda">Wisuda</option>
                            <option value="Studio">Studio</option>
                            <option value="Event / Personal">Event / Personal</option>
                            <option value="Produk & Komersial">Produk &amp; Komersial</option>
                        </select>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 14px; margin-bottom: 16px;">
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600; font-size: 13px;">Harga Jual Paket (Rp) <span style="color:#ef4444;">*</span></label>
                        <input type="number" id="pkg_price" class="form-control" placeholder="0" min="0" oninput="calcPackageHppPreview()" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600; font-size: 13px;">Unit Usaha</label>
                        <select id="pkg_business_unit" class="form-control">
                            <option value="PENAPICT">PENAPICT</option>
                            <option value="Teras Studio">Teras Studio</option>
                            <option value="PENAPICT Studio">PENAPICT Studio</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600; font-size: 13px;">Status Penawaran</label>
                        <select id="pkg_status" class="form-control">
                            <option value="aktif">Aktif Ditawarkan</option>
                            <option value="nonaktif">Nonaktif / Diarsipkan</option>
                        </select>
                    </div>
                </div>

                <!-- Komposisi Cetak per Paket (Otomatis HPP Cetak & Tagihan Vendor) -->
                <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 14px; margin-bottom: 14px;">
                    <div style="font-size: 12px; font-weight: 700; color: #1e40af; margin-bottom: 8px;">
                        <i class="fa-solid fa-print"></i> Komposisi Cetak Paket (HPP Cetak &amp; Tagihan Otomatis)
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(6, 1fr); gap: 8px;">
                        <div><label style="font-size: 11px;">4R (lbr)</label><input type="number" id="pkg_comp_4r" class="form-control" value="0" min="0"></div>
                        <div><label style="font-size: 11px;">10R (pcs)</label><input type="number" id="pkg_comp_10r" class="form-control" value="0" min="0"></div>
                        <div><label style="font-size: 11px;">12R Jumbo</label><input type="number" id="pkg_comp_12r" class="form-control" value="0" min="0"></div>
                        <div><label style="font-size: 11px;">16R (pcs)</label><input type="number" id="pkg_comp_16r" class="form-control" value="0" min="0"></div>
                        <div><label style="font-size: 11px;">20R (pcs)</label><input type="number" id="pkg_comp_20r" class="form-control" value="0" min="0"></div>
                        <div><label style="font-size: 11px;">Wedd.Book</label><input type="number" id="pkg_comp_wb" class="form-control" value="0" min="0"></div>
                    </div>
                </div>

                <!-- Fieldset Hitungan HPP Langsung -->
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin-bottom: 16px;">
                    <div style="font-size: 13px; font-weight: 700; color: #1e293b; margin-bottom: 10px; display: flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-calculator" style="color: #0284c7;"></i> Rincian Biaya Modal Langsung (HPP per Sesi)
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                        <div class="form-group">
                            <label class="form-label" style="font-size: 12px; color: #475569;">1. Modal Cetak Foto (Lab)</label>
                            <input type="number" id="pkg_cost_cetak" class="form-control" placeholder="0" min="0" value="0" oninput="calcPackageHppPreview()">
                        </div>
                        <div class="form-group">
                            <label class="form-label" style="font-size: 12px; color: #475569;">2. Modal Bingkai / Pigura Premium</label>
                            <input type="number" id="pkg_cost_bingkai" class="form-control" placeholder="0" min="0" value="0" oninput="calcPackageHppPreview()">
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                        <div class="form-group">
                            <label class="form-label" style="font-size: 12px; color: #475569;">3. Modal Cetak Album &amp; Box</label>
                            <input type="number" id="pkg_cost_album" class="form-control" placeholder="0" min="0" value="0" oninput="calcPackageHppPreview()">
                        </div>
                        <div class="form-group">
                            <label class="form-label" style="font-size: 12px; color: #475569;">4. Honor Kru Sesi (Foto, Video, Kru)</label>
                            <input type="number" id="pkg_cost_kru" class="form-control" placeholder="0" min="0" value="0" oninput="calcPackageHppPreview()">
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-size: 12px; color: #475569;">5. Modal Operasional Lainnya (Transport/Properti/Flashdisk)</label>
                        <input type="number" id="pkg_cost_lainnya" class="form-control" placeholder="0" min="0" value="0" oninput="calcPackageHppPreview()">
                    </div>
                </div>

                <!-- Biaya Operasional & Pengeluaran Acara Terhubung (dari Database Booking & Pengeluaran) -->
                <div id="pkg_linked_costs_box" style="display: none; background: #fff7ed; border: 1px solid #fed7aa; border-radius: 10px; padding: 12px 14px; margin-bottom: 16px;">
                    <div style="font-size: 12px; font-weight: 700; color: #9a3412; margin-bottom: 6px; display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                        <span><i class="fa-solid fa-link" style="margin-right: 4px;"></i> Biaya &amp; Pengeluaran Acara Terhubung (Database)</span>
                        <span id="pkg_linked_sold_badge" style="font-size: 11px; font-weight: 600; color: #c2410c;">0x terjual</span>
                    </div>
                    <div style="display: flex; flex-wrap: wrap; gap: 14px; font-size: 12px; color: #7c2d12;">
                        <div id="pkg_linked_ops_row">Biaya Ops Booking: <strong id="pkg_linked_ops_val">Rp 0</strong></div>
                        <div id="pkg_linked_exp_row">Pengeluaran Acara: <strong id="pkg_linked_exp_val">Rp 0</strong></div>
                    </div>
                    <div style="font-size: 11px; color: #9a3412; margin-top: 6px; opacity: 0.9;">
                        Otomatis dihitung dari data Booking &amp; Pengeluaran Keuangan agar selaras dengan Tab Paket &amp; Penjualan (tidak menimpa template HPP dasar di atas).
                    </div>
                </div>

                <!-- Live Summary Kalkulasi -->
                <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 14px; margin-bottom: 16px; display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; text-align: center;">
                    <div>
                        <div id="preview_pkg_hpp_label" style="font-size: 11px; color: #166534; font-weight: 600;">TOTAL MODAL (HPP)</div>
                        <div style="font-size: 15px; font-weight: 800; color: #d97706;" id="preview_pkg_hpp">Rp 0</div>
                    </div>
                    <div>
                        <div id="preview_pkg_profit_label" style="font-size: 11px; color: #166534; font-weight: 600;">ESTIMASI LABA BERSIH</div>
                        <div style="font-size: 15px; font-weight: 800; color: #15803d;" id="preview_pkg_profit">Rp 0</div>
                    </div>
                    <div>
                        <div style="font-size: 11px; color: #166534; font-weight: 600;">MARGIN KEUNTUNGAN</div>
                        <div style="font-size: 15px; font-weight: 800; color: #0284c7;" id="preview_pkg_margin">0%</div>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 18px;">
                    <label class="form-label" style="font-size: 12px; color: #475569;">Keterangan / Fasilitas Paket</label>
                    <textarea id="pkg_description" class="form-control" rows="2" placeholder="Contoh: 2 Fotografer, 1 Videografer, 1 Album 20x30, 2 Bingkai 16R, Flashdisk file master..."></textarea>
                </div>

                <div style="display: flex; gap: 10px; justify-content: flex-end; border-top: 1px solid #e2e8f0; padding-top: 14px;">
                    <button type="button" class="btn btn-outline" onclick="closePackageModal()">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSavePackage"><i class="fa-regular fa-floppy-disk"></i> Simpan Paket &amp; HPP</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Tambah / Edit Add-On -->
    <div class="modal-overlay" id="addonModal" style="display: none; align-items: center; justify-content: center; z-index: 1060;">
        <div class="modal-content" style="max-width: 520px; width: 95%; max-height: 90vh; overflow-y: auto; background: white; border-radius: 12px; padding: 24px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);">
            <div class="modal-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
                <div>
                    <h2 style="font-size: 18px; font-weight: 700; margin: 0 0 4px; color: #0f172a;" id="addonModalTitle">
                        <i class="fa-solid fa-layer-group" style="color: #6366f1; margin-right: 6px;"></i> Tambah Produk Tambahan (Add-On)
                    </h2>
                    <p style="font-size: 12px; color: var(--text-muted); margin: 0;">Item ekstra penambah omset (cetak foto, pigura, photobook, drone, dll).</p>
                </div>
                <button type="button" onclick="closeAddonModal()" style="background: none; border: none; font-size: 20px; color: var(--text-muted); cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <form id="formAddon" onsubmit="saveAddon(event)">
                <input type="hidden" id="addon_id">
                
                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 600; font-size: 13px;">Nama Item Add-On <span style="color:#ef4444;">*</span></label>
                    <input type="text" id="addon_name" class="form-control" placeholder="Contoh: Cetak Canvas Jumbo 60x90, Drone 4K" required>
                </div>

                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 600; font-size: 13px;">Kategori Add-On</label>
                    <select id="addon_category" class="form-control">
                        <option value="Cetak Foto">Cetak Foto</option>
                        <option value="Bingkai / Pigura">Bingkai / Pigura</option>
                        <option value="Cetak Album & Buku">Cetak Album &amp; Buku</option>
                        <option value="Kru & Peralatan">Kru &amp; Peralatan</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600; font-size: 13px;">Harga Jual Satuan (Rp) <span style="color:#ef4444;">*</span></label>
                        <input type="number" id="addon_price" class="form-control" placeholder="0" min="0" oninput="calcAddonProfitPreview()" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600; font-size: 13px;">Modal HPP Satuan (Rp) <span style="color:#ef4444;">*</span></label>
                        <input type="number" id="addon_hpp_amount" class="form-control" placeholder="0" min="0" oninput="calcAddonProfitPreview()" required>
                    </div>
                </div>

                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-size: 12px; color: #475569; font-weight: 600;">Estimasi Laba per Item:</span>
                    <strong style="color: #10b981; font-size: 14px;" id="preview_addon_profit">Rp 0</strong>
                </div>

                <div class="form-group" style="margin-bottom: 18px;">
                    <label class="form-label" style="font-size: 12px; color: #475569;">Keterangan Tambahan</label>
                    <textarea id="addon_description" class="form-control" rows="2" placeholder="Contoh: Vendor Lab Warna Jaya, termasuk packaging kotak kayu..."></textarea>
                </div>

                <div style="display: flex; gap: 10px; justify-content: flex-end; border-top: 1px solid #e2e8f0; padding-top: 14px;">
                    <button type="button" class="btn btn-outline" onclick="closeAddonModal()">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveAddon"><i class="fa-regular fa-floppy-disk"></i> Simpan Add-On</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Atur Kuota & Jam Operasional Studio -->
    <div class="modal-overlay" id="opsSettingsModal" style="display: none; align-items: center; justify-content: center; z-index: 1060;">
        <div class="modal-content" style="max-width: 520px; width: 95%;">
            <div class="modal-header">
                <div>
                    <h2 style="font-size: 18px; font-weight: 600; margin-bottom: 4px;">Atur Kuota &amp; Jam Operasional Studio</h2>
                    <p style="font-size: 13px; color: var(--text-muted); margin: 0;">Pengaturan batas kuota harian untuk mengukur persentase utilisasi jadwal secara akurat.</p>
                </div>
                <button onclick="closeOpsSettingsModal()" style="background: none; border: none; font-size: 20px; color: var(--text-muted); cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form onsubmit="saveOpsSettings(event)">
                <div class="modal-body">
                    <div class="form-group" style="margin-bottom: 14px;">
                        <label class="form-label" style="font-weight: 600;">Batas Maksimal Kuota Harian (Sesi / Hari) <span style="color: #ef4444;">*</span></label>
                        <input type="number" id="ops_daily_quota" class="form-control" min="1" max="50" required placeholder="Contoh: 5">
                        <small style="font-size: 11px; color: var(--text-muted);">Berapa sesi maksimal yang dapat ditangani studio dalam satu hari.</small>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
                        <div class="form-group">
                            <label class="form-label" style="font-weight: 600;">Jam Buka Studio</label>
                            <input type="time" id="ops_open_hour" class="form-control" value="08:00" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" style="font-weight: 600;">Jam Tutup Studio</label>
                            <input type="time" id="ops_close_hour" class="form-control" value="21:00" required>
                        </div>
                    </div>
                    <div class="form-group" style="margin-bottom: 14px;">
                        <label class="form-label" style="font-weight: 600;">Estimasi Durasi Per Sesi (Jam)</label>
                        <input type="number" id="ops_slot_duration" class="form-control" min="1" max="8" value="2" required>
                    </div>
                    <div class="form-group" style="margin-bottom: 14px;">
                        <label class="form-label" style="font-weight: 600;">Catatan Kebijakan Studio</label>
                        <textarea id="ops_notes" class="form-control" rows="2" placeholder="Contoh: Termasuk 30 menit jeda persiapan antar sesi."></textarea>
                    </div>
                </div>
                <div class="modal-footer" style="display: flex; justify-content: flex-end; gap: 10px; padding: 16px 20px; border-top: 1px solid var(--border-color);">
                    <button type="button" class="btn btn-outline" onclick="closeOpsSettingsModal()">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btn_save_ops_settings"><i class="fa-solid fa-floppy-disk"></i> Simpan Pengaturan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Ubah Asal Kedatangan Klien -->
    <div class="modal-overlay" id="updateLeadSourceModal" style="display: none; align-items: center; justify-content: center; z-index: 1060;">
        <div class="modal-content" style="max-width: 450px; width: 95%;">
            <div class="modal-header">
                <div>
                    <h2 style="font-size: 18px; font-weight: 600; margin-bottom: 4px;">Ubah Asal Kedatangan Klien</h2>
                    <p style="font-size: 13px; color: var(--text-muted); margin: 0;">Perbarui sumber channel awal klien mengetahui studio.</p>
                </div>
                <button onclick="closeUpdateLeadSourceModal()" style="background: none; border: none; font-size: 20px; color: var(--text-muted); cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form onsubmit="saveUpdateLeadSource(event)">
                <input type="hidden" id="uls_booking_id">
                <div class="modal-body">
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px;">
                        <div style="font-size: 11px; color: var(--text-muted);">Nama Klien:</div>
                        <strong id="uls_client_name" style="font-size: 14px; color: #0f172a;">-</strong>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600;">Pilih Asal Kedatangan (Lead Source) <span style="color: #ef4444;">*</span></label>
                        <select id="uls_source_select" class="form-control" required>
                            <option value="Chat WhatsApp">Chat WhatsApp</option>
                            <option value="Instagram Ads / Medsos">Instagram Ads / Medsos</option>
                            <option value="Website / Google Search">Website / Google Search</option>
                            <option value="TikTok">TikTok</option>
                            <option value="Datang Langsung (Walk-In)">Datang Langsung (Walk-In)</option>
                            <option value="Rekomendasi Teman / Klien Lama">Rekomendasi Teman / Klien Lama</option>
                            <option value="Pameran / Vendor Partner">Pameran / Vendor Partner</option>
                            <option value="Lainnya">Lainnya</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer" style="display: flex; justify-content: flex-end; gap: 10px; padding: 16px 20px; border-top: 1px solid var(--border-color);">
                    <button type="button" class="btn btn-outline" onclick="closeUpdateLeadSourceModal()">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btn_save_uls"><i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="toast-container" id="toast-container"></div>
    <script nonce="{{ $cspNonce ?? '' }}" src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    
    <script nonce="{{ $cspNonce ?? '' }}">
        let currentFilterStart = null;
        let currentFilterEnd = null;
        let activeFilterType = 'Bulan Ini';
        let globalBookingsFinance = [];

        async function fetchBookingsFinance() {
            try {
                const res = await fetch('/api/bookings');
                if (res.ok) {
                    globalBookingsFinance = await res.json();
                    calculateFinance();
                }
            } catch(e) {
                console.error("Error fetching bookings for finance:", e);
            }
        }

        let globalExpensesFinance = [];

        async function fetchExpensesFinance() {
            try {
                localStorage.removeItem('f_expenses');
                localStorage.removeItem('b_events');
                const res = await fetch('/api/finance/expenses');
                if (res.ok) {
                    const data = await res.json();
                    if (data && data.success && Array.isArray(data.data)) {
                        globalExpensesFinance = data.data.map(e => ({
                            id: e.id,
                            uuid: e.uuid || null,
                            acaraId: e.booking_id || '',
                            kategori: e.category || 'Operasional',
                            tanggal: e.date ? e.date.substring(0, 10) : '',
                            judul: e.name || '',
                            nominal: Number(e.amount) || 0,
                            catatan: e.description || '',
                            isHrisPayroll: Boolean(e.is_hris_payroll)
                        }));
                        calculateFinance();
                    }
                }
            } catch(e) {
                console.warn("Could not sync expenses from server:", e);
            }
        }

        let masterSalariesData = [];
        let masterOpsData = [];
        let deletedSalariesIds = [];
        let deletedOpsIds = [];
        let currentMasterTab = 'ops';

        async function openMasterModal() {
            document.getElementById('masterModal').style.display = 'flex';
            deletedSalariesIds = [];
            deletedOpsIds = [];
            switchMasterTab('ops');
            await loadMasterData();
        }

        function closeMasterModal() {
            document.getElementById('masterModal').style.display = 'none';
        }

        function switchMasterTab(tab) {
            syncInputsToState();
            currentMasterTab = tab;
            ['studio', 'sosmed', 'ops', 'album'].forEach(t => {
                const btn = document.getElementById('mtab_btn_' + t);
                const content = document.getElementById('master_content_' + t);
                if (btn) {
                    if (t === tab) {
                        btn.style.color = '#2563eb';
                        btn.style.borderBottomColor = '#2563eb';
                    } else {
                        btn.style.color = '#64748b';
                        btn.style.borderBottomColor = 'transparent';
                    }
                }
                if (content) {
                    content.style.display = (t === tab) ? 'block' : 'none';
                }
            });
        }

        function syncInputsToState() {
            masterSalariesData.forEach(s => {
                const nameInp = document.getElementById('ms_name_' + s.id);
                const posInp = document.getElementById('ms_pos_' + s.id);
                const qtyInp = document.getElementById('ms_qty_' + s.id);
                const priceInp = document.getElementById('ms_price_' + s.id);
                if (nameInp) s.name = nameInp.value;
                if (posInp) s.position = posInp.value;
                if (qtyInp) {
                    if (!qtyInp.value || qtyInp.value.trim() === '') qtyInp.value = '1';
                    s.qty = parseInt(qtyInp.value) || 1;
                }
                if (priceInp) {
                    if (!priceInp.value || priceInp.value.trim() === '') priceInp.value = '0';
                    s.price = parseRupiah(priceInp.value) || 0;
                    s.total = s.qty * s.price;
                }
            });

            masterOpsData.forEach(op => {
                const nameInp = document.getElementById('mop_name_' + op.id);
                const qtyInp = document.getElementById('mop_qty_' + op.id);
                const priceInp = document.getElementById('mop_price_' + op.id);
                if (nameInp) op.name = nameInp.value;
                if (qtyInp) {
                    if (!qtyInp.value || qtyInp.value.trim() === '') qtyInp.value = '1';
                    op.qty = parseInt(qtyInp.value) || 1;
                }
                if (priceInp) {
                    if (!priceInp.value || priceInp.value.trim() === '') priceInp.value = '0';
                    op.price = parseRupiah(priceInp.value) || 0;
                    op.total = op.qty * op.price;
                }
            });
        }

        async function loadMasterData() {
            try {
                const resSal = await fetch('/api/finance/master-salaries');
                const dataSal = await resSal.json();
                if (dataSal.success) {
                    masterSalariesData = dataSal.data || [];
                    renderMasterStudioTable();
                    renderMasterSosmedTable();
                }

                const resOps = await fetch('/api/finance/monthly-operations');
                const dataOps = await resOps.json();
                if (dataOps.success) {
                    masterOpsData = dataOps.data || [];
                    renderMasterOpsTable();
                }
            } catch(e) {
                console.error("Error loading master data:", e);
            }
        }

        // Live Calculation functions
        function updateStudioTotal() {
            let sum = 0;
            const studioItems = masterSalariesData.filter(s => s.division === 'studio');
            studioItems.forEach(s => {
                const qtyEl = document.getElementById('ms_qty_' + s.id);
                const priceEl = document.getElementById('ms_price_' + s.id);
                const qty = qtyEl ? (parseInt(qtyEl.value) || 0) : (s.qty || 0);
                const price = priceEl ? (parseRupiah(priceEl.value) || 0) : (s.price || 0);
                sum += (qty * price);
            });
            const disp = document.getElementById('total_studio_display');
            if (disp) disp.innerText = 'Rp ' + formatRupiah(sum);
        }

        function updateSosmedTotal() {
            let sum = 0;
            const sosmedItems = masterSalariesData.filter(s => s.division === 'sosmed');
            sosmedItems.forEach(s => {
                const qtyEl = document.getElementById('ms_qty_' + s.id);
                const priceEl = document.getElementById('ms_price_' + s.id);
                const qty = qtyEl ? (parseInt(qtyEl.value) || 0) : (s.qty || 0);
                const price = priceEl ? (parseRupiah(priceEl.value) || 0) : (s.price || 0);
                sum += (qty * price);
            });
            const disp = document.getElementById('total_sosmed_display');
            if (disp) disp.innerText = 'Rp ' + formatRupiah(sum);
        }

        function updateOpsTotal() {
            let sum = 0;
            masterOpsData.forEach(op => {
                const qtyEl = document.getElementById('mop_qty_' + op.id);
                const priceEl = document.getElementById('mop_price_' + op.id);
                const qty = qtyEl ? (parseInt(qtyEl.value) || 0) : (op.qty || 0);
                const price = priceEl ? (parseRupiah(priceEl.value) || 0) : (op.price || 0);
                sum += (qty * price);
            });
            const disp = document.getElementById('total_ops_display');
            if (disp) disp.innerText = 'Rp ' + formatRupiah(sum);
        }

        function handleMasterPriceBlur(input, type) {
            const val = input.value.trim();
            if (!val || val === '') {
                input.value = '0';
            } else {
                const num = parseRupiah(val);
                input.value = formatRupiah(num);
            }
            if (type === 'studio') updateStudioTotal();
            else if (type === 'sosmed') updateSosmedTotal();
            else if (type === 'ops') updateOpsTotal();
        }

        function handleMasterQtyBlur(input, type) {
            const val = input.value.trim();
            if (!val || parseInt(val) < 0 || isNaN(parseInt(val))) {
                input.value = '1';
            }
            if (type === 'studio') updateStudioTotal();
            else if (type === 'sosmed') updateSosmedTotal();
            else if (type === 'ops') updateOpsTotal();
        }

        function handleMasterPriceFocus(input) {
            if (input.value === '0') {
                input.select();
            }
        }

        // Add new row functions (automatic insert at the bottom)
        function addMasterStudioRow() {
            syncInputsToState();
            const newId = 'new_studio_' + Date.now();
            masterSalariesData.push({
                id: newId,
                division: 'studio',
                name: '',
                position: '',
                qty: 1,
                price: 0,
                total: 0
            });
            renderMasterStudioTable();
            setTimeout(() => {
                const el = document.getElementById('ms_name_' + newId);
                if (el) el.focus();
            }, 50);
        }

        function addMasterSosmedRow() {
            syncInputsToState();
            const newId = 'new_sosmed_' + Date.now();
            masterSalariesData.push({
                id: newId,
                division: 'sosmed',
                name: '',
                position: '',
                qty: 1,
                price: 0,
                total: 0
            });
            renderMasterSosmedTable();
            setTimeout(() => {
                const el = document.getElementById('ms_name_' + newId);
                if (el) el.focus();
            }, 50);
        }

        function addMasterOpsRow() {
            syncInputsToState();
            const newId = 'new_ops_' + Date.now();
            masterOpsData.push({
                id: newId,
                name: '',
                qty: 1,
                price: 0,
                total: 0
            });
            renderMasterOpsTable();
            setTimeout(() => {
                const el = document.getElementById('mop_name_' + newId);
                if (el) el.focus();
            }, 50);
        }

        // Delete row functions
        function deleteMasterSalaryRow(id, division) {
            syncInputsToState();
            if (typeof id === 'number' || (!String(id).startsWith('new_') && !isNaN(id))) {
                deletedSalariesIds.push(Number(id));
            }
            masterSalariesData = masterSalariesData.filter(s => String(s.id) !== String(id));
            if (division === 'sosmed') {
                renderMasterSosmedTable();
            } else {
                renderMasterStudioTable();
            }
        }

        function deleteMasterOpsRow(id) {
            syncInputsToState();
            if (typeof id === 'number' || (!String(id).startsWith('new_') && !isNaN(id))) {
                deletedOpsIds.push(Number(id));
            }
            masterOpsData = masterOpsData.filter(op => String(op.id) !== String(id));
            renderMasterOpsTable();
        }

        function renderMasterStudioTable() {
            const container = document.getElementById('master_studio_table_container');
            if (!container) return;
            const studioItems = masterSalariesData.filter(s => s.division === 'studio');
            let html = `
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <thead>
                        <tr style="background: #f1f5f9; text-align: left; color: #334155;">
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1;">Nama</th>
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1;">Jabatan</th>
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1; width: 60px;">QTY</th>
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1; width: 140px;">Gaji / Tarif (Rp)</th>
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1; width: 45px; text-align: center;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
            `;
            studioItems.forEach((item) => {
                const priceVal = (item.price !== undefined && item.price !== null && item.price !== '') ? formatRupiah(item.price) : '0';
                const qtyVal = (item.qty !== undefined && item.qty !== null && item.qty !== '') ? item.qty : 1;
                html += `
                    <tr>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1;">
                            <input type="text" class="form-control" style="font-size: 12px; padding: 4px 8px;" id="ms_name_${item.id}" value="${escapeHtml(item.name || '')}" placeholder="Nama staf">
                        </td>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1;">
                            <input type="text" class="form-control" style="font-size: 12px; padding: 4px 8px;" id="ms_pos_${item.id}" value="${escapeHtml(item.position || '')}" placeholder="Jabatan">
                        </td>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1;">
                            <input type="number" min="0" class="form-control" style="font-size: 12px; padding: 4px 8px;" id="ms_qty_${item.id}" value="${qtyVal}" oninput="updateStudioTotal()" onblur="handleMasterQtyBlur(this, 'studio')" onfocus="if(this.value === '1' || this.value === '0') this.select();">
                        </td>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1;">
                            <input type="text" class="form-control" style="font-size: 12px; padding: 4px 8px;" id="ms_price_${item.id}" value="${priceVal}" oninput="formatRupiahInput(this); updateStudioTotal()" onblur="handleMasterPriceBlur(this, 'studio')" onfocus="handleMasterPriceFocus(this)">
                        </td>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1; text-align: center;">
                            <button type="button" onclick="deleteMasterSalaryRow('${item.id}', 'studio')" style="background: none; border: none; color: #ef4444; cursor: pointer; padding: 4px; font-size: 14px;" title="Hapus baris">
                                <i class="fa-solid fa-trash-can"></i>
                            </button>
                        </td>
                    </tr>
                `;
            });
            html += `
                    </tbody>
                    <tfoot>
                        <tr style="background: #f8fafc; font-weight: 700; color: #1e293b;">
                            <td colspan="3" style="padding: 8px 10px; border: 1px solid #cbd5e1; text-align: right;">TOTAL:</td>
                            <td id="total_studio_display" style="padding: 8px 10px; border: 1px solid #cbd5e1; text-align: right; color: #2563eb;">Rp 0</td>
                            <td style="border: 1px solid #cbd5e1;"></td>
                        </tr>
                    </tfoot>
                </table>
            `;
            container.innerHTML = html;
            updateStudioTotal();
        }

        function renderMasterSosmedTable() {
            const container = document.getElementById('master_sosmed_table_container');
            if (!container) return;
            const sosmedItems = masterSalariesData.filter(s => s.division === 'sosmed');
            let html = `
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <thead>
                        <tr style="background: #f1f5f9; text-align: left; color: #334155;">
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1;">Nama Channel Sosmed</th>
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1; width: 60px;">QTY</th>
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1; width: 140px;">Biaya / Gaji (Rp)</th>
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1; width: 45px; text-align: center;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
            `;
            sosmedItems.forEach((item) => {
                const priceVal = (item.price !== undefined && item.price !== null && item.price !== '') ? formatRupiah(item.price) : '0';
                const qtyVal = (item.qty !== undefined && item.qty !== null && item.qty !== '') ? item.qty : 1;
                html += `
                    <tr>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1;">
                            <input type="text" class="form-control" style="font-size: 12px; padding: 4px 8px;" id="ms_name_${item.id}" value="${escapeHtml(item.name || '')}" placeholder="Nama channel / pos">
                        </td>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1;">
                            <input type="number" min="0" class="form-control" style="font-size: 12px; padding: 4px 8px;" id="ms_qty_${item.id}" value="${qtyVal}" oninput="updateSosmedTotal()" onblur="handleMasterQtyBlur(this, 'sosmed')" onfocus="if(this.value === '1' || this.value === '0') this.select();">
                        </td>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1;">
                            <input type="text" class="form-control" style="font-size: 12px; padding: 4px 8px;" id="ms_price_${item.id}" value="${priceVal}" oninput="formatRupiahInput(this); updateSosmedTotal()" onblur="handleMasterPriceBlur(this, 'sosmed')" onfocus="handleMasterPriceFocus(this)">
                        </td>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1; text-align: center;">
                            <button type="button" onclick="deleteMasterSalaryRow('${item.id}', 'sosmed')" style="background: none; border: none; color: #ef4444; cursor: pointer; padding: 4px; font-size: 14px;" title="Hapus baris">
                                <i class="fa-solid fa-trash-can"></i>
                            </button>
                        </td>
                    </tr>
                `;
            });
            html += `
                    </tbody>
                    <tfoot>
                        <tr style="background: #f8fafc; font-weight: 700; color: #1e293b;">
                            <td colspan="2" style="padding: 8px 10px; border: 1px solid #cbd5e1; text-align: right;">TOTAL:</td>
                            <td id="total_sosmed_display" style="padding: 8px 10px; border: 1px solid #cbd5e1; text-align: right; color: #2563eb;">Rp 0</td>
                            <td style="border: 1px solid #cbd5e1;"></td>
                        </tr>
                    </tfoot>
                </table>
            `;
            container.innerHTML = html;
            updateSosmedTotal();
        }

        function renderMasterOpsTable() {
            const container = document.getElementById('master_ops_table_container');
            if (!container) return;
            let html = `
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <thead>
                        <tr style="background: #f1f5f9; text-align: left; color: #334155;">
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1;">Nama Pengeluaran Bulanan</th>
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1; width: 60px;">QTY</th>
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1; width: 140px;">Biaya Rutin (Rp)</th>
                            <th style="padding: 8px 10px; border: 1px solid #cbd5e1; width: 45px; text-align: center;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
            `;
            masterOpsData.forEach((item) => {
                const priceVal = (item.price !== undefined && item.price !== null && item.price !== '') ? formatRupiah(item.price) : '0';
                const qtyVal = (item.qty !== undefined && item.qty !== null && item.qty !== '') ? item.qty : 1;
                html += `
                    <tr>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1;">
                            <input type="text" class="form-control" style="font-size: 12px; padding: 4px 8px;" id="mop_name_${item.id}" value="${escapeHtml(item.name || '')}" placeholder="Nama pengeluaran">
                        </td>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1;">
                            <input type="number" min="0" class="form-control" style="font-size: 12px; padding: 4px 8px;" id="mop_qty_${item.id}" value="${qtyVal}" oninput="updateOpsTotal()" onblur="handleMasterQtyBlur(this, 'ops')" onfocus="if(this.value === '1' || this.value === '0') this.select();">
                        </td>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1;">
                            <input type="text" class="form-control" style="font-size: 12px; padding: 4px 8px;" id="mop_price_${item.id}" value="${priceVal}" oninput="formatRupiahInput(this); updateOpsTotal()" onblur="handleMasterPriceBlur(this, 'ops')" onfocus="handleMasterPriceFocus(this)">
                        </td>
                        <td style="padding: 6px 10px; border: 1px solid #cbd5e1; text-align: center;">
                            <button type="button" onclick="deleteMasterOpsRow('${item.id}')" style="background: none; border: none; color: #ef4444; cursor: pointer; padding: 4px; font-size: 14px;" title="Hapus baris">
                                <i class="fa-solid fa-trash-can"></i>
                            </button>
                        </td>
                    </tr>
                `;
            });
            html += `
                    </tbody>
                    <tfoot>
                        <tr style="background: #f8fafc; font-weight: 700; color: #1e293b;">
                            <td colspan="2" style="padding: 8px 10px; border: 1px solid #cbd5e1; text-align: right;">TOTAL:</td>
                            <td id="total_ops_display" style="padding: 8px 10px; border: 1px solid #cbd5e1; text-align: right; color: #2563eb;">Rp 0</td>
                            <td style="border: 1px solid #cbd5e1;"></td>
                        </tr>
                    </tfoot>
                </table>
            `;
            container.innerHTML = html;
            updateOpsTotal();
        }

        async function saveMasterData() {
            const btn = document.getElementById('btnSaveMaster');
            btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Menyimpan...';
            btn.disabled = true;

            syncInputsToState();

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

            const updatedSalaries = masterSalariesData.map(s => ({
                id: (typeof s.id === 'string' && s.id.startsWith('new_')) ? null : s.id,
                division: s.division,
                name: s.name,
                position: s.position,
                qty: s.qty,
                price: s.price
            }));

            const updatedOps = masterOpsData.map(op => ({
                id: (typeof op.id === 'string' && op.id.startsWith('new_')) ? null : op.id,
                name: op.name,
                qty: op.qty,
                price: op.price
            }));

            try {
                await fetch('/api/finance/master-salaries', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken || '' },
                    body: JSON.stringify({ items: updatedSalaries, deleted_ids: deletedSalariesIds })
                });

                await fetch('/api/finance/monthly-operations', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken || '' },
                    body: JSON.stringify({ items: updatedOps, deleted_ids: deletedOpsIds })
                });

                showToast("Master biaya & gaji berhasil diperbarui!");
                closeMasterModal();
                await loadMasterData();
            } catch(e) {
                console.error("Save master error:", e);
                showToast("Gagal menyimpan data master", "error");
            } finally {
                btn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan';
                btn.disabled = false;
            }
        }

        // Sidebar Collapse
        document.getElementById('btn-collapse').addEventListener('click', function() {
            document.body.classList.toggle('sidebar-collapsed');
        });

        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = 'toast';
            toast.innerHTML = `<i class="fa-solid fa-circle-check"></i> ${message}`;
            container.appendChild(toast);
            setTimeout(() => {
                toast.style.opacity = '0';
                toast.style.transform = 'translateX(100%)';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        function cleanNumber(val) {
            if (val === null || val === undefined || val === '') return 0;
            if (typeof val === 'number') {
                return isNaN(val) ? 0 : val;
            }
            let s = String(val).trim();
            if (s === '' || s.toLowerCase() === 'nan' || s.toLowerCase() === 'null' || s.toLowerCase() === 'undefined') return 0;
            
            // Bersihkan prefix Rp dan spasi
            s = s.replace(/^[Rr][Pp]\.?\s*/, '').trim();

            // Jika ada koma desimal Indonesia, misal "1.500.000,00" atau "1000,50"
            if (s.includes(',')) {
                s = s.split(',')[0];
                s = s.replace(/\./g, '');
                const num = parseInt(s, 10);
                return isNaN(num) ? 0 : num;
            }

            // Jika memiliki lebih dari 1 titik, misal "1.500.000" (pasti pemisah ribuan)
            if ((s.match(/\./g) || []).length > 1) {
                s = s.replace(/\./g, '');
                const num = parseInt(s, 10);
                return isNaN(num) ? 0 : num;
            }

            // Jika memiliki tepat 1 titik dan diikuti 3 digit (misal "1.000", "10.000", "500.000")
            // Ini adalah pemisah ribuan Indonesia!
            if (/\.\d{3}$/.test(s)) {
                s = s.replace(/\./g, '');
                const num = parseInt(s, 10);
                return isNaN(num) ? 0 : num;
            }

            // Standard float/int string dari database, e.g. "1500000" atau "1500000.00" atau "250.50"
            if (/^-?\d+(\.\d+)?$/.test(s)) {
                const num = parseFloat(s);
                return isNaN(num) ? 0 : Math.round(num);
            }

            // Fallback: hapus semua non-digit kecuali minus
            s = s.replace(/[^0-9-]/g, '');
            const parsed = parseInt(s, 10);
            return isNaN(parsed) ? 0 : parsed;
        }

        function formatRupiah(number) {
            const num = cleanNumber(number);
            return new Intl.NumberFormat('id-ID').format(num);
        }

        function parseRupiah(str) {
            if (str === null || str === undefined || str === '') return 0;
            if (typeof str === 'number') return isNaN(str) ? 0 : str;
            // Ambil hanya digit angka
            const cleanDigits = String(str).replace(/[^0-9]/g, '');
            return parseInt(cleanDigits, 10) || 0;
        }

        function formatRupiahInput(input) {
            const raw = input.value.replace(/[^0-9]/g, '');
            if (!raw) {
                input.value = '';
                return;
            }
            const num = parseInt(raw, 10);
            if (isNaN(num)) {
                input.value = '0';
            } else {
                input.value = new Intl.NumberFormat('id-ID').format(num);
            }
        }

        function openExpenseModal() {
            const bookings = Array.isArray(globalBookingsFinance) ? globalBookingsFinance : [];
            const esc = window.escapeHtml || (s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])));
            const select = document.getElementById('exp_acara');
            let html = `<option value="">— Pengeluaran umum —</option>`;
            bookings.forEach(b => {
                html += `<option value="${b.id}">${esc(b.client_name || 'Klien')} · ${esc(b.event_date || '-')}</option>`;
            });
            select.innerHTML = html;
            
            document.getElementById('modal_title').innerText = "Catat Pengeluaran Baru";
            document.getElementById('exp_id').value = '';
            document.getElementById('exp_acara').value = '';
            document.getElementById('exp_tanggal').valueAsDate = new Date();
            document.getElementById('exp_kategori').value = 'Fee Tim';
            document.getElementById('exp_judul').value = '';
            document.getElementById('exp_nominal').value = '';
            document.getElementById('exp_catatan').value = '';
            
            document.getElementById('expenseModal').style.display = 'flex';
        }

        function closeExpenseModal() {
            document.getElementById('expenseModal').style.display = 'none';
        }

        async function saveExpense() {
            const id = document.getElementById('exp_id').value;
            const acaraId = document.getElementById('exp_acara').value;
            const kategori = document.getElementById('exp_kategori').value;
            const tanggal = document.getElementById('exp_tanggal').value;
            const judul = document.getElementById('exp_judul').value;
            const nominal = parseRupiah(document.getElementById('exp_nominal').value);
            const catatan = document.getElementById('exp_catatan').value;
            
            if (!judul || !nominal || isNaN(nominal)) {
                showToast("Judul dan nominal wajib diisi!", "error");
                return;
            }

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            try {
                const res = await fetch('/api/finance/expenses', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken || ''
                    },
                    body: JSON.stringify({
                        id: (id && !String(id).startsWith('exp_')) ? id : null,
                        name: judul,
                        amount: cleanNumber(nominal),
                        date: tanggal || window.formatLocalDateYmd(new Date()),
                        category: kategori,
                        description: catatan,
                        booking_id: acaraId ? parseInt(acaraId) : null
                    })
                });
                const json = await res.json().catch(() => ({}));
                if (res.ok && json.success) {
                    showToast(id ? 'Pengeluaran diperbarui di database' : 'Pengeluaran disimpan ke database');
                    closeExpenseModal();
                    await fetchExpensesFinance();
                    if (typeof loadAnalyticsData === 'function') loadAnalyticsData();
                } else {
                    showToast(json.message || 'Gagal menyimpan pengeluaran', 'error');
                }
            } catch (e) {
                console.warn('Could not sync expense to server:', e);
                showToast('Gagal menyimpan pengeluaran ke server', 'error');
            }
        }

        function switchReportTab(tab) {
            const tabs = ['overview', 'team', 'packages', 'operations', 'penaplus'];
            tabs.forEach(t => {
                const btn = document.getElementById('tab_btn_' + t);
                const panel = document.getElementById('panel_report_' + t);
                if (t === tab) {
                    if (btn) {
                        btn.style.background = 'var(--primary)';
                        btn.style.color = '#ffffff';
                        btn.style.border = 'none';
                    }
                    if (panel) panel.style.display = 'block';
                } else {
                    if (btn) {
                        btn.style.background = '#ffffff';
                        btn.style.color = 'var(--text-dark)';
                        btn.style.border = '1px solid #e2e8f0';
                    }
                    if (panel) panel.style.display = 'none';
                }
            });
            loadAnalyticsData();
        }

        function exportTeamPayrollCsv() {
            let url = '/api/finance/export/payroll';
            const params = [];
            if (currentFilterStart && currentFilterEnd) {
                params.push(`start=${window.formatLocalDateYmd(currentFilterStart)}`);
                params.push(`end=${window.formatLocalDateYmd(currentFilterEnd)}`);
            }
            if (params.length > 0) url += '?' + params.join('&');
            showToast('Mengunduh Laporan Payroll Resmi (.csv)...');
            window.location.href = url;
        }

        let currentSelectedCrew = null;

        function openCrewSlipModal(crewEncoded) {
            let crew = crewEncoded;
            if (typeof crewEncoded === 'string') {
                try {
                    crew = JSON.parse(decodeURIComponent(crewEncoded));
                } catch(e) {
                    try { crew = JSON.parse(crewEncoded); } catch(err){}
                }
            }
            currentSelectedCrew = crew;
            document.getElementById('modal_slip_crew_name').innerText = crew.name || 'Karyawan';
            document.getElementById('modal_slip_crew_pos').innerText = (crew.position || crew.division || '-') + ' (' + (crew.division || 'Studio') + ')';
            document.getElementById('modal_slip_period').innerText = document.getElementById('report_period')?.innerText || 'Bulan Berjalan';
            document.getElementById('modal_slip_sessions').innerText = (crew.sessions || 0) + ' Sesi Foto / Proyek';
            document.getElementById('modal_slip_base').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(crew.base_salary || 0);
            
            const mealRate = crew.meal_rate || 50000;
            document.getElementById('modal_slip_meal').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(crew.meal_transport || 0) + ' (' + (crew.sessions || 0) + ' Sesi x Rp ' + new Intl.NumberFormat('id-ID').format(mealRate) + ')';
            
            document.getElementById('modal_slip_overtime').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(crew.overtime || 0);
            
            const bonusRate = crew.bonus_rate || 100000;
            document.getElementById('modal_slip_bonus').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(crew.bonus || 0) + ' (' + (crew.sessions || 0) + ' Sesi x Rp ' + new Intl.NumberFormat('id-ID').format(bonusRate) + ')';
            
            document.getElementById('modal_slip_total').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(crew.net_salary || 0);
            
            if (document.getElementById('modal_slip_bank')) {
                document.getElementById('modal_slip_bank').innerText = (crew.bank_name || '-') + (crew.bank_account ? ' - ' + crew.bank_account : '');
            }

            const m = document.getElementById('crewSlipModal');
            if (m) m.style.display = 'flex';
        }

        function closeCrewSlipModal() {
            const m = document.getElementById('crewSlipModal');
            if (m) m.style.display = 'none';
        }

        function openEmployeeModal() {
            document.getElementById('emp_id').value = '';
            document.getElementById('emp_name').value = '';
            document.getElementById('emp_division').value = 'Fotografer';
            document.getElementById('emp_position').value = '';
            document.getElementById('emp_base_salary').value = '2500000';
            document.getElementById('emp_meal_rate').value = '50000';
            document.getElementById('emp_overtime_rate').value = '75000';
            document.getElementById('emp_bonus_rate').value = '100000';
            document.getElementById('emp_bank_name').value = 'BCA';
            document.getElementById('emp_bank_account').value = '';
            document.getElementById('employeeModalTitle').innerHTML = '<i class="fa-solid fa-user-plus" style="color: var(--primary); margin-right: 6px;"></i> Tambah Personal Kru &amp; Gaji';
            document.getElementById('employeeModal').style.display = 'flex';
        }

        function closeEmployeeModal() {
            document.getElementById('employeeModal').style.display = 'none';
        }

        function editEmployee(empEncoded) {
            let emp = empEncoded;
            if (typeof empEncoded === 'string') {
                try { emp = JSON.parse(decodeURIComponent(empEncoded)); } catch(e) { try { emp = JSON.parse(empEncoded); } catch(err){} }
            }
            document.getElementById('emp_id').value = emp.id || '';
            document.getElementById('emp_name').value = emp.name || '';
            document.getElementById('emp_division').value = emp.division || 'Fotografer';
            document.getElementById('emp_position').value = emp.position || '';
            document.getElementById('emp_base_salary').value = emp.base_salary || 0;
            document.getElementById('emp_meal_rate').value = emp.meal_rate || 50000;
            document.getElementById('emp_overtime_rate').value = emp.overtime_rate || 75000;
            document.getElementById('emp_bonus_rate').value = emp.bonus_rate || 100000;
            document.getElementById('emp_bank_name').value = emp.bank_name || 'BCA';
            document.getElementById('emp_bank_account').value = emp.bank_account || '';
            document.getElementById('employeeModalTitle').innerHTML = '<i class="fa-solid fa-user-pen" style="color: var(--primary); margin-right: 6px;"></i> Edit Personal Kru &amp; Gaji';
            document.getElementById('employeeModal').style.display = 'flex';
        }

        async function saveEmployee(e) {
            if (e) e.preventDefault();
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const data = {
                id: document.getElementById('emp_id').value || null,
                name: document.getElementById('emp_name').value,
                division: document.getElementById('emp_division').value,
                position: document.getElementById('emp_position').value,
                base_salary: document.getElementById('emp_base_salary').value || 0,
                meal_rate: document.getElementById('emp_meal_rate').value || 0,
                overtime_rate: document.getElementById('emp_overtime_rate').value || 0,
                bonus_rate: document.getElementById('emp_bonus_rate').value || 0,
                bank_name: document.getElementById('emp_bank_name').value,
                bank_account: document.getElementById('emp_bank_account').value,
            };

            try {
                const res = await fetch('/api/finance/employees', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify(data)
                });
                const json = await res.json();
                if (json.success) {
                    showToast(json.message || 'Data kru berhasil disimpan ke database!', 'success');
                    closeEmployeeModal();
                    loadAnalyticsData();
                } else {
                    showToast('Gagal menyimpan kru: ' + (json.message || 'Terjadi kesalahan sistem'), 'error');
                }
            } catch (err) {
                console.error(err);
                showToast('Gagal menyimpan kru', 'error');
            }
        }

        async function deleteEmployee(id) {
            const ok = await window.confirmModal({ title: 'Hapus Personal Kru', message: 'Yakin ingin menghapus personal kru ini dari database?', confirmText: 'Hapus', danger: true });
            if (!ok) return;
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            try {
                const res = await fetch('/api/finance/employees/' + id, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrfToken }
                });
                const json = await res.json();
                if (json.success) {
                    showToast('Personal kru berhasil dihapus dari database', 'success');
                    loadAnalyticsData();
                } else {
                    showToast('Gagal menghapus kru', 'error');
                }
            } catch (err) {
                console.error(err);
                showToast('Gagal menghapus kru', 'error');
            }
        }

        async function resetSampleDataPrompt() {
            const counts = window._lastSampleCounts || { total: 0 };
            if ((counts.total || 0) <= 0) {
                const btnReset = document.getElementById('btnResetSampleData');
                if (btnReset) btnReset.style.display = 'none';
                showToast('Tidak ada data sampel yang perlu dibersihkan.', 'success');
                return;
            }
            const detailMsg = `Akan menghapus HANYA data bertanda sampel (is_sample = true) dan membuat backup otomatis terlebih dahulu:\n`
                + `• Booking sampel: ${counts.bookings || 0}\n`
                + `• Pengeluaran sampel: ${counts.expenses || 0}\n`
                + `• Kru sampel: ${counts.employees || 0}\n`
                + `• Ulasan klien sampel: ${counts.reviews || 0}\n`
                + `• Evaluasi kerja sampel: ${counts.evaluations || 0}\n\n`
                + `Total data sampel: ${counts.total || 0}. Data transaksi asli Anda akan tetap aman.`;
            const confirmed = await window.confirmModal({
                title: 'Bersihkan Data Sampel',
                message: detailMsg,
                confirmText: 'Hapus Data Sampel',
                danger: true,
                requireText: 'HAPUS DATA SAMPEL',
                placeholder: 'HAPUS DATA SAMPEL'
            });
            if (!confirmed) return;

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            try {
                const res = await fetch('/api/finance/reset-sample-data', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ confirmation_text: confirmed })
                });
                const json = await res.json();
                if (json.success) {
                    showToast(json.message, 'success');
                    setTimeout(() => { window.location.reload(); }, 800);
                } else {
                    await window.confirmModal({ title: 'Gagal', message: json.message || 'Gagal mereset data sampel', confirmText: 'Tutup', cancelText: 'OK' });
                }
            } catch (err) {
                console.error(err);
                await window.confirmModal({ title: 'Kesalahan Jaringan', message: 'Gagal menghubungi server untuk reset data', confirmText: 'Tutup', cancelText: 'OK' });
            }
        }

        function printCrewSlip() {
            if (!currentSelectedCrew) return;
            const printContent = document.getElementById('printableSlipArea').innerHTML;
            const printWindow = window.open('', '_blank', 'width=750,height=650');
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Slip Gaji - ${window.escapeHtml(currentSelectedCrew.name || '')}</title>
                    <style>
                        body { font-family: 'Inter', -apple-system, sans-serif; padding: 30px; color: #181c32; }
                        .badge { padding: 4px 8px; border-radius: 6px; font-size: 11px; }
                        table { width: 100%; border-collapse: collapse; }
                        @media print {
                            body { padding: 10px; }
                        }
                    </style>
                </head>
                <body>
                    <div style="text-align: center; margin-bottom: 24px; border-bottom: 2px solid #334155; padding-bottom: 14px;">
                        <h2 style="margin:0; font-size: 20px;">SLIP PENGGAJIAN KARYAWAN</h2>
                        <div style="font-size: 13px; color: #64748b; margin-top: 4px;">{{ $sharedBusinessName ?? 'PENAPICT' }} &bull; Periode: ${document.getElementById('report_period')?.innerText || 'Bulan Berjalan'}</div>
                    </div>
                    <div style="margin-bottom: 16px;">
                        <strong>Nama:</strong> ${window.escapeHtml(currentSelectedCrew.name || '-')} <br>
                        <strong>Jabatan / Divisi:</strong> ${window.escapeHtml(currentSelectedCrew.position || currentSelectedCrew.division || '-')}
                    </div>
                    ${printContent}
                    <div style="display: flex; justify-content: space-between; margin-top: 50px;">
                        <div style="text-align: center;">
                            <p style="margin-bottom: 60px;">Penerima,</p>
                            <p><strong>(${window.escapeHtml(currentSelectedCrew.name || '-')})</strong></p>
                        </div>
                        <div style="text-align: center;">
                            <p style="margin-bottom: 60px;">Finance / Pimpinan Studio,</p>
                            <p><strong>(.......................................)</strong></p>
                        </div>
                    </div>
                </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.focus();
            setTimeout(() => {
                printWindow.print();
            }, 400);
        }

        function printAllCrewRecap() {
            window.open('/hris/recap/print', '_blank');
        }

        async function loadAnalyticsData() {
            try {
                let url = '/api/finance/analytics';
                const params = [];
                const unitSel = document.getElementById('filter_business_unit')?.value || 'all';
                params.push(`business_unit=${encodeURIComponent(unitSel)}`);
                if (currentFilterStart && currentFilterEnd) {
                    const formatDateParam = (d) => {
                        if (d instanceof Date) {
                            const y = d.getFullYear();
                            const m = String(d.getMonth() + 1).padStart(2, '0');
                            const day = String(d.getDate()).padStart(2, '0');
                            return `${y}-${m}-${day}`;
                        }
                        return d;
                    };
                    params.push(`start=${formatDateParam(currentFilterStart)}`);
                    params.push(`end=${formatDateParam(currentFilterEnd)}`);
                }
                if (params.length > 0) url += '?' + params.join('&');
                const res = await fetch(url);
                if (!res.ok) {
                    console.error("HTTP error fetching analytics:", res.status);
                    return;
                }
                const json = await res.json();
                if (!json.success || !json.data) return;

                const d = json.data;

                if (d.penaplus && typeof renderPenaplusPanel === 'function') {
                    renderPenaplusPanel(d.penaplus);
                }

                // 1. Team Tab
                try {
                    if (d.team) {
                    const totalCrew = parseInt(d.team.total_crew, 10) || 0;
                    const totalSalary = parseFloat(d.team.total_salary) || 0;
                    const avgRating = parseFloat(d.team.avg_rating) || 0;
                    const totalReviews = parseInt(d.team.total_reviews, 10) || 0;

                    let totalClosing = 0;
                    if (Array.isArray(d.team.marketing)) {
                        totalClosing = d.team.marketing.reduce((sum, m) => sum + (parseInt(m.closing, 10) || 0), 0);
                    }

                    if (document.getElementById('stat_team_crew')) {
                        document.getElementById('stat_team_crew').innerText = totalCrew + ' Orang';
                    }
                    if (document.getElementById('stat_team_salary')) {
                        document.getElementById('stat_team_salary').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(totalSalary);
                    }
                    if (document.getElementById('stat_team_rating')) {
                        const starIcon = avgRating > 0 ? 'fa-solid' : 'fa-regular';
                        document.getElementById('stat_team_rating').innerHTML = `<i class="${starIcon} fa-star"></i> ` + avgRating.toFixed(1) + ' <span style="font-size: 14px; color: var(--text-muted); font-weight: 500;">/ 5.0</span>';
                    }
                    if (document.getElementById('stat_team_closing')) {
                        document.getElementById('stat_team_closing').innerText = totalClosing + ' Leads';
                    }
                    if (document.getElementById('score_client_reviews')) {
                        document.getElementById('score_client_reviews').innerText = avgRating.toFixed(1);
                    }
                    if (document.getElementById('score_client_pct')) {
                        document.getElementById('score_client_pct').innerText = totalReviews > 0 ? (Math.round((avgRating / 5) * 100) + '% Klien Puas (' + totalReviews + ' Ulasan)') : 'Belum ada ulasan masuk';
                    }
                    if (document.getElementById('score_client_stars')) {
                        let starsHtml = '';
                        for (let s = 1; s <= 5; s++) {
                            if (s <= Math.floor(avgRating)) {
                                starsHtml += '<i class="fa-solid fa-star"></i>';
                            } else if (s - 0.5 <= avgRating) {
                                starsHtml += '<i class="fa-solid fa-star-half-stroke"></i>';
                            } else {
                                starsHtml += '<i class="fa-regular fa-star"></i>';
                            }
                        }
                        document.getElementById('score_client_stars').innerHTML = starsHtml;
                    }
                    
                    // Render Crew Table
                    const tbodyCrews = document.getElementById('tbody_team_crews');
                    if (tbodyCrews && Array.isArray(d.team.crew_list)) {
                        if (d.team.crew_list.length === 0) {
                            tbodyCrews.innerHTML = `<tr><td colspan="9" class="empty-row" style="text-align: center; color: var(--text-muted); padding: 32px;"><i class="fa-solid fa-users" style="font-size: 26px; opacity: 0.35; margin-bottom: 8px; display: block;"></i>Belum ada data karyawan/payroll di HRIS. Kelola karyawan dan terbitkan slip gaji melalui menu <a href="/hris" style="color: var(--primary); font-weight: 600;">HRIS Payroll</a>.</td></tr>`;
                        } else {
                            tbodyCrews.innerHTML = d.team.crew_list.map(c => `
                                <tr>
                                    <td>
                                        <strong>${window.escapeHtml(c.name || '-')}</strong>
                                        <div style="font-size: 10px; color: ${c.payroll_source === 'HRIS Payroll' ? '#15803d' : '#64748b'}; font-weight: 600;">${window.escapeHtml(c.payroll_source || 'HRIS Payroll')}</div>
                                    </td>
                                    <td><span class="badge" style="background:#e0f2fe; color:#0369a1; padding:4px 8px; border-radius:6px; font-size:11px; font-weight:600;">${window.escapeHtml(c.position || c.division || '-')}</span></td>
                                    <td style="text-align: center;"><strong>${c.sessions} Sesi</strong></td>
                                    <td style="text-align: right;">Rp ${new Intl.NumberFormat('id-ID').format(c.base_salary)}</td>
                                    <td style="text-align: right;">Rp ${new Intl.NumberFormat('id-ID').format(c.meal_transport)}</td>
                                    <td style="text-align: right;">Rp ${new Intl.NumberFormat('id-ID').format(c.overtime)}</td>
                                    <td style="text-align: right; color:#10b981; font-weight:600;">Rp ${new Intl.NumberFormat('id-ID').format(c.bonus)}</td>
                                    <td style="text-align: right; font-weight:700;">Rp ${new Intl.NumberFormat('id-ID').format(c.net_salary)}</td>
                                    <td style="text-align: center; white-space: nowrap;">
                                        <button class="btn btn-sm btn-primary" onclick="openCrewSlipModal('${encodeURIComponent(JSON.stringify(c))}')" style="font-size: 11px; padding: 4px 10px; border-radius: 6px; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;" title="Lihat Rincian Slip Gaji">
                                            <i class="fa-solid fa-file-invoice-dollar"></i> Slip
                                        </button>
                                    </td>
                                </tr>
                            `).join('');
                        }
                    }

                    // Render Office Evaluations Table
                    const tbodyOffice = document.getElementById('tbody_office_evals');
                    if (tbodyOffice && Array.isArray(d.team.office_evaluations)) {
                        if (d.team.office_evaluations.length === 0) {
                            tbodyOffice.innerHTML = `<tr><td colspan="7" class="empty-row" style="text-align: center; color: var(--text-muted); padding: 16px;">Belum ada data evaluasi kantor. Klik "+ Catat Evaluasi Kantor" untuk menambah.</td></tr>`;
                        } else {
                            tbodyOffice.innerHTML = d.team.office_evaluations.map(oe => `
                                <tr>
                                    <td><strong>${window.escapeHtml(oe.editor_name || '-')}</strong></td>
                                    <td>${window.escapeHtml(oe.production_staff_name || '-')}</td>
                                    <td><span class="badge" style="background:#fee2e2; color:#b91c1c; font-weight:700; padding:3px 8px; border-radius:6px; font-size:11px;">${window.escapeHtml(oe.fast_edit_type || '-')}</span></td>
                                    <td>${oe.edit_completion_hours ? window.escapeHtml(String(oe.edit_completion_hours)) + ' Jam' : '-'}</td>
                                    <td><span class="badge" style="background:#dcfce7; color:#15803d; font-weight:600; padding:3px 8px; border-radius:6px; font-size:11px;"><i class="fa-solid fa-check"></i> ${window.escapeHtml(oe.edit_status || '-')}</span></td>
                                    <td><span class="badge" style="background:#e0f2fe; color:#0369a1; padding:3px 8px; border-radius:6px; font-size:11px;">${window.escapeHtml(oe.print_status || '-')}</span></td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        <button class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; margin-right: 4px;" onclick="editOfficeEval('${encodeURIComponent(JSON.stringify(oe))}')" title="Edit Evaluasi"><i class="fa-solid fa-pen-to-square" style="color: #6366f1;"></i></button>
                                        <button class="btn btn-outline" style="padding: 3px 8px; font-size: 11px;" onclick="deleteOfficeEval(${oe.id})" title="Hapus"><i class="fa-solid fa-trash" style="color: #ef4444;"></i></button>
                                    </td>
                                </tr>
                            `).join('');
                        }
                    }

                    // Render Reviews Table
                    const tbodyRev = document.getElementById('tbody_client_reviews');
                    if (tbodyRev && Array.isArray(d.team.reviews)) {
                        if (d.team.reviews.length === 0) {
                            tbodyRev.innerHTML = `<tr><td colspan="5" class="empty-row" style="text-align: center; color: var(--text-muted); padding: 16px;">Belum ada review klien masuk.</td></tr>`;
                        } else {
                            tbodyRev.innerHTML = d.team.reviews.map(r => `
                                <tr>
                                    <td><strong>${window.escapeHtml(r.client_name || '-')}</strong></td>
                                    <td>${window.escapeHtml(r.field_crew_names || '-')}</td>
                                    <td><span style="color:#f59e0b; font-weight:700;"><i class="fa-solid fa-star"></i> ${Number(r.rating_overall || 0)}.0</span></td>
                                    <td style="font-size: 12px; color: #475569;">"${window.escapeHtml(r.review_comment || '-')}"</td>
                                    <td style="text-align: right;">
                                        <button class="btn btn-outline" style="padding: 3px 8px; font-size: 11px;" onclick="deleteClientReview(${r.id})"><i class="fa-solid fa-trash" style="color: #ef4444;"></i></button>
                                    </td>
                                </tr>
                            `).join('');
                        }
                    }

                    // Render Marketing Table
                    const tbodyMkt = document.getElementById('tbody_team_marketing');
                    if (tbodyMkt && Array.isArray(d.team.marketing)) {
                        if (d.team.marketing.length === 0) {
                            tbodyMkt.innerHTML = `<tr><td colspan="6" class="empty-row" style="text-align: center; color: var(--text-muted); padding: 24px;">Belum ada data marketing atau booking. Tambahkan kru divisi Marketing / Admin CS untuk memantau performa leads dan komisi closing.</td></tr>`;
                        } else {
                            tbodyMkt.innerHTML = d.team.marketing.map(m => `
                                <tr>
                                    <td><strong>${escapeHtml(m.name)}</strong></td>
                                    <td>${m.leads} Leads</td>
                                    <td><strong>${m.closing} Booking</strong></td>
                                    <td><span class="badge" style="background:#dcfce7; color:#15803d; font-weight:700; padding:4px 8px; border-radius:6px;">${escapeHtml(m.rate)}</span></td>
                                    <td>Rp ${new Intl.NumberFormat('id-ID').format(m.omset)}</td>
                                    <td style="color:#10b981; font-weight:700;">Rp ${new Intl.NumberFormat('id-ID').format(m.commission)}</td>
                                </tr>
                            `).join('');
                        }
                    }
                }
            } catch(errTeam) {
                console.error("Gagal render Tab Tim:", errTeam);
            }

                // 2. Packages Tab
                try {
                    if (d.packages) {
                    const elMostPop = document.getElementById('stat_pkg_most_popular');
                    const elMostPopDesc = document.getElementById('stat_pkg_most_popular_desc');
                    if (elMostPop) {
                        if (d.packages.most_popular && d.packages.most_popular.sold > 0) {
                            elMostPop.innerText = d.packages.most_popular.name;
                            if (elMostPopDesc) elMostPopDesc.innerText = `${d.packages.most_popular.sold}x Terjual (Omset: Rp ${new Intl.NumberFormat('id-ID').format(d.packages.most_popular.omset)})`;
                        } else {
                            elMostPop.innerText = '-';
                            if (elMostPopDesc) elMostPopDesc.innerText = 'Belum ada transaksi booking tercatat';
                        }
                    }

                    const elMostProf = document.getElementById('stat_pkg_most_profitable');
                    const elMostProfDesc = document.getElementById('stat_pkg_most_profitable_desc');
                    if (elMostProf) {
                        if (d.packages.most_profitable && (d.packages.most_profitable.profit > 0 || d.packages.most_profitable.margin > 0)) {
                            elMostProf.innerText = d.packages.most_profitable.name;
                            if (elMostProfDesc) elMostProfDesc.innerText = `Margin ${d.packages.most_profitable.margin}% (Laba: Rp ${new Intl.NumberFormat('id-ID').format(d.packages.most_profitable.profit)})`;
                        } else {
                            elMostProf.innerText = '-';
                            if (elMostProfDesc) elMostProfDesc.innerText = 'Belum ada data profit paket';
                        }
                    }

                    if (d.sample_counts) {
                        window._lastSampleCounts = d.sample_counts;
                        const btnReset = document.getElementById('btnResetSampleData');
                        const badgeReset = document.getElementById('sampleDataCountBadge');
                        if (badgeReset) badgeReset.innerText = d.sample_counts.total || 0;
                        if (btnReset) btnReset.style.display = (d.sample_counts.total > 0) ? 'inline-flex' : 'none';
                    }

                    const elLeastPop = document.getElementById('stat_pkg_least_popular');
                    const elLeastPopDesc = document.getElementById('stat_pkg_least_popular_desc');
                    if (elLeastPop) {
                        if (d.packages.insufficient_comparison) {
                            elLeastPop.innerText = '-';
                            if (elLeastPopDesc) elLeastPopDesc.innerText = 'Data belum cukup untuk dibandingkan (minimal 3 paket)';
                        } else if (d.packages.least_popular) {
                            elLeastPop.innerText = d.packages.least_popular.name;
                            if (elLeastPopDesc) elLeastPopDesc.innerText = `${d.packages.least_popular.sold}x Terjual (Evaluasi harga / jadikan bonus)`;
                        } else {
                            elLeastPop.innerText = '-';
                            if (elLeastPopDesc) elLeastPopDesc.innerText = 'Belum ada paket yang terdaftar';
                        }
                    }

                    const elTopAddon = document.getElementById('stat_pkg_top_addon');
                    const elTopAddonDesc = document.getElementById('stat_pkg_top_addon_desc');
                    if (elTopAddon) {
                        if (d.packages.top_addon && d.packages.top_addon.sold > 0) {
                            elTopAddon.innerText = d.packages.top_addon.item;
                            if (elTopAddonDesc) elTopAddonDesc.innerText = `${d.packages.top_addon.sold} Klien memilih add-on ini (+Rp ${new Intl.NumberFormat('id-ID').format(d.packages.top_addon.revenue)})`;
                        } else {
                            elTopAddon.innerText = '-';
                            if (elTopAddonDesc) elTopAddonDesc.innerText = 'Belum ada add-on yang dipesan';
                        }
                    }

                    // Render Packages List Table
                    const tbodyPkgs = document.getElementById('tbody_packages_list');
                    if (tbodyPkgs && Array.isArray(d.packages.list)) {
                        if (d.packages.list.length === 0) {
                            tbodyPkgs.innerHTML = `<tr><td colspan="11" class="empty-row" style="text-align: center; color: var(--text-muted); padding: 24px;">Belum ada master paket foto. Klik <strong>"+ Tambah Paket & HPP"</strong> untuk mendaftarkan paket dan rincian biaya modalnya.</td></tr>`;
                        } else {
                            tbodyPkgs.innerHTML = d.packages.list.map(p => {
                                const jsonStr = encodeURIComponent(JSON.stringify(p));
                                let badgeMargin = 'background:#dcfce7; color:#15803d;';
                                if (p.margin < 30) badgeMargin = 'background:#fee2e2; color:#dc2626;';
                                else if (p.margin < 50) badgeMargin = 'background:#fef3c7; color:#b45309;';

                                let evalHtml = '';
                                if (p.sold === 0) {
                                    evalHtml = `<span class="badge" style="background:#fee2e2; color:#dc2626; font-size:10px;"><i class="fa-solid fa-triangle-exclamation"></i> Belum Ada Peminat (0 Order)</span><div style="font-size:10px; color:#64748b; margin-top:2px;">Saran: Beri promo launching / perbaiki harga</div>`;
                                } else if (p.margin >= 60) {
                                    evalHtml = `<span class="badge" style="background:#dcfce7; color:#15803d; font-size:10px;"><i class="fa-solid fa-circle-check"></i> Margin Sehat (High Profit)</span><div style="font-size:10px; color:#15803d; margin-top:2px;">Paket sangat menguntungkan</div>`;
                                } else if (p.margin < 35) {
                                    evalHtml = `<span class="badge" style="background:#fef3c7; color:#b45309; font-size:10px;"><i class="fa-solid fa-arrow-trend-down"></i> Margin Tipis (<35%)</span><div style="font-size:10px; color:#64748b; margin-top:2px;">Saran: Nego vendor atau naikkan harga</div>`;
                                } else {
                                    evalHtml = `<span class="badge" style="background:#e0f2fe; color:#0369a1; font-size:10px;"><i class="fa-solid fa-thumbs-up"></i> Performa Standar</span>`;
                                }

                                const actionBtn = p.id ? `
                                    <div style="display:flex; gap:4px; justify-content:center;">
                                        <button class="btn btn-outline" style="padding: 4px 8px; font-size: 11px;" title="Edit Paket" onclick="editPackage('${jsonStr}')"><i class="fa-solid fa-pen"></i></button>
                                        <button class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; color:#ef4444; border-color:#fca5a5;" title="Hapus Paket" onclick="deletePackage('${p.uuid || p.id}')"><i class="fa-solid fa-trash"></i></button>
                                    </div>
                                ` : `<span style="font-size:10px; color:var(--text-muted);">-</span>`;

                                return `
                                <tr>
                                    <td><strong>${escapeHtml(p.name)}</strong></td>
                                    <td><span class="badge" style="background:#f1f5f9; color:#334155;">${escapeHtml(p.category)}</span></td>
                                    <td style="font-weight:600;">Rp ${new Intl.NumberFormat('id-ID').format(p.price)}</td>
                                    <td style="font-size: 11px; color: #475569; line-height: 1.4;">
                                        <div>• Cetak: Rp ${new Intl.NumberFormat('id-ID').format(p.cost_cetak || 0)}</div>
                                        <div>• Bingkai: Rp ${new Intl.NumberFormat('id-ID').format(p.cost_bingkai || 0)}</div>
                                        <div>• Album: Rp ${new Intl.NumberFormat('id-ID').format(p.cost_album || 0)}</div>
                                        <div>• Kru: Rp ${new Intl.NumberFormat('id-ID').format(p.cost_kru || 0)}</div>
                                        ${Number(p.ops_cost || 0) > 0 ? `<div style="color:#b45309;">• Ops Booking: Rp ${new Intl.NumberFormat('id-ID').format(p.ops_cost)}</div>` : ''}
                                        ${Number(p.linked_expenses || 0) > 0 ? `<div style="color:#dc2626; font-weight:600;">• Pengeluaran Acara: Rp ${new Intl.NumberFormat('id-ID').format(p.linked_expenses)}</div>` : ''}
                                    </td>
                                    <td style="font-weight:700; color:#d97706;">Rp ${new Intl.NumberFormat('id-ID').format(Number(p.sold || 0) > 0 ? (p.total_hpp ?? p.hpp ?? 0) : (p.hpp ?? 0))}</td>
                                    <td style="text-align: center;"><span class="badge" style="background:#f8fafc; border:1px solid #e2e8f0; font-weight:700;">${p.sold}x</span></td>
                                    <td>Rp ${new Intl.NumberFormat('id-ID').format(p.omset)}</td>
                                    <td style="color:#10b981; font-weight:700;">Rp ${new Intl.NumberFormat('id-ID').format(p.profit)}</td>
                                    <td><span class="badge" style="${badgeMargin}; font-weight:700;">${p.margin}%</span></td>
                                    <td>${evalHtml}</td>
                                    <td style="text-align:center;">${actionBtn}</td>
                                </tr>
                                `;
                            }).join('');
                        }
                    }

                    // Render Add-Ons Table
                    const tbodyAddons = document.getElementById('tbody_addons_list');
                    if (tbodyAddons && Array.isArray(d.packages.addons)) {
                        if (d.packages.addons.length === 0) {
                            tbodyAddons.innerHTML = `<tr><td colspan="8" class="empty-row" style="text-align: center; color: var(--text-muted); padding: 20px;">Belum ada data produk tambahan (Add-On). Klik <strong>"+ Tambah Add-On"</strong> untuk menambahkan.</td></tr>`;
                        } else {
                            tbodyAddons.innerHTML = d.packages.addons.map(a => {
                                const jsonStr = encodeURIComponent(JSON.stringify(a));
                                const actionBtn = a.id ? `
                                    <div style="display:flex; gap:4px; justify-content:center;">
                                        <button class="btn btn-outline" style="padding: 3px 6px; font-size: 10px;" title="Edit Add-On" onclick="editAddon('${jsonStr}')"><i class="fa-solid fa-pen"></i></button>
                                        <button class="btn btn-outline" style="padding: 3px 6px; font-size: 10px; color:#ef4444; border-color:#fca5a5;" title="Hapus Add-On" onclick="deleteAddon('${a.uuid || a.id}')"><i class="fa-solid fa-trash"></i></button>
                                    </div>
                                ` : `<span style="font-size:10px; color:var(--text-muted);">-</span>`;

                                return `
                                <tr>
                                    <td><strong>${escapeHtml(a.item)}</strong></td>
                                    <td><span class="badge" style="background:#f1f5f9; color:#475569; font-size:11px;">${escapeHtml(a.category)}</span></td>
                                    <td>Rp ${new Intl.NumberFormat('id-ID').format(a.price)}</td>
                                    <td style="color:#d97706;">Rp ${new Intl.NumberFormat('id-ID').format(a.hpp)}</td>
                                    <td style="text-align: center;"><strong>${a.sold}x</strong></td>
                                    <td style="color:#10b981; font-weight:700;">Rp ${new Intl.NumberFormat('id-ID').format(a.revenue)}</td>
                                    <td style="color:#0284c7; font-weight:700;">Rp ${new Intl.NumberFormat('id-ID').format(a.profit)}</td>
                                    <td style="text-align: center;">${actionBtn}</td>
                                </tr>
                                `;
                            }).join('');
                        }
                    }

                    // Render Seasonal Trends Container
                    const containerTrends = document.getElementById('container_seasonal_trends');
                    if (containerTrends) {
                        if (!d.packages.peak_season && !d.packages.low_season) {
                            containerTrends.innerHTML = `
                                <div style="background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 12px; padding: 24px; text-align: center; color: var(--text-muted); font-size: 13px;">
                                    <i class="fa-regular fa-calendar-xmark" style="font-size: 24px; margin-bottom: 8px; color: #94a3b8; display: block;"></i>
                                    Belum ada transaksi booking tercatat untuk menganalisis pola musiman.
                                    <div style="font-size: 11px; margin-top: 4px; color: #94a3b8;">Sistem akan mendeteksi tren musim ramai (Peak) dan sepi (Low) secara otomatis saat jadwal booking terisi.</div>
                                </div>
                            `;
                        } else {
                            let peakHtml = '';
                            if (d.packages.peak_season) {
                                peakHtml = `
                                    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                            <strong style="color: #15803d; font-size: 13px;"><i class="fa-solid fa-fire"></i> PEAK SEASON (Bulan ${escapeHtml(d.packages.peak_season.month_name)})</strong>
                                            <span class="badge" style="background:#dcfce7; color:#15803d; font-weight:700;">${d.packages.peak_season.count} Acara (${d.packages.peak_season.pct}%)</span>
                                        </div>
                                        <p style="font-size: 12px; color: #166534; margin: 0;">${escapeHtml(d.packages.peak_season.message)}</p>
                                    </div>
                                `;
                            }
                            let lowHtml = '';
                            if (d.packages.low_season) {
                                lowHtml = `
                                    <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                            <strong style="color: #b45309; font-size: 13px;"><i class="fa-solid fa-cloud-sun"></i> LOW SEASON (Bulan ${escapeHtml(d.packages.low_season.month_name)})</strong>
                                            <span class="badge" style="background:#fef3c7; color:#b45309; font-weight:700;">${d.packages.low_season.count} Acara</span>
                                        </div>
                                        <p style="font-size: 12px; color: #92400e; margin: 0;">${escapeHtml(d.packages.low_season.message)}</p>
                                    </div>
                                `;
                            }

                            // 12 Months Mini Bar Distribution
                            let chartHtml = '';
                            if (Array.isArray(d.packages.seasonal_chart)) {
                                const maxMonthCount = Math.max(...d.packages.seasonal_chart.map(m => m.count), 1);
                                const barsHtml = d.packages.seasonal_chart.map(m => {
                                    const heightPct = Math.max(10, Math.round((m.count / maxMonthCount) * 100));
                                    const isPeak = d.packages.peak_season && d.packages.peak_season.month_name === m.full_name;
                                    const barColor = isPeak ? '#10b981' : (m.count > 0 ? '#6366f1' : '#cbd5e1');
                                    return `
                                        <div style="flex: 1; display: flex; flex-direction: column; align-items: center; gap: 4px;" title="${escapeHtml(m.full_name)}: ${m.count} Acara (Rp ${new Intl.NumberFormat('id-ID').format(m.revenue)})">
                                            <div style="font-size: 10px; font-weight: 700; color: ${barColor};">${m.count > 0 ? m.count : ''}</div>
                                            <div style="width: 100%; height: 50px; display: flex; align-items: flex-end; justify-content: center; background: #f1f5f9; border-radius: 4px;">
                                                <div style="width: 80%; height: ${heightPct}%; background: ${barColor}; border-radius: 4px 4px 0 0; transition: height 0.3s;"></div>
                                            </div>
                                            <div style="font-size: 9px; color: #64748b; font-weight: 600;">${escapeHtml(m.name)}</div>
                                        </div>
                                    `;
                                }).join('');

                                chartHtml = `
                                    <div style="background: white; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; margin-top: 10px;">
                                        <div style="font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 8px;"><i class="fa-solid fa-chart-column" style="color: #6366f1;"></i> Distribusi Booking Per Bulan (Jan - Des)</div>
                                        <div style="display: flex; gap: 6px; align-items: flex-end;">${barsHtml}</div>
                                    </div>
                                `;
                            }

                            containerTrends.innerHTML = peakHtml + lowHtml + chartHtml;
                        }
                    }
                }
            } catch(errPkg) {
                console.error("Gagal render Tab Paket:", errPkg);
            }

                // 3. Operations Tab
                try {
                    if (d.operations) {
                        const ops = d.operations;

                        // Top Stat Cards
                        if (document.getElementById('stat_ops_utilization')) {
                            document.getElementById('stat_ops_utilization').innerText = ops.studio_utilization || '0%';
                        }
                        if (document.getElementById('stat_ops_utilization_desc')) {
                            document.getElementById('stat_ops_utilization_desc').innerText = ops.studio_utilization_desc || '0 sesi terisi dari kuota';
                        }

                        if (document.getElementById('stat_ops_busiest_day')) {
                            document.getElementById('stat_ops_busiest_day').innerText = (ops.busiest_day && ops.busiest_day.name) ? ops.busiest_day.name : '-';
                        }
                        if (document.getElementById('stat_ops_busiest_day_desc')) {
                            if (ops.busiest_day && ops.busiest_day.name) {
                                const bCount = ops.busiest_day.count || ops.busiest_day.sessions || 0;
                                const bPct = ops.busiest_day.pct || ops.busiest_day.occupancy_pct || 0;
                                document.getElementById('stat_ops_busiest_day_desc').innerText = `${bCount} Acara (${bPct}% dari jadwal terisi)`;
                            } else {
                                document.getElementById('stat_ops_busiest_day_desc').innerText = 'Belum ada transaksi booking tercatat';
                            }
                        }

                    if (document.getElementById('stat_unpaid_receivables')) {
                        document.getElementById('stat_unpaid_receivables').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(ops.total_receivables || 0);
                    }
                    if (document.getElementById('stat_unpaid_receivables_desc')) {
                        const unpaidCount = Array.isArray(ops.unpaid_clients) ? ops.unpaid_clients.length : 0;
                        document.getElementById('stat_unpaid_receivables_desc').innerText = `${unpaidCount} Klien memiliki sisa pembayaran`;
                    }

                    if (document.getElementById('stat_ops_top_lead_source')) {
                        document.getElementById('stat_ops_top_lead_source').innerText = (ops.top_lead_source && ops.top_lead_source.channel) ? ops.top_lead_source.channel : '-';
                    }
                    if (document.getElementById('stat_ops_top_lead_source_desc')) {
                        if (ops.top_lead_source && ops.top_lead_source.channel) {
                            document.getElementById('stat_ops_top_lead_source_desc').innerText = `Menyumbang ${ops.top_lead_source.share_pct}% booking (${ops.top_lead_source.closing} closing)`;
                        } else {
                            document.getElementById('stat_ops_top_lead_source_desc').innerText = 'Belum ada data sumber klien';
                        }
                    }

                    // Cash Flow Overview
                    if (document.getElementById('cf_gross_revenue')) {
                        document.getElementById('cf_gross_revenue').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(ops.gross_revenue || 0);
                    }
                    if (document.getElementById('cf_cash_inflow')) {
                        document.getElementById('cf_cash_inflow').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(ops.cash_inflow || 0);
                    }
                    if (document.getElementById('cf_total_outflow')) {
                        document.getElementById('cf_total_outflow').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(ops.total_outflow || 0);
                    }
                    if (document.getElementById('cf_net_cash_flow')) {
                        const net = ops.net_cash_flow || 0;
                        const el = document.getElementById('cf_net_cash_flow');
                        el.innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(net);
                        el.style.color = net >= 0 ? '#15803d' : '#dc2626';
                    }

                    // Render Busiest Days (Senin - Minggu)
                    const containerDays = document.getElementById('container_busiest_days');
                    if (containerDays && Array.isArray(ops.day_distribution)) {
                        const totalDaysSessions = ops.day_distribution.reduce((acc, d) => acc + d.count, 0);
                        if (totalDaysSessions === 0) {
                            containerDays.innerHTML = `<div style="padding: 12px; background: #f8fafc; border-radius: 8px; color: var(--text-muted); font-size: 12px; text-align: center;"><i class="fa-regular fa-calendar-xmark" style="margin-right: 6px;"></i> Belum ada booking untuk menghitung beban hari studio.</div>`;
                        } else {
                            containerDays.innerHTML = ops.day_distribution.map(item => {
                                let barBg = '#94a3b8';
                                let statusTag = 'Sepi';
                                if (item.is_busiest) {
                                    barBg = '#10b981';
                                    statusTag = 'Paling Sibuk';
                                } else if (item.pct >= 30) {
                                    barBg = '#3b82f6';
                                    statusTag = 'Ramai';
                                } else if (item.pct > 0) {
                                    barBg = '#f59e0b';
                                    statusTag = 'Normal';
                                }
                                return `
                                    <div style="margin-bottom: 10px;">
                                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                                            <span><strong>${escapeHtml(item.day)}</strong> <span style="font-size: 11px; color: #64748b;">(${item.count} Sesi)</span></span>
                                            <strong style="color: ${barBg};">${item.pct}% (${statusTag})</strong>
                                        </div>
                                        <div style="height: 8px; background: #f1f5f9; border-radius: 4px; overflow: hidden;">
                                            <div style="width: ${Math.max(item.pct, item.count > 0 ? 5 : 0)}%; height: 100%; background: ${barBg}; border-radius: 4px; transition: width 0.3s;"></div>
                                        </div>
                                    </div>
                                `;
                            }).join('');
                        }
                    }

                    // Render Busiest Slots (Pagi, Siang, Sore, Malam)
                    const containerSlots = document.getElementById('container_busiest_slots');
                    if (containerSlots && Array.isArray(ops.slot_distribution)) {
                        const totalSlotSessions = ops.slot_distribution.reduce((acc, s) => acc + s.count, 0);
                        if (totalSlotSessions === 0) {
                            containerSlots.innerHTML = `<div style="padding: 12px; background: #f8fafc; border-radius: 8px; color: var(--text-muted); font-size: 12px; text-align: center;"><i class="fa-regular fa-clock" style="margin-right: 6px;"></i> Belum ada waktu sesi yang tercatat.</div>`;
                        } else {
                            containerSlots.innerHTML = ops.slot_distribution.map(item => {
                                let slotColor = item.is_busiest ? '#10b981' : (item.pct > 0 ? '#6366f1' : '#cbd5e1');
                                return `
                                    <div style="margin-bottom: 8px;">
                                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 3px;">
                                            <span>${escapeHtml(item.slot)}</span>
                                            <strong style="color: ${slotColor};">${item.count} Sesi (${item.pct}%)</strong>
                                        </div>
                                        <div style="height: 6px; background: #f1f5f9; border-radius: 3px; overflow: hidden;">
                                            <div style="width: ${Math.max(item.pct, item.count > 0 ? 5 : 0)}%; height: 100%; background: ${slotColor}; border-radius: 3px; transition: width 0.3s;"></div>
                                        </div>
                                    </div>
                                `;
                            }).join('');
                        }
                    }

                    // Tips Penjadwalan Otomatis
                    const containerTips = document.getElementById('container_busiest_tips');
                    if (containerTips) {
                        if (ops.busiest_day && ops.busiest_day.name) {
                            containerTips.innerHTML = `
                                <div style="font-size: 12px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 10px 12px; color: #92400e; margin-top: 10px;">
                                    <i class="fa-solid fa-lightbulb" style="color: #f59e0b; margin-right: 6px;"></i>
                                    <strong>Tips Penjadwalan:</strong> Hari <strong>${escapeHtml(ops.busiest_day.name)}</strong> adalah jadwal terpadat studio. Pastikan kru disiapkan maksimal dan tawarkan promo khusus untuk mengalihkan pemesanan ke hari lain yang sepi.
                                </div>
                            `;
                        } else {
                            containerTips.innerHTML = '';
                        }
                    }

                    // Render Lead Sources Table
                    const tbodyLeads = document.getElementById('tbody_lead_sources');
                    if (tbodyLeads && Array.isArray(ops.lead_sources)) {
                        if (ops.lead_sources.length === 0) {
                            tbodyLeads.innerHTML = `<tr><td colspan="5" class="empty-row" style="text-align: center; color: var(--text-muted); padding: 24px;"><i class="fa-solid fa-bullhorn" style="font-size: 20px; opacity: 0.35; margin-bottom: 6px; display: block;"></i>Belum ada data asal kedatangan klien. Sumber klien akan otomatis tercatat saat menambah booking baru atau klik "Ubah Asal" pada daftar piutang.</td></tr>`;
                        } else {
                            tbodyLeads.innerHTML = ops.lead_sources.map(ls => `
                                <tr>
                                    <td><strong>${window.escapeHtml(ls.channel || '-')}</strong></td>
                                    <td style="text-align: center;">${ls.leads} Klien</td>
                                    <td style="text-align: center;"><span class="badge" style="background:#dcfce7; color:#15803d; font-weight:700;">${ls.closing_rate ?? ((ls.leads > 0 ? Math.round((ls.closing / ls.leads) * 100) : 0) + '%')}</span></td>
                                    <td style="color:#10b981; font-weight:700;">Rp ${new Intl.NumberFormat('id-ID').format(ls.revenue)}</td>
                                    <td style="text-align: center;"><span class="badge" style="background:#f1f5f9; color:#475569; font-weight:700;">${ls.share_pct}%</span></td>
                                </tr>
                            `).join('');
                        }
                    }

                    // Render Unpaid Clients (Sisa Tagihan / Piutang)
                    const tbodyUnpaid = document.getElementById('tbody_unpaid_clients');
                    if (tbodyUnpaid && Array.isArray(ops.unpaid_clients)) {
                        if (ops.unpaid_clients.length === 0) {
                            tbodyUnpaid.innerHTML = `<tr><td colspan="9" class="empty-row" style="text-align: center; color: var(--text-muted); padding: 24px;"><i class="fa-solid fa-circle-check" style="font-size: 24px; color: #10b981; margin-bottom: 6px; display: block;"></i>Tidak ada sisa tagihan klien yang tertunda. Seluruh pembayaran acara telah lunas (100%).</td></tr>`;
                        } else {
                            tbodyUnpaid.innerHTML = ops.unpaid_clients.map(u => {
                                let badgeDueColor = '#334155';
                                let badgeDueBg = '#f1f5f9';
                                let badgeDueBorder = '#e2e8f0';
                                let dueIconHtml = '';
                                if (u.is_overdue) {
                                    badgeDueColor = '#dc2626';
                                    badgeDueBg = '#fef2f2';
                                    badgeDueBorder = '#fecaca';
                                    dueIconHtml = '<i class="fa-solid fa-triangle-exclamation" style="margin-right: 4px;"></i>';
                                } else if (u.days_diff <= 3) {
                                    badgeDueColor = '#d97706';
                                    badgeDueBg = '#fef3c7';
                                    badgeDueBorder = '#fde68a';
                                }

                                const safeClientAttr = window.escapeHtml(u.client_name || 'Klien');
                                const safeSourceAttr = window.escapeHtml(u.lead_source || 'Belum diisi');
                                const phoneNum = (u.client_phone || '').replace(/[^0-9]/g, '');
                                const dueNote = (u.pelunasan_due_date && u.pelunasan_due_date !== '-') ? ` (batas pelunasan: ${encodeURIComponent(u.pelunasan_due_date)})` : '';
                                const waMsg = `Halo Kak ${encodeURIComponent(u.client_name || '')}, kami dari {{ $sharedBusinessName ?? 'PENAPICT' }} menginfokan sisa tagihan untuk acara tanggal ${encodeURIComponent(u.event_date)} sebesar Rp ${new Intl.NumberFormat('id-ID').format(u.remaining)}${dueNote}. Mohon konfirmasi pelunasan sebelum batas waktu tersebut. Terima kasih!`;

                                return `
                                    <tr${u.is_overdue ? ' style="background: #fffafa;"' : ''}>
                                        <td><strong>${window.escapeHtml(u.client_name || 'Klien')}</strong></td>
                                        <td>${window.escapeHtml(u.event_date)}</td>
                                        <td><span class="badge" style="background:#f1f5f9; color:#334155; font-size:11px;">${window.escapeHtml(u.package_name)}</span></td>
                                        <td>
                                            <span class="badge" style="background:#e0f2fe; color:#0369a1; font-size:11px; cursor: pointer;" data-booking-id="${u.id}" data-client-name="${safeClientAttr}" data-lead-source="${safeSourceAttr}" onclick="openUpdateLeadSourceModal(this.dataset.bookingId, this.dataset.clientName, this.dataset.leadSource)" title="Klik untuk ubah asal channel">
                                                <i class="fa-solid fa-tag" style="margin-right: 3px;"></i>${window.escapeHtml(u.lead_source || 'Belum diisi')}
                                            </span>
                                        </td>
                                        <td style="font-weight: 600;">Rp ${new Intl.NumberFormat('id-ID').format(u.package_price)}</td>
                                        <td style="color: #10b981; font-weight: 600;">
                                            Rp ${new Intl.NumberFormat('id-ID').format(u.paid_amount)}
                                            ${u.verified_by ? `<div style="font-size:10px; color:#059669; font-weight:500; margin-top:2px;">Verif: ${window.escapeHtml(u.verified_by)}${u.verified_at ? ' (' + window.escapeHtml(u.verified_at) + ' WIB)' : ''}</div>` : (u.payment_status === 'Menunggu DP' ? `<div style="font-size:10px; color:#d97706; font-weight:500; margin-top:2px;">Menunggu Verifikasi DP</div>` : '')}
                                        </td>
                                        <td style="color: #ef4444; font-weight: 700;">Rp ${new Intl.NumberFormat('id-ID').format(u.remaining)}</td>
                                        <td>
                                            <span class="badge" style="background:${badgeDueBg}; color:${badgeDueColor}; border:1px solid ${badgeDueBorder}; font-weight:700; font-size:11px;">
                                                ${dueIconHtml}${window.escapeHtml(u.due_status)}
                                            </span>
                                        </td>
                                        <td style="text-align: center; white-space: nowrap;">
                                            <div style="display: inline-flex; gap: 4px;">
                                                <button class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; border-radius: 6px; color: #15803d; border-color: #86efac;" onclick="window.open('https://wa.me/${phoneNum}?text=${waMsg}', '_blank')" title="Kirim Reminder WA">
                                                    <i class="fa-brands fa-whatsapp" style="color: #10b981;"></i> WA
                                                </button>
                                                ${u.dp_proof_url ? `
                                                <a href="${window.escapeHtml(u.dp_proof_url)}" target="_blank" rel="noopener noreferrer" class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; border-radius: 6px; color: #1d4ed8; border-color: #93c5fd; background: #eff6ff; text-decoration: none;" title="Lihat Bukti Transfer">
                                                    <i class="fa-solid fa-receipt"></i> Bukti TF
                                                </a>` : ''}
                                                ${(Number(u.paid_amount || 0) <= 0 || u.payment_status === 'Menunggu DP') ? `
                                                <button class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; border-radius: 6px; color: #059669; border-color: #6ee7b7; background: #ecfdf5;" data-booking-id="${u.uuid || u.id}" data-client-name="${safeClientAttr}" data-dp-required="${Number(u.dp_required || 0)}" onclick="verifyBookingDpFinance(this.dataset.bookingId, this.dataset.dpRequired, this.dataset.clientName)" title="Verifikasi DP Transfer">
                                                    <i class="fa-solid fa-circle-check"></i> Verifikasi DP
                                                </button>` : ''}
                                                <button class="btn btn-primary" style="padding: 4px 8px; font-size: 11px; border-radius: 6px; background: #10b981; border-color: #10b981;" data-booking-id="${u.uuid || u.id}" data-client-name="${safeClientAttr}" onclick="settleClientPayment(this.dataset.bookingId, this.dataset.clientName)" title="Catat Pelunasan Tagihan Sekarang">
                                                    <i class="fa-solid fa-check"></i> Lunasi
                                                </button>
                                                <button class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; border-radius: 6px;" data-booking-id="${u.id}" data-client-name="${safeClientAttr}" data-lead-source="${safeSourceAttr}" onclick="openUpdateLeadSourceModal(this.dataset.bookingId, this.dataset.clientName, this.dataset.leadSource)" title="Ubah Asal Klien">
                                                    <i class="fa-solid fa-pen" style="color: #6366f1;"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                `;
                            }).join('');
                        }
                    }
                }
            } catch(errOps) {
                console.error("Gagal render Tab Operasional:", errOps);
            }

            } catch (e) {
                console.error("Gagal load analytics data:", e);
            }
        }

        // ================= OPERATIONAL SETTINGS & CRUD =================
        let currentOpsSetting = null;

        async function openOpsSettingsModal() {
            try {
                const res = await fetch('/api/finance/operations/settings');
                const json = await res.json();
                if (json.success && json.data) {
                    currentOpsSetting = json.data;
                    document.getElementById('ops_daily_quota').value = json.data.daily_quota_sessions || 5;
                    document.getElementById('ops_open_hour').value = json.data.open_hour || '08:00';
                    document.getElementById('ops_close_hour').value = json.data.close_hour || '21:00';
                    document.getElementById('ops_slot_duration').value = json.data.slot_duration_hours || 2;
                    document.getElementById('ops_notes').value = json.data.notes || '';
                }
            } catch(e) {
                console.warn('Gagal load ops settings:', e);
            }
            const modal = document.getElementById('opsSettingsModal');
            modal.style.display = 'flex';
            modal.style.alignItems = 'center';
            modal.style.justifyContent = 'center';
        }

        function closeOpsSettingsModal() {
            document.getElementById('opsSettingsModal').style.display = 'none';
        }

        async function saveOpsSettings(e) {
            e.preventDefault();
            const btn = document.getElementById('btn_save_ops_settings');
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...';

            const payload = {
                daily_quota_sessions: parseInt(document.getElementById('ops_daily_quota').value, 10),
                open_hour: document.getElementById('ops_open_hour').value,
                close_hour: document.getElementById('ops_close_hour').value,
                slot_duration_hours: parseInt(document.getElementById('ops_slot_duration').value, 10),
                notes: document.getElementById('ops_notes').value,
            };

            try {
                const res = await fetch('/api/finance/operations/settings', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify(payload)
                });
                const json = await res.json();
                if (json.success) {
                    showToast('Pengaturan kuota & jam studio berhasil disimpan!', 'fa-check');
                    closeOpsSettingsModal();
                    loadAnalyticsData();
                } else {
                    showToast('Gagal menyimpan: ' + (json.message || 'Terjadi kesalahan'), 'fa-triangle-exclamation');
                }
            } catch(err) {
                showToast('Gagal menghubungi server.', 'fa-triangle-exclamation');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Simpan Pengaturan';
            }
        }

        window.verifyBookingDpFinance = async function(bookingId, dpRequired, clientName) {
            const nominal = Number(dpRequired || 0);
            const confirmed = await window.confirmModal({
                title: 'Verifikasi Transfer DP',
                message: `Apakah bukti transfer DP untuk "${clientName}"${nominal > 0 ? ' (Rp ' + new Intl.NumberFormat('id-ID').format(nominal) + ')' : ''} sudah masuk ke rekening studio?`,
                confirmText: 'Ya, Verifikasi DP'
            });
            if (!confirmed) return;

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            try {
                const res = await fetch(`/api/bookings/${bookingId}/verify-dp`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken || ''
                    },
                    body: JSON.stringify(nominal > 0 ? { amount: nominal } : {})
                });
                const json = await res.json().catch(() => ({}));
                if (res.ok && json.success) {
                    showToast(`DP klien "${clientName}" berhasil diverifikasi dan tercatat di payments!`, 'fa-circle-check');
                    await fetchBookingsFinance();
                    await loadAnalyticsData();
                } else {
                    showToast(json.error || 'Gagal memverifikasi DP', 'error');
                }
            } catch (e) {
                console.error(e);
                showToast('Gagal terhubung ke server', 'error');
            }
        };

        async function settleClientPayment(bookingId, clientName) {
            const ok = await window.confirmModal({
                title: 'Konfirmasi Pelunasan',
                message: `Konfirmasi pelunasan sisa tagihan untuk klien "${clientName}"?\n\nStatus booking akan diubah menjadi "Lunas" dan sisa piutang menjadi Rp 0.`,
                confirmText: 'Ya, Lunasi'
            });
            if (!ok) {
                return;
            }

            try {
                const res = await fetch(`/api/finance/operations/settle-payment/${bookingId}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });
                const json = await res.json();
                if (json.success) {
                    showToast(`Sisa tagihan klien "${clientName}" berhasil dilunasi!`, 'fa-circle-check');
                    loadAnalyticsData();
                    if (typeof fetchBookingsFinance === 'function') fetchBookingsFinance();
                } else {
                    showToast('Gagal mencatat pelunasan: ' + (json.message || 'Terjadi kesalahan'), 'fa-triangle-exclamation');
                }
            } catch(e) {
                showToast('Gagal menghubungi server.', 'fa-triangle-exclamation');
            }
        }

        function openUpdateLeadSourceModal(bookingId, clientName, currentSource) {
            document.getElementById('uls_booking_id').value = bookingId;
            document.getElementById('uls_client_name').innerText = clientName;
            if (currentSource) {
                document.getElementById('uls_source_select').value = currentSource;
            }
            const modal = document.getElementById('updateLeadSourceModal');
            modal.style.display = 'flex';
            modal.style.alignItems = 'center';
            modal.style.justifyContent = 'center';
        }

        function closeUpdateLeadSourceModal() {
            document.getElementById('updateLeadSourceModal').style.display = 'none';
        }

        async function saveUpdateLeadSource(e) {
            e.preventDefault();
            const btn = document.getElementById('btn_save_uls');
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...';

            const payload = {
                booking_id: document.getElementById('uls_booking_id').value,
                lead_source: document.getElementById('uls_source_select').value
            };

            try {
                const res = await fetch('/api/finance/operations/update-lead-source', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify(payload)
                });
                const json = await res.json();
                if (json.success) {
                    showToast('Asal kedatangan klien berhasil diperbarui!', 'fa-circle-check');
                    closeUpdateLeadSourceModal();
                    loadAnalyticsData();
                } else {
                    showToast('Gagal memperbarui: ' + (json.message || 'Terjadi kesalahan'), 'fa-triangle-exclamation');
                }
            } catch(err) {
                showToast('Gagal menghubungi server.', 'fa-triangle-exclamation');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan';
            }
        }

        function editOfficeEval(oeEncoded) {
            let oe = oeEncoded;
            if (typeof oeEncoded === 'string') {
                try { oe = JSON.parse(decodeURIComponent(oeEncoded)); } catch(e) { try { oe = JSON.parse(oeEncoded); } catch(err){} }
            }
            document.getElementById('oe_id').value = oe.id || '';
            document.getElementById('oe_editor_name').value = oe.editor_name || '';
            document.getElementById('oe_prod_staff').value = oe.production_staff_name || '';
            document.getElementById('oe_service_type').value = oe.fast_edit_type || 'Normal';
            document.getElementById('oe_edit_status').value = oe.edit_status || 'On Time';
            document.getElementById('oe_completion_hours').value = oe.edit_completion_hours || '';
            document.getElementById('oe_quality_score').value = oe.quality_score || 5;
            document.getElementById('oe_print_deadline').value = oe.print_deadline_date ? oe.print_deadline_date.substring(0, 10) : '';
            document.getElementById('oe_ready_pickup').value = oe.ready_to_pickup_date ? oe.ready_to_pickup_date.substring(0, 10) : '';
            document.getElementById('oe_print_status').value = oe.print_status || 'Ready to Pick Up';
            document.getElementById('oe_notes').value = oe.office_notes || '';
            document.getElementById('officeEvalModal').style.display = 'flex';
        }

        function openOfficeEvalModal() {
            document.getElementById('oe_id').value = '';
            document.getElementById('oe_editor_name').value = '';
            document.getElementById('oe_prod_staff').value = '';
            document.getElementById('oe_completion_hours').value = '';
            document.getElementById('oe_print_deadline').value = '';
            document.getElementById('oe_ready_pickup').value = '';
            document.getElementById('oe_notes').value = '';
            document.getElementById('officeEvalModal').style.display = 'flex';
        }

        function closeOfficeEvalModal() {
            document.getElementById('officeEvalModal').style.display = 'none';
        }

        async function saveOfficeEvaluation() {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const data = {
                id: document.getElementById('oe_id').value || null,
                editor_name: document.getElementById('oe_editor_name').value,
                production_staff_name: document.getElementById('oe_prod_staff').value,
                fast_edit_type: document.getElementById('oe_service_type').value,
                edit_status: document.getElementById('oe_edit_status').value,
                edit_completion_hours: document.getElementById('oe_completion_hours').value,
                quality_score: document.getElementById('oe_quality_score').value,
                print_deadline_date: document.getElementById('oe_print_deadline').value,
                ready_to_pickup_date: document.getElementById('oe_ready_pickup').value,
                print_status: document.getElementById('oe_print_status').value,
                office_notes: document.getElementById('oe_notes').value,
            };

            const res = await fetch('/api/office-evaluations', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify(data)
            });

            const json = await res.json();
            if (json.success) {
                showToast('Penilaian kinerja office berhasil disimpan!', 'success');
                closeOfficeEvalModal();
                loadAnalyticsData();
            } else {
                showToast('Gagal menyimpan penilaian', 'error');
            }
        }

        async function deleteOfficeEval(id) {
            const ok = await window.confirmModal({ title: 'Hapus Evaluasi', message: 'Yakin ingin menghapus data evaluasi ini?', confirmText: 'Hapus', danger: true });
            if (!ok) return;
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const res = await fetch('/api/office-evaluations/' + id, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken }
            });
            const json = await res.json();
            if (json.success) {
                showToast('Data evaluasi berhasil dihapus', 'success');
                loadAnalyticsData();
            }
        }

        function openClientReviewModal() {
            document.getElementById('cr_client_name').value = '';
            document.getElementById('cr_client_phone').value = '';
            document.getElementById('cr_field_crew_names').value = '';
            document.getElementById('cr_review_comment').value = '';
            document.getElementById('clientReviewModal').style.display = 'flex';
        }

        function closeClientReviewModal() {
            document.getElementById('clientReviewModal').style.display = 'none';
        }

        async function saveClientReview() {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const tags = Array.from(document.querySelectorAll('input[name="cr_tags"]:checked')).map(el => el.value);
            const data = {
                client_name: document.getElementById('cr_client_name').value || 'Klien Studio',
                client_phone: document.getElementById('cr_client_phone').value || '-',
                field_crew_names: document.getElementById('cr_field_crew_names').value || 'Tim Lapangan',
                rating_overall: document.getElementById('cr_rating_overall').value,
                rating_field_crew: document.getElementById('cr_rating_overall').value,
                rating_punctuality: document.getElementById('cr_rating_overall').value,
                rating_hospitality: document.getElementById('cr_rating_overall').value,
                positive_tags: tags,
                review_comment: document.getElementById('cr_review_comment').value || 'Pelayanan memuaskan'
            };

            const res = await fetch('/api/reviews', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify(data)
            });

            const json = await res.json();
            if (json.success) {
                showToast('Ulasan klien berhasil disimpan!', 'success');
                closeClientReviewModal();
                loadAnalyticsData();
            } else {
                showToast('Gagal menyimpan ulasan klien', 'error');
            }
        }

        function copyClientReviewLink() {
            const url = window.location.origin + '/review';
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(url).then(() => {
                    showToast('Link Form Review Klien (Bintang 5) berhasil disalin: ' + url, 'success');
                }).catch(() => {
                    showToast('Link Form Review: ' + url, 'success');
                });
            } else {
                showToast('Link Form Review: ' + url, 'success');
            }
        }

        async function deleteClientReview(id) {
            const ok = await window.confirmModal({ title: 'Hapus Ulasan', message: 'Yakin ingin menghapus ulasan klien ini?', confirmText: 'Hapus', danger: true });
            if (!ok) return;
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const res = await fetch('/api/reviews/' + id, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken }
            });
            const json = await res.json();
            if (json.success) {
                showToast('Ulasan klien berhasil dihapus', 'success');
                loadAnalyticsData();
            }
        }

        // ==========================================
        // CRUD MASTER PAKET FOTO & RINCIAN HPP
        // ==========================================
        window._currentPkgRealContext = { sold: 0, omset: 0, opsCost: 0, linkedExpenses: 0, origPrice: 0 };

        function calcPackageHppPreview() {
            const price = parseFloat(document.getElementById('pkg_price').value) || 0;
            const cCetak = parseFloat(document.getElementById('pkg_cost_cetak').value) || 0;
            const cBingkai = parseFloat(document.getElementById('pkg_cost_bingkai').value) || 0;
            const cAlbum = parseFloat(document.getElementById('pkg_cost_album').value) || 0;
            const cKru = parseFloat(document.getElementById('pkg_cost_kru').value) || 0;
            const cLainnya = parseFloat(document.getElementById('pkg_cost_lainnya').value) || 0;

            const unitHpp = cCetak + cBingkai + cAlbum + cKru + cLainnya;
            const ctx = window._currentPkgRealContext || { sold: 0, omset: 0, opsCost: 0, linkedExpenses: 0, origPrice: 0 };
            const hasDbCosts = ctx.sold > 0 && (ctx.opsCost > 0 || ctx.linkedExpenses > 0);

            const revenue = (ctx.sold > 0 && ctx.omset > 0 && Math.abs(price - (ctx.origPrice || 0)) < 1)
                ? ctx.omset
                : (ctx.sold > 0 ? price * ctx.sold : price);

            const effectiveOps = ctx.sold > 0
                ? (ctx.opsCost > 0 ? ctx.opsCost : unitHpp * ctx.sold)
                : unitHpp;

            const totalModal = effectiveOps + (ctx.sold > 0 ? ctx.linkedExpenses : 0);
            const profit = Math.max(0, revenue - totalModal);
            const margin = revenue > 0 ? Math.round((profit / revenue) * 100) : 0;

            const nf = new Intl.NumberFormat('id-ID');
            const hppLabel = document.getElementById('preview_pkg_hpp_label');
            const profitLabel = document.getElementById('preview_pkg_profit_label');
            if (hppLabel) {
                hppLabel.innerText = hasDbCosts ? 'TOTAL MODAL & BIAYA' : 'TOTAL MODAL (HPP)';
            }
            if (profitLabel) {
                profitLabel.innerText = hasDbCosts ? 'PROFIT BERSIH TERCATAT' : 'ESTIMASI LABA BERSIH';
            }

            document.getElementById('preview_pkg_hpp').innerText = 'Rp ' + nf.format(totalModal);
            document.getElementById('preview_pkg_profit').innerText = 'Rp ' + nf.format(profit);
            document.getElementById('preview_pkg_margin').innerText = margin + '%';
        }

        function openPackageModal() {
            window._currentPkgRealContext = { sold: 0, omset: 0, opsCost: 0, linkedExpenses: 0, origPrice: 0 };
            document.getElementById('pkg_linked_costs_box').style.display = 'none';
            document.getElementById('packageModalTitle').innerHTML = '<i class="fa-solid fa-camera-retro" style="color: #6366f1; margin-right: 6px;"></i> Tambah Paket Foto &amp; Rincian HPP';
            document.getElementById('pkg_id').value = '';
            document.getElementById('pkg_name').value = '';
            document.getElementById('pkg_category').value = 'Wedding';
            document.getElementById('pkg_price').value = '';
            if (document.getElementById('pkg_business_unit')) document.getElementById('pkg_business_unit').value = 'PENAPICT';
            ['pkg_comp_4r', 'pkg_comp_10r', 'pkg_comp_12r', 'pkg_comp_16r', 'pkg_comp_20r', 'pkg_comp_wb'].forEach(id => {
                const el = document.getElementById(id); if (el) el.value = '0';
            });
            document.getElementById('pkg_status').value = 'aktif';
            document.getElementById('pkg_cost_cetak').value = '0';
            document.getElementById('pkg_cost_bingkai').value = '0';
            document.getElementById('pkg_cost_album').value = '0';
            document.getElementById('pkg_cost_kru').value = '0';
            document.getElementById('pkg_cost_lainnya').value = '0';
            document.getElementById('pkg_description').value = '';
            calcPackageHppPreview();
            document.getElementById('packageModal').style.display = 'flex';
        }

        function closePackageModal() {
            document.getElementById('packageModal').style.display = 'none';
        }

        function editPackage(pkgEncoded) {
            let pkg = pkgEncoded;
            if (typeof pkgEncoded === 'string') {
                try { pkg = JSON.parse(decodeURIComponent(pkgEncoded)); } catch(e) { try { pkg = JSON.parse(pkgEncoded); } catch(err){} }
            }
            const sold = Number(pkg.sold) || 0;
            const omset = Number(pkg.omset) || 0;
            const opsCost = Number(pkg.ops_cost) || 0;
            const linkedExpenses = Number(pkg.linked_expenses) || 0;
            const origPrice = Number(pkg.price) || 0;
            window._currentPkgRealContext = { sold, omset, opsCost, linkedExpenses, origPrice };

            const linkedBox = document.getElementById('pkg_linked_costs_box');
            if (linkedBox) {
                if (opsCost > 0 || linkedExpenses > 0) {
                    const nf = new Intl.NumberFormat('id-ID');
                    document.getElementById('pkg_linked_sold_badge').innerText = `${sold}x terjual (Omset Rp ${nf.format(omset)})`;
                    const opsRow = document.getElementById('pkg_linked_ops_row');
                    const expRow = document.getElementById('pkg_linked_exp_row');
                    if (opsRow) {
                        opsRow.style.display = opsCost > 0 ? 'block' : 'none';
                        document.getElementById('pkg_linked_ops_val').innerText = 'Rp ' + nf.format(opsCost);
                    }
                    if (expRow) {
                        expRow.style.display = linkedExpenses > 0 ? 'block' : 'none';
                        document.getElementById('pkg_linked_exp_val').innerText = 'Rp ' + nf.format(linkedExpenses);
                    }
                    linkedBox.style.display = 'block';
                } else {
                    linkedBox.style.display = 'none';
                }
            }

            document.getElementById('packageModalTitle').innerHTML = '<i class="fa-solid fa-pen-to-square" style="color: #6366f1; margin-right: 6px;"></i> Edit Paket Foto &amp; Rincian HPP';
            document.getElementById('pkg_id').value = pkg.id || '';
            document.getElementById('pkg_name').value = pkg.name || '';
            const catSelect = document.getElementById('pkg_category');
            const targetCat = pkg.category || 'Studio';
            if (!Array.from(catSelect.options).some(opt => opt.value === targetCat)) {
                const opt = document.createElement('option');
                opt.value = targetCat;
                opt.textContent = targetCat;
                catSelect.appendChild(opt);
            }
            catSelect.value = targetCat;
            document.getElementById('pkg_price').value = pkg.price || '';
            if (document.getElementById('pkg_business_unit')) document.getElementById('pkg_business_unit').value = pkg.business_unit || 'PENAPICT';
            const pc = pkg.print_composition || {};
            if (document.getElementById('pkg_comp_4r')) document.getElementById('pkg_comp_4r').value = pc.qty_4r || 0;
            if (document.getElementById('pkg_comp_10r')) document.getElementById('pkg_comp_10r').value = pc.qty_10r || 0;
            if (document.getElementById('pkg_comp_12r')) document.getElementById('pkg_comp_12r').value = pc.qty_12r_jumbo || 0;
            if (document.getElementById('pkg_comp_16r')) document.getElementById('pkg_comp_16r').value = pc.qty_16r || 0;
            if (document.getElementById('pkg_comp_20r')) document.getElementById('pkg_comp_20r').value = pc.qty_20r || 0;
            if (document.getElementById('pkg_comp_wb')) document.getElementById('pkg_comp_wb').value = pc.wedding_book || 0;
            document.getElementById('pkg_status').value = pkg.status || 'aktif';
            document.getElementById('pkg_cost_cetak').value = pkg.cost_cetak || 0;
            document.getElementById('pkg_cost_bingkai').value = pkg.cost_bingkai || 0;
            document.getElementById('pkg_cost_album').value = pkg.cost_album || 0;
            document.getElementById('pkg_cost_kru').value = pkg.cost_kru || 0;
            document.getElementById('pkg_cost_lainnya').value = pkg.cost_lainnya || 0;
            document.getElementById('pkg_description').value = pkg.description || '';
            calcPackageHppPreview();
            document.getElementById('packageModal').style.display = 'flex';
        }

        async function savePackage(e) {
            e.preventDefault();
            const btn = document.getElementById('btnSavePackage');
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...';

            try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                const payload = {
                    id: document.getElementById('pkg_id').value || null,
                    name: document.getElementById('pkg_name').value,
                    category: document.getElementById('pkg_category').value,
                    business_unit: document.getElementById('pkg_business_unit')?.value || 'PENAPICT',
                    price: parseFloat(document.getElementById('pkg_price').value) || 0,
                    status: document.getElementById('pkg_status').value,
                    cost_cetak: parseFloat(document.getElementById('pkg_cost_cetak').value) || 0,
                    cost_bingkai: parseFloat(document.getElementById('pkg_cost_bingkai').value) || 0,
                    cost_album: parseFloat(document.getElementById('pkg_cost_album').value) || 0,
                    cost_kru: parseFloat(document.getElementById('pkg_cost_kru').value) || 0,
                    cost_lainnya: parseFloat(document.getElementById('pkg_cost_lainnya').value) || 0,
                    print_composition: {
                        qty_4r: parseInt(document.getElementById('pkg_comp_4r')?.value || 0, 10) || 0,
                        qty_10r: parseInt(document.getElementById('pkg_comp_10r')?.value || 0, 10) || 0,
                        qty_12r_jumbo: parseInt(document.getElementById('pkg_comp_12r')?.value || 0, 10) || 0,
                        qty_16r: parseInt(document.getElementById('pkg_comp_16r')?.value || 0, 10) || 0,
                        qty_20r: parseInt(document.getElementById('pkg_comp_20r')?.value || 0, 10) || 0,
                        wedding_book: parseInt(document.getElementById('pkg_comp_wb')?.value || 0, 10) || 0,
                    },
                    description: document.getElementById('pkg_description').value,
                };

                const res = await fetch('/api/finance/packages', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(payload)
                });
                const json = await res.json();
                if (json.success) {
                    showToast('Master paket foto & rincian HPP berhasil disimpan!', 'success');
                    closePackageModal();
                    loadAnalyticsData();
                } else {
                    showToast('Gagal menyimpan paket: ' + (json.message || 'Terjadi kesalahan sistem.'), 'error');
                }
            } catch(err) {
                console.error('Error saving package:', err);
                showToast('Gagal menyimpan paket. Silakan coba lagi.', 'error');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-regular fa-floppy-disk"></i> Simpan Paket &amp; HPP';
            }
        }

        async function deletePackage(id) {
            const ok = await window.confirmModal({ title: 'Hapus Paket Foto', message: 'Yakin ingin menghapus master paket foto ini?', confirmText: 'Hapus', danger: true });
            if (!ok) return;
            try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                const res = await fetch('/api/finance/packages/' + id, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrfToken }
                });
                const json = await res.json();
                if (json.success) {
                    showToast('Paket foto berhasil dihapus', 'success');
                    loadAnalyticsData();
                }
            } catch(e) {
                console.error('Error deleting package:', e);
            }
        }

        // ==========================================
        // CRUD PRODUK TAMBAHAN (ADD-ON)
        // ==========================================
        function calcAddonProfitPreview() {
            const price = parseFloat(document.getElementById('addon_price').value) || 0;
            const hpp = parseFloat(document.getElementById('addon_hpp_amount').value) || 0;
            const profit = price - hpp;
            document.getElementById('preview_addon_profit').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(profit);
        }

        function openAddonModal() {
            document.getElementById('addonModalTitle').innerHTML = '<i class="fa-solid fa-layer-group" style="color: #6366f1; margin-right: 6px;"></i> Tambah Produk Tambahan (Add-On)';
            document.getElementById('addon_id').value = '';
            document.getElementById('addon_name').value = '';
            document.getElementById('addon_category').value = 'Cetak Foto';
            document.getElementById('addon_price').value = '';
            document.getElementById('addon_hpp_amount').value = '';
            document.getElementById('addon_description').value = '';
            calcAddonProfitPreview();
            document.getElementById('addonModal').style.display = 'flex';
        }

        function closeAddonModal() {
            document.getElementById('addonModal').style.display = 'none';
        }

        function editAddon(addonEncoded) {
            let add = addonEncoded;
            if (typeof addonEncoded === 'string') {
                try { add = JSON.parse(decodeURIComponent(addonEncoded)); } catch(e) { try { add = JSON.parse(addonEncoded); } catch(err){} }
            }
            document.getElementById('addonModalTitle').innerHTML = '<i class="fa-solid fa-pen-to-square" style="color: #6366f1; margin-right: 6px;"></i> Edit Produk Tambahan (Add-On)';
            document.getElementById('addon_id').value = add.id || '';
            document.getElementById('addon_name').value = add.item || add.name || '';
            document.getElementById('addon_category').value = add.category || 'Cetak Foto';
            document.getElementById('addon_price').value = add.price || '';
            document.getElementById('addon_hpp_amount').value = add.hpp || add.hpp_amount || 0;
            document.getElementById('addon_description').value = add.description || '';
            calcAddonProfitPreview();
            document.getElementById('addonModal').style.display = 'flex';
        }

        async function saveAddon(e) {
            e.preventDefault();
            const btn = document.getElementById('btnSaveAddon');
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...';

            try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                const payload = {
                    id: document.getElementById('addon_id').value || null,
                    name: document.getElementById('addon_name').value,
                    category: document.getElementById('addon_category').value,
                    price: parseFloat(document.getElementById('addon_price').value) || 0,
                    hpp_amount: parseFloat(document.getElementById('addon_hpp_amount').value) || 0,
                    description: document.getElementById('addon_description').value,
                };

                const res = await fetch('/api/finance/addons', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(payload)
                });
                const json = await res.json();
                if (json.success) {
                    showToast('Produk tambahan (Add-On) berhasil disimpan!', 'success');
                    closeAddonModal();
                    loadAnalyticsData();
                } else {
                    showToast('Gagal menyimpan add-on: ' + (json.message || 'Terjadi kesalahan sistem.'), 'error');
                }
            } catch(err) {
                console.error('Error saving addon:', err);
                showToast('Gagal menyimpan add-on. Silakan coba lagi.', 'error');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-regular fa-floppy-disk"></i> Simpan Add-On';
            }
        }

        async function deleteAddon(id) {
            const ok = await window.confirmModal({ title: 'Hapus Add-On', message: 'Yakin ingin menghapus item Add-On ini?', confirmText: 'Hapus', danger: true });
            if (!ok) return;
            try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                const res = await fetch('/api/finance/addons/' + id, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrfToken }
                });
                const json = await res.json();
                if (json.success) {
                    showToast('Item Add-On berhasil dihapus', 'success');
                    loadAnalyticsData();
                }
            } catch(e) {
                console.error('Error deleting addon:', e);
            }
        }

        function onBusinessUnitFilterChange() {
            calculateFinance();
            loadAnalyticsData();
        }

        function calculateFinance() {
            let allBookings = Array.isArray(globalBookingsFinance) ? globalBookingsFinance : [];
            let allExpenses = Array.isArray(globalExpensesFinance) ? globalExpensesFinance : [];
            const selectedUnit = (document.getElementById('filter_business_unit')?.value || 'all').trim();
            const normUnit = (u) => {
                const l = String(u || '').trim().toLowerCase();
                if (l.includes('teras')) return 'teras studio';
                if (l.includes('studio')) return 'penapict studio';
                return 'penapict';
            };
            const targetUnit = selectedUnit === 'all' ? 'all' : normUnit(selectedUnit);
            
            // Filter by date
            const filterStart = currentFilterStart ? new Date(currentFilterStart) : null;
            if (filterStart) filterStart.setHours(0, 0, 0, 0);
            const filterEnd = currentFilterEnd ? new Date(currentFilterEnd) : null;
            if (filterEnd) filterEnd.setHours(23, 59, 59, 999);
            
            const bookings = allBookings.filter(b => {
                if (targetUnit !== 'all' && normUnit(b.business_unit) !== targetUnit) return false;
                if(!b.event_date) return true;
                const d = new Date(b.event_date.substring(0, 10) + 'T00:00:00');
                if(isNaN(d.getTime())) return true;
                if(filterStart && d < filterStart) return false;
                if(filterEnd && d > filterEnd) return false;
                return true;
            });
            
            const expenses = allExpenses.filter(e => {
                if (targetUnit !== 'all' && e.acaraId) {
                    const linkedB = allBookings.find(x => x.id == e.acaraId);
                    if (linkedB && normUnit(linkedB.business_unit) !== targetUnit) return false;
                }
                if(!e.tanggal) return true;
                const d = new Date(e.tanggal.substring(0, 10) + 'T00:00:00');
                if(isNaN(d.getTime())) return true;
                if(filterStart && d < filterStart) return false;
                if(filterEnd && d > filterEnd) return false;
                return true;
            });
            
            let totalOmset = 0;
            let uangMasuk = 0;
            let pengeluaranManual = 0;
            let pengeluaranOperasional = 0;
            
            bookings.forEach(b => {
                const bIncome = cleanNumber(b.total_income) || (cleanNumber(b.package_price) * (cleanNumber(b.package_qty) || 1));
                const bPaid = cleanNumber(b.paid_amount);
                let bOpCost = cleanNumber(b.ops_cost !== undefined ? b.ops_cost : b.total_operational_cost);
                if (bOpCost === 0 && Array.isArray(b.operational_costs) && b.operational_costs.length > 0) {
                    bOpCost = b.operational_costs.reduce((sum, item) => sum + (cleanNumber(item.price) * (cleanNumber(item.qty) || 1)), 0);
                }
                const bPkgHpp = cleanNumber(b.package_hpp);
                
                totalOmset += bIncome;
                uangMasuk += bPaid;
                pengeluaranOperasional += (bOpCost + bPkgHpp);
            });
            
            expenses.forEach(e => {
                pengeluaranManual += cleanNumber(e.nominal);
            });
            
            const sisaPiutang = totalOmset - uangMasuk;
            const totalPengeluaran = pengeluaranOperasional + pengeluaranManual;
            const profitBersih = totalOmset - totalPengeluaran;
            
            document.getElementById('val_omset').innerText = 'Rp ' + formatRupiah(totalOmset);
            document.getElementById('val_masuk').innerText = 'Rp ' + formatRupiah(uangMasuk);
            document.getElementById('val_piutang').innerText = 'Rp ' + formatRupiah(sisaPiutang > 0 ? sisaPiutang : 0);
            document.getElementById('val_pengeluaran').innerText = 'Rp ' + formatRupiah(totalPengeluaran);
            
            const profitEl = document.getElementById('val_profit');
            profitEl.innerText = (profitBersih < 0 ? '- Rp ' : 'Rp ') + formatRupiah(Math.abs(profitBersih));
            if (profitBersih < 0) {
                profitEl.style.color = 'var(--danger)';
                profitEl.parentElement.classList.remove('green');
                profitEl.parentElement.classList.add('red');
            } else {
                profitEl.style.color = 'var(--success)';
                profitEl.parentElement.classList.remove('red');
                profitEl.parentElement.classList.add('green');
            }
            
            const expTbody = document.getElementById('expense_table_body');
            const filterKategori = document.getElementById('filter_kategori').value;
            let filteredExpenses = expenses;
            if (filterKategori !== 'Semua Kategori') {
                filteredExpenses = expenses.filter(e => e.kategori === filterKategori);
            }
            
            if (filteredExpenses.length > 0) {
                let expHtml = '';
                [...filteredExpenses].reverse().forEach(e => {
                    let acaraName = '-';
                    if (e.acaraId) {
                        const b = allBookings.find(x => x.id == e.acaraId);
                        if (b) acaraName = `<span style="background: rgba(107,92,216,0.1); color: var(--primary); padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: 500;">${escapeHtml(b.client_name || 'Klien')}</span>`;
                    }
                    expHtml += `
                    <tr>
                        <td>${escapeHtml(e.tanggal || '-')}</td>
                        <td style="font-weight: 500;">${escapeHtml(e.judul || '-')}</td>
                        <td><span style="color: var(--text-muted); font-size: 12px;">${escapeHtml(e.kategori || '-')}</span></td>
                        <td>${acaraName}</td>
                        <td style="color: var(--danger); font-weight: 600; display: flex; align-items: center; justify-content: space-between;">
                            - Rp ${formatRupiah(e.nominal)}
                            <div>
                                ${e.isHrisPayroll
                                    ? '<span style="background: #dcfce7; color: #15803d; padding: 2px 8px; border-radius: 12px; font-size: 10px; font-weight: 600;">HRIS Payroll</span>'
                                    : `<button class="action-btn" onclick="editExpense('${e.id}')"><i class="fa-solid fa-pen"></i></button>
                                       <button class="action-btn delete" onclick="deleteExpense('${e.uuid || e.id}')"><i class="fa-regular fa-trash-can"></i></button>`
                                }
                            </div>
                        </td>
                    </tr>
                    `;
                });
                expTbody.innerHTML = expHtml;
            } else {
                expTbody.innerHTML = `<tr><td colspan="5" class="empty-row">Belum ada pengeluaran pada periode ini.</td></tr>`;
            }
            
            const profTbody = document.getElementById('profit_table_body');
            if (bookings.length > 0) {
                let profHtml = '';
                bookings.forEach(b => {
                    const linkedExpenses = expenses.filter(e => e.acaraId == b.id).reduce((sum, e) => sum + cleanNumber(e.nominal), 0);
                    let bOpCost = cleanNumber(b.ops_cost !== undefined ? b.ops_cost : b.total_operational_cost);
                    if (bOpCost === 0 && Array.isArray(b.operational_costs) && b.operational_costs.length > 0) {
                        bOpCost = b.operational_costs.reduce((sum, item) => sum + (cleanNumber(item.price) * (cleanNumber(item.qty) || 1)), 0);
                    }
                    const bPkgHpp = cleanNumber(b.package_hpp);
                    const bookingCost = (b.total_cost !== undefined && b.total_cost !== null)
                        ? cleanNumber(b.total_cost)
                        : (bOpCost + bPkgHpp + linkedExpenses);
                    const bookingIncome = cleanNumber(b.total_income) || (cleanNumber(b.package_price) * (cleanNumber(b.package_qty) || 1));
                    const bookingProfit = (b.net_profit !== undefined && b.net_profit !== null)
                        ? cleanNumber(b.net_profit)
                        : (bookingIncome - bookingCost);
                    
                    let profitColor = 'var(--success)';
                    let displayProfit = 'Rp ' + formatRupiah(bookingProfit);
                    if (bookingProfit < 0) {
                        profitColor = 'var(--danger)';
                        displayProfit = '- Rp ' + formatRupiah(Math.abs(bookingProfit));
                    }
                    
                    profHtml += `
                    <tr>
                        <td style="font-weight: 600;">${escapeHtml(b.client_name || '-')}</td>
                        <td style="color: var(--text-muted);">${escapeHtml(b.event_date || '-')}</td>
                        <td>${escapeHtml(b.package_name || '-')}</td>
                        <td>Rp ${formatRupiah(bookingIncome)}</td>
                        <td style="color: var(--danger);">Rp ${formatRupiah(bookingCost)}</td>
                        <td style="color: ${profitColor}; font-weight: 600;">${displayProfit}</td>
                    </tr>
                    `;
                });
                profTbody.innerHTML = profHtml;
            } else {
                profTbody.innerHTML = `<tr><td colspan="6" class="empty-row">Belum ada booking untuk dihitung.</td></tr>`;
            }
            
            // Update Tooltip (AMB-01: chart line & tooltip represent Kas Bersih = Uang Masuk - Pengeluaran)
            const kasBersih = uangMasuk - totalPengeluaran;
            document.getElementById('tooltip_masuk').innerText = 'Rp ' + formatRupiah(uangMasuk);
            document.getElementById('tooltip_keluar').innerText = 'Rp ' + formatRupiah(totalPengeluaran);
            document.getElementById('tooltip_profit').innerText = (kasBersih < 0 ? '- Rp ' : 'Rp ') + formatRupiah(Math.abs(kasBersih));
            
            const periodDate = currentFilterStart || new Date();
            const formatter = new Intl.DateTimeFormat('id-ID', { month: 'short', year: '2-digit' });
            const shortPeriod = formatter.format(periodDate);
            const tooltipTitleEl = document.getElementById('tooltip_title');
            if (tooltipTitleEl) tooltipTitleEl.innerText = shortPeriod;
            const xAxisEl = document.querySelector('.x-axis');
            if (xAxisEl) xAxisEl.innerText = shortPeriod;
            
            // Basic chart update mockup
            const chartProfit = kasBersih; // Cash flow profit
            let max = Math.max(uangMasuk, totalPengeluaran, Math.abs(chartProfit));
            if (max <= 0 || isNaN(max)) max = 1000000;
            max = max * 1.2; // Add 20% padding at top so bars aren't touching the very edge
            
            let masukPct = Math.max(0, Math.min((uangMasuk / max) * 100, 100));
            let keluarPct = Math.max(0, Math.min((totalPengeluaran / max) * 100, 100));
            let profitPct = Math.max(0, Math.min((Math.abs(chartProfit) / max) * 100, 100));
            
            const lineMasuk = document.getElementById('chart_line_masuk');
            if (lineMasuk) lineMasuk.style.bottom = `${masukPct}%`;
            
            const barKeluar = document.getElementById('chart_bar_keluar');
            if (barKeluar) barKeluar.style.height = `${keluarPct}%`;
            
            const dotProfit = document.getElementById('chart_dot_profit');
            const lineProfit = document.getElementById('chart_line_profit');
            
            if (dotProfit && lineProfit) {
                if (chartProfit < 0) {
                    dotProfit.style.bottom = `0%`;
                    lineProfit.style.bottom = `0%`;
                    dotProfit.style.borderColor = `var(--danger)`;
                    lineProfit.style.borderTopColor = `var(--danger)`;
                } else {
                    dotProfit.style.bottom = `${profitPct}%`;
                    lineProfit.style.bottom = `${profitPct}%`;
                    dotProfit.style.borderColor = `#3b82f6`;
                    lineProfit.style.borderTopColor = `#3b82f6`;
                }
            }

            // Update Y-Axis labels dynamically
            const yAxisEl = document.getElementById('chart_y_axis');
            if (yAxisEl) {
                function formatAxisLabel(val) {
                    if (val >= 1000000) {
                        return (val / 1000000).toFixed(val % 1000000 === 0 ? 0 : 1) + 'jt -';
                    } else if (val >= 1000) {
                        return Math.round(val / 1000) + 'rb -';
                    } else {
                        return Math.round(val) + ' -';
                    }
                }
                yAxisEl.innerHTML = `
                    <div>${formatAxisLabel(max)}</div>
                    <div>${formatAxisLabel(max * 0.75)}</div>
                    <div>${formatAxisLabel(max * 0.5)}</div>
                    <div>${formatAxisLabel(max * 0.25)}</div>
                    <div>0 -</div>
                `;
            }
        }

        function editExpense(id) {
            const expenses = Array.isArray(globalExpensesFinance) ? globalExpensesFinance : [];
            const e = expenses.find(x => String(x.id) === String(id));
            if (!e) return;
            
            const bookings = Array.isArray(globalBookingsFinance) ? globalBookingsFinance : [];
            const esc = window.escapeHtml || (s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])));
            const select = document.getElementById('exp_acara');
            let html = `<option value="">— Pengeluaran umum —</option>`;
            bookings.forEach(b => {
                html += `<option value="${b.id}">${esc(b.client_name || 'Klien')} · ${esc(b.event_date || '-')}</option>`;
            });
            select.innerHTML = html;
            
            document.getElementById('modal_title').innerText = "Edit Pengeluaran";
            document.getElementById('exp_id').value = e.id;
            document.getElementById('exp_acara').value = e.acaraId || '';
            document.getElementById('exp_tanggal').value = e.tanggal || '';
            const catSelect = document.getElementById('exp_kategori');
            const targetCat = e.kategori || 'Operasional';
            if (catSelect) {
                const match = Array.from(catSelect.options).find(opt => opt.value.toLowerCase() === targetCat.toLowerCase() || opt.text.toLowerCase() === targetCat.toLowerCase());
                if (match) {
                    catSelect.value = match.value;
                } else {
                    const opt = new Option(targetCat, targetCat, true, true);
                    catSelect.add(opt);
                }
            }
            document.getElementById('exp_judul').value = e.judul || '';
            document.getElementById('exp_nominal').value = formatRupiah(e.nominal || 0);
            document.getElementById('exp_catatan').value = e.catatan || '';
            
            document.getElementById('expenseModal').style.display = 'flex';
        }
        
        async function deleteExpense(id) {
            const ok = await window.confirmModal({
                title: 'Hapus Pengeluaran?',
                message: 'Pengeluaran ini akan dihapus secara permanen dari database.',
                confirmText: 'Ya, Hapus',
                cancelText: 'Batal'
            });
            if (!ok) return;

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            try {
                const res = await fetch('/api/finance/expenses/' + id, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken || ''
                    }
                });
                if (res.ok) {
                    showToast("Pengeluaran dihapus dari database");
                    await fetchExpensesFinance();
                    if (typeof loadAnalyticsData === 'function') loadAnalyticsData();
                } else {
                    showToast("Gagal menghapus pengeluaran dari server", "error");
                }
            } catch (e) {
                console.warn('Could not delete from server:', e);
                showToast("Gagal menghapus pengeluaran dari server", "error");
            }
        }

        function setFilter(type, element) {
            document.querySelectorAll('.filter-tab').forEach(el => el.classList.remove('active'));
            if(element) element.classList.add('active');
            activeFilterType = type;
            
            // clear flatpickr if we are using tabs
            if (fpInstance && type !== 'Custom') {
                fpInstance.clear();
            }
            
            const today = new Date();
            let start, end;
            
            if (type === 'Bulan Ini') {
                start = new Date(today.getFullYear(), today.getMonth(), 1);
                end = new Date(today.getFullYear(), today.getMonth() + 1, 0);
            } else if (type === 'Bulan Lalu') {
                start = new Date(today.getFullYear(), today.getMonth() - 1, 1);
                end = new Date(today.getFullYear(), today.getMonth(), 0);
            } else if (type === '30 Hari Terakhir') {
                start = new Date(today.getTime() - (30 * 24 * 60 * 60 * 1000));
                end = today;
            } else if (type === 'Tahun Ini') {
                start = new Date(today.getFullYear(), 0, 1);
                end = new Date(today.getFullYear(), 11, 31);
            }
            
            currentFilterStart = start;
            currentFilterEnd = end;
            updateDateText();
            calculateFinance();
            loadAnalyticsData();
        }

        function updateDateText() {
            const formatter = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'long', year: 'numeric' });
            if (currentFilterStart && currentFilterEnd) {
                const s = formatter.format(currentFilterStart);
                const e = formatter.format(currentFilterEnd);
                const text = `${s} - ${e}`;
                document.getElementById('report_period').innerText = text;
                const chartPeriodTitle = document.querySelector('.section-meta');
                if (chartPeriodTitle) chartPeriodTitle.innerText = `Periode: ${text}`;
                
                if (activeFilterType === 'Custom') {
                    document.getElementById('btn_custom_range').innerText = text;
                } else {
                    document.getElementById('btn_custom_range').innerText = "Custom Range";
                }
            }
        }

        function exportLaporanExcel() {
            let url = '/api/finance/export/excel';
            const params = [];
            if (currentFilterStart && currentFilterEnd) {
                params.push(`start=${window.formatLocalDateYmd(currentFilterStart)}`);
                params.push(`end=${window.formatLocalDateYmd(currentFilterEnd)}`);
            }
            if (params.length > 0) {
                url += '?' + params.join('&');
            }
            showToast('Mengunduh Laporan Keuangan Excel (.xlsx)...');
            window.location.href = url;
        }

        function exportLaporanCsvFile() {
            let url = '/api/finance/export/csv';
            const params = [];
            if (currentFilterStart && currentFilterEnd) {
                params.push(`start=${window.formatLocalDateYmd(currentFilterStart)}`);
                params.push(`end=${window.formatLocalDateYmd(currentFilterEnd)}`);
            }
            if (params.length > 0) {
                url += '?' + params.join('&');
            }
            showToast('Mengunduh Laporan Keuangan CSV (.csv)...');
            window.location.href = url;
        }

        function exportPenaplusExcel() {
            const unit = document.getElementById('filter_business_unit')?.value || 'all';
            const params = [`business_unit=${encodeURIComponent(unit)}`];
            if (currentFilterStart && currentFilterEnd) {
                params.push(`start=${window.formatLocalDateYmd(currentFilterStart)}`);
                params.push(`end=${window.formatLocalDateYmd(currentFilterEnd)}`);
            }
            showToast('Mengunduh Ekspor Bulanan PENAPLUS (.xlsx)...');
            window.location.href = '/api/finance/export/penaplus-excel?' + params.join('&');
        }

        function exportPenaplusCsv() {
            const unit = document.getElementById('filter_business_unit')?.value || 'all';
            const params = [`business_unit=${encodeURIComponent(unit)}`];
            if (currentFilterStart && currentFilterEnd) {
                params.push(`start=${window.formatLocalDateYmd(currentFilterStart)}`);
                params.push(`end=${window.formatLocalDateYmd(currentFilterEnd)}`);
            }
            showToast('Mengunduh Ekspor Bulanan PENAPLUS (.csv)...');
            window.location.href = '/api/finance/export/penaplus-csv?' + params.join('&');
        }

        function renderPenaplusPanel(pp) {
            if (!pp) return;
            window._lastPenaplus = pp;
            const nf = new Intl.NumberFormat('id-ID');
            const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.innerText = val; };
            setTxt('pp_omzet', 'Rp ' + nf.format(pp.omzet || 0));
            setTxt('pp_client_count', `${pp.client_count || 0} Klien · Extras tidak masuk omzet`);
            setTxt('pp_hpp', 'Rp ' + nf.format(pp.hpp?.total || 0));
            setTxt('pp_laba', 'Rp ' + nf.format(pp.laba_bersih || 0));
            setTxt('pp_margin', `Margin ${pp.margin_percent || 0}%`);
            setTxt('pp_extras', 'Rp ' + nf.format(pp.extras || 0));
            setTxt('pp_setoran_fix', 'Rp ' + nf.format(pp.setoran?.jumlah_setoran_fix || 0));
            setTxt('pp_setoran_plus_saldo', `Termasuk sisa saldo cetak: Rp ${nf.format(pp.setoran?.setoran_plus_sisa_saldo || 0)}`);
            setTxt('pp_tagihan_cetak', 'Rp ' + nf.format(pp.setoran?.tagihan_cetak || 0));
            setTxt('pp_tagihan_frame', 'Rp ' + nf.format(pp.setoran?.tagihan_frame || 0));
            setTxt('pp_sisa_saldo', 'Rp ' + nf.format(pp.setoran?.sisa_saldo_cetak_frame || 0));
            setTxt('pp_setoran_final', 'Rp ' + nf.format(pp.setoran?.setoran_plus_sisa_saldo || 0));
            setTxt('pp_laba_akhir', 'Rp ' + nf.format(pp.profit_sharing?.laba_bersih_akhir || 0));

            const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = (v !== null && v !== undefined) ? v : ''; };
            setVal('pp_inp_saldo_awal', pp.setoran?.saldo_awal ?? 0);
            setVal('pp_inp_saldo_cetak', pp.setoran?.saldo_cetak_frame ?? 0);
            setVal('pp_inp_kasbon', pp.setoran?.kasbon_owner ?? 0);
            setVal('pp_inp_kor_cetak', pp.setoran?.koreksi_cetak ?? '');
            setVal('pp_inp_kor_frame', pp.setoran?.koreksi_frame ?? '');

            const tbodyPs = document.getElementById('tbody_pp_profit_sharing');
            if (tbodyPs && Array.isArray(pp.profit_sharing?.rules)) {
                tbodyPs.innerHTML = pp.profit_sharing.rules.map((r, i) => `
                    <tr>
                        <td><strong>${escapeHtml(r.name)}</strong></td>
                        <td>${escapeHtml(r.recipient)}</td>
                        <td style="text-align: center;"><input type="number" step="0.1" class="form-control pp-share-pct" data-idx="${i}" data-name="${escapeHtml(r.name)}" data-recipient="${escapeHtml(r.recipient)}" value="${r.percent}" style="width: 75px; margin: auto; text-align: center; padding: 4px;"></td>
                        <td style="text-align: right; font-weight: 700;">Rp ${nf.format(r.amount || 0)}</td>
                    </tr>
                `).join('');
            }
            loadCrewTariffsTable();
            loadPrintConfigForm();
        }

        async function savePenaplusSettlement() {
            const unit = document.getElementById('filter_business_unit')?.value || 'PENAPICT';
            const period = window._lastPenaplus?.period_month || window.formatLocalDateYmd(new Date()).slice(0, 7);
            const rules = [];
            document.querySelectorAll('.pp-share-pct').forEach(el => {
                rules.push({
                    name: el.dataset.name,
                    recipient: el.dataset.recipient,
                    percent: parseFloat(el.value) || 0,
                });
            });
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const res = await fetch('/api/finance/settlements', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({
                    business_unit: unit === 'all' ? 'PENAPICT' : unit,
                    period_month: period,
                    saldo_awal: parseFloat(document.getElementById('pp_inp_saldo_awal')?.value || 0) || 0,
                    saldo_cetak_frame: parseFloat(document.getElementById('pp_inp_saldo_cetak')?.value || 0) || 0,
                    kasbon_owner: parseFloat(document.getElementById('pp_inp_kasbon')?.value || 0) || 0,
                    album_magnetik_setoran: document.getElementById('pp_inp_album_mag')?.value || null,
                    koreksi_cetak: document.getElementById('pp_inp_kor_cetak')?.value || null,
                    koreksi_frame: document.getElementById('pp_inp_kor_frame')?.value || null,
                    profit_share_rules: rules,
                })
            });
            const json = await res.json();
            if (json.success) {
                showToast(json.message || 'Setoran & pembagian laba tersimpan!', 'success');
                loadAnalyticsData();
            } else {
                showToast(json.message || 'Gagal menyimpan setoran', 'error');
            }
        }

        async function loadCrewTariffsTable() {
            const tbody = document.getElementById('tbody_pp_tariffs');
            if (!tbody) return;
            try {
                const res = await fetch('/api/finance/crew-tariffs');
                const json = await res.json();
                const nf = new Intl.NumberFormat('id-ID');
                const rows = Array.isArray(json.data) ? json.data : [];
                tbody.innerHTML = rows.length ? rows.map(t => `
                    <tr>
                        <td><strong>${escapeHtml(t.crew_name)}</strong></td>
                        <td>${escapeHtml(t.role)}</td>
                        <td style="text-align: right; font-weight: 600;">Rp ${nf.format(t.standard_fee || 0)}</td>
                        <td style="text-align: right;"><button class="btn btn-outline" style="padding: 2px 6px; font-size: 11px; color: #ef4444;" onclick="deleteCrewTariff('${t.uuid || t.id}')"><i class="fa-solid fa-trash"></i></button></td>
                    </tr>
                `).join('') : `<tr><td colspan="4" class="empty-row" style="text-align:center; padding: 12px;">Belum ada tarif kru terdaftar.</td></tr>`;
            } catch (e) {}
        }

        async function saveCrewTariff() {
            const crew_name = (document.getElementById('pp_tariff_name')?.value || '').trim();
            const role = document.getElementById('pp_tariff_role')?.value || 'Fotografer';
            const standard_fee = parseFloat(document.getElementById('pp_tariff_fee')?.value || 0) || 0;
            if (!crew_name) { showToast('Isi nama kru terlebih dahulu', 'error'); return; }
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const res = await fetch('/api/finance/crew-tariffs', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ crew_name, role, standard_fee, business_unit: document.getElementById('filter_business_unit')?.value || 'PENAPICT' })
            });
            const json = await res.json();
            if (json.success) {
                document.getElementById('pp_tariff_name').value = '';
                document.getElementById('pp_tariff_fee').value = '';
                showToast('Tarif fee kru tersimpan!', 'success');
                loadCrewTariffsTable();
            }
        }

        async function deleteCrewTariff(id) {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            await fetch('/api/finance/crew-tariffs/' + id, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrfToken } });
            loadCrewTariffsTable();
        }

        async function loadPrintConfigForm() {
            const unit = document.getElementById('filter_business_unit')?.value || 'PENAPICT';
            const period = window._lastPenaplus?.period_month || window.formatLocalDateYmd(new Date()).slice(0, 7);
            try {
                const res = await fetch(`/api/finance/print-config?business_unit=${encodeURIComponent(unit)}&period_month=${encodeURIComponent(period)}`);
                const json = await res.json();
                if (json.success && json.data) {
                    const p = json.data;
                    const sv = (id, v) => { const el = document.getElementById(id); if (el) el.value = v ?? 0; };
                    sv('pc_4r', p.price_4r_sheet); sv('pc_10r', p.price_10r); sv('pc_wb', p.price_wedding_book);
                    sv('pc_12c', p.price_12r_cetak); sv('pc_12f', p.price_12r_frame);
                    sv('pc_16c', p.price_16r_cetak); sv('pc_16f', p.price_16r_frame);
                    sv('pc_20c', p.price_20r_cetak); sv('pc_20f', p.price_20r_frame);
                }
            } catch (e) {}
        }

        async function savePrintConfig() {
            const unit = document.getElementById('filter_business_unit')?.value || 'PENAPICT';
            const period = window._lastPenaplus?.period_month || window.formatLocalDateYmd(new Date()).slice(0, 7);
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const g = id => parseFloat(document.getElementById(id)?.value || 0) || 0;
            const res = await fetch('/api/finance/print-config', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({
                    business_unit: unit === 'all' ? 'PENAPICT' : unit,
                    period_month: period,
                    price_4r_sheet: g('pc_4r'), price_10r: g('pc_10r'), price_wedding_book: g('pc_wb'),
                    price_12r_cetak: g('pc_12c'), price_12r_frame: g('pc_12f'),
                    price_16r_cetak: g('pc_16c'), price_16r_frame: g('pc_16f'),
                    price_20r_cetak: g('pc_20c'), price_20r_frame: g('pc_20f'),
                })
            });
            const json = await res.json();
            if (json.success) {
                showToast('Harga cetak bulan ini tersimpan!', 'success');
                loadAnalyticsData();
            }
        }

        function exportLaporanCSV() {
            exportLaporanExcel();
        }

        function exportLaporanKeuangan(format = 'excel') {
            if (format === 'excel') {
                exportLaporanExcel();
                return;
            } else {
                exportLaporanCsvFile();
                return;
            }
        }

        let fpInstance = null;

        document.addEventListener('DOMContentLoaded', () => {
            fetchBookingsFinance();
            fetchExpensesFinance();
            loadAnalyticsData();
            setFilter('Bulan Ini', document.querySelector('.filter-tab.active'));
            
            fpInstance = flatpickr("#btn_custom_range_wrapper", {
                mode: "range",
                showMonths: window.innerWidth <= 768 ? 1 : 2,
                dateFormat: "Y-m-d",
                closeOnSelect: false,
                onOpen: function(selectedDates, dateStr, instance) {
                    const targetMonths = window.innerWidth <= 768 ? 1 : 2;
                    if (instance.config.showMonths !== targetMonths) {
                        instance.set('showMonths', targetMonths);
                    }
                },
                onReady: function(selectedDates, dateStr, instance) {
                    const footer = document.createElement("div");
                    footer.className = "flatpickr-footer";
                    footer.innerHTML = `
                        <div class="flatpickr-footer-text" id="fp_range_text">Pilih rentang tanggal</div>
                        <div class="flatpickr-footer-btns">
                            <button class="flatpickr-btn-reset" type="button">Reset</button>
                            <button class="flatpickr-btn-apply" type="button">Terapkan</button>
                        </div>
                    `;
                    instance.calendarContainer.appendChild(footer);
                    
                    footer.querySelector('.flatpickr-btn-reset').addEventListener('click', () => {
                        instance.clear();
                        document.getElementById('fp_range_text').innerText = 'Pilih rentang tanggal';
                    });
                    
                    footer.querySelector('.flatpickr-btn-apply').addEventListener('click', () => {
                        if (instance.selectedDates.length === 2) {
                            currentFilterStart = instance.selectedDates[0];
                            currentFilterEnd = instance.selectedDates[1];
                            document.querySelectorAll('.filter-tab').forEach(el => el.classList.remove('active'));
                            activeFilterType = 'Custom';
                            updateDateText();
                            calculateFinance();
                            loadAnalyticsData();
                            instance.close();
                        } else {
                            showToast("Harap pilih tanggal mulai dan selesai.", "error");
                        }
                    });
                },
                onChange: function(selectedDates, dateStr, instance) {
                    if (selectedDates.length === 2) {
                        const formatter = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'long', year: 'numeric' });
                        const s = formatter.format(selectedDates[0]);
                        const e = formatter.format(selectedDates[1]);
                        document.getElementById('fp_range_text').innerText = `${s} - ${e}`;
                    } else if (selectedDates.length === 1) {
                        const formatter = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'long', year: 'numeric' });
                        document.getElementById('fp_range_text').innerText = `${formatter.format(selectedDates[0])} - ...`;
                    }
                }
            });
        });
    </script>
    <script nonce="{{ $cspNonce ?? '' }}" src="/js/activity-logger.js"></script>
    <script nonce="{{ $cspNonce ?? '' }}" src="/js/responsive.js"></script>
</body>
</html>
