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
    p{margin:10px 0}
    label{display:block;margin:12px 0 4px}
    input{width:100%;box-sizing:border-box;padding:12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:18px;letter-spacing:.35em;text-align:center}
    input[type="password"]{letter-spacing:normal;text-align:left;font-size:16px}
    button{width:100%;padding:12px;background:#0f1f3d;color:#fff;border:0;border-radius:8px;font-size:16px;font-weight:600;cursor:pointer;margin-top:8px}
    .note{font-size:13px;color:#475569;background:#f1f5f9;border:1px solid #e2e8f0;border-radius:6px;padding:8px 10px;margin:12px 0}
    hr{border:0;border-top:1px solid #e2e8f0;margin:16px 0}
    .warn{font-size:12.5px;color:#7c2d12;background:#fef3c7;border:1px solid #fcd34d;border-radius:6px;padding:8px 10px;margin:12px 0}
  </style>
</head>
<body>
  <div class="card">
    @if ($mode === 'enroll')
      <h1>Two-factor enrollment required</h1>
      <p>Set up your authenticator app for the <strong>Jannayaks Security Administrator</strong> account. This is mandatory before you can access the administration panel.</p>
      @if (session('security.totp_pending_enrollment'))
        <h2>Enrollment in progress</h2>
        <p>Enter the 6-digit code from your authenticator app to confirm the enrollment you began. The setup key is the one you entered when you began.</p>
        <form method="post" action="{{ route('security.totp.confirm') }}">
          @csrf
          <label for="code">Enter the 6-digit code to confirm</label>
          <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
          <button type="submit">Confirm and continue</button>
        </form>
        <div class="note">Lost the setup key or your recovery codes? Begin enrollment again below — new ones will be generated and the previous ones discarded.</div>
      @endif
      <form method="post" action="{{ route('security.totp.begin') }}">
        @csrf
        <button type="submit">{{ session('security.totp_pending_enrollment') ? 'Begin enrollment again' : 'Begin enrollment' }}</button>
      </form>
    @else
      <h1>Two-factor authentication is active</h1>
      @if (session('security.totp_pending_enrollment'))
        <h2>Replacement in progress</h2>
        <p>Enter the 6-digit code from your new authenticator app to confirm the replacement you began. Your current authenticator keeps working until the replacement is confirmed.</p>
        <form method="post" action="{{ route('security.totp.confirm') }}">
          @csrf
          <label for="code">Enter the 6-digit code from the new authenticator</label>
          <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
          <button type="submit">Confirm replacement</button>
        </form>
        <div class="note">Lost the new setup key or recovery codes? Begin the replacement again below with your current password — new ones will be generated and the previous ones discarded.</div>
      @endif
      <form method="post" action="{{ route('security.totp.begin') }}">
        @csrf
        <label for="password">Current password (required to begin a replacement)</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button type="submit">Begin replacement</button>
      </form>
    @endif
  </div>
</body>
</html>
