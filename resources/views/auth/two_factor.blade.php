<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Verifikasi Keamanan 2FA - {{ $sharedAppTitle ?? config('app.name', 'PENAPICT App') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    @include('components.theme-styles')
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background: #fbfbfe; min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px 16px; color: #181c32; }
        .card { background: #fff; width: 100%; max-width: 420px; border: 1px solid #e2e8f0; border-radius: 18px; padding: 32px 28px; box-shadow: 0 8px 30px rgba(0,0,0,0.05); }
        .icon-box { width: 52px; height: 52px; border-radius: 50%; background: var(--primary-light, #eef2ff); color: var(--primary, #4472c4); display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; font-size: 22px; }
        h2 { text-align: center; font-size: 19px; font-weight: 700; margin-bottom: 8px; }
        p { text-align: center; font-size: 13px; color: #64748b; line-height: 1.5; margin-bottom: 20px; }
        .otp-input { width: 100%; height: 48px; text-align: center; letter-spacing: 8px; font-size: 22px; font-weight: 700; border: 1px solid #cbd5e1; border-radius: 10px; margin-bottom: 16px; outline: none; }
        .otp-input:focus { border-color: var(--primary, #4472c4); box-shadow: 0 0 0 3px rgba(68,114,196,0.15); }
        .btn-primary { width: 100%; height: 44px; background: var(--primary, #4472c4); color: #fff; border: none; border-radius: 10px; font-weight: 600; font-size: 14px; cursor: pointer; }
        .btn-link { width: 100%; margin-top: 10px; background: none; border: none; color: var(--primary, #4472c4); font-size: 13px; font-weight: 600; cursor: pointer; }
        .alert-err { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 10px 12px; border-radius: 8px; font-size: 13px; margin-bottom: 14px; }
        .alert-ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; padding: 10px 12px; border-radius: 8px; font-size: 13px; margin-bottom: 14px; }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon-box"><i class="fa-solid fa-shield-halved"></i></div>
        <h2>Verifikasi 2 Langkah (2FA)</h2>
        <p>Masukkan 6 digit kode verifikasi yang dikirim ke email <strong>{{ $email }}</strong>.</p>

        @if ($errors->any())
            <div class="alert-err">{{ $errors->first() }}</div>
        @endif
        @if (session('mail_warning'))
            <div class="alert-err">{{ session('mail_warning') }}</div>
        @endif
        @if (session('status'))
            <div class="alert-ok">{{ session('status') }}</div>
        @endif

        <form method="POST" action="/2fa/verify">
            @csrf
            <input type="text" name="code" class="otp-input" maxlength="6" inputmode="numeric" pattern="[0-9]{6}" placeholder="000000" required autofocus>
            <button type="submit" class="btn-primary">Verifikasi &amp; Masuk</button>
        </form>

        <form method="POST" action="/2fa/resend">
            @csrf
            <button type="submit" class="btn-link">Kirim ulang kode verifikasi</button>
        </form>
        <div style="text-align: center; margin-top: 12px;">
            <a href="/logout" style="font-size: 12px; color: #64748b; text-decoration: none;">Batalkan &amp; Keluar</a>
        </div>
    </div>
</body>
</html>
