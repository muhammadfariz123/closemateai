<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Booking & Operasional - {{ $sharedAppTitle ?? config('app.name', 'PENAPICT App') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    @include('components.theme-styles')
    <style>
        :root {
            --sidebar-bg: #1e1e2d;
            --sidebar-text: #cbd5e1;
            --sidebar-active-bg: {{ auth()->check() ? auth()->user()->getThemeColor() : '#4472c4' }}26;
            --sidebar-active-text: {{ auth()->check() ? auth()->user()->getThemeColor() : '#4472c4' }};
            --primary: {{ auth()->check() ? auth()->user()->getThemeColor() : '#4472c4' }};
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
        body { background-color: var(--bg-light); display: flex; min-height: 100vh; color: var(--text-dark); }

        /* Sidebar */
        .sidebar { width: 260px; background-color: var(--sidebar-bg); display: flex; flex-direction: column; height: 100vh; position: fixed; left: 0; top: 0; transition: width 0.3s ease; overflow-x: hidden; z-index: 200; }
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
        body.sidebar-collapsed .main-content { margin-left: 80px; }
        body.sidebar-collapsed .sidebar-title { display: none; }
        body.sidebar-collapsed .sidebar-header { justify-content: center; padding: 24px 0; }
        body.sidebar-collapsed .nav-item span { display: none; }
        body.sidebar-collapsed .nav-item { justify-content: center; padding-left: 0; padding-right: 0; }
        body.sidebar-collapsed #collapse-icon { transform: rotate(180deg); }

        /* Main Content */
        .main-content { margin-left: 260px; flex: 1; padding: 30px; display: flex; flex-direction: column; transition: margin-left 0.3s ease; }
        
        .topbar { display: flex; justify-content: space-between; align-items: center; margin: -30px -30px 30px -30px; padding: 16px 30px; background-color: white; border-bottom: 1px solid var(--border-color); }
        .page-title h1 { font-size: 20px; font-weight: 600; margin-bottom: 6px; }
        .page-title p { font-size: 14px; color: var(--text-muted); }
        
        .top-actions { display: flex; align-items: center; gap: 20px; }
        .status-pill { display: flex; align-items: center; gap: 8px; background-color: rgba(80, 205, 137, 0.1); color: var(--success); padding: 8px 16px; border-radius: 20px; font-size: 13px; font-weight: 600; border: 1px solid rgba(80, 205, 137, 0.2); }
        .status-dot { width: 8px; height: 8px; background-color: var(--success); border-radius: 50%; }
        
        .profile-wrapper { position: relative; cursor: pointer; }
        .user-profile { display: flex; align-items: center; gap: 12px; padding: 6px 16px 6px 6px; border-radius: 30px; transition: background-color 0.2s; }
        .profile-wrapper:hover .user-profile { background-color: rgba(107, 92, 216, 0.08); }
        .user-profile i.fa-chevron-down { font-size: 10px; color: var(--text-muted); margin-left: 4px; }
        .avatar { width: 36px; height: 36px; background-color: var(--primary); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 14px; }
        .user-info h4 { font-size: 14px; font-weight: 600; cursor: pointer; }
        .user-info p { font-size: 12px; color: var(--text-muted); }

        /* Profile Dropdown */
        .profile-dropdown { position: absolute; top: calc(100% + 10px); right: 0; background: white; border: 1px solid var(--border-color); border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.05); width: 220px; opacity: 0; visibility: hidden; transform: translateY(-10px); transition: all 0.2s ease; z-index: 100; padding: 8px 0; }
        .profile-dropdown.show { opacity: 1; visibility: visible; transform: translateY(0); }
        .dropdown-header { padding: 12px 20px; font-weight: 600; font-size: 14px; color: var(--text-dark); border-bottom: 1px solid var(--border-color); margin-bottom: 8px; }
        .dropdown-item { display: flex; align-items: center; gap: 12px; padding: 10px 20px; color: var(--text-dark); text-decoration: none; font-size: 14px; font-weight: 500; transition: 0.2s; }
        .dropdown-item:hover { background-color: var(--bg-light); }

        /* Utilities */
        .form-control { padding: 10px 14px; border: 1px solid var(--border-color); border-radius: 8px; font-size: 14px; outline: none; transition: 0.2s; box-sizing: border-box; width: 100%; max-width: 100%; }
        .form-control:focus { border-color: var(--primary); }
        
        #bookingModal * { box-sizing: border-box; }
        #bookingModal .form-control { width: 100%; }
        #bookingModal { overflow-x: hidden; }
        
        .btn { padding: 10px 20px; border-radius: 20px; font-size: 14px; font-weight: 500; cursor: pointer; border: 1px solid transparent; display: inline-flex; align-items: center; gap: 8px; transition: 0.2s; }
        .btn-primary { background: var(--primary); color: white; }
        .btn-secondary { background: white; border-color: var(--border-color); color: var(--text-dark); }
        .btn-danger { background: var(--danger); color: white; }
        
        /* Layout */
        .controls-row { display: flex; justify-content: space-between; margin-bottom: 24px; flex-wrap: wrap; gap: 12px; align-items: center; }
        .left-controls { display: flex; gap: 12px; flex: 1; min-width: 200px; }
        .right-controls { display: flex; gap: 12px; align-items: center; }
        
        .search-box { position: relative; flex: 1; max-width: 300px; }
        .search-box i { position: absolute; left: 14px; top: 12px; color: var(--text-muted); }
        .search-box input { width: 100%; padding-left: 36px; border-radius: 20px; }
        
        .btn-group { display: flex; border-radius: 20px; background: white; border: 1px solid var(--border-color); overflow: hidden; }
        .btn-group .btn { border: none; border-radius: 0; padding: 10px 16px; background: transparent; }
        .btn-group .btn.active { background: var(--primary); color: white; }
        
        /* Calendar */
        .panel { background: white; border-radius: 16px; padding: 24px; border: 1px solid var(--border-color); box-shadow: 0 2px 10px rgba(0,0,0,0.02); }
        .calendar-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; }
        .calendar-title { font-size: 18px; font-weight: 600; text-align: center; flex: 1; }
        .btn-nav { width: 36px; height: 36px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; background: white; cursor: pointer; }
        
        .calendar-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 12px; width: 100%; box-sizing: border-box; }
        .calendar-day-header { text-align: center; font-size: 13px; font-weight: 600; color: var(--text-muted); padding-bottom: 8px; }
        .calendar-day { 
            border: 1px solid var(--border-color); 
            border-radius: 14px; 
            min-height: 110px; 
            height: 120px; 
            padding: 10px 12px; 
            display: flex; 
            flex-direction: column; 
            transition: all 0.2s ease; 
            background: white; 
            box-sizing: border-box; 
            overflow: hidden;
            width: 100%;
        }
        .calendar-day.today { border: 2px solid var(--primary); box-shadow: 0 0 0 1px var(--primary-light); }
        .calendar-day.today .calendar-day-num { color: var(--primary); font-weight: 800; }
        .calendar-day-num { font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px; }
        
        .event-pill { font-size: 11px; padding: 4px 8px; border-radius: 4px; background: var(--warning-bg); color: #b58d00; border: 1px solid rgba(255,199,0,0.2); font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; cursor: pointer; }
        
        .calendar-legend { display: flex; gap: 16px; margin-top: 24px; font-size: 12px; color: var(--text-muted); }
        .legend-item { display: flex; align-items: center; gap: 6px; }
        .legend-dot { width: 10px; height: 10px; border-radius: 50%; }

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
        }
        
        .toast-container { position: fixed; bottom: 24px; right: 24px; z-index: 9999; display: flex; flex-direction: column; gap: 10px; }
        .toast { background: white; color: var(--text-dark); padding: 16px 24px; border-radius: 12px; font-size: 14px; font-weight: 500; display: flex; align-items: center; gap: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); border-left: 4px solid var(--success); animation: slideIn 0.3s forwards; }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeOut { from { transform: translateX(0); opacity: 1; } to { transform: translateX(100%); opacity: 0; } }
        
        .package-dropdown-item:hover { background: rgba(255,255,255,0.1); }
        .table-view {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            color: var(--text-color);
        }
        .table-view th {
            text-align: left;
            padding: 12px 16px;
            color: var(--text-muted);
            font-weight: 500;
            border-bottom: 1px solid var(--border-color);
        }
        .table-view td {
            padding: 16px;
            border-bottom: 1px solid var(--border-color);
            vertical-align: middle;
        }
        .badge-status {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-dp1 { background: rgba(255, 199, 0, 0.1); color: #b38b00; border: 1px solid #ffc700; }
        .badge-dp2 { background: rgba(80, 205, 137, 0.1); color: #2d8a57; border: 1px solid #50cd89; }
        .badge-lunas { background: var(--sidebar-active-bg); color: var(--primary); border: 1px solid var(--primary); }
        .badge-production { background: rgba(243, 244, 246, 1); color: #4b5563; border: 1px solid #d1d5db; }
        .handler-badge {
            background: var(--sidebar-active-bg);
            color: var(--primary);
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
        }
        .action-icons {
            display: flex;
            gap: 12px;
            color: var(--text-muted);
        }
        .action-icons i { cursor: pointer; }
        .action-icons i:hover { color: var(--primary-color); }
        .action-icons i.delete:hover { color: var(--danger); }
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
                <h1 id="main_title_h1">Booking & Operasional Management</h1>
                <p id="main_title_p">Pantau jadwal acara, pembayaran, biaya operasional, dan estimasi profit setiap klien.</p>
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
                <div class="profile-wrapper" id="profile-btn">
                    <div class="user-profile">
                        <div class="avatar">{{ auth()->check() ? auth()->user()->name[0] ?? 'P' : 'P' }}</div>
                        <div class="user-info">
                            <h4>{{ auth()->check() ? auth()->user()->name : 'PENAPICT' }} <i class="fa-solid fa-chevron-down"></i></h4>
                        </div>
                    </div>

                    <div class="profile-dropdown" id="profile-dropdown">
                        <div class="dropdown-header">{{ auth()->check() ? auth()->user()->name : 'PENAPICT' }}</div>
                        <a href="/settings" class="dropdown-item"><i class="fa-regular fa-user"></i> Profile</a>
                        <a href="/logout" class="dropdown-item text-danger"><i class="fa-solid fa-arrow-right-from-bracket"></i> Logout</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="controls-row">
            <div class="left-controls">
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="b_search_input" class="form-control" placeholder="Cari nama klien, nomor, atau paket..." oninput="filterBookings()">
                </div>
                <button class="btn btn-secondary" onclick="openGoogleCalendarSync()"><i class="fa-regular fa-calendar"></i> Google Calendar</button>
            </div>
            
            <div class="right-controls">
                <div class="btn-group">
                    <button class="btn active" id="btn_calendar_view" onclick="switchView('calendar')"><i class="fa-regular fa-calendar-days"></i> Calendar View</button>
                    <button class="btn" id="btn_table_view" onclick="switchView('table')"><i class="fa-solid fa-table-list"></i> Table View</button>
                </div>
                <select id="b_month_filter" class="form-control" style="border-radius: 20px; width: 160px;" onchange="filterBookings()">
                    <option value="all">Semua Bulan</option>
                </select>
                <button onclick="copyPublicBookingLink()" class="btn" style="border: 1px solid var(--primary); color: var(--primary); background: transparent; border-radius: 8px; font-weight: 500;" title="Salin link publik agar klien bisa booking langsung">
                    <i class="fa-solid fa-link"></i> Link Form Booking
                </button>
                <button onclick="openBookingModal()" class="btn btn-primary" style="border-radius: 8px;"><i class="fa-solid fa-plus"></i> Tambah Booking</button>
            </div>
        </div>
        
        <div class="panel" id="calendar_panel">
            <div class="calendar-header">
                <button type="button" class="btn-nav" onclick="changeCalendarMonth(-1)"><i class="fa-solid fa-chevron-left"></i></button>
                <div class="calendar-title" id="calendar_month_title">{{ \Carbon\Carbon::now('Asia/Jakarta')->locale('id')->translatedFormat('F Y') }}</div>
                <button type="button" class="btn-nav" onclick="changeCalendarMonth(1)"><i class="fa-solid fa-chevron-right"></i></button>
            </div>
            <div id="calendar_empty_notice" style="display: none; margin-bottom: 12px; padding: 10px 14px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; font-size: 12px; color: #475569; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;"></div>
            
            <div class="calendar-grid" id="b_calendar_grid">
                <!-- Headers -->
                <div class="calendar-day-header">Sen</div>
                <div class="calendar-day-header">Sel</div>
                <div class="calendar-day-header">Rab</div>
                <div class="calendar-day-header">Kam</div>
                <div class="calendar-day-header">Jum</div>
                <div class="calendar-day-header">Sab</div>
                <div class="calendar-day-header">Min</div>
                
                <!-- Week 1 (Offset 3 days) -->
                <!-- Content will be rendered by renderCalendar() -->
            </div>
            
            <div class="calendar-legend">
                <div class="legend-item"><div class="legend-dot" style="background: #ffc700; border: 1px solid #e0b000;"></div> DP 1</div>
                <div class="legend-item"><div class="legend-dot" style="background: #50cd89; border: 1px solid #47b679;"></div> DP 2</div>
                <div class="legend-item"><div class="legend-dot" style="background: var(--primary); border: 1px solid var(--primary);"></div> LUNAS</div>
            </div>
        </div>

        <div class="panel" id="table_panel" style="display: none; padding: 0;">
            <table class="table-view">
                <thead>
                    <tr>
                        <th>Klien</th>
                        <th>Handler</th>
                        <th>Tanggal Acara</th>
                        <th>Paket & Harga</th>
                        <th>Pembayaran</th>
                        <th>Produksi</th>
                        <th>Link Hasil</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody id="b_table_body">
                    <!-- Table content will be rendered by renderTable() -->
                </tbody>
            </table>
        </div>
        
        <div class="panel" id="workspace_panel" style="display: none; padding: 0; background: transparent; border: none; box-shadow: none;">
            <div style="margin-bottom: 24px;">
                <button onclick="closeWorkspace()" style="background: none; border: none; font-size: 14px; font-weight: 600; color: var(--text-color); cursor: pointer; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-arrow-left"></i> Kembali ke daftar booking
                </button>
            </div>

            <div style="display: flex; gap: 12px; margin-bottom: 24px;">
                <button type="button" id="ws_btn_ringkasan" class="btn" onclick="switchWorkspaceTab('ringkasan')" style="border-radius: 20px; font-weight: 600; padding: 8px 16px; background: white; border: 1px solid var(--border-color); color: var(--text-dark);"><i class="fa-regular fa-calendar-check"></i> Ringkasan &amp; Tagihan</button>
                <button type="button" id="ws_btn_workspace" class="btn btn-secondary" onclick="switchWorkspaceTab('workspace')" style="border-radius: 20px; font-weight: 600; padding: 8px 16px; background: transparent;"><i class="fa-solid fa-file-lines"></i> Event Workspace</button>
            </div>
            <div id="ws_section_ringkasan">
            
            <div style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 16px; margin-bottom: 24px;">
                <div style="background: white; border-radius: 12px; padding: 16px; border: 1px solid var(--border-color); box-shadow: 0 4px 10px rgba(0,0,0,0.02);">
                    <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Nilai Paket</div>
                    <div style="font-size: 18px; font-weight: 700;" id="ws_nilai_paket">Rp 0</div>
                </div>
                <div style="background: white; border-radius: 12px; padding: 16px; border: 1px solid var(--border-color); box-shadow: 0 4px 10px rgba(0,0,0,0.02);">
                    <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Sudah Dibayar</div>
                    <div style="font-size: 18px; font-weight: 700; color: var(--success);" id="ws_sudah_dibayar">Rp 0</div>
                </div>
                <div style="background: white; border-radius: 12px; padding: 16px; border: 1px solid var(--border-color); box-shadow: 0 4px 10px rgba(0,0,0,0.02);">
                    <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Sisa Tagihan Klien</div>
                    <div style="font-size: 18px; font-weight: 700; color: var(--danger);" id="ws_sisa_tagihan">Rp 0</div>
                </div>
                <div style="background: white; border-radius: 12px; padding: 16px; border: 1px solid var(--border-color); box-shadow: 0 4px 10px rgba(0,0,0,0.02);">
                    <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Total Biaya Vendor (HPP)</div>
                    <div style="font-size: 18px; font-weight: 700; color: var(--danger);" id="ws_total_hpp">Rp 0</div>
                </div>
                <div style="background: white; border-radius: 12px; padding: 16px; border: 1px solid var(--border-color); box-shadow: 0 4px 10px rgba(0,0,0,0.02);">
                    <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Total Biaya Acara</div>
                    <div style="font-size: 18px; font-weight: 700; color: var(--text-dark);" id="ws_total_biaya">Rp 0</div>
                </div>
            </div>
            
            <div style="background: white; border-radius: 12px; border: 1px solid var(--border-color); box-shadow: 0 4px 10px rgba(0,0,0,0.02); margin-bottom: 24px; padding: 24px;">
                <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 24px;">
                    <div>
                        <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Estimasi Profit Acara</div>
                        <div style="font-size: 24px; font-weight: 700; color: var(--success);" id="ws_estimasi_profit">Rp 0</div>
                    </div>
                    <div style="text-align: right;">
                        <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Margin</div>
                        <div style="font-size: 24px; font-weight: 700; color: var(--success);" id="ws_margin">0%</div>
                    </div>
                </div>
                
                <div style="display: flex; flex-direction: column; gap: 12px; border-top: 1px solid var(--border-color); padding-top: 16px;">
                    <div style="display: flex; justify-content: space-between; font-size: 13px;">
                        <span style="color: var(--text-color);">Nilai Paket</span>
                        <span style="font-weight: 600;" id="ws_breakdown_paket">Rp 0</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px;">
                        <span style="color: var(--text-color);">Biaya Operasional</span>
                        <span style="font-weight: 600; color: var(--danger);" id="ws_breakdown_operasional">- Rp 0</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px;">
                        <span style="color: var(--text-color);">Biaya Vendor Rekanan (HPP)</span>
                        <span style="font-weight: 600; color: var(--danger);" id="ws_breakdown_hpp">- Rp 0</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px;">
                        <span style="color: var(--text-color);">Pengeluaran Tercatat</span>
                        <span style="font-weight: 600; color: var(--danger);" id="ws_breakdown_pengeluaran">- Rp 0</span>
                    </div>
                </div>
                <div style="font-size: 11px; color: var(--text-muted); margin-top: 16px;">
                    Angka ini otomatis ikut berubah saat kamu menambah vendor rekanan atau mencatat biaya baru untuk acara ini.
                </div>
            </div>
            
            <div style="background: white; border-radius: 12px; border: 1px solid var(--border-color); box-shadow: 0 4px 10px rgba(0,0,0,0.02); padding: 24px;">
                <div style="display: flex; gap: 8px; margin-bottom: 24px;" id="ws_badges">
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 24px;">
                    <div>
                        <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Klien</div>
                        <div style="font-size: 14px; font-weight: 500;" id="ws_klien">-</div>
                    </div>
                    <div>
                        <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Alamat Klien</div>
                        <div style="font-size: 14px; font-weight: 500;" id="ws_alamat">-</div>
                    </div>
                    <div>
                        <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Tanggal Acara</div>
                        <div style="font-size: 14px; font-weight: 500;" id="ws_tanggal">-</div>
                    </div>
                    <div>
                        <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Paket</div>
                        <div style="font-size: 14px; font-weight: 500;" id="ws_paket">-</div>
                    </div>
                    <div>
                        <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px;">Handler</div>
                        <div style="font-size: 14px; font-weight: 500;" id="ws_handler">-</div>
                    </div>
                </div>
                
                <div style="border-top: 1px solid var(--border-color); padding-top: 16px; margin-bottom: 16px;">
                    <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 8px;"><i class="fa-solid fa-heart" style="color: var(--primary);"></i> Rincian Mempelai, Keluarga &amp; Vendor Acara</div>
                    <div id="ws_penapict_details" style="font-size: 13px; line-height: 1.6;">
                    </div>
                </div>
                
                <div style="border-top: 1px solid var(--border-color); padding-top: 16px; margin-bottom: 16px;">
                    <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 8px;">Add-on</div>
                    <div id="ws_addons_list">
                    </div>
                </div>
                
                <div style="border-top: 1px solid var(--border-color); padding-top: 16px; margin-bottom: 16px;">
                    <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 8px;"><i class="fa-solid fa-user-group"></i> Tim Bertugas</div>
                    <div id="ws_team_list" style="font-size: 13px;">
                    </div>
                </div>
                
                <div style="border-top: 1px solid var(--border-color); padding-top: 16px;">
                    <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 8px;">Catatan</div>
                    <div id="ws_catatan" style="font-size: 13px;">
                    </div>
                </div>
            </div>
            </div>
            <div id="ws_section_workspace" style="display: none; background: white; border-radius: 12px; border: 1px solid var(--border-color); padding: 24px; margin-bottom: 24px;">
                <h3 style="margin: 0 0 12px 0; font-size: 16px; font-weight: 700;">Rundown, Tim &amp; Kebutuhan Acara</h3>
                <div id="ws_workspace_details" style="font-size: 13px; line-height: 1.7; color: var(--text-color);"></div>
            </div>
        </div>
    </div>

    @include('components.booking-modal')
    
    <!-- Google Calendar Sync Modal -->
    <div id="googleCalendarSyncModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999; justify-content: center; align-items: center; background: transparent;">
        <div class="modal-content" style="width: 500px; padding: 24px; border-radius: 12px; background: white; box-shadow: 0 10px 40px rgba(0,0,0,0.15); border: 1px solid var(--border-color);">
            <div class="modal-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h2 style="font-size: 16px; font-weight: 600; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-regular fa-calendar-check" style="color: var(--primary-color);"></i> Hubungkan Jadwal Booking ke Google Calendar
                </h2>
                <i class="fa-solid fa-times close-btn" onclick="closeGoogleCalendarSync()" style="cursor: pointer; color: var(--text-muted);"></i>
            </div>
            <div class="modal-body" style="font-size: 13px; color: var(--text-color);">
                <p style="margin-bottom: 16px; line-height: 1.5;">Salin link langganan di bawah ini, lalu tambahkan di Google Calendar melalui menu <strong>Other calendars &rarr; From URL</strong>. Semua booking akan muncul otomatis dan ikut ter-update saat kamu mengubah data.</p>
                
                <div style="display: flex; gap: 8px; margin-bottom: 16px;">
                    @php
                        $calToken = ($sharedOwner?->public_calendar_token ?: $sharedOwner?->public_booking_token) ?: 'studio';
                        $calHttpsUrl = preg_replace('/^http:\/\//i', 'https://', url('/api/public/calendar/' . $calToken . '.ics'));
                    @endphp
                    <input type="text" class="form-control" id="gcal_sync_link" readonly value="{{ $calHttpsUrl }}" style="flex: 1; background: #f9f9f9; padding: 8px 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                    <button class="btn btn-secondary" onclick="copyGcalSyncLink()" style="padding: 8px 16px; border-radius: 8px; background: white; border: 1px solid var(--border-color); cursor: pointer;"><i class="fa-regular fa-copy"></i></button>
                </div>
                
                <ol style="margin-bottom: 16px; padding-left: 20px; line-height: 1.6;">
                    <li>Buka calendar.google.com di browser desktop.</li>
                    <li>Klik tanda + di samping "Other calendars" &rarr; pilih "From URL".</li>
                    <li>Tempel link di atas lalu klik "Add calendar".</li>
                </ol>
                
                <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 16px; line-height: 1.5;">Catatan: Google Calendar menarik ulang link langganan secara berkala (biasanya beberapa jam, bisa sampai 24 jam). Jadi booking baru tidak muncul seketika. Kalau ingin langsung tampil, pakai ikon kalender di Table View untuk menambahkan booking itu secara manual.</p>
                
                <p style="font-size: 12px; color: var(--text-muted); line-height: 1.5;">Link bersifat rahasia. Jangan dibagikan ke pihak lain karena berisi jadwal klien. Untuk satu booking saja, gunakan ikon kalender di Table View.</p>
            </div>
        </div>
    </div>
    <div class="toast-container" id="toast-container"></div>

    <script nonce="{{ $cspNonce ?? '' }}">
        // Fitur Sidebar Collapse
        const btnCollapse = document.getElementById('btn-collapse');
        btnCollapse.addEventListener('click', () => {
            document.body.classList.toggle('sidebar-collapsed');
        });

        // Toast Function
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            if(!container) return;
            
            const toast = document.createElement('div');
            toast.className = 'toast';
            const iconClass = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
            const iconColor = type === 'success' ? 'var(--success)' : 'var(--danger)';
            
            toast.innerHTML = `<i class="fa-solid ${iconClass}" style="color: ${iconColor}; font-size: 16px;"></i> ${message}`;
            container.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'fadeOut 0.3s forwards';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // Booking Modal Logic
        const bookingModal = document.getElementById('bookingModal');
        let addonsData = [];
        let costsData = [];
        let teamData = [];
        let editingBookingId = null;
        let globalBookings = [];

        async function loadBookings() {
            try {
                let res = await fetch('/api/bookings?_t=' + Date.now(), { cache: 'no-store' });
                globalBookings = await res.json();
                
                // Sync local storage if any
                let local = JSON.parse(localStorage.getItem('b_events')) || [];
                if (local.length > 0) {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                    for (let b of local) {
                        await fetch('/api/bookings', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: JSON.stringify(b)
                        });
                    }
                    localStorage.removeItem('b_events');
                    let res2 = await fetch('/api/bookings');
                    globalBookings = await res2.json();
                }
                
                renderTable();
                renderCalendar();
            } catch(e) {
                console.error(e);
            }
        }

        const crewMembersList = [
            'NANANG', 'DANU', 'DIKA', 'ARYA', 'FAUZAN', 'ADIT', 'HOHO', 'ANGGA',
            'AFIF', 'RENDI', 'TIO', 'ZAKY', 'KELVIN', 'FARIS', 'BAGUS', 'ZEN',
            'ITAH', 'RIZKY', 'FAIZAL', 'IRVAN', 'RYAN', 'ARIF', 'CANDRA', 'NAUFAL'
        ];

        let crewTariffsList = [];
        let crewAssignmentsData = [];

        async function loadCrewTariffsForBooking() {
            try {
                const res = await fetch('/api/bookings/crew-tariffs');
                const json = await res.json();
                if (json.success && Array.isArray(json.data)) {
                    crewTariffsList = json.data;
                }
            } catch (e) {}
        }

        function renderCrewAssignments() {
            const container = document.getElementById('b_crew_assignments_container');
            if (!container) return;
            if (!Array.isArray(crewAssignmentsData) || crewAssignmentsData.length === 0) {
                container.innerHTML = `<div style="font-size: 11px; color: var(--text-muted); padding: 6px 0;">Belum ada penugasan kru. Klik "+ Tugaskan Kru" untuk penugasan dengan tarif standar otomatis.</div>`;
                return;
            }
            const esc = window.escapeHtml || (s => String(s ?? ''));
            const tariffOptions = crewTariffsList.map(t => `<option value="${esc(t.crew_name)}">${esc(t.crew_name)} (${esc(t.role)} · Rp ${formatRupiah(t.standard_fee)})</option>`).join('');
            container.innerHTML = crewAssignmentsData.map((asg, idx) => `
                <div style="display: grid; grid-template-columns: 1.4fr 1.1fr 1fr 1fr auto; gap: 6px; align-items: center; background: white; padding: 6px 8px; border-radius: 6px; border: 1px solid #e2e8f0;">
                    <input type="text" list="crew_tariff_datalist" class="form-control" style="font-size: 11px; padding: 5px 6px;" placeholder="Nama Kru" value="${esc(asg.crew_name || '')}" onchange="updateCrewAssignment(${idx}, 'crew_name', this.value)">
                    <select class="form-control" style="font-size: 11px; padding: 5px 6px;" onchange="updateCrewAssignment(${idx}, 'role', this.value)">
                        <option value="Fotografer" ${asg.role === 'Fotografer' ? 'selected' : ''}>Fotografer</option>
                        <option value="Sinematografer" ${asg.role === 'Sinematografer' ? 'selected' : ''}>Sinematografer</option>
                        <option value="Liputan Video" ${asg.role === 'Liputan Video' ? 'selected' : ''}>Liputan Video</option>
                        <option value="Wedding Content Creator" ${asg.role === 'Wedding Content Creator' ? 'selected' : ''}>Wedding Content Creator</option>
                    </select>
                    <input type="text" class="form-control" style="font-size: 11px; padding: 5px 6px; background: #f8fafc;" placeholder="Standar" value="${asg.standard_fee ? formatRupiah(asg.standard_fee) : '0'}" readonly>
                    <input type="text" class="form-control" style="font-size: 11px; padding: 5px 6px;" placeholder="Fee Khusus" value="${asg.custom_fee !== null && asg.custom_fee !== undefined && asg.custom_fee !== '' ? formatRupiah(asg.custom_fee) : ''}" oninput="formatRupiahInput(this)" onchange="updateCrewAssignment(${idx}, 'custom_fee', this.value)">
                    <button type="button" onclick="removeCrewAssignment(${idx})" style="background: none; border: none; color: #ef4444; cursor: pointer; padding: 4px;"><i class="fa-solid fa-trash-can"></i></button>
                </div>
            `).join('') + `<datalist id="crew_tariff_datalist">${tariffOptions}</datalist>`;
        }

        function addBookingCrewAssignment() {
            crewAssignmentsData.push({ crew_name: '', role: 'Fotografer', standard_fee: 0, custom_fee: null, effective_fee: 0 });
            renderCrewAssignments();
        }

        function removeCrewAssignment(idx) {
            crewAssignmentsData.splice(idx, 1);
            renderCrewAssignments();
            recalcCrewFeesFromAssignments();
        }

        function updateCrewAssignment(idx, field, value) {
            const item = crewAssignmentsData[idx];
            if (!item) return;
            if (field === 'crew_name') {
                item.crew_name = value.trim();
                const match = crewTariffsList.find(t => String(t.crew_name || '').toLowerCase() === item.crew_name.toLowerCase());
                if (match) {
                    item.role = match.role || item.role;
                    item.standard_fee = Number(match.standard_fee) || 0;
                }
            } else if (field === 'role') {
                item.role = value;
            } else if (field === 'custom_fee') {
                const parsed = value.trim() === '' ? null : parseRupiah(value);
                item.custom_fee = parsed;
            }
            item.effective_fee = (item.custom_fee !== null && item.custom_fee !== undefined) ? item.custom_fee : (Number(item.standard_fee) || 0);
            renderCrewAssignments();
            recalcCrewFeesFromAssignments();
        }

        function recalcCrewFeesFromAssignments() {
            if (!Array.isArray(crewAssignmentsData) || crewAssignmentsData.length === 0) return;
            let foto = 0, cinema = 0, liputan = 0, konten = 0;
            crewAssignmentsData.forEach(a => {
                const fee = (a.custom_fee !== null && a.custom_fee !== undefined) ? Number(a.custom_fee) : (Number(a.standard_fee) || 0);
                const r = String(a.role || '').toLowerCase();
                if (r.includes('cinema')) cinema += fee;
                else if (r.includes('liputan')) liputan += fee;
                else if (r.includes('konten') || r.includes('content') || r.includes('wcc')) konten += fee;
                else foto += fee;
            });
            const setFmtIf = (id, v) => { const el = document.getElementById(id); if (el) el.value = v > 0 ? formatRupiah(v) : ''; };
            setFmtIf('b_cost_crew_foto', foto);
            setFmtIf('b_cost_crew_cinema', cinema);
            setFmtIf('b_cost_crew_liputan', liputan);
            setFmtIf('b_cost_crew_konten', konten);
        }

        function initCrewFeeMatrix() {
            const container = document.getElementById('b_crew_fee_matrix_container');
            if (!container) return;
            container.innerHTML = crewMembersList.map(c => `
                <div style="display: flex; flex-direction: column; gap: 2px;">
                    <span style="font-size: 10px; font-weight: 700; color: #334155;">${c}</span>
                    <input type="text" id="b_crew_fee_${c}" class="form-control" placeholder="0" style="font-size: 11px; padding: 4px 6px;" oninput="formatRupiahInput(this)">
                </div>
            `).join('');
        }

        function toggleFinancialSection() {
            const body = document.getElementById('financial_section_body');
            const chevron = document.getElementById('financial_chevron');
            const status = document.getElementById('financial_section_status');
            if (!body) return;
            if (body.style.display === 'none' || !body.style.display) {
                body.style.display = 'flex';
                if (chevron) chevron.style.transform = 'rotate(180deg)';
                if (status) status.innerText = 'Tutup Kolom';
            } else {
                body.style.display = 'none';
                if (chevron) chevron.style.transform = 'rotate(0deg)';
                if (status) status.innerText = 'Buka / Edit Kolom';
            }
        }

        function autoDistributeCosts() {
            let crewFoto = 0, c4r = 0, pkg = 0, alb = 0, frame = 0, cinema = 0, liputan = 0, konten = 0;
            if (Array.isArray(costsData)) {
                costsData.forEach(c => {
                    const name = (c.name || '').toLowerCase();
                    const amt = (parseFloat(c.price) || 0) * (parseFloat(c.qty) || 1);
                    if (name.includes('4r')) c4r += amt;
                    else if (name.includes('pack') || name.includes('box') || name.includes('fd')) pkg += amt;
                    else if (name.includes('album')) alb += amt;
                    else if (name.includes('frame') || name.includes('jumbo')) frame += amt;
                    else if (name.includes('cinema')) cinema += amt;
                    else if (name.includes('liputan')) liputan += amt;
                    else if (name.includes('konten')) konten += amt;
                    else if (name.includes('foto') || name.includes('fg')) crewFoto += amt;
                });
            }
            if (c4r > 0 && document.getElementById('b_cost_cetak_4r')) document.getElementById('b_cost_cetak_4r').value = formatRupiah(c4r);
            if (pkg > 0 && document.getElementById('b_cost_packaging')) document.getElementById('b_cost_packaging').value = formatRupiah(pkg);
            if (alb > 0 && document.getElementById('b_cost_album')) document.getElementById('b_cost_album').value = formatRupiah(alb);
            if (frame > 0 && document.getElementById('b_cost_cetak_jumbo')) document.getElementById('b_cost_cetak_jumbo').value = formatRupiah(frame);
            if (cinema > 0 && document.getElementById('b_cost_crew_cinema')) document.getElementById('b_cost_crew_cinema').value = formatRupiah(cinema);
            if (liputan > 0 && document.getElementById('b_cost_crew_liputan')) document.getElementById('b_cost_crew_liputan').value = formatRupiah(liputan);
            if (konten > 0 && document.getElementById('b_cost_crew_konten')) document.getElementById('b_cost_crew_konten').value = formatRupiah(konten);
            if (crewFoto > 0 && document.getElementById('b_cost_crew_foto')) document.getElementById('b_cost_crew_foto').value = formatRupiah(crewFoto);

            const pkgPrice = parseRupiah(document.getElementById('b_package_price')?.value);
            if (pkgPrice > 0 && document.getElementById('b_sales_fee') && !document.getElementById('b_sales_fee').value) {
                document.getElementById('b_sales_fee').value = formatRupiah(Math.round(pkgPrice * 0.1));
            }

            const pName = (document.getElementById('b_package_name')?.value || '').toLowerCase();
            if (pName.includes('basic') || pName.includes('bk')) {
                const cb = document.getElementById('feat_p_b'); if (cb) cb.checked = true;
                const cbb = document.getElementById('feat_b_bk'); if (cbb) cbb.checked = true;
            }
            if (pName.includes('exclusive')) {
                const cb = document.getElementById('feat_p_e'); if (cb) cb.checked = true;
                const cbc = document.getElementById('feat_c_e'); if (cbc) cbc.checked = true;
            }
            if (pName.includes('wb') || pName.includes('wedding book')) {
                const cb = document.getElementById('feat_p_wb'); if (cb) cb.checked = true;
            }
            if (pName.includes('cinema') || pName.includes('wcc')) {
                const cb = document.getElementById('feat_c_b'); if (cb) cb.checked = true;
            }
            if (pName.includes('liputan')) {
                const cb = document.getElementById('feat_l_b'); if (cb) cb.checked = true;
            }
            if (pName.includes('konten') || pName.includes('sde')) {
                const cb = document.getElementById('feat_k_sde'); if (cb) cb.checked = true;
            }
            showToast('Rincian biaya & kategori berhasil dihitung otomatis!');
        }

        function openBookingModal(id = null) {
            initCrewFeeMatrix();
            if (typeof id !== 'string') id = null;
            editingBookingId = id;
            if (id) {
                document.getElementById('booking_modal_title').innerText = 'Edit Booking & Biaya Operasional';
                
                const bookings = globalBookings;
                const b = bookings.find(x => (x.uuid && x.uuid === id) || x.id == id);
                editingBookingId = b ? (b.uuid || b.id) : id;
                if (b) {
                    if (document.getElementById('b_business_unit')) document.getElementById('b_business_unit').value = (b.business_unit || 'PENAPICT').replace(/^penapict$/i, 'PENAPICT').replace(/^penapict studio$/i, 'PENAPICT Studio');
                    if (document.getElementById('b_addon_package')) document.getElementById('b_addon_package').value = b.addon_package || '';
                    if (document.getElementById('b_print_4r_item')) document.getElementById('b_print_4r_item').value = b.print_4r_item || '';
                    if (document.getElementById('b_print_jumbo_item')) document.getElementById('b_print_jumbo_item').value = b.print_jumbo_item || '';
                    crewAssignmentsData = Array.isArray(b.crew_assignments) ? JSON.parse(JSON.stringify(b.crew_assignments)) : [];
                    renderCrewAssignments();
                    if (document.getElementById('b_lead_id')) document.getElementById('b_lead_id').value = b.lead_id || '';
                    document.getElementById('b_client_name').value = b.client_name || '';
                    document.getElementById('b_client_wa').value = b.client_wa_number || '';
                    document.getElementById('b_client_address').value = b.client_address || '';
                    if (document.getElementById('b_lead_source')) document.getElementById('b_lead_source').value = b.lead_source || 'Chat WhatsApp';
                    document.getElementById('b_event_date').value = b.event_date ? b.event_date.substring(0, 10) : '';
                    document.getElementById('b_start_time').value = b.start_time || '';
                    document.getElementById('b_end_time').value = b.end_time || '';
                    document.getElementById('b_package_name').value = b.package_name || '';
                    document.getElementById('b_package_price').value = b.package_price ? new Intl.NumberFormat('id-ID').format(b.package_price) : '';
                    document.getElementById('b_package_qty').value = b.package_qty || '1';
                    document.getElementById('b_paid_amount').value = b.paid_amount ? new Intl.NumberFormat('id-ID').format(b.paid_amount) : '0';
                    document.getElementById('b_discount').value = b.discount ? new Intl.NumberFormat('id-ID').format(b.discount) : '0';
                    document.getElementById('b_payment_date').value = b.payment_date ? b.payment_date.substring(0, 10) : '';
                    let currentPayStatus = b.payment_status || 'DP 1';
                    if (currentPayStatus === 'Termin 2' || currentPayStatus === 'DP 2') {
                        currentPayStatus = 'DP 2';
                    } else if (currentPayStatus !== 'Lunas' && currentPayStatus !== 'Menunggu DP') {
                        currentPayStatus = 'DP 1';
                    }
                    document.getElementById('b_payment_status').value = currentPayStatus;
                    if (!document.getElementById('b_payment_status').value) {
                        document.getElementById('b_payment_status').value = 'DP 1';
                    }
                    const canVerifyDpModal = {{ in_array(auth()->user()?->getNormalizedRole(), ['owner', 'finance'], true) ? 'true' : 'false' }};
                    const verifyBtnModal = document.getElementById('btnVerifyDpModal');
                    if (verifyBtnModal) {
                        verifyBtnModal.style.display = (canVerifyDpModal && currentPayStatus === 'Menunggu DP') ? 'inline-flex' : 'none';
                        verifyBtnModal.dataset.bookingId = b.uuid || b.id;
                        verifyBtnModal.dataset.dpAmount = Number(b.dp_required || b.dp_amount || 0);
                    }
                    const verifiedMetaEl = document.getElementById('b_dp_verified_meta');
                    if (verifiedMetaEl) {
                        if (b.verified_by) {
                            const verTime = b.verified_at ? new Date(b.verified_at).toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }) + ' WIB' : '';
                            verifiedMetaEl.textContent = `Diverifikasi oleh: ${b.verified_by}${verTime ? ' · ' + verTime : ''}`;
                            verifiedMetaEl.style.display = 'block';
                        } else {
                            verifiedMetaEl.textContent = '';
                            verifiedMetaEl.style.display = 'none';
                        }
                    }
                    const proofBoxModal = document.getElementById('b_dp_proof_container');
                    const proofImgModal = document.getElementById('b_dp_proof_img');
                    const proofLinkModal = document.getElementById('b_dp_proof_link');
                    if (proofBoxModal && b.dp_proof_url) {
                        proofBoxModal.style.display = 'block';
                        if (proofLinkModal) proofLinkModal.href = b.dp_proof_url;
                        if (proofImgModal) {
                            if (!String(b.dp_proof_url).toLowerCase().endsWith('.pdf')) {
                                proofImgModal.src = b.dp_proof_url;
                                proofImgModal.style.display = 'block';
                            } else {
                                proofImgModal.style.display = 'none';
                            }
                        }
                    } else if (proofBoxModal) {
                        proofBoxModal.style.display = 'none';
                        if (proofImgModal) { proofImgModal.src = ''; proofImgModal.style.display = 'none'; }
                    }
                    
                    // Production Status Custom Logic
                    const stdOptions = ['Pre-Event', 'Hari H', 'Proses Edit', 'Revisi', 'Selesai & Terkirim'];
                    if (b.production_status && !stdOptions.includes(b.production_status)) {
                        document.getElementById('b_production_status').value = 'custom';
                        document.getElementById('b_custom_status_container').style.display = 'flex';
                        document.getElementById('b_production_status').style.display = 'none';
                        document.getElementById('b_custom_status_input').value = b.production_status;
                    } else {
                        document.getElementById('b_production_status').value = b.production_status || 'Pre-Event';
                        document.getElementById('b_custom_status_container').style.display = 'none';
                        document.getElementById('b_production_status').style.display = 'block';
                        document.getElementById('b_custom_status_input').value = '';
                    }
                    
                    document.getElementById('b_result_link').value = b.result_link || '';
                    document.getElementById('b_notes').value = b.notes || '';

                    // Wedding & Studio Fields
                    if (document.getElementById('b_groom_name')) document.getElementById('b_groom_name').value = b.groom_name || '';
                    if (document.getElementById('b_bride_name')) document.getElementById('b_bride_name').value = b.bride_name || '';
                    if (document.getElementById('b_parents_name')) document.getElementById('b_parents_name').value = b.parents_name || '';
                    if (document.getElementById('b_client_instagram')) document.getElementById('b_client_instagram').value = b.client_instagram || '';
                    if (document.getElementById('b_akad_time')) document.getElementById('b_akad_time').value = b.akad_time || '';
                    if (document.getElementById('b_reception_time')) document.getElementById('b_reception_time').value = b.reception_time || '';
                    if (document.getElementById('b_sort_foto')) document.getElementById('b_sort_foto').value = b.sort_foto || '';
                    if (document.getElementById('b_vendor_mua')) document.getElementById('b_vendor_mua').value = b.vendor_mua || '';
                    if (document.getElementById('b_vendor_henna')) document.getElementById('b_vendor_henna').value = b.vendor_henna || '';
                    if (document.getElementById('b_vendor_busana')) document.getElementById('b_vendor_busana').value = b.vendor_busana || '';
                    if (document.getElementById('b_vendor_mc')) document.getElementById('b_vendor_mc').value = b.vendor_mc || '';
                    if (document.getElementById('b_vendor_dekorasi')) document.getElementById('b_vendor_dekorasi').value = b.vendor_dekorasi || '';
                    if (document.getElementById('b_vendor_wo')) document.getElementById('b_vendor_wo').value = b.vendor_wo || '';
                    if (document.getElementById('b_transport_cost')) document.getElementById('b_transport_cost').value = b.transport_cost ? formatRupiah(b.transport_cost) : '';
                    if (document.getElementById('b_maps_link')) document.getElementById('b_maps_link').value = b.maps_link || '';

                    // Marketing
                    if (document.getElementById('b_marketing_name')) {
                        document.getElementById('b_marketing_name').value = b.marketing_name || 'Danu';
                    }

                    // Package Feature Checkboxes
                    const feat = b.package_features || {};
                    const pFeat = feat.photo || [];
                    const cFeat = feat.cinema || [];
                    const lFeat = feat.liputan || [];
                    const kFeat = feat.konten || [];
                    const bFeat = feat.bundling || [];

                    const setCb = (id, checked) => { const el = document.getElementById(id); if (el) el.checked = !!checked; };
                    setCb('feat_p_b', pFeat.includes('B'));
                    setCb('feat_p_e', pFeat.includes('E'));
                    setCb('feat_p_wb', pFeat.includes('WB'));
                    setCb('feat_p_roll', pFeat.includes('ROLL'));

                    setCb('feat_c_b', cFeat.includes('B'));
                    setCb('feat_c_e', cFeat.includes('E'));
                    setCb('feat_c_l', cFeat.includes('L'));

                    setCb('feat_l_b', lFeat.includes('B'));
                    setCb('feat_l_e', lFeat.includes('E'));
                    setCb('feat_l_l', lFeat.includes('L'));

                    setCb('feat_k_h', kFeat.includes('H'));
                    setCb('feat_k_f', kFeat.includes('F'));
                    setCb('feat_k_sde', kFeat.includes('SDE'));

                    setCb('feat_b_bk', bFeat.includes('BK'));
                    setCb('feat_b_bc', bFeat.includes('BC'));
                    setCb('feat_b_l', bFeat.includes('L'));

                    // Financial Breakdown Inputs
                    const setFmt = (id, val) => { const el = document.getElementById(id); if (el) el.value = (val && val > 0) ? formatRupiah(val) : ''; };
                    setFmt('b_cost_crew_foto', b.cost_crew_foto);
                    setFmt('b_cost_cetak_4r', b.cost_cetak_4r);
                    setFmt('b_cost_packaging', b.cost_packaging);
                    setFmt('b_cost_album', b.cost_album);
                    setFmt('b_cost_cetak_jumbo', b.cost_cetak_jumbo);
                    setFmt('b_cost_crew_cinema', b.cost_crew_cinema);
                    setFmt('b_laba_cinema', b.laba_cinema);
                    setFmt('b_cost_crew_liputan', b.cost_crew_liputan);
                    setFmt('b_laba_liputan', b.laba_liputan);
                    setFmt('b_cost_crew_konten', b.cost_crew_konten);
                    setFmt('b_laba_konten', b.laba_konten);
                    setFmt('b_sales_fee', b.sales_fee);

                    // Extras
                    const ext = b.extras_detail || {};
                    setFmt('b_extra_cetak', ext.cetak);
                    setFmt('b_extra_drive', ext.drive);
                    setFmt('b_extra_transport', ext.transport);
                    if (document.getElementById('b_extra_keterangan')) {
                        document.getElementById('b_extra_keterangan').value = ext.keterangan || '';
                    }

                    // Crew Fee Matrix
                    const crewFees = b.crew_fee_details || {};
                    crewMembersList.forEach(c => {
                        setFmt('b_crew_fee_' + c, crewFees[c]);
                    });
                    
                    addonsData = b.addons || [];
                    costsData = b.operational_costs || [];
                    teamData = b.team_members || [];
                    
                    toggleHandlerBadge();
                }
            } else {
                document.getElementById('booking_modal_title').innerText = 'Tambah Booking';
                // Reset form
                if (document.getElementById('b_business_unit')) document.getElementById('b_business_unit').value = 'PENAPICT';
                if (document.getElementById('b_addon_package')) document.getElementById('b_addon_package').value = '';
                if (document.getElementById('b_print_4r_item')) document.getElementById('b_print_4r_item').value = '';
                if (document.getElementById('b_print_jumbo_item')) document.getElementById('b_print_jumbo_item').value = '';
                crewAssignmentsData = [];
                renderCrewAssignments();
                if (document.getElementById('b_lead_id')) document.getElementById('b_lead_id').value = '';
                document.getElementById('b_client_name').value = '';
                document.getElementById('b_client_wa').value = '';
                document.getElementById('b_client_address').value = '';
                if (document.getElementById('b_lead_source')) document.getElementById('b_lead_source').value = 'Chat WhatsApp';
                document.getElementById('b_event_date').value = '';
                document.getElementById('b_start_time').value = '';
                document.getElementById('b_end_time').value = '';
                document.getElementById('b_package_name').value = '';
                document.getElementById('b_package_price').value = '';
                document.getElementById('b_package_qty').value = '1';
                document.getElementById('b_paid_amount').value = '0';
                document.getElementById('b_discount').value = '0';
                document.getElementById('b_payment_date').value = '';
                document.getElementById('b_payment_status').value = 'DP 1';
                document.getElementById('b_production_status').value = 'Pre-Event';
                const verifyBtnModalReset = document.getElementById('btnVerifyDpModal');
                if (verifyBtnModalReset) verifyBtnModalReset.style.display = 'none';
                const proofBoxReset = document.getElementById('b_dp_proof_container');
                if (proofBoxReset) proofBoxReset.style.display = 'none';
                const verifiedMetaReset = document.getElementById('b_dp_verified_meta');
                if (verifiedMetaReset) { verifiedMetaReset.textContent = ''; verifiedMetaReset.style.display = 'none'; }
                document.getElementById('b_custom_status_container').style.display = 'none';
                document.getElementById('b_production_status').style.display = 'block';
                document.getElementById('b_custom_status_input').value = '';
                document.getElementById('b_result_link').value = '';
                document.getElementById('b_notes').value = '';

                // Reset Wedding & Studio fields
                const penapictInputs = ['b_groom_name', 'b_bride_name', 'b_parents_name', 'b_client_instagram', 'b_akad_time', 'b_reception_time', 'b_sort_foto', 'b_vendor_mua', 'b_vendor_henna', 'b_vendor_busana', 'b_vendor_mc', 'b_vendor_dekorasi', 'b_vendor_wo', 'b_transport_cost', 'b_maps_link'];
                penapictInputs.forEach(id => {
                    const el = document.getElementById(id);
                    if (el) el.value = '';
                });

                // Reset financial fields
                if (document.getElementById('b_marketing_name')) {
                    document.getElementById('b_marketing_name').value = 'Danu';
                }
                document.querySelectorAll('#financial_section_body input[type="checkbox"]').forEach(cb => cb.checked = false);
                document.querySelectorAll('#financial_section_body input[type="text"]').forEach(inp => inp.value = '');
                
                addonsData = [];
                costsData = [];
                teamData = [];
                
                toggleHandlerBadge();
            }
            
            renderAddons();
            renderCosts();
            renderTeam();
            calculateBooking();
            
            bookingModal.style.display = 'flex';
        }

        function closeBookingModal() {
            bookingModal.style.display = 'none';
        }
        
        function toggleCustomStatus() {
            const select = document.getElementById('b_production_status');
            const container = document.getElementById('b_custom_status_container');
            const input = document.getElementById('b_custom_status_input');
            
            if (select.value === 'custom') {
                select.style.display = 'none';
                container.style.display = 'flex';
                input.focus();
            } else {
                select.style.display = 'block';
                container.style.display = 'none';
            }
        }
        
        function cancelCustomStatus() {
            const select = document.getElementById('b_production_status');
            const container = document.getElementById('b_custom_status_container');
            const input = document.getElementById('b_custom_status_input');
            
            select.value = 'Pre-Event';
            select.style.display = 'block';
            container.style.display = 'none';
            input.value = '';
        }
        
        function toggleHandlerBadge() {
            const clientName = document.getElementById('b_client_name').value;
            const badge = document.getElementById('b_handler_badge');
            if (clientName.trim() !== '') {
                badge.style.display = 'inline-block';
            } else {
                badge.style.display = 'none';
            }
        }

        // Helper functions for Rupiah input formatting
        function formatRupiahInput(input) {
            let value = input.value.replace(/[^,\d]/g, '').toString();
            if (value) {
                input.value = new Intl.NumberFormat('id-ID').format(value);
            } else {
                input.value = '';
            }
        }
        
        function parseRupiah(str) {
            if (!str) return 0;
            return parseInt(str.toString().replace(/[^0-9]/g, '')) || 0;
        }

        function addBookingAddon() {
            addonsData.push({ name: '', qty: 1, price: 0 });
            renderAddons();
            calculateBooking();
        }

        function removeBookingAddon(index) {
            addonsData.splice(index, 1);
            renderAddons();
            calculateBooking();
        }

        function renderAddons() {
            const container = document.getElementById('b_addons_container');
            if (addonsData.length === 0) {
                container.innerHTML = '<p style="font-size: 13px; color: var(--text-muted); margin: 0;">Belum ada add-on.</p>';
                return;
            }
            let html = '';
            addonsData.forEach((item, index) => {
                html += `
                <div style="display: flex; gap: 12px; margin-bottom: 12px; align-items: center;">
                    <input type="text" class="form-control" placeholder="Nama Add-on" value="${item.name}" onchange="addonsData[${index}].name = this.value">
                    <input type="number" class="form-control" placeholder="Qty" value="${item.qty}" min="1" oninput="addonsData[${index}].qty = parseFloat(this.value) || 1; calculateBooking();" style="width: 80px;">
                    <input type="text" class="form-control" placeholder="Harga" value="${item.price ? new Intl.NumberFormat('id-ID').format(item.price) : ''}" oninput="formatRupiahInput(this); addonsData[${index}].price = parseRupiah(this.value); calculateBooking();" style="width: 150px;">
                    <button onclick="removeBookingAddon(${index})" style="background: none; border: none; color: var(--danger); cursor: pointer;"><i class="fa-solid fa-trash"></i></button>
                </div>
                `;
            });
            container.innerHTML = html;
        }

        function addBookingCost() {
            costsData.push({ name: '', qty: 1, price: 0 });
            renderCosts();
            calculateBooking();
        }

        function removeBookingCost(index) {
            costsData.splice(index, 1);
            renderCosts();
            calculateBooking();
        }

        function renderCosts() {
            const container = document.getElementById('b_costs_container');
            if (costsData.length === 0) {
                container.innerHTML = '<p style="font-size: 13px; color: var(--text-muted); margin: 0;">Belum ada biaya operasional.</p>';
                return;
            }
            let html = '';
            costsData.forEach((item, index) => {
                html += `
                <div style="display: flex; gap: 12px; margin-bottom: 12px; align-items: center;">
                    <input type="text" class="form-control" placeholder="Nama Biaya (contoh: transport)" value="${item.name}" onchange="costsData[${index}].name = this.value">
                    <input type="number" class="form-control" placeholder="Qty" value="${item.qty || 1}" min="1" oninput="costsData[${index}].qty = parseFloat(this.value) || 1; calculateBooking();" style="width: 80px;">
                    <input type="text" class="form-control" placeholder="Harga" value="${item.price ? new Intl.NumberFormat('id-ID').format(item.price) : ''}" oninput="formatRupiahInput(this); costsData[${index}].price = parseRupiah(this.value); calculateBooking();" style="width: 150px;">
                    <button onclick="removeBookingCost(${index})" style="background: none; border: none; color: var(--danger); cursor: pointer;"><i class="fa-solid fa-trash"></i></button>
                </div>
                `;
            });
            container.innerHTML = html;
        }

        function addBookingTeam() {
            teamData.push({ role: '', name: '' });
            renderTeam();
        }

        function removeBookingTeam(index) {
            teamData.splice(index, 1);
            renderTeam();
        }

        function renderTeam() {
            const container = document.getElementById('b_team_container');
            if (teamData.length === 0) {
                container.innerHTML = '<p style="font-size: 13px; color: var(--text-muted); margin: 0;">Belum ada tim.</p>';
                return;
            }
            let html = '';
            teamData.forEach((item, index) => {
                html += `
                <div style="display: flex; gap: 12px; margin-bottom: 12px; align-items: center;">
                    <input type="text" class="form-control" placeholder="Nama anggota tim" value="${item.name}" onchange="teamData[${index}].name = this.value" style="flex: 2;">
                    <input type="text" class="form-control" placeholder="Posisi / job desk" value="${item.role}" onchange="teamData[${index}].role = this.value" style="flex: 1;">
                    <button onclick="removeBookingTeam(${index})" style="background: none; border: none; color: var(--danger); cursor: pointer;"><i class="fa-solid fa-trash"></i></button>
                </div>
                `;
            });
            container.innerHTML = html;
        }

        function formatRupiah(num) {
            const val = (num === null || num === undefined || isNaN(num)) ? 0 : Number(num);
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val);
        }

        function calculateBooking() {
            const packagePrice = parseRupiah(document.getElementById('b_package_price').value);
            const packageQty = parseFloat(document.getElementById('b_package_qty').value) || 1;
            const discount = parseRupiah(document.getElementById('b_discount').value);
            
            const totalPackage = packagePrice * packageQty;
            const totalAddon = addonsData.reduce((sum, item) => sum + ((parseFloat(item.price) || 0) * (parseFloat(item.qty) || 1)), 0);
            const totalIncome = totalPackage + totalAddon - discount;
            
            const totalCost = costsData.reduce((sum, item) => sum + ((parseFloat(item.price) || 0) * (parseFloat(item.qty) || 1)), 0);
            const profit = totalIncome - totalCost;
            
            document.getElementById('b_label_total_income').innerText = formatRupiah(totalIncome);
            document.getElementById('b_label_total_cost').innerText = formatRupiah(totalCost);
            
            // Dynamic label for income
            if (discount > 0 || totalAddon > 0) {
                let addonStr = totalAddon > 0 ? ` + add-on Rp ${new Intl.NumberFormat('id-ID').format(totalAddon)}` : '';
                let discStr = discount > 0 ? ` - diskon Rp ${new Intl.NumberFormat('id-ID').format(discount)}` : '';
                document.getElementById('b_label_total_harga_addon').innerText = `Total Harga (paket${addonStr}${discStr})`;
                document.getElementById('b_label_summary_income').innerText = `Total Pendapatan (paket${addonStr}${discStr})`;
            } else {
                document.getElementById('b_label_summary_income').innerText = `Total Pendapatan (Paket + Add-On)`;
                document.getElementById('b_label_total_harga_addon').innerText = `Total Harga (paket + add-on)`;
            }
            
            document.getElementById('b_summary_income').innerText = formatRupiah(totalIncome);
            document.getElementById('b_summary_cost').innerText = formatRupiah(totalCost);
            document.getElementById('b_summary_profit').innerText = formatRupiah(profit);
        }

        async function saveBooking() {
            const clientNameVal = (document.getElementById('b_client_name')?.value || '').trim();
            const eventDateVal = (document.getElementById('b_event_date')?.value || '').trim();
            const packagePrice = parseRupiah(document.getElementById('b_package_price').value);

            // RT-16: Prevent saving empty booking from browser
            if (!clientNameVal) {
                showToast('Nama klien wajib diisi!', 'error');
                document.getElementById('b_client_name')?.focus();
                return;
            }
            if (!eventDateVal) {
                showToast('Tanggal acara wajib diisi!', 'error');
                document.getElementById('b_event_date')?.focus();
                return;
            }
            if (packagePrice <= 0) {
                showToast('Harga paket harus lebih dari Rp 0!', 'error');
                document.getElementById('b_package_price')?.focus();
                return;
            }

            const btn = document.getElementById('btnSaveBooking');
            btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Menyimpan...';
            btn.disabled = true;
            
            // Re-calculate to ensure variables are fresh
            const packageQty = parseFloat(document.getElementById('b_package_qty').value) || 1;
            const discount = parseRupiah(document.getElementById('b_discount').value);
            const totalPackage = packagePrice * packageQty;
            const totalAddon = addonsData.reduce((sum, item) => sum + ((parseFloat(item.price) || 0) * (parseFloat(item.qty) || 1)), 0);
            const totalIncome = totalPackage + totalAddon - discount;
            const totalCost = costsData.reduce((sum, item) => sum + ((parseFloat(item.price) || 0) * (parseFloat(item.qty) || 1)), 0);
            const profit = totalIncome - totalCost;
            
            let prodStatus = document.getElementById('b_production_status').value;
            if (prodStatus === 'custom') {
                prodStatus = document.getElementById('b_custom_status_input').value || 'Status Custom';
            }

            // Collect Financial & Category breakdown
            const packageFeatures = { photo: [], cinema: [], liputan: [], konten: [], bundling: [] };
            if (document.getElementById('feat_p_b')?.checked) packageFeatures.photo.push('B');
            if (document.getElementById('feat_p_e')?.checked) packageFeatures.photo.push('E');
            if (document.getElementById('feat_p_wb')?.checked) packageFeatures.photo.push('WB');
            if (document.getElementById('feat_p_roll')?.checked) packageFeatures.photo.push('ROLL');

            if (document.getElementById('feat_c_b')?.checked) packageFeatures.cinema.push('B');
            if (document.getElementById('feat_c_e')?.checked) packageFeatures.cinema.push('E');
            if (document.getElementById('feat_c_l')?.checked) packageFeatures.cinema.push('L');

            if (document.getElementById('feat_l_b')?.checked) packageFeatures.liputan.push('B');
            if (document.getElementById('feat_l_e')?.checked) packageFeatures.liputan.push('E');
            if (document.getElementById('feat_l_l')?.checked) packageFeatures.liputan.push('L');

            if (document.getElementById('feat_k_h')?.checked) packageFeatures.konten.push('H');
            if (document.getElementById('feat_k_f')?.checked) packageFeatures.konten.push('F');
            if (document.getElementById('feat_k_sde')?.checked) packageFeatures.konten.push('SDE');

            if (document.getElementById('feat_b_bk')?.checked) packageFeatures.bundling.push('BK');
            if (document.getElementById('feat_b_bc')?.checked) packageFeatures.bundling.push('BC');
            if (document.getElementById('feat_b_l')?.checked) packageFeatures.bundling.push('L');

            const crewFeeDetails = {};
            crewMembersList.forEach(c => {
                const fee = parseRupiah(document.getElementById('b_crew_fee_' + c)?.value);
                if (fee > 0) crewFeeDetails[c] = fee;
            });

            const extraCetak = parseRupiah(document.getElementById('b_extra_cetak')?.value);
            const extraDrive = parseRupiah(document.getElementById('b_extra_drive')?.value);
            const extraTransport = parseRupiah(document.getElementById('b_extra_transport')?.value);
            const extraKet = document.getElementById('b_extra_keterangan')?.value || '';
            const extrasDetail = {
                cetak: extraCetak,
                drive: extraDrive,
                transport: extraTransport,
                jumlah: extraCetak + extraDrive + extraTransport,
                keterangan: extraKet
            };

            const costCrewFoto = parseRupiah(document.getElementById('b_cost_crew_foto')?.value);
            const costCetak4r = parseRupiah(document.getElementById('b_cost_cetak_4r')?.value);
            const costPackaging = parseRupiah(document.getElementById('b_cost_packaging')?.value);
            const costAlbum = parseRupiah(document.getElementById('b_cost_album')?.value);
            const costCetakJumbo = parseRupiah(document.getElementById('b_cost_cetak_jumbo')?.value);
            const costCrewCinema = parseRupiah(document.getElementById('b_cost_crew_cinema')?.value);
            const labaCinema = parseRupiah(document.getElementById('b_laba_cinema')?.value);
            const costCrewLiputan = parseRupiah(document.getElementById('b_cost_crew_liputan')?.value);
            const labaLiputan = parseRupiah(document.getElementById('b_laba_liputan')?.value);
            const costCrewKonten = parseRupiah(document.getElementById('b_cost_crew_konten')?.value);
            const labaKonten = parseRupiah(document.getElementById('b_laba_konten')?.value);
            const salesFee = parseRupiah(document.getElementById('b_sales_fee')?.value);

            let effectiveTotalCost = totalCost;
            const breakdownSum = costCrewFoto + costCetak4r + costPackaging + costAlbum + costCetakJumbo + costCrewCinema + costCrewLiputan + costCrewKonten + salesFee;
            if (effectiveTotalCost === 0 && breakdownSum > 0) {
                effectiveTotalCost = breakdownSum;
            }

            const payload = {
                business_unit: document.getElementById('b_business_unit')?.value || 'PENAPICT',
                addon_package: document.getElementById('b_addon_package')?.value || null,
                print_4r_item: document.getElementById('b_print_4r_item')?.value || null,
                print_jumbo_item: document.getElementById('b_print_jumbo_item')?.value || null,
                crew_assignments: crewAssignmentsData,
                client_name: document.getElementById('b_client_name').value,
                lead_id: document.getElementById('b_lead_id')?.value || null,
                client_wa_number: document.getElementById('b_client_wa').value,
                client_address: document.getElementById('b_client_address').value,
                lead_source: document.getElementById('b_lead_source')?.value || 'Chat WhatsApp',
                event_date: document.getElementById('b_event_date').value,
                start_time: document.getElementById('b_start_time').value,
                end_time: document.getElementById('b_end_time').value,
                package_name: (document.getElementById('b_package_name').value || '').trim() || 'Paket Studio Reguler',
                package_price: packagePrice,
                package_qty: packageQty,
                paid_amount: parseRupiah(document.getElementById('b_paid_amount').value),
                discount: discount,
                addons: addonsData,
                operational_costs: costsData,
                total_income: totalIncome,
                total_operational_cost: effectiveTotalCost,
                net_profit: (totalIncome - effectiveTotalCost),
                payment_date: document.getElementById('b_payment_date').value,
                payment_status: (document.getElementById('b_payment_status')?.value || 'DP 1'),
                production_status: (prodStatus || 'Pre-Event'),
                result_link: document.getElementById('b_result_link').value,
                team_members: teamData,
                notes: document.getElementById('b_notes').value,
                // Wedding & Studio Fields
                groom_name: document.getElementById('b_groom_name')?.value || null,
                bride_name: document.getElementById('b_bride_name')?.value || null,
                parents_name: document.getElementById('b_parents_name')?.value || null,
                client_instagram: document.getElementById('b_client_instagram')?.value || null,
                akad_time: document.getElementById('b_akad_time')?.value || null,
                reception_time: document.getElementById('b_reception_time')?.value || null,
                sort_foto: document.getElementById('b_sort_foto')?.value || null,
                vendor_mua: document.getElementById('b_vendor_mua')?.value || null,
                vendor_henna: document.getElementById('b_vendor_henna')?.value || null,
                vendor_busana: document.getElementById('b_vendor_busana')?.value || null,
                vendor_mc: document.getElementById('b_vendor_mc')?.value || null,
                vendor_dekorasi: document.getElementById('b_vendor_dekorasi')?.value || null,
                vendor_wo: document.getElementById('b_vendor_wo')?.value || null,
                transport_cost: parseRupiah(document.getElementById('b_transport_cost')?.value),
                maps_link: document.getElementById('b_maps_link')?.value || null,
                // Financial breakdown fields
                marketing_name: document.getElementById('b_marketing_name')?.value || 'Danu',
                cost_crew_foto: costCrewFoto,
                cost_cetak_4r: costCetak4r,
                cost_packaging: costPackaging,
                cost_album: costAlbum,
                cost_cetak_jumbo: costCetakJumbo,
                cost_crew_cinema: costCrewCinema,
                laba_cinema: labaCinema,
                cost_crew_liputan: costCrewLiputan,
                laba_liputan: labaLiputan,
                cost_crew_konten: costCrewKonten,
                laba_konten: labaKonten,
                sales_fee: salesFee,
                package_features: packageFeatures,
                extras_detail: extrasDetail,
                crew_fee_details: crewFeeDetails,
            };
            
            if (editingBookingId) {
                payload.id = editingBookingId;
            }

            if (!payload.event_date) payload.event_date = null;
            if (!payload.payment_date) payload.payment_date = null;
            if (!payload.start_time) payload.start_time = null;
            if (!payload.end_time) payload.end_time = null;
            if (!payload.payment_status) {
                payload.payment_status = (parseFloat(payload.paid_amount) || 0) > 0 ? 'DP 1' : 'Menunggu DP';
            }
            if (!payload.production_status) payload.production_status = 'Pre-Event';
            
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            fetch('/api/bookings', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify(payload)
            }).then(async r => {
                const data = await r.json().catch(() => null);
                if (!r.ok || !data || !data.success) {
                    throw new Error(data?.error || data?.message || 'Gagal menyimpan booking');
                }
                return data;
            }).then(async data => {
                showToast(editingBookingId ? 'Booking diperbarui!' : 'Booking ditambahkan!');
                closeBookingModal();
                await loadBookings(); // Reload fresh data from DB

                const wsPanel = document.getElementById('workspace_panel');
                if (window.currentWorkspaceBookingId && wsPanel && wsPanel.style.display !== 'none') {
                    openWorkspace(window.currentWorkspaceBookingId, window.currentWorkspaceTab || 'ringkasan');
                }
                
                btn.innerHTML = 'Simpan Booking';
                btn.disabled = false;
            }).catch(e => {
                console.error(e);
                window.appAlert(e.message || 'Gagal menyimpan booking', 'Gagal');
                btn.innerHTML = 'Simpan Booking';
                btn.disabled = false;
            });
        }

        // --- PACKAGE AUTOCOMPLETE & LOCAL STORAGE LOGIC ---
        const packageInput = document.getElementById('b_package_name');
        const packageDropdown = document.getElementById('package_dropdown');
        const packagePriceInput = document.getElementById('b_package_price');
        
        let masterSavedPackages = [];
        let masterHppTemplates = [];

        function getSavedPackages() {
            return masterSavedPackages;
        }

        async function fetchMasterPackages() {
            try {
                // One-time cleanup/migration of legacy localStorage packages
                let legacyPkgs = [];
                try {
                    legacyPkgs = JSON.parse(localStorage.getItem('savedPackages')) || [];
                } catch (e) { legacyPkgs = []; }

                const res = await fetch('/api/bookings/packages');
                if (res.ok) {
                    const json = await res.json();
                    if (json && json.success && Array.isArray(json.data)) {
                        masterSavedPackages = json.data;
                    }
                }

                if (Array.isArray(legacyPkgs) && legacyPkgs.length > 0 && masterSavedPackages.length === 0) {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    for (const lp of legacyPkgs) {
                        if (lp && lp.name) {
                            await fetch('/api/bookings/packages', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                                body: JSON.stringify({ name: lp.name, price: Number(lp.price || 0) })
                            });
                        }
                    }
                    const res2 = await fetch('/api/bookings/packages');
                    if (res2.ok) {
                        const j2 = await res2.json();
                        if (j2 && j2.success && Array.isArray(j2.data)) masterSavedPackages = j2.data;
                    }
                }
                localStorage.removeItem('savedPackages');
            } catch (e) {
                console.warn('Failed to fetch master packages:', e);
            }
        }
        document.addEventListener('DOMContentLoaded', () => {
            fetchMasterPackages();
            fetchHppTemplates();
        });
        
        async function savePackageToLocal() {
            const name = packageInput.value.trim();
            const price = parseRupiah(packagePriceInput.value) || 0;
            if (!name) return;

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            try {
                const res = await fetch('/api/bookings/packages', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify({ name, price })
                });
                const json = await res.json().catch(() => ({}));
                if (res.ok && json.success) {
                    await fetchMasterPackages();
                    showToast('Paket & harga tersimpan ke database');
                    packageDropdown.style.display = 'none';
                } else {
                    showToast(json.error || 'Gagal menyimpan paket ke database', 'error');
                }
            } catch (e) {
                showToast('Gagal menyimpan paket ke database', 'error');
            }
        }
        
        function checkPackagePrice() {
            const name = packageInput.value.trim().toLowerCase();
            const packages = getSavedPackages();
            
            // Auto fill exact match
            const exactMatch = packages.find(p => p.name.toLowerCase() === name);
            if (exactMatch) {
                packagePriceInput.value = exactMatch.price;
                calculateBooking();
            }
            
            // Show suggestions
            if (packages.length > 0) {
                renderPackageDropdown(packages.filter(p => p.name.toLowerCase().includes(name)));
            } else {
                packageDropdown.style.display = 'none';
            }
        }
        
        function renderPackageDropdown(filteredPackages) {
            if (filteredPackages.length === 0) {
                packageDropdown.style.display = 'none';
                return;
            }
            
            const esc = window.escapeHtml || (s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])));
            let html = '';
            filteredPackages.forEach(pkg => {
                html += `
                <div class="package-dropdown-item" style="display: flex; justify-content: space-between; align-items: center; padding: 10px 16px; border-bottom: 1px solid rgba(255,255,255,0.1);">
                    <div data-pkg-name="${esc(pkg.name)}" data-pkg-price="${Number(pkg.price || 0)}" onclick="selectPackage(this.dataset.pkgName, Number(this.dataset.pkgPrice))" style="cursor: pointer; flex: 1;">
                        <div style="font-size: 13px; font-weight: 600;">${esc(pkg.name)}</div>
                        <div style="font-size: 12px; color: rgba(255,255,255,0.7);">${formatRupiah(pkg.price)}</div>
                    </div>
                    <button type="button" data-pkg-id="${pkg.uuid || pkg.id || ''}" data-pkg-name="${esc(pkg.name)}" onclick="deleteSavedPackage(event, this.dataset.pkgName, this.dataset.pkgId)" style="background: none; border: none; color: var(--danger); cursor: pointer; font-size: 14px; padding: 4px;"><i class="fa-regular fa-trash-can"></i></button>
                </div>`;
            });
            
            packageDropdown.innerHTML = html;
            packageDropdown.style.display = 'block';
        }
        
        function selectPackage(name, price) {
            packageInput.value = name;
            packagePriceInput.value = price ? new Intl.NumberFormat('id-ID').format(price) : '';
            packageDropdown.style.display = 'none';
            calculateBooking();
        }
        
        async function deleteSavedPackage(event, name, pkgId) {
            event.stopPropagation();
            if (!pkgId) return;
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            try {
                const res = await fetch(`/api/bookings/packages/${pkgId}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                });
                if (res.ok) {
                    masterSavedPackages = masterSavedPackages.filter(p => String(p.uuid || p.id) !== String(pkgId));
                    renderPackageDropdown(masterSavedPackages);
                    if (masterSavedPackages.length === 0) {
                        packageDropdown.style.display = 'none';
                    }
                    showToast('Paket dihapus dari database');
                }
            } catch (e) {
                console.error(e);
            }
        }
        
        function togglePackageDropdown(e) {
            if (e) {
                e.stopPropagation();
                e.preventDefault();
            }
            if (packageDropdown.style.display === 'block') {
                packageDropdown.style.display = 'none';
            } else {
                const packages = getSavedPackages();
                if (packages.length > 0) {
                    renderPackageDropdown(packages);
                } else {
                    packageDropdown.innerHTML = '<div style="padding: 10px 16px; font-size: 12px; color: rgba(255,255,255,0.5);">Belum ada paket tersimpan</div>';
                    packageDropdown.style.display = 'block';
                }
            }
        }
        
        // Show all on focus if empty
        packageInput.addEventListener('click', (e) => {
            if (!packageInput.value.trim() || packageDropdown.style.display !== 'block') {
                const packages = getSavedPackages();
                if (packages.length > 0) renderPackageDropdown(packages);
            }
        });
        
        packageInput.addEventListener('focus', () => {
            if (!packageInput.value.trim() && packageDropdown.style.display !== 'block') {
                const packages = getSavedPackages();
                if (packages.length > 0) renderPackageDropdown(packages);
            }
        });
        
        // Hide dropdown on click outside
        document.addEventListener('click', (e) => {
            if (e.target !== packageInput && e.target !== packageDropdown && !packageDropdown.contains(e.target)) {
                packageDropdown.style.display = 'none';
            }
        });
        
        // --- HPP TEMPLATE LOGIC (Database-backed via StudioOperationalSetting.hpp_templates) ---
        function getHppTemplates() {
            return masterHppTemplates;
        }

        async function fetchHppTemplates() {
            try {
                let legacyHpp = [];
                try {
                    legacyHpp = JSON.parse(localStorage.getItem('hppTemplates')) || [];
                } catch (e) { legacyHpp = []; }

                const res = await fetch('/api/bookings/hpp-templates');
                if (res.ok) {
                    const json = await res.json();
                    if (json && json.success && Array.isArray(json.data)) {
                        masterHppTemplates = json.data;
                    }
                }

                if (Array.isArray(legacyHpp) && legacyHpp.length > 0 && masterHppTemplates.length === 0) {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    await fetch('/api/bookings/hpp-templates', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                        body: JSON.stringify({ templates: legacyHpp })
                    });
                    masterHppTemplates = legacyHpp;
                }
                localStorage.removeItem('hppTemplates');
                refreshHppTemplateDropdown();
            } catch (e) {
                console.warn('Failed to fetch HPP templates:', e);
            }
        }

        async function persistHppTemplatesToServer(templates) {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch('/api/bookings/hpp-templates', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ templates })
            });
            const json = await res.json().catch(() => ({}));
            if (res.ok && json.success) {
                masterHppTemplates = Array.isArray(json.data) ? json.data : templates;
                return true;
            }
            return false;
        }
        
        function refreshHppTemplateDropdown() {
            const select = document.getElementById('b_hpp_template');
            const templates = getHppTemplates();
            const esc = window.escapeHtml || (s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])));
            if (templates.length === 0) {
                select.innerHTML = '<option value="">Belum ada template HPP</option>';
            } else {
                let html = '<option value="">Pilih Template HPP...</option>';
                templates.forEach(t => {
                    const itemCount = t.items ? t.items.length : 0;
                    html += `<option value="${esc(t.name)}">${esc(t.name)} (${itemCount} item)</option>`;
                });
                select.innerHTML = html;
            }
            onHppTemplateChange(); // Reset buttons
        }

        function onHppTemplateChange() {
            const select = document.getElementById('b_hpp_template');
            const applyBtn = document.getElementById('btn_apply_hpp_template');
            const deleteBtn = document.getElementById('btn_delete_hpp_template');
            
            if (select.value) {
                applyBtn.style.display = 'block';
                deleteBtn.style.display = 'block';
            } else {
                applyBtn.style.display = 'none';
                deleteBtn.style.display = 'none';
            }
        }
        
        function toggleSaveHppInput() {
            const btn = document.getElementById('btn_show_save_hpp');
            const group = document.getElementById('b_hpp_save_input_group');
            
            if (group.style.display === 'none' || !group.style.display) {
                group.style.display = 'flex';
                btn.style.display = 'none';
                document.getElementById('b_hpp_template_name').focus();
            } else {
                group.style.display = 'none';
                btn.style.display = 'block';
            }
        }
        
        async function saveHppTemplate() {
            const name = document.getElementById('b_hpp_template_name').value.trim();
            if (!name) {
                showToast('Masukkan nama template', 'error');
                return;
            }
            if (costsData.length === 0) {
                showToast('Tambahkan minimal satu biaya operasional', 'error');
                return;
            }
            
            let templates = [...getHppTemplates()];
            const existingIndex = templates.findIndex(t => t.name.toLowerCase() === name.toLowerCase());
            
            if (existingIndex >= 0) {
                templates[existingIndex] = { name, items: [...costsData] };
            } else {
                templates.push({ name, items: [...costsData] });
            }
            
            const ok = await persistHppTemplatesToServer(templates);
            if (ok) {
                showToast('Template HPP disimpan ke database');
                document.getElementById('b_hpp_template_name').value = '';
                toggleSaveHppInput();
                refreshHppTemplateDropdown();
            } else {
                showToast('Gagal menyimpan template HPP', 'error');
            }
        }
        
        function applyHppTemplate() {
            const select = document.getElementById('b_hpp_template');
            const name = select.value;
            if (!name) return;
            
            const templates = getHppTemplates();
            const template = templates.find(t => t.name === name);
            if (template) {
                costsData = JSON.parse(JSON.stringify(template.items || []));
                renderCosts();
                calculateBooking();
                const itemCount = template.items ? template.items.length : 0;
                showToast(`Template "${template.name}" diterapkan (${itemCount} item)`);
            }
            select.value = '';
            onHppTemplateChange();
        }
        
        async function deleteHppTemplate() {
            const select = document.getElementById('b_hpp_template');
            const name = select.value;
            if (!name) return;
            
            const confirmed = await window.confirmModal({
                title: 'Hapus Template HPP?',
                message: `Hapus template HPP "${name}" dari database?`,
                confirmText: 'Ya, Hapus',
                cancelText: 'Batal'
            });
            if (!confirmed) return;

            const remaining = getHppTemplates().filter(t => t.name !== name);
            const ok = await persistHppTemplatesToServer(remaining);
            if (ok) {
                showToast(`Template "${name}" dihapus dari database`);
                refreshHppTemplateDropdown();
            } else {
                showToast('Gagal menghapus template HPP', 'error');
            }
        }
        
        // Initialize dropdowns and calendar on load using current date (new Date())
        document.addEventListener('DOMContentLoaded', () => {
            initMonthFilter();
            renderCalendar();
            refreshHppTemplateDropdown();
            loadBookings();
            loadCrewTariffsForBooking();
        });
        
        // --- VIEW TOGGLE LOGIC ---
        function switchView(view) {
            const btnCalendar = document.getElementById('btn_calendar_view');
            const btnTable = document.getElementById('btn_table_view');
            const pnlCalendar = document.getElementById('calendar_panel');
            const pnlTable = document.getElementById('table_panel');
            
            if (view === 'table') {
                btnCalendar.classList.remove('active');
                btnTable.classList.add('active');
                pnlCalendar.style.display = 'none';
                pnlTable.style.display = 'block';
                renderTable();
            } else {
                btnTable.classList.remove('active');
                btnCalendar.classList.add('active');
                pnlTable.style.display = 'none';
                pnlCalendar.style.display = 'block';
                renderCalendar();
            }
        }
        
        function getFilteredBookings() {
            let bookings = globalBookings;
            const searchVal = document.getElementById('b_search_input').value.toLowerCase();
            const monthVal = document.getElementById('b_month_filter').value;
            
            return bookings.filter(b => {
                let matchSearch = true;
                if (searchVal) {
                    const str = `${b.client_name || ''} ${b.client_wa_number || ''} ${b.package_name || ''}`.toLowerCase();
                    matchSearch = str.includes(searchVal);
                }
                
                let matchMonth = true;
                if (monthVal !== 'all' && b.event_date) {
                    matchMonth = b.event_date.startsWith(monthVal);
                }
                
                return matchSearch && matchMonth;
            });
        }

        function filterBookings() {
            renderTable();
            renderCalendar();
        }

        const _initialDate = new Date();
        let currentCalYear = _initialDate.getFullYear();
        let currentCalMonth = _initialDate.getMonth();

        function initMonthFilter() {
            const select = document.getElementById('b_month_filter');
            if (!select) return;
            const now = new Date();
            const currYear = now.getFullYear();
            const currMonth = now.getMonth();
            const monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

            select.innerHTML = '<option value="all">Semua Bulan</option>';
            for (let offset = -6; offset <= 12; offset++) {
                const d = new Date(currYear, currMonth + offset, 1);
                const y = d.getFullYear();
                const m = String(d.getMonth() + 1).padStart(2, '0');
                const val = `${y}-${m}`;
                const label = `${monthNames[d.getMonth()]} ${y}`;
                const opt = document.createElement('option');
                opt.value = val;
                opt.textContent = label;
                if (offset === 0) {
                    opt.selected = true;
                }
                select.appendChild(opt);
            }
        }

        function copyPublicBookingLink() {
            const token = '{{ auth()->check() ? auth()->user()->getPublicBookingToken() : "" }}';
            const url = window.location.origin + '/book' + (token ? '/' + token : '');
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(url).then(() => {
                    showToast('Link Form Booking Publik berhasil disalin!', 'success');
                }).catch(() => {
                    window.appCopyModal('Salin link form booking publik', url);
                });
            } else {
                window.appCopyModal('Salin link form booking publik', url);
            }
        }

        function copyReviewLink(uuid) {
            if (!uuid) return window.appAlert('UUID booking belum tersedia.', 'Perhatian');
            const url = window.location.origin + '/review/' + uuid;
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(url).then(() => {
                    showToast('Link Form Review Klien berhasil disalin!', 'success');
                }).catch(() => {
                    window.appCopyModal('Salin link review klien', url);
                });
            } else {
                window.appCopyModal('Salin link review klien', url);
            }
        }

        function changeCalendarMonth(offset) {
            const filterEl = document.getElementById('b_month_filter');
            if (filterEl && filterEl.value && filterEl.value !== 'all' && filterEl.value.includes('-')) {
                const parts = filterEl.value.split('-');
                currentCalYear = parseInt(parts[0], 10);
                currentCalMonth = parseInt(parts[1], 10) - 1;
            }

            currentCalMonth += offset;
            if (currentCalMonth > 11) {
                currentCalMonth = 0;
                currentCalYear++;
            } else if (currentCalMonth < 0) {
                currentCalMonth = 11;
                currentCalYear--;
            }

            if (filterEl) {
                const targetVal = `${currentCalYear}-${String(currentCalMonth + 1).padStart(2, '0')}`;
                let hasOption = Array.from(filterEl.options).some(opt => opt.value === targetVal);
                if (!hasOption) {
                    const monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                    const opt = document.createElement('option');
                    opt.value = targetVal;
                    opt.textContent = `${monthNames[currentCalMonth]} ${currentCalYear}`;
                    filterEl.appendChild(opt);
                }
                filterEl.value = targetVal;
            }

            renderTable();
            renderCalendar();
        }

        function jumpCalendarToMonth(yearMonth) {
            const filterEl = document.getElementById('b_month_filter');
            if (!filterEl) return;
            if (yearMonth && yearMonth !== 'all' && !Array.from(filterEl.options).some(o => o.value === yearMonth)) {
                const parts = yearMonth.split('-');
                const y = parseInt(parts[0], 10);
                const m = parseInt(parts[1], 10) - 1;
                const monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                const opt = document.createElement('option');
                opt.value = yearMonth;
                opt.textContent = `${monthNames[m] || parts[1]} ${y}`;
                filterEl.appendChild(opt);
            }
            filterEl.value = yearMonth || 'all';
            filterBookings();
        }

        // --- CALENDAR LOGIC ---
        function renderCalendar() {
            const grid = document.getElementById('b_calendar_grid');
            if (!grid) return;
            
            const monthVal = document.getElementById('b_month_filter').value;
            
            // If filter is set to specific month, sync calendar to that month
            if (monthVal !== 'all' && monthVal.includes('-')) {
                const parts = monthVal.split('-');
                currentCalYear = parseInt(parts[0], 10);
                currentCalMonth = parseInt(parts[1], 10) - 1;
            }
            
            // Update calendar header text
            const headerTitle = document.getElementById('calendar_month_title');
            if (headerTitle) {
                const d = new Date(currentCalYear, currentCalMonth, 1);
                const formatter = new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' });
                headerTitle.innerText = monthVal === 'all' ? formatter.format(d) + " (Semua Bulan)" : formatter.format(d);
            }
            
            const daysInMonth = new Date(currentCalYear, currentCalMonth + 1, 0).getDate();
            let firstDay = new Date(currentCalYear, currentCalMonth, 1).getDay();
            const firstDayOffset = firstDay === 0 ? 6 : firstDay - 1; // 0=Senin
            
            let html = `
                <div class="calendar-day-header">Sen</div>
                <div class="calendar-day-header">Sel</div>
                <div class="calendar-day-header">Rab</div>
                <div class="calendar-day-header">Kam</div>
                <div class="calendar-day-header">Jum</div>
                <div class="calendar-day-header">Sab</div>
                <div class="calendar-day-header">Min</div>
            `;
            
            // Empty offset days
            for (let i = 0; i < firstDayOffset; i++) {
                html += `<div class="calendar-day empty-day" style="opacity: 0; pointer-events: none; border: none; background: transparent;"></div>`;
            }
            
            const bookings = getFilteredBookings();
            let renderedInThisMonth = 0;
            
            for (let i = 1; i <= daysInMonth; i++) {
                const today = new Date();
                const isToday = (i === today.getDate() && currentCalMonth === today.getMonth() && currentCalYear === today.getFullYear());
                const mStr = String(currentCalMonth + 1).padStart(2, '0');
                const dStr = String(i).padStart(2, '0');
                const dateStr = `${currentCalYear}-${mStr}-${dStr}`;
                
                // Find events for this date
                const dayEvents = bookings.filter(b => b.event_date && b.event_date.substring(0, 10) === dateStr);
                renderedInThisMonth += dayEvents.length;
                
                let eventsHtml = '';
                dayEvents.forEach(evt => {
                    let bgCol = '#ffc700';
                    let textCol = '#fff';
                    let borderCol = '#e0b000';
                    let labelPrefix = '';
                    
                    if (evt.payment_status === 'Menunggu DP') {
                        bgCol = '#f1f5f9';
                        textCol = '#475569';
                        borderCol = '#94a3b8';
                        labelPrefix = '[Menunggu DP] ';
                    } else if (evt.payment_status === 'DP 2' || evt.payment_status === 'Termin 2') {
                        bgCol = '#50cd89';
                        textCol = '#fff';
                        borderCol = '#47b679';
                    } else if (evt.payment_status === 'Lunas') {
                        let dynamicPrimary = window.getComputedStyle(document.documentElement).getPropertyValue('--primary').trim() || '#4472c4';
                        bgCol = dynamicPrimary;
                        textCol = '#fff';
                        borderCol = dynamicPrimary;
                    }
                    
                    eventsHtml += `<div class="event-pill" onclick="openBookingModal('${evt.uuid || evt.id}')" style="cursor: pointer; margin-top: 4px; padding: 4px 8px; border-radius: 4px; background: ${bgCol}; color: ${textCol}; border: 1px ${evt.payment_status === 'Menunggu DP' ? 'dashed' : 'solid'} ${borderCol}; font-size: 11px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${labelPrefix}${window.escapeHtml(evt.client_name || 'No Name')}</div>`;
                });
                
                html += `
                <div class="calendar-day ${isToday ? 'today' : ''}">
                    <div class="calendar-day-num">${i}</div>
                    ${eventsHtml}
                </div>
                `;
            }
            
            // Pad end of grid
            const totalCells = firstDayOffset + daysInMonth;
            const remainingCells = 35 - totalCells; // 5 weeks * 7 days = 35
            for (let i = 0; i < (remainingCells > 0 ? remainingCells : (42 - totalCells > 0 ? 42 - totalCells : 0)); i++) {
                html += `<div class="calendar-day empty-day" style="opacity: 0; pointer-events: none; border: none; background: transparent;"></div>`;
            }
            
            grid.innerHTML = html;

            const noticeEl = document.getElementById('calendar_empty_notice');
            if (noticeEl) {
                if (renderedInThisMonth === 0 && globalBookings.length > 0) {
                    const datedBookings = globalBookings.filter(b => b.event_date && b.event_date.length >= 7);
                    if (datedBookings.length > 0) {
                        const firstYm = datedBookings[0].event_date.substring(0, 7);
                        noticeEl.style.display = 'flex';
                        noticeEl.innerHTML = `
                            <span>Tidak ada acara pada bulan ini. Terdapat <strong>${globalBookings.length} booking</strong> terdaftar (terdekat: <strong>${window.escapeHtml(datedBookings[0].event_date.substring(0, 10))}</strong> — ${window.escapeHtml(datedBookings[0].client_name || 'Klien')}).</span>
                            <div style="display:flex; gap:8px;">
                                <button type="button" class="btn-secondary" style="padding:5px 10px; font-size:11px; border-radius:6px;" onclick="jumpCalendarToMonth('${window.escapeHtml(firstYm)}')">Buka Bulan Acara</button>
                                <button type="button" class="btn-secondary" style="padding:5px 10px; font-size:11px; border-radius:6px;" onclick="switchView('table'); jumpCalendarToMonth('all');">Lihat Semua di Tabel</button>
                            </div>
                        `;
                    } else {
                        noticeEl.style.display = 'flex';
                        noticeEl.innerHTML = `
                            <span>Terdapat <strong>${globalBookings.length} booking</strong> tanpa Tanggal Acara.</span>
                            <button type="button" class="btn-secondary" style="padding:5px 10px; font-size:11px; border-radius:6px;" onclick="switchView('table'); jumpCalendarToMonth('all');">Lihat di Table View</button>
                        `;
                    }
                } else {
                    noticeEl.style.display = 'none';
                }
            }
        }

        // --- TABLE LOGIC ---
        function renderTable() {
            const tbody = document.getElementById('b_table_body');
            if (!tbody) return;
            
            const bookings = getFilteredBookings();
            if (bookings.length === 0) {
                tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; color: var(--text-muted); padding: 32px;">Belum ada data booking.</td></tr>`;
                return;
            }
            
            const canVerifyDp = {{ in_array(auth()->user()?->getNormalizedRole(), ['owner', 'finance'], true) ? 'true' : 'false' }};
            let html = '';
            bookings.forEach(b => {
                let badgeClass = 'badge-dp1';
                if (b.payment_status === 'DP 2' || b.payment_status === 'Termin 2') badgeClass = 'badge-dp2';
                if (b.payment_status === 'Lunas') badgeClass = 'badge-lunas';
                if (b.payment_status === 'Menunggu DP') badgeClass = 'badge-dp1';
                
                const ownerName = @json(auth()->check() ? auth()->user()->name : 'PENAPICT');
                let handlersHtml = `<span class="handler-badge">${window.escapeHtml(ownerName)}</span>`;
                
                let resultLinkHtml = '-';
                if (b.result_link) {
                    const safeUrl = window.escapeHtml(b.result_link);
                    resultLinkHtml = `<div style="display: flex; align-items: center; gap: 8px;"><i class="fa-solid fa-link" style="color: var(--text-muted);"></i><a href="${safeUrl}" target="_blank" rel="noopener noreferrer" style="color: var(--text-color); text-decoration: none; font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 150px;">${safeUrl}</a><i class="fa-solid fa-arrow-up-right-from-square" style="font-size: 10px; color: var(--text-muted);"></i></div>`;
                }

                const verifyDpBtn = (canVerifyDp && b.payment_status === 'Menunggu DP')
                    ? `<button type="button" class="btn" style="padding:3px 8px;font-size:11px;background:#ecfdf5;color:#059669;border:1px solid #a7f3d0;border-radius:6px;margin-right:4px;" onclick="verifyBookingDp('${b.uuid || b.id}', ${Number(b.dp_required || b.dp_amount || 0)})" title="Verifikasi bukti transfer DP">Verifikasi DP</button>`
                    : '';
                const proofBadge = b.dp_proof_url
                    ? `<a href="${window.escapeHtml(b.dp_proof_url)}" target="_blank" rel="noopener noreferrer" style="display:inline-flex;align-items:center;gap:4px;padding:3px 7px;font-size:11px;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;border-radius:6px;text-decoration:none;margin-right:4px;" title="Lihat Bukti Transfer DP"><i class="fa-solid fa-receipt"></i> Bukti TF</a>`
                    : '';

                const verifiedTimeStr = b.verified_at
                    ? new Date(b.verified_at).toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }) + ' WIB'
                    : '';
                const verifiedBadge = b.verified_by
                    ? `<div style="font-size: 10px; color: #059669; margin-top: 4px;"><i class="fa-solid fa-circle-check"></i> Verifikasi: ${window.escapeHtml(b.verified_by)}${verifiedTimeStr ? ' &middot; ' + window.escapeHtml(verifiedTimeStr) : ''}</div>`
                    : '';
                html += `
                <tr>
                    <td>
                        <div style="font-weight: 600;">${window.escapeHtml(b.client_name || '-')}</div>
                        <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">${window.escapeHtml(b.client_wa_number || '')}</div>
                        ${b.client_address ? `<div style="font-size: 11px; color: var(--text-muted);">${window.escapeHtml(b.client_address)}</div>` : ''}
                    </td>
                    <td>${handlersHtml || '-'}</td>
                    <td>${window.escapeHtml(b.event_date ? b.event_date.substring(0, 10) : '-')}</td>
                    <td>
                        <div style="font-weight: 500;">${window.escapeHtml(b.package_name || '-')}</div>
                        <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">Rp ${new Intl.NumberFormat('id-ID').format(b.package_price || 0)} &middot; dibayar</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Rp ${new Intl.NumberFormat('id-ID').format(b.paid_amount || 0)}</div>
                    </td>
                    <td><span class="badge-status ${badgeClass}">${window.escapeHtml(b.payment_status || 'Menunggu DP')}</span>${verifiedBadge}</td>
                    <td><span class="badge-status badge-production">${window.escapeHtml(b.production_status || 'Pre-Event')}</span></td>
                    <td>${resultLinkHtml}</td>
                    <td>
                        <div class="action-icons">
                            ${proofBadge}
                            ${verifyDpBtn}
                            <i class="fa-solid fa-star" title="Salin Link Review Klien (Bintang & Feedback Kru)" onclick="copyReviewLink('${window.escapeHtml(b.public_review_token || '')}')" style="cursor: pointer; color: #f59e0b;"></i>
                            <i class="fa-regular fa-folder" title="Buka event workspace" onclick="openWorkspace('${b.id}')"></i>
                            <i class="fa-regular fa-calendar-check" title="Tambah ke google calender" onclick="addToGoogleCalendar('${b.id}')"></i>
                            <i class="fa-solid fa-pen" onclick="openBookingModal('${b.uuid || b.id}')"></i>
                            <i class="fa-regular fa-trash-can delete" onclick="deleteBooking('${b.uuid || b.id}')"></i>
                        </div>
                    </td>
                </tr>
                `;
            });
            tbody.innerHTML = html;
        }

        let _leadSearchTimer = null;
        window.searchLeadsDropdown = function(query, immediate = false) {
            clearTimeout(_leadSearchTimer);
            const dd = document.getElementById('b_lead_dropdown');
            if (!dd) return;
            const runSearch = async () => {
                try {
                    const res = await fetch('/api/leads/search?q=' + encodeURIComponent(query || ''));
                    if (!res.ok) return;
                    const leads = await res.json();
                    if (!Array.isArray(leads) || leads.length === 0) {
                        if ((query || '').trim() !== '') {
                            dd.innerHTML = `<div style="padding: 8px 12px; font-size: 12px; color: #64748b;">Tidak ada lead cocok — lanjutkan ketik untuk membuat klien &amp; lead baru.</div>`;
                            dd.style.display = 'block';
                        } else {
                            dd.style.display = 'none';
                        }
                        return;
                    }
                    dd.innerHTML = leads.map(l => `
                        <div style="padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #f1f5f9; font-size: 12px;"
                             onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='#fff'"
                             data-id="${l.id}"
                             data-name="${window.escapeHtml(l.client_name || '')}"
                             data-wa="${window.escapeHtml(l.client_wa_number || '')}"
                             data-date="${window.escapeHtml(l.event_date || '')}"
                             data-loc="${window.escapeHtml(l.location || '')}"
                             data-pkg="${window.escapeHtml(l.package || '')}"
                             onclick="selectLeadOption(this)">
                            <div style="font-weight: 600; color: #181c32;">${window.escapeHtml(l.client_name || l.client_wa_number || 'Lead')}</div>
                            <div style="font-size: 11px; color: #64748b;">${window.escapeHtml(l.client_wa_number || '-')} &bull; ${window.escapeHtml(l.status || 'New')}</div>
                        </div>
                    `).join('');
                    dd.style.display = 'block';
                } catch (e) {}
            };
            if (immediate) {
                runSearch();
            } else {
                _leadSearchTimer = setTimeout(runSearch, 180);
            }
        };

        window.selectLeadOption = function(el) {
            if (document.getElementById('b_lead_id')) document.getElementById('b_lead_id').value = el.dataset.id || '';
            if (document.getElementById('b_client_name')) document.getElementById('b_client_name').value = el.dataset.name || '';
            if (document.getElementById('b_client_wa')) document.getElementById('b_client_wa').value = el.dataset.wa || '';
            if (el.dataset.date && document.getElementById('b_event_date')) document.getElementById('b_event_date').value = el.dataset.date.substring(0, 10);
            if (el.dataset.loc && document.getElementById('b_client_address')) document.getElementById('b_client_address').value = el.dataset.loc;
            if (el.dataset.pkg && document.getElementById('b_package_name')) {
                document.getElementById('b_package_name').value = el.dataset.pkg;
                if (typeof checkPackagePrice === 'function') checkPackagePrice();
            }
            const dd = document.getElementById('b_lead_dropdown');
            if (dd) dd.style.display = 'none';
            toggleHandlerBadge();
        };

        document.addEventListener('click', (e) => {
            const dd = document.getElementById('b_lead_dropdown');
            const inp = document.getElementById('b_client_name');
            if (dd && inp && !dd.contains(e.target) && e.target !== inp) {
                dd.style.display = 'none';
            }
        });

        window.verifyBookingDpFromModal = async function() {
            const btn = document.getElementById('btnVerifyDpModal');
            const bookingId = btn?.dataset?.bookingId;
            const dpAmount = Number(btn?.dataset?.dpAmount || 0);
            if (!bookingId) return;
            await window.verifyBookingDp(bookingId, dpAmount);
            closeBookingModal();
        };

        window.verifyBookingDp = async function(bookingId, dpAmount) {
            const ok = await window.confirmModal({
                title: 'Verifikasi Transfer DP',
                message: `Apakah bukti transfer DP sebesar Rp ${new Intl.NumberFormat('id-ID').format(dpAmount)} sudah diterima di rekening studio?\n\nSetelah diverifikasi, status akan berubah menjadi DP 1 dan tercatat di Laporan Keuangan.`,
                confirmText: 'Verifikasi DP'
            });
            if (!ok) return;
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const res = await fetch(`/api/bookings/${bookingId}/verify-dp`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ amount: dpAmount })
            });
            const json = await res.json();
            if (res.ok && json.success) {
                showToast('Pembayaran DP berhasil diverifikasi!', 'success');
                loadBookings();
            loadCrewTariffsForBooking();
            } else {
                await window.confirmModal({ title: 'Gagal Verifikasi DP', message: json.error || 'Terjadi kesalahan', confirmText: 'Tutup', cancelText: 'OK' });
            }
        };

        window.switchWorkspaceTab = function(tab) {
            window.currentWorkspaceTab = tab;
            const ring = document.getElementById('ws_section_ringkasan');
            const ws = document.getElementById('ws_section_workspace');
            const b1 = document.getElementById('ws_btn_ringkasan');
            const b2 = document.getElementById('ws_btn_workspace');
            if (tab === 'workspace') {
                if (ring) ring.style.display = 'none';
                if (ws) ws.style.display = 'block';
                if (b2) {
                    b2.style.background = 'white';
                    b2.style.border = '1px solid var(--border-color)';
                    b2.style.color = 'var(--text-dark)';
                }
                if (b1) {
                    b1.style.background = 'transparent';
                    b1.style.border = '1px solid transparent';
                    b1.style.color = 'var(--text-muted)';
                }
            } else {
                if (ring) ring.style.display = 'block';
                if (ws) ws.style.display = 'none';
                if (b1) {
                    b1.style.background = 'white';
                    b1.style.border = '1px solid var(--border-color)';
                    b1.style.color = 'var(--text-dark)';
                }
                if (b2) {
                    b2.style.background = 'transparent';
                    b2.style.border = '1px solid transparent';
                    b2.style.color = 'var(--text-muted)';
                }
            }
        };

        async function deleteBooking(id) {
            const ok = await window.confirmModal({
                title: 'Hapus Booking',
                message: 'Yakin ingin menghapus booking ini?',
                confirmText: 'Hapus',
                danger: true
            });
            if(ok) {
                const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                fetch('/api/bookings/' + id, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrfToken }
                }).then(() => {
                    loadBookings();
            loadCrewTariffsForBooking();
                    showToast('Booking dihapus', 'success');
                }).catch(e => console.error(e));
            }
        }

        const defaultTitleH1 = "Booking & Operasional Management";
        const defaultTitleP = "Pantau jadwal acara, pembayaran, biaya operasional, dan estimasi profit setiap klien.";

        function openWorkspace(id, preserveTab = 'ringkasan') {
            window.currentWorkspaceBookingId = id;
            const bookings = globalBookings;
            const b = bookings.find(x => x.id == id);
            if (!b) return;

            document.querySelector('.controls-row').style.display = 'none';
            document.getElementById('calendar_panel').style.display = 'none';
            document.getElementById('table_panel').style.display = 'none';
            
            document.getElementById('main_title_h1').innerText = b.client_name || 'Tanpa Nama';
            const dateStr = b.event_date ? new Date(b.event_date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'}) : '-';
            document.getElementById('main_title_p').innerText = `${b.package_name || '-'} - ${dateStr}`;
            
            const pkgPrice = parseFloat(b.package_price) || 0;
            const pkgQty = parseFloat(b.package_qty) || 1;
            const paidAmount = parseFloat(b.paid_amount) || 0;
            const discount = parseFloat(b.discount) || 0;
            
            let addonsTotal = 0;
            let addonsHtml = '';
            if (b.addons && b.addons.length > 0) {
                b.addons.forEach(a => {
                    const aPrice = parseFloat(a.price) || 0;
                    addonsTotal += aPrice;
                    addonsHtml += `<div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 4px;">
                        <span>${a.name}</span>
                        <span>Rp ${new Intl.NumberFormat('id-ID').format(aPrice)}</span>
                    </div>`;
                });
            } else {
                addonsHtml = '<div style="font-size: 13px; color: var(--text-muted);">-</div>';
            }
            
            const nilaiPaket = (pkgPrice * pkgQty) + addonsTotal - discount;
            const sisaTagihan = nilaiPaket - paidAmount;
            
            let totalHpp = 0;
            let totalBiayaAcara = 0;
            if (b.operational_costs && b.operational_costs.length > 0) {
                b.operational_costs.forEach(c => {
                    const costAmt = (parseFloat(c.price) || 0) * (parseFloat(c.qty) || 1);
                    if (c.type === 'HPP') totalHpp += costAmt;
                    totalBiayaAcara += costAmt;
                });
            }
            
            const recordedExp = parseFloat(b.recorded_expenses_total) || 0;
            const pkgHpp = parseFloat(b.package_hpp) || 0;
            const opsOnly = (b.ops_cost !== undefined && b.ops_cost !== null) ? parseFloat(b.ops_cost) : totalBiayaAcara;
            const totalCostDisplay = (b.total_cost !== undefined && b.total_cost !== null) ? parseFloat(b.total_cost) : (opsOnly + pkgHpp + recordedExp);
            const estimasiProfit = (b.net_profit !== undefined && b.net_profit !== null) ? parseFloat(b.net_profit) : (nilaiPaket - totalCostDisplay);
            const margin = (b.margin_pct !== undefined && b.margin_pct !== null) ? Number(b.margin_pct).toFixed(1) : (nilaiPaket > 0 ? ((estimasiProfit / nilaiPaket) * 100).toFixed(1) : 0);
            
            document.getElementById('ws_nilai_paket').innerText = `Rp ${new Intl.NumberFormat('id-ID').format(nilaiPaket)}`;
            document.getElementById('ws_sudah_dibayar').innerText = `Rp ${new Intl.NumberFormat('id-ID').format(paidAmount)}`;
            document.getElementById('ws_sisa_tagihan').innerText = `Rp ${new Intl.NumberFormat('id-ID').format(Math.max(0, sisaTagihan))}`;
            document.getElementById('ws_total_hpp').innerText = `Rp ${new Intl.NumberFormat('id-ID').format(totalHpp + pkgHpp)}`;
            document.getElementById('ws_total_biaya').innerText = `Rp ${new Intl.NumberFormat('id-ID').format(totalCostDisplay)}`;
            
            document.getElementById('ws_estimasi_profit').innerText = `Rp ${new Intl.NumberFormat('id-ID').format(estimasiProfit)}`;
            document.getElementById('ws_margin').innerText = `${margin}%`;
            document.getElementById('ws_breakdown_paket').innerText = `Rp ${new Intl.NumberFormat('id-ID').format(nilaiPaket)}`;
            document.getElementById('ws_breakdown_operasional').innerText = `- Rp ${new Intl.NumberFormat('id-ID').format(Math.max(0, opsOnly - totalHpp))}`;
            document.getElementById('ws_breakdown_hpp').innerText = `- Rp ${new Intl.NumberFormat('id-ID').format(totalHpp + pkgHpp)}`;
            document.getElementById('ws_breakdown_pengeluaran').innerText = `- Rp ${new Intl.NumberFormat('id-ID').format(recordedExp)}`;

            const wsDetailsEl = document.getElementById('ws_workspace_details');
            if (wsDetailsEl) {
                const crewList = Array.isArray(b.team_members) && b.team_members.length > 0
                    ? b.team_members.map(t => (t && typeof t === 'object') ? `${t.name || '-'}${t.role ? ' (' + t.role + ')' : ''}` : String(t)).join(', ')
                    : (typeof b.team_members === 'string' && b.team_members.trim() ? b.team_members : '-');
                wsDetailsEl.innerHTML = `
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                        <div><strong>Waktu Akad / Mulai:</strong> ${window.escapeHtml(b.akad_time || b.start_time || '-')}</div>
                        <div><strong>Waktu Resepsi:</strong> ${window.escapeHtml(b.reception_time || '-')}</div>
                        <div><strong>Lokasi Acara:</strong> ${window.escapeHtml(b.event_address || b.client_address || '-')}</div>
                        <div><strong>Tim / Crew Bertugas:</strong> ${window.escapeHtml(crewList)}</div>
                        <div><strong>Vendor MUA / Dekor / WO:</strong> ${window.escapeHtml([b.vendor_mua, b.vendor_dekorasi, b.vendor_wo, b.vendor_busana].filter(Boolean).join(', ') || '-')}</div>
                        <div><strong>Status Produksi:</strong> ${window.escapeHtml(b.production_status || 'Pre-Event')}</div>
                        <div><strong>Sortir Foto:</strong> ${window.escapeHtml(b.photo_sort_option || b.sort_foto || '-')}</div>
                        <div><strong>Catatan Khusus:</strong> ${window.escapeHtml(b.notes || b.special_request || '-')}</div>
                    </div>
                    <div style="margin-top: 16px; display: flex; justify-content: flex-end;">
                        <button type="button" class="btn btn-outline" onclick="openBookingModal('${b.id}')" style="font-size: 12px;"><i class="fa-solid fa-pen"></i> Edit Rundown, Vendor &amp; Crew</button>
                    </div>
                `;
            }
            window.switchWorkspaceTab(preserveTab || 'ringkasan');
            
            const badgeColorMap = {
                'DP 1': 'background: rgba(255, 199, 0, 0.1); color: #b38b00; border: 1px solid #ffc700;',
                'DP 2': 'background: rgba(80, 205, 137, 0.1); color: #2d8a57; border: 1px solid #50cd89;',
                'Lunas': 'background: var(--sidebar-active-bg); color: var(--primary); border: 1px solid var(--primary);'
            };
            const paymentStatusBadge = `<span class="handler-badge" style="${badgeColorMap[b.payment_status || 'DP 1']}">${b.payment_status || 'DP 1'}</span>`;
            const productionStatusBadge = `<span class="handler-badge" style="background: rgba(243, 244, 246, 1); color: #4b5563; border: 1px solid #d1d5db;">${b.production_status || 'Pre-Event'}</span>`;
            
            document.getElementById('ws_badges').innerHTML = paymentStatusBadge + productionStatusBadge;
            document.getElementById('ws_klien').innerText = `${b.client_name || '-'} · ${b.client_wa_number || '-'}`;
            document.getElementById('ws_alamat').innerText = b.client_address || '-';
            
            const timeStr = (b.start_time || b.end_time) ? `${b.start_time || '00:00'}-${b.end_time || '23:59'}` : '';
            document.getElementById('ws_tanggal').innerText = `${dateStr} ${timeStr ? '· '+timeStr : ''}`;
            document.getElementById('ws_paket').innerText = b.package_name || '-';
            
            const ownerName = @json(auth()->check() ? auth()->user()->name : ($sharedBusinessName ?? 'PENAPICT'));
            document.getElementById('ws_handler').innerText = ownerName;

            // Render Wedding & Vendor Details
            let penapictInfo = [];
            if (b.groom_name || b.bride_name) {
                penapictInfo.push(`<b>Mempelai:</b> ${b.groom_name || '-'} & ${b.bride_name || '-'}`);
            }
            if (b.parents_name) {
                penapictInfo.push(`<b>Orang Tua:</b> ${b.parents_name}`);
            }
            if (b.client_instagram) {
                penapictInfo.push(`<b>Instagram:</b> ${b.client_instagram}`);
            }
            if (b.akad_time || b.reception_time) {
                penapictInfo.push(`<b>Jadwal:</b> Akad: ${b.akad_time || '-'} · Resepsi: ${b.reception_time || '-'}`);
            }
            if (b.sort_foto) {
                penapictInfo.push(`<b>Sortir Foto:</b> ${b.sort_foto}`);
            }
            if (b.total_dp) {
                penapictInfo.push(`<b>Total DP Ditransfer:</b> Rp ${new Intl.NumberFormat('id-ID').format(b.total_dp)}`);
            }
            if (b.maps_link) {
                penapictInfo.push(`<b>Lokasi Maps:</b> <a href="${b.maps_link}" target="_blank" style="color: var(--primary); text-decoration: underline;">Buka Google Maps</a>`);
            }

            let vendors = [];
            if (b.vendor_mua) vendors.push(`MUA: ${b.vendor_mua}`);
            if (b.vendor_henna) vendors.push(`Henna: ${b.vendor_henna}`);
            if (b.vendor_busana) vendors.push(`Busana: ${b.vendor_busana}`);
            if (b.vendor_hiburan) vendors.push(`Hiburan: ${b.vendor_hiburan}`);
            if (b.vendor_mc) vendors.push(`MC: ${b.vendor_mc}`);
            if (b.vendor_dekorasi) vendors.push(`Dekorasi: ${b.vendor_dekorasi}`);
            if (b.vendor_wo) vendors.push(`WO: ${b.vendor_wo}`);

            if (vendors.length > 0) {
                penapictInfo.push(`<b>Vendor Partner:</b> ${vendors.join(' · ')}`);
            }

            document.getElementById('ws_penapict_details').innerHTML = penapictInfo.length > 0 ? penapictInfo.join('<br>') : '<span style="color: var(--text-muted);">-</span>';
            
            document.getElementById('ws_addons_list').innerHTML = addonsHtml;
            
            let teamHtml = '';
            if (b.team_members && b.team_members.length > 0) {
                teamHtml = b.team_members.map(t => `${t.name} (${t.role})`).join('<br>');
            } else {
                teamHtml = '-';
            }
            document.getElementById('ws_team_list').innerHTML = teamHtml;
            document.getElementById('ws_catatan').innerText = b.notes || '-';
            
            document.getElementById('workspace_panel').style.display = 'block';
        }

        function closeWorkspace() {
            window.currentWorkspaceBookingId = null;
            document.getElementById('workspace_panel').style.display = 'none';
            
            document.getElementById('main_title_h1').innerText = defaultTitleH1;
            document.getElementById('main_title_p').innerText = defaultTitleP;
            
            document.querySelector('.controls-row').style.display = 'flex';
            const isTable = document.getElementById('btn_table_view').classList.contains('active');
            switchView(isTable ? 'table' : 'calendar');
        }

        function addToGoogleCalendar(id) {
            const bookings = globalBookings;
            const b = bookings.find(x => x.id == id);
            if (!b) return;
            
            const title = encodeURIComponent(`${b.client_name || 'Klien'} - ${b.package_name || 'Event'}`);
            const details = encodeURIComponent(b.notes || '');
            const location = encodeURIComponent(b.client_address || '');
            
            let dates = '';
            if (b.event_date) {
                const d = new Date(String(b.event_date).substring(0, 10) + 'T00:00:00');
                const yyyy = d.getFullYear();
                const mm = String(d.getMonth() + 1).padStart(2, '0');
                const dd = String(d.getDate()).padStart(2, '0');
                const startDate = `${yyyy}${mm}${dd}`;

                const rawTime = String(b.akad_time || b.start_time || b.reception_time || '').trim();
                const allTimes = [...rawTime.matchAll(/(\d{1,2})[:.](\d{2})/g)];
                if (allTimes.length > 0) {
                    const shNum = Math.min(23, parseInt(allTimes[0][1], 10));
                    const sh = String(shNum).padStart(2, '0');
                    const sm = allTimes[0][2];
                    let ehNum = (shNum + 2) % 24;
                    let em = sm;
                    const rawEnd = String(b.end_time || '').trim();
                    const endMatch = rawEnd.match(/(\d{1,2})[:.](\d{2})/);
                    if (endMatch) {
                        ehNum = Math.min(23, parseInt(endMatch[1], 10));
                        em = endMatch[2];
                    } else if (allTimes.length > 1) {
                        ehNum = Math.min(23, parseInt(allTimes[1][1], 10));
                        em = allTimes[1][2];
                    }
                    const eh = String(ehNum).padStart(2, '0');
                    dates = `&dates=${startDate}T${sh}${sm}00/${startDate}T${eh}${em}00&ctz=Asia/Jakarta`;
                } else {
                    const nextDay = new Date(d);
                    nextDay.setDate(nextDay.getDate() + 1);
                    const endYyyy = nextDay.getFullYear();
                    const endMm = String(nextDay.getMonth() + 1).padStart(2, '0');
                    const endDd = String(nextDay.getDate()).padStart(2, '0');
                    const endDate = `${endYyyy}${endMm}${endDd}`;
                    dates = `&dates=${startDate}/${endDate}`;
                }
            }
            
            const url = `https://calendar.google.com/calendar/render?action=TEMPLATE&text=${title}${dates}&details=${details}&location=${location}`;
            window.open(url, '_blank');
        }

        function openGoogleCalendarSync() {
            document.getElementById('googleCalendarSyncModal').style.display = 'flex';
        }

        function closeGoogleCalendarSync() {
            document.getElementById('googleCalendarSyncModal').style.display = 'none';
        }

        function copyGcalSyncLink() {
            const copyText = document.getElementById("gcal_sync_link");
            copyText.select();
            copyText.setSelectionRange(0, 99999); 
            navigator.clipboard.writeText(copyText.value);
            showToast('Link kalender disalin', 'success');
        }
    </script>
    <script nonce="{{ $cspNonce ?? '' }}" src="/js/activity-logger.js"></script>
    <script nonce="{{ $cspNonce ?? '' }}" src="/js/responsive.js"></script>
</body>
</html>
