<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - PT. Trisakti Lautan Mas</title>
    @vite(['resources/css/layout.css'])
    <style>
        *{ box-sizing:border-box; }
        html{ color-scheme: light; }
        body{
            min-height:100vh; margin:0; display:flex; align-items:center; justify-content:center;
            background:linear-gradient(160deg,#0f2547 0%,#2c4f8f 45%,#6f92c9 100%);
            font-family:"Segoe UI",Roboto,system-ui,-apple-system,sans-serif;
        }
        .login-wrap{ width:100%; max-width:460px; padding:2rem; }
        .welcome-title{
            color:#fff; text-align:center; font-weight:600; font-size:2.1rem;
            margin-bottom:2rem; letter-spacing:.01em;
        }
        .glass-card{
            background:rgba(255,255,255,.14);
            border:1px solid rgba(255,255,255,.35);
            border-radius:1.25rem;
            padding:2.25rem 2rem;
            backdrop-filter:blur(6px);
            box-shadow:0 20px 45px rgba(8,20,45,.25);
        }
        .glass-card label{ color:#fff; font-weight:500; margin-bottom:.4rem; display:block; }
        .glass-input{
            width:100%; padding:.75rem 1rem; margin-bottom:1.4rem;
            background:rgba(255,255,255,.28); border:1px solid rgba(255,255,255,.5);
            border-radius:.6rem; color:#fff; font-size:max(1rem, 16px);
        }
        .glass-input::placeholder{ color:rgba(255,255,255,.75); }
        .glass-input:focus{
            outline:none; background:rgba(255,255,255,.38); border-color:#fff;
            box-shadow:0 0 0 .18rem rgba(255,255,255,.25); color:#fff;
        }
        .form-check-label{ color:rgba(255,255,255,.9); font-size:.85rem; }
        .btn-login{
            width:100%; background:#2c3e63; border:none; color:#fff;
            padding:.8rem 1rem; border-radius:.6rem; font-weight:600; letter-spacing:.03em;
        }
        .btn-login:hover{ background:#1e2c48; color:#fff; }
        .demo-box{
            margin-top:1.25rem; font-size:.8rem; color:rgba(255,255,255,.85);
            border-top:1px solid rgba(255,255,255,.3); padding-top:1rem;
        }
        .alert-glass{
            background:rgba(220,53,69,.25); border:1px solid rgba(255,255,255,.4);
            color:#fff; border-radius:.6rem;
        }
        @media (max-width: 400px){
            .login-wrap{ padding:1.25rem; }
            .glass-card{ padding:1.5rem 1.25rem; }
            .welcome-title{ font-size:1.6rem; margin-bottom:1.5rem; }
        }
        .password-wrap{ position:relative; }
        .password-wrap .glass-input{ padding-right:2.75rem; }
        .toggle-password{
            position:absolute; top:0; right:0; height:calc(100% - 1.4rem);
            width:2.5rem; display:flex; align-items:center; justify-content:center;
            background:transparent; border:none; cursor:pointer; color:rgba(255,255,255,.85);
            padding:0;
        }
        .toggle-password:hover{ color:#fff; }
        .toggle-password svg{ width:1.25rem; height:1.25rem; }
    </style>
</head>
<body>
<div class="login-wrap">
    <h1 class="welcome-title">Welcome Back!!!</h1>

    <div class="glass-card">
        @if($errors->any())
            <div class="alert alert-glass py-2 mb-3">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('login.post') }}">
            @csrf
            <label for="email">Email</label>
            <input type="email" id="email" name="email" class="glass-input" value="{{ old('email') }}" required autofocus>

            <label for="password">Password</label>
            <div class="password-wrap">
                <input type="password" id="password" name="password" class="glass-input" required>
                <button type="button" class="toggle-password" id="togglePassword" aria-label="Tampilkan password">
                    <svg id="eyeIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                </button>
            </div>

            <div class="form-check mb-3">
                <input type="checkbox" name="remember" class="form-check-input" id="remember">
                <label class="form-check-label" for="remember">&nbsp;Ingat saya</label>
            </div>

            <button class="btn-login">LOGIN</button>
        </form>
    </div>
</div>

<script>
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');
    const eyeIcon = document.getElementById('eyeIcon');

    const eyeOpenPath = '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"></path><circle cx="12" cy="12" r="3"></circle>';
    const eyeClosedPath = '<path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a21.6 21.6 0 0 1 5.06-6.06M9.9 4.24A10.94 10.94 0 0 1 12 4c7 0 11 8 11 8a21.6 21.6 0 0 1-3.22 4.53M14.12 14.12a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line>';

    togglePassword.addEventListener('click', function () {
        const isHidden = passwordInput.type === 'password';
        passwordInput.type = isHidden ? 'text' : 'password';
        eyeIcon.innerHTML = isHidden ? eyeClosedPath : eyeOpenPath;
        togglePassword.setAttribute('aria-label', isHidden ? 'Sembunyikan password' : 'Tampilkan password');
    });
</script>
</body>
</html>
