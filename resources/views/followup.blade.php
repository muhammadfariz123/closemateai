<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Follow-Up Otomatis - {{ $sharedAppTitle ?? config('app.name', 'PENAPICT App') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    @include('components.theme-styles')
    <style>
        .toast-container { position: fixed; bottom: 20px; right: 20px; z-index: 9999; display: flex; flex-direction: column; gap: 10px; }
        .toast { background: white; color: var(--text-dark); padding: 16px 24px; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); display: flex; align-items: center; gap: 12px; transform: translateY(100px); opacity: 0; transition: all 0.3s cubic-bezier(0.68, -0.55, 0.265, 1.55); border-left: 4px solid var(--success); }
        .toast.show { transform: translateY(0); opacity: 1; }
        .toast i { color: var(--success); font-size: 20px; }
        .toast-content { display: flex; flex-direction: column; }
        .toast-content span { font-size: 14px; font-weight: 600; }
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

        /* Follow-Up Cards */
        .fu-card { background: white; border-radius: 12px; border: 1px solid var(--border-color); padding: 24px; margin-bottom: 24px; box-shadow: 0 2px 10px rgba(0,0,0,0.02); }
        
        .fu-header { display: flex; gap: 16px; margin-bottom: 24px; align-items: flex-start; }
        .fu-icon { width: 44px; height: 44px; background: rgba(107, 92, 216, 0.1); color: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; font-weight: 600; flex-shrink: 0; }
        .fu-title h3 { font-size: 16px; font-weight: 600; margin-bottom: 4px; color: var(--text-dark); }
        .fu-title p { font-size: 12px; color: var(--text-muted); }
        
        .form-label { font-size: 13px; font-weight: 600; margin-bottom: 8px; display: block; color: var(--text-dark); }
        
        .days-selector { display: flex; gap: 8px; align-items: center; margin-bottom: 20px; flex-wrap: wrap; }
        .day-pill { width: 36px; height: 36px; border-radius: 8px; border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 500; cursor: pointer; transition: 0.2s; background: white; }
        .day-pill:hover { border-color: var(--primary); }
        .day-pill.active { background: var(--primary); color: white; border-color: var(--primary); }
        .day-input { width: 60px; height: 36px; border: 1px solid var(--border-color); border-radius: 8px; text-align: center; font-size: 14px; outline: none; }
        .day-input:focus { border-color: var(--primary); }
        .day-text { font-size: 13px; color: var(--text-muted); }

        .empty-box { border: 1px solid var(--border-color); border-radius: 8px; padding: 16px; text-align: center; color: var(--text-muted); font-size: 13px; background: var(--bg-light); margin-bottom: 20px; }
        
        .form-control { width: 100%; padding: 12px 16px; border: 1px solid var(--border-color); border-radius: 8px; font-size: 14px; outline: none; font-family: inherit; resize: vertical; min-height: 80px; }
        .form-control:focus { border-color: var(--primary); }
        
        .tag-pill {
            display: inline-flex;
            align-items: center;
            font-size: 11px;
            background: #f1f1f4;
            color: var(--text-dark);
            padding: 3px 8px;
            border-radius: 6px;
            cursor: pointer;
            font-family: monospace;
            font-weight: 600;
            transition: all 0.2s ease;
            border: 1px solid #e4e6ef;
            user-select: none;
        }
        .tag-pill:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
            transform: translateY(-1px);
        }
        .save-status-badge {
            font-size: 12px;
            font-weight: 500;
            transition: opacity 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .save-hint-badge {
            font-size: 11px;
            color: var(--text-muted);
            background: var(--bg-light);
            padding: 3px 8px;
            border-radius: 6px;
            border: 1px solid var(--border-color);
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .btn { padding: 10px 24px; border-radius: 8px; font-size: 14px; font-weight: 500; cursor: pointer; border: 1px solid transparent; display: inline-flex; align-items: center; gap: 8px; transition: 0.2s; }
        .btn-primary { background: var(--primary); color: white; }
        .btn-primary:hover { opacity: 0.9; }
        .btn-secondary { background: white; border-color: var(--border-color); color: var(--text-dark); }
        .btn-secondary:hover { background: var(--bg-light); }
        
        .action-row { display: flex; align-items: center; gap: 16px; margin-top: 16px; }
        .action-text { font-size: 13px; color: var(--text-muted); }
        
        /* Switch */
        .switch-row { display: flex; justify-content: space-between; align-items: center; }
        .switch { position: relative; display: inline-block; width: 44px; height: 24px; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: .4s; border-radius: 24px; }
        .slider:before { position: absolute; content: ""; height: 18px; width: 18px; left: 3px; bottom: 3px; background-color: white; transition: .4s; border-radius: 50%; }
        input:checked + .slider { background-color: var(--primary); }
        input:checked + .slider:before { transform: translateX(20px); }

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
                <h1>Follow-Up Otomatis</h1>
                <p>Pesan berjenjang otomatis untuk lead yang belum closing</p>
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
                        <div class="avatar">{{ auth()->check() ? substr(auth()->user()->name, 0, 1) : 'P' }}</div>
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

        <div style="max-width: 800px; margin: 0 auto; width: 100%;">
            
            <!-- Card 1: Toggle -->
            <div class="fu-card">
                <div class="switch-row">
                    <div class="fu-header" style="margin-bottom: 0;">
                        <div class="fu-icon"><i class="fa-solid fa-stopwatch"></i></div>
                        <div class="fu-title">
                            <h3>Pengaturan Pesan Berjenjang</h3>
                            <p>Follow-up berhenti otomatis begitu calon klien membalas chat.</p>
                        </div>
                    </div>
                </div>
                <div class="switch-row" style="margin-top: 16px; border-top: 1px solid var(--border-color); padding-top: 16px;">
                    <div>
                        <div style="font-weight: 600; font-size: 14px; margin-bottom: 4px;">Aktifkan Follow-Up Otomatis</div>
                        <div style="font-size: 12px; color: var(--text-muted);">Lead berstatus "Follow-up" akan dihubungi sesuai jadwal di bawah</div>
                    </div>
                    <label class="switch">
                        <input type="checkbox" id="fu_is_active" {{ $settings['fu_is_active'] ? 'checked' : '' }} onchange="toggleFollowUpActive(this.checked)">
                        <span class="slider"></span>
                    </label>
                </div>
            </div>
            
            <!-- Card 2: Follow Up 1 -->
            <div class="fu-card">
                <div class="fu-header">
                    <div class="fu-icon">1</div>
                    <div class="fu-title">
                        <h3>Follow Up (Pesan Follow-Up)</h3>
                        <p>Kontak berlabel "Follow Up" &bull; Pesan follow up awal</p>
                    </div>
                </div>
                
                <label class="form-label">Jadwal kirim (hari setelah lead masuk)</label>
                <div class="days-selector" id="days_1_selector">
                    @foreach([1, 2, 3, 5, 7, 14, 30] as $day)
                        <div class="day-pill {{ $settings['fu_1_days'] == $day ? 'active' : '' }}" onclick="selectDay(1, {{ $day }})">{{ $day }}</div>
                    @endforeach
                    <input type="text" class="day-input" id="fu_1_days" value="{{ $settings['fu_1_days'] }}" onchange="updateDayCustom(1, this.value)">
                    <span class="day-text">hari</span>
                </div>
                
                <label class="form-label">Kontak ({{ $fu1_contacts->count() }})</label>
                @if($fu1_contacts->count() > 0)
                    <div style="border: 1px solid var(--border-color); border-radius: 8px; padding: 16px; margin-bottom: 20px; max-height: 150px; overflow-y: auto;">
                        @foreach($fu1_contacts as $c)
                            <div style="display: flex; justify-content: space-between; align-items: center; padding-bottom: 8px; margin-bottom: 8px; border-bottom: 1px solid var(--bg-light);">
                                <div>
                                    <div style="font-size: 13px; font-weight: 600;">{{ $c->client_name ?: $c->client_wa_number }}</div>
                                    <div style="font-size: 11px; color: var(--text-muted);">{{ $c->client_wa_number }}</div>
                                </div>
                                <div style="font-size: 11px; background: rgba(255,199,0,0.1); color: var(--warning); padding: 2px 8px; border-radius: 12px; font-weight: 600;">On Going</div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="empty-box">Belum ada kontak</div>
                @endif
                
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 8px;">
                    <label class="form-label" style="margin-bottom: 0;">Template Pesan</label>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span id="fu_1_save_status" class="save-status-badge" style="color: var(--success); opacity: 0;">
                            <i class="fa-solid fa-check-circle"></i> Tersimpan otomatis
                        </span>
                        <span class="save-hint-badge">
                            <i class="fa-regular fa-floppy-disk"></i> Klik di luar kotak untuk simpan otomatis
                        </span>
                    </div>
                </div>
                <textarea class="form-control" id="fu_1_template" rows="3" placeholder="Tulis template pesan follow-up di sini...">{{ $settings['fu_1_template'] }}</textarea>
                <div style="margin-top: 6px; margin-bottom: 16px; display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                    <span style="font-size: 11px; color: var(--text-muted);">Sisipkan variabel:</span>
                    <span class="tag-pill" onclick="insertVariable(1, '{nama}')" title="Klik untuk menyisipkan ke pesan">{nama}</span>
                    <span class="tag-pill" onclick="insertVariable(1, '{paket}')" title="Klik untuk menyisipkan ke pesan">{paket}</span>
                    <span class="tag-pill" onclick="insertVariable(1, '{tanggal}')" title="Klik untuk menyisipkan ke pesan">{tanggal}</span>
                    <span class="tag-pill" onclick="insertVariable(1, '{link}')" title="Klik untuk menyisipkan ke pesan">{link}</span>
                </div>
                
                <div class="action-row">
                    <button class="btn btn-secondary" onclick="processManual(1, this)"><i class="fa-regular fa-paper-plane"></i> Proses</button>
                    <span class="action-text">{{ $fu1_contacts->count() }} siap dikirimi</span>
                </div>
            </div>

            <!-- Card 3: Follow Up 2 -->
            <div class="fu-card">
                <div class="fu-header">
                    <div class="fu-icon">2</div>
                    <div class="fu-title">
                        <h3>Done Follow-up 1 (Share Link)</h3>
                        <p>Kontak berlabel "Done Follow-up 1" &bull; Pesan share link katalog / portofolio</p>
                    </div>
                </div>
                
                <label class="form-label">Jadwal kirim (hari setelah lead masuk)</label>
                <div class="days-selector" id="days_2_selector">
                    @foreach([1, 2, 3, 5, 7, 14, 30] as $day)
                        <div class="day-pill {{ $settings['fu_2_days'] == $day ? 'active' : '' }}" onclick="selectDay(2, {{ $day }})">{{ $day }}</div>
                    @endforeach
                    <input type="text" class="day-input" id="fu_2_days" value="{{ $settings['fu_2_days'] }}" onchange="updateDayCustom(2, this.value)">
                    <span class="day-text">hari</span>
                </div>
                
                <label class="form-label">Kontak ({{ $fu2_contacts->count() }})</label>
                @if($fu2_contacts->count() > 0)
                    <div style="border: 1px solid var(--border-color); border-radius: 8px; padding: 16px; margin-bottom: 20px; max-height: 150px; overflow-y: auto;">
                        @foreach($fu2_contacts as $c)
                            <div style="display: flex; justify-content: space-between; align-items: center; padding-bottom: 8px; margin-bottom: 8px; border-bottom: 1px solid var(--bg-light);">
                                <div>
                                    <div style="font-size: 13px; font-weight: 600;">{{ $c->client_name ?: $c->client_wa_number }}</div>
                                    <div style="font-size: 11px; color: var(--text-muted);">{{ $c->client_wa_number }}</div>
                                </div>
                                <div style="font-size: 11px; background: rgba(255,199,0,0.1); color: var(--warning); padding: 2px 8px; border-radius: 12px; font-weight: 600;">On Going</div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="empty-box">Belum ada kontak</div>
                @endif
                
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 8px;">
                    <label class="form-label" style="margin-bottom: 0;">Template Pesan</label>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span id="fu_2_save_status" class="save-status-badge" style="color: var(--success); opacity: 0;">
                            <i class="fa-solid fa-check-circle"></i> Tersimpan otomatis
                        </span>
                        <span class="save-hint-badge">
                            <i class="fa-regular fa-floppy-disk"></i> Klik di luar kotak untuk simpan otomatis
                        </span>
                    </div>
                </div>
                <textarea class="form-control" id="fu_2_template" rows="3" placeholder="Tulis template pesan share link di sini...">{{ $settings['fu_2_template'] }}</textarea>
                <div style="margin-top: 6px; margin-bottom: 16px; display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                    <span style="font-size: 11px; color: var(--text-muted);">Sisipkan variabel:</span>
                    <span class="tag-pill" onclick="insertVariable(2, '{nama}')" title="Klik untuk menyisipkan ke pesan">{nama}</span>
                    <span class="tag-pill" onclick="insertVariable(2, '{paket}')" title="Klik untuk menyisipkan ke pesan">{paket}</span>
                    <span class="tag-pill" onclick="insertVariable(2, '{tanggal}')" title="Klik untuk menyisipkan ke pesan">{tanggal}</span>
                    <span class="tag-pill" onclick="insertVariable(2, '{link}')" title="Klik untuk menyisipkan ke pesan">{link}</span>
                </div>
                
                <div class="action-row">
                    <button class="btn btn-secondary" onclick="processManual(2, this)"><i class="fa-regular fa-paper-plane"></i> Proses</button>
                    <span class="action-text">{{ $fu2_contacts->count() }} siap dikirimi</span>
                </div>
            </div>

            <!-- Card 4: Follow Up 3 -->
            <div class="fu-card">
                <div class="fu-header">
                    <div class="fu-icon">3</div>
                    <div class="fu-title">
                        <h3>Done Follow-up 2 (Penawaran Kerjasama)</h3>
                        <p>Kontak berlabel "Done Follow-up 2" &bull; Penawaran kerjasama vendor (MUA, Dekorasi, WO, Entertain)</p>
                    </div>
                </div>
                
                <label class="form-label">Jadwal kirim (hari setelah lead masuk)</label>
                <div class="days-selector" id="days_3_selector">
                    @foreach([1, 2, 3, 5, 7, 14, 30] as $day)
                        <div class="day-pill {{ $settings['fu_3_days'] == $day ? 'active' : '' }}" onclick="selectDay(3, {{ $day }})">{{ $day }}</div>
                    @endforeach
                    <input type="text" class="day-input" id="fu_3_days" value="{{ $settings['fu_3_days'] }}" onchange="updateDayCustom(3, this.value)">
                    <span class="day-text">hari</span>
                </div>
                
                <label class="form-label">Kontak ({{ $fu3_contacts->count() }})</label>
                @if($fu3_contacts->count() > 0)
                    <div style="border: 1px solid var(--border-color); border-radius: 8px; padding: 16px; margin-bottom: 20px; max-height: 150px; overflow-y: auto;">
                        @foreach($fu3_contacts as $c)
                            <div style="display: flex; justify-content: space-between; align-items: center; padding-bottom: 8px; margin-bottom: 8px; border-bottom: 1px solid var(--bg-light);">
                                <div>
                                    <div style="font-size: 13px; font-weight: 600;">{{ $c->client_name ?: $c->client_wa_number }}</div>
                                    <div style="font-size: 11px; color: var(--text-muted);">{{ $c->client_wa_number }}</div>
                                </div>
                                <div style="font-size: 11px; background: rgba(255,199,0,0.1); color: var(--warning); padding: 2px 8px; border-radius: 12px; font-weight: 600;">On Going</div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="empty-box">Belum ada kontak</div>
                @endif
                
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 8px;">
                    <label class="form-label" style="margin-bottom: 0;">Template Pesan</label>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span id="fu_3_save_status" class="save-status-badge" style="color: var(--success); opacity: 0;">
                            <i class="fa-solid fa-check-circle"></i> Tersimpan otomatis
                        </span>
                        <span class="save-hint-badge">
                            <i class="fa-regular fa-floppy-disk"></i> Klik di luar kotak untuk simpan otomatis
                        </span>
                    </div>
                </div>
                <textarea class="form-control" id="fu_3_template" rows="3" placeholder="Tulis template pesan penawaran kerjasama di sini...">{{ $settings['fu_3_template'] }}</textarea>
                <div style="margin-top: 6px; margin-bottom: 16px; display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                    <span style="font-size: 11px; color: var(--text-muted);">Sisipkan variabel:</span>
                    <span class="tag-pill" onclick="insertVariable(3, '{nama}')" title="Klik untuk menyisipkan ke pesan">{nama}</span>
                    <span class="tag-pill" onclick="insertVariable(3, '{paket}')" title="Klik untuk menyisipkan ke pesan">{paket}</span>
                    <span class="tag-pill" onclick="insertVariable(3, '{tanggal}')" title="Klik untuk menyisipkan ke pesan">{tanggal}</span>
                    <span class="tag-pill" onclick="insertVariable(3, '{link}')" title="Klik untuk menyisipkan ke pesan">{link}</span>
                </div>
                
                <div class="action-row">
                    <button class="btn btn-secondary" onclick="processManual(3, this)"><i class="fa-regular fa-paper-plane"></i> Proses</button>
                    <span class="action-text">{{ $fu3_contacts->count() }} siap dikirimi</span>
                </div>
            </div>
            
            <button class="btn btn-primary" style="margin-bottom: 24px;" onclick="saveSettings()"><i class="fa-regular fa-floppy-disk"></i> Simpan Pengaturan</button>
            
            <!-- History -->
            <div class="fu-card" style="background: rgba(255,255,255,0.5);">
                <div class="fu-header" style="margin-bottom: 16px;">
                    <div class="fu-icon" style="background: transparent; color: var(--text-muted); border: 1px solid var(--border-color);"><i class="fa-solid fa-clock-rotate-left"></i></div>
                    <div class="fu-title">
                        <h3>Riwayat Aktivitas Follow-Up</h3>
                        <p>Catatan pengiriman follow-up dan perubahan label (termasuk Warm Lead)</p>
                    </div>
                </div>
                
                @if($activities->count() > 0)
                    <div style="max-height: 300px; overflow-y: auto; border: 1px solid var(--border-color); border-radius: 8px; padding: 0;">
                        @foreach($activities as $act)
                            <div style="padding: 16px; border-bottom: 1px solid var(--border-color); display: flex; gap: 12px; align-items: flex-start;">
                                <div style="color: var(--{{ $act->color ?? 'primary' }}); background: rgba(0,0,0,0.05); padding: 8px; border-radius: 8px; font-size: 14px; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center;">
                                    <i class="fa-solid {{ $act->icon ?? 'fa-clock-rotate-left' }}"></i>
                                </div>
                                <div>
                                    <div style="font-size: 14px; font-weight: 600; margin-bottom: 4px;">{{ $act->title }}</div>
                                    <div style="font-size: 13px; color: var(--text-muted); margin-bottom: 4px;">{{ $act->desc }}</div>
                                    <div style="font-size: 11px; color: var(--text-muted);">{{ \Carbon\Carbon::parse($act->created_at)->format('d/m/Y, H.i.s') }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="empty-box" style="margin-bottom: 0;">Belum ada aktivitas follow-up</div>
                @endif
            </div>

        </div>
    </div>
    
    <div class="toast-container" id="toast-container"></div>

    <script nonce="{{ $cspNonce ?? '' }}">
        // Fitur Sidebar Collapse
        const btnCollapse = document.getElementById('btn-collapse');
        if (btnCollapse) {
            btnCollapse.addEventListener('click', () => {
                document.body.classList.toggle('sidebar-collapsed');
            });
        }

        function showToast(message, isError = false) {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = 'toast show';
            if (isError) {
                toast.style.borderLeftColor = 'var(--text-dark)';
                toast.innerHTML = `
                    <i class="fa-solid fa-circle-exclamation" style="color: var(--text-dark);"></i>
                    <div class="toast-content">
                        <span>${message}</span>
                    </div>
                `;
            } else {
                toast.innerHTML = `
                    <i class="fa-solid fa-circle-check"></i>
                    <div class="toast-content">
                        <span>${message}</span>
                    </div>
                `;
            }
            container.appendChild(toast);
            
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => {
                    toast.remove();
                }, 300);
            }, 3000);
        }

        function autoSaveDays(level) {
            const daysVal = document.getElementById(`fu_${level}_days`)?.value;
            if (daysVal === undefined || daysVal === '') return;
            const payload = {};
            payload[`fu_${level}_days`] = parseInt(daysVal, 10) || 1;
            fetch('/api/followup/settings', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify(payload)
            }).then(r => r.json()).then(d => {
                if (d.success) showToast(`Jadwal Follow Up ${level} disimpan ke database`);
            }).catch(() => {});
        }

        function selectDay(level, day) {
            document.getElementById(`fu_${level}_days`).value = day;
            const pills = document.querySelectorAll(`#days_${level}_selector .day-pill`);
            pills.forEach(p => p.classList.remove('active'));
            if (typeof event !== 'undefined' && event?.target) event.target.classList.add('active');
            autoSaveDays(level);
        }

        function updateDayCustom(level, value) {
            const pills = document.querySelectorAll(`#days_${level}_selector .day-pill`);
            pills.forEach(p => p.classList.remove('active'));
            autoSaveDays(level);
        }
        
        function toggleFollowUpActive(isActive) {
            fetch('/api/followup/toggle', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ fu_is_active: isActive })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message);
                } else {
                    showToast("Gagal mengubah status", true);
                }
            })
            .catch(err => {
                console.error(err);
                showToast("Terjadi kesalahan jaringan", true);
            });
        }

        // Tracking template values to avoid redundant saves
        const templateState = {
            1: (document.getElementById('fu_1_template')?.value || ''),
            2: (document.getElementById('fu_2_template')?.value || ''),
            3: (document.getElementById('fu_3_template')?.value || '')
        };

        function insertVariable(level, variable) {
            const textarea = document.getElementById(`fu_${level}_template`);
            if (!textarea) return;
            
            const start = textarea.selectionStart;
            const end = textarea.selectionEnd;
            const text = textarea.value;
            
            if (start !== undefined && end !== undefined) {
                textarea.value = text.substring(0, start) + variable + text.substring(end);
                textarea.selectionStart = textarea.selectionEnd = start + variable.length;
            } else {
                textarea.value += variable;
            }
            textarea.focus();
            autoSaveTemplate(level);
        }

        function autoSaveTemplate(level, silent = false) {
            const textarea = document.getElementById(`fu_${level}_template`);
            if (!textarea) return Promise.resolve();
            const currentVal = textarea.value;
            
            // Only save if the value has actually changed
            if (templateState[level] === currentVal) {
                return Promise.resolve();
            }

            const statusBadge = document.getElementById(`fu_${level}_save_status`);
            if (statusBadge) {
                statusBadge.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...`;
                statusBadge.style.color = 'var(--text-muted)';
                statusBadge.style.opacity = '1';
            }

            const payload = {};
            payload[`fu_${level}_template`] = currentVal;

            return fetch('/api/followup/settings', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    templateState[level] = currentVal;
                    if (statusBadge) {
                        statusBadge.innerHTML = `<i class="fa-solid fa-check-circle"></i> Tersimpan otomatis`;
                        statusBadge.style.color = 'var(--success)';
                        statusBadge.style.opacity = '1';
                        setTimeout(() => {
                            statusBadge.style.opacity = '0';
                        }, 3000);
                    }
                    if (!silent) showToast(`Template Follow Up ${level} berhasil disimpan otomatis!`);
                } else {
                    if (statusBadge) {
                        statusBadge.innerHTML = `<i class="fa-solid fa-circle-exclamation"></i> Gagal menyimpan`;
                        statusBadge.style.color = 'var(--danger)';
                    }
                    showToast("Gagal menyimpan template pesan", true);
                }
            })
            .catch(err => {
                console.error(err);
                if (statusBadge) {
                    statusBadge.innerHTML = `<i class="fa-solid fa-circle-exclamation"></i> Gagal menyimpan`;
                    statusBadge.style.color = 'var(--danger)';
                }
                showToast("Terjadi kesalahan jaringan saat menyimpan template", true);
            });
        }

        // Attach auto-save when user leaves textarea (click outside / blur)
        document.addEventListener('DOMContentLoaded', () => {
            [1, 2, 3].forEach(level => {
                const el = document.getElementById(`fu_${level}_template`);
                if (el) {
                    el.addEventListener('blur', () => autoSaveTemplate(level));
                    el.addEventListener('change', () => autoSaveTemplate(level));
                }
            });
        });

        function saveSettings() {
            const data = {
                fu_is_active: document.getElementById('fu_is_active').checked,
                fu_1_days: document.getElementById('fu_1_days').value,
                fu_1_template: document.getElementById('fu_1_template').value,
                fu_2_days: document.getElementById('fu_2_days').value,
                fu_2_template: document.getElementById('fu_2_template').value,
                fu_3_days: document.getElementById('fu_3_days').value,
                fu_3_template: document.getElementById('fu_3_template').value,
            };

            fetch('/api/followup/settings', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify(data)
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    templateState[1] = data.fu_1_template || document.getElementById('fu_1_template').value;
                    templateState[2] = data.fu_2_template || document.getElementById('fu_2_template').value;
                    templateState[3] = data.fu_3_template || document.getElementById('fu_3_template').value;
                    showToast(data.message);
                }
            })
            .catch(err => {
                console.error(err);
                showToast("Gagal menyimpan pengaturan.", true);
            });
        }

        async function processManual(level, btnEl) {
            const templateInput = document.getElementById(`fu_${level}_template`);
            const currentTemplate = templateInput ? templateInput.value : '';
            templateState[level] = currentTemplate;

            const targetBtn = btnEl || (typeof event !== 'undefined' ? (event?.currentTarget || event?.target) : null);
            let originalHtml = '';
            if (targetBtn) {
                originalHtml = targetBtn.innerHTML;
                targetBtn.disabled = true;
                targetBtn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Memuat pratinjau...`;
            }

            const restoreBtn = () => {
                if (targetBtn) {
                    targetBtn.disabled = false;
                    targetBtn.innerHTML = originalHtml;
                }
            };

            try {
                await autoSaveTemplate(level, true);
                const prevRes = await fetch(`/api/followup/preview/${level}?template=${encodeURIComponent(currentTemplate)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const prevData = await prevRes.json().catch(() => ({}));
                restoreBtn();

                if (!prevRes.ok || !prevData.success) {
                    showToast(prevData.message || 'Gagal memuat daftar target follow-up.', true);
                    return;
                }

                const count = Number(prevData.count || 0);
                if (count === 0) {
                    showToast('Tidak ada kontak target yang memenuhi syarat pada tahap ini (lead yang sudah Booked otomatis dilewati).', true);
                    return;
                }

                const esc = window.escapeHtml || (s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])));
                const samples = Array.isArray(prevData.recipients) ? prevData.recipients.slice(0, 5) : [];
                const sampleNames = samples.map(r => `${esc(r.name)} (${esc(r.phone || r.wa_number || '-')})`).join(', ');
                const extraNote = count > samples.length ? ` dan ${count - samples.length} lainnya` : '';
                const firstMsg = prevData.sample_message || currentTemplate;

                const confirmed = await window.confirmModal({
                    title: `Kirim ke ${count} Kontak? (Follow-Up Tahap ${level})`,
                    message: `Penerima (${count} kontak): ${sampleNames}${extraNote}.\n\nContoh pesan yang akan dikirim:\n"${firstMsg.substring(0, 260)}${firstMsg.length > 260 ? '...' : ''}"`,
                    confirmText: `Ya, Kirim ke ${count} Kontak`,
                    cancelText: 'Batal'
                });

                if (!confirmed) return;

                if (targetBtn) {
                    targetBtn.disabled = true;
                    targetBtn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Mengirim...`;
                }

                const res = await fetch(`/api/followup/process/${level}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify({ template: currentTemplate })
                });
                const data = await res.json().catch(() => ({}));
                restoreBtn();

                if (data.success) {
                    showToast(data.message);
                    setTimeout(() => { window.location.reload(); }, 1000);
                } else {
                    if (data.wa_connected === false) {
                        showToast(data.message, true);
                        const pill = document.querySelector('.status-pill');
                        if (pill) {
                            pill.style.backgroundColor = '#f1f1f4';
                            pill.style.color = 'var(--text-muted)';
                            pill.style.borderColor = '#e4e6ef';
                            pill.innerHTML = `<div class="status-dot" style="background-color: var(--text-muted);"></div>WhatsApp Disconnected`;
                        }
                    } else {
                        showToast(data.message || 'Gagal memproses follow-up.', true);
                    }
                }
            } catch (err) {
                console.error(err);
                restoreBtn();
                showToast("Gagal memproses follow-up.", true);
            }
        }
    </script>
    <script nonce="{{ $cspNonce ?? '' }}" src="/js/responsive.js"></script>
</body>
</html>
