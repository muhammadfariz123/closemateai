@php
    $studioOwner = \Illuminate\Support\Facades\Schema::hasTable('users')
        ? (\App\Models\User::where('role', 'owner')->first() ?: \App\Models\User::first())
        : null;
    $studioBrand = $studioOwner && $studioOwner->business_name ? $studioOwner->business_name : 'PENAPICT';
    $studioTagline = $studioOwner ? $studioOwner->getEffectiveTagline() : 'Elevate Your Moment Beyond Special';
    $studioLogo = $studioOwner ? $studioOwner->getEffectiveLogoUrl() : null;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $studioBrand }} - Login</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    @include('components.theme-styles')
    
    <style>
        :root {
            --primary: {{ auth()->check() ? auth()->user()->getThemeColor() : '#4472c4' }};
            --primary-hover: {{ auth()->check() ? auth()->user()->getThemeColor() : '#4472c4' }};
            --bg-color: #f8f9fc;
            --text-dark: #1e293b;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
            --white: #ffffff;
            --whatsapp-green: #25d366;
            --shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.01);
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        body {
            background-color: var(--bg-color);
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            position: relative;
            padding: 24px 16px;
        }

        .header {
            text-align: center;
            margin-bottom: 16px;
        }

        .logo-icon {
            width: 40px;
            height: 40px;
            background-color: var(--primary);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            margin: 0 auto 12px;
            box-shadow: 0 4px 14px rgba(107, 92, 216, 0.3);
        }

        .header h1 {
            font-size: 24px;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--text-dark);
        }

        .header p {
            color: var(--text-muted);
            font-size: 14px;
        }

        .login-card {
            background: var(--white);
            width: 100%;
            max-width: 440px;
            border-radius: 16px;
            padding: 24px;
            box-shadow: var(--shadow);
        }

        .toggle-container {
            display: flex;
            background-color: #f1f5f9;
            border-radius: 8px;
            padding: 4px;
            margin-bottom: 20px;
        }

        .toggle-btn {
            flex: 1;
            padding: 8px;
            text-align: center;
            font-size: 14px;
            font-weight: 500;
            color: var(--text-muted);
            border-radius: 6px;
            cursor: pointer;
            transition: var(--transition);
        }

        .toggle-btn.active {
            background-color: var(--white);
            color: var(--text-dark);
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }

        .form-group {
            margin-bottom: 12px;
        }

        .form-group label {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 4px;
            color: var(--text-dark);
        }

        .form-group label a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 400;
            font-size: 12px;
        }

        .form-control {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 14px;
            transition: var(--transition);
            outline: none;
            background-color: var(--white);
        }

        .select-wrapper {
            position: relative;
        }

        .select-wrapper select {
            appearance: none;
            -webkit-appearance: none;
            cursor: pointer;
            color: var(--text-dark);
        }
        
        .select-wrapper select:invalid {
            color: #94a3b8;
        }

        .select-wrapper select option {
            color: #000000; /* Pastikan pilihan tulisan berwarna hitam */
        }

        .select-wrapper select option[value=""] {
            color: #94a3b8; /* Placeholder tetap abu-abu */
        }

        .select-icon {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            pointer-events: none;
            font-size: 12px;
        }

        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(107, 92, 216, 0.1);
        }

        .form-control::placeholder {
            color: #94a3b8;
        }

        .btn {
            width: 100%;
            padding: 10px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-primary {
            background-color: var(--primary);
            color: white;
        }

        .btn-primary:hover {
            background-color: var(--primary-hover);
            transform: translateY(-1px);
        }

        .btn-outline {
            background-color: white;
            border: 1px solid var(--border-color);
            color: var(--text-dark);
        }

        .btn-outline:hover {
            background-color: #f8f9fc;
        }

        .divider {
            display: flex;
            align-items: center;
            text-align: center;
            margin: 16px 0;
            color: var(--text-muted);
            font-size: 12px;
        }

        .divider::before, .divider::after {
            content: '';
            flex: 1;
            border-bottom: 1px solid var(--border-color);
        }

        .divider:not(:empty)::before {
            margin-right: 16px;
        }

        .divider:not(:empty)::after {
            margin-left: 16px;
        }

        .google-icon {
            width: 18px;
            height: 18px;
        }

        .footer-text {
            text-align: center;
            margin-top: 16px;
            font-size: 12px;
            color: var(--text-muted);
        }

        /* Floating WhatsApp */
        .whatsapp-widget {
            position: fixed;
            bottom: 24px;
            right: 24px;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 12px;
            z-index: 100;
        }

        .chat-bubble {
            background-color: white;
            padding: 10px 16px;
            border-radius: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: center;
            border: 1px solid var(--border-color);
            position: relative;
        }
        
        .chat-bubble::after {
            content: '';
            position: absolute;
            bottom: -6px;
            right: 20px;
            width: 12px;
            height: 12px;
            background-color: white;
            border-bottom: 1px solid var(--border-color);
            border-right: 1px solid var(--border-color);
            transform: rotate(45deg);
        }

        .whatsapp-btn {
            width: 56px;
            height: 56px;
            background-color: var(--whatsapp-green);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            box-shadow: 0 4px 14px rgba(37, 211, 102, 0.4);
            cursor: pointer;
            transition: var(--transition);
            position: relative;
        }

        .whatsapp-btn:hover {
            transform: scale(1.05);
        }
        
        .close-widget {
            position: absolute;
            top: -5px;
            right: -5px;
            background: white;
            color: var(--text-muted);
            width: 18px;
            height: 18px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            cursor: pointer;
            border: 1px solid var(--border-color);
        }
        
        /* Subtle Entrance Animation */
        .login-card {
            animation: slideUp 0.6s cubic-bezier(0.16, 1, 0.3, 1);
        }
        
        @keyframes slideUp {
            0% { opacity: 0; transform: translateY(20px); }
            100% { opacity: 1; transform: translateY(0); }
        }

        /* Toast Notification */
        .toast-notification {
            position: fixed;
            top: 24px;
            right: 24px;
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            padding: 16px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            z-index: 1000;
            transform: translateX(120%);
            transition: transform 0.3s ease;
            border: 1px solid var(--border-color);
        }
        .toast-notification.show {
            transform: translateX(0);
        }
        .toast-icon {
            width: 20px;
            height: 20px;
            background-color: var(--text-dark);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
        }
        .toast-text {
            font-size: 14px;
            font-weight: 500;
            color: var(--text-dark);
        }

        /* Loading spinner */
        @keyframes spin { 100% { transform: rotate(360deg); } }
        .spinner {
            border: 2px solid rgba(255,255,255,0.3);
            border-top-color: white;
            border-radius: 50%;
            width: 16px;
            height: 16px;
            animation: spin 1s linear infinite;
            display: none;
        }
        .btn.loading .spinner { display: inline-block; }
        .btn.loading { opacity: 0.8; pointer-events: none; }
    </style>
</head>
<body>

    <div class="header">
        @if($studioLogo)
            <div class="logo-icon" style="background: #ffffff; border: 1px solid #e2e8f0; overflow: hidden; padding: 3px;">
                <img src="{{ $studioLogo }}" alt="{{ $studioBrand }}" style="width: 100%; height: 100%; object-fit: contain; border-radius: 50%;">
            </div>
        @else
            <div class="logo-icon">
                <i class="fa-regular fa-heart"></i>
            </div>
        @endif
        <h1>{{ $studioBrand }}</h1>
        <p>{{ $studioTagline }}</p>
    </div>

    <div class="login-card">
        <div style="text-align: center; margin-bottom: 18px;">
            <span style="display: inline-flex; align-items: center; gap: 6px; background: #f1f5f9; color: #334155; padding: 5px 12px; border-radius: 20px; font-size: 12px; font-weight: 600;">
                <i class="fa-solid fa-lock" style="color: var(--primary); font-size: 11px;"></i> Portal Login Studio Privat
            </span>
        </div>

        <!-- Login Form -->
        <form id="login-form" action="/login" method="POST">
            @csrf

            @if (session('status'))
                <div style="background-color: #ecfdf5; color: #047857; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; border: 1px solid #a7f3d0;">
                    <i class="fa-solid fa-circle-check" style="margin-right: 6px;"></i> {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div style="background-color: var(--danger-bg); color: var(--danger); padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; border: 1px solid rgba(241, 65, 108, 0.2);">
                    <i class="fa-solid fa-circle-exclamation" style="margin-right: 6px;"></i> {{ $errors->first() }}
                </div>
            @endif

            <div class="form-group">
                <label for="email">Email Akun</label>
                <input type="email" id="email" name="email" class="form-control" placeholder="penapict@gmail.com" value="{{ old('email') }}" required>
            </div>

            <div class="form-group">
                <label for="password" style="display:flex; justify-content:space-between; align-items:center;">
                    <span>Password</span>
                    <a href="#" id="btn-forgot-pw" onclick="openForgotModal(event)" style="font-size:12px; color:var(--primary); text-decoration:none; font-weight:500;">Lupa password?</a>
                </label>
                <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required>
            </div>

            <button type="submit" class="btn btn-primary">Masuk</button>
        </form>

        <div style="margin-top: 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; font-size: 12px; color: #64748b; text-align: center; line-height: 1.5;">
            Hanya akun <strong>penapict@gmail.com</strong> dan akun tim yang diundang oleh Owner yang dapat masuk ke sistem ini.
        </div>
    </div>
    
    <div class="footer-text">
        &copy; {{ date('Y') }} {{ $studioBrand }} &bull; Akses terbatas khusus internal studio.
    </div>

    @include('components.whatsapp-widget')

    <!-- Forgot Password Modal (UI-06) -->
    <div id="forgotModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.5); z-index:2000; align-items:center; justify-content:center; padding:16px;">
        <div style="background:#fff; border-radius:16px; max-width:400px; width:100%; padding:24px; box-shadow:0 20px 50px rgba(0,0,0,0.18);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                <h3 style="font-size:16px; font-weight:700; color:#181c32;">Reset Password</h3>
                <button type="button" onclick="closeForgotModal()" style="background:none; border:none; font-size:18px; color:#64748b; cursor:pointer;">&times;</button>
            </div>
            <p style="font-size:13px; color:#64748b; margin-bottom:14px; line-height:1.5;">Masukkan email akun Anda. Tautan reset password akan dikirim ke email yang terdaftar.</p>
            <div id="forgotFeedback" style="display:none; padding:10px 12px; border-radius:8px; font-size:13px; margin-bottom:12px;"></div>
            <form id="forgotForm" onsubmit="submitForgotPassword(event)">
                <input type="email" id="forgotEmail" class="form-control" placeholder="nama@email.com" required style="margin-bottom:14px;">
                <button type="submit" id="forgotSubmitBtn" class="btn btn-primary">Kirim Tautan Reset</button>
            </form>
        </div>
    </div>

    <script nonce="{{ $cspNonce ?? '' }}">
        function openForgotModal(e) {
            if (e) e.preventDefault();
            document.getElementById('forgotModal').style.display = 'flex';
            const fb = document.getElementById('forgotFeedback');
            fb.style.display = 'none';
        }
        function closeForgotModal() {
            document.getElementById('forgotModal').style.display = 'none';
        }
        async function submitForgotPassword(e) {
            e.preventDefault();
            const btn = document.getElementById('forgotSubmitBtn');
            const fb = document.getElementById('forgotFeedback');
            const email = document.getElementById('forgotEmail').value.trim();
            btn.disabled = true;
            btn.textContent = 'Mengirim...';
            try {
                const csrf = document.querySelector('input[name="_token"]')?.value || '';
                const res = await fetch('/forgot-password', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ email })
                });
                const ct = res.headers.get('content-type') || '';
                let data = {};
                if (ct.includes('application/json')) {
                    data = await res.json();
                } else {
                    data = { message: res.status === 419 ? 'Sesi kedaluwarsa, muat ulang halaman.' : 'Gagal menyambung ke server.' };
                }
                fb.style.display = 'block';
                if (res.ok && data.success) {
                    fb.style.background = '#ecfdf5';
                    fb.style.color = '#047857';
                    fb.textContent = data.message;
                } else {
                    fb.style.background = '#fef2f2';
                    fb.style.color = '#b91c1c';
                    fb.textContent = data.message || 'Gagal mengirim permintaan reset password.';
                }
            } catch (err) {
                fb.style.display = 'block';
                fb.style.background = '#fef2f2';
                fb.style.color = '#b91c1c';
                fb.textContent = 'Gagal menyambung ke server.';
            } finally {
                btn.disabled = false;
                btn.textContent = 'Kirim Tautan Reset';
            }
        }
    </script>
</body>
</html>
