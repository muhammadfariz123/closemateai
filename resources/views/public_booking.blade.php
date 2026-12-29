<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>📋 Form Booking PENAPICT - {{ $owner->business_name ?? 'PENAPICT' }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    @include('components.theme-styles')
    <style>
        :root {
            --primary: {{ $owner->theme_color ?? '#4472c4' }};
            --primary-light: rgba(68, 114, 196, 0.08);
            --primary-glow: rgba(68, 114, 196, 0.25);
            --text-main: #0f172a;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
            --surface: #ffffff;
            --bg-page: #0f172a;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        body {
            background: linear-gradient(135deg, #0b1120 0%, #1e293b 100%);
            color: var(--text-main);
            min-height: 100vh;
            padding: 24px 14px 48px;
            display: flex;
            justify-content: center;
            align-items: flex-start;
        }

        .booking-container {
            width: 100%;
            max-width: 680px;
            background: var(--surface);
            border-radius: 28px;
            padding: 32px 26px 40px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.35);
            border: 1px solid rgba(255, 255, 255, 0.1);
            animation: fadeIn 0.35s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Header */
        .brand-header {
            text-align: center;
            margin-bottom: 24px;
            padding-bottom: 20px;
            border-bottom: 1px dashed var(--border-color);
        }

        .brand-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--primary-light);
            color: var(--primary);
            padding: 6px 14px;
            border-radius: 50px;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 12px;
        }

        .main-title {
            font-size: 22px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.5px;
            line-height: 1.3;
        }

        .sub-greeting {
            font-size: 13px;
            color: var(--text-muted);
            margin-top: 8px;
            line-height: 1.5;
        }

        /* Notice Banner */
        .notice-banner {
            background: #fffbeb;
            border: 1px solid #fef3c7;
            border-left: 4px solid #f59e0b;
            border-radius: 12px;
            padding: 12px 14px;
            font-size: 12px;
            color: #92400e;
            margin-bottom: 24px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            line-height: 1.5;
        }

        /* Section Cards */
        .form-section {
            background: #f8fafc;
            border: 1px solid var(--border-color);
            border-radius: 18px;
            padding: 18px 18px 20px;
            margin-bottom: 20px;
        }

        .section-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
            font-size: 14px;
            font-weight: 800;
            color: #0f172a;
        }

        .section-icon {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            background: var(--primary);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
        }

        /* Form Controls */
        .form-group {
            margin-bottom: 14px;
        }

        .form-group:last-child {
            margin-bottom: 0;
        }

        .form-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            margin-bottom: 6px;
        }

        .req-badge {
            color: #ef4444;
            font-size: 11px;
            font-weight: 700;
        }

        .opt-badge {
            color: #94a3b8;
            font-size: 11px;
            font-weight: 500;
        }

        .form-control, .form-select {
            width: 100%;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px solid #cbd5e1;
            font-size: 13px;
            color: #0f172a;
            background: #ffffff;
            outline: none;
            transition: all 0.2s ease;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-glow);
        }

        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        @media (max-width: 520px) {
            .grid-2 {
                grid-template-columns: 1fr;
            }
            .booking-container {
                padding: 24px 16px 32px;
                border-radius: 20px;
            }
        }

        /* Radio Pill Options for Sortir Foto */
        .sortir-options {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 6px;
        }

        .sortir-card {
            border: 2px solid var(--border-color);
            background: #fff;
            padding: 12px 14px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            font-weight: 700;
            color: #334155;
        }

        .sortir-card input {
            accent-color: var(--primary);
            width: 16px;
            height: 16px;
        }

        .sortir-card.selected {
            border-color: var(--primary);
            background: #f0f7ff;
            color: var(--primary);
        }

        /* Bank Account Box */
        .bank-card {
            background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
            color: #fff;
            border-radius: 16px;
            padding: 18px 20px;
            margin: 20px 0;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.4);
        }

        .bank-title {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #93c5fd;
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 12px;
        }

        .bank-list {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        @media (max-width: 480px) {
            .bank-list {
                grid-template-columns: 1fr;
            }
        }

        .bank-item {
            background: rgba(255, 255, 255, 0.07);
            border: 1px solid rgba(255, 255, 255, 0.12);
            padding: 12px 14px;
            border-radius: 12px;
            position: relative;
        }

        .bank-name {
            font-size: 11px;
            font-weight: 700;
            color: #94a3b8;
            margin-bottom: 2px;
        }

        .bank-number {
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 0.5px;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .bank-holder {
            font-size: 11px;
            color: #cbd5e1;
            margin-top: 2px;
        }

        .btn-copy-acc {
            background: transparent;
            border: none;
            color: #93c5fd;
            cursor: pointer;
            font-size: 13px;
            padding: 4px;
        }

        .btn-copy-acc:hover {
            color: #ffffff;
        }

        /* Important Notes */
        .notes-card {
            background: #f1f5f9;
            border-radius: 14px;
            padding: 14px 16px;
            font-size: 12px;
            color: #475569;
            line-height: 1.55;
            margin-bottom: 24px;
        }

        .notes-title {
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .notes-list {
            padding-left: 18px;
        }

        .notes-list li {
            margin-bottom: 6px;
        }

        .notes-list li:last-child {
            margin-bottom: 0;
        }

        /* Submit Button */
        .btn-submit-main {
            width: 100%;
            background: var(--primary);
            color: #fff;
            border: none;
            padding: 16px;
            border-radius: 16px;
            font-size: 15px;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 8px 24px var(--primary-glow);
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .btn-submit-main:hover {
            opacity: 0.95;
            transform: translateY(-1px);
        }

        .btn-submit-main:active {
            transform: translateY(1px);
        }

        /* Success View */
        .success-box {
            display: none;
            text-align: center;
            padding: 24px 10px 10px;
        }

        .success-icon-wrap {
            width: 76px;
            height: 76px;
            background: #ecfdf5;
            color: #10b981;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            margin: 0 auto 18px;
            box-shadow: 0 10px 25px rgba(16, 185, 129, 0.2);
        }

        .btn-wa-confirm {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            background: #25d366;
            color: #fff;
            text-decoration: none;
            padding: 15px 28px;
            border-radius: 50px;
            font-weight: 800;
            font-size: 14px;
            margin-top: 22px;
            box-shadow: 0 8px 20px rgba(37, 211, 102, 0.35);
            transition: all 0.2s;
        }

        .btn-wa-confirm:hover {
            opacity: 0.95;
            transform: translateY(-2px);
        }

        /* Transfer Proof Upload Box */
        .upload-proof-box {
            border: 2px dashed #cbd5e1;
            border-radius: 14px;
            background: #ffffff;
            padding: 18px 16px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s ease;
            position: relative;
        }

        .upload-proof-box:hover {
            border-color: var(--primary);
            background: #f8faff;
        }

        .upload-proof-preview {
            display: none;
            margin-top: 12px;
            background: #f8fafc;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 10px 12px;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .upload-proof-thumb {
            width: 56px;
            height: 56px;
            border-radius: 8px;
            object-fit: cover;
            border: 1px solid #cbd5e1;
            background: #fff;
            flex-shrink: 0;
        }
    </style>
</head>
<body>

<div class="booking-container">
    <div id="bookingFormContainer">
        <!-- Header Section -->
        <div class="brand-header">
            @if(isset($owner) && $owner->getEffectiveLogoUrl())
                <div style="width: 72px; height: 72px; margin: 0 auto 12px; border-radius: 50%; overflow: hidden; background: #fff; box-shadow: 0 4px 14px rgba(0,0,0,0.08); display: flex; align-items: center; justify-content: center; border: 2px solid rgba(0,0,0,0.05);">
                    <img src="{{ $owner->getEffectiveLogoUrl() }}" alt="Logo" style="width: 100%; height: 100%; object-fit: contain;">
                </div>
            @else
                <div class="brand-badge">
                    <i class="fa-solid fa-camera"></i>
                    <span>{{ $owner->business_name ?? 'PENAPICT' }}</span>
                </div>
            @endif
            <h1 class="main-title">📋 Form Booking {{ $owner->business_name ?? 'PENAPICT' }}</h1>
            <p class="sub-greeting">{{ (isset($owner) && $owner->tagline) ? $owner->tagline : 'Mohon diisi dengan lengkap ya Kak, kosongkan jika tidak diperlukan 😊' }}</p>
        </div>

        <div class="notice-banner">
            <i class="fa-solid fa-circle-info" style="font-size: 15px; margin-top: 1px;"></i>
            <div>
                <b>Tanda (<span style="color:#ef4444">*</span>) Wajib Diisi:</b> Paket, Nama Mempelai Laki-laki &amp; Perempuan, Nama Orang Tua, Tanggal Acara, Email, WhatsApp Aktif, dan Sumber Info. Field lainnya bersifat opsional.
            </div>
        </div>

        <form id="studioBookingForm" onsubmit="submitStudioBooking(event)">
            @csrf

            <!-- 1. PAKET & TANGGAL ACARA -->
            <div class="form-section">
                <div class="section-header">
                    <div class="section-icon"><i class="fa-solid fa-gem"></i></div>
                    <span>1. Paket & Jadwal Acara</span>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <span>Paket yang Dipilih</span>
                        <span class="req-badge">* Wajib</span>
                    </label>
                    <select class="form-select" id="inputPaket" required onchange="handlePackageChange(this)">
                        <option value="" disabled selected>-- Pilih Paket Foto & Video --</option>
                        @foreach($packages as $pkg)
                            <option value="{{ $pkg['name'] }}" data-id="{{ $pkg['id'] ?? '' }}" data-price="{{ $pkg['price'] }}">
                                {{ $pkg['name'] }} (Rp {{ number_format($pkg['price'], 0, ',', '.') }})
                            </option>
                        @endforeach
                        <option value="Paket Custom / Lainnya" data-price="0">Paket Custom / Lainnya (Ketik di Request Khusus)</option>
                    </select>
                    <input type="hidden" id="packagePrice" value="0">
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <span>Tanggal Acara</span>
                        <span class="req-badge">* Wajib</span>
                    </label>
                    <input type="date" class="form-control" id="inputEventDate" required min="{{ date('Y-m-d') }}">
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label">
                            <span>Jam Akad</span>
                            <span class="opt-badge">Opsional</span>
                        </label>
                        <input type="time" class="form-control" id="inputAkadTime" placeholder="Contoh: 08:00">
                    </div>
                    <div class="form-group">
                        <label class="form-label">
                            <span>Jam Resepsi</span>
                            <span class="opt-badge">Opsional</span>
                        </label>
                        <input type="time" class="form-control" id="inputReceptionTime" placeholder="Contoh: 11:00">
                    </div>
                </div>
            </div>

            <!-- 2. DATA MEMPELAI & ORANG TUA -->
            <div class="form-section">
                <div class="section-header">
                    <div class="section-icon"><i class="fa-solid fa-heart"></i></div>
                    <span>2. Data Mempelai & Orang Tua</span>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label">
                            <span>Nama Mempelai Laki-laki</span>
                            <span class="req-badge">* Wajib</span>
                        </label>
                        <input type="text" class="form-control" id="inputGroomName" placeholder="Contoh: Muhammad Fariz" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">
                            <span>Nama Mempelai Perempuan</span>
                            <span class="req-badge">* Wajib</span>
                        </label>
                        <input type="text" class="form-control" id="inputBrideName" placeholder="Contoh: Sarah Angelina" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <span>Nama Orang Tua</span>
                        <span class="req-badge">* Wajib</span>
                    </label>
                    <input type="text" class="form-control" id="inputParentsName" placeholder="Contoh: Bpk. Bambang & Ibu Siti / Kedua Mempelai" required>
                </div>
            </div>

            <!-- 3. KONTAK & MEDIA SOSIAL -->
            <div class="form-section">
                <div class="section-header">
                    <div class="section-icon"><i class="fa-solid fa-address-book"></i></div>
                    <span>3. Kontak & Media Sosial</span>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <span>Kontak WhatsApp Aktif</span>
                        <span class="req-badge">* Wajib</span>
                    </label>
                    <input type="tel" inputmode="tel" autocomplete="tel" class="form-control" id="inputWhatsApp" placeholder="Contoh: 081234567890 atau +6281234567890" oninput="if(window.sanitizeWaInput) this.value = window.sanitizeWaInput(this.value);" required>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label">
                            <span>Email</span>
                            <span class="req-badge">* Wajib</span>
                        </label>
                        <input type="email" class="form-control" id="inputEmail" placeholder="mempelai@email.com" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">
                            <span>Instagram</span>
                            <span class="opt-badge">Opsional</span>
                        </label>
                        <input type="text" class="form-control" id="inputInstagram" placeholder="@akun_instagram">
                    </div>
                </div>
            </div>

            <!-- 4. LOKASI ACARA -->
            <div class="form-section">
                <div class="section-header">
                    <div class="section-icon"><i class="fa-solid fa-map-location-dot"></i></div>
                    <span>4. Lokasi Pelaksanaan Acara</span>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <span>Alamat Lengkap Acara</span>
                        <span class="opt-badge">Opsional</span>
                    </label>
                    <textarea class="form-control" id="inputEventAddress" rows="2" placeholder="Nama Gedung / Hotel / Alamat Lengkap Rumah..."></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <span>Link Maps Lokasi</span>
                        <span class="opt-badge">Opsional</span>
                    </label>
                    <input type="url" class="form-control" id="inputMapsLink" placeholder="https://maps.app.goo.gl/...">
                </div>
            </div>

            <!-- 5. DAFTAR VENDOR PARTNER -->
            <div class="form-section">
                <div class="section-header">
                    <div class="section-icon"><i class="fa-solid fa-handshake"></i></div>
                    <span>5. Vendor Pendukung (Opsional)</span>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label"><span>Vendor MUA</span><span class="opt-badge">Opsional</span></label>
                        <input type="text" class="form-control" id="vendorMua" placeholder="Nama / IG Vendor MUA">
                    </div>
                    <div class="form-group">
                        <label class="form-label"><span>Vendor Henna</span><span class="opt-badge">Opsional</span></label>
                        <input type="text" class="form-control" id="vendorHenna" placeholder="Nama / IG Vendor Henna">
                    </div>
                    <div class="form-group">
                        <label class="form-label"><span>Vendor Busana</span><span class="opt-badge">Opsional</span></label>
                        <input type="text" class="form-control" id="vendorBusana" placeholder="Nama / IG Vendor Busana">
                    </div>
                    <div class="form-group">
                        <label class="form-label"><span>Vendor Hiburan</span><span class="opt-badge">Opsional</span></label>
                        <input type="text" class="form-control" id="vendorHiburan" placeholder="Nama / Band / Sound">
                    </div>
                    <div class="form-group">
                        <label class="form-label"><span>Vendor MC</span><span class="opt-badge">Opsional</span></label>
                        <input type="text" class="form-control" id="vendorMc" placeholder="Nama / IG MC Acara">
                    </div>
                    <div class="form-group">
                        <label class="form-label"><span>Vendor Dekorasi</span><span class="opt-badge">Opsional</span></label>
                        <input type="text" class="form-control" id="vendorDekorasi" placeholder="Nama / IG Dekorasi">
                    </div>
                </div>

                <div class="form-group" style="margin-top: 10px;">
                    <label class="form-label"><span>Vendor WO (Wedding Organizer)</span><span class="opt-badge">Opsional</span></label>
                    <input type="text" class="form-control" id="vendorWo" placeholder="Nama / IG Wedding Organizer">
                </div>
            </div>

            <!-- 6. REQUEST & SORTIR FOTO -->
            <div class="form-section">
                <div class="section-header">
                    <div class="section-icon"><i class="fa-solid fa-sliders"></i></div>
                    <span>6. Preferensi & Request Khusus</span>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <span>Request Khusus</span>
                        <span class="opt-badge">Opsional</span>
                    </label>
                    <textarea class="form-control" id="inputSpecialRequest" rows="2" placeholder="Pose khusus, detail keluarga, konsep foto, dll..."></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <span>Pilihan Sortir Foto</span>
                        <span class="opt-badge">Pilih salah satu</span>
                    </label>
                    <div class="sortir-options">
                        <label class="sortir-card selected" onclick="toggleSortirCard(this)">
                            <input type="radio" name="photo_sort" value="Sortir Sendiri" checked>
                            <span>Sortir Sendiri</span>
                        </label>
                        <label class="sortir-card" onclick="toggleSortirCard(this)">
                            <input type="radio" name="photo_sort" value="Diserahkan Tim {{ $owner->business_name ?? 'PENAPICT' }}">
                            <span>Diserahkan Tim {{ $owner->business_name ?? 'PENAPICT' }}</span>
                        </label>
                    </div>
                </div>

                <div class="form-group" style="margin-top: 14px;">
                    <label class="form-label">
                        <span>Dari Mana Mengetahui {{ $owner->business_name ?? 'PENAPICT' }}?</span>
                        <span class="req-badge">* Wajib</span>
                    </label>
                    <select class="form-control" id="inputLeadSource" required>
                        <option value="" disabled selected>-- Pilih Sumber Info --</option>
                        <option value="Instagram Ads / Medsos">Instagram ({{ '@' . strtolower(str_replace(' ', '', $owner->business_name ?? 'penapict')) }})</option>
                        <option value="TikTok">TikTok</option>
                        <option value="Website / Google Search">Website / Pencarian Google</option>
                        <option value="Rekomendasi Teman / Klien Lama">Rekomendasi Teman / Keluarga</option>
                        <option value="Pameran / Vendor Partner">Vendor Partner / Wedding Organizer</option>
                        <option value="Chat WhatsApp Langsung">Chat WhatsApp Langsung</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                </div>
            </div>

            <!-- 7. PEMBAYARAN & DP -->
            <div class="form-section">
                <div class="section-header">
                    <div class="section-icon"><i class="fa-solid fa-receipt"></i></div>
                    <span>7. Pembayaran DP (Down Payment)</span>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label">
                            <span id="labelDpPercent">DP {{ $dpPercentage ?? 20 }}% (Estimasi Resmi Studio)</span>
                            <span class="opt-badge">Otomatis terhitung</span>
                        </label>
                        <input type="number" class="form-control" id="inputDpAmount" placeholder="0" readonly style="background:#f8fafc;cursor:not-allowed;">
                    </div>
                    <div class="form-group">
                        <label class="form-label">
                            <span>Biaya Transport Luar Kota</span>
                            <span class="opt-badge">Ditetapkan Admin</span>
                        </label>
                        <input type="number" class="form-control" id="inputTransportFee" value="0" readonly style="background:#f8fafc;cursor:not-allowed;">
                    </div>
                </div>

                <div class="form-group" style="margin-top: 10px;">
                    <label class="form-label">
                        <span>Total Tagihan DP Minimal</span>
                        <span class="opt-badge">Sesuai Aturan Studio</span>
                    </label>
                    <input type="number" class="form-control" id="inputTotalDp" readonly style="font-size: 15px; font-weight: 700; color: var(--primary); background:#f8fafc; cursor:not-allowed;">
                </div>

                <div style="margin-top: 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; font-size: 12px; color: #475569; line-height: 1.6;" id="publicBusinessRulesBox">
                    <div style="font-weight: 700; color: #1e293b; margin-bottom: 4px;"><i class="fa-solid fa-scale-balanced" style="color: var(--primary); margin-right: 6px;"></i>Ketentuan Resmi Studio</div>
                    <div>&bull; <strong>DP Minimal:</strong> {{ $dpPercentage ?? 20 }}% dari harga paket (untuk mengunci tanggal acara)</div>
                    <div>&bull; <strong>Pelunasan:</strong> Maksimal H-{{ $pelunasanDays ?? 7 }} sebelum tanggal acara</div>
                    <div>&bull; <strong>Reschedule:</strong> Maksimal {{ $rescheduleMax ?? 1 }}x perubahan jadwal (konfirmasi H-{{ $rescheduleDays ?? 60 }})</div>
                    <div>&bull; <strong>Transport:</strong> {{ $transportRule ?? 'Gratis untuk area Kebumen & Purwokerto; di luar area tersebut menyesuaikan jarak.' }}</div>
                </div>
            </div>

            <!-- Rekening Pembayaran Banner -->
            <div class="bank-card">
                <div class="bank-title">
                    <i class="fa-solid fa-building-columns"></i>
                    <span>Transfer ke Rekening Resmi:</span>
                </div>
                <div class="bank-list">
                    @forelse($bankAccounts as $acc)
                    <div class="bank-item">
                        <div class="bank-name">BANK {{ strtoupper($acc['bank']) }}</div>
                        <div class="bank-number">
                            <span>{{ $acc['account_number'] }}</span>
                            <button type="button" class="btn-copy-acc" onclick="copyToClipboard('{{ $acc['account_number'] }}', this)" title="Salin No Rekening">
                                <i class="fa-regular fa-copy"></i>
                            </button>
                        </div>
                        <div class="bank-holder">a.n. {{ $acc['account_name'] }}</div>
                    </div>
                    @empty
                    <div class="bank-item">
                        <div class="bank-name">BANK BNI</div>
                        <div class="bank-number">
                            <span>0431063867</span>
                            <button type="button" class="btn-copy-acc" onclick="copyToClipboard('0431063867', this)" title="Salin No Rekening">
                                <i class="fa-regular fa-copy"></i>
                            </button>
                        </div>
                        <div class="bank-holder">a.n. Umi Salamah</div>
                    </div>
                    @endforelse
                </div>
            </div>

            <!-- Upload Bukti Transfer DP -->
            <div class="form-section" style="margin-top: -6px;">
                <div class="section-header">
                    <div class="section-icon"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                    <span>8. Upload Bukti Transfer DP</span>
                </div>
                <div class="form-group">
                    <label class="form-label">
                        <span>Foto / Screenshot / PDF Bukti Transfer</span>
                        <span class="opt-badge">JPG, PNG, WEBP, PDF · Maks 5MB</span>
                    </label>
                    <input type="file" id="inputTransferProof" name="transfer_proof" accept="image/jpeg,image/png,image/webp,application/pdf,.jpg,.jpeg,.png,.webp,.pdf" style="display: none;" onchange="handleTransferProofSelect(this)">
                    <div class="upload-proof-box" onclick="document.getElementById('inputTransferProof').click()">
                        <i class="fa-solid fa-cloud-arrow-up" style="font-size: 26px; color: var(--primary); margin-bottom: 6px;"></i>
                        <div style="font-size: 13px; font-weight: 700; color: #0f172a;">Klik untuk pilih bukti transfer DP</div>
                        <div style="font-size: 11px; color: var(--text-muted); margin-top: 3px;">File tersimpan aman di database &amp; link otomatis dikirim ke WhatsApp Studio ({{ !empty($studioWaPhone) ? '+' . $studioWaPhone : 'Profil Studio' }})</div>
                    </div>
                    <div id="transferProofPreviewWrap" class="upload-proof-preview">
                        <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
                            <img id="transferProofThumb" class="upload-proof-thumb" src="" alt="Preview Bukti Transfer" style="display: none;">
                            <div id="transferProofPdfIcon" style="display: none; width: 56px; height: 56px; border-radius: 8px; background: #fee2e2; color: #dc2626; align-items: center; justify-content: center; font-size: 22px; flex-shrink: 0;">
                                <i class="fa-solid fa-file-pdf"></i>
                            </div>
                            <div style="min-width: 0;">
                                <div id="transferProofFileName" style="font-size: 12px; font-weight: 700; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></div>
                                <div id="transferProofFileSize" style="font-size: 11px; color: var(--text-muted);"></div>
                            </div>
                        </div>
                        <button type="button" onclick="clearTransferProof()" style="background: #fee2e2; color: #dc2626; border: none; border-radius: 8px; padding: 6px 10px; font-size: 11px; font-weight: 700; cursor: pointer; flex-shrink: 0;">
                            <i class="fa-solid fa-trash-can"></i> Hapus
                        </button>
                    </div>
                </div>
            </div>

            <!-- Catatan Penting -->
            <div class="notes-card">
                <div class="notes-title">
                    <i class="fa-solid fa-thumbtack" style="color: #ef4444;"></i>
                    <span>Catatan Penting:</span>
                </div>
                <ul class="notes-list">
                    <li><b>Sortir Foto:</b> Jika request sortir sendiri, estimasi konfirmasi maksimal <b>3 hari setelah acara</b>. Jika melebihi batas waktu tersebut, maka akan otomatis disortir oleh tim produksi {{ $owner->business_name ?? 'PENAPICT' }}.</li>
                    <li><b>Booking Jadwal:</b> Setelah form ini diisi, mohon kirimkan bukti transfer DP ya Kak, supaya tanggalnya bisa langsung kami amankan. 📅💌</li>
                </ul>
                <div style="margin-top: 10px; font-weight: 700; color: #0f172a;">✨ Terima kasih</div>
            </div>

            <!-- BUG-37: Honeypot & Anti-Bot Verification (placed directly above submit button) -->
            <div style="position:absolute;left:-9999px;opacity:0;height:0;overflow:hidden;" aria-hidden="true">
                <label for="inputWebsiteUrl">Website</label>
                <input type="text" id="inputWebsiteUrl" name="website_url" tabindex="-1" autocomplete="off">
            </div>
            @php
                $turnstileSiteKey = config('services.turnstile.site_key') ?: env('TURNSTILE_SITE_KEY');
                $turnstileSecret = config('services.turnstile.secret') ?: env('TURNSTILE_SECRET_KEY');
                $showTurnstile = isset($useTurnstile) ? $useTurnstile : (!empty($turnstileSiteKey) && !empty($turnstileSecret));
            @endphp
            @if($showTurnstile)
                <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 14px; margin-bottom: 16px; display: flex; justify-content: center;">
                    <div class="cf-turnstile" data-sitekey="{{ $turnstileSiteKey }}"></div>
                </div>
                <script nonce="{{ $cspNonce ?? '' }}" src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            @else
                <div class="form-section" style="margin-bottom: 16px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label">
                            <span>Verifikasi Keamanan: <strong id="captchaQuestionLabel">{{ $captchaQuestion ?? 'Berapa 2 + 3?' }}</strong></span>
                            <span class="req-badge">* Wajib</span>
                        </label>
                        <input type="number" class="form-control" id="inputCaptchaAnswer" placeholder="Masukkan angka jawaban" required>
                    </div>
                </div>
            @endif

            <button type="submit" class="btn-submit-main" id="btnSubmitForm">
                <i class="fa-solid fa-paper-plane"></i>
                <span>Kirim Formulir Booking</span>
            </button>
        </form>
    </div>

    <!-- Success Screen -->
    <div class="success-box" id="bookingSuccessBox">
        <div class="success-icon-wrap">
            <i class="fa-solid fa-check"></i>
        </div>
        <h2 style="font-size: 22px; font-weight: 800; color: #0f172a;">Form Booking Berhasil Terkirim!</h2>
        <p style="font-size: 13px; color: var(--text-muted); margin-top: 8px; line-height: 1.6;">
            Terima kasih Kak <b id="displayClientName" style="color: #0f172a;"></b>, data booking Anda telah tersimpan di database kami. Silakan lanjutkan konfirmasi ke WhatsApp resmi Studio (<b id="displayStudioWa" style="color: #0f172a;">-</b>).
        </p>

        <div id="successAutoWaBadge" style="display: none; margin: 12px auto 0; max-width: 420px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 10px 14px; border-radius: 12px; font-size: 12px; font-weight: 600;">
            <i class="fa-solid fa-circle-check"></i> Notifikasi &amp; bukti transfer telah dikirim otomatis ke WhatsApp Studio!
        </div>

        <div id="successProofSummary" style="display: none; margin: 14px auto 0; max-width: 360px; background: #f8fafc; border: 1px solid var(--border-color); border-radius: 14px; padding: 12px;">
            <div style="font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 8px;">Bukti Transfer Tersimpan di Database:</div>
            <img id="successProofImg" src="" alt="Bukti Transfer" style="display: none; width: 100%; max-height: 200px; object-fit: contain; border-radius: 8px; margin-bottom: 8px; border: 1px solid #e2e8f0;">
            <a id="successProofLink" href="#" target="_blank" style="font-size: 12px; font-weight: 700; color: var(--primary); text-decoration: none;">
                <i class="fa-solid fa-up-right-from-square"></i> Lihat File Bukti Transfer
            </a>
        </div>

        <a id="btnWaConfirmation" href="#" target="_blank" class="btn-wa-confirm">
            <i class="fa-brands fa-whatsapp" style="font-size: 20px;"></i>
            <span>Kirim Konfirmasi &amp; Bukti ke WhatsApp Studio</span>
        </a>
        <p id="missingStudioWaNotice" style="display: none; margin-top: 14px; font-size: 12px; color: #b45309; background: #fffbeb; padding: 10px 12px; border-radius: 10px; border: 1px solid #fde68a;">
            Nomor WhatsApp Studio belum diatur pada menu Pengaturan → Profil Studio.
        </p>
    </div>
</div>

<script nonce="{{ $cspNonce ?? '' }}">
    const dpPercentRate = {{ $dpPercentage ?? 20 }} / 100;

    function toggleSortirCard(label) {
        document.querySelectorAll('.sortir-card').forEach(c => c.classList.remove('selected'));
        label.classList.add('selected');
    }

    function handlePackageChange(select) {
        const selectedOption = select.options[select.selectedIndex];
        const price = parseFloat(selectedOption.getAttribute('data-price') || 0);
        document.getElementById('packagePrice').value = price;

        if (price > 0) {
            const calculatedDp = Math.round(price * dpPercentRate);
            document.getElementById('inputDpAmount').value = calculatedDp;
            calculateTotalDp();
        }
    }

    function calculateTotalDp() {
        const dp = parseFloat(document.getElementById('inputDpAmount').value || 0);
        const transport = parseFloat(document.getElementById('inputTransportFee').value || 0);
        const total = dp + transport;
        if (total > 0) {
            document.getElementById('inputTotalDp').value = total;
        }
    }

    function copyToClipboard(text, btn) {
        navigator.clipboard.writeText(text).then(() => {
            const originalHtml = btn.innerHTML;
            btn.innerHTML = '<i class="fa-solid fa-check" style="color:#10b981;"></i>';
            setTimeout(() => {
                btn.innerHTML = originalHtml;
            }, 2000);
        });
    }

    function handleTransferProofSelect(input) {
        const file = input.files && input.files[0];
        if (!file) {
            clearTransferProof();
            return;
        }

        const maxBytes = 5 * 1024 * 1024;
        if (file.size > maxBytes) {
            showPublicNoticeModal('Ukuran file bukti transfer maksimal 5MB.', 'Perhatian');
            clearTransferProof();
            return;
        }

        const allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
        if (file.type && !allowedTypes.includes(file.type)) {
            showPublicNoticeModal('Format file harus JPG, PNG, WEBP, atau PDF.', 'Perhatian');
            clearTransferProof();
            return;
        }

        const previewWrap = document.getElementById('transferProofPreviewWrap');
        const thumbImg = document.getElementById('transferProofThumb');
        const pdfIcon = document.getElementById('transferProofPdfIcon');
        const fileNameEl = document.getElementById('transferProofFileName');
        const fileSizeEl = document.getElementById('transferProofFileSize');

        fileNameEl.textContent = file.name;
        fileSizeEl.textContent = (file.size / 1024 / 1024).toFixed(2) + ' MB';

        if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
            thumbImg.style.display = 'none';
            thumbImg.src = '';
            pdfIcon.style.display = 'flex';
        } else {
            pdfIcon.style.display = 'none';
            const reader = new FileReader();
            reader.onload = function(evt) {
                thumbImg.src = evt.target.result;
                thumbImg.style.display = 'block';
            };
            reader.readAsDataURL(file);
        }
        previewWrap.style.display = 'flex';
    }

    function clearTransferProof() {
        const input = document.getElementById('inputTransferProof');
        const previewWrap = document.getElementById('transferProofPreviewWrap');
        const thumbImg = document.getElementById('transferProofThumb');
        const pdfIcon = document.getElementById('transferProofPdfIcon');
        if (input) input.value = '';
        if (thumbImg) {
            thumbImg.src = '';
            thumbImg.style.display = 'none';
        }
        if (pdfIcon) pdfIcon.style.display = 'none';
        if (previewWrap) previewWrap.style.display = 'none';
    }

    async function submitStudioBooking(e) {
        e.preventDefault();
        const btn = document.getElementById('btnSubmitForm');
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> <span>Menyimpan ke Database...</span>';

        const photoSortRadio = document.querySelector('input[name="photo_sort"]:checked');
        const photoSortValue = photoSortRadio ? photoSortRadio.value : @json('Diserahkan Tim ' . ($owner->business_name ?? 'PENAPICT'));
        const groomName = document.getElementById('inputGroomName').value;
        const brideName = document.getElementById('inputBrideName').value;

        const paketEl = document.getElementById('inputPaket');
        const selectedOpt = paketEl ? paketEl.options[paketEl.selectedIndex] : null;
        const formData = new FormData();
        formData.append('paket', paketEl ? paketEl.value : '');
        if (selectedOpt && selectedOpt.dataset && selectedOpt.dataset.id) {
            formData.append('package_id', selectedOpt.dataset.id);
        }
        formData.append('groom_name', groomName);
        formData.append('bride_name', brideName);
        formData.append('parents_name', document.getElementById('inputParentsName').value);
        formData.append('event_date', document.getElementById('inputEventDate').value);
        formData.append('akad_time', document.getElementById('inputAkadTime').value);
        formData.append('reception_time', document.getElementById('inputReceptionTime').value);
        formData.append('event_address', document.getElementById('inputEventAddress').value);
        formData.append('maps_link', document.getElementById('inputMapsLink').value);
        formData.append('client_wa_number', document.getElementById('inputWhatsApp').value);
        formData.append('whatsapp', document.getElementById('inputWhatsApp').value);
        formData.append('client_phone', document.getElementById('inputWhatsApp').value);
        formData.append('email', document.getElementById('inputEmail').value);
        formData.append('instagram', document.getElementById('inputInstagram').value);
        formData.append('website_url', document.getElementById('inputWebsiteUrl')?.value || '');
        formData.append('captcha_answer', document.getElementById('inputCaptchaAnswer')?.value || '');
        const turnstileInput = document.querySelector('input[name="cf-turnstile-response"]');
        if (turnstileInput) {
            formData.append('cf-turnstile-response', turnstileInput.value || '');
        }
        formData.append('vendor_mua', document.getElementById('vendorMua').value);
        formData.append('vendor_henna', document.getElementById('vendorHenna').value);
        formData.append('vendor_busana', document.getElementById('vendorBusana').value);
        formData.append('vendor_hiburan', document.getElementById('vendorHiburan').value);
        formData.append('vendor_mc', document.getElementById('vendorMc').value);
        formData.append('vendor_dekorasi', document.getElementById('vendorDekorasi').value);
        formData.append('vendor_wo', document.getElementById('vendorWo').value);
        formData.append('special_request', document.getElementById('inputSpecialRequest').value);
        formData.append('photo_sort_option', photoSortValue);
        formData.append('lead_source', document.getElementById('inputLeadSource') ? document.getElementById('inputLeadSource').value : '');

        const proofInput = document.getElementById('inputTransferProof');
        if (proofInput && proofInput.files && proofInput.files[0]) {
            formData.append('transfer_proof', proofInput.files[0]);
        }

        try {
            const token = '{{ $token }}';
            const endpoint = token ? `/book/${token}` : '/book';
            const res = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: formData
            });

            const rawText = await res.text();
            let json = {};
            try {
                json = rawText ? JSON.parse(rawText) : {};
            } catch (_) {
                json = {};
            }
            if (res.ok && json.success) {
                document.getElementById('bookingFormContainer').style.display = 'none';
                document.getElementById('bookingSuccessBox').style.display = 'block';
                document.getElementById('displayClientName').innerText = `${groomName} & ${brideName}`;
                document.getElementById('displayStudioWa').innerText = json.studio_wa_number ? `+${json.studio_wa_number}` : 'Belum Diatur';

                if (json.wa_sent_auto) {
                    document.getElementById('successAutoWaBadge').style.display = 'block';
                }

                if (json.dp_proof_url) {
                    const proofBox = document.getElementById('successProofSummary');
                    const proofImg = document.getElementById('successProofImg');
                    const proofLink = document.getElementById('successProofLink');
                    proofBox.style.display = 'block';
                    proofLink.href = json.dp_proof_url;
                    if (!json.dp_proof_url.toLowerCase().endsWith('.pdf')) {
                        proofImg.src = json.dp_proof_url;
                        proofImg.style.display = 'block';
                    }
                }

                const btnWa = document.getElementById('btnWaConfirmation');
                const missingNotice = document.getElementById('missingStudioWaNotice');
                if (json.wa_url) {
                    btnWa.href = json.wa_url;
                    btnWa.style.display = 'inline-flex';
                    missingNotice.style.display = 'none';
                    window.open(json.wa_url, '_blank');
                } else {
                    btnWa.style.display = 'none';
                    missingNotice.style.display = 'block';
                }
            } else {
                if (json.captcha_question) {
                    const qLabel = document.getElementById('captchaQuestionLabel');
                    if (qLabel) qLabel.textContent = json.captcha_question;
                    const capInput = document.getElementById('inputCaptchaAnswer');
                    if (capInput) capInput.value = '';
                }
                let errMsg = json.message || 'Mohon lengkapi semua field yang wajib diisi.';
                if (res.status === 429) {
                    errMsg = json.message || 'Terlalu banyak percobaan pengiriman formulir (maksimal 5 kiriman per 10 menit). Silakan tunggu beberapa menit lalu coba lagi.';
                    showPublicNoticeModal(errMsg, 'Terlalu Banyak Permintaan');
                } else {
                    if (json.errors) {
                        errMsg = Object.values(json.errors).flat().join('\n');
                    }
                    showPublicNoticeModal(errMsg, 'Periksa Formulir');
                }
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> <span>Kirim Formulir Booking</span>';
            }
        } catch (err) {
            console.error(err);
            showPublicNoticeModal('Terjadi kesalahan jaringan saat mengirim formulir booking. Silakan coba kembali.', 'Kesalahan Jaringan');
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> <span>Kirim Formulir Booking</span>';
        }
    }

    function showPublicNoticeModal(message, title = 'Informasi') {
        let overlay = document.getElementById('publicNoticeOverlay');
        if (overlay) overlay.remove();
        overlay = document.createElement('div');
        overlay.id = 'publicNoticeOverlay';
        overlay.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,0.55);z-index:99999;display:flex;align-items:center;justify-content:center;padding:16px;';
        const card = document.createElement('div');
        card.style.cssText = 'background:#fff;border-radius:14px;max-width:420px;width:100%;padding:22px 24px;box-shadow:0 20px 50px rgba(0,0,0,0.2);font-family:inherit;';
        const h = document.createElement('h3');
        h.style.cssText = 'margin:0 0 8px 0;font-size:16px;font-weight:700;color:#0f172a;';
        h.textContent = title;
        const p = document.createElement('p');
        p.style.cssText = 'margin:0 0 16px 0;font-size:13px;color:#475569;line-height:1.55;white-space:pre-line;';
        p.textContent = String(message || '');
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = 'OK';
        b.style.cssText = 'height:36px;padding:0 18px;border:none;border-radius:8px;font-size:13px;font-weight:600;color:#fff;cursor:pointer;background:#4472c4;float:right;';
        b.onclick = () => overlay.remove();
        card.appendChild(h); card.appendChild(p); card.appendChild(b);
        overlay.appendChild(card);
        overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });
        document.body.appendChild(overlay);
    }
</script>

</body>
</html>
