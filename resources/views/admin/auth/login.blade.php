<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تسجيل دخول المشرفين — منصة بنيان</title>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-sand: #F4EAD5;
            --text-earth-dark: #3E2723;
            --text-earth: #5D4037;
            --accent-orange: #D35400;
            --accent-orange-hover: #BA4A00;
            --card-border: #E8DCC4;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Tajawal', sans-serif;
            background-color: var(--bg-sand);
            color: var(--text-earth);
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 1.5rem;
        }
        .login-card {
            background: #FFFFFF;
            border: 2px solid var(--card-border);
            border-radius: 16px;
            padding: 3rem 2.5rem;
            width: 100%;
            max-width: 440px;
            box-shadow: 0 10px 30px rgba(93, 64, 55, 0.1);
        }
        .brand {
            font-size: 1.8rem;
            font-weight: 900;
            color: var(--text-earth-dark);
            text-align: center;
            margin-bottom: 0.5rem;
        }
        .subtitle {
            text-align: center;
            color: #8D6E63;
            font-size: 0.95rem;
            margin-bottom: 2rem;
        }
        .form-group {
            margin-bottom: 1.25rem;
        }
        .form-group label {
            display: block;
            font-weight: 700;
            margin-bottom: 0.4rem;
            font-size: 0.9rem;
        }
        .form-control {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid var(--card-border);
            border-radius: 8px;
            font-family: 'Tajawal', sans-serif;
            font-size: 1rem;
            background: #FAF5EB;
        }
        .form-control:focus {
            outline: none;
            border-color: var(--accent-orange);
            background: #FFFFFF;
        }
        .btn-cta {
            width: 100%;
            background-color: var(--accent-orange);
            color: #FFFFFF;
            padding: 0.75rem;
            border-radius: 8px;
            font-weight: 700;
            font-size: 1.05rem;
            border: none;
            cursor: pointer;
            margin-top: 1rem;
            font-family: 'Tajawal', sans-serif;
        }
        .btn-cta:hover { background-color: var(--accent-orange-hover); }
        .alert-error {
            background: #FFEBEE;
            color: #C62828;
            border: 1px solid #EF9A9A;
            padding: 0.75rem 1rem;
            border-radius: 8px;
            margin-bottom: 1.25rem;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="brand">منصة بنيان</div>
        <div class="subtitle">بوابة دخول المشرفين والمدربين</div>

        @if($errors->any())
            <div class="alert-error">
                @foreach($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif

        <form action="{{ route('admin.login') }}" method="POST">
            @csrf
            <div class="form-group">
                <label for="email">البريد الإلكتروني</label>
                <input type="email" name="email" id="email" class="form-control" required autofocus value="{{ old('email') }}">
            </div>

            <div class="form-group">
                <label for="password">كلمة المرور</label>
                <input type="password" name="password" id="password" class="form-control" required>
            </div>

            <div class="form-group" style="display: flex; align-items: center; gap: 0.5rem; margin-top: 1rem;">
                <input type="checkbox" name="remember" id="remember" value="1">
                <label for="remember" style="margin: 0; font-weight: 500; cursor: pointer;">تذكر تسجيل دخولي</label>
            </div>

            <button type="submit" class="btn-cta">دخول إلى لوحة التحكم</button>
        </form>
    </div>
</body>
</html>
