{{-- Shared branding header for the authentication pages (login, register,
     forgot/reset password): approved logo linked to the homepage and a
     route back to the public website. Self-contained styles. --}}
<div class="auth-brand">
    <a class="auth-brand-logo" href="{{ route('home') }}" aria-label="Jannayaks home">
        <img src="{{ asset('branding/jannayaks-logo-lives-that-inspire.webp') . '?v=5' }}" alt="Jannayaks — Lives That Inspire">
    </a>
    <a class="auth-brand-back" href="{{ route('home') }}">&larr; Back to jannayaks.in</a>
</div>
<style>
    .auth-brand{max-width:460px;margin:0 auto 4px;padding:26px 18px 0;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
    .auth-brand-logo{display:inline-flex;align-items:center;text-decoration:none}
    .auth-brand-logo img{height:52px;width:auto;display:block}
    .auth-brand-back{font-size:13px;font-weight:600;color:#1B1B18;text-decoration:none;border-bottom:1.5px solid #C0762E;padding-bottom:2px}
    .auth-brand-back:hover{color:#C0762E}
    @media(max-width:420px){.auth-brand{justify-content:center}.auth-brand-back{order:2;width:100%;text-align:center}}
</style>
