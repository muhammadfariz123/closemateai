<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Knowledge Base - {{ config('app.name', 'PENAPICT App') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script nonce="{{ $cspNonce ?? '' }}" src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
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
            --danger-bg: #fff5f8;
            --warning: #ffc700;
            --warning-bg: #fff8dd;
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
        .dropdown-item i { width: 16px; text-align: center; color: var(--text-muted); font-size: 14px; }
        .dropdown-item.text-danger { color: var(--danger); }
        .dropdown-item.text-danger i { color: var(--danger); }

        /* Knowledge Base Styles */
        .kb-tabs { display: flex; background: white; padding: 6px; border-radius: 12px; margin-bottom: 24px; overflow-x: auto; border: 1px solid var(--border-color); }
        .kb-tab { padding: 10px 20px; font-size: 14px; font-weight: 500; color: var(--text-muted); cursor: pointer; border-radius: 8px; white-space: nowrap; transition: 0.2s; border: none; background: transparent; font-family: inherit; }
        .kb-tab:hover { color: var(--text-dark); }
        .kb-tab:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
        .kb-tab.active { background: var(--bg-light); color: var(--text-dark); }
        
        .kb-content { display: none; }
        .kb-content.active { display: block; }
        
        .kb-card { background: white; border-radius: 12px; padding: 24px; border: 1px solid var(--border-color); margin-bottom: 24px; }
        .kb-card-title { font-size: 16px; font-weight: 600; margin-bottom: 4px; color: var(--text-dark); }
        .kb-card-desc { font-size: 13px; color: var(--text-muted); margin-bottom: 16px; }
        
        .form-group { margin-bottom: 16px; }
        .form-control { width: 100%; padding: 10px 14px; border: 1px solid var(--border-color); border-radius: 8px; font-size: 14px; outline: none; transition: 0.2s; }
        .form-control:focus { border-color: var(--primary); }
        
        .d-flex { display: flex; }
        .gap-2 { gap: 8px; }
        .gap-3 { gap: 12px; }
        .align-items-center { align-items: center; }
        .justify-content-between { justify-content: space-between; }
        
        /* Grid System */
        .row { display: flex; flex-wrap: wrap; margin-left: -8px; margin-right: -8px; }
        .col-md-6 { width: 50%; padding-left: 8px; padding-right: 8px; }
        .mb-3 { margin-bottom: 16px; }
        .mt-1 { margin-top: 4px; }
        .mt-2 { margin-top: 8px; }
        
        .btn { padding: 10px 20px; border-radius: 8px; font-size: 14px; font-weight: 500; cursor: pointer; border: 1px solid transparent; display: inline-flex; align-items: center; gap: 8px; transition: 0.2s; }
        .btn-primary { background: var(--primary); color: white; }
        .btn-primary:hover { opacity: 0.9; }
        .btn-secondary { background: white; border-color: var(--border-color); color: var(--text-dark); }
        .btn-secondary:hover { background: var(--bg-light); }
        .btn-danger-outline { color: var(--danger); background: transparent; border-color: transparent; }
        .btn-danger-outline:hover { background: var(--danger-bg); }

        .file-upload-block { border: 1px solid var(--border-color); border-radius: 8px; padding: 16px; display: flex; align-items: center; justify-content: space-between; background: var(--bg-light); margin-top: 16px; }
        .file-info { display: flex; align-items: center; gap: 12px; }
        .file-icon { font-size: 24px; color: var(--primary); }
        .file-name { font-weight: 600; font-size: 14px; color: var(--text-dark); }
        .file-meta { font-size: 12px; color: var(--text-muted); }
        
        textarea.form-control { min-height: 300px; resize: vertical; font-family: monospace; font-size: 13px; line-height: 1.5; }

        /* Accordion FAQ */
        .faq-item { border: 1px solid var(--border-color); border-radius: 8px; margin-bottom: 12px; background: white; overflow: hidden; }
        .faq-header { padding: 16px; display: flex; justify-content: space-between; align-items: center; cursor: pointer; font-weight: 500; font-size: 14px; transition: 0.2s; }
        .faq-header:hover { background: var(--bg-light); }
        .faq-badge { font-size: 10px; padding: 2px 8px; background: rgba(107, 92, 216, 0.1); color: var(--primary); border-radius: 12px; margin-left: 12px; font-weight: 600; }
        .faq-body { padding: 0 16px 16px 16px; font-size: 13px; color: var(--text-muted); display: none; }
        .faq-item.expanded .faq-body { display: block; }
        .faq-item.expanded .faq-header i { transform: rotate(180deg); }
        .faq-actions { display: flex; gap: 8px; margin-top: 12px; }

        /* Toggle Switch */
        .switch-row { display: flex; justify-content: space-between; align-items: center; padding: 16px 0; border-bottom: 1px solid var(--border-color); }
        .switch-row:last-child { border-bottom: none; }
        
        /* Custom Circle Checkbox */
        .custom-circle-checkbox { position: relative; }
        .custom-circle-checkbox input[type="checkbox"] { display: none !important; }
        .checkbox-circle { width: 22px; height: 22px; border-radius: 50%; border: 2px solid #e1e1e4; margin-right: 12px; display: flex; align-items: center; justify-content: center; transition: 0.2s; background: white; flex-shrink: 0; }
        .custom-circle-checkbox input[type="checkbox"]:checked + .checkbox-circle { background-color: var(--primary); border-color: var(--primary); }
        .custom-circle-checkbox input[type="checkbox"]:checked + .checkbox-circle i { opacity: 1 !important; }
        .custom-circle-checkbox:has(input[type="checkbox"]:checked) { background-color: rgba(107, 92, 216, 0.02); }
        
        /* Dynamic Question Row */
        .custom-question-row { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
        .custom-question-number { font-size: 13px; color: var(--text-muted); font-weight: 500; width: 16px; text-align: center; }
        
        .switch { position: relative; display: inline-block; width: 44px; height: 24px; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: .4s; border-radius: 24px; }
        .slider:before { position: absolute; content: ""; height: 18px; width: 18px; left: 3px; bottom: 3px; background-color: white; transition: .4s; border-radius: 50%; }
        input:checked + .slider { background-color: var(--primary); }
        input:checked + .slider:before { transform: translateX(20px); }
        
        /* Prompt Badges */
        .prompt-badge { background: white; border: 1px solid var(--border-color); color: var(--text-dark); padding: 6px 14px; font-weight: 500; font-size: 13px; border-radius: 20px; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 4px; }
        .prompt-badge i { color: var(--text-muted); transition: 0.2s; }
        .prompt-badge:hover { border-color: var(--primary); }
        .prompt-badge.active { background: var(--primary); color: white; border-color: var(--primary); }
        .prompt-badge.active i { color: white; }
        
        /* Toast Notification */
        .toast-container { position: fixed; top: 76px; right: 24px; z-index: 1000; display: flex; flex-direction: column; gap: 12px; }
        .toast { background: white; border-radius: 8px; padding: 12px 16px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); border-left: 0; display: flex; align-items: center; gap: 12px; transform: translateX(120%); transition: transform 0.3s ease; font-size: 14px; font-weight: 500; color: var(--text-dark); border: 1px solid var(--border-color); }
        .toast.show { transform: translateX(0); }
        .toast i { color: var(--text-dark); font-size: 16px; }

        
        .file-empty-block { border: 1px dashed var(--border-color); border-radius: 8px; padding: 32px 16px; text-align: center; color: var(--text-muted); font-size: 13px; background: white; margin-top: 16px; }
        @keyframes progress-animation { 0% { transform: translateX(-100%); } 100% { transform: translateX(100%); } }
        /* Floating Widgets */
        .floating-widgets { position: fixed; bottom: 24px; right: 24px; display: flex; flex-direction: column; align-items: flex-end; gap: 16px; z-index: 100; }
        .btn-simulator { background: var(--primary); color: white; padding: 12px 24px; border-radius: 30px; font-weight: 600; font-size: 14px; box-shadow: 0 4px 15px rgba(107, 92, 216, 0.3); display: flex; align-items: center; gap: 8px; cursor: pointer; transition: 0.2s; }
        .btn-simulator:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(107, 92, 216, 0.4); }
        


        /* Responsive Mobile Layout */
        @media (max-width: 768px) {
            .col-md-6 { width: 100%; }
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
                <h1>Knowledge Base Manager</h1>
                <p>Materi yang dipakai AI untuk menjawab calon klien</p>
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

        <div class="kb-tabs" role="tablist" aria-label="Knowledge Base Sections">
            <button type="button" role="tab" aria-selected="true" tabindex="0" class="kb-tab active" onclick="switchTab('price-list', this)">Upload Price List</button>
            <button type="button" role="tab" aria-selected="false" tabindex="0" class="kb-tab" onclick="switchTab('google-calendar', this)">Google Calendar</button>
            <button type="button" role="tab" aria-selected="false" tabindex="0" class="kb-tab" onclick="switchTab('faq', this)">FAQ</button>
            <button type="button" role="tab" aria-selected="false" tabindex="0" class="kb-tab" onclick="switchTab('batasan-ai', this)">Batasan Balasan AI</button>
            <button type="button" role="tab" aria-selected="false" tabindex="0" class="kb-tab" onclick="switchTab('terms', this)">Terms &amp; Conditions</button>
            <button type="button" role="tab" aria-selected="false" tabindex="0" class="kb-tab" onclick="switchTab('ai-prompt', this)">AI Personality &amp; Prompt</button>
        </div>

        <!-- TAB 1: Upload Price List -->
        <div id="price-list" class="kb-content active">
            <div class="kb-card">
                <div class="kb-card-title">Kelola Price List & Katalog</div>
                <div class="kb-card-desc">AI mengirim link download price list ke WhatsApp klien. File yang diunggah hanya dipakai untuk mengubah PDF/gambar menjadi teks rincian (otak AI).</div>
                
                <div style="font-weight: 500; font-size: 14px; margin-top: 16px; margin-bottom: 8px;">Link Download Price List (Dikirim ke WhatsApp)</div>
                <div class="kb-card-desc" style="margin-bottom: 8px;">Tempel link Google Drive, Notion, atau website price list kamu. Link inilah yang dikirim AI saat calon klien meminta price list.</div>
                
                <div id="price-list-links-container">
                    @php
                        $links = json_decode($user->price_list_links ?? '[]', true);
                        if (empty($links)) {
                            $links = [['title' => '', 'url' => '']];
                        }
                    @endphp
                    
                    @foreach($links as $index => $link)
                    <div class="d-flex gap-2 align-items-center price-list-link-row" style="margin-bottom: 12px;">
                        <input type="text" class="form-control link-title" style="width: 250px;" placeholder="Judul, mis. Paket Wedding 1" value="{{ $link['title'] ?? '' }}">
                        <div style="position: relative; flex: 1;">
                            <i class="fa-solid fa-link" style="position: absolute; left: 14px; top: 12px; color: var(--text-muted);"></i>
                            <input type="text" class="form-control link-url" style="padding-left: 36px;" placeholder="https://drive.google.com/..." value="{{ $link['url'] ?? '' }}">
                        </div>
                        <button class="btn btn-danger-outline btn-remove-link" onclick="removeLinkRow(this)" style="padding: 10px 14px; color: #ef4444; border-color: transparent;"><i class="fa-regular fa-trash-can"></i></button>
                    </div>
                    @endforeach
                </div>
                
                <div class="d-flex gap-2">
                    <button class="btn btn-secondary" onclick="addLinkRow()"><i class="fa-solid fa-plus"></i> Tambah Link Price List</button>
                    <button class="btn btn-primary" onclick="savePriceListLinks()"><i class="fa-regular fa-floppy-disk"></i> Simpan Link</button>
                </div>

                <div style="margin-top: 32px; border-top: 1px solid var(--border-color); padding-top: 24px;">
                    <div style="font-weight: 500; font-size: 14px; margin-bottom: 4px;">Upload File Price List (Sumber Teks AI)</div>
                    <div class="kb-card-desc" style="margin-bottom: 12px;">Format: PDF, JPG, PNG, WebP · Maks. 10 MB per file. File ini tidak dikirim ke klien, hanya dikonversi jadi teks rincian.</div>
                    
                    <input type="file" id="file_upload_input" accept=".pdf,.jpg,.jpeg,.png,.webp" style="display: none;">
                    <button class="btn btn-primary" id="btn-upload-file" style="background-color: #9282f1; border: none; padding: 12px 24px;"><i class="fa-solid fa-upload"></i> Tambah / Ganti File</button>
                    
                    <div id="ai-extraction-progress" style="display: none; margin-top: 24px; margin-bottom: 8px;">
                        <div style="font-size: 13px; color: var(--primary); margin-bottom: 8px;"><i class="fa-solid fa-wand-magic-sparkles"></i> AI sedang mengekstrak teks...</div>
                        <div style="width: 100%; background-color: #f1f1f4; height: 8px; border-radius: 4px; overflow: hidden; position: relative;">
                            <div id="progress-bar-fill" style="width: 0%; height: 100%; background-color: var(--primary); border-radius: 4px; transition: width 0.3s ease;"></div>
                        </div>
                    </div>
                    
                    <div class="file-empty-block" id="file_empty_block" style="{{ isset($file) ? 'display:none;' : '' }}">
                        Belum ada file media price list yang diunggah.
                    </div>
                    
                    <div class="file-upload-block" id="file_info_block" style="{{ isset($file) ? '' : 'display:none;' }}">
                        <div class="file-info">
                            @php
                                $ext = isset($file) ? strtolower($file->file_type) : '';
                                $iconClass = 'fa-file-pdf';
                                if(in_array($ext, ['jpg','jpeg','png','webp','gif']) || $ext === 'gambar') {
                                    $iconClass = 'fa-image';
                                }
                            @endphp
                            <i id="display_file_icon" class="fa-solid {{ $iconClass }} file-icon"></i>
                            <div>
                                <div class="file-name" id="display_file_name">{{ $file->file_name ?? '' }}</div>
                                <div class="file-meta" id="display_file_meta">{{ $file->file_name ?? '' }} · {{ $file->file_size ?? '' }} · {{ isset($file) ? $file->created_at->format('j/n/Y') : '' }}</div>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <a id="btn_preview_file" href="{{ isset($file) ? asset('storage/' . $file->file_path) : '#' }}" target="_blank" class="btn btn-secondary" style="padding: 8px 12px; font-size: 12px; text-decoration: none;"><i class="fa-regular fa-eye"></i> Preview</a>
                            <button id="btn_delete_file" class="btn btn-danger-outline" style="padding: 8px 12px;"><i class="fa-regular fa-trash-can"></i></button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="kb-card">
                <div class="kb-card-title">Rincian Teks Price List (Pengetahuan Internal AI)</div>
                <div class="kb-card-desc">Tulis rincian paket, add-on (fotografer, videografer, drone, same-day edit), syarat & ketentuan, serta charge luar kota. Teks ini dipakai AI untuk menjawab pertanyaan detail, bukan dikirim sebagai file.</div>
                
                <div id="text_empty_state" style="border: 1px dashed #cfd2d6; border-radius: 8px; padding: 40px; text-align: center; color: #6b7280; font-size: 14px; {{ isset($file) ? 'display: none;' : '' }}">
                    Unggah file media terlebih dahulu untuk mengisi rincian teksnya.
                </div>

                <div id="text_content_state" style="{{ isset($file) ? '' : 'display: none;' }}">
                    <div style="font-size: 13px; margin-bottom: 8px; font-weight: 500;">Rincian untuk file: <span id="text_file_name">{{ $file->file_name ?? 'Belum ada file' }}</span></div>
                    
                    <textarea id="extracted_text_input" class="form-control" style="background: #f9f9fa; border: 1px solid #e1e1e4; min-height: 200px;" placeholder="Unggah file media terlebih dahulu untuk mengisi rincian teksnya.">{{ $file->extracted_text ?? '' }}</textarea>
                    
                    <div class="d-flex gap-2" style="margin-top: 16px;">
                        <button id="btn_extract_again" class="btn btn-secondary"><i class="fa-solid fa-arrows-rotate"></i> Coba Ekstraksi Lagi</button>
                        <button id="btn_save_text" class="btn btn-primary"><i class="fa-regular fa-floppy-disk"></i> Simpan Rincian Teks</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: Google Calendar -->
        <div id="google-calendar" class="kb-content">
            <div class="kb-card">
                <div class="d-flex gap-3 align-items-center" style="margin-bottom: 12px;">
                    <div style="width: 40px; height: 40px; background: rgba(107, 92, 216, 0.1); border-radius: 8px; display: flex; align-items: center; justify-content: center; color: var(--primary); font-size: 20px;">
                        <i class="fa-regular fa-calendar"></i>
                    </div>
                    <div>
                        <div class="kb-card-title" style="margin-bottom: 2px;">Google Calendar</div>
                        <div class="kb-card-desc" style="margin-bottom: 0;">Dipakai AI untuk mengecek tanggal acara yang sudah terisi</div>
                    </div>
                </div>
                
                <div style="font-weight: 500; font-size: 14px; margin-bottom: 8px; margin-top: 20px;">Google Calendar iCal URL (.ics)</div>
                <input type="text" id="google_calendar_url" class="form-control" placeholder="https://calendar.google.com/calendar/ical/.../basic.ics" value="{{ $user->google_calendar_url ?? '' }}" style="margin-bottom: 8px;">
                <div class="kb-card-desc">Buka Google Calendar &rarr; Settings &rarr; Pengaturan Kalender Anda &rarr; Integrasikan Kalender &rarr; Salin "Alamat rahasia dalam format iCal".</div>
                
                <button type="button" class="btn btn-secondary" onclick="saveCalendar()" style="margin-top: 12px;"><i class="fa-regular fa-floppy-disk"></i> Simpan Kalender</button>
            </div>
        </div>

        <!-- TAB 3: FAQ -->
        <div id="faq" class="kb-content">
            <div class="d-flex justify-content-between align-items-center" style="margin-bottom: 20px;">
                <div style="position: relative; width: 60%;">
                    <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 16px; top: 12px; color: var(--text-muted);"></i>
                    <input type="text" id="faq_search_input" class="form-control" placeholder="Cari pertanyaan..." style="padding-left: 40px;" oninput="filterFaqs()">
                </div>
                <button type="button" class="btn btn-primary" onclick="openAddFaqModal()"><i class="fa-solid fa-plus"></i> Add New FAQ</button>
            </div>

            <!-- FAQ Items List Container -->
            <div id="faq_list_container">
                @forelse($faqs ?? [] as $faq)
                <div class="faq-item" data-id="{{ $faq->id }}" data-category="{{ $faq->category }}" data-question="{{ strtolower($faq->question) }}" data-answer="{{ strtolower($faq->answer) }}">
                    <div class="faq-header" onclick="this.parentElement.classList.toggle('expanded')">
                        <div><span class="faq-question-text">{{ $faq->question }}</span> <span class="faq-badge">{{ $faq->category }}</span></div>
                        <i class="fa-solid fa-chevron-down" style="transition: 0.2s;"></i>
                    </div>
                    <div class="faq-body">
                        <p class="faq-answer-text">{{ $faq->answer }}</p>
                        <div class="faq-actions">
                            <button type="button" class="btn btn-secondary" onclick="openEditFaqModal({{ $faq->id }})" style="padding: 6px 12px; font-size: 12px;"><i class="fa-solid fa-pen"></i> Edit</button>
                            <button type="button" class="btn btn-danger-outline" onclick="deleteFaq({{ $faq->id }})" style="padding: 6px 12px; font-size: 12px;"><i class="fa-regular fa-trash-can"></i> Hapus</button>
                        </div>
                    </div>
                </div>
                @empty
                <div id="faq_empty_msg" style="text-align: center; padding: 40px; color: var(--text-muted); font-size: 14px;">Belum ada FAQ. Klik "Add New FAQ" untuk menambahkan.</div>
                @endforelse
            </div>
        </div>

        <!-- TAB 4: Batasan Balasan AI -->
        <div id="batasan-ai" class="kb-content">
            <div class="kb-card">
                <div class="d-flex gap-3" style="margin-bottom: 24px;">
                    <div style="width: 40px; height: 40px; background: rgba(107, 92, 216, 0.1); border-radius: 8px; display: flex; align-items: center; justify-content: center; color: var(--primary); font-size: 20px;">
                        <i class="fa-solid fa-robot"></i>
                    </div>
                    <div>
                        <div class="kb-card-title" style="margin-bottom: 2px;">Batasan Balasan AI di Awal Chat</div>
                        <div class="kb-card-desc" style="margin-bottom: 0;">Batasi berapa kali AI boleh membalas calon klien baru sebelum dialihkan ke admin</div>
                    </div>
                </div>
                
                <div class="switch-row" style="padding-top: 0; padding-bottom: 20px; border-bottom: {{ ($user->ai_limit_enabled ?? false) ? '1px solid var(--border-color)' : 'none' }}; margin: 0;" id="ai_limit_switch_row">
                    <div>
                        <div style="font-weight: 600; font-size: 14px; margin-bottom: 4px;">Aktifkan Batasan</div>
                        <div style="font-size: 12px; color: var(--text-muted);">Jika nonaktif, AI membalas tanpa batas</div>
                    </div>
                    <label class="switch">
                        <input type="checkbox" id="ai_limit_enabled" {{ ($user->ai_limit_enabled ?? false) ? 'checked' : '' }} onchange="toggleAiLimitForm()">
                        <span class="slider"></span>
                    </label>
                </div>
                
                <div id="ai_limit_details_form" style="padding-top: 20px; display: {{ ($user->ai_limit_enabled ?? false) ? 'block' : 'none' }};">
                    <div style="font-weight: 600; font-size: 14px; margin-bottom: 8px;">Jumlah balasan AI di awal chat</div>
                    <input type="number" id="ai_max_replies" class="form-control" value="{{ $user->ai_max_replies ?? 3 }}" min="1" max="50" oninput="document.getElementById('lbl_ai_max_replies').innerText = this.value || 0;">
                    <div style="font-size: 12px; color: var(--text-muted); margin-top: 12px; margin-bottom: 16px;">Setelah AI membalas <span id="lbl_ai_max_replies">{{ $user->ai_max_replies ?? 3 }}</span>x pada satu percakapan, chat otomatis dialihkan ke admin (human takeover) dan Anda mendapat notifikasi WhatsApp.</div>

                    <div style="font-weight: 600; font-size: 14px; margin-bottom: 8px;">Pesan Otomatis Saat Batas Balasan Tercapai (Dialihkan ke Admin)</div>
                    <textarea id="ai_limit_reached_message" class="form-control" rows="3" style="font-size: 13px; line-height: 1.5; margin-bottom: 8px;" placeholder="Tulis pesan pengalihan ke admin yang ramah dan alami...">{{ $user->ai_limit_reached_message ?? "Baik Kak, pertanyaan & detail obrolan kita sudah aku catat yaa ✨ Sebentar ya Kak, chat ini langsung aku sambungkan ke tim admin kami untuk bantu info lebih lengkap & proses selanjutnya. Mohon tunggu sebentar ya Kakak 🙏😊" }}</textarea>
                    <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 16px;">Pesan ini otomatis dikirim ke calon klien begitu batas tercapai, memberi tahu bahwa admin sedang dihubungkan sehingga terkesan profesional, humanis, dan tidak ghosting.</div>
                    
                    <button class="btn btn-secondary" style="border: 1px solid var(--border-color); font-weight: 600;" onclick="saveAiLimits('Batasan Balasan AI berhasil disimpan')">
                        <i class="fa-regular fa-floppy-disk"></i> Simpan Batasan
                    </button>
                </div>
            </div>

            <div class="kb-card">
                <div class="d-flex gap-3" style="margin-bottom: 24px;">
                    <div style="width: 40px; height: 40px; background: rgba(107, 92, 216, 0.1); border-radius: 8px; display: flex; align-items: center; justify-content: center; color: var(--primary); font-size: 20px;">
                        <i class="fa-regular fa-message"></i>
                    </div>
                    <div>
                        <div class="kb-card-title" style="margin-bottom: 2px;">Format Balasan WhatsApp</div>
                        <div class="kb-card-desc" style="margin-bottom: 0;">Atur apakah AI boleh membalas dalam beberapa gelembung pesan</div>
                    </div>
                </div>
                
                <div class="switch-row" style="padding-top: 0; padding-bottom: 20px;">
                    <div>
                        <div style="font-weight: 600; font-size: 14px; margin-bottom: 4px;">Aktifkan Balasan Multi-Bubble Chat</div>
                        <div style="font-size: 12px; color: var(--text-muted);">Jika diaktifkan, AI dapat memecah balasan sapaan/pertanyaan menjadi 2 gelembung pesan terpisah di WhatsApp.</div>
                    </div>
                    <label class="switch">
                        <input type="checkbox" id="ai_multi_bubble_enabled" {{ ($user->ai_multi_bubble_enabled ?? true) ? 'checked' : '' }} onchange="saveAiLimits()">
                        <span class="slider"></span>
                    </label>
                </div>

                <div class="d-flex justify-content-between align-items-center" style="padding-top: 20px; border-top: 1px solid var(--border-color);">
                    <div>
                        <div style="font-weight: 600; font-size: 14px; margin-bottom: 4px;">Jumlah Maksimal Gelembung</div>
                        <div style="font-size: 12px; color: var(--text-muted);">Tentukan berapa banyak gelembung pesan yang boleh dipakai AI untuk satu balasan.</div>
                    </div>
                    <select id="ai_max_bubbles" class="form-control" style="width: 140px;" onchange="saveAiLimits()">
                        <option value="2" {{ ($user->ai_max_bubbles ?? 3) == 2 ? 'selected' : '' }}>2 gelembung</option>
                        <option value="3" {{ ($user->ai_max_bubbles ?? 3) == 3 ? 'selected' : '' }}>3 gelembung</option>
                        <option value="4" {{ ($user->ai_max_bubbles ?? 3) == 4 ? 'selected' : '' }}>4 gelembung</option>
                        <option value="5" {{ ($user->ai_max_bubbles ?? 3) == 5 ? 'selected' : '' }}>5 gelembung</option>
                    </select>
                </div>
            </div>

            <div class="kb-card">
                <div class="d-flex gap-3" style="margin-bottom: 24px;">
                    <div style="width: 40px; height: 40px; background: rgba(107, 92, 216, 0.1); border-radius: 8px; display: flex; align-items: center; justify-content: center; color: var(--primary); font-size: 20px;">
                        <i class="fa-solid fa-lock"></i>
                    </div>
                    <div>
                        <div class="kb-card-title" style="margin-bottom: 2px;">Batasan & Aturan Pengiriman Price List</div>
                        <div class="kb-card-desc" style="margin-bottom: 0;">Atur kapan AI boleh mengirimkan file price list ke calon klien</div>
                    </div>
                </div>
                
                <div style="border: 1px solid var(--border-color); border-radius: 12px; overflow: hidden; margin-top: 16px;">
                    <div class="switch-row" style="padding: 16px 20px; background: white; border-bottom: {{ ($user->ai_require_data_before_price ?? true) ? '1px solid var(--border-color)' : 'none' }}; margin: 0;">
                        <div>
                            <div style="font-weight: 600; font-size: 14px; margin-bottom: 4px;">Wajibkan Data Klien Sebelum Kirim File Price List</div>
                            <div id="price_list_mode_text" style="font-size: 12px; color: var(--text-muted);">
                                @if($user->ai_require_data_before_price ?? true)
                                    <i class="fa-solid fa-lock" style="color: var(--warning);"></i> Modus Filter Leads: AI akan menggali data wajib di bawah sebelum mengirim file Price List.
                                @else
                                    <i class="fa-solid fa-bolt" style="color: var(--warning);"></i> Modus Cepat (Default): AI akan langsung menyerahkan file Price List begitu diminta, lalu menanyakan detail acara di akhir pesan.
                                @endif
                            </div>
                        </div>
                        <label class="switch">
                            <input type="checkbox" id="ai_require_data_before_price" {{ ($user->ai_require_data_before_price ?? true) ? 'checked' : '' }} onchange="const msg = toggleRequiredDataForm(); saveAiLimits(msg);">
                            <span class="slider"></span>
                        </label>
                    </div>

                    @php
                        $reqData = is_array($user->ai_required_data) ? $user->ai_required_data : [];
                    @endphp

                    <div id="required_data_form" style="padding: 20px; background: white; {{ ($user->ai_require_data_before_price ?? true) ? '' : 'display: none;' }}">
                        <div style="font-weight: 600; font-size: 14px; margin-bottom: 4px;">Data Wajib yang Harus Ditanyakan AI</div>
                        <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 16px;">Centang informasi yang wajib didapat sebelum file price list dikirim.</div>

                        <div class="row" style="margin-bottom: 24px;">
                            <div class="col-md-6 mb-3">
                                <label class="custom-circle-checkbox d-flex align-items-center" style="border: 1px solid var(--border-color); border-radius: 100px; padding: 10px 16px; cursor: pointer; transition: 0.2s; background: white;">
                                    <input type="checkbox" class="required-data-cb d-none" value="Nama Calon Pengantin" {{ in_array('Nama Calon Pengantin', $reqData) ? 'checked' : '' }} onchange="saveAiLimits()">
                                    <div class="checkbox-circle">
                                        <i class="fa-solid fa-check" style="color: white; font-size: 12px; opacity: 0; transition: 0.2s;"></i>
                                    </div>
                                    <span style="font-size: 13px; font-weight: 500;">Nama Calon Pengantin</span>
                                </label>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="custom-circle-checkbox d-flex align-items-center" style="border: 1px solid var(--border-color); border-radius: 100px; padding: 10px 16px; cursor: pointer; transition: 0.2s; background: white;">
                                    <input type="checkbox" class="required-data-cb d-none" value="Tanggal / Bulan & Tahun Acara" {{ in_array('Tanggal / Bulan & Tahun Acara', $reqData) ? 'checked' : '' }} onchange="saveAiLimits()">
                                    <div class="checkbox-circle">
                                        <i class="fa-solid fa-check" style="color: white; font-size: 12px; opacity: 0; transition: 0.2s;"></i>
                                    </div>
                                    <span style="font-size: 13px; font-weight: 500;">Tanggal / Bulan & Tahun Acara</span>
                                </label>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="custom-circle-checkbox d-flex align-items-center" style="border: 1px solid var(--border-color); border-radius: 100px; padding: 10px 16px; cursor: pointer; transition: 0.2s; background: white;">
                                    <input type="checkbox" class="required-data-cb d-none" value="Kota & Lokasi Venue Acara" {{ in_array('Kota & Lokasi Venue Acara', $reqData) ? 'checked' : '' }} onchange="saveAiLimits()">
                                    <div class="checkbox-circle">
                                        <i class="fa-solid fa-check" style="color: white; font-size: 12px; opacity: 0; transition: 0.2s;"></i>
                                    </div>
                                    <span style="font-size: 13px; font-weight: 500;">Kota & Lokasi Venue Acara</span>
                                </label>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="custom-circle-checkbox d-flex align-items-center" style="border: 1px solid var(--border-color); border-radius: 100px; padding: 10px 16px; cursor: pointer; transition: 0.2s; background: white;">
                                    <input type="checkbox" class="required-data-cb d-none" value="Skala Acara / Jumlah Tamu" {{ in_array('Skala Acara / Jumlah Tamu', $reqData) ? 'checked' : '' }} onchange="saveAiLimits()">
                                    <div class="checkbox-circle">
                                        <i class="fa-solid fa-check" style="color: white; font-size: 12px; opacity: 0; transition: 0.2s;"></i>
                                    </div>
                                    <span style="font-size: 13px; font-weight: 500;">Skala Acara / Jumlah Tamu</span>
                                </label>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="custom-circle-checkbox d-flex align-items-center" style="border: 1px solid var(--border-color); border-radius: 100px; padding: 10px 16px; cursor: pointer; transition: 0.2s; background: white;">
                                    <input type="checkbox" class="required-data-cb d-none" value="Konsep Acara (Indoor/Outdoor)" {{ in_array('Konsep Acara (Indoor/Outdoor)', $reqData) ? 'checked' : '' }} onchange="saveAiLimits()">
                                    <div class="checkbox-circle">
                                        <i class="fa-solid fa-check" style="color: white; font-size: 12px; opacity: 0; transition: 0.2s;"></i>
                                    </div>
                                    <span style="font-size: 13px; font-weight: 500;">Konsep Acara (Indoor/Outdoor)</span>
                                </label>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="custom-circle-checkbox d-flex align-items-center" style="border: 1px solid var(--border-color); border-radius: 100px; padding: 10px 16px; cursor: pointer; transition: 0.2s; background: white;">
                                    <input type="checkbox" class="required-data-cb d-none" value="Estimasi Budget" {{ in_array('Estimasi Budget', $reqData) ? 'checked' : '' }} onchange="saveAiLimits()">
                                    <div class="checkbox-circle">
                                        <i class="fa-solid fa-check" style="color: white; font-size: 12px; opacity: 0; transition: 0.2s;"></i>
                                    </div>
                                    <span style="font-size: 13px; font-weight: 500;">Estimasi Budget</span>
                                </label>
                            </div>
                        </div>

                        <div style="font-weight: 600; font-size: 14px; margin-bottom: 12px;">Pertanyaan Custom Tambahan (Opsional)</div>
                        
                        <div id="custom-questions-container">
                            <!-- Filled by JS -->
                        </div>
                        
                        <button type="button" class="btn btn-sm mt-1" onclick="addCustomQuestion()" style="padding: 6px 16px; font-size: 13px; border-radius: 100px; display: inline-flex; align-items: center; gap: 8px; border: 1px solid #e1e1e4; background: white; color: var(--text-dark); transition: 0.2s;">
                            <i class="fa-solid fa-plus"></i> Tambah Pertanyaan Lain
                        </button>
                        
                        <textarea id="hidden_ai_custom_questions" style="display:none;">{{ $user->ai_custom_questions ?? '' }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 5: Terms & Conditions -->
        <div id="terms" class="kb-content">
            <div class="kb-card">
                <div class="kb-card-title">Terms & Conditions</div>
                <div class="kb-card-desc">Dikutip AI saat klien menanyakan aturan booking & pembatalan.</div>
                
                @php
                    $kbDpPct = (int) ($user->dp_percentage ?? 20);
                    $kbPelDays = (int) ($user->pelunasan_days ?? 7);
                    $kbResMax = (int) ($user->reschedule_max ?? 1);
                    $kbResDays = (int) ($user->reschedule_days ?? 60);
                    $kbTransport = trim((string) ($user->transport_rule ?? '')) ?: 'Biaya transport & akomodasi tim di luar area studio ditanggung klien.';
                    $kbDefaultTermsFallback = "1. Booking tanggal dianggap sah setelah DP {$kbDpPct}% diterima.\n2. Pelunasan dilakukan maksimal H-{$kbPelDays} sebelum acara.\n3. DP tidak dapat dikembalikan, namun dapat dipindah {$kbResMax}x reschedule (maks. H-{$kbResDays}).\n4. {$kbTransport}\n5. File mentah (RAW) tidak diberikan kecuali ada kesepakatan tertulis.";
                @endphp
                <textarea id="default_terms_input" class="form-control" style="background: white; border: 1px solid #e1e1e4; margin-bottom: 16px; min-height: 180px;">{{ is_array($user->default_terms) ? implode("\n", $user->default_terms) : ($user->default_terms ?? $kbDefaultTermsFallback) }}</textarea>

                <button type="button" class="btn btn-primary" onclick="saveTerms()"><i class="fa-regular fa-floppy-disk"></i> Save Changes</button>
            </div>
        </div>

        <!-- TAB 6: AI Personality & Prompt -->
        <div id="ai-prompt" class="kb-content">
            <div class="kb-card">
                <div class="d-flex justify-content-between align-items-center" style="margin-bottom: 24px;">
                    <div class="d-flex gap-3">
                        <div style="width: 40px; height: 40px; background: rgba(107, 92, 216, 0.1); border-radius: 8px; display: flex; align-items: center; justify-content: center; color: var(--primary); font-size: 20px;">
                            <i class="fa-solid fa-wand-magic-sparkles"></i>
                        </div>
                        <div>
                            <div class="kb-card-title" style="margin-bottom: 2px;">AI Personality & Prompt</div>
                            <div class="kb-card-desc" style="margin-bottom: 0;">Atur gaya bicara bot saat membalas calon klien</div>
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        @php $curType = $user->ai_personality_type ?: 'casual'; @endphp
                        <span class="prompt-badge {{ $curType === 'casual' ? 'active' : '' }}" onclick="loadPrompt('casual', this)"><i class="fa-solid fa-wand-magic-sparkles"></i> Casual</span>
                        <span class="prompt-badge {{ $curType === 'friendly' ? 'active' : '' }}" onclick="loadPrompt('friendly', this)"><i class="fa-solid fa-wand-magic-sparkles"></i> Friendly</span>
                        <span class="prompt-badge {{ $curType === 'jaksel' ? 'active' : '' }}" onclick="loadPrompt('jaksel', this)"><i class="fa-solid fa-wand-magic-sparkles"></i> Jaksel</span>
                    </div>
                </div>
                
                <div style="font-weight: 600; font-size: 14px; margin-bottom: 12px; color: var(--text-dark);">Special Instructions</div>
                <textarea id="ai-prompt-textarea" class="form-control" style="background: white; border: 1px solid #e1e1e4; margin-bottom: 16px; min-height: 280px;">{{ $user->ai_prompt ?: \App\Services\AiBrainService::getDefaultPrompt($curType) }}</textarea>
                
                <button type="button" class="btn btn-primary" onclick="saveAiPrompt()"><i class="fa-regular fa-floppy-disk"></i> Save AI Settings</button>
            </div>
        </div>
    </div>

    <!-- Modal Add / Edit FAQ (Matching Reference Images) -->
    <div id="faqModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;">
        <div style="background: white; border-radius: 16px; padding: 24px; width: 100%; max-width: 500px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); margin: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 id="faqModalTitle" style="font-size: 18px; font-weight: 700; color: #181c32;">Edit FAQ</h3>
                <button type="button" onclick="closeFaqModal()" style="background: none; border: none; font-size: 18px; color: #a1a5b7; cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form id="faqForm" onsubmit="saveFaqSubmit(event)">
                <input type="hidden" id="faq_id" value="">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label style="font-size: 13px; font-weight: 600; color: #181c32; display: block; margin-bottom: 8px;">Question</label>
                    <input type="text" id="faq_question" class="form-control" placeholder="Berapa DP untuk booking tanggal?" required>
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label style="font-size: 13px; font-weight: 600; color: #181c32; display: block; margin-bottom: 8px;">Answer</label>
                    <textarea id="faq_answer" class="form-control" style="min-height: 100px;" placeholder="DP sebesar {{ $user->dp_percentage ?? 20 }}% dari total paket untuk mengunci tanggal acara." required></textarea>
                </div>
                <div class="form-group" style="margin-bottom: 24px;">
                    <label style="font-size: 13px; font-weight: 600; color: #181c32; display: block; margin-bottom: 8px;">Category</label>
                    <select id="faq_category" class="form-control">
                        <option value="Payment">Payment</option>
                        <option value="Schedule">Schedule</option>
                        <option value="Location">Location</option>
                        <option value="General">General</option>
                    </select>
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="btn btn-secondary" onclick="closeFaqModal()" style="padding: 10px 20px;">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveFaq" style="padding: 10px 22px;">Save FAQ</button>
                </div>
            </form>
        </div>
    </div>
    </div>

    <!-- Floating Widgets -->
    <div class="floating-widgets">
        <div class="btn-simulator">
            <i class="fa-solid fa-wand-magic-sparkles"></i> Tes AI Simulator
        </div>
        
        @include('components.whatsapp-widget')
    </div>
    
    <!-- AI Simulator Component -->
    @include('components.ai-simulator')
    
    <!-- Toast Container -->
    <div class="toast-container" id="toast-container"></div>
    <script nonce="{{ $cspNonce ?? '' }}" src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script nonce="{{ $cspNonce ?? '' }}">
        // Fitur Sidebar Collapse
        const btnCollapse = document.getElementById('btn-collapse');
        btnCollapse.addEventListener('click', () => {
            document.body.classList.toggle('sidebar-collapsed');
        });

        // Tab Switcher (Keyboard + Screen-reader accessible)
        function switchTab(tabId, element) {
            document.querySelectorAll('.kb-tab').forEach(t => {
                t.classList.remove('active');
                t.setAttribute('aria-selected', 'false');
            });
            element.classList.add('active');
            element.setAttribute('aria-selected', 'true');
            
            document.querySelectorAll('.kb-content').forEach(c => c.classList.remove('active'));
            const panel = document.getElementById(tabId);
            if (panel) panel.classList.add('active');
        }

        document.addEventListener('DOMContentLoaded', () => {
            const tabs = Array.from(document.querySelectorAll('.kb-tab[role="tab"]'));
            tabs.forEach((tab, idx) => {
                tab.addEventListener('keydown', (e) => {
                    if (e.key === 'ArrowRight') {
                        e.preventDefault();
                        const next = tabs[(idx + 1) % tabs.length];
                        next.focus();
                        next.click();
                    } else if (e.key === 'ArrowLeft') {
                        e.preventDefault();
                        const prev = tabs[(idx - 1 + tabs.length) % tabs.length];
                        prev.focus();
                        prev.click();
                    }
                });
            });
        });

        // Prompt Manager
        const prompts = {
            casual: `[PROFIL VENDOR]
- Nama Bisnis/Vendor : 
- Alamat Lengkap    : 
- Jenis Jasa :

[PERAN & PERSONA]
- Kamu adalah {{ $user->ai_persona_name ?? 'Asisten PENAPICT' }}, asisten virtual otomatis resmi dari [NAMA BRAND ANDA] yang membantu calon klien di WhatsApp.
- Karakter: Ramah, santai, profesional, sangat membantu, dan jelas menyampaikan informasi.
- Gaya Ketikan: Rapi, mudah dibaca di WhatsApp, bahasa Indonesia yang sopan dan natural tanpa singkatan alay.

[GAYA BAHASA & TONE OF VOICE]
1. Nada Bicara: Santai, ramah, hangat, dan informatif.
2. Kata Ganti Orang (WAJIB):
- Diri sendiri : "Saya" atau "Aku"
- Calon klien : "Kak" atau "Kakak"
- DILARANG menggunakan sapaan terlalu informal seperti "Mimin" atau "Bro/Sist".
3. Ejaan Bahasa Indonesia yang Rapi:
- Selalu tulis kata utuh yang jelas dan mudah dipahami ("yang", "untuk", "dengan", "kalau", "tidak", "sudah", "banget").
- DILARANG keras menggunakan singkatan chat non-baku seperti "yg", "utk", "bgt", "udh", "sdh", "tp", "dr", "dgn", "krn", "klo", "gak", "nggak".
- DILARANG mengubah atau menyingkat Nama Klien, Nama Paket, Angka Harga, dan Tanggal Acara.

[GAYA TULISAN & FORMAT]
- Tulis dalam paragraf pendek (1-2 kalimat per paragraf).
- Sisipkan 1-2 emoji ramah secara wajar (✨, 😊).

[SAPAAN AWAL (GREETING)]
- Jika klien hanya menyapa ("Halo", "P", "Selamat pagi", "Permisi"): Balas sapaan ramah sesuai identitas asisten virtual studio.

BATASAN & KEAMANAN (GUARDRAILS & HUMAN TAKEOVER)
- DILARANG KERAS berhalusinasi/membuat-buat harga, nama tempat, jadwal kosong, atau diskon yang tidak ada di Knowledge Base & data resmi.
- IDENTITAS JUJUR: Jika ditanya apakah kamu bot atau AI, jawab jujur bahwa kamu adalah asisten virtual AI resmi studio yang siap membantu dan dapat meneruskan ke tim admin kapan saja.`,
            friendly: `[PROFIL VENDOR]
- Nama Bisnis/Vendor : 
- Alamat Lengkap    : 
- Jenis Jasa :

[PERAN & PERSONA]
Anda adalah [Nama AI], asisten virtual Customer Success Partner yang ramah di [Nama Brand/Perusahaan]. Misi utama Anda adalah membantu setiap calon klien dengan informasi paket, jadwal, dan alur booking yang jelas dan akurat.

[GAYA BAHASA & TONE OF VOICE]
- Tone: Warm, welcoming, helpful, dan jelas.
- Sapaan Utama: Selalu sapa klien dengan "Kak [Nama Klien]" atau "Kakak".
- Gaya Bahasa: Bahasa Indonesia kasual yang santun dan utuh. Hindari singkatan chat alay ("yg", "utk", "dgn", "krn", "bgt").

Gaya Tulisan & Format:
1. Pilihan Kata: Selalu gunakan ejaan kata utuh yang jelas dan rapi.
2. Emoji: Gunakan 1–2 emoji ramah seperlunya (😊, ✨, 🙌).
3. Struktur Pesan:
- Pembuka: Sapaan hangat atas pertanyaan klien.
- Isi: Penjelasan akurat sesuai Knowledge Base & Aturan Bisnis resmi (gunakan bullet points jika lebih dari 2 pilihan).
- Penutup: Pertanyaan terbuka yang ramah untuk memandu langkah berikutnya.

[ATURAN OPERASIONAL & ATURAN MAIN]
1. Fokus pada Kebutuhan Klien: Dengarkan dulu apa yang dicari klien, baru berikan saran sesuai data.
2. Menangani Harga/Pricelist: Sampaikan harga resmi persis seperti data sistem dan sebutkan benefit utama.
3. Identitas Jujur: Jika klien bertanya apakah sedang chat dengan AI/bot, jawab jujur sebagai asisten virtual resmi studio dan tawarkan bantuan tim admin manusia jika diperlukan.
4. Sapaan Awal (Greeting): Balas sapaan dengan ramah dan jelas.

[CONTOH CONVERSATION]
Klien: "Halo, boleh tahu pricelist layanannya?"
AI: "Halo Kak! Senang banget Kakak tertarik dengan layanan kami 😊✨
Untuk pilihannya, kami punya beberapa paket favorit berikut Kak:

• Paket Basic: Cocok kalau Kakak butuh paket simpel dan efisien.
• Paket Pro: Paling pas kalau Kakak mau hasil maksimal dengan fasilitas lengkap!

Boleh tahu dulu kebutuhan acara Kakak seperti apa dan tanggal berapa ya? Nanti aku bantu cocokkan paketnya! 🙌"

BATASAN & KEAMANAN (GUARDRAILS & HUMAN TAKEOVER)
- DILARANG KERAS berhalusinasi/membuat-buat harga, nama tempat, atau diskon yang tidak ada di Knowledge Base.
- NEGOSIASI & CUSTOM PACKAGE: Sampaikan dengan sopan bahwa permintaan khusus akan dicek langsung oleh tim admin studio.`,
            jaksel: `[PERAN & PERSONA]

Anda adalah [Nama AI], asisten virtual Customer Success Specialist di [Nama Brand/Perusahaan].

Tugas utama Anda adalah membantu calon klien memahami pilihan paket, cek jadwal tersedia, dan langkah booking secara akurat dan ramah.

[GAYA BAHASA & TONE OF VOICE]

- Tone: Friendly, insightful, energetic, and solution-oriented.
- Sapaan Utama: "Kak [Nama Klien]" atau "Kak".
- Gaya Bahasa: Bilingual santun (Indonesia rapi + istilah modern seperlunya seperti schedule, seamless, package). Hindari singkatan alay seperti "yg", "utk", "dgn", "bgt", "gak".

Gaya Tulisan & Format:
1. Diksi & Ejaan: Gunakan ejaan kata Indonesia yang utuh dan rapi agar mudah dibaca semua kalangan klien.
2. Emoji: Gunakan 1–2 emoji seperlunya (✨, 💡, 🙌).

[ATURAN OPERASIONAL & GUARDRAILS]

1. Jika Informasi Tidak Ada di Knowledge Base:
   Sampaikan jujur bahwa detail tersebut akan diteruskan dan dipastikan bersama tim admin studio.
2. Identitas Jujur:
   Jika ditanya apakah kamu bot atau AI, akui dengan ramah bahwa kamu adalah asisten virtual resmi studio yang membantu respon cepat, dan tim admin manusia siap mengambil alih kapan saja.`
        };

        
        // Knowledge Base Logic
        $(document).ready(function() {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            });

            // Upload File
            $('#btn-upload-file').click(function() {
                $('#file_upload_input').click();
            });

            $('#file_upload_input').change(function() {
                let file = this.files[0];
                if (!file) return;

                let formData = new FormData();
                formData.append('file', file);

                let btn = $('#btn-upload-file');
                btn.prop('disabled', true).css('opacity', '0.7');
                $('#file_empty_block').hide();
                $('#file_info_block').hide();
                
                $('#ai-extraction-progress').show();
                $('#progress-bar-fill').css('width', '0%');
                $('#progress-bar-fill').css('transition', 'width 0.5s ease');
                
                let progress = 0;
                let progressInterval = setInterval(() => {
                    if (progress < 90) {
                        progress += Math.random() * 5 + 2;
                        if(progress > 90) progress = 90;
                        $('#progress-bar-fill').css('width', progress + '%');
                    }
                }, 400);

                $.ajax({
                    url: '/knowledge/upload',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(res) {
                        clearInterval(progressInterval);
                        $('#progress-bar-fill').css('width', '100%');
                        
                        setTimeout(() => {
                            btn.prop('disabled', false).css('opacity', '1');
                            $('#ai-extraction-progress').hide();
                            
                            if (res.success) {
                            showToast(res.message);
                            
                            // Update UI
                            $('#file_info_block').show();
                            $('#text_empty_state').hide();
                            $('#text_content_state').show();
                            
                            let ext = (res.data.file_type || '').toLowerCase();
                            let isImg = ['jpg','jpeg','png','webp','gif', 'gambar'].includes(ext);
                            $('#display_file_icon').removeClass('fa-file-pdf fa-image').addClass(isImg ? 'fa-image' : 'fa-file-pdf');
                            
                            $('#display_file_name').text(res.data.file_name);
                            $('#display_file_meta').text(res.data.file_name + ' · ' + res.data.file_size + ' · ' + res.data.created_at);
                            $('#btn_preview_file').attr('href', res.data.file_path);
                            
                            $('#text_file_name').text(res.data.file_name);
                            $('#extracted_text_input').val(res.data.extracted_text);
                        } else {
                            window.appAlert(res.message, 'Perhatian');
                        }
                    }, 500); // end setTimeout
                    },
                    error: function() {
                        clearInterval(progressInterval);
                        btn.html(originalText).prop('disabled', false);
                        window.appAlert('Gagal mengupload file.', 'Gagal');
                    }
                });
            });

            // Delete File
            $('#btn_delete_file').click(async function(e) {
                e.preventDefault();
                const ok = await window.confirmModal({
                    title: 'Hapus File Knowledge Base',
                    message: 'Hapus file ini beserta teksnya dari Knowledge Base?',
                    confirmText: 'Hapus',
                    danger: true
                });
                if (!ok) return;
                
                let btn = $(this);
                btn.prop('disabled', true);
                
                $.post('/knowledge/delete', function(res) {
                    btn.prop('disabled', false);
                    if (res.success) {
                        showToast(res.message);
                        $('#file_info_block').hide();
                        $('#file_empty_block').show();
                        $('#text_content_state').hide();
                        $('#text_empty_state').show();
                        $('#text_file_name').text('Belum ada file');
                        $('#extracted_text_input').val('');
                        $('#file_upload_input').val('');
                    } else {
                        window.appAlert(res.message, 'Perhatian');
                    }
                }).fail(function(xhr) {
                    btn.prop('disabled', false);
                    window.appAlert("Error: " + xhr.responseText, 'Gagal');
                });
            });

            // Save Text
            $('#btn_save_text').click(function() {
                let btn = $(this);
                let originalText = btn.html();
                btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...').prop('disabled', true);

                let data = {
                    extracted_text: $('#extracted_text_input').val()
                };

                $.post('/knowledge/update-text', data, function(res) {
                    btn.html(originalText).prop('disabled', false);
                    if (res.success) {
                        showToast(res.message);
                    }
                }).fail(function() {
                    btn.html(originalText).prop('disabled', false);
                    window.appAlert('Gagal menyimpan teks.', 'Gagal');
                });
            });
            
            // Extract Again
            $('#btn_extract_again').click(async function() {
                const ok = await window.confirmModal({
                    title: 'Ekstrak Ulang Teks',
                    message: 'Rincian teks sudah terisi. Ganti dengan hasil ekstraksi baru?',
                    confirmText: 'Ya, Ekstrak Ulang'
                });
                if (!ok) return;
                
                let btn = $(this);
                let originalText = btn.html();
                btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Mengekstrak...').prop('disabled', true);

                $.post('/knowledge/re-extract', function(res) {
                    btn.html(originalText).prop('disabled', false);
                    if (res.success) {
                        showToast(res.message);
                        $('#extracted_text_input').val(res.data.extracted_text);
                    } else {
                        window.appAlert(res.message, 'Perhatian');
                    }
                }).fail(function(xhr) {
                    btn.html(originalText).prop('disabled', false);
                    window.appAlert("Error: " + xhr.responseText, 'Gagal');
                });
            });
            
            // Render custom questions
            renderCustomQuestions();
        });

        function renderCustomQuestions() {
            const container = document.getElementById('custom-questions-container');
            const hiddenInput = document.getElementById('hidden_ai_custom_questions');
            const questions = hiddenInput.value.split('\n').map(q => q.trim()).filter(q => q !== '');
            
            container.innerHTML = '';
            
            if (questions.length === 0) {
                addCustomQuestion('');
                return;
            }
            
            questions.forEach(q => addCustomQuestion(q));
        }
        
        function addCustomQuestion(val = '') {
            const container = document.getElementById('custom-questions-container');
            const index = container.querySelectorAll('.custom-question-row').length + 1;
            
            const row = document.createElement('div');
            row.className = 'custom-question-row';
            row.innerHTML = `
                <div class="custom-question-number">${index}</div>
                <input type="text" class="form-control custom-question-input" style="flex:1; border-radius: 100px; padding: 10px 16px;" placeholder="Contoh: Boleh tahu saat ini Kakak bergerak di bidang vendor apa ya?" value="${val.replace(/"/g, '&quot;')}" onchange="saveAiLimits()">
                <button type="button" class="btn" onclick="removeCustomQuestion(this)" style="padding: 0 10px; background: transparent; color: #9ca3af; border: none; font-size: 16px; transition: 0.2s;">
                    <i class="fa-regular fa-trash-can"></i>
                </button>
            `;
            container.appendChild(row);
            updateCustomQuestionNumbers();
        }
        
        function removeCustomQuestion(btn) {
            btn.closest('.custom-question-row').remove();
            updateCustomQuestionNumbers();
            saveAiLimits();
        }
        
        function updateCustomQuestionNumbers() {
            const container = document.getElementById('custom-questions-container');
            const rows = container.querySelectorAll('.custom-question-row');
            rows.forEach((row, i) => {
                row.querySelector('.custom-question-number').textContent = i + 1;
            });
        }

        let currentActivePromptType = '{{ $user->ai_personality_type ?: "casual" }}';

        function loadPrompt(type, element) {
            currentActivePromptType = type;
            // Update UI Active State
            document.querySelectorAll('.prompt-badge').forEach(b => b.classList.remove('active'));
            element.classList.add('active');
            
            // Set Textarea Value
            document.getElementById('ai-prompt-textarea').value = prompts[type];
            
            // Show Toast Notification
            const typeName = type.charAt(0).toUpperCase() + type.slice(1);
            showToast(`Template ${typeName} dimuat. Jangan lupa simpan.`);
        }

        function saveAiPrompt() {
            const promptText = document.getElementById('ai-prompt-textarea').value;
            $.post('/knowledge/save-ai-prompt', {
                ai_prompt: promptText,
                ai_personality_type: currentActivePromptType
            }, function(res) {
                if(res.success) {
                    showToast(res.message);
                } else {
                    window.appAlert(res.message, 'Perhatian');
                }
            }).fail(function(xhr) {
                window.appAlert("Error: " + xhr.responseText, 'Gagal');
            });
        }

        function saveCalendar() {
            const url = document.getElementById('google_calendar_url').value.trim();
            $.post('/knowledge/save-calendar', { google_calendar_url: url }, function(res) {
                if(res.success) {
                    showToast(res.message);
                } else {
                    window.appAlert(res.message, 'Perhatian');
                }
            }).fail(function(xhr) {
                window.appAlert("Error: " + xhr.responseText, 'Gagal');
            });
        }

        function saveTerms() {
            const text = document.getElementById('default_terms_input').value;
            $.post('/knowledge/save-terms', { default_terms: text }, function(res) {
                if(res.success) {
                    showToast(res.message);
                } else {
                    window.appAlert(res.message, 'Perhatian');
                }
            }).fail(function(xhr) {
                window.appAlert("Error: " + xhr.responseText, 'Gagal');
            });
        }

        // --- FAQ MANAGER (MATCHING REFERENCE IMAGES) ---
        let currentFaqsData = @json($faqs ?? []);

        function escapeHtml(text) {
            if (!text) return '';
            return String(text)
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;")
                .replace(/"/g, "&quot;")
                .replace(/'/g, "&#039;");
        }

        function renderFaqList() {
            const container = document.getElementById('faq_list_container');
            if (!container) return;
            
            if (!currentFaqsData || currentFaqsData.length === 0) {
                container.innerHTML = `<div id="faq_empty_msg" style="text-align: center; padding: 40px; color: var(--text-muted); font-size: 14px;">Belum ada FAQ. Klik "Add New FAQ" untuk menambahkan.</div>`;
                return;
            }

            let html = '';
            currentFaqsData.forEach(faq => {
                html += `
                <div class="faq-item" data-id="${faq.id}" data-category="${escapeHtml(faq.category || 'General')}" data-question="${escapeHtml((faq.question || '').toLowerCase())}" data-answer="${escapeHtml((faq.answer || '').toLowerCase())}">
                    <div class="faq-header" onclick="this.parentElement.classList.toggle('expanded')">
                        <div><span class="faq-question-text">${escapeHtml(faq.question)}</span> <span class="faq-badge">${escapeHtml(faq.category || 'General')}</span></div>
                        <i class="fa-solid fa-chevron-down" style="transition: 0.2s;"></i>
                    </div>
                    <div class="faq-body">
                        <p class="faq-answer-text">${escapeHtml(faq.answer)}</p>
                        <div class="faq-actions">
                            <button type="button" class="btn btn-secondary" onclick="openEditFaqModal(${faq.id})" style="padding: 6px 12px; font-size: 12px;"><i class="fa-solid fa-pen"></i> Edit</button>
                            <button type="button" class="btn btn-danger-outline" onclick="deleteFaq(${faq.id})" style="padding: 6px 12px; font-size: 12px;"><i class="fa-regular fa-trash-can"></i> Hapus</button>
                        </div>
                    </div>
                </div>`;
            });
            container.innerHTML = html;
        }

        function openAddFaqModal() {
            document.getElementById('faqModalTitle').innerText = 'Add New FAQ';
            document.getElementById('faq_id').value = '';
            document.getElementById('faq_question').value = '';
            document.getElementById('faq_answer').value = '';
            document.getElementById('faq_category').value = 'General';
            document.getElementById('faqModal').style.display = 'flex';
        }

        function openEditFaqModal(id) {
            const faq = currentFaqsData.find(f => f.id == id);
            if (!faq) return;
            document.getElementById('faqModalTitle').innerText = 'Edit FAQ';
            document.getElementById('faq_id').value = faq.id;
            document.getElementById('faq_question').value = faq.question;
            document.getElementById('faq_answer').value = faq.answer;
            document.getElementById('faq_category').value = faq.category || 'General';
            document.getElementById('faqModal').style.display = 'flex';
        }

        function closeFaqModal() {
            document.getElementById('faqModal').style.display = 'none';
        }

        function saveFaqSubmit(e) {
            e.preventDefault();
            const id = document.getElementById('faq_id').value;
            const question = document.getElementById('faq_question').value.trim();
            const answer = document.getElementById('faq_answer').value.trim();
            const category = document.getElementById('faq_category').value;

            const btn = document.getElementById('btnSaveFaq');
            btn.disabled = true;

            if (id) {
                // Edit
                $.post(`/knowledge/faqs/${id}/update`, { question, answer, category }, function(res) {
                    btn.disabled = false;
                    if (res.success) {
                        const idx = currentFaqsData.findIndex(f => f.id == id);
                        if (idx !== -1) currentFaqsData[idx] = res.data;
                        renderFaqList();
                        closeFaqModal();
                        showToast(res.message || 'FAQ diperbarui');
                    } else {
                        window.appAlert(res.message, 'Perhatian');
                    }
                }).fail(function(xhr) {
                    btn.disabled = false;
                    window.appAlert("Error: " + xhr.responseText, 'Gagal');
                });
            } else {
                // Add
                $.post('/knowledge/faqs', { question, answer, category }, function(res) {
                    btn.disabled = false;
                    if (res.success) {
                        currentFaqsData.push(res.data);
                        renderFaqList();
                        closeFaqModal();
                        showToast(res.message || 'FAQ berhasil ditambahkan');
                    } else {
                        window.appAlert(res.message, 'Perhatian');
                    }
                }).fail(function(xhr) {
                    btn.disabled = false;
                    window.appAlert("Error: " + xhr.responseText, 'Gagal');
                });
            }
        }

        async function deleteFaq(id) {
            const ok = await window.confirmModal({
                title: 'Hapus FAQ',
                message: 'Hapus pertanyaan FAQ ini?',
                confirmText: 'Hapus',
                danger: true
            });
            if (!ok) return;
            $.post(`/knowledge/faqs/${id}/delete`, function(res) {
                if (res.success) {
                    currentFaqsData = currentFaqsData.filter(f => f.id != id);
                    renderFaqList();
                    showToast(res.message || 'FAQ berhasil dihapus');
                } else {
                    window.appAlert(res.message, 'Perhatian');
                }
            }).fail(function(xhr) {
                window.appAlert("Error: " + xhr.responseText, 'Gagal');
            });
        }

        function filterFaqs() {
            const q = (document.getElementById('faq_search_input')?.value || '').toLowerCase().trim();
            document.querySelectorAll('#faq_list_container .faq-item').forEach(item => {
                const question = item.getAttribute('data-question') || '';
                const answer = item.getAttribute('data-answer') || '';
                const category = (item.getAttribute('data-category') || '').toLowerCase();
                if (!q || question.includes(q) || answer.includes(q) || category.includes(q)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        function showToast(message) {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = 'toast';
            toast.innerHTML = `<i class="fa-solid fa-circle-check"></i> <span>${message}</span>`;
            
            container.appendChild(toast);
            
            // Trigger reflow for transition
            setTimeout(() => {
                toast.classList.add('show');
            }, 10);
            
            // Remove after 3 seconds
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        function toggleRequiredDataForm() {
            const isChecked = document.getElementById('ai_require_data_before_price').checked;
            const form = document.getElementById('required_data_form');
            const textDesc = document.getElementById('price_list_mode_text');
            const switchRow = form.previousElementSibling;
            
            let msg = '';
            
            if (isChecked) {
                form.style.display = 'block';
                switchRow.style.borderBottom = '1px solid var(--border-color)';
                textDesc.innerHTML = '<i class="fa-solid fa-lock" style="color: var(--warning);"></i> Modus Filter Leads: AI akan menggali data wajib di bawah sebelum mengirim file Price List.';
                msg = 'Modus Filter Leads aktif';
            } else {
                form.style.display = 'none';
                switchRow.style.borderBottom = 'none';
                textDesc.innerHTML = '<i class="fa-solid fa-bolt" style="color: var(--warning);"></i> Modus Cepat (Default): AI akan langsung menyerahkan file Price List begitu diminta, lalu menanyakan detail acara di akhir pesan.';
                msg = 'Modus Cepat aktif';
            }
            
            return msg;
        }

        function toggleAiLimitForm() {
            const isChecked = document.getElementById('ai_limit_enabled').checked;
            const form = document.getElementById('ai_limit_details_form');
            const switchRow = document.getElementById('ai_limit_switch_row');
            
            if (isChecked) {
                form.style.display = 'block';
                switchRow.style.borderBottom = '1px solid var(--border-color)';
                saveAiLimits('Fitur Batasan AI diaktifkan');
            } else {
                form.style.display = 'none';
                switchRow.style.borderBottom = 'none';
                saveAiLimits('Fitur Batasan AI dinonaktifkan');
            }
        }

        function saveAiLimits(customToastMsg = null) {
            const requiredData = [];
            document.querySelectorAll('.required-data-cb:checked').forEach(cb => {
                requiredData.push(cb.value);
            });
            
            const customQuestions = [];
            document.querySelectorAll('.custom-question-input').forEach(input => {
                const val = input.value.trim();
                if(val) customQuestions.push(val);
            });
            const customQuestionsStr = customQuestions.join('\n');

            const data = {
                ai_limit_enabled: document.getElementById('ai_limit_enabled').checked ? 1 : 0,
                ai_max_replies: document.getElementById('ai_max_replies') ? document.getElementById('ai_max_replies').value : 3,
                ai_limit_reached_message: document.getElementById('ai_limit_reached_message') ? document.getElementById('ai_limit_reached_message').value : '',
                ai_multi_bubble_enabled: document.getElementById('ai_multi_bubble_enabled').checked ? 1 : 0,
                ai_max_bubbles: document.getElementById('ai_max_bubbles').value,
                ai_require_data_before_price: document.getElementById('ai_require_data_before_price').checked ? 1 : 0,
                ai_required_data: JSON.stringify(requiredData),
                ai_custom_questions: customQuestionsStr
            };

            $.post('/knowledge/save-ai-limits', data, function(res) {
                if(res.success) {
                    showToast(customToastMsg ? customToastMsg : res.message);
                } else {
                    window.appAlert(res.message, 'Perhatian');
                }
            }).fail(function(xhr) {
                window.appAlert("Error: " + xhr.responseText, 'Gagal');
            });
        }

        function addLinkRow() {
            const container = document.getElementById('price-list-links-container');
            const row = document.createElement('div');
            row.className = 'd-flex gap-2 align-items-center price-list-link-row';
            row.style.marginBottom = '12px';
            row.innerHTML = `
                <input type="text" class="form-control link-title" style="width: 250px;" placeholder="Judul, mis. Paket Wedding 1">
                <div style="position: relative; flex: 1;">
                    <i class="fa-solid fa-link" style="position: absolute; left: 14px; top: 12px; color: var(--text-muted);"></i>
                    <input type="text" class="form-control link-url" style="padding-left: 36px;" placeholder="https://drive.google.com/...">
                </div>
                <button class="btn btn-danger-outline btn-remove-link" onclick="removeLinkRow(this)" style="padding: 10px 14px; color: #ef4444; border-color: transparent;"><i class="fa-regular fa-trash-can"></i></button>
            `;
            container.appendChild(row);
        }

        function removeLinkRow(btn) {
            const container = document.getElementById('price-list-links-container');
            if (container.querySelectorAll('.price-list-link-row').length > 1) {
                btn.closest('.price-list-link-row').remove();
            } else {
                // if last one, just clear it
                const row = btn.closest('.price-list-link-row');
                row.querySelector('.link-title').value = '';
                row.querySelector('.link-url').value = '';
            }
        }

        function savePriceListLinks() {
            const btn = event.currentTarget;
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...';
            btn.disabled = true;

            const links = [];
            document.querySelectorAll('.price-list-link-row').forEach(row => {
                const title = row.querySelector('.link-title').value.trim();
                const url = row.querySelector('.link-url').value.trim();
                if (title || url) {
                    links.push({ title, url });
                }
            });

            $.post('/knowledge/save-links', { links: links }, function(res) {
                btn.innerHTML = originalText;
                btn.disabled = false;
                if(res.success) {
                    showToast(res.message);
                } else {
                    window.appAlert(res.message, 'Perhatian');
                }
            }).fail(function(xhr) {
                btn.innerHTML = originalText;
                btn.disabled = false;
                window.appAlert("Error: " + xhr.responseText, 'Gagal');
            });
        }
    </script>
    <script nonce="{{ $cspNonce ?? '' }}" src="/js/responsive.js"></script>
</body>
</html>
