@php
    $currentUser = auth()->user();
    $role = $currentUser ? $currentUser->getNormalizedRole() : 'karyawan';
    $isOwner = ($role === 'owner');
    $isAdminCs = ($role === 'admin_cs');
    $isProduction = ($role === 'production');
    $isFinance = ($role === 'finance');
@endphp
<div class="nav-menu">
    @if($isProduction)
        <a href="/stock?tab=dashboard" class="nav-item {{ request()->is('stock*') && (request()->get('tab') === 'dashboard' || !request()->has('tab')) ? 'active' : '' }}"><i class="fa-solid fa-chart-line"></i> <span>Dashboard Produksi</span></a>
        <a href="/booking" class="nav-item {{ request()->is('booking') ? 'active' : '' }}"><i class="fa-regular fa-calendar-check"></i> <span>Jadwal &amp; Detail Acara</span></a>
        <a href="/stock?tab=items" class="nav-item {{ request()->is('stock*') && request()->get('tab') === 'items' ? 'active' : '' }}"><i class="fa-solid fa-boxes-stacked"></i> <span>Ketersediaan Barang</span></a>
        <a href="/stock?tab=opname" class="nav-item {{ request()->is('stock*') && request()->get('tab') === 'opname' ? 'active' : '' }}"><i class="fa-solid fa-clipboard-check"></i> <span>Stock Opname</span></a>
        <a href="/stock?tab=purchases" class="nav-item {{ request()->is('stock*') && request()->get('tab') === 'purchases' ? 'active' : '' }}"><i class="fa-solid fa-receipt"></i> <span>Transaksi Pembelian</span></a>
        <a href="/production" class="nav-item {{ request()->is('production') ? 'active' : '' }}"><i class="fa-solid fa-list-check"></i> <span>Progres Produksi</span></a>
        <a href="/hris" target="_blank" class="nav-item {{ request()->is('hris*') ? 'active' : '' }}"><i class="fa-solid fa-mobile-screen-button"></i> <span>HRIS Mobile App</span> <span style="margin-left: auto; font-size: 9px; background: rgba(255,255,255,0.18); color: #fff; padding: 1px 6px; border-radius: 10px;">APP</span></a>
        <a href="/activity" class="nav-item {{ request()->is('activity') ? 'active' : '' }}"><i class="fa-solid fa-clock-rotate-left"></i> <span>Riwayat Aktivitas</span></a>
    @elseif($isFinance)
        <a href="/dashboard" class="nav-item {{ request()->is('dashboard') ? 'active' : '' }}"><i class="fa-solid fa-border-all"></i> <span>Ringkasan Keuangan</span></a>
        <a href="/leads" class="nav-item {{ request()->is('leads') ? 'active' : '' }}"><i class="fa-solid fa-users"></i> <span>Leads CRM</span></a>
        <a href="/booking" class="nav-item {{ request()->is('booking') ? 'active' : '' }}"><i class="fa-regular fa-calendar-check"></i> <span>Booking &amp; Pembayaran</span></a>
        <a href="/invoice" class="nav-item {{ request()->is('invoice*') || request()->is('invoices*') ? 'active' : '' }}"><i class="fa-solid fa-file-invoice"></i> <span>Invoice Generator</span></a>
        <a href="/quotations" class="nav-item {{ request()->is('quotation*') ? 'active' : '' }}"><i class="fa-solid fa-file-contract"></i> <span>Quotation (Lihat)</span></a>
        <a href="/finance" class="nav-item {{ request()->is('finance') ? 'active' : '' }}"><i class="fa-solid fa-chart-pie"></i> <span>Laporan Keuangan</span></a>
        <a href="/stock?tab=balance" class="nav-item {{ request()->is('stock*') ? 'active' : '' }}"><i class="fa-solid fa-wallet"></i> <span>Verifikasi Pembelian &amp; Saldo</span></a>
        <a href="/hris" target="_blank" class="nav-item {{ request()->is('hris*') ? 'active' : '' }}"><i class="fa-solid fa-mobile-screen-button"></i> <span>HRIS &amp; Payroll</span> <span style="margin-left: auto; font-size: 9px; background: rgba(255,255,255,0.18); color: #fff; padding: 1px 6px; border-radius: 10px;">APP</span></a>
        <a href="/activity" class="nav-item {{ request()->is('activity') ? 'active' : '' }}"><i class="fa-solid fa-clock-rotate-left"></i> <span>Aktivitas Keuangan</span></a>
        <div style="margin-top: 30px;"></div>
        <a href="/settings" class="nav-item {{ request()->is('settings') ? 'active' : '' }}"><i class="fa-solid fa-building-columns"></i> <span>Rekening Studio</span></a>
    @elseif($isAdminCs)
        <a href="/dashboard" class="nav-item {{ request()->is('dashboard') ? 'active' : '' }}"><i class="fa-solid fa-border-all"></i> <span>Dashboard &amp; WA Status</span></a>
        <a href="/chat" class="nav-item {{ request()->is('chat') ? 'active' : '' }}"><i class="fa-solid fa-message"></i> <span>Live Chat Inbox</span></a>
        <a href="/knowledge" class="nav-item {{ request()->is('knowledge') ? 'active' : '' }}"><i class="fa-solid fa-book"></i> <span>FAQ Pengetahuan</span></a>
        <a href="/leads" class="nav-item {{ request()->is('leads') ? 'active' : '' }}"><i class="fa-solid fa-users"></i> <span>Leads CRM</span></a>
        <a href="/followup" class="nav-item {{ request()->is('followup') ? 'active' : '' }}"><i class="fa-solid fa-clock-rotate-left"></i> <span>Follow-Up Otomatis</span></a>
        <a href="/booking" class="nav-item {{ request()->is('booking') ? 'active' : '' }}"><i class="fa-regular fa-calendar-check"></i> <span>Booking &amp; Operasional</span></a>
        <a href="/invoice" class="nav-item {{ request()->is('invoice*') || request()->is('invoices*') ? 'active' : '' }}"><i class="fa-solid fa-file-invoice"></i> <span>Invoice Generator</span></a>
        <a href="/quotations" class="nav-item {{ request()->is('quotation*') ? 'active' : '' }}"><i class="fa-solid fa-file-contract"></i> <span>Quotation Generator</span></a>
        <a href="/production" class="nav-item {{ request()->is('production') ? 'active' : '' }}"><i class="fa-solid fa-list-check"></i> <span>Progres Produksi</span></a>
        <a href="/hris" target="_blank" class="nav-item {{ request()->is('hris*') ? 'active' : '' }}"><i class="fa-solid fa-mobile-screen-button"></i> <span>HRIS Mobile App</span> <span style="margin-left: auto; font-size: 9px; background: rgba(255,255,255,0.18); color: #fff; padding: 1px 6px; border-radius: 10px;">APP</span></a>
        <a href="/activity" class="nav-item {{ request()->is('activity') ? 'active' : '' }}"><i class="fa-solid fa-clock-rotate-left"></i> <span>Riwayat Aktivitas</span></a>
    @else
        <a href="/dashboard" class="nav-item {{ request()->is('dashboard') ? 'active' : '' }}"><i class="fa-solid fa-border-all"></i> <span>Dashboard &amp; WA Status</span></a>
        <a href="/chat" class="nav-item {{ request()->is('chat') ? 'active' : '' }}"><i class="fa-solid fa-message"></i> <span>Live Chat Inbox</span></a>
        <a href="/knowledge" class="nav-item {{ request()->is('knowledge') ? 'active' : '' }}"><i class="fa-solid fa-book"></i> <span>Knowledge Base</span></a>
        <a href="/leads" class="nav-item {{ request()->is('leads') ? 'active' : '' }}"><i class="fa-solid fa-users"></i> <span>Leads CRM</span></a>
        <a href="/followup" class="nav-item {{ request()->is('followup') ? 'active' : '' }}"><i class="fa-solid fa-clock-rotate-left"></i> <span>Follow-Up Otomatis</span></a>
        <a href="/booking" class="nav-item {{ request()->is('booking') ? 'active' : '' }}"><i class="fa-regular fa-calendar-check"></i> <span>Booking &amp; Operasional</span></a>
        <a href="/invoice" class="nav-item {{ request()->is('invoice*') || request()->is('invoices*') ? 'active' : '' }}"><i class="fa-solid fa-file-invoice"></i> <span>Invoice Generator</span></a>
        <a href="/quotations" class="nav-item {{ request()->is('quotation*') ? 'active' : '' }}"><i class="fa-solid fa-file-contract"></i> <span>Quotation Generator</span></a>
        <a href="/finance" class="nav-item {{ request()->is('finance') ? 'active' : '' }}"><i class="fa-solid fa-chart-pie"></i> <span>Laporan Keuangan</span></a>
        <a href="/production" class="nav-item {{ request()->is('production') ? 'active' : '' }}"><i class="fa-solid fa-list-check"></i> <span>Progres Produksi</span></a>
        <a href="/stock" class="nav-item {{ request()->is('stock*') ? 'active' : '' }}"><i class="fa-solid fa-clipboard-check"></i> <span>Stock Opname &amp; Inventaris</span></a>
        <a href="/team" class="nav-item {{ request()->is('team*') ? 'active' : '' }}"><i class="fa-solid fa-user-group"></i> <span>Manajemen Tim</span></a>
        <a href="/hris" target="_blank" class="nav-item {{ request()->is('hris*') ? 'active' : '' }}"><i class="fa-solid fa-mobile-screen-button"></i> <span>HRIS Mobile App</span> <span style="margin-left: auto; font-size: 9px; background: rgba(255,255,255,0.18); color: #fff; padding: 1px 6px; border-radius: 10px;">APP</span></a>
        <a href="/activity" class="nav-item {{ request()->is('activity') ? 'active' : '' }}"><i class="fa-solid fa-clock-rotate-left"></i> <span>Riwayat Aktivitas</span></a>
        
        <div style="margin-top: 30px;"></div>
        
        <a href="/settings" class="nav-item {{ request()->is('settings') ? 'active' : '' }}"><i class="fa-solid fa-gear"></i> <span>Settings &amp; Profile</span></a>
    @endif
    <a class="nav-item" id="btn-collapse" style="margin-top: auto; opacity: 0.7;">
        <i class="fa-solid fa-angles-left" id="collapse-icon" style="transition: transform 0.3s;"></i> <span>Collapse</span>
    </a>
</div>
