<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | Artemis 2.0</title>
    @include('components.favicon')
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            color: #19344f;
            background: #eff8fc;
            font-family: Arial, Helvetica, sans-serif;
        }

        .login-card {
            width: 100%;
            max-width: 430px;
            padding: 28px;
            background: #ffffff;
            border: 1px solid rgba(25,52,79, .16);
            border-radius: 16px;
            box-shadow: 0 18px 45px rgba(15, 23, 42, 0.1);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 22px;
        }

        .brand-mark {
            width: 42px;
            height: 42px;
            display: grid;
            place-items: center;
            border-radius: 12px;
            background: linear-gradient(135deg, #f47721, #f47721);
            color: #19344f;
            font-weight: 800;
        }

        h1 {
            margin: 0;
            font-size: 24px;
        }

        p {
            margin: 6px 0 0;
            color: #64748b;
            line-height: 1.5;
        }

        .field {
            display: grid;
            gap: 7px;
            margin-top: 16px;
        }

        label {
            color: #64748b;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .04em;
        }

        input {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            outline: none;
        }

        input:focus {
            border-color: #f47721;
            box-shadow: 0 0 0 3px rgba(244,119,33, .12);
        }

        .btn {
            width: 100%;
            margin-top: 20px;
            padding: 11px 14px;
            border: 1px solid #11a7c0;
            border-radius: 10px;
            background: linear-gradient(135deg, #087f93, #087f93);
            color: #ffffff;
            font-weight: 800;
            cursor: pointer;
        }
        .btn:hover {
            background: linear-gradient(135deg, #11a7c0, #11a7c0);
        }

        .note {
            margin-top: 16px;
            padding: 13px;
            border-radius: 12px;
            background: #eff8fc;
            color: #1e3a8a;
            border: 1px solid #bfdbfe;
            font-size: 14px;
        }

        .back-link {
            display: inline-block;
            margin-top: 16px;
            color: #19344f;
            font-weight: 800;
            text-decoration: none;
            font-size: 14px;
        }
    </style>
<link rel="stylesheet" href="{{ asset('branding.css') }}?v=6"><link rel="stylesheet" href="{{ asset('brand-palette.css') }}?v=1"><link rel="stylesheet" href="{{ asset('admin-form-controls.css') }}?v=1">
</head>
<body class="light-mode admin-form-controls">
    <main class="login-card">
        <div class="brand">
            @include('components.gra-brand')
            <div>
                <h1>Admin Login</h1>
                <p>Sign in to your Artemis 2.0 management account.</p>
            </div>
        </div>

        <form action="{{ route('admin.login.submit') }}" method="POST">
            @csrf
            @if(session('status'))<div class="note" role="status">{{ session('status') }}</div>@endif
            
            @if ($errors->any())
                <div class="note" style="background: #fee2e2; border-color: #fca5a5; color: #991b1b; margin-bottom: 15px; margin-top: 0;">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            @if (session('error'))
                <div class="note" style="background: #fee2e2; border-color: #fca5a5; color: #991b1b; margin-bottom: 15px; margin-top: 0;">
                    {{ session('error') }}
                </div>
            @endif

            <div class="field">
                <label for="email">Email address</label>
                <input id="email" name="email" type="email" placeholder="Administrator email" autocomplete="email" required value="{{ old('email') }}">
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" name="password" type="password" placeholder="••••••••" autocomplete="current-password" required>
            </div>
            <button class="btn" type="submit">Sign In</button>
        </form>
        <a class="back-link" href="{{ route('admin.password.request') }}">Forgot password?</a>

        <div class="note">
            Sign in with your Artemis 2.0 administrator account. Administrative activity is recorded in the security audit log.
        </div>

        <a class="back-link" href="/">← Back to Artemis 2.0</a>
    </main>
</body>
</html>
