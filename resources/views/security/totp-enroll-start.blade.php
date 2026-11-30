<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Jannayaks — Two-factor enrollment</title>
  <style>
    body{margin:0;background:#faf6ee;font:16px/1.6 "DM Sans",system-ui,sans-serif;color:#1f2937;display:grid;place-items:center;min-height:100vh}
    .card{background:#fff;border:1.5px solid #1f5f8b;border-radius:12px;padding:32px;max-width:460px;width:calc(100% - 32px)}
    h1{font-size:20px;margin:0 0 12px;color:#0f1f3d}
    h2{font-size:16px;margin:16px 0 8px;color:#0f1f3d}
    code,.mono{font-family:ui-monospace,monospace;background:#f1f5f9;padding:2px 6px;border-radius:4px;word-break:break-all}
    p{margin:10px 0}
    label{display:block;margin:12px 0 4px}
    input{width:100%;box-sizing:border-box;padding:12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:18px;letter-spacing:.35em;text-align:center}
    input[type="password"]{letter-spacing:normal;text-align:left;font-size:16px}
    button{width:100%;padding:12px;background:#0f1f3d;color:#fff;border:0;border-radius:8px;font-size:16px;font-weight:600;cursor:pointer;margin-top:8px}
    .warn{font-size:12.5px;color:#7c2d12;background:#fef3c7;border:1px solid #fcd34d;border-radius:6px;padding:8px 10px;margin:12px 0}
  </style>
</head>
<body>
  <div class="card">
    @if ($mode === 'enroll')
      <h1>Two-factor enrollment required</h1>
      <p>Set up your authenticator app for the <strong>Jannayaks Security Administrator</strong> account. This is mandatory before you can access the administration panel.</p>
      @if ($pendingSecret)
        <h2>Enrollment in progress</h2>
        <p>Enter this setup key in your authenticator app. It was generated when you began enrollment:</p>
        <p><code>{{ $pendingSecret }}</code></p>
        <div class="warn"><strong>Recovery codes were displayed once when the enrollment began and cannot be shown again.</strong> If you no longer have them, begin enrollment again to generate new ones.</div>
        <form method="post" action="{{ route('security.totp.confirm') }}">
          @csrf
          <label for="code">Enter the 6-digit code to confirm</label>
          <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
          <button type="submit">Confirm and continue</button>
        </form>
      @else
        <p>Begin enrollment to generate your personal setup key and single-use recovery codes. Your current login is not affected until you confirm a code from your authenticator app.</p>
        <form method="post" action="{{ route('security.totp.begin') }}">
          @csrf
          <button type="submit">Begin enrollment</button>
        </form>
      @endif
    @else
      <h1>Two-factor authentication is active</h1>
      @if ($pendingSecret)
        <h2>Replacement in progress</h2>
        <p>Your current authenticator keeps working until the replacement is confirmed.</p>
        <p>Enter this setup key in your new authenticator app:</p>
        <p><code>{{ $pendingSecret }}</code></p>
        <div class="warn"><strong>The new recovery codes were displayed once when the replacement began and cannot be shown again.</strong> If you no longer have them, begin the replacement again to generate new ones.</div>
        <form method="post" action="{{ route('security.totp.confirm') }}">
          @csrf
          <label for="code">Enter the 6-digit code from the new authenticator</label>
          <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
          <button type="submit">Confirm replacement</button>
        </form>
      @else
        <p>To replace your authenticator, confirm your current password. Your existing authenticator keeps working until the replacement is confirmed; afterwards the new recovery codes replace the old ones.</p>
        <form method="post" action="{{ route('security.totp.begin') }}">
          @csrf
          <label for="password">Current password</label>
          <input id="password" name="password" type="password" autocomplete="current-password" required autofocus>
          <button type="submit">Begin replacement</button>
        </form>
      @endif
    @endif
  </div>
</body>
</html>
