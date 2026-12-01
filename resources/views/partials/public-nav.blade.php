{{-- Shared public site navigation: one source for every public page
     (layouts.public, homepage, FAQ). Parameters:
       $nav          active-section marker ('gallery' | 'faq' | '' | ...)
       $withTranslate  show the Google Translate control (default true;
                       the homepage temporarily omits it)
     Carries its own nav styles and toggle script so all pages stay in
     lockstep. B15: the mobile rules keep the logo visible, prevent header
     wrapping/overflow, and keep 44px-class tap targets. --}}
<style>
    .site-nav{background:#fff;border-bottom:2px solid var(--saffron);position:sticky;top:0;z-index:100;box-shadow:0 1px 12px rgba(0,0,0,.06)}
    .nav-inner{display:flex;align-items:center;justify-content:space-between;gap:16px;height:88px;padding:0 22px;max-width:1400px;margin:0 auto;flex-wrap:nowrap;min-width:0}
    .nav-logo{display:flex;align-items:center;text-decoration:none;min-width:0}
    .nav-logo img{height:74px;width:auto;display:block}
    .nav-links{display:none;list-style:none;gap:22px;margin:0;padding:0}
    .nav-links a{font-size:13px;color:var(--gray);text-decoration:none;font-weight:500}
    .nav-links a:hover,.nav-links a[aria-current="page"]{color:var(--navy)}
    .nav-right{display:flex;align-items:center;gap:10px;min-width:0}
    .nav-login{border:1.5px solid var(--navy);color:var(--navy);padding:7px 14px;border-radius:4px;font-size:12px;font-weight:600;text-decoration:none;background:transparent;white-space:nowrap}
    .nav-cta{background:var(--navy);color:#fff;padding:8px 16px;border-radius:4px;font-size:12px;font-weight:600;text-decoration:none;white-space:nowrap}
    .nav-cta:hover{background:var(--saffron);color:#fff}
    .nav-menu-btn{display:none;border:1.5px solid var(--navy);background:#fff;color:var(--navy);border-radius:4px;font-size:17px;line-height:1;padding:9px 12px;cursor:pointer;flex-shrink:0}
    .translate-wrap{position:relative}
    .translate-btn{background:transparent;border:1px solid var(--border);color:var(--gray);padding:6px 12px;border-radius:4px;font-size:12px;font-family:var(--sans);cursor:pointer;display:flex;align-items:center;gap:5px;transition:all .2s;min-height:40px}
    .translate-btn:hover{border-color:var(--navy);color:var(--navy)}
    .translate-dropdown{display:none;position:absolute;top:calc(100% + 6px);right:0;background:#fff;border:1px solid var(--border);border-radius:8px;box-shadow:0 4px 20px rgba(0,0,0,.1);min-width:160px;z-index:200}
    .translate-dropdown.open{display:block}
    .translate-dropdown a{display:block;padding:12px 16px;font-size:13px;color:var(--charcoal);text-decoration:none;transition:background .15s;min-height:44px}
    .translate-dropdown a:hover{background:var(--light);color:var(--charcoal)}
    .translate-dropdown a:first-child{border-radius:8px 8px 0 0}
    .translate-dropdown a:last-child{border-radius:0 0 8px 8px}
    @media (min-width:900px){.nav-links{display:flex}.nav-menu-btn{display:none !important}.nav-links .nav-signin-mobile{display:none}}
    @media (max-width:899px){
        .nav-menu-btn{display:inline-flex;align-items:center}
        .nav-right .nav-login{display:none}
        .translate-label{display:none}
        .translate-btn{padding:8px 10px;min-width:44px;justify-content:center}
        .nav-links{display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border-bottom:2px solid var(--saffron);flex-direction:column;gap:0;padding:8px 0;margin:0;box-shadow:0 12px 24px rgba(0,0,0,.08)}
        .nav-links.open{display:flex}
        .nav-links li{list-style:none;width:100%}
        .nav-links a{display:block;padding:13px 22px;font-size:15px;overflow-wrap:anywhere}
    }
    @media (max-width:640px){
        .nav-inner{height:76px;padding:0 14px;gap:10px}
        .nav-logo img{height:50px}
    }
    @media (max-width:479px){
        .nav-inner{gap:8px;padding:0 12px}
        .nav-logo img{height:44px}
        .nav-login{display:none}
        .nav-cta{padding:6px 10px;font-size:11.5px}
        .translate-btn{padding:6px 8px;min-width:40px}
    }
    @media (max-width:374px){
        .nav-logo img{height:36px}
        .nav-cta{padding:6px 8px}
    }
</style>
<header class="site-nav">
    <div class="nav-inner">
        <a class="nav-logo" href="{{ route('home') }}">
            <img src="{{ asset('branding/jannayaks-logo-lives-that-inspire.webp') . '?v=5' }}" alt="Jannayaks — Lives That Inspire">
        </a>
        <button type="button" class="nav-menu-btn" id="publicNavBtn" aria-expanded="false" aria-controls="publicNavLinks" aria-label="Open menu">☰</button>
        <ul class="nav-links" id="publicNavLinks">
            <li><a href="{{ route('home') }}" data-nav-close>Home</a></li>
            <li><a href="{{ route('gallery.index') }}" @if(($nav ?? '') === 'gallery') aria-current="page" @endif data-nav-close>Gallery</a></li>
            <li><a href="{{ route('home') }}#hiw" data-nav-close>How It Works</a></li>
            <li><a href="{{ route('faq-charges') }}" @if(($nav ?? '') === 'faq') aria-current="page" @endif data-nav-close>Charges &amp; FAQs</a></li>
            <li class="nav-signin-mobile"><a href="{{ route('login') }}" data-nav-close>Sign In</a></li>
        </ul>
        <div class="nav-right">
            @if(($withTranslate ?? true))
                @include('partials.translate-control')
            @endif
            <a class="nav-login" href="{{ route('login') }}">Sign In</a>
            <a class="nav-cta" href="{{ route('apply') }}">Create Profile</a>
        </div>
    </div>
</header>
<script>
(function(){
    var btn = document.getElementById('publicNavBtn');
    var links = document.getElementById('publicNavLinks');
    if (!btn || !links) return;
    function setOpen(open){
        links.classList.toggle('open', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    }
    btn.addEventListener('click', function(e){
        e.stopPropagation();
        setOpen(!links.classList.contains('open'));
    });
    document.addEventListener('click', function(e){
        if (!e.target.closest('.site-nav')) setOpen(false);
    });
    document.addEventListener('keydown', function(e){
        if (e.key === 'Escape') setOpen(false);
    });
    links.querySelectorAll('[data-nav-close]').forEach(function(a){
        a.addEventListener('click', function(){ setOpen(false); });
    });
})();
</script>
