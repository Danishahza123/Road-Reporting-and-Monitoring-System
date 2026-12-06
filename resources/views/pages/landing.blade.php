<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Road Report — Report road hazards. Get them fixed.</title>
<meta name="description" content="Road Report lets anyone report potholes, broken lights and road hazards with a photo and GPS location, then track the repair from report to resolution.">
@include('partials.pwa-head')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('landing.css') }}?v={{ filemtime(public_path('landing.css')) }}">
</head>
<body class="lp">

<!-- ================= NAV ================= -->
<header class="lp-nav" id="lpNav">
  <div class="lp-container lp-nav-inner">
    <a href="{{ route('home') }}" class="lp-brand">
      <span class="lp-brand-mark lp-brand-mark-app">
        <img src="{{ asset('icons/icon.svg') }}" alt="" width="36" height="36">
      </span>
      Road Report
    </a>
    <nav class="lp-links" aria-label="Primary">
      <a href="#how">How it works</a>
      <a href="#features">Features</a>
      <a href="{{ route('about') }}">About</a>
      <a href="{{ route('contact') }}">Contact</a>
    </nav>
    <button type="button" class="lp-btn lp-btn-glass lp-install" data-pwa-install hidden>
      <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>
      Install app
    </button>
    <div class="lp-nav-cta" data-guest>
      <a href="{{ route('dashboard') }}" class="lp-btn lp-btn-ghost">Sign in</a>
      <a href="{{ route('dashboard') }}?mode=register" class="lp-btn lp-btn-primary">Get started</a>
    </div>
    <div class="lp-nav-cta" data-user hidden>
      <a href="{{ route('dashboard') }}" class="lp-btn lp-btn-primary">Open dashboard</a>
    </div>
  </div>
</header>

<!-- ================= HERO ================= -->
<section class="lp-hero" style="--hero-img: url('{{ asset('road-reporting-background.png') }}')">
  <div class="lp-container lp-hero-inner">
    <!-- Guest greeting -->
    <div data-guest>
      <p class="lp-eyebrow"><span class="lp-dot"></span> Community road safety platform</p>
      <h1>Welcome to <span class="lp-highlight">Road Report</span></h1>
      <p class="lp-lede">Spot a pothole, a broken streetlight or a fallen tree? Snap a photo, pin the location, and follow it all the way to repair. Safer roads start with one report.</p>
    </div>
    <!-- Signed-in greeting (name filled in by script below) -->
    <div data-user hidden>
      <p class="lp-eyebrow"><span class="lp-dot"></span> <span data-greeting>Hello</span> — you're signed in<span data-user-role></span></p>
      <h1>Welcome, <span class="lp-highlight" data-user-name>friend</span></h1>
      <p class="lp-lede">Good to have you on Road Report. Report a new hazard, check on the issues you've already flagged, or see what's happening on the roads around you.</p>
    </div>

    <div class="lp-hero-cta" data-guest>
      <a href="{{ route('dashboard') }}?mode=register" class="lp-btn lp-btn-primary lp-btn-lg">
        Report an issue
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
      </a>
      <a href="{{ route('dashboard') }}" class="lp-btn lp-btn-glass lp-btn-lg">I already have an account</a>
    </div>
    <div class="lp-hero-cta" data-user hidden>
      <a href="{{ route('dashboard') }}" class="lp-btn lp-btn-primary lp-btn-lg">
        Go to my dashboard
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
      </a>
      <button type="button" class="lp-btn lp-btn-glass lp-btn-lg" onclick="lpLogout()">Sign out</button>
    </div>

    <ul class="lp-hero-points">
      <li>Photo evidence</li>
      <li>GPS‑tagged location</li>
      <li>Live status updates</li>
    </ul>
  </div>
  <div class="lp-road-line" aria-hidden="true"></div>
</section>

<!-- ================= HOW IT WORKS ================= -->
<section class="lp-section" id="how">
  <div class="lp-container">
    <header class="lp-section-head">
      <p class="lp-kicker">How it works</p>
      <h2>From pothole to patched in three steps</h2>
    </header>

    <ol class="lp-steps">
      <li class="lp-step">
        <span class="lp-step-num">01</span>
        <h3>Report</h3>
        <p>Describe the hazard, choose its type and attach a photo straight from your phone's camera.</p>
      </li>
      <li class="lp-step">
        <span class="lp-step-num">02</span>
        <h3>Pin it</h3>
        <p>Your location is detected automatically and dropped on the map, so crews know exactly where to go.</p>
      </li>
      <li class="lp-step">
        <span class="lp-step-num">03</span>
        <h3>Track it</h3>
        <p>Follow your report from <em>Pending</em> to <em>In progress</em> to <em>Resolved</em>, with updates sent to you.</p>
      </li>
    </ol>
  </div>
