{{-- Legacy migrated page: converted from public/index.html --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Road Report</title>
<meta name="description" content="Report potholes and road hazards with a photo and GPS location, then follow the repair until it is fixed.">
@include('partials.pwa-head')
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/lucide@0.263.0/dist/umd/lucide.min.js"></script><script src="https://unpkg.com/lucide@latest"></script>

{{-- Legacy assets --}}
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>window.HOME_URL = "{{ route('home') }}";</script>
<script src="{{ asset('report-map.js') }}?v={{ filemtime(public_path('report-map.js')) }}"></script>
<script src="{{ asset('data_sdk.js') }}?v={{ filemtime(public_path('data_sdk.js')) }}"></script>
<script src="{{ asset('app.js') }}?v={{ filemtime(public_path('app.js')) }}"></script>
<link rel="stylesheet" href="{{ asset('index.css') }}?v={{ filemtime(public_path('index.css')) }}">

</head>
<body>
<!-- ================= LOGIN ================= -->
<div id="loginModal" class="login-modal" style="background-image: url('{{ asset('login-bg.png') }}'); background-size: cover; background-position: center;">
  <div class="login-box">
    <div class="login-grid"></div>

    <div class="login-logo">
      <div class="login-avatar login-avatar-app">
        <img src="{{ asset('icons/icon.svg') }}" alt="" width="56" height="56">
      </div>
      <h2>Road Report</h2>
      <p>Urban hazard intelligence console</p>
    </div>

    <div class="tab-toggle">
      <button class="tab-btn active" id="tab-login-btn" onclick="showLogin()">Login</button>
      <button class="tab-btn" id="tab-register-btn" onclick="showRegister()">Register</button>
    </div>

    <!-- LOGIN FORM -->
    <div id="loginForm">
      <p class="login-form-title">Welcome back</p>
      <div class="form-group">
        <label>Email Address</label>
        <div class="input-wrap">
          <i data-lucide="mail" class="input-icon"></i>
          <input id="email" type="email" placeholder="you@example.com" class="form-input with-icon">
        </div>
      </div>
      <div class="form-group">
        <label>Password</label>
        <div class="input-wrap">
          <i data-lucide="lock" class="input-icon"></i>
          <input id="password" type="password" placeholder="••••••••" class="form-input with-icon with-toggle" autocomplete="current-password">
          @include('partials.password-toggle', ['target' => 'password'])
        </div>
      </div>
      <button class="btn-primary" onclick="login()">
        <i data-lucide="log-in"></i>
        <span>Sign In</span>
      </button>
    </div>

    <!-- REGISTER FORM -->
    <div id="registerForm" class="hidden">
      <p class="login-form-title">Create account</p>
      <div class="form-group">
        <label>Full Name</label>
        <div class="input-wrap">
          <i data-lucide="user" class="input-icon"></i>
          <input id="regName" placeholder="Your full name" class="form-input with-icon">
        </div>
      </div>
      <div class="form-group">
        <label>Email Address</label>
        <div class="input-wrap">
          <i data-lucide="mail" class="input-icon"></i>
          <input id="regEmail" type="email" placeholder="you@example.com" class="form-input with-icon">
        </div>
      </div>
      <div class="form-group">
        <label for="regPhone">Phone Number</label>
        <div class="input-wrap">
          <i data-lucide="phone" class="input-icon"></i>
          <input id="regPhone" type="tel" autocomplete="tel" placeholder="Include country code, e.g. +60 12-345 6789" class="form-input with-icon" required>
        </div>
      </div>
      <div class="form-group">
        <label>Password</label>
        <div class="input-wrap">
          <i data-lucide="lock" class="input-icon"></i>
          <input id="regPassword" type="password" placeholder="At least 8 characters" minlength="8" class="form-input with-icon with-toggle" autocomplete="new-password">
          @include('partials.password-toggle', ['target' => 'regPassword'])
        </div>
      </div>
      <button class="btn-primary" onclick="register()">
        <i data-lucide="user-plus"></i>
        <span>Create Account</span>
      </button>
    </div>

  </div>
</div>

<!-- ================= APP ================= -->
<div id="app" class="app-layout hidden">
  <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="closeSidebar()"></div>

  <!-- SIDEBAR -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-profile">
      <div class="profile-avatar-wrap">
        <div class="profile-avatar">
          <i data-lucide="user"></i>
        </div>
        <div class="online-dot"></div>
      </div>
      <p class="profile-welcome">WELCOME</p>
      <p class="profile-name" id="user-display-name">User</p>
      <p class="profile-role" id="user-display-role">Member</p>
    </div>

    <p class="nav-section-label">NAVIGATION</p>
    <nav class="nav-links">
      <button class="nav-item active" id="nav-dashboard" onclick="switchSection('dashboard')">
        <i data-lucide="layout-dashboard"></i>
        <span>Dashboard</span>
      </button>
      <button class="nav-item" id="nav-report" onclick="switchSection('report')">
        <i data-lucide="file-plus"></i>
        <span>Report Issue</span>
      </button>
      <button class="nav-item" id="nav-myreports" onclick="switchSection('myreports')">
        <i data-lucide="clipboard-list"></i>
        <span>My Reports</span>
      </button>
      <button class="nav-item" id="nav-profile" onclick="switchSection('profile')">
        <i data-lucide="user-cog"></i>
        <span>Profile</span>
      </button>
      <button class="nav-item" id="nav-admin" onclick="switchSection('admin')">
        <i data-lucide="shield-check"></i>
        <span>Admin Panel</span>
      </button>
      <button class="nav-item" id="nav-users" onclick="switchSection('users')">
        <i data-lucide="users-round"></i>
        <span>Users</span>
      </button>
      <button class="nav-item" type="button" data-pwa-install hidden>
        <i data-lucide="download"></i>
        <span>Install app</span>
      </button>
      <button class="nav-item nav-logout" onclick="logout()">
        <i data-lucide="log-out"></i>
        <span>Logout</span>
      </button>
    </nav>

    <div class="sidebar-footer">© 2014 – 2026 Road Report System</div>
  </aside>

  <!-- MAIN LAYOUT -->
  <div class="main-layout">

    <!-- Top Bar -->
    <header class="top-bar">
      <div class="topbar-left">
        <button class="mobile-menu-btn" type="button" onclick="toggleSidebar()" aria-label="Open navigation">
          <i data-lucide="menu"></i>
        </button>
        <span class="status-chip"><span></span> Live System</span>
        <span class="topbar-title" id="topbar-section-title">Dashboard</span>
      </div>
      <div class="topbar-right">
        <div class="admin-bell hidden" id="admin-bell">
          <button type="button" class="admin-bell-button" id="admin-bell-button" onclick="toggleAdminBell()" aria-label="Admin notifications" aria-haspopup="true" aria-expanded="false">
            <i data-lucide="bell"></i>
            <span class="admin-bell-count hidden" id="admin-bell-count">0</span>
          </button>
          <div class="admin-bell-panel hidden" id="admin-bell-panel" role="dialog" aria-label="Notifications">
            <div class="admin-bell-header">
              <strong>Community alerts</strong>
              <button type="button" class="btn-sm btn-view" onclick="markAllAdminAlertsRead()">Mark all read</button>
            </div>
            <div id="admin-bell-list" class="admin-bell-list"></div>
          </div>
        </div>
        <div class="admin-toast hidden" id="admin-toast" role="status" aria-live="polite"></div>
        <div class="topbar-user-avatar">
          <i data-lucide="user"></i>
        </div>
      </div>
    </header>

    <!-- CONTENT -->
    <main class="content-area">

      <!-- DASHBOARD -->
      <section id="section-dashboard" class="content-section active">
        <div class="section-header command-header">
          <div>
            <p class="eyebrow" id="dashboard-eyebrow">Road Network Control</p>
            <h1 class="section-title">Dashboard</h1>
            <p class="section-subtitle" id="dashboard-subtitle">Real-time view of reported road issues and response status.</p>
          </div>
          <div class="header-telemetry">
            <span>Network Health</span>
            <strong>Active</strong>
          </div>
        </div>

        <div class="stats-grid">
          <div class="stat-card stat-total">
            <div class="stat-icon-wrap"><i data-lucide="database"></i></div>
            <div>
              <p class="stat-label">Total Reports</p>
              <p class="stat-value" id="dash-total">0</p>
            </div>
          </div>
          <div class="stat-card stat-pending">
            <div class="stat-icon-wrap"><i data-lucide="radar"></i></div>
            <div>
              <p class="stat-label">Pending</p>
              <p class="stat-value" id="dash-pending">0</p>
            </div>
          </div>
          <div class="stat-card stat-resolved">
            <div class="stat-icon-wrap"><i data-lucide="shield-check"></i></div>
            <div>
              <p class="stat-label">Resolved</p>
              <p class="stat-value" id="dash-resolved">0</p>
            </div>
          </div>
          <div class="stat-card stat-critical">
            <div class="stat-icon-wrap"><i data-lucide="triangle-alert"></i></div>
            <div>
              <p class="stat-label">Critical</p>
              <p class="stat-value" id="dash-critical">0</p>
            </div>
          </div>
        </div>

        <div class="incident-explorer">
          <div class="incident-map-panel">
            <div class="incident-map-heading"><div><p class="eyebrow">Community reports</p><h2>Incident map</h2></div><button type="button" class="btn-sm btn-view" id="map-fit">Show all</button></div>
            <div class="incident-map-filters">
              <input id="map-search" class="form-input" type="search" placeholder="Search reports or locations" aria-label="Search map reports">
              <select id="map-severity" class="form-select" aria-label="Filter map severity"><option value="">All severities</option><option>critical</option><option>high</option><option>medium</option><option>low</option></select>
              <select id="map-status" class="form-select" aria-label="Filter map status"><option value="">All statuses</option><option>new</option><option>pending</option><option>approved</option><option>rejected</option><option>resolved</option></select>
            </div>
            <div class="incident-map-filters">
              <button type="button" class="btn-sm btn-view" id="map-near-me">Near me</button>
              <select id="map-radius" class="form-select" aria-label="Nearby report radius"><option value="500">Within 500 m</option><option value="1000">Within 1 km</option><option value="3000" selected>Within 3 km</option><option value="5000">Within 5 km</option><option value="10000">Within 10 km</option><option value="25000">Within 25 km</option></select>
              <button type="button" class="btn-sm btn-view" id="map-clear-radius" disabled>Clear radius</button>
              <span id="map-location-status" class="location-status" role="status">Choose Near me to find reports around your current location.</span>
            </div>
            <div id="incident-map" aria-label="Community road incident map"></div>
            <div class="incident-map-footer"><span><b style="color:var(--critical)">●</b> Critical &nbsp; <b style="color:var(--high)">●</b> High &nbsp; <b style="color:var(--medium)">●</b> Medium &nbsp; <b style="color:var(--low)">●</b> Low &nbsp; <b style="color:var(--success)">●</b> Resolved</span><span id="map-count" role="status">Loading reports…</span></div>
          </div>
          <aside class="incident-details" aria-label="Incident details">
            <div class="incident-map-heading"><h2>Incident details</h2><button type="button" id="map-close" class="btn-sm btn-view" aria-label="Clear selected incident">×</button></div>
            <div id="map-details" aria-live="polite"></div>
            <div id="map-report-list" class="map-report-list" aria-label="Reports on the map"></div>
          </aside>
        </div>

        <div class="panel-shell">
          <div class="panel-title">
            <div>
              <p class="eyebrow">Latest Signals</p>
              <h2 id="dashboard-panel-title">Recent Reports</h2>
            </div>
            <i data-lucide="activity"></i>
          </div>
          <div class="reports-list" id="dashboard-list"></div>
        </div>
      </section>

      <!-- REPORT -->
      <section id="section-report" class="content-section">
        <div class="section-header command-header">
          <div>
            <p class="eyebrow">Incident Intake</p>
            <h1 class="section-title">Report Issue</h1>
            <p class="section-subtitle">Submit hazard data directly into the road response queue.</p>
          </div>
        </div>

        <div class="report-layout">
          <div class="form-card">
            <div class="form-card-header">
              <i data-lucide="file-plus-2"></i>
              <h3>New Road Issue</h3>
            </div>
            <div class="form-body">
              <div class="form-group">
                <label for="input-location">Location</label>
                <div class="input-wrap" style="position:relative; flex-direction:column; align-items:stretch;">
                  <div style="position:relative; display:flex; align-items:center;">
                    <i data-lucide="map-pin" class="input-icon" style="top:50%; transform:translateY(-50%);"></i>
                    <input id="input-location" placeholder="Start typing an address…" class="form-input with-icon" autocomplete="off">
                  </div>
                  <ul id="location-suggestions" class="location-autocomplete-list" style="display:none;"></ul>
                </div>
                <input id="input-latitude" type="hidden">
                <input id="input-longitude" type="hidden">
                <div class="location-actions">
                  <button type="button" class="btn-location" onclick="useCurrentLocation()">
                    <i data-lucide="crosshair"></i>
                    <span>Use Current Location</span>
                  </button>
                  <span id="location-status" class="location-status">Manual location</span>
                </div>
              </div>

              <div class="form-group">
                <label for="input-description">Description</label>
                <textarea id="input-description" placeholder="Describe the pothole, broken light, flood risk, or road damage." class="form-input form-textarea"></textarea>
              </div>

              <div class="form-group">
                <label for="input-proof-photo">Photo Proof</label>
                <div class="proof-source-actions">
                  <label class="file-drop" for="input-proof-photo">
                    <i data-lucide="image-plus"></i>
                    <span id="proof-photo-label">Upload JPG, PNG, or WebP evidence</span>
                  </label>
                  <button type="button" class="btn-camera" id="open-camera-button" onclick="startRoadCamera()">
                    <i data-lucide="camera"></i>
                    <span>Open Camera</span>
                  </button>
                </div>
                <input id="input-proof-photo" type="file" accept="image/jpeg,image/png,image/webp" class="file-input" onchange="setProofLabel()">

                <div id="camera-panel" class="camera-panel hidden">
                  <div class="camera-viewport">
                    <video id="road-camera" autoplay playsinline muted aria-label="Road camera preview"></video>
                    <div class="camera-guide" aria-hidden="true"><span>Point at the damaged road surface</span></div>
                  </div>
                  <div class="camera-controls">
                    <button type="button" class="btn-camera-capture" onclick="captureRoadPhoto()">
                      <i data-lucide="scan-line"></i>
                      <span>Capture &amp; Detect</span>
                    </button>
                    <button type="button" class="btn-camera-close" onclick="stopRoadCamera()">Close</button>
                  </div>
                </div>

                <canvas id="road-camera-canvas" class="hidden" aria-hidden="true"></canvas>
                <div id="proof-preview" class="proof-preview hidden">
                  <img id="proof-preview-image" alt="Selected road evidence preview">
                  <canvas id="proof-annotated-canvas" class="hidden" aria-label="YOLO road-defect detections"></canvas>
                  <button type="button" class="proof-remove" onclick="clearProofPhoto()" aria-label="Remove selected photo">
                    <i data-lucide="x"></i>
                  </button>
                </div>

                <div id="defect-detection-result" class="detection-result hidden" role="status" aria-live="polite">
                  <i data-lucide="scan-search"></i>
                  <div>
                    <strong id="defect-detection-title">Analysing road surface...</strong>
                    <p id="defect-detection-detail">On-device visual screening; review the result before submitting.</p>
                    <div id="defect-detection-classes" class="detection-classes"></div>
                    <div id="maintenance-advice" class="maintenance-advice hidden">
                      <strong>Maintenance recommendation</strong>
                      <ul id="maintenance-actions"></ul>
                      <p id="maintenance-rationale"></p>
                    </div>
                  </div>
                </div>
                <p class="camera-note">Camera access requires permission and works on localhost or HTTPS. YOLO and Ollama results are advisory and require a qualified inspection.</p>
              </div>

              <div class="form-row">
                <div class="form-group">
                  <label for="input-severity">Severity</label>
                  <select id="input-severity" class="form-select">
                    <option value="low">Low</option>
                    <option value="medium">Medium</option>
                    <option value="high">High</option>
                    <option value="critical">Critical</option>
                  </select>
                </div>

                <div class="form-group">
                  <label for="input-reporter">Reporter</label>
                  <div class="input-wrap">
                    <i data-lucide="user-round" class="input-icon"></i>
                    <input id="input-reporter" placeholder="Auto-linked to your account" class="form-input with-icon">
                  </div>
                </div>
              </div>

              <div id="nearby-reports" class="nearby-reports hidden" aria-live="polite"></div>
              <button class="btn-submit" onclick="submitReport()">
                <i data-lucide="send"></i>
                <span>Transmit Report</span>
              </button>

              <div id="success-message" class="success-alert hidden">
                <i data-lucide="circle-check"></i>
                <div>
                  <p class="success-title">Report submitted</p>
                  <p class="success-sub">The issue is now stored in road_report.</p>
                </div>
              </div>
            </div>
          </div>

          <aside class="intel-card">
            <p class="eyebrow">Priority Matrix</p>
            <h2>Severity Signal</h2>
            <div class="intel-row"><span>Critical</span><strong>Immediate</strong></div>
            <div class="intel-row"><span>High</span><strong>Urgent</strong></div>
            <div class="intel-row"><span>Medium</span><strong>Monitor</strong></div>
            <div class="intel-row"><span>Low</span><strong>Routine</strong></div>
          </aside>
        </div>
      </section>

      <!-- MY REPORTS -->
      <section id="section-myreports" class="content-section">
        <div class="section-header command-header">
          <div>
            <p class="eyebrow">Personal Queue</p>
            <h1 class="section-title">My Reports</h1>
            <p class="section-subtitle">Track every issue submitted from your account.</p>
          </div>
        </div>
        <div class="panel-shell">
          <div class="reports-list" id="myreports-list"></div>
        </div>
      </section>

      <!-- PROFILE -->
      <section id="section-profile" class="content-section">
        <div class="section-header command-header">
          <div>
            <p class="eyebrow">Identity</p>
            <h1 class="section-title">Profile</h1>
            <p class="section-subtitle">Update your account name, email, phone number, or password.</p>
          </div>
        </div>
        <div class="form-card profile-card">
          <div class="form-card-header">
            <i data-lucide="user-cog"></i>
            <h3>Account Profile</h3>
          </div>
          <div class="form-body">
            <div class="form-row">
              <div class="form-group">
                <label for="profile-name">Full Name</label>
                <input id="profile-name" class="form-input" placeholder="Your name">
              </div>
              <div class="form-group">
                <label for="profile-email">Email Address</label>
                <input id="profile-email" type="email" class="form-input" placeholder="you@example.com">
              </div>
            </div>
            <div class="form-group">
              <label for="profile-phone">Phone Number</label>
              <input id="profile-phone" type="tel" autocomplete="tel" class="form-input" placeholder="Include country code, e.g. +60 12-345 6789">
            </div>
            <div class="form-group">
              <label for="profile-password">New Password</label>
              <input id="profile-password" type="password" class="form-input" placeholder="Leave blank to keep current password (min. 8 characters)" minlength="8">
            </div>
            <button class="btn-submit" onclick="saveProfile()">
              <i data-lucide="save"></i>
              <span>Save Profile</span>
            </button>
            <div id="profile-message" class="success-alert hidden">
              <i data-lucide="circle-check"></i>
              <div>
                <p class="success-title">Profile updated</p>
                <p class="success-sub">Your latest account details are active.</p>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- ADMIN -->
      <section id="section-admin" class="content-section">
        <div class="section-header command-header">
          <div>
            <p class="eyebrow">Operations</p>
            <h1 class="section-title">Admin Panel</h1>
            <p class="section-subtitle">Review, resolve, reject, or remove submitted road issues.</p>
          </div>
        </div>
        <div class="panel-shell">
          <div class="reports-list" id="admin"></div>
        </div>
      </section>

      <!-- USERS -->
      <section id="section-users" class="content-section">
        <div class="section-header command-header">
          <div>
            <p class="eyebrow">Access Control</p>
            <h1 class="section-title">Users</h1>
            <p class="section-subtitle">Preview all user accounts and edit their profiles or roles.</p>
          </div>
        </div>
        <div class="panel-shell">
          <div class="reports-list" id="users-list"></div>
        </div>
      </section>

    </main>
  </div>
</div>

<!-- ================= INIT ICONS ================= -->
<script>
document.addEventListener("DOMContentLoaded", function () {
  if (window.lucide) {
    lucide.createIcons();
  }
});
</script>
</body>
</html>
