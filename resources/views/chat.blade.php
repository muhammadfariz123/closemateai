<!DOCTYPE html>
<html lang="id">
<head>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Chat Inbox - {{ config('app.name', 'PENAPICT App') }}</title>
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
            --bg-light: #f5f8fa;
            --card-bg: #ffffff;
            --border-color: #eff2f5;
            --text-dark: #181c32;
            --text-muted: #a1a5b7;
            --success: #50cd89;
            --danger: #f1416c;
            --danger-bg: #fff5f8;
            --warning: #ffc700;
            --warning-bg: #fff8dd;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background-color: var(--card-bg); display: flex; min-height: 100vh; color: var(--text-dark); overflow: hidden; }

        /* Sidebar */
        .sidebar { width: 260px; background-color: var(--sidebar-bg); display: flex; flex-direction: column; height: 100vh; position: fixed; left: 0; top: 0; transition: width 0.3s ease; overflow-x: hidden; z-index: 200; }
        .sidebar-header { padding: 20px 16px; display: flex; align-items: center; gap: 12px; transition: 0.3s ease; }
        .sidebar-logo-icon { min-width: 42px; width: 42px; height: 42px; flex-shrink: 0; background-color: rgba(255,255,255,0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 18px; }
        .sidebar-title { white-space: normal; flex: 1; min-width: 0; }
        .sidebar-title h2 { color: white; font-size: 14.5px; font-weight: 600; margin-bottom: 3px; line-height: 1.3; white-space: normal; word-break: break-word; overflow-wrap: break-word; }
        .sidebar-title p { color: var(--sidebar-text); font-size: 11.5px; line-height: 1.35; white-space: normal; word-break: break-word; overflow-wrap: break-word; margin: 0; }
        
        .nav-menu { flex: 1; overflow-y: auto; overflow-x: hidden; padding: 12px; }
        .nav-item { display: flex; align-items: center; gap: 12px; padding: 12px 16px; color: var(--sidebar-text); text-decoration: none; border-radius: 8px; font-size: 14px; font-weight: 500; margin-bottom: 4px; transition: 0.2s; white-space: nowrap; cursor: pointer; overflow: hidden; text-overflow: ellipsis; }
        .nav-item:hover { color: white; background-color: rgba(255,255,255,0.05); }
        .nav-item.active { background-color: var(--sidebar-active-bg); color: var(--sidebar-active-text); }
        .nav-item i { font-size: 16px; width: 20px; text-align: center; flex-shrink: 0; }
        .nav-item span { overflow: hidden; text-overflow: ellipsis; }

        /* Main Content */
        .main-content { margin-left: 260px; flex: 1; display: flex; flex-direction: column; transition: margin-left 0.3s ease; height: 100vh; }
        
        .topbar { display: flex; justify-content: space-between; align-items: center; padding: 16px 30px; background-color: white; border-bottom: 1px solid var(--border-color); }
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

        /* Chat Layout */
        .chat-container { display: flex; flex: 1; overflow: hidden; }
        
        /* Sidebar Chat */
        .chat-sidebar { width: 280px; border-right: 1px solid var(--border-color); display: flex; flex-direction: column; background: white; flex-shrink: 0; overflow-x: hidden; }
        .chat-search { padding: 16px; display: flex; gap: 8px; align-items: center; }
        .search-box { position: relative; flex: 1; }
        .search-box input { width: 100%; padding: 10px 10px 10px 36px; border: 1px solid var(--border-color); border-radius: 20px; font-size: 13px; outline: none; background: var(--bg-light); transition: 0.2s; }
        .search-box input:focus { border-color: var(--primary); background: white; }
        .search-box i { position: absolute; left: 14px; top: 12px; color: var(--text-muted); font-size: 13px; }
        .btn-icon { width: 36px; height: 36px; border: 1px solid var(--border-color); background: white; border-radius: 12px; display: flex; align-items: center; justify-content: center; color: var(--text-dark); cursor: pointer; flex-shrink: 0; transition: 0.2s; }
        .btn-icon:hover { background: var(--bg-light); }
        
        .chat-tabs-wrapper { background: var(--bg-light); padding: 4px; border-radius: 12px; display: flex; margin: 0 16px 16px 16px; }
        .chat-tab { flex: 1; text-align: center; font-size: 12px; font-weight: 600; padding: 8px; color: var(--text-muted); cursor: pointer; border-radius: 8px; }
        .chat-tab.active { background: white; color: var(--text-dark); box-shadow: 0 2px 4px rgba(0,0,0,0.02); }
        
        .chat-filters { padding: 0 16px 16px 16px; display: flex; gap: 8px; border-bottom: 1px solid var(--border-color); flex-wrap: wrap; }
        .filter-pill { padding: 6px 12px; border: 1px solid var(--border-color); border-radius: 20px; font-size: 11px; color: var(--text-muted); cursor: pointer; font-weight: 500; background: white; }
        .filter-pill.active { background: var(--primary); color: white; border-color: var(--primary); }
        
        .chat-list { flex: 1; overflow-y: auto; }
        .chat-item { padding: 16px; border-bottom: 1px solid var(--border-color); cursor: pointer; transition: 0.2s; }
        .chat-item:hover { background: var(--bg-light); }
        .chat-item.active { background: rgba(107, 92, 216, 0.05); border-left: 3px solid var(--primary); }
        .chat-item-header { display: flex; justify-content: space-between; margin-bottom: 4px; }
        .chat-item-title { font-weight: 600; font-size: 14px; color: var(--text-dark); }
        .chat-item-time { font-size: 11px; color: var(--text-muted); }
        .chat-item-subtitle { font-size: 11px; color: var(--text-muted); margin-bottom: 6px; }
        .chat-item-msg { font-size: 12px; color: var(--text-muted); margin-bottom: 10px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .chat-item-tags { display: flex; gap: 6px; flex-wrap: wrap; }
        .tag { padding: 4px 8px; border-radius: 12px; font-size: 10px; font-weight: 600; }
        .tag-danger { background: var(--danger-bg); color: var(--danger); }
        .tag-primary { background: rgba(107, 92, 216, 0.1); color: var(--primary); }
        .tag-light { background: var(--bg-light); color: var(--text-muted); }

        /* Main Chat */
        .chat-main { flex: 1; display: flex; flex-direction: column; background: #fcfcfc; min-width: 350px; }
        .chat-header { padding: 12px 16px; background: white; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .chat-header-user { display: flex; align-items: center; gap: 10px; }
        .chat-header-avatar { width: 36px; height: 36px; background: #e4e6ef; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 14px; color: var(--text-muted); }
        .chat-header-info h3 { font-size: 14px; font-weight: 600; margin-bottom: 2px; }
        .chat-header-info p { font-size: 11px; color: var(--text-muted); }
        .chat-header-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .btn-action { padding: 6px 10px; border-radius: 6px; font-size: 11px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 4px; border: none; white-space: nowrap; }
        .btn-outline { background: white; border: 1px solid var(--border-color); color: var(--text-dark); }
        .btn-outline:hover { background: var(--bg-light); }
        
        .takeover-toggle-container { display: flex; align-items: center; gap: 8px; margin-left: 8px; }
        .takeover-label { font-size: 12px; font-weight: 600; color: var(--primary); }
        
        /* Toggle Switch */
        .switch { position: relative; display: inline-block; width: 36px; height: 20px; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: .4s; border-radius: 20px; }
        .slider:before { position: absolute; content: ""; height: 16px; width: 16px; left: 2px; bottom: 2px; background-color: white; transition: .4s; border-radius: 50%; box-shadow: 0 2px 4px rgba(0,0,0,0.2); }
        input:checked + .slider { background-color: var(--primary); }
        input:checked + .slider:before { transform: translateX(16px); }
        
        .chat-banner { background: var(--danger-bg); padding: 10px 24px; color: var(--danger); font-size: 12px; font-weight: 500; display: flex; align-items: center; gap: 8px; border-bottom: 1px solid rgba(241, 65, 108, 0.1); }
        
        .chat-messages { flex: 1; overflow-y: auto; padding: 24px; display: flex; flex-direction: column; gap: 12px; }
        .bubble-wrapper { display: flex; flex-direction: column; max-width: 75%; }
        .bubble-wrapper.right { align-self: flex-end; align-items: flex-end; }
        .bubble-wrapper.left { align-self: flex-start; align-items: flex-start; }
        
        .bubble { padding: 12px 16px; border-radius: 12px; font-size: 13px; line-height: 1.6; position: relative; word-break: break-word; overflow-wrap: break-word; white-space: pre-wrap; }
        .bubble-right { background: var(--primary); color: white; border-bottom-right-radius: 4px; }
        .bubble-left { background: white; color: var(--text-dark); border: 1px solid var(--border-color); border-bottom-left-radius: 4px; box-shadow: 0 2px 4px rgba(0,0,0,0.02); }
        .bubble strong { font-weight: 700; color: inherit; }
        .bubble em { font-style: italic; color: inherit; }
        .bubble del { text-decoration: line-through; opacity: 0.8; }
        
        .bubble-time { font-size: 10px; color: var(--text-muted); margin-top: 4px; }
        .bubble-time.right { text-align: right; }
        
        .ai-badge { position: absolute; top: -10px; right: -8px; background: white; color: var(--primary); font-size: 9px; font-weight: 700; padding: 2px 6px; border-radius: 10px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }

        .chat-input-area { padding: 16px 24px; background: white; border-top: 1px solid var(--border-color); }
        .chat-input-box { display: flex; align-items: flex-end; gap: 12px; background: white; border: 1px solid var(--border-color); border-radius: 12px; padding: 12px 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.02); }
        .chat-input-box input { flex: 1; border: none; outline: none; font-size: 13px; padding: 8px 0; background: transparent; }
        .chat-input-actions { display: flex; gap: 12px; color: var(--text-muted); align-items: center; padding-bottom: 8px; }
        .chat-input-actions i { cursor: pointer; transition: 0.2s; font-size: 16px; }
        .chat-input-actions i:hover { color: var(--primary); }
        .btn-send { background: var(--primary); color: white; border: none; border-radius: 8px; width: 80px; height: 36px; font-size: 13px; font-weight: 600; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: 0.2s; }
        .btn-send:hover { background: #5a4bce; }

        /* Details Sidebar */
        .chat-details { width: 250px; border-left: 1px solid var(--border-color); background: white; padding: 16px; flex-shrink: 0; overflow-y: auto; }
        .details-header { margin-bottom: 20px; }
        .details-header h2 { font-size: 16px; font-weight: 600; color: var(--text-dark); margin-bottom: 4px; }
        .details-header p { font-size: 12px; color: var(--text-muted); }
        
        .client-card { border: 1px solid var(--border-color); border-radius: 12px; padding: 16px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.02); }
        .client-card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; }
        .client-name h3 { font-size: 15px; font-weight: 600; }
        .client-name p { font-size: 11px; color: var(--text-muted); margin-top: 2px; }
        
        .info-row { display: flex; gap: 12px; margin-bottom: 12px; }
        .info-icon { width: 20px; color: var(--text-muted); font-size: 13px; text-align: center; margin-top: 2px; }
        .info-content h4 { font-size: 11px; color: var(--text-muted); font-weight: 500; margin-bottom: 2px; }
        .info-content p { font-size: 13px; font-weight: 500; color: var(--text-dark); }
        
        .form-group { margin-bottom: 16px; }
        .form-label { font-size: 12px; font-weight: 600; color: var(--text-dark); margin-bottom: 8px; display: block; }
        .form-select { width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 8px; font-size: 13px; outline: none; appearance: none; background: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e") no-repeat right 12px center; background-size: 14px; }
        
        .tag-box { padding: 6px 12px; background: var(--danger-bg); color: var(--danger); font-size: 12px; font-weight: 600; border-radius: 6px; display: inline-block; margin-bottom: 20px; }
        
        .quick-notes textarea { width: 100%; height: 100px; padding: 12px; border: 1px solid var(--border-color); border-radius: 8px; font-size: 13px; outline: none; resize: none; }
        .note-hint { font-size: 10px; color: var(--text-muted); margin-top: 6px; }
        
        /* Toast Notification */
        .toast-container { position: fixed; bottom: 24px; right: 24px; z-index: 1000; }
        .toast { background: var(--text-dark); color: white; padding: 12px 24px; border-radius: 8px; font-size: 13px; font-weight: 500; display: flex; align-items: center; gap: 10px; box-shadow: 0 10px 20px rgba(0,0,0,0.1); margin-top: 10px; animation: slideIn 0.3s forwards; }
        .toast i { color: var(--success); font-size: 16px; }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeOut { from { transform: translateX(0); opacity: 1; } to { transform: translateX(100%); opacity: 0; } }
        @keyframes fadeOut { from { transform: translateX(0); opacity: 1; } to { transform: translateX(100%); opacity: 0; } }

        /* Responsive Breakpoints */
        @media (max-width: 1400px) {
            .chat-sidebar { width: 250px; }
            .chat-details { width: 220px; }
        }
        @media (max-width: 1200px) {
            .chat-header { flex-direction: column; align-items: flex-start; }
            .chat-header-actions { width: 100%; padding-top: 8px; border-top: 1px solid var(--border-color); margin-top: 4px; }
        }
        @media (max-width: 992px) {
            .chat-details { display: none; } /* Hide details on small screens */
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
                <h1>Live Chat Inbox</h1>
                <p>Percakapan WhatsApp real-time</p>
            </div>
            <div class="top-actions">
                <div class="status-pill">
                    <div class="status-dot"></div>
                    Memeriksa WhatsApp...
                </div>
                <div class="profile-wrapper">
                    <div class="user-profile">
                        <div class="avatar">{{ auth()->check() ? substr(auth()->user()->name, 0, 1) : 'W' }}</div>
                        <div class="user-info">
                            <h4>{{ auth()->check() ? auth()->user()->name : 'weddingvidgram' }} <i class="fa-solid fa-chevron-down"></i></h4>
                            <p>{{ $sharedPlanName ?? 'Pro Studio' }}</p>
                        </div>
                    </div>
                    <div class="profile-dropdown">
                        <div class="dropdown-header">{{ auth()->check() ? auth()->user()->name : 'weddingvidgram' }}</div>
                        <a href="/settings" class="dropdown-item"><i class="fa-regular fa-user"></i> Profile</a>
                        <a href="/logout" class="dropdown-item text-danger"><i class="fa-solid fa-arrow-right-from-bracket"></i> Logout</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Chat Container -->
        <div class="chat-container">
            <!-- Left Panel: Chat List -->
            <div class="chat-sidebar">
                <div class="chat-search">
                    <div class="search-box">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" id="chatSearchInput" placeholder="Cari nama atau pesan...">
                    </div>
                    <div class="btn-icon" id="btnRefreshChats" title="Sinkronkan Riwayat WhatsApp">
                        <i class="fa-solid fa-arrows-rotate"></i>
                    </div>
                </div>
                
                <div class="chat-tabs-wrapper">
                    <div class="chat-tab active" data-tab="semua">Semua Chat</div>
                    <div class="chat-tab" data-tab="saya">Chat Saya</div>
                    <div class="chat-tab" data-tab="belum">Belum<br>Dihandle</div>
                </div>
                
                <div class="chat-filters">
                    <div class="filter-pill active" data-filter="all">All</div>
                    <div class="filter-pill" data-filter="ai">AI Active</div>
                    <div class="filter-pill" data-filter="human">Human Takeover</div>
                    <div class="filter-pill" data-filter="unread">Unread</div>
                </div>
                
                <div class="chat-list" id="chatListContainer">
                    <div style="height: 100%; display: flex; align-items: center; justify-content: center; color: #a1a5b7; font-size: 13px; font-weight: 500;">
                        Belum ada percakapan masuk
                    </div>
                </div>
            </div>

            <!-- Middle Panel: Chat View -->
            <div class="chat-main">
                <div class="chat-header" id="chatHeader" style="width: 100%; display: none;">
                    <div class="chat-header-user">
                        <div class="chat-header-avatar">Be</div>
                        <div class="chat-header-info" style="flex: 1; min-width: 0;">
                            <h3 style="display: flex; align-items: center; gap: 8px;">
                                <span id="headerClientName">Bekti</span>
                                <i class="fa-solid fa-pen" style="color: var(--text-muted); cursor: pointer; font-size: 14px;" onclick="openEditModal()"></i>
                                <span id="headerTakeoverBadge" style="display: none; background: var(--danger); color: white; padding: 2px 8px; border-radius: 12px; font-size: 10px; font-weight: 700;">HUMAN TAKEOVER ACTIVE</span>
                                <i class="fa-solid fa-circle-info mobile-info-btn" style="color: var(--primary); cursor: pointer; font-size: 16px; margin-left: auto; display: none;" onclick="toggleMobileDetails()"></i>
                            </h3>
                            <p id="headerWaInfo" style="font-size: 11px; color: var(--text-muted); margin-bottom: 4px; display: none;">WA Name: - | -</p>
                            <p id="tagTakeoverStatus" style="color: var(--primary); font-weight: 500; background: var(--sidebar-active-bg); display: inline-block; padding: 2px 8px; border-radius: 12px; margin-top: 2px;">Belum Dihandle</p>
                        </div>
                    </div>
                    <div class="chat-header-actions">
                        <button class="btn-action" id="btnAmbilChat" onclick="takeChat()" style="background: var(--primary); color: white;"><i class="fa-regular fa-user"></i> Ambil Chat Ini</button>
                        
                        <div style="position: relative; display: inline-block;" id="handlerDropdownContainer">
                            <button class="btn-action btn-outline" id="btnPindahkanHandler" onclick="toggleHandlerDropdown()"><i class="fa-solid fa-share-nodes"></i> Pindahkan Handler</button>
                            <div id="handlerDropdown" style="display: none; position: absolute; top: 100%; right: 0; margin-top: 8px; background: white; border: 1px solid var(--border-color); border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); width: 220px; z-index: 100; padding: 8px 0;">
                                <div onclick="takeChat()" style="padding: 8px 16px; font-size: 13px; color: var(--text-color); cursor: pointer; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.background='rgba(0,0,0,0.03)'" onmouseout="this.style.background='transparent'">
                                    Ambil untuk saya
                                </div>
                                <div style="height: 1px; background: var(--border-color); margin: 4px 0;"></div>
                                <div style="padding: 8px 16px; font-size: 13px; color: var(--text-color); display: flex; justify-content: space-between; align-items: center; background: rgba(243, 244, 246, 0.5);">
                                    <span id="handlerDropdownName">{{ auth()->check() ? auth()->user()->business_name : 'Admin' }} (Owner)</span>
                                </div>
                                <div style="height: 1px; background: var(--border-color); margin: 4px 0;"></div>
                                <div onclick="releaseHandler()" style="padding: 8px 16px; font-size: 13px; color: var(--text-color); cursor: pointer; display: flex; align-items: center; gap: 8px;" onmouseover="this.style.background='rgba(0,0,0,0.03)'" onmouseout="this.style.background='transparent'">
                                    Lepas handler
                                </div>
                            </div>
                        </div>

                        <button class="btn-action btn-outline" style="color: #dc3545; border-color: rgba(220, 53, 69, 0.2);" onclick="clearChatHistory()"><i class="fa-solid fa-trash"></i> Reset & Hapus Chat</button>
                        
                        <div class="takeover-toggle-container">
                            <span class="takeover-label" id="takeoverText">Human Takeover</span>
                            <label class="switch">
                                <input type="checkbox" id="humanTakeoverToggle" checked onchange="toggleHumanTakeover()">
                                <span class="slider"></span>
                            </label>
                        </div>
                    </div>
                </div>
                
                <div class="chat-banner active" id="chatBannerActive" style="display: none; background: rgba(107, 92, 216, 0.1); color: var(--primary); border: 1px solid rgba(107, 92, 216, 0.2);">
                    <i class="fa-solid fa-robot"></i> AI Assistant sedang menangani percakapan ini
                </div>
                <div class="chat-banner" id="chatBanner" style="display: none;">
                    <i class="fa-solid fa-microphone-lines-slash"></i> AI di-PAUSE untuk chat ini – matikan toggle untuk mengaktifkan AI kembali
                </div>
                
                <div class="chat-messages" id="chatMessagesBox" style="display: flex; align-items: center; justify-content: center;">
                    <div style="color: #a1a5b7; font-size: 14px; font-weight: 500;">Belum ada percakapan masuk</div>
                </div>
                
                <div class="chat-input-area" id="chatInputArea" style="width: 100%; display: none;">
                    <div class="chat-input-box">
                        <div class="chat-input-actions" style="gap: 16px;">
                            <i class="fa-solid fa-paperclip"></i>
                            <i class="fa-solid fa-volume-high" id="btnToggleSound" title="Suara Notifikasi" style="cursor:pointer;"></i>
                            <span style="font-size: 12px; font-weight: 600; cursor: pointer;"><i class="fa-solid fa-bolt"></i> Quick Reply</span>
                        </div>
                        <input type="text" id="chatInputMessage" placeholder="Tulis pesan untuk klien... (Enter untuk kirim, Shift+Enter baris baru)">
                        <button class="btn-send"><i class="fa-regular fa-paper-plane" style="margin-right: 6px;"></i> Send Message</button>
                    </div>
                </div>
            </div>

            <!-- Right Panel: Lead Details -->
            <div class="chat-details" id="chatDetailsPanel">
                <div class="details-header" style="display: flex; justify-content: space-between; align-items: flex-start;">
                    <div>
                        <h2>Lead Details</h2>
                        <p>Informasi klien & catatan internal</p>
                    </div>
                    <button class="btn-icon mobile-close-details" style="display: none; border: none; background: transparent; cursor: pointer; font-size: 20px; color: var(--text-muted);" onclick="toggleMobileDetails()"><i class="fa-solid fa-circle-xmark"></i></button>
                </div>
                
                <div id="leadDetailsEmpty" style="height: 70%; display: flex; align-items: center; justify-content: center; color: #a1a5b7; font-size: 13px; font-weight: 500; text-align: center;">
                    Belum ada chat yang dipilih
                </div>
                
                <div id="leadDetailsContent" style="display: none;">
                    <div class="client-card">
                        <div class="client-card-header">
                            <div class="client-name">
                                <h3>Bekti</h3>
                                <p>WA Name: Bekti | 62895367938408</p>
                            </div>
                            <i class="fa-solid fa-pen" style="color: var(--text-muted); cursor: pointer; font-size: 14px;" onclick="openEditModal()"></i>
                        </div>
                        
                        <div class="info-row">
                            <div class="info-icon"><i class="fa-regular fa-calendar"></i></div>
                            <div class="info-content">
                                <h4>Event Date</h4>
                                <p>—</p>
                            </div>
                        </div>
                        <div class="info-row">
                            <div class="info-icon"><i class="fa-solid fa-phone"></i></div>
                            <div class="info-content">
                                <h4>Phone</h4>
                                <p>62895367938408</p>
                            </div>
                        </div>
                        <div class="info-row">
                            <div class="info-icon"><i class="fa-solid fa-wallet"></i></div>
                            <div class="info-content">
                                <h4>Estimated Budget</h4>
                                <p>—</p>
                            </div>
                        </div>
                        <div class="info-row">
                            <div class="info-icon"><i class="fa-solid fa-location-dot"></i></div>
                            <div class="info-content">
                                <h4>Location</h4>
                                <p>—</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Lead Status</label>
                        <select class="form-select" id="leadStatusSelect" onchange="updateLeadStatus(this.value)">
                            <option value="New Inquiry">New Inquiry</option>
                            <option value="Proposal Sent">Proposal Sent</option>
                            <option value="Follow Up">Follow Up</option>
                            <option value="Negosiasi">Negosiasi</option>
                            <option value="Done Follow-up 1">Done Follow-up 1</option>
                            <option value="Done Follow-up 2">Done Follow-up 2</option>
                            <option value="Booked">Booked</option>
                            <option value="Lost">Lost</option>
                        </select>
                    </div>
                    
                    <div class="tag-box" id="leadStatusBadge">New Inquiry</div>
                    
                    <div class="form-group quick-notes">
                        <label class="form-label">Quick Notes</label>
                        <textarea placeholder=""></textarea>
                        <div class="note-hint">Tersimpan saat kamu klik di luar kotak catatan</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    
    <!-- Edit Modal -->
    <div id="editContactModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 3000; align-items: center; justify-content: center;">
        <div style="background: white; width: 400px; border-radius: 12px; padding: 24px; box-shadow: 0 10px 30px rgba(0,0,0,0.1);">
            <div style="display: flex; justify-content: space-between; margin-bottom: 16px; align-items: center;">
                <h3 style="font-size: 16px; font-weight: 600;">Edit Kontak Klien</h3>
                <i class="fa-solid fa-xmark" style="cursor: pointer; color: var(--text-muted);" onclick="closeEditModal()"></i>
            </div>
            <p id="editModalWaName" style="font-size: 12px; color: var(--text-muted); margin-bottom: 16px;">WA Name: - | -</p>
            
            <div class="form-group" style="margin-bottom: 16px;">
                <label style="font-size: 12px; font-weight: 600; margin-bottom: 6px; display: block;">Nama Klien</label>
                <input type="text" id="editModalClientName" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 8px; outline: none; font-size: 13px;">
            </div>
            
            <div class="form-group" style="margin-bottom: 24px;">
                <label style="font-size: 12px; font-weight: 600; margin-bottom: 6px; display: block;">Catatan Ringkas / Tag (opsional)</label>
                <textarea id="editModalQuickNotes" style="width: 100%; height: 80px; padding: 10px; border: 1px solid var(--border-color); border-radius: 8px; outline: none; resize: none; font-size: 13px;" placeholder="Contoh: Gedung Balai Kartini"></textarea>
            </div>
            
            <div style="display: flex; justify-content: flex-end; gap: 12px;">
                <button onclick="closeEditModal()" style="padding: 8px 16px; border: none; background: transparent; color: var(--text-muted); font-weight: 600; cursor: pointer;">Batal</button>
                <button onclick="saveEditContact()" style="padding: 8px 16px; border: none; background: var(--primary); color: white; border-radius: 8px; font-weight: 600; cursor: pointer;">Simpan</button>
            </div>
        </div>
    </div>

    <div class="toast-container" id="toast-container"></div>

    
    
    <script nonce="{{ $cspNonce ?? '' }}">
        let activeChatId = null;
        let chatsData = [];
        let soundEnabled = true;
        let activeTab = 'semua';
        let activeFilter = 'all';
        let searchQuery = '';
        
        // Dummy Audio for notification (short tick)
        const notifSound = new Audio('https://assets.mixkit.co/active_storage/sfx/2869/2869-preview.mp3');

        // WhatsApp Text Formatter (Newline, Bold, Italic, Strikethrough, Code)
        function formatWhatsAppMessage(text) {
            if (!text) return '';
            
            // Normalize newline
            let s = String(text).replace(/\r\n/g, '\n').replace(/\r/g, '\n');
            
            // Escape HTML
            s = s.replace(/&/g, '&amp;')
                 .replace(/</g, '&lt;')
                 .replace(/>/g, '&gt;');
            
            // Code block ```code```
            s = s.replace(/```([\s\S]*?)```/g, function(match, code) {
                return '<pre style="background: rgba(0,0,0,0.15); padding: 6px 10px; border-radius: 6px; font-family: monospace; font-size: 12px; margin: 4px 0; overflow-x: auto; white-space: pre-wrap;"><code>' + code + '</code></pre>';
            });

            // Inline code `code`
            s = s.replace(/`([^`\n]+)`/g, '<code style="background: rgba(0,0,0,0.15); padding: 1px 5px; border-radius: 4px; font-family: monospace; font-size: 12px;">$1</code>');

            // WhatsApp Bold: *text*
            s = s.replace(/\*([^\*\n]+?)\*/g, '<strong>$1</strong>');

            // WhatsApp Italic: _text_
            s = s.replace(/_([^_\n]+?)_/g, '<em>$1</em>');

            // WhatsApp Strikethrough: ~text~
            s = s.replace(/~([^~\n]+?)~/g, '<del>$1</del>');

            // Convert newlines to <br>
            s = s.replace(/\n/g, '<br>');

            return s;
        }

        async function fetchChats() {
            try {
                let res = await fetch('/api/chats?_=' + new Date().getTime());
                let chats = await res.json();
                
                // Cek new messages to play sound
                if(chatsData.length > 0 && soundEnabled) {
                    let newMsgs = false;
                    for(let c of chats) {
                        let old = chatsData.find(o => o.id === c.id);
                        if(old && c.messages && c.messages.length > 0) {
                            let oldMsgId = (old.messages && old.messages.length > 0) ? old.messages[0].id : null;
                            if (c.messages[0].id !== oldMsgId && c.messages[0].sender !== 'admin') {
                                newMsgs = true;
                            }
                        } else if (!old && c.messages && c.messages.length > 0) {
                            newMsgs = true; // completely new chat
                        }
                    }
                    if(newMsgs) {
                        notifSound.play().catch(e=>console.log(e));
                    }
                }
                
                chatsData = chats;
                applyFiltersAndSearch();
                
                if(activeChatId) {
                    let stillExists = chats.find(c => c.id === activeChatId);
                    if(stillExists && stillExists.messages.length > 0) {
                        fetchActiveChatMessages(true);
                    }
                }
            } catch (e) { console.error(e); }
        }

        function applyFiltersAndSearch() {
            let filtered = chatsData;
            const businessName = "{{ auth()->check() ? auth()->user()->business_name : 'Admin' }}";
            
            // Search
            if(searchQuery) {
                let q = searchQuery.toLowerCase();
                filtered = filtered.filter(c => 
                    (c.client_name && c.client_name.toLowerCase().includes(q)) || 
                    (c.client_wa_number && c.client_wa_number.includes(q)) ||
                    (c.messages && c.messages.length > 0 && c.messages[0].message && c.messages[0].message.toLowerCase().includes(q))
                );
            }
            
            // Tabs: semua, saya, belum
            if(activeTab === 'saya') {
                filtered = filtered.filter(c => c.handled_by === businessName);
            } else if(activeTab === 'belum') {
                filtered = filtered.filter(c => !c.handled_by);
            }
            
            // Pills: all, ai, human, unread
            if(activeFilter === 'ai') {
                filtered = filtered.filter(c => !c.is_human_takeover);
            } else if(activeFilter === 'human') {
                filtered = filtered.filter(c => c.is_human_takeover);
            } else if(activeFilter === 'unread') {
                // Dummy unread logic: ai replies == 0
                filtered = filtered.filter(c => c.ai_reply_count == 0);
            }
            
            renderChatList(filtered);
        }

        function renderChatList(chats) {
            const container = document.getElementById('chatListContainer');
            if (chats.length === 0) {
                container.innerHTML = '<div style="height: 100%; display: flex; align-items: center; justify-content: center; color: #a1a5b7; font-size: 13px; font-weight: 500;">Belum ada percakapan masuk</div>';
                
                const msgBox = document.getElementById('chatMessagesBox');
                if (msgBox && !activeChatId) {
                    msgBox.innerHTML = '<div style="height: 100%; display: flex; align-items: center; justify-content: center; color: #a1a5b7; font-size: 14px; font-weight: 500;">Belum ada percakapan masuk</div>';
                }
                return;
            }
            
            let html = '';
            chats.forEach(chat => {
                let rawMsg = chat.messages && chat.messages.length > 0 ? chat.messages[0].message : 'Tidak ada pesan';
                let cleanPreview = rawMsg.replace(/[\*_~`]/g, '').replace(/\r?\n+/g, ' ').trim();
                let time = chat.updated_at ? window.formatIdTime24(chat.updated_at) : '';
                let isActive = (chat.uuid || chat.id) == activeChatId ? 'active' : '';
                let tagColor = chat.is_human_takeover ? 'tag-danger' : 'tag-primary';
                let tagText = chat.is_human_takeover ? 'HUMAN TAKEOVER' : 'AI Active';
                let name = chat.client_name || chat.client_wa_number || '-';
                
                let statusTag = '';
                if (chat.handled_by) {
                    statusTag = `<div class="tag" style="background: rgba(107, 92, 216, 0.1); color: var(--primary); border: 1px solid rgba(107, 92, 216, 0.2);"><div style="width:6px; height:6px; border-radius:50%; background:var(--primary); display:inline-block; margin-right:4px;"></div> ${window.escapeHtml(chat.handled_by)}</div>`;
                } else {
                    statusTag = `<div class="tag tag-light">${window.escapeHtml(chat.status || 'Belum Dihandle')}</div>`;
                }

                const chatIdentifier = window.escapeHtml(String(chat.uuid || chat.id));
                html += `
                    <div class="chat-item ${isActive}" data-id="${chatIdentifier}" onclick="openChat('${chatIdentifier}')">
                        <div class="chat-item-header">
                            <div class="chat-item-title">${window.escapeHtml(name)}</div>
                            <div class="chat-item-time">${window.escapeHtml(time)}</div>
                        </div>
                        <div class="chat-item-subtitle">${window.escapeHtml(chat.client_wa_number || '-')}</div>
                        <div class="chat-item-msg">${window.escapeHtml(cleanPreview.substring(0, 48))}${cleanPreview.length > 48 ? '...' : ''}</div>
                        <div class="chat-item-tags">
                            <div class="tag ${tagColor}">${tagText}</div>
                            ${statusTag}
                        </div>
                    </div>
                `;
            });
            container.innerHTML = html;
        }

        async function openChat(id) {
            activeChatId = id;
            applyFiltersAndSearch(); // update active class
            await fetchActiveChatMessages(false);
        }

        async function fetchActiveChatMessages(silent = false) {
            if(!activeChatId) return;
            try {
                let res = await fetch(`/api/chats/${activeChatId}`);
                let data = await res.json();
                
                // Show UI elements
                document.getElementById('chatHeader').style.display = 'flex';
                document.getElementById('chatInputArea').style.display = 'block';
                let msgBoxElem = document.getElementById('chatMessagesBox');
                msgBoxElem.style.display = 'flex';
                msgBoxElem.style.alignItems = 'stretch';
                msgBoxElem.style.justifyContent = 'flex-start';
                document.getElementById('leadDetailsEmpty').style.display = 'none';
                document.getElementById('leadDetailsContent').style.display = 'block';

                // Update Header
                let name = data.chat.client_name || data.chat.client_wa_number;
                document.getElementById('headerClientName').innerText = name;
                document.querySelector('.chat-header-avatar').innerText = name.substring(0, 2).toUpperCase();
                
                let waInfoP = document.getElementById('headerWaInfo');
                if(waInfoP) {
                    waInfoP.innerText = `WA Name: ${data.chat.client_name || '-'} | ${data.chat.client_wa_number}`;
                    if(window.innerWidth <= 992) waInfoP.style.display = 'block';
                }
                
                let infoBtn = document.querySelector('.mobile-info-btn');
                if(infoBtn && window.innerWidth <= 992) infoBtn.style.display = 'inline-block';
                
                // Update details panel
                document.querySelector('.client-name h3').innerText = name;
                document.querySelector('.client-name p').innerText = `WA Name: ${name} | ${data.chat.client_wa_number}`;
                document.querySelectorAll('.info-row .info-content p')[1].innerText = data.chat.client_wa_number;
                
                // Quick Notes UI update
                let qn = document.querySelector('.quick-notes textarea');
                if(qn && document.activeElement !== qn) qn.value = data.chat.quick_notes || '';
                
                // Update Takeover UI & AI Label
                const toggle = document.getElementById('humanTakeoverToggle');
                if(toggle && !silent) {
                    toggle.checked = data.chat.is_human_takeover == 1;
                    updateTakeoverUI(data.chat.is_human_takeover == 1, false);
                }
                
                // Update Handler UI
                let btnAmbil = document.getElementById('btnAmbilChat');
                let tagTakeoverStatus = document.getElementById('tagTakeoverStatus');
                let handlerDropdownName = document.getElementById('handlerDropdownName');
                
                if (data.chat.handled_by) {
                    btnAmbil.style.display = 'none';
                    tagTakeoverStatus.innerHTML = `<div style="width:6px; height:6px; border-radius:50%; background:var(--primary); display:inline-block; margin-right:4px;"></div> ${window.escapeHtml(data.chat.handled_by)}`;
                    if(handlerDropdownName) {
                        handlerDropdownName.innerHTML = `${window.escapeHtml(data.chat.handled_by)} <span style="color:var(--primary); font-size:12px; float:right;"><i class="fa-solid fa-check"></i></span>`;
                    }
                } else {
                    btnAmbil.style.display = 'inline-flex';
                    tagTakeoverStatus.innerText = data.chat.status || 'New Inquiry';
                    const bname = "{{ auth()->check() ? auth()->user()->business_name : 'Admin' }}";
                    if(handlerDropdownName) {
                        handlerDropdownName.innerHTML = `${window.escapeHtml(bname)} (Owner)`;
                    }
                }

                // Update Status UI
                let statusSelect = document.getElementById('leadStatusSelect');
                let statusBadge = document.getElementById('leadStatusBadge');
                if (statusSelect && !silent) statusSelect.value = data.chat.status || 'New Inquiry';
                if (statusBadge) statusBadge.innerText = data.chat.status || 'New Inquiry';

                // Render Messages
                const msgBox = document.getElementById('chatMessagesBox');
                let html = '';
                data.messages.forEach(msg => {
                    let isRight = msg.sender === 'admin' || msg.sender === 'ai';
                    let time = window.formatIdTime24(msg.created_at);
                    let badge = msg.sender === 'ai' ? '<div class="ai-badge">AI</div>' : '';
                    let bgColor = msg.sender === 'admin' ? '#4a3da8' : 'var(--primary)'; // slightly different for human
                    
                    let formattedMsg = formatWhatsAppMessage(msg.message);
                    
                    if (isRight) {
                        html += `
                            <div class="bubble-wrapper right">
                                <div class="bubble bubble-right" style="background: ${bgColor};">
                                    ${badge}
                                    ${formattedMsg}
                                </div>
                                <div class="bubble-time right">${time}</div>
                            </div>
                        `;
                    } else {
                        html += `
                            <div class="bubble-wrapper left">
                                <div class="bubble bubble-left">
                                    ${formattedMsg}
                                </div>
                                <div class="bubble-time">${time}</div>
                            </div>
                        `;
                    }
                });
                msgBox.innerHTML = html;
                
                if(!silent) {
                    msgBox.scrollTop = msgBox.scrollHeight;
                } else {
                    // Only scroll down if already near bottom
                    if (msgBox.scrollHeight - msgBox.scrollTop - msgBox.clientHeight < 100) {
                        msgBox.scrollTop = msgBox.scrollHeight;
                    }
                }
            } catch(e) { console.error(e); }
        }

        async function toggleHumanTakeover() {
            if(!activeChatId) return;
            const toggle = document.getElementById('humanTakeoverToggle');
            const isTakeover = toggle.checked;
            
            try {
                let res = await fetch(`/api/chats/${activeChatId}/takeover`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({ is_takeover: isTakeover })
                });
                let data = await res.json();
                if(data.success) {
                    updateTakeoverUI(isTakeover, true);
                    const aiLabel = document.getElementById('aiActivityLabel');
                    if(aiLabel) aiLabel.style.display = isTakeover ? 'none' : 'flex';
                    
                    if(window.logSysActivity) {
                        let name = "Klien";
                        let chat = chatsData.find(c => c.id === activeChatId);
                        if(chat) name = chat.client_name || chat.client_wa_number;
                        const logActor = @json(auth()->check() ? auth()->user()->name : ($sharedBusinessName ?? 'PENAPICT'));
                        if(isTakeover) {
                            window.logSysActivity('Takeover', logActor, 'Mengaktifkan Human Takeover', name, 'fa-wrench', 'orange');
                        } else {
                            window.logSysActivity('Takeover', logActor, 'Mengaktifkan kembali AI', name, 'fa-robot', 'purple');
                        }
                    }
                    
                    fetchChats(); // refresh list
                }
            } catch(e) { console.error(e); }
        }

        async function clearChatHistory() {
            if(!activeChatId) return;
            const ok = await window.confirmModal({
                title: 'Reset Riwayat Chat',
                message: 'Yakin ingin mereset dan menghapus seluruh riwayat chat ini? (Gunakan hanya untuk testing/simulasi)',
                confirmText: 'Ya, Reset',
                danger: true
            });
            if(!ok) return;
            
            try {
                let res = await fetch(`/api/chats/${activeChatId}/clear-history`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
                });
                let data = await res.json();
                if(data.success) {
                    showToast(data.message, 'fa-check-circle');
                    fetchActiveChatMessages(false);
                    fetchChats(); // refresh list
                }
            } catch(e) { console.error(e); }
        }

        async function sendAdminMessage() {
            if(!activeChatId) return;
            const input = document.getElementById('chatInputMessage');
            const text = input.value.trim();
            if(!text) return;
            
            input.value = '';
            input.disabled = true;
            
            // Optimistic UI
            const msgBox = document.getElementById('chatMessagesBox');
            let time = window.formatIdTime24(new Date());
            let formattedOpt = formatWhatsAppMessage(text);
            msgBox.innerHTML += `
                <div class="bubble-wrapper right" style="opacity: 0.7;">
                    <div class="bubble bubble-right" style="background: #4a3da8;">
                        ${formattedOpt}
                    </div>
                    <div class="bubble-time right">${time} (Sending...)</div>
                </div>
            `;
            msgBox.scrollTop = msgBox.scrollHeight;
            
            try {
                let res = await fetch(`/api/chats/${activeChatId}/send`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({ message: text })
                });
                
                if(window.logSysActivity) {
                    let chat = chatsData.find(c => c.id === activeChatId);
                    let name = chat ? (chat.client_name || chat.client_wa_number) : "Klien";
                    const logActor = @json(auth()->check() ? auth()->user()->name : ($sharedBusinessName ?? 'PENAPICT'));
                    window.logSysActivity('Balasan Admin', logActor, 'Admin membalas ' + name, text.substring(0, 30) + (text.length > 30 ? '...' : ''), 'fa-user-tie', 'green');
                }
                
                await fetchActiveChatMessages(false);
                fetchChats();
            } catch(e) { 
                console.error(e); 
                showToast('Gagal mengirim pesan', 'fa-times-circle');
            } finally {
                input.disabled = false;
                input.focus();
            }
        }

        // EDIT MODAL LOGIC
        function openEditModal() {
            if(!activeChatId) return;
            let chat = chatsData.find(c => c.id === activeChatId);
            if(!chat) return;
            
            document.getElementById('editModalWaName').innerText = `WA Name: ${chat.client_name || '-'} | ${chat.client_wa_number}`;
            document.getElementById('editModalClientName').value = chat.client_name || '';
            document.getElementById('editModalQuickNotes').value = chat.quick_notes || '';
            document.getElementById('editContactModal').style.display = 'flex';
        }
        function closeEditModal() {
            document.getElementById('editContactModal').style.display = 'none';
        }
        async function saveEditContact() {
            if(!activeChatId) return;
            const name = document.getElementById('editModalClientName').value;
            const notes = document.getElementById('editModalQuickNotes').value;
            
            try {
                let res = await fetch(`/api/chats/${activeChatId}/edit`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({ client_name: name, quick_notes: notes })
                });
                let data = await res.json();
                if(data.success) {
                    showToast('Kontak klien berhasil diperbarui', 'fa-check-circle');
                    closeEditModal();
                    fetchActiveChatMessages(false);
                    fetchChats();
                }
            } catch (e) {
                console.error(e);
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            // Check for id in URL
            const urlParams = new URLSearchParams(window.location.search);
            const chatIdParam = urlParams.get('id');
            if(chatIdParam) {
                openChat(parseInt(chatIdParam));
                // Optionally remove it from URL so refreshing doesn't keep it forever
                window.history.replaceState({}, document.title, window.location.pathname);
            }
            
            fetchChats();
            setInterval(() => {
                fetchChats();
            }, 5000); // refresh every 5s
            
            const btnSend = document.querySelector('.btn-send');
            const input = document.getElementById('chatInputMessage');
            if(btnSend && input) {
                btnSend.onclick = sendAdminMessage;
                input.addEventListener('keypress', function (e) {
                    if (e.key === 'Enter' && !e.shiftKey) {
                        e.preventDefault();
                        sendAdminMessage();
                    }
                });
            }
            
            // Search Event
            const searchInput = document.getElementById('chatSearchInput');
            if(searchInput) {
                searchInput.addEventListener('input', (e) => {
                    searchQuery = e.target.value;
                    applyFiltersAndSearch();
                });
            }
            
            // Refresh Event
            const btnRefresh = document.getElementById('btnRefreshChats');
            if(btnRefresh) {
                btnRefresh.addEventListener('click', async () => {
                    btnRefresh.style.opacity = '0.5';
                    await fetchChats();
                    btnRefresh.style.opacity = '1';
                    showToast('Sinkronisasi riwayat WhatsApp berhasil', 'fa-check-circle');
                });
            }
            
            // Sound Event
            const btnSound = document.getElementById('btnToggleSound');
            if(btnSound) {
                const isSoundEnabled = localStorage.getItem('closemate_sound_enabled') !== 'false';
                if (!isSoundEnabled) {
                    btnSound.classList.remove('fa-volume-high');
                    btnSound.classList.add('fa-volume-xmark');
                    btnSound.style.color = 'var(--text-muted)';
                    btnSound.setAttribute('title', 'Suara Notifikasi: Tidak Aktif');
                    soundEnabled = false;
                } else {
                    btnSound.setAttribute('title', 'Suara Notifikasi: Aktif');
                    soundEnabled = true;
                }

                btnSound.addEventListener('click', () => {
                    soundEnabled = !soundEnabled;
                    localStorage.setItem('closemate_sound_enabled', soundEnabled ? 'true' : 'false');
                    
                    if(soundEnabled) {
                        btnSound.classList.replace('fa-volume-xmark', 'fa-volume-high');
                        btnSound.style.color = '';
                        btnSound.setAttribute('title', 'Suara Notifikasi: Aktif');
                        playNotificationSound();
                        showToast('Suara notifikasi: Aktif', 'fa-volume-high');
                    } else {
                        btnSound.classList.replace('fa-volume-high', 'fa-volume-xmark');
                        btnSound.style.color = 'var(--text-muted)';
                        btnSound.setAttribute('title', 'Suara Notifikasi: Tidak Aktif');
                        showToast('Suara notifikasi: Tidak Aktif', 'fa-volume-xmark');
                    }
                });
            }
            
            // Tabs Event
            document.querySelectorAll('.chat-tab').forEach(el => {
                el.addEventListener('click', () => {
                    document.querySelectorAll('.chat-tab').forEach(t => t.classList.remove('active'));
                    el.classList.add('active');
                    activeTab = el.getAttribute('data-tab');
                    applyFiltersAndSearch();
                });
            });
            
            // Pills Event
            document.querySelectorAll('.filter-pill').forEach(el => {
                el.addEventListener('click', () => {
                    document.querySelectorAll('.filter-pill').forEach(p => p.classList.remove('active'));
                    el.classList.add('active');
                    activeFilter = el.getAttribute('data-filter');
                    applyFiltersAndSearch();
                });
            });
            
            // Quick Notes auto save on blur
            const qn = document.querySelector('.quick-notes textarea');
            if(qn) {
                qn.addEventListener('blur', async () => {
                    if(!activeChatId) return;
                    let val = qn.value;
                    try {
                        let chat = chatsData.find(c => c.id === activeChatId);
                        let name = chat ? chat.client_name : '';
                        await fetch(`/api/chats/${activeChatId}/edit`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                            body: JSON.stringify({ quick_notes: val, client_name: name })
                        });
                        showToast('Catatan disimpan', 'fa-check-circle');
                        fetchChats();
                    } catch(e) {}
                });
            }
        });
        
        function updateTakeoverUI(isTakeover, showToastAlert = false) {
            const banner = document.getElementById('chatBanner');
            const bannerActive = document.getElementById('chatBannerActive');
            const tag = document.getElementById('tagTakeoverStatus');
            const label = document.getElementById('takeoverText');
            const headerBadge = document.getElementById('headerTakeoverBadge');
            
            if(isTakeover) {
                if(banner) banner.style.display = 'flex';
                if(bannerActive) bannerActive.style.display = 'none';
                if(tag) {
                    tag.className = 'tag tag-danger';
                    tag.innerText = 'HUMAN TAKEOVER';
                }
                if(label) label.style.color = 'var(--danger)';
                if(headerBadge && window.innerWidth <= 992) headerBadge.style.display = 'inline-block';
                if(showToastAlert) showToast('Mode Human Takeover Aktif. AI dihentikan.', 'fa-user-shield');
            } else {
                if(banner) banner.style.display = 'none';
                if(bannerActive) bannerActive.style.display = 'flex';
                if(tag) {
                    tag.className = 'tag tag-primary';
                    tag.innerText = 'AI Active';
                }
                if(label) label.style.color = 'var(--text-muted)';
                if(headerBadge) headerBadge.style.display = 'none';
                if(showToastAlert) showToast('AI kembali aktif', 'fa-robot');
            }
        }
        function showToast(message, iconClass = 'fa-check-circle') {
            const container = document.getElementById('toast-container');
            if(!container) return;
            const toast = document.createElement('div');
            toast.className = 'toast';
            toast.innerHTML = `<i class="fa-solid ${iconClass}"></i> ${message}`;
            container.appendChild(toast);
            setTimeout(() => {
                toast.style.animation = 'fadeOut 0.3s forwards';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        async function takeChat() {
            if(!activeChatId) return;
            const businessName = "{{ auth()->check() ? auth()->user()->business_name : 'Admin' }}";
            try {
                let res = await fetch(`/api/chats/${activeChatId}/handler`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({ handler: businessName })
                });
                showToast(`Chat dihandle oleh ${businessName}`, 'fa-check-circle');
                
                if(window.logSysActivity) {
                    let chat = chatsData.find(c => c.id === activeChatId);
                    let name = chat ? (chat.client_name || chat.client_wa_number) : "Klien";
                    const logActor = @json(auth()->check() ? auth()->user()->name : ($sharedBusinessName ?? 'PENAPICT'));
                    window.logSysActivity('Handler', logActor, 'Mengambil handler chat ' + name, 'Handler: ' + businessName, 'fa-user-plus', 'grey');
                }
                
                await fetchActiveChatMessages(true);
                fetchChats();
            } catch (e) {
                console.error(e);
            }
        }

        function toggleHandlerDropdown() {
            let dropdown = document.getElementById('handlerDropdown');
            if (dropdown.style.display === 'none') {
                dropdown.style.display = 'block';
            } else {
                dropdown.style.display = 'none';
            }
        }

        async function releaseHandler() {
            if(!activeChatId) return;
            document.getElementById('handlerDropdown').style.display = 'none';
            try {
                let res = await fetch(`/api/chats/${activeChatId}/handler`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({ handler: null })
                });
                showToast('Chat dilepas', 'fa-check-circle');
                
                if(window.logSysActivity) {
                    let chat = chatsData.find(c => c.id === activeChatId);
                    let name = chat ? (chat.client_name || chat.client_wa_number) : "Klien";
                    const logActor = @json(auth()->check() ? auth()->user()->name : ($sharedBusinessName ?? 'PENAPICT'));
                    window.logSysActivity('Handler', logActor, 'Melepas handler chat ' + name, 'Chat kembali tanpa handler', 'fa-user-minus', 'grey');
                }
                
                await fetchActiveChatMessages(true);
                fetchChats();
            } catch (e) {
                console.error(e);
            }
        }

        // Close dropdown when clicking outside
        document.addEventListener('click', function(event) {
            let container = document.getElementById('handlerDropdownContainer');
            let dropdown = document.getElementById('handlerDropdown');
            if (container && dropdown && dropdown.style.display === 'block') {
                if (!container.contains(event.target)) {
                    dropdown.style.display = 'none';
                }
            }
        });

        function toggleMobileDetails() {
            let details = document.getElementById('chatDetailsPanel');
            if (details) {
                details.classList.toggle('open');
            }
        }

        async function updateLeadStatus(status) {
            if(!activeChatId) return;
            try {
                let res = await fetch(`/api/chats/${activeChatId}/edit`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({ status: status })
                });
                document.getElementById('leadStatusBadge').innerText = status;
                showToast('Status disimpan', 'fa-check-circle');
                fetchChats();
            } catch(e) {}
        }
        function playNotificationSound() {
            try {
                const AudioContext = window.AudioContext || window.webkitAudioContext;
                if (!AudioContext) return;
                const ctx = new AudioContext();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                
                osc.type = 'sine';
                // Play a bright "ting" sound
                osc.frequency.setValueAtTime(1200, ctx.currentTime); 
                osc.frequency.exponentialRampToValueAtTime(600, ctx.currentTime + 0.2);
                
                gain.gain.setValueAtTime(0, ctx.currentTime);
                gain.gain.linearRampToValueAtTime(0.3, ctx.currentTime + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.5);
                
                osc.connect(gain);
                gain.connect(ctx.destination);
                
                osc.start();
                osc.stop(ctx.currentTime + 0.5);
            } catch(e) {}
        }
    </script>

    <script nonce="{{ $cspNonce ?? '' }}" src="/js/activity-logger.js"></script>
    <script nonce="{{ $cspNonce ?? '' }}" src="/js/responsive.js"></script>
</body>
</html>
