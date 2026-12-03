@extends('layouts.public', ['nav' => ''])

@push('head')
<meta name="robots" content="noindex, nofollow">
@endpush
@section('title', 'Request method not allowed — Jannayaks')

@push('head')
<style>
    .e405-wrap{max-width:620px;margin:0 auto;padding:56px 22px 72px;text-align:center}
    .e405-code{font:500 15px var(--sans, sans-serif);letter-spacing:.3em;text-transform:uppercase;color:var(--saffron);margin:0 0 14px}
    .e405-title{font-family:var(--serif, Georgia, serif);font-size:clamp(30px,5vw,46px);line-height:1.15;font-weight:600;color:var(--navy);margin:0 0 14px}
    .e405-text{font-size:15.5px;color:var(--ink-soft, #6f8075);line-height:1.7;margin:0 auto 30px;max-width:44ch}
    .e405-actions{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}
    .e405-actions a{display:inline-flex;align-items:center;min-height:44px;padding:11px 22px;border-radius:6px;font-size:13px;font-weight:600;text-decoration:none}
    .e405-home{background:var(--navy);color:#fff}
    .e405-home:hover{background:var(--saffron);color:#fff}
    .e405-ghost{border:1.5px solid var(--border, #d3ddd1);color:var(--navy)}
    .e405-ghost:hover{border-color:var(--navy)}
</style>
@endpush

@section('content')
<div class="e405-wrap">
    <p class="e405-code">Error 405</p>
    <h1 class="e405-title">This address doesn't accept that request type.</h1>
    <p class="e405-text">
        The page you reached is not available through this request method. It may
        belong to a form or action that must be used from its own page.
    </p>
    <div class="e405-actions">
        <a class="e405-home" href="{{ route('home') }}">Return to the homepage</a>
        <a class="e405-ghost" href="{{ route('demo-profiles.index') }}">View Demo Profiles</a>
    </div>
</div>
@endsection
