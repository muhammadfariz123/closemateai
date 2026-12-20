<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Settings & Profile - {{ $sharedAppTitle ?? config('app.name', 'PENAPICT App') }}</title>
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
        body { background-color: var(--bg-light); display: flex; min-height: 100vh; color: var(--text-dark); }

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
        body.sidebar-collapsed .main-content { margin-left: 80px; }
        body.sidebar-collapsed .sidebar-title { display: none; }
        body.sidebar-collapsed .sidebar-header { justify-content: center; padding: 24px 0; }
        body.sidebar-collapsed .nav-item span { display: none; }
        body.sidebar-collapsed .nav-item { justify-content: center; padding-left: 0; padding-right: 0; }
        body.sidebar-collapsed #collapse-icon { transform: rotate(180deg); }

        /* Main Content */
        .main-content { margin-left: 260px; flex: 1; padding: 30px; display: flex; flex-direction: column; transition: margin-left 0.3s ease; position: relative; }
        .topbar { display: flex; justify-content: space-between; align-items: center; margin: -30px -30px 30px -30px; padding: 16px 30px; background-color: white; border-bottom: 1px solid var(--border-color); }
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

        /* Settings Grid Layout */
        .settings-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 24px; align-items: start; }

        /* Card Styles */
        .card { background: white; border: 1px solid var(--border-color); border-radius: 12px; padding: 24px; box-shadow: 0 2px 10px rgba(0,0,0,0.02); margin-bottom: 24px; }
        
        .card-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px; }
        .card-header-left { display: flex; gap: 16px; }
        .header-icon { width: 40px; height: 40px; border-radius: 10px; background: rgba(107, 92, 216, 0.1); color: var(--primary); display: flex; justify-content: center; align-items: center; font-size: 18px; }
        .header-title h3 { font-size: 16px; font-weight: 600; color: var(--text-dark); margin-bottom: 4px; }
        .header-title p { font-size: 13px; color: var(--text-muted); }

        /* Badges */
        .badge { padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; }
        .badge-warning { background: #fff8dd; color: #d97706; border: 1px solid #fde68a; }
        
        /* Progress Steps */
        .progress-steps { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; position: relative; }
        .progress-line { position: absolute; top: 14px; left: 0; right: 0; height: 4px; background: #e4e6ef; border-radius: 2px; z-index: 1; }
        .progress-line-active { position: absolute; top: 14px; left: 0; width: 33%; height: 4px; background: var(--primary); border-radius: 2px; z-index: 2; transition: 0.3s; }
        
        .step { display: flex; flex-direction: column; align-items: center; gap: 8px; z-index: 3; position: relative; background: white; padding: 0 10px; }
        .step-icon { width: 32px; height: 32px; border-radius: 50%; display: flex; justify-content: center; align-items: center; font-size: 14px; border: 2px solid #e4e6ef; color: var(--text-muted); background: white; transition: 0.3s; }
        .step.active .step-icon { border-color: var(--primary); color: var(--primary); }
        .step.completed .step-icon { border-color: var(--success); color: var(--success); }
        .step-text { font-size: 12px; font-weight: 500; color: var(--text-muted); text-align: center; }
        .step.active .step-text { color: var(--text-dark); font-weight: 600; }

        /* Alerts */
        .alert-warning { background: #fff8dd; border: 1px solid #fde68a; color: #b45309; padding: 16px; border-radius: 8px; display: flex; align-items: center; gap: 12px; font-size: 14px; margin-bottom: 20px; transition: 0.3s; }
        
        /* Banner Box */
        .banner-box { background: #fafafa; border: 1px solid var(--border-color); border-radius: 8px; padding: 16px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; }
        .banner-text h4 { font-size: 14px; font-weight: 600; color: var(--text-dark); margin-bottom: 4px; }
        .banner-text p { font-size: 13px; color: var(--text-muted); }

        /* Forms */
        .form-group { margin-bottom: 16px; }
        .form-label { display: block; font-size: 13px; font-weight: 500; color: var(--text-dark); margin-bottom: 8px; }
        .form-control { width: 100%; padding: 10px 14px; border: 1px solid var(--border-color); border-radius: 8px; font-size: 13px; color: var(--text-dark); outline: none; transition: 0.2s; background: white; }
        .form-control:focus { border-color: var(--primary); }
        .form-text { font-size: 12px; color: var(--text-muted); margin-top: 6px; }

        .input-group { display: flex; gap: 12px; }
        .input-group .form-control { flex: 1; }

        /* Buttons */
        .btn { padding: 10px 20px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: 0.2s; border: none; display: inline-flex; align-items: center; gap: 8px; justify-content: center; }
        .btn-primary { background-color: var(--primary); color: white; }
        .btn-primary:hover { background-color: var(--primary-hover); }
        .btn-outline { background-color: white; border: 1px solid var(--border-color); color: var(--text-dark); }
        .btn-outline:hover { background-color: var(--bg-light); }
        .btn-light { background-color: #f1f1f4; color: var(--text-muted); }
        .btn-light:hover { background-color: #e4e6ef; color: var(--text-dark); }

        /* QR Section */
        .qr-section { margin-top: 16px; display: flex; flex-direction: column; align-items: center; gap: 16px; }
        .qr-placeholder { width: 240px; height: 240px; background: #fafafa; border: 1px dashed #d1d5db; border-radius: 12px; display: flex; justify-content: center; align-items: center; flex-direction: column; gap: 12px; color: var(--text-muted); font-size: 13px; }
        .spinner { width: 24px; height: 24px; border: 3px solid #e4e6ef; border-top: 3px solid var(--primary); border-radius: 50%; animation: spin 1s linear infinite; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }

        .instruction-list { font-size: 13px; color: var(--text-muted); line-height: 1.6; text-align: left; max-width: 400px; margin: 0 auto; }
        .loading-text { display: flex; align-items: center; gap: 8px; font-size: 12px; color: var(--text-muted); margin-top: 8px; }

        /* Accordion */
        .accordion { border: 1px solid var(--border-color); border-radius: 8px; overflow: hidden; margin-top: 24px; }
        .accordion-header { padding: 16px; background: #fafafa; display: flex; justify-content: space-between; align-items: center; font-size: 14px; font-weight: 600; cursor: pointer; color: var(--text-dark); }
        .accordion-item { border-top: 1px solid var(--border-color); }
        .accordion-item-header { padding: 16px; display: flex; justify-content: space-between; align-items: center; font-size: 13px; font-weight: 500; cursor: pointer; color: var(--text-dark); background: white; transition: 0.2s; }
        .accordion-item-header:hover { background: #fafafa; }
        .accordion-item-header i { color: var(--text-muted); transition: 0.3s; }

        /* Form Grid */
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px; }

        /* Toggle Switch */
        .toggle-row { display: flex; justify-content: space-between; align-items: center; padding: 16px 0; border-bottom: 1px solid var(--border-color); }
        .toggle-row:last-of-type { border-bottom: none; margin-bottom: 16px; }
        .toggle-info h4 { font-size: 14px; font-weight: 600; color: var(--text-dark); margin-bottom: 4px; }
        .toggle-info p { font-size: 12px; color: var(--text-muted); }
        
        .switch { position: relative; display: inline-block; width: 44px; height: 24px; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: .4s; border-radius: 24px; }
        .slider:before { position: absolute; content: ""; height: 18px; width: 18px; left: 3px; bottom: 3px; background-color: white; transition: .4s; border-radius: 50%; box-shadow: 0 2px 4px rgba(0,0,0,0.2); }
        input:checked + .slider { background-color: var(--primary); }
        input:checked + .slider:before { transform: translateX(20px); }

        /* Toast Alert */
        .toast { position: fixed; top: 80px; right: 24px; background: white; border: 1px solid var(--border-color); border-radius: 8px; padding: 16px 20px; display: flex; align-items: center; gap: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.1); z-index: 1000; font-size: 14px; font-weight: 500; color: var(--text-dark); transition: 0.3s; }
        .toast i { font-size: 16px; }

        /* Responsive Mobile Layout */
        @media (max-width: 768px) {
            .toast { top: 76px; right: 16px; left: 16px; justify-content: center; }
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
                <h1>Settings & Profile</h1>
                <p>Kelola akun dan preferensi vendor kamu</p>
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
                            {{ auth()->check() ? substr(auth()->user()->name, 0, 1) : 'V' }}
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

        @php
            $hasToken = isset($user) && $user->fonnte_token ? true : false;
            $isConnected = isset($user) && $user->wa_status == 'connected' ? true : false;
        @endphp

        <div class="settings-grid">
            
            <!-- Left Column -->
            <div class="col-left">
                
                <!-- Business Profile Card -->
                <div class="card">
                    <div class="card-header" style="margin-bottom: 24px;">
                        <div class="card-header-left">
                            <div class="header-icon" style="background: rgba(107, 92, 216, 0.1);"><i class="fa-solid fa-building"></i></div>
                            <div class="header-title">
                                <h3>Business Profile</h3>
                                <p>Tampil pada balasan AI dan proposal</p>
                            </div>
                        </div>
                    </div>

                    <!-- Upload Logo Studio & Slogan / Tagline -->
                    <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: 14px; padding: 18px 20px; margin-bottom: 22px;">
                        <div style="font-weight: 700; font-size: 14px; color: #0f172a; margin-bottom: 4px; display: flex; align-items: center; gap: 8px;">
                            <i class="fa-solid fa-image" style="color: var(--primary);"></i>
                            Logo &amp; Slogan Studio (Branding Sidebar)
                        </div>
                        <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 16px; line-height: 1.5;">
                            Kustomisasi logo dan slogan studio yang ditampilkan pada pojok kiri atas bilah menu (sidebar) di seluruh sistem.
                        </p>

                        <div style="display: flex; gap: 20px; align-items: center; flex-wrap: wrap; margin-bottom: 16px;">
                            <div style="position: relative; width: 68px; height: 68px; border-radius: 14px; border: 2px dashed var(--border-color); background: #ffffff; display: flex; align-items: center; justify-content: center; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.04);" id="logo_preview_container">
                                @if(isset($user) && $user->getEffectiveLogoUrl())
                                    <img id="logo_preview_img" src="{{ $user->getEffectiveLogoUrl() }}" alt="Logo Studio" style="width: 100%; height: 100%; object-fit: contain;">
                                    <div id="logo_preview_placeholder" style="display: none; font-size: 24px; color: var(--primary);"><i class="fa-solid fa-heart"></i></div>
                                @else
                                    <img id="logo_preview_img" src="" alt="Logo Studio" style="width: 100%; height: 100%; object-fit: contain; display: none;">
                                    <div id="logo_preview_placeholder" style="font-size: 24px; color: var(--primary);"><i class="fa-solid fa-heart"></i></div>
                                @endif
                            </div>
                            <div style="flex: 1; min-width: 220px;">
                                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                    <input type="file" id="business_logo_input" accept="image/png, image/jpeg, image/jpg, image/webp, image/svg+xml" style="display: none;">
                                    <button type="button" class="btn btn-outline" style="border: 1px solid var(--border-color); font-size: 13px; padding: 7px 14px; background: #fff;" onclick="$('#business_logo_input').click();">
                                        <i class="fa-solid fa-cloud-arrow-up" style="margin-right: 6px; color: var(--primary);"></i> Upload Logo Studio
                                    </button>
                                    <button type="button" class="btn btn-outline" id="btn_remove_logo" style="border: 1px solid #fee2e2; color: #dc2626; font-size: 13px; padding: 7px 14px; background: #fff; {{ (isset($user) && $user->getEffectiveLogoUrl()) ? '' : 'display: none;' }}">
                                        <i class="fa-solid fa-trash-can" style="margin-right: 6px;"></i> Hapus Logo
                                    </button>
                                </div>
                                <div style="font-size: 11px; color: var(--text-muted); margin-top: 6px;">
                                    Disarankan rasio 1:1 (persegi/lingkaran) format PNG, JPG, atau WebP (Maks. 5MB).
                                </div>
                            </div>
                        </div>

                        <div class="form-group" style="margin-bottom: 0;">
                            <label class="form-label" style="font-size: 13px;">Slogan / Subtitle Studio</label>
                            <input type="text" id="business_tagline" class="form-control" placeholder="Elevate Your Moment Beyond Special" value="{{ (isset($user) && $user->tagline) ? $user->tagline : 'Elevate Your Moment Beyond Special' }}">
                            <div class="form-text" style="font-size: 11px;">Menggantikan teks subtitle <em>"AI Bot Console"</em> di bawah nama studio pada sidebar. Default: <strong>Elevate Your Moment Beyond Special</strong>.</div>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Business Name</label>
                            <input type="text" id="business_name" class="form-control" value="{{ $user->business_name ?? '' }}">
                        </div>
                        <div class="form-group">
                            <label class="form-label">WhatsApp Number</label>
                            <input type="text" id="business_wa_number" class="form-control" value="{{ $user->business_wa_number ?? '' }}">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Owner Name</label>
                            <input type="text" id="owner_name" class="form-control" value="{{ $user->name ?? '' }}">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email</label>
                            <input type="email" id="business_email" class="form-control" value="{{ $user->email ?? '' }}">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Kategori Bisnis</label>
                        <select id="business_category" class="form-control">
                            <option>Pilih kategori bisnis</option>
                            <option {{ ($user && $user->category == "Fotografi / Videografi") ? "selected" : "" }}>Fotografi / Videografi</option>
                            <option {{ ($user && $user->category == "Makeup Artist") ? "selected" : "" }}>Makeup Artist</option>
                            <option {{ ($user && $user->category == "Dekorasi") ? "selected" : "" }}>Dekorasi</option>
                        </select>
                        <div class="form-text">Pilih "Dekorasi" untuk mengaktifkan Katalog Prop & Gudang, penawaran berfoto, dan tab Operasional Dekor.</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Alamat Studio (Tampil di Invoice &amp; Profil Bisnis)</label>
                        <input type="text" id="vendor_address" class="form-control" placeholder="Contoh: Jl. Studio Fotografi No. 10, Purwokerto" value="{{ $user->vendor_address ?? '' }}">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Business Description</label>
                        <textarea id="business_description" class="form-control" rows="4" placeholder="Ceritakan singkat tentang bisnis kamu...">{{ $user->business_description ?? '' }}</textarea>
                    </div>

                    <!-- Rekening Resmi Transfer (DP Booking & Invoice) -->
                    <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: 14px; padding: 18px 20px; margin: 20px 0 24px;">
                        <div style="font-weight: 700; font-size: 14px; color: #0f172a; margin-bottom: 6px; display: flex; align-items: center; gap: 8px;">
                            <i class="fa-solid fa-building-columns" style="color: var(--primary);"></i>
                            Rekening Resmi Transfer Studio (DP Form Booking &amp; Invoice)
                        </div>
                        <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 16px; line-height: 1.5;">
                            Rekening ini otomatis tampil pada formulir booking publik klien (PENAPICT) dan invoice resmi saat klien melakukan pembayaran DP atau pelunasan.
                        </p>

                        <!-- Rekening Utama (Bank 1) -->
                        <div style="font-size: 12px; font-weight: 800; color: var(--primary); text-transform: uppercase; margin-bottom: 10px; display: flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-credit-card"></i> Rekening Utama 1
                        </div>
                        <div class="form-grid" style="margin-bottom: 16px;">
                            <div class="form-group">
                                <label class="form-label">Nama Bank 1</label>
                                <input type="text" id="bank_name" class="form-control" placeholder="Contoh: BNI" value="{{ $user->bank_name ?? 'BNI' }}">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Nomor Rekening 1</label>
                                <input type="text" id="bank_account_number" class="form-control" placeholder="Contoh: 0431063867" value="{{ $user->bank_account_number ?? '0431063867' }}">
                            </div>
                            <div class="form-group" style="grid-column: 1 / -1;">
                                <label class="form-label">Atas Nama (a.n.) 1</label>
                                <input type="text" id="bank_account_name" class="form-control" placeholder="Contoh: Umi Salamah" value="{{ $user->bank_account_name ?? 'Umi Salamah' }}">
                            </div>
                        </div>

                        <!-- Rekening Tambahan (Bank 2) -->
                        <div style="font-size: 12px; font-weight: 800; color: #64748b; text-transform: uppercase; margin-bottom: 10px; display: flex; align-items: center; gap: 6px;">
                            <i class="fa-solid fa-credit-card"></i> Rekening Alternatif 2 (Opsional)
                        </div>
                        <div class="form-grid" style="margin-bottom: 16px;">
                            <div class="form-group">
                                <label class="form-label">Nama Bank 2</label>
                                <input type="text" id="bank_name_2" class="form-control" placeholder="Contoh: BRI / BCA / Mandiri" value="{{ $user->bank_name_2 ?? 'BRI' }}">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Nomor Rekening 2</label>
                                <input type="text" id="bank_account_number_2" class="form-control" placeholder="Contoh: 003201028500532" value="{{ $user->bank_account_number_2 ?? '003201028500532' }}">
                            </div>
                            <div class="form-group" style="grid-column: 1 / -1;">
                                <label class="form-label">Atas Nama (a.n.) 2</label>
                                <input type="text" id="bank_account_name_2" class="form-control" placeholder="Contoh: Umi Salamah" value="{{ $user->bank_account_name_2 ?? 'Umi Salamah' }}">
                            </div>
                        </div>

                        <!-- Pengaturan Aturan Bisnis Terpadu (DP, Pelunasan, Reschedule, Transport & AI Persona) -->
                        <div id="aturan-bisnis" style="border-top: 1px dashed var(--border-color); padding-top: 18px; margin-top: 16px;">
                            <div style="font-size: 13px; font-weight: 800; color: var(--primary); text-transform: uppercase; margin-bottom: 6px; display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-sliders"></i> Aturan Bisnis Terpusat (Form Publik, Invoice, Quotation, Knowledge Base &amp; AI)
                            </div>
                            <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 14px; line-height: 1.5;">
                                Satu sumber kebenaran resmi: perubahan di sini otomatis disinkronkan ke Form Booking Publik, S&amp;K Invoice, Quotation Generator, Knowledge Base (T&amp;C &amp; FAQ), dan prompt AI.
                            </p>
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">Persentase DP Minimal (%)</label>
                                    <div style="position: relative; width: 150px;">
                                        <input type="number" id="dp_percentage" class="form-control" value="{{ $user->dp_percentage ?? 20 }}" min="1" max="100" step="1" required style="padding-right: 38px; font-weight: 700; font-size: 15px; height: 42px;">
                                        <span style="position: absolute; right: 14px; top: 50%; transform: translateY(-50%); font-weight: 800; color: var(--text-muted); font-size: 14px;">%</span>
                                    </div>
                                    <div class="form-text">Rentang wajib: 1% – 100%.</div>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Batas Pelunasan Sebelum Acara (Hari)</label>
                                    <input type="number" id="pelunasan_days" class="form-control" value="{{ $user->pelunasan_days ?? 7 }}" min="0" max="365" step="1">
                                    <div class="form-text">H-{{ $user->pelunasan_days ?? 7 }} sebelum tanggal acara.</div>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Maksimal Reschedule (Kali)</label>
                                    <input type="number" id="reschedule_max" class="form-control" value="{{ $user->reschedule_max ?? 1 }}" min="0" max="10" step="1">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Pemberitahuan Reschedule Minimal (Hari)</label>
                                    <input type="number" id="reschedule_days" class="form-control" value="{{ $user->reschedule_days ?? 60 }}" min="0" max="365" step="1">
                                    <div class="form-text">Konfirmasi paling lambat H-{{ $user->reschedule_days ?? 60 }} sebelum acara.</div>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Nama Persona Asisten Virtual (AI)</label>
                                    <input type="text" id="ai_persona_name" class="form-control" value="{{ $user->ai_persona_name ?? 'Asisten PENAPICT' }}" placeholder="Contoh: Asisten PENAPICT">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Aturan Biaya Transportasi</label>
                                    <input type="text" id="transport_rule" class="form-control" value="{{ $user->transport_rule ?? 'Gratis untuk area Kebumen & Purwokerto; luar kota menyesuaikan jarak' }}" placeholder="Contoh: Gratis untuk area Kebumen & Purwokerto; kota lain menyesuaikan jarak">
                                    <div class="form-text">Sebutkan nama kota yang gratis transport agar AI menjawab konsisten (RT-08).</div>
                                </div>
                            </div>
                        </div>

                        <!-- Konfirmasi Password saat ubah nomor rekening -->
                        <div id="bank_password_confirm_box" style="display: none; margin-top: 12px; padding: 14px; background: #fff8dd; border: 1px solid #fde68a; border-radius: 10px;">
                            <label class="form-label" style="color: #92400e;"><i class="fa-solid fa-lock"></i> Konfirmasi Password Login (Wajib karena data rekening diubah)</label>
                            <input type="password" id="profile_confirm_password" class="form-control" placeholder="Masukkan password akun Anda">
                        </div>
                    </div>

                    <button id="btn-save-profile" class="btn btn-primary"><i class="fa-regular fa-floppy-disk"></i> Save Profile</button>
                </div>

                <!-- Keamanan Akun & Ubah Password -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-left">
                            <div class="header-icon"><i class="fa-solid fa-key"></i></div>
                            <div class="header-title">
                                <h3>Keamanan Akun &amp; Ubah Password</h3>
                                <p>Atur password login Owner (berlaku untuk Web &amp; Aplikasi Absensi HRIS)</p>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Password Saat Ini</label>
                        <input type="password" id="sec_current_password" class="form-control" placeholder="Masukkan password lama Anda">
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Password Baru</label>
                            <input type="password" id="sec_new_password" class="form-control" placeholder="Minimal 6 karakter">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Ulangi Password Baru</label>
                            <input type="password" id="sec_confirm_password" class="form-control" placeholder="Ketik ulang password baru">
                        </div>
                    </div>

                    <button type="button" id="btn-save-password" class="btn btn-primary" onclick="saveAccountPassword()">
                        <i class="fa-solid fa-shield-halved"></i> Simpan Password Baru
                    </button>

                    <div style="border-top: 1px dashed var(--border-color); margin-top: 20px; padding-top: 16px;">
                        <div class="toggle-row" style="margin-bottom: 12px;">
                            <div class="toggle-info">
                                <h4>Verifikasi 2 Langkah (Email OTP)</h4>
                                <p>Wajibkan kode OTP 6 digit ke email untuk semua role (Web &amp; HRIS) setiap kali login</p>
                            </div>
                            <label class="switch">
                                <input type="checkbox" id="two_factor_enabled" {{ ($user && $user->two_factor_enabled) ? 'checked' : '' }} onchange="saveTwoFactorSetting(this.checked)">
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding-top: 10px; border-top: 1px solid var(--border-color);">
                            <div style="font-size: 12px; color: var(--text-muted); flex: 1;">
                                <strong>Rotasi Link Publik:</strong> Buat ulang token untuk link kalender (.ics), progress produksi, review, quotation, dan invoice publik.
                            </div>
                            <button type="button" id="btn-rotate-tokens" class="btn btn-outline" onclick="regeneratePublicTokens()" style="white-space: nowrap;">
                                <i class="fa-solid fa-rotate"></i> Buat Ulang Token Link Publik
                            </button>
                        </div>
                    </div>
                </div>

                @if(auth()->check() && auth()->user()->isOwner())
                <!-- RT-05: Backup Database Harian Otomatis & Unduh Snapshot -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-left">
                            <div class="header-icon"><i class="fa-solid fa-database"></i></div>
                            <div class="header-title">
                                <h3>Backup Database Otomatis &amp; Pemulihan</h3>
                                <p>Snapshot harian tersimpan otomatis ke database (retensi 14 hari) dan dapat diunduh sebagai salinan luar server</p>
                            </div>
                        </div>
                        <button type="button" id="btn-create-backup" class="btn btn-primary" onclick="createDatabaseBackup()" style="white-space: nowrap;">
                            <i class="fa-solid fa-cloud-arrow-up"></i> Buat Backup Sekarang
                        </button>
                    </div>

                    <div id="db-backup-list" style="display: flex; flex-direction: column; gap: 8px;">
                        <div style="font-size: 13px; color: var(--text-muted);">Memuat daftar backup database...</div>
                    </div>
                </div>

                <!-- Modal Konfirmasi Pemulihan Backup -->
                <div id="restoreBackupModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:2200; align-items:center; justify-content:center; padding:16px;">
                    <div style="background:#fff; border-radius:14px; max-width:440px; width:100%; padding:22px; box-shadow:0 20px 50px rgba(0,0,0,0.2);">
                        <h3 style="font-size:16px; font-weight:700; color:#181c32; margin-bottom:8px;"><i class="fa-solid fa-clock-rotate-left" style="color:#d97706;"></i> Pulihkan Database dari Backup</h3>
                        <p style="font-size:13px; color:#475569; line-height:1.5; margin-bottom:12px;">
                            Data yang ada di snapshot <strong id="restoreBackupFilename"></strong> akan dipulihkan kembali ke database. Snapshot cadangan kondisi saat ini akan dibuat otomatis sebelum pemulihan berjalan.
                        </p>
                        <label style="display:block; font-size:12px; font-weight:600; color:#334155; margin-bottom:6px;">Ketik <code>PULIHKAN BACKUP</code> untuk melanjutkan:</label>
                        <input type="text" id="restoreConfirmPhraseInput" class="form-control" placeholder="PULIHKAN BACKUP" style="margin-bottom:14px;">
                        <div style="display:flex; justify-content:flex-end; gap:8px;">
                            <button type="button" class="btn btn-outline" onclick="closeRestoreBackupModal()">Batal</button>
                            <button type="button" id="btnConfirmRestoreBackup" class="btn btn-primary" onclick="submitRestoreDatabaseBackup()" style="background:#d97706; border-color:#d97706;">Pulihkan Sekarang</button>
                        </div>
                    </div>
                </div>
                @endif

                <!-- Onboarding WhatsApp Card -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-left">
                            <div class="header-icon"><i class="fa-solid fa-qrcode"></i></div>
                            <div class="header-title">
                                <h3>Onboarding WhatsApp</h3>
                                <p>Tiga langkah singkat lewat Fonnte. Setelah terhubung, pesan masuk otomatis dibalas AI.</p>
                            </div>
                        </div>
                        @if(!$hasToken)
                            <div class="badge badge-warning"><i class="fa-solid fa-circle" style="font-size: 8px;"></i> Belum diatur</div>
                        @elseif(!$isConnected)
                            <div class="badge badge-warning" style="background:#fff4de; color:#d97706; border-color:#fde68a;"><i class="fa-solid fa-circle" style="font-size: 8px;"></i> Menunggu scan</div>
                        @else
                            <div class="badge" style="background:rgba(80, 205, 137, 0.1); color:var(--success); border:1px solid rgba(80, 205, 137, 0.2);"><i class="fa-solid fa-circle" style="font-size: 8px;"></i> Connected</div>
                        @endif
                    </div>

                    <div class="progress-steps">
                        <div class="progress-line"></div>
                        <div class="progress-line-active" style="width: {{ $isConnected ? '100%' : ($hasToken ? '50%' : '33%') }}; {{ $isConnected ? 'background-color: var(--success);' : '' }}"></div>
                        
                        <div class="step {{ $hasToken ? 'completed' : 'active' }}">
                            <div class="step-icon"><i class="fa-solid fa-key"></i></div>
                            <div class="step-text">Langkah 1<br><span style="font-weight: 400; color: var(--text-muted);">Isi token Fonnte</span></div>
                        </div>
                        <div class="step {{ $isConnected ? 'completed' : ($hasToken ? 'active' : '') }}">
                            <div class="step-icon"><i class="fa-solid fa-mobile-screen"></i></div>
                            <div class="step-text">Langkah 2<br><span style="font-weight: 400; color: var(--text-muted);">Scan QR dari HP</span></div>
                        </div>
                        <div class="step {{ $isConnected ? 'completed' : '' }}">
                            <div class="step-icon"><i class="fa-regular fa-circle-check"></i></div>
                            <div class="step-text">Langkah 3<br><span style="font-weight: 400; color: var(--text-muted);">Status Connected</span></div>
                        </div>
                    </div>

                    @if(!$isConnected)
                        <div class="alert-warning" style="background: {{ $hasToken ? '#f1f1f4' : '#fff8dd' }}; color: {{ $hasToken ? 'var(--text-dark)' : '#b45309' }}; border-color: {{ $hasToken ? '#e4e6ef' : '#fde68a' }};">
                            @if(!$hasToken)
                                <i class="fa-solid fa-triangle-exclamation" style="font-size: 18px;"></i>
                                Belum terhubung — masukkan token perangkat Fonnte untuk menyiapkan sesi.
                            @else
                                <i class="fa-solid fa-triangle-exclamation" style="font-size: 18px;"></i>
                                Perangkat siap — klik "Tampilkan QR" lalu scan dari WhatsApp di HP.
                            @endif
                        </div>

                        <div class="banner-box">
                            <div class="banner-text">
                                <h4>Belum punya akun Fonnte?</h4>
                                <p>Daftar dulu secara gratis, tambahkan perangkat, lalu salin token-nya ke sini.</p>
                            </div>
                            <a href="https://md.fonnte.com/new/register.php" target="_blank" class="btn btn-primary" style="white-space: nowrap; text-decoration: none;"><i class="fa-solid fa-arrow-up-right-from-square"></i> Daftar di Fonnte</a>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Langkah 1 - Token Perangkat Fonnte</label>
                            <div class="input-group">
                                <input type="text" id="fonnte_token_input" class="form-control" value="{{ $user ? $user->fonnte_token : '' }}" placeholder="Tempel token perangkat dari dashboard Fonnte">
                                <button id="btn-save-token" class="btn btn-light" style="white-space: nowrap; background: #dcd9f6; color: var(--primary);">{{ $hasToken ? 'Perbarui Token' : 'Hubungkan WhatsApp' }}</button>
                            </div>
                            <div class="form-text">Ambil token di dashboard Fonnte -> Device -> Token. Token disimpan aman di server.</div>
                        </div>

                        @if($hasToken)
                            <div class="form-group" style="margin-top: 24px;">
                                <label class="form-label">Langkah 2 - Scan QR</label>
                                <div style="display: flex; gap: 12px;">
                                    <button id="btn-show-qr" class="btn btn-outline"><i class="fa-solid fa-qrcode"></i> Ambil QR Baru</button>
                                    <button id="btn-check-status" class="btn btn-outline"><i class="fa-solid fa-rotate-right"></i> Cek Status</button>
                                </div>
                                
                                <div class="qr-section" id="qr-section" style="display: none;">
                                    <div class="qr-placeholder" id="qr-placeholder">
                                        <div class="spinner"></div>
                                        <span>Menyiapkan QR...</span>
                                    </div>
                                    
                                    <div class="instruction-list">
                                        1. Buka WhatsApp di HP &rarr; Setelan &rarr; Perangkat Tertaut.<br>
                                        2. Pilih "Tautkan Perangkat" lalu arahkan kamera ke QR di atas.<br>
                                        3. Status dicek otomatis tiap 3 detik.
                                    </div>
                                    
                                    <div class="loading-text">
                                        <i class="fa-solid fa-rotate" style="animation: spin 2s linear infinite;"></i> Memantau status koneksi...
                                    </div>
                                </div>
                            </div>
                        @endif

                    @else
                        <!-- Connected State -->
                        <div class="alert-warning" style="background: rgba(80, 205, 137, 0.1); color: var(--success); border-color: rgba(80, 205, 137, 0.2); margin-bottom: 24px;">
                            <i class="fa-regular fa-circle-check" style="font-size: 18px;"></i>
                            Terhubung ke {{ $user->wa_number ?? 'WhatsApp' }}
                        </div>

                        <div class="form-group">
                            <label class="form-label">Webhook URL</label>
                            <div class="input-group">
                                <input type="text" class="form-control" readonly value="{{ secure_url('/api/public/wa/' . ($user->webhook_secret ?? '')) }}" style="background: #fafafa; color: var(--text-dark);">
                                <button class="btn btn-outline" onclick="navigator.clipboard.writeText('{{ secure_url('/api/public/wa/' . ($user->webhook_secret ?? '')) }}'); window.showSettingsToast('Webhook URL disalin!', false);" style="padding: 10px 14px;"><i class="fa-regular fa-copy"></i></button>
                            </div>
                            <div class="form-text">Tempel URL ini di dashboard Fonnte -> Device -> Webhook.</div>
                        </div>

                    @endif

                    <div class="accordion">
                        <div class="accordion-header">
                            <div><i class="fa-regular fa-life-ring"></i> Panduan & Troubleshooting <span style="color: var(--danger);">?</span></div>
                        </div>
                        <div class="accordion-item">
                            <div class="accordion-item-header">QR tidak muncul atau gagal dimuat <i class="fa-solid fa-chevron-down"></i></div>
                        </div>
                        <div class="accordion-item">
                            <div class="accordion-item-header">Sudah scan tapi status masih "Belum terhubung" <i class="fa-solid fa-chevron-down"></i></div>
                        </div>
                        <div class="accordion-item">
                            <div class="accordion-item-header">Pesan masuk tidak dibalas AI <i class="fa-solid fa-chevron-down"></i></div>
                        </div>
                        <div class="accordion-item">
                            <div class="accordion-item-header">Koneksi tiba-tiba terputus <i class="fa-solid fa-chevron-down"></i></div>
                        </div>
                        <div class="accordion-item">
                            <div class="accordion-item-header">Ingin ganti nomor WhatsApp <i class="fa-solid fa-chevron-down"></i></div>
                        </div>
                    </div>

                    @if($isConnected)
                        <div style="margin-top:24px; text-align:right;">
                            <button id="btn-disconnect" class="btn btn-outline" style="color: var(--danger); border-color: rgba(241, 65, 108, 0.2); background: rgba(241, 65, 108, 0.05);"><i class="fa-solid fa-link-slash"></i> Putuskan WhatsApp</button>
                        </div>
                    @endif
                </div>

            

            </div>
            
            <!-- Right Column -->
            <div class="col-right">
                
                <div class="toast" id="toast-box" style="display: {{ !$hasToken ? 'flex' : 'none' }};">
                    <span id="toast-message">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        Token Fonnte belum diatur
                    </span>
                </div>

                <!-- Notifications Card -->
                <div class="card">
                    <div class="card-header" style="margin-bottom: 24px;">
                        <div class="card-header-left">
                            <div class="header-icon" style="background: rgba(107, 92, 216, 0.1);"><i class="fa-regular fa-bell"></i></div>
                            <div class="header-title">
                                <h3>Notifications</h3>
                                <p>Dikirim ke WhatsApp lewat gateway yang terhubung.</p>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Nomor tujuan notifikasi</label>
                        <input type="text" id="notification_number" class="form-control" value="{{ $user->notification_number ?? '' }}" placeholder="628123456789">
                        <div class="form-text">Kosongkan untuk memakai nomor WhatsApp bisnis di atas.</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Nomor WhatsApp Owner</label>
                        <input type="text" id="owner_whatsapp" class="form-control" value="{{ $user->owner_whatsapp ?? '' }}" placeholder="628xxxxxxxxx">
                        <div class="form-text">Dipakai saat AI butuh bantuan owner (human takeover). Format 628xxx.</div>
                    </div>

                    <div class="toggle-row" style="margin-top: 24px;">
                        <div class="toggle-info">
                            <h4>Hot lead baru</h4>
                            <p>Notif saat ada lead panas masuk</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" id="notify_hot_lead" {{ ($user && isset($user->notify_hot_lead) && !$user->notify_hot_lead) ? '' : 'checked' }}>
                            <span class="slider"></span>
                        </label>
                    </div>
                    
                    <div class="toggle-row">
                        <div class="toggle-info">
                            <h4>Permintaan human takeover</h4>
                            <p>Notif saat AI butuh bantuan owner</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" id="notify_human_takeover" {{ ($user && isset($user->notify_human_takeover) && !$user->notify_human_takeover) ? '' : 'checked' }}>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <button id="btn-save-notifications" class="btn btn-primary" style="width: 100%;"><i class="fa-regular fa-floppy-disk"></i> Simpan Notifikasi</button>
                </div>

                <!-- Theme Color Card -->
                <div class="card">
                    <div class="card-header" style="margin-bottom: 20px;">
                        <div class="card-header-left">
                            <div class="header-icon" style="background: rgba(68, 114, 196, 0.15); color: var(--primary);"><i class="fa-solid fa-palette"></i></div>
                            <div class="header-title">
                                <h3>Warna Aplikasi & Branding</h3>
                                <p>Ubah warna tema website & aplikasi absensi PWA mobile</p>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Pilih Warna Utama (Default: #4472c4)</label>
                        <div style="display: flex; gap: 12px; align-items: center; margin-bottom: 14px;">
                            <input type="color" id="theme_color_picker" value="{{ auth()->check() ? auth()->user()->getThemeColor() : '#4472c4' }}" style="width: 48px; height: 42px; border: none; border-radius: 8px; cursor: pointer; padding: 0; background: none;">
                            <input type="text" id="theme_color_text" class="form-control" value="{{ auth()->check() ? auth()->user()->getThemeColor() : '#4472c4' }}" placeholder="#4472c4" style="font-family: monospace; font-weight: 600;">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" style="font-size: 12px; color: var(--text-muted);">Pilihan Cepat Warna:</label>
                        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                            <button type="button" onclick="setPresetColor('#4472c4')" style="background: #4472c4; width: 34px; height: 34px; border-radius: 8px; border: 2px solid #fff; box-shadow: 0 2px 6px rgba(0,0,0,0.15); cursor: pointer;" title="Default Studio Blue (#4472c4)"></button>
                            <button type="button" onclick="setPresetColor('#1d4ed8')" style="background: #1d4ed8; width: 34px; height: 34px; border-radius: 8px; border: 2px solid #fff; box-shadow: 0 2px 6px rgba(0,0,0,0.15); cursor: pointer;" title="Royal Blue (#1d4ed8)"></button>
                            <button type="button" onclick="setPresetColor('#059669')" style="background: #059669; width: 34px; height: 34px; border-radius: 8px; border: 2px solid #fff; box-shadow: 0 2px 6px rgba(0,0,0,0.15); cursor: pointer;" title="Emerald Green (#059669)"></button>
                            <button type="button" onclick="setPresetColor('#4f46e5')" style="background: #4f46e5; width: 34px; height: 34px; border-radius: 8px; border: 2px solid #fff; box-shadow: 0 2px 6px rgba(0,0,0,0.15); cursor: pointer;" title="Indigo (#4f46e5)"></button>
                            <button type="button" onclick="setPresetColor('#6b5cd8')" style="background: #6b5cd8; width: 34px; height: 34px; border-radius: 8px; border: 2px solid #fff; box-shadow: 0 2px 6px rgba(0,0,0,0.15); cursor: pointer;" title="Soft Violet (#6b5cd8)"></button>
                            <button type="button" onclick="setPresetColor('#0f172a')" style="background: #0f172a; width: 34px; height: 34px; border-radius: 8px; border: 2px solid #fff; box-shadow: 0 2px 6px rgba(0,0,0,0.15); cursor: pointer;" title="Dark Slate (#0f172a)"></button>
                        </div>
                    </div>

                    <button id="btn-save-theme-color" onclick="saveThemeColor()" class="btn btn-primary" style="width: 100%;"><i class="fa-solid fa-check"></i> Terapkan Warna Aplikasi</button>
                </div>

                <!-- Billing Card -->
                <div class="card">
                    <div class="card-header" style="margin-bottom: 24px;">
                        <div class="card-header-left">
                            <div class="header-icon" style="background: rgba(107, 92, 216, 0.1);"><i class="fa-solid fa-credit-card"></i></div>
                            <div class="header-title">
                                <h3>Billing</h3>
                            </div>
                        </div>
                    </div>

                    <h3 style="font-size: 18px; font-weight: 600; margin-bottom: 4px; color: var(--text-dark);">{{ $sharedPlanName ?? 'PENAPICT Pro' }}</h3>
                    <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 20px;">{{ $sharedPlanPrice ?? 'Rp125.000 / bulan atau Rp1.250.000 / tahun' }}</p>
                    
                    <button class="btn btn-outline" style="width: 100%; margin-bottom: 24px;" onclick="window.showSettingsToast('Paket aktif: {{ $sharedPlanName ?? 'PENAPICT Pro' }}', false)">Manage Subscription</button>
                    
                    <div style="display: flex; align-items: center; gap: 8px; font-size: 12px; color: var(--text-muted); justify-content: center;">
                        <i class="fa-solid fa-shield-halved"></i> Koneksi dilindungi HTTPS (TLS)
                    </div>
                </div>

            </div>

        </div>

    </div>

    <script nonce="{{ $cspNonce ?? '' }}" src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script nonce="{{ $cspNonce ?? '' }}">
        // Fonnte Logic
        $(document).ready(function() {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });

            if (localStorage.getItem('show_disconnect_toast') === 'true') {
                localStorage.removeItem('show_disconnect_toast');
                $('#toast-message').html('<i class="fa-solid fa-check-circle" style="color:var(--text-dark);"></i> WhatsApp diputuskan');
                $('#toast-box').css('display', 'flex').hide().fadeIn().delay(3000).fadeOut();
            }

            $('#btn-save-token').click(function() {
                let token = $('#fonnte_token_input').val();
                if (!token) return window.appAlert('Silakan masukkan token!', 'Perhatian');
                
                $(this).text('Menyimpan...').prop('disabled', true);
                
                $.post('/settings/token', { fonnte_token: token }, function(res) {
                    if (res.success) {
                        if (window.syncWaStatusHeader) window.syncWaStatusHeader(true);
                        $('#toast-message').html('<i class="fa-solid fa-check-circle" style="color:var(--success);"></i> Token tersimpan - silakan scan QR');
                        $('#toast-box').css('display', 'flex').hide().fadeIn();
                        setTimeout(() => location.reload(), 1500);
                    }
                }).fail(function(err) {
                    window.appAlert('Gagal menyimpan token: ' + err.statusText, 'Gagal');
                    $('#btn-save-token').text('Hubungkan WhatsApp').prop('disabled', false);
                });
            });

            let statusInterval = null;

            $('#btn-show-qr').click(function() {
                loadQR();
            });

            $('#btn-check-status').click(function() {
                let btn = $(this);
                let originalText = btn.html();
                btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Mengecek...');
                
                $.get('/settings/device', function(res) {
                    btn.html(originalText);
                    if (res.success && res.data && res.data.device_status === 'connect') {
                        clearInterval(statusInterval);
                        if (window.syncWaStatusHeader) window.syncWaStatusHeader(true);
                        location.reload();
                    } else {
                        $('#toast-message').html('<i class="fa-solid fa-circle-info" style="color:var(--text-dark);"></i> Belum terhubung — pastikan QR sudah discan di HP.');
                        $('#toast-box').css('display', 'flex').hide().fadeIn().delay(3000).fadeOut();
                    }
                }).fail(function() {
                    btn.html(originalText);
                });
            });

            $('#btn-disconnect').click(async function() {
                const ok = await window.confirmModal({
                    title: 'Putuskan WhatsApp',
                    message: 'Yakin ingin memutuskan koneksi WhatsApp?',
                    confirmText: 'Putuskan',
                    danger: true
                });
                if(!ok) return;
                $(this).text('Memutuskan...').prop('disabled', true);
                
                $.post('/settings/disconnect', function(res) {
                    if(res.success) {
                        if (window.syncWaStatusHeader) window.syncWaStatusHeader(true);
                        localStorage.setItem('show_disconnect_toast', 'true');
                        location.reload();
                    }
                });
            });

            function loadQR() {
                $('#qr-section').show();
                $('#qr-placeholder').html('<div class="spinner"></div><span>Menyiapkan QR...</span>');
                
                $.get('/settings/device?get_qr=1', function(res) {
                    if (res.success && res.data && res.data.device_status === 'disconnect' && res.data.url) {
                        $('#qr-placeholder').html('<img src="' + res.data.url + '" style="width:100%; height:100%; border-radius:12px;">');
                    } else if (res.success && res.data && res.data.device_status === 'disconnect' && res.data.qr) {
                        $('#qr-placeholder').html('<img src="data:image/png;base64,' + res.data.qr + '" style="width:100%; height:100%; border-radius:12px; object-fit:contain;">');
                    } else if (res.success && res.data && res.data.device_status === 'connect') {
                        location.reload();
                    } else {
                        let errMsg = res.message || 'Gagal memuat QR. Periksa token Anda.';
                        $('#qr-placeholder').html('<span style="color:var(--danger); text-align:center; padding:16px;">' + errMsg + '</span>');
                        if (errMsg.includes("Terlalu banyak")) {
                            clearInterval(statusInterval);
                            statusInterval = null;
                        }
                    }
                }).fail(function() {
                    $('#qr-placeholder').html('<span style="color:var(--danger); text-align:center; padding:16px;">Gagal terhubung ke server.</span>');
                    clearInterval(statusInterval);
                    statusInterval = null;
                });

                if(!statusInterval) {
                    statusInterval = setInterval(checkStatus, 10000); // Poll every 10 seconds to avoid rate limits
                }
            }

            function checkStatus() {
                $.get('/settings/device', function(res) {
                    if (res.success && res.data && res.data.device_status === 'connect') {
                        clearInterval(statusInterval);
                        location.reload();
                    } else if (res.success === false && res.message && res.message.includes("Terlalu banyak")) {
                        clearInterval(statusInterval);
                        statusInterval = null;
                        $('#qr-placeholder').html('<span style="color:var(--danger); text-align:center; padding:16px;">' + res.message + '</span>');
                    }
                });
            }

            $('#btn-save-notifications').click(function() {
                let btn = $(this);
                let originalText = btn.html();
                btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...').prop('disabled', true);

                let data = {
                    notification_number: $('#notification_number').val(),
                    owner_whatsapp: $('#owner_whatsapp').val(),
                    notify_hot_lead: $('#notify_hot_lead').is(':checked') ? 1 : 0,
                    notify_human_takeover: $('#notify_human_takeover').is(':checked') ? 1 : 0
                };

                $.post('/settings/notifications', data, function(res) {
                    btn.html(originalText).prop('disabled', false);
                    if (res.success) {
                        $('#toast-message').html('<i class="fa-solid fa-check-circle" style="color:var(--success);"></i> Notifikasi tersimpan');
                        $('#toast-box').css('display', 'flex').hide().fadeIn().delay(3000).fadeOut();
                    }
                }).fail(function() {
                    btn.html(originalText).prop('disabled', false);
                    window.appAlert('Gagal menyimpan pengaturan notifikasi.', 'Gagal');
                });
            });
        
            // Logo Upload & Preview Logic
            let removeLogoFlag = false;
            let currentLogoBase64 = null;

            $('#business_logo_input').on('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    if (file.size > 5 * 1024 * 1024) {
                        window.appAlert('Ukuran file logo terlalu besar. Maksimum 5MB.', 'Perhatian');
                        $(this).val('');
                        return;
                    }
                    const reader = new FileReader();
                    reader.onload = function(evt) {
                        currentLogoBase64 = evt.target.result;
                        $('#logo_preview_img').attr('src', currentLogoBase64).show();
                        $('#logo_preview_placeholder').hide();
                        $('#btn_remove_logo').show();
                        removeLogoFlag = false;
                    };
                    reader.readAsDataURL(file);
                }
            });

            $('#btn_remove_logo').on('click', function() {
                $('#business_logo_input').val('');
                currentLogoBase64 = null;
                $('#logo_preview_img').attr('src', '').hide();
                $('#logo_preview_placeholder').show();
                $(this).hide();
                removeLogoFlag = true;
            });
        
            window.showSettingsToast = function(msg, isError) {
                const icon = isError
                    ? '<i class="fa-solid fa-triangle-exclamation" style="color:var(--danger);"></i> '
                    : '<i class="fa-solid fa-check-circle" style="color:var(--success);"></i> ';
                const esc = window.escapeHtml || (s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])));
                $('#toast-message').html(icon + esc(msg));
                $('#toast-box').css('display', 'flex').hide().fadeIn().delay(3500).fadeOut();
            };

            const origBankSig = [
                $('#bank_name').val(),
                $('#bank_account_number').val(),
                $('#bank_account_name').val(),
                $('#bank_name_2').val(),
                $('#bank_account_number_2').val(),
                $('#bank_account_name_2').val()
            ].join('|');

            $('#bank_name, #bank_account_number, #bank_account_name, #bank_name_2, #bank_account_number_2, #bank_account_name_2').on('input', function() {
                const curSig = [
                    $('#bank_name').val(),
                    $('#bank_account_number').val(),
                    $('#bank_account_name').val(),
                    $('#bank_name_2').val(),
                    $('#bank_account_number_2').val(),
                    $('#bank_account_name_2').val()
                ].join('|');
                $('#bank_password_confirm_box').toggle(curSig !== origBankSig);
            });

            $('#btn-save-profile').click(function() {
                const dpEl = document.getElementById('dp_percentage');
                const dpRaw = $('#dp_percentage').val();
                const dpNum = Number(dpRaw);
                if (dpEl && !dpEl.checkValidity()) {
                    dpEl.reportValidity();
                    window.showSettingsToast('Persentase DP harus bilangan bulat antara 1 sampai 100.', true);
                    return;
                }
                if (dpRaw === '' || isNaN(dpNum) || !Number.isInteger(dpNum) || dpNum < 1 || dpNum > 100) {
                    window.showSettingsToast('Persentase DP harus bilangan bulat antara 1 sampai 100.', true);
                    $('#dp_percentage').focus();
                    return;
                }

                const curSig = [
                    $('#bank_name').val(),
                    $('#bank_account_number').val(),
                    $('#bank_account_name').val(),
                    $('#bank_name_2').val(),
                    $('#bank_account_number_2').val(),
                    $('#bank_account_name_2').val()
                ].join('|');
                const confirmPwd = $('#profile_confirm_password').val();
                if (curSig !== origBankSig && !confirmPwd) {
                    $('#bank_password_confirm_box').show();
                    $('#profile_confirm_password').focus();
                    window.showSettingsToast('Masukkan password login untuk mengonfirmasi perubahan rekening bank.', true);
                    return;
                }

                let btn = $(this);
                let originalText = btn.html();
                btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...').prop('disabled', true);

                let formData = new FormData();
                formData.append('business_name', $('#business_name').val());
                formData.append('business_wa_number', $('#business_wa_number').val());
                formData.append('name', $('#owner_name').val());
                formData.append('email', $('#business_email').val());
                formData.append('category', $('#business_category').val());
                formData.append('business_description', $('#business_description').val());
                formData.append('vendor_address', $('#vendor_address').val() || '');
                formData.append('tagline', $('#business_tagline').val());
                formData.append('bank_name', $('#bank_name').val());
                formData.append('bank_account_number', $('#bank_account_number').val());
                formData.append('bank_account_name', $('#bank_account_name').val());
                formData.append('bank_name_2', $('#bank_name_2').val());
                formData.append('bank_account_number_2', $('#bank_account_number_2').val());
                formData.append('bank_account_name_2', $('#bank_account_name_2').val());
                formData.append('dp_percentage', dpNum);
                const pelVal = $('#pelunasan_days').val();
                const resMaxVal = $('#reschedule_max').val();
                const resDaysVal = $('#reschedule_days').val();
                formData.append('pelunasan_days', pelVal === '' ? '7' : pelVal);
                formData.append('reschedule_max', resMaxVal === '' ? '1' : resMaxVal);
                formData.append('reschedule_days', resDaysVal === '' ? '60' : resDaysVal);
                formData.append('ai_persona_name', $('#ai_persona_name').val() || 'Asisten PENAPICT');
                formData.append('transport_rule', $('#transport_rule').val() || '');
                if (confirmPwd) {
                    formData.append('confirm_password', confirmPwd);
                }

                if (removeLogoFlag) {
                    formData.append('remove_logo', '1');
                } else {
                    const fileInput = document.getElementById('business_logo_input');
                    if (fileInput && fileInput.files && fileInput.files[0]) {
                        formData.append('logo', fileInput.files[0]);
                    }
                    if (currentLogoBase64) {
                        formData.append('logo_data', currentLogoBase64);
                    }
                }

                $.ajax({
                    url: '/settings/business-profile',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(res) {
                        btn.html(originalText).prop('disabled', false);
                        if (res.success) {
                            $('#profile_confirm_password').val('');
                            $('#bank_password_confirm_box').hide();
                            window.showSettingsToast('Profil Bisnis & Aturan tersimpan.', false);
                            
                            if (res.business_name) {
                                $('.sidebar-title h2').text(res.business_name);
                            }
                            if (res.tagline) {
                                $('.sidebar-title p').text(res.tagline);
                            }
                            if (res.logo_url) {
                                $('.sidebar-logo-icon').addClass('has-custom-logo');
                                if ($('.sidebar-logo-icon img').length) {
                                    $('.sidebar-logo-icon img').attr('src', res.logo_url);
                                } else {
                                    $('.sidebar-logo-icon').html('<img class="sidebar-logo-img" src="' + res.logo_url + '" alt="Logo">');
                                }
                                $('#btn_remove_logo').show();
                            } else if (removeLogoFlag) {
                                $('.sidebar-logo-icon').removeClass('has-custom-logo');
                                $('.sidebar-logo-icon').html('<i class="fa-solid fa-heart"></i>');
                                $('#btn_remove_logo').hide();
                            }
                            removeLogoFlag = false;
                        } else {
                            window.showSettingsToast(res.message || 'Gagal menyimpan profil bisnis.', true);
                        }
                    },
                    error: function(xhr) {
                        btn.html(originalText).prop('disabled', false);
                        let msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Gagal menyimpan profil bisnis dan logo.';
                        if (xhr.responseJSON && xhr.responseJSON.errors) {
                            const firstErr = Object.values(xhr.responseJSON.errors)[0];
                            if (Array.isArray(firstErr) && firstErr[0]) msg = firstErr[0];
                        }
                        window.showSettingsToast(msg, true);
                    }
                });
            });

            window.saveTwoFactorSetting = function(enabled) {
                $.ajax({
                    url: '/settings/business-profile',
                    type: 'POST',
                    data: { two_factor_enabled: enabled ? 1 : 0 },
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function(res) {
                        window.showSettingsToast(enabled ? 'Verifikasi 2 Langkah (2FA Email) diaktifkan.' : 'Verifikasi 2 Langkah dinonaktifkan.', false);
                    },
                    error: function() {
                        $('#two_factor_enabled').prop('checked', !enabled);
                        window.showSettingsToast('Gagal mengubah status 2FA.', true);
                    }
                });
            };

            window.regeneratePublicTokens = async function() {
                const ok = await window.confirmModal({
                    title: 'Buat Ulang Semua Token Link Publik?',
                    message: 'Semua link publik lama (.ics kalender, progress, review, quotation, dan invoice publik) tidak akan bisa diakses lagi setelah token diputar ulang.',
                    confirmText: 'Ya, Buat Ulang Token',
                    cancelText: 'Batal'
                });
                if (!ok) return;

                const btn = $('#btn-rotate-tokens');
                const orig = btn.html();
                btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Memutar Token...').prop('disabled', true);

                $.ajax({
                    url: '/settings/regenerate-tokens',
                    type: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function(res) {
                        btn.html(orig).prop('disabled', false);
                        window.showSettingsToast(res.message || 'Token publik berhasil diperbarui.', false);
                    },
                    error: function() {
                        btn.html(orig).prop('disabled', false);
                        window.showSettingsToast('Gagal memperbarui token publik.', true);
                    }
                });
            };

            function applyLiveTheme(hex) {
                if (!hex) return;
                if (window.applyGlobalTheme) {
                    window.applyGlobalTheme(hex);
                } else {
                    document.documentElement.style.setProperty('--primary', hex);
                    document.documentElement.style.setProperty('--primary-color', hex);
                    document.documentElement.style.setProperty('--primary-hover', hex);
                    document.documentElement.style.setProperty('--sidebar-active-bg', hex + '26');
                    document.documentElement.style.setProperty('--sidebar-active-text', hex);
                    document.documentElement.style.setProperty('--primary-15', hex + '26');
                    document.documentElement.style.setProperty('--primary-10', hex + '1a');
                    document.documentElement.style.setProperty('--primary-light', hex + '14');
                    document.documentElement.style.setProperty('--primary-focus-shadow', hex + '33');
                }
                localStorage.setItem('app_theme_color', hex);
            }

            window.setPresetColor = function(hex) {
                $('#theme_color_picker').val(hex);
                $('#theme_color_text').val(hex);
                applyLiveTheme(hex);
            };

            $('#theme_color_picker').on('input', function() {
                let hex = $(this).val();
                $('#theme_color_text').val(hex);
                applyLiveTheme(hex);
            });

            $('#theme_color_text').on('input', function() {
                let hex = $(this).val();
                if (hex.startsWith('#') && (hex.length === 4 || hex.length === 7)) {
                    $('#theme_color_picker').val(hex);
                    applyLiveTheme(hex);
                }
            });

            window.saveThemeColor = function() {
                let color = $('#theme_color_text').val();
                let btn = $('#btn-save-theme-color');
                let orig = btn.html();
                btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Menerapkan...').prop('disabled', true);
                
                $.post('/settings/theme-color', { theme_color: color }, function(res) {
                    btn.html(orig).prop('disabled', false);
                    if (res.success) {
                        applyLiveTheme(color);
                        localStorage.setItem('app_theme_color', color);
                        $('#toast-message').html('<i class="fa-solid fa-check-circle" style="color:var(--success);"></i> Warna tema berhasil disimpan!');
                        $('#toast-box').css('display', 'flex').hide().fadeIn().delay(3000).fadeOut();
                    }
                }).fail(function() {
                    btn.html(orig).prop('disabled', false);
                    window.showSettingsToast('Gagal menyimpan warna tema.', true);
                });
            };

            window.loadDatabaseBackups = function() {
                const container = document.getElementById('db-backup-list');
                if (!container) return;
                $.get('/settings/backups', function(res) {
                    const list = (res && Array.isArray(res.backups)) ? res.backups : [];
                    if (list.length === 0) {
                        container.innerHTML = '<div style="font-size:13px; color:var(--text-muted);">Belum ada snapshot backup. Klik "Buat Backup Sekarang" atau tunggu backup harian otomatis pukul 02.00 WIB.</div>';
                        return;
                    }
                    container.innerHTML = list.map(b => {
                        const s = b.summary || {};
                        const kb = Math.max(1, Math.round((Number(b.size_bytes) || 0) / 1024));
                        const dt = b.created_at ? new Date(b.created_at).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }) : '-';
                        const badge = b.is_automatic ? 'Otomatis' : 'Manual';
                        return `
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; padding:10px 12px; border:1px solid var(--border-color); border-radius:8px; background:#fafbfc;">
                                <div style="font-size:12.5px;">
                                    <div style="font-weight:600; color:var(--text-dark);">${window.escapeHtml(b.filename)} <span style="font-size:11px; font-weight:500; padding:2px 8px; border-radius:999px; background:#eef2ff; color:#3730a3; margin-left:6px;">${badge}</span></div>
                                    <div style="color:var(--text-muted); margin-top:2px;">${window.escapeHtml(dt)} · ${kb} KB · Booking: ${Number(s.bookings || 0)}, Invoice: ${Number(s.invoices || 0)}, Penawaran: ${Number(s.quotations || 0)}, Aktivitas: ${Number(s.system_activities || 0)}</div>
                                </div>
                                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                    <button type="button" class="btn btn-outline" onclick="openRestoreBackupModal(${Number(b.id)}, '${window.escapeHtml(b.filename)}')" style="font-size:12px; padding:6px 12px; color:#b45309; border-color:#fcd34d; background:#fffbeb;">
                                        <i class="fa-solid fa-clock-rotate-left"></i> Pulihkan
                                    </button>
                                    <a href="/settings/backups/${encodeURIComponent(b.id)}/download" class="btn btn-outline" style="font-size:12px; padding:6px 12px; text-decoration:none;">
                                        <i class="fa-solid fa-download"></i> Unduh (.json.gz)
                                    </a>
                                </div>
                            </div>
                        `;
                    }).join('');
                }).fail(function() {
                    container.innerHTML = '<div style="font-size:13px; color:var(--danger);">Gagal memuat daftar backup.</div>';
                });
            };

            window.createDatabaseBackup = function() {
                const btn = $('#btn-create-backup');
                const orig = btn.html();
                btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Membuat Backup...').prop('disabled', true);
                $.ajax({
                    url: '/settings/backups',
                    type: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function() {
                        btn.html(orig).prop('disabled', false);
                        window.showSettingsToast('Snapshot backup database berhasil dibuat & disimpan!', false);
                        let pendingRestoreBackupId = null;
            window.openRestoreBackupModal = function(id, filename) {
                pendingRestoreBackupId = id;
                const label = document.getElementById('restoreBackupFilename');
                if (label) label.textContent = filename || ('#' + id);
                const input = document.getElementById('restoreConfirmPhraseInput');
                if (input) input.value = '';
                const modal = document.getElementById('restoreBackupModal');
                if (modal) modal.style.display = 'flex';
            };
            window.closeRestoreBackupModal = function() {
                pendingRestoreBackupId = null;
                const modal = document.getElementById('restoreBackupModal');
                if (modal) modal.style.display = 'none';
            };
            window.submitRestoreDatabaseBackup = function() {
                if (!pendingRestoreBackupId) return;
                const phrase = (document.getElementById('restoreConfirmPhraseInput')?.value || '').trim();
                const btn = $('#btnConfirmRestoreBackup');
                const orig = btn.html();
                btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Memulihkan...').prop('disabled', true);
                $.ajax({
                    url: `/settings/backups/${encodeURIComponent(pendingRestoreBackupId)}/restore`,
                    type: 'POST',
                    data: { confirm_phrase: phrase },
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function(res) {
                        btn.html(orig).prop('disabled', false);
                        window.closeRestoreBackupModal();
                        window.showSettingsToast(res.message || 'Database berhasil dipulihkan dari backup!', false);
                        window.loadDatabaseBackups();
                    },
                    error: function(xhr) {
                        btn.html(orig).prop('disabled', false);
                        const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Gagal memulihkan backup database.';
                        window.showSettingsToast(msg, true);
                    }
                });
            };

            window.loadDatabaseBackups();
                    },
                    error: function(xhr) {
                        btn.html(orig).prop('disabled', false);
                        const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Gagal membuat backup database.';
                        window.showSettingsToast(msg, true);
                    }
                });
            };

            let pendingRestoreBackupId = null;
            window.openRestoreBackupModal = function(id, filename) {
                pendingRestoreBackupId = id;
                const label = document.getElementById('restoreBackupFilename');
                if (label) label.textContent = filename || ('#' + id);
                const input = document.getElementById('restoreConfirmPhraseInput');
                if (input) input.value = '';
                const modal = document.getElementById('restoreBackupModal');
                if (modal) modal.style.display = 'flex';
            };
            window.closeRestoreBackupModal = function() {
                pendingRestoreBackupId = null;
                const modal = document.getElementById('restoreBackupModal');
                if (modal) modal.style.display = 'none';
            };
            window.submitRestoreDatabaseBackup = function() {
                if (!pendingRestoreBackupId) return;
                const phrase = (document.getElementById('restoreConfirmPhraseInput')?.value || '').trim();
                const btn = $('#btnConfirmRestoreBackup');
                const orig = btn.html();
                btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Memulihkan...').prop('disabled', true);
                $.ajax({
                    url: `/settings/backups/${encodeURIComponent(pendingRestoreBackupId)}/restore`,
                    type: 'POST',
                    data: { confirm_phrase: phrase },
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function(res) {
                        btn.html(orig).prop('disabled', false);
                        window.closeRestoreBackupModal();
                        window.showSettingsToast(res.message || 'Database berhasil dipulihkan dari backup!', false);
                        window.loadDatabaseBackups();
                    },
                    error: function(xhr) {
                        btn.html(orig).prop('disabled', false);
                        const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Gagal memulihkan backup database.';
                        window.showSettingsToast(msg, true);
                    }
                });
            };

            window.loadDatabaseBackups();

            window.saveAccountPassword = function() {
                let current_password = $('#sec_current_password').val();
                let new_password = $('#sec_new_password').val();
                let new_password_confirmation = $('#sec_confirm_password').val();

                if (!current_password || !new_password || !new_password_confirmation) {
                    window.showSettingsToast('Lengkapi seluruh kolom password.', true);
                    return;
                }

                let btn = $('#btn-save-password');
                let orig = btn.html();
                btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...').prop('disabled', true);

                $.ajax({
                    url: '/settings/password',
                    type: 'POST',
                    data: { current_password, new_password, new_password_confirmation },
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function(res) {
                        btn.html(orig).prop('disabled', false);
                        if (res.success) {
                            $('#sec_current_password, #sec_new_password, #sec_confirm_password').val('');
                            window.showSettingsToast(res.message, false);
                        } else {
                            window.showSettingsToast(res.message || 'Gagal mengubah password.', true);
                        }
                    },
                    error: function(xhr) {
                        btn.html(orig).prop('disabled', false);
                        let msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Gagal mengubah password.';
                        window.showSettingsToast(msg, true);
                    }
                });
            };

        });
    </script>
    <script nonce="{{ $cspNonce ?? '' }}" src="/js/responsive.js"></script>
</body>
</html>
