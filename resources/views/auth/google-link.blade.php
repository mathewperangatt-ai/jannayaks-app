<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Link your Google account — {{ config('app.name', 'Jannayaks') }}</title>
    <style>
        body{margin:0;font-family:ui-sans-serif,system-ui,sans-serif;background:#FDFDFC;color:#1B1B18}
        .wrap{max-width:460px;margin:0 auto;padding:40px 18px}
        .card{background:#fff;border:1px solid #e7e5df;border-radius:14px;padding:24px}
        h1{font-size:22px;margin:0 0 8px}
        .sub{color:#4b4b48;font-size:14px;margin-bottom:18px}
        .google{font-size:14px;margin-bottom:14px}
        label{display:block;font-size:13px;font-weight:600;margin:12px 0 4px}
        input[type=password]{width:100%;box-sizing:border-box;min-height:44px;padding:10px 12px;border:1px solid #e7e5df;border-radius:10px;font-size:14px}
        .btn{display:flex;width:100%;align-items:center;justify-content:center;min-height:44px;padding:12px 16px;border-radius:10px;border:1px solid #e7e5df;background:#fff;font-weight:600;color:#1B1B18;margin-top:10px;box-sizing:border-box;cursor:pointer;font-size:14px}
        .errors{background:#fbe9e9;border-left:4px solid #7a1414;padding:10px 12px;margin-bottom:14px;font-size:14px}
        .forgot{font-size:13px;margin-top:10px}
        .forgot a{color:#1B1B18}
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1>Link your Google account</h1>
        <p class="sub">To sign in with Google, confirm you control the Jannayaks account for <b>{{ $googleEmail }}</b> by entering its current password.</p>

        @if ($errors->any())
            <div class="errors">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('google.link') }}">
            @csrf
            <label for="password">Account password</label>
            <input id="password" type="password" name="password" required autofocus autocomplete="current-password">
            <button type="submit" class="btn">Link Google and sign in</button>
        </form>

        <div class="forgot"><a href="{{ route('password.request') }}">Forgot your password?</a></div>
    </div>
</div>
</body>
</html>