</section>

<!-- ================= FEATURES ================= -->
<section class="lp-section lp-section-alt" id="features">
  <div class="lp-container lp-split">
    <div class="lp-split-copy">
      <p class="lp-kicker">Built for everyone on the road</p>
      <h2>One platform for citizens and the teams who fix things</h2>
      <p class="lp-muted">Residents get a simple way to be heard. Road authorities get a clear, mapped queue of every issue, prioritised and ready to act on.</p>
      <a href="{{ route('dashboard') }}?mode=register" class="lp-btn lp-btn-primary" data-guest>Create a free account</a>
    </div>

    <div class="lp-features">
      <article class="lp-feature">
        <span class="lp-feature-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/></svg></span>
        <h3>Photo proof</h3>
        <p>Every report can carry a photo so nothing is lost in translation.</p>
      </article>
      <article class="lp-feature">
        <span class="lp-feature-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 6 9 3 15 6 21 3 21 18 15 21 9 18 3 21"/><line x1="9" x2="9" y1="3" y2="18"/><line x1="15" x2="15" y1="6" y2="21"/></svg></span>
        <h3>Live map</h3>
        <p>See every reported hazard plotted on an interactive map.</p>
      </article>
      <article class="lp-feature">
        <span class="lp-feature-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg></span>
        <h3>Status updates</h3>
        <p>Get notified the moment your report moves forward.</p>
      </article>
      <article class="lp-feature">
        <span class="lp-feature-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/></svg></span>
        <h3>Admin console</h3>
        <p>Authorities review, prioritise and resolve reports in one place.</p>
      </article>
    </div>
  </div>
</section>

<!-- ================= CTA BAND ================= -->
<section class="lp-cta">
  <div class="lp-container lp-cta-inner">
    <div>
      <h2>Seen something on the road?</h2>
      <p>It takes less than a minute to report it.</p>
    </div>
    <a href="{{ route('dashboard') }}?mode=register" class="lp-btn lp-btn-light lp-btn-lg" data-guest>Start reporting</a>
    <a href="{{ route('dashboard') }}" class="lp-btn lp-btn-light lp-btn-lg" data-user hidden>Go to dashboard</a>
  </div>
</section>

<!-- ================= FOOTER ================= -->
<footer class="lp-footer">
  <div class="lp-container lp-footer-inner">
    <div class="lp-brand lp-brand-sm">
      <span class="lp-brand-mark lp-brand-mark-app">
        <img src="{{ asset('icons/icon.svg') }}" alt="" width="36" height="36">
      </span>
      Road Report
    </div>
    <nav class="lp-footer-links" aria-label="Footer">
      <a href="{{ route('about') }}">About</a>
      <a href="{{ route('contact') }}">Contact</a>
      <a href="{{ route('dashboard') }}">Sign in</a>
    </nav>
    <p class="lp-copy">&copy; {{ date('Y') }} Road Report. All rights reserved.</p>
  </div>
</footer>

<script>
  // Swap CTAs for signed-in users (the app keeps the session in localStorage).
  (function () {
    var user = null;
    try { user = JSON.parse(localStorage.getItem('user')); } catch (e) {}
    if (user) {
      document.querySelectorAll('[data-guest]').forEach(function (el) { el.hidden = true; });
      document.querySelectorAll('[data-user]').forEach(function (el) { el.hidden = false; });
      var name = (user.name || '').trim();
      document.querySelectorAll('[data-user-name]').forEach(function (el) {
        if (name) el.textContent = name;
      });
      var h = new Date().getHours();
      var greeting = h < 12 ? 'Good morning' : (h < 18 ? 'Good afternoon' : 'Good evening');
      document.querySelectorAll('[data-greeting]').forEach(function (el) { el.textContent = greeting; });
      if (user.role) {
        document.querySelectorAll('[data-user-role]').forEach(function (el) { el.textContent = ' as ' + user.role; });
      }
      document.title = 'Welcome, ' + (name || 'back') + ' — Road Report';
    }
    window.lpLogout = function () {
      localStorage.clear();
      location.reload();
    };
    // Solid nav background once the user scrolls past the top of the hero.
    var nav = document.getElementById('lpNav');
    var onScroll = function () { nav.classList.toggle('is-scrolled', window.scrollY > 24); };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  })();
</script>
</body>
</html>
