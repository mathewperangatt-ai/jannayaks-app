<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify your email — {{ config('app.name', 'JanNayaks') }}</title>
    <style>
        body{margin:0;font-family:ui-sans-serif,system-ui,sans-serif;background:#FDFDFC;color:#1B1B18}
        .wrap{max-width:460px;margin:0 auto;padding:40px 18px}
        .card{background:#fff;border:1px solid #e7e5df;border-radius:14px;padding:24px}
        h1{font-size:22px;margin:0 0 8px}
        .sub{color:#4b4b48;font-size:14px;margin-bottom:18px}
        .status{background:#eef7f1;border-left:4px solid #3a7d44;padding:10px 12px;margin-bottom:14px;font-size:14px}
        .senderror{background:#fbe9e9;border-left:4px solid #7a1414;padding:10px 12px;margin-bottom:14px;font-size:14px}
        .linkbtn{display:flex;width:100%;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:12px 16px;border-radius:10px;border:1px solid #e7e5df;background:#fff;font-weight:600;text-decoration:none;color:#1B1B18;margin-top:10px;box-sizing:border-box;cursor:pointer;font-size:14px}
        .continue{margin-top:16px;text-align:center}
        .continue a{font-weight:600;color:#1B1B18}
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        @if (session('send_error'))
            <div class="senderror">{{ session('send_error') }}</div>
        @endif
        @if (session('verified'))
            <h1>Email verified</h1>
            <p class="sub">Your email address is confirmed. Thank you.</p>
            <a class="linkbtn" href="{{ route('apply') }}">Continue to your application</a>
        @elseif (session('status') === 'verification-link-sent')
            <h1>Verify your email address</h1>
            <p class="sub">Your verification-link request was accepted and queued — the email should arrive at <b>{{ $email }}</b> within a minute. The link expires one hour after it is sent. If it does not arrive, check your spam folder or send a new link below.</p>
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button type="submit" class="linkbtn">Send a new verification link</button>
            </form>
        @else
            @if (session('status'))
                <div class="status">{{ session('status') }}</div>
            @endif
            <h1>Verify your email address</h1>
            <p class="sub">Before you continue, confirm your email address <b>{{ $email }}</b> by clicking the verification link we sent to it. If the email does not arrive within a few minutes, check your spam folder or send a new link below.</p>
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button type="submit" class="linkbtn">Send a new verification link</button>
            </form>
        @endif
    </div>
</div>
</body>
</html>
