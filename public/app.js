console.log("app.js loaded");

window.USER = JSON.parse(localStorage.getItem("user")) || null;
let MY_REPORTS_CACHE = [];
let ADMIN_REPORTS_CACHE = [];
let USERS_CACHE = [];
let roadCameraStream = null;
let capturedProofFile = null;
let proofPreviewUrl = null;
let latestRoadAnalysis = null;

/* ================= SAFE API HELPERS ================= */
function unwrap(res) {
  // supports both old + new API formats
  return res?.data ?? res ?? [];
}

function escapeHtml(value = "") {
  return String(value)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;")
    .replaceAll("'", "&#039;");
}

function severityColor(severity) {
  return {
    critical: "var(--critical)",
    high: "var(--high)",
    medium: "var(--medium)",
    low: "var(--low)"
  }[severity] || "var(--low)";
}

function reportCard(r, actions = "") {
  const severity = escapeHtml(r.severity || "low");
  const status = escapeHtml(r.status || "new");
  const created = r.created_at ? new Date(r.created_at).toLocaleDateString() : "Just now";
  const proof = r.proof_photo_url
    ? `<a href="${escapeHtml(r.proof_photo_url)}" target="_blank" rel="noopener" class="proof-thumb"><img src="${escapeHtml(r.proof_photo_url)}" alt="Report proof photo"></a>`
    : `<div class="proof-thumb proof-empty"><i data-lucide="image-off"></i></div>`;

  return `
    <article class="report-card">
      <span class="report-severity-dot" style="background:${severityColor(r.severity)}"></span>
      ${proof}
      <div class="report-info">
        <div class="report-location">${escapeHtml(r.location || "Unknown location")}</div>
        <div class="report-desc">${escapeHtml(r.description || "No description provided")}</div>
      </div>
      <div class="report-meta">
        <span class="pill pill-${severity}">${severity}</span>
        <span class="pill pill-${status}">${status}</span>
        <span class="pill" title="Unique other users confirming this issue">${Number(r.reposts_count || 0)} reposts</span>
        ${r.status === "resolved" && r.resolution_photo_url ? `<span class="pill pill-proof" title="Open Review to see before and after photos">Repair proof</span>` : ""}
        ${r.last_reposted_at ? `<span class="report-date">Last confirmed ${escapeHtml(new Date(r.last_reposted_at).toLocaleDateString())}</span>` : ''}
        <span class="report-date">${created}</span>
        ${actions}
      </div>
    </article>
  `;
}

function coordinateText(r) {
  if (r.latitude === null || r.latitude === undefined || r.longitude === null || r.longitude === undefined) {
    return "Not captured";
  }

  return `${Number(r.latitude).toFixed(6)}, ${Number(r.longitude).toFixed(6)}`;
}

function aiReportDetails(r) {
  if (!r.ai_defect_type && !r.ai_description && !r.maintenance_recommendation) return "";
  const confidence = r.ai_confidence !== null && r.ai_confidence !== undefined
    ? `${(Number(r.ai_confidence) * 100).toFixed(0)}% confidence`
    : "Confidence unavailable";
  const maintenance = String(r.maintenance_recommendation || "")
    .split("\n")
    .filter(Boolean)
    .map(action => `<li>${escapeHtml(action)}</li>`)
    .join("");

  return `
    <div class="review-ai">
      <span>AI Road Assessment</span>
      <div class="ai-assessment-heading">
        <strong>${escapeHtml(r.ai_defect_class || "AI")} · ${escapeHtml(r.ai_defect_type || "Road distress")}</strong>
        <small>${escapeHtml(confidence)}</small>
      </div>
      ${r.ai_description ? `<p>${escapeHtml(r.ai_description)}</p>` : ""}
      ${maintenance ? `<h4>Maintenance recommendation</h4><ul>${maintenance}</ul>` : ""}
      ${r.ai_analysis_model ? `<small>Models: ${escapeHtml(r.ai_analysis_model)}</small>` : ""}
    </div>
  `;
}

/* Side-by-side proof that a resolved report was actually repaired. */
function beforeAfterProof(r) {
  if (r.status !== "resolved" || !r.resolution_photo_url) return "";
  const photo = (url, alt) => `<a href="${escapeHtml(url)}" target="_blank" rel="noopener"><img src="${escapeHtml(url)}" alt="${alt}"></a>`;
  return `
    <div class="before-after">
      <span class="before-after-title"><i data-lucide="badge-check"></i> Repair proof${r.resolved_at ? ` · fixed ${escapeHtml(new Date(r.resolved_at).toLocaleDateString())}` : ""}</span>
      <div class="before-after-grid">
        <figure>
          ${r.proof_photo_url ? photo(r.proof_photo_url, "Road defect as reported") : `<div class="before-after-missing">No photo submitted</div>`}
          <figcaption>Before</figcaption>
        </figure>
        <figure>
          ${photo(r.resolution_photo_url, "Road after repair")}
          <figcaption>After</figcaption>
        </figure>
      </div>
      ${r.resolution_note ? `<p class="before-after-note"><strong>What was done:</strong> ${escapeHtml(r.resolution_note)}</p>` : ""}
    </div>
  `;
}

function isClosedReport(r) {
  return r.status === "resolved" || r.status === "rejected";
}

function myReportCard(r) {
  const id = Number(r.id);
  return `
    <div class="report-item" id="report-item-${id}">
      ${reportCard(r, `
        <div class="report-actions">
          <button class="btn-sm btn-view" onclick="toggleReportReview(${id})">Review</button>
          ${isClosedReport(r)
            ? `<button class="btn-sm btn-edit" disabled title="Resolved and rejected reports can no longer be edited">Closed</button>`
            : `<button class="btn-sm btn-edit" onclick="showEditReport(${id})">Edit</button>`}
        </div>
      `)}
      <div class="report-review hidden" id="report-review-${id}">
        <div class="review-grid">
          <div>
            <span>Location</span>
            <strong>${escapeHtml(r.location || "Unknown location")}</strong>
          </div>
          <div>
            <span>GPS</span>
            <strong>${escapeHtml(coordinateText(r))}</strong>
          </div>
          <div>
            <span>Severity</span>
            <strong>${escapeHtml(r.severity || "low")}</strong>
          </div>
          <div>
            <span>Status</span>
            <strong>${escapeHtml(r.status || "new")}</strong>
          </div>
          <div>
            <span>Submitted</span>
            <strong>${r.created_at ? new Date(r.created_at).toLocaleString() : "Just now"}</strong>
          </div>
        </div>
        <div class="review-description">
          <span>Description</span>
          <p>${escapeHtml(r.description || "No description provided")}</p>
        </div>
        ${beforeAfterProof(r)}
        ${aiReportDetails(r)}
        <div class="review-proof">
          <span>Photo Proof</span>
          ${r.proof_photo_url
      ? `<a href="${escapeHtml(r.proof_photo_url)}" target="_blank" rel="noopener"><img src="${escapeHtml(r.proof_photo_url)}" alt="Report proof photo"></a>`
      : `<p>No proof photo attached</p>`}
        </div>
      </div>
      <div class="report-edit hidden" id="report-edit-${id}">
        <div class="form-row">
          <div class="form-group">
            <label for="edit-location-${id}">Location</label>
            <input id="edit-location-${id}" class="form-input" value="${escapeHtml(r.location || "")}">
            <input id="edit-latitude-${id}" type="hidden" value="${escapeHtml(r.latitude ?? "")}">
            <input id="edit-longitude-${id}" type="hidden" value="${escapeHtml(r.longitude ?? "")}">
            <div class="location-actions">
              <button type="button" class="btn-location" onclick="useCurrentLocation(${id})">
                <i data-lucide="crosshair"></i>
                <span>Update GPS</span>
              </button>
              <span id="edit-location-status-${id}" class="location-status">${escapeHtml(coordinateText(r))}</span>
            </div>
          </div>
          <div class="form-group">
            <label for="edit-severity-${id}">Severity</label>
            <select id="edit-severity-${id}" class="form-select">
              ${["low", "medium", "high", "critical"].map(level => `
                <option value="${level}" ${r.severity === level ? "selected" : ""}>${level[0].toUpperCase() + level.slice(1)}</option>
              `).join("")}
            </select>
          </div>
        </div>
        <div class="form-group">
          <label for="edit-description-${id}">Description</label>
          <textarea id="edit-description-${id}" class="form-input form-textarea">${escapeHtml(r.description || "")}</textarea>
        </div>
        <div class="form-group">
          <label for="edit-proof-photo-${id}">Replace Photo Proof</label>
          <label class="file-drop" for="edit-proof-photo-${id}">
            <i data-lucide="image-plus"></i>
            <span id="edit-proof-photo-label-${id}">${r.proof_photo_url ? "Current proof attached - choose a new file to replace" : "Attach JPG, PNG, or WebP evidence"}</span>
          </label>
          <input id="edit-proof-photo-${id}" type="file" accept="image/jpeg,image/png,image/webp" class="file-input" onchange="updateProofLabel(${id})">
        </div>
        <div class="edit-actions">
          <button class="btn-sm btn-approve" onclick="saveMyReport(${id})">Save Changes</button>
          <button class="btn-sm btn-delete" onclick="hideEditReport(${id})">Cancel</button>
        </div>
      </div>
    </div>
  `;
}

function adminReportCard(r) {
  const id = Number(r.id);
  const token = `admin-${id}`;
  const recipient = String(r.user?.phone || "").replace(/[^\d]/g, "");
  const message = `Hello ${r.user?.name || ""}, an update on your road report #${id}: its current status is ${r.status || "new"}. Location: ${r.location || "Unknown location"}.`;
  const whatsappLink = recipient
    ? `https://web.whatsapp.com/send?phone=${encodeURIComponent(recipient)}&text=${encodeURIComponent(message)}`
    : "";

  return `
    <div class="report-item" id="admin-report-item-${id}">
      ${reportCard(r, `
        <div class="report-actions">
          <button class="btn-sm btn-view" onclick="toggleAdminReportReview(${id})">Review</button>
          <button class="btn-sm btn-edit" onclick="showAdminEditReport(${id})">Edit</button>
          <button class="btn-sm btn-approve" onclick="updateStatus(${id}, 'approved')">Approve</button>
          <button class="btn-sm btn-approve" onclick="toggleResolveForm(${id})">Resolve</button>
          <button class="btn-sm btn-reject" onclick="updateStatus(${id}, 'rejected')">Reject</button>
          ${whatsappLink ? `<a class="btn-sm btn-view" href="${escapeHtml(whatsappLink)}" target="_blank" rel="noopener">WhatsApp status</a>` : `<span class="report-date">No phone number</span>`}
          <button class="btn-sm btn-delete" onclick="deleteReportAPI(${id})">Delete</button>
        </div>
      `)}
      <div class="report-review hidden" id="admin-report-review-${id}">
        <div class="review-grid">
          <div>
            <span>Location</span>
            <strong>${escapeHtml(r.location || "Unknown location")}</strong>
          </div>
          <div>
            <span>GPS</span>
            <strong>${escapeHtml(coordinateText(r))}</strong>
          </div>
          <div>
            <span>Severity</span>
            <strong>${escapeHtml(r.severity || "low")}</strong>
          </div>
          <div>
            <span>Status</span>
            <strong>${escapeHtml(r.status || "new")}</strong>
          </div>
          <div>
            <span>Submitted</span>
            <strong>${r.created_at ? new Date(r.created_at).toLocaleString() : "Just now"}</strong>
          </div>
        </div>
        <div class="review-description">
          <span>Description</span>
          <p>${escapeHtml(r.description || "No description provided")}</p>
        </div>
        ${beforeAfterProof(r)}
        ${aiReportDetails(r)}
        <div class="review-proof">
          <span>Photo Proof</span>
          ${r.proof_photo_url
      ? `<a href="${escapeHtml(r.proof_photo_url)}" target="_blank" rel="noopener"><img src="${escapeHtml(r.proof_photo_url)}" alt="Report proof photo"></a>`
      : `<p>No proof photo attached</p>`}
        </div>
      </div>
      <div class="report-edit resolve-form hidden" id="admin-report-resolve-${id}">
        <p class="resolve-intro"><i data-lucide="badge-check"></i> Mark as fixed. The reporter and everyone who reposted it will see your "after" photo next to the original.</p>
        <div class="form-row">
          <div class="form-group">
            <label for="resolve-photo-${id}">After-repair photo <span class="required-mark">(required)</span></label>
            <label class="file-drop" for="resolve-photo-${id}">
              <i data-lucide="camera"></i>
              <span id="resolve-photo-label-${id}">${r.resolution_photo_url ? "Repair photo already attached - choose a file to replace it" : "Upload a JPG, PNG or WebP of the repaired road"}</span>
            </label>
            <input id="resolve-photo-${id}" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" class="file-input" onchange="updateResolveLabel(${id})">
          </div>
          <div class="form-group">
            <label for="resolve-note-${id}">What was done <span class="report-date">(optional)</span></label>
            <textarea id="resolve-note-${id}" class="form-input form-textarea" maxlength="1000" placeholder="e.g. Pothole filled and resurfaced with hot asphalt">${escapeHtml(r.resolution_note || "")}</textarea>
          </div>
        </div>
        <div class="edit-actions">
          <button class="btn-sm btn-approve" id="resolve-submit-${id}" onclick="resolveReport(${id})">Confirm fixed</button>
          <button class="btn-sm btn-delete" onclick="toggleResolveForm(${id})">Cancel</button>
        </div>
      </div>
      <div class="report-edit hidden" id="admin-report-edit-${id}">
        <div class="form-row">
          <div class="form-group">
            <label for="edit-location-${token}">Location</label>
            <input id="edit-location-${token}" class="form-input" value="${escapeHtml(r.location || "")}">
            <input id="edit-latitude-${token}" type="hidden" value="${escapeHtml(r.latitude ?? "")}">
            <input id="edit-longitude-${token}" type="hidden" value="${escapeHtml(r.longitude ?? "")}">
            <div class="location-actions">
              <button type="button" class="btn-location" onclick="useCurrentLocation('${token}')">
                <i data-lucide="crosshair"></i>
                <span>Update GPS</span>
              </button>
              <span id="edit-location-status-${token}" class="location-status">${escapeHtml(coordinateText(r))}</span>
            </div>
          </div>
          <div class="form-group">
            <label for="edit-severity-${token}">Severity</label>
            <select id="edit-severity-${token}" class="form-select">
              ${["low", "medium", "high", "critical"].map(level => `
                <option value="${level}" ${r.severity === level ? "selected" : ""}>${level[0].toUpperCase() + level.slice(1)}</option>
              `).join("")}
            </select>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label for="edit-status-${token}">Status</label>
            <select id="edit-status-${token}" class="form-select">
              ${["new", "pending", "approved", "rejected", "resolved"].map(status => `
                <option value="${status}" ${r.status === status ? "selected" : ""}>${status[0].toUpperCase() + status.slice(1)}</option>
              `).join("")}
            </select>
          </div>
          <div class="form-group">
            <label for="edit-proof-photo-${token}">Replace Photo Proof</label>
            <label class="file-drop" for="edit-proof-photo-${token}">
              <i data-lucide="image-plus"></i>
              <span id="edit-proof-photo-label-${token}">${r.proof_photo_url ? "Current proof attached - choose a new file to replace" : "Attach JPG, PNG, or WebP evidence"}</span>
            </label>
            <input id="edit-proof-photo-${token}" type="file" accept="image/jpeg,image/png,image/webp" class="file-input" onchange="updateProofLabel('${token}')">
          </div>
        </div>
        <div class="form-group">
          <label for="edit-description-${token}">Description</label>
          <textarea id="edit-description-${token}" class="form-input form-textarea">${escapeHtml(r.description || "")}</textarea>
        </div>
        <div class="edit-actions">
          <button class="btn-sm btn-approve" onclick="saveAdminReport(${id})">Save Changes</button>
          <button class="btn-sm btn-delete" onclick="hideAdminEditReport(${id})">Cancel</button>
        </div>
      </div>
    </div>
  `;
}

function emptyState(message) {
  return `
    <div class="empty-state">
      <i data-lucide="inbox"></i>
      <p>${escapeHtml(message)}</p>
    </div>
  `;
}

function refreshIcons() {
  if (window.lucide) lucide.createIcons();
}

function toggleSidebar(forceOpen = null) {
  const sidebar = document.getElementById("sidebar");
  const backdrop = document.getElementById("sidebarBackdrop");
  if (!sidebar) return;

  const shouldOpen = forceOpen === null ? !sidebar.classList.contains("open") : forceOpen;
  sidebar.classList.toggle("open", shouldOpen);
  if (backdrop) backdrop.classList.toggle("open", shouldOpen);
}
window.toggleSidebar = toggleSidebar;

function closeSidebar() {
  toggleSidebar(false);
}
window.closeSidebar = closeSidebar;

function isAdmin() {
  return window.USER?.role === "admin";
}

function userCard(user) {
  const id = Number(user.id);
  const joined = user.created_at ? new Date(user.created_at).toLocaleDateString() : "Unknown";

  return `
    <div class="user-card" id="user-card-${id}">
      <div class="user-avatar-mini">
        <i data-lucide="user"></i>
      </div>
      <div class="user-info">
        <strong>${escapeHtml(user.name || "Unnamed User")}</strong>
        <span>${escapeHtml(user.email || "No email")}</span>
      </div>
      <div class="report-meta">
        <span class="pill pill-${user.role === "admin" ? "approved" : "low"}">${escapeHtml(user.role || "user")}</span>
        <span class="report-date">Joined ${joined}</span>
        <div class="report-actions">
          <button class="btn-sm btn-view" onclick="toggleUserPreview(${id})">Preview</button>
          <button class="btn-sm btn-edit" onclick="showUserEdit(${id})">Edit</button>
        </div>
      </div>
      <div class="report-review hidden" id="user-preview-${id}">
        <div class="review-grid">
          <div><span>Name</span><strong>${escapeHtml(user.name || "Unnamed User")}</strong></div>
          <div><span>Email</span><strong>${escapeHtml(user.email || "No email")}</strong></div>
          <div><span>Role</span><strong>${escapeHtml(user.role || "user")}</strong></div>
          <div><span>Created</span><strong>${user.created_at ? new Date(user.created_at).toLocaleString() : "Unknown"}</strong></div>
        </div>
      </div>
      <div class="report-edit hidden" id="user-edit-${id}">
        <div class="form-row">
          <div class="form-group">
            <label for="user-name-${id}">Full Name</label>
            <input id="user-name-${id}" class="form-input" value="${escapeHtml(user.name || "")}">
          </div>
          <div class="form-group">
          <label for="user-email-${id}">Email Address</label>
            <input id="user-email-${id}" type="email" class="form-input" value="${escapeHtml(user.email || "")}">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label for="user-role-${id}">Role</label>
            <select id="user-role-${id}" class="form-select">
              <option value="user" ${user.role === "user" ? "selected" : ""}>User</option>
              <option value="admin" ${user.role === "admin" ? "selected" : ""}>Admin</option>
            </select>
          </div>
          <div class="form-group">
            <label for="user-password-${id}">New Password</label>
            <input id="user-password-${id}" type="password" class="form-input" placeholder="Leave blank to keep current password">
          </div>
        </div>
        <div class="edit-actions">
          <button class="btn-sm btn-approve" onclick="saveUser(${id})">Save User</button>
          <button class="btn-sm btn-delete" onclick="hideUserEdit(${id})">Cancel</button>
        </div>
      </div>
    </div>
  `;
}

/* ================= LOGIN ================= */
window.login = async function () {
  try {
    const email = document.getElementById("email").value;
    const password = document.getElementById("password").value;

    const res = await loginAPI(email, password);

    if (!res.token) throw new Error("Login failed");

    window.USER = res.user;
    window.USER.role = res.role || res.user.role;

    localStorage.setItem("token", res.token);
    localStorage.setItem("user", JSON.stringify(window.USER));

    // Everyone meets the landing page first after signing in; it greets them by name.
    if (window.HOME_URL) {
      location.href = window.HOME_URL;
      return;
    }

    updateUserChrome();

    document.getElementById("loginModal").classList.add("hidden");
    document.getElementById("app").classList.remove("hidden");

    switchSection("dashboard");

    if (isAdmin()) loadAdminReports();
    if (isAdmin()) loadUsers();
    if (isAdmin()) startAdminBell();
    loadMyReports();
    renderDashboard();

  } catch (err) {
    alert(err.message);
  }
};

/* ================= REGISTER ================= */
window.register = async function () {
  try {
    const name = document.getElementById("regName").value;
    const email = document.getElementById("regEmail").value;
    const phone = document.getElementById("regPhone").value;
    const password = document.getElementById("regPassword").value;

    if (!phone.trim()) throw new Error("Please enter your phone number.");
    if (password.length < 8) throw new Error("Password must be at least 8 characters.");

    await registerAPI(name, email, phone, password);

    alert("Registration successful! Please login.");
    showLogin();

  } catch (err) {
    alert(err.message);
  }
};

/* ================= LOGOUT ================= */
function logout() {
  stopRoadCamera();
  localStorage.clear();
  location.reload();
}
window.logout = logout;

/* ================= REPORT SUBMIT ================= */
window.submitReport = async function (distinctIssue = false) {
  try {
    const location = document.getElementById("input-location").value.trim();
    const latitude = document.getElementById("input-latitude").value;
    const longitude = document.getElementById("input-longitude").value;
    const description = document.getElementById("input-description").value.trim();
    const severity = document.getElementById("input-severity").value;
    const proofPhoto = document.getElementById("input-proof-photo").files[0] || capturedProofFile;

    if (!location || !description || !severity) {
      throw new Error("Please fill in location, description, and severity.");
    }

    const payload = new FormData();
    payload.append("location", location);
    payload.append("description", description);
    payload.append("severity", severity);
    if (distinctIssue === true) payload.append('distinct_issue', '1');
    if (latitude) payload.append("latitude", latitude);
    if (longitude) payload.append("longitude", longitude);
    if (proofPhoto) payload.append("proof_photo", proofPhoto);
    // The server keeps the AI result; only its reference is sent back.
    if (latestRoadAnalysis?.analysis_id) payload.append("ai_analysis_id", latestRoadAnalysis.analysis_id);

    await createReport(payload);

    document.getElementById("input-location").value = "";
    document.getElementById("input-latitude").value = "";
    document.getElementById("input-longitude").value = "";
    document.getElementById("input-description").value = "";
    document.getElementById("input-severity").value = "low";
    clearProofPhoto();
    document.getElementById('nearby-reports')?.classList.add('hidden');
    setLocationStatus("Manual location");

    const success = document.getElementById("success-message");
    if (success) {
      success.classList.remove("hidden");
      setTimeout(() => success.classList.add("hidden"), 2500);
    }

    await loadMyReports();
    await renderDashboard();
    switchSection("myreports");
  } catch (err) {
    if (err.data?.code === 'nearby_reports') {
      showNearbyReports(err.data.data);
      return;
    }
    alert(err.message);
  }
};

function showNearbyReports(reports, scroll = true) {
  const panel = document.getElementById('nearby-reports');
  if (!panel) return;
  panel.classList.remove('hidden');
  panel.innerHTML = `<h3>Already reported nearby?</h3><p>These open issues are within 50 metres. Repost the same issue instead of creating a duplicate. Nearby defects can be different: compare the description and photo first.</p>
    ${reports.map(r => `<article class="nearby-report">
      ${r.proof_photo_url ? `<a href="${escapeHtml(r.proof_photo_url)}" target="_blank" rel="noopener"><img src="${escapeHtml(r.proof_photo_url)}" alt="Existing report photo"></a>` : ''}
      <strong>#${Number(r.id)} ${escapeHtml(r.location)}</strong><p>${escapeHtml(r.description)}</p>
      <p>${Math.round(r.distance_meters)} m away · ${Number(r.reposts_count)} reposts · ${escapeHtml(r.status)}</p>
      <button type="button" class="btn-sm btn-view" data-nearby-repost="${Number(r.id)}" ${r.is_owner || r.has_reposted ? 'disabled' : ''}>${r.is_owner ? 'Your existing report' : r.has_reposted ? 'Already reposted' : 'Same issue — repost'}</button>
    </article>`).join('')}
    <button type="button" class="btn-sm btn-edit" id="report-distinct-issue">This is a different defect — create report</button>
    <p id="nearby-repost-status" role="status"></p>`;
  panel.querySelector('#report-distinct-issue').addEventListener('click', () => window.submitReport(true));
  panel.querySelectorAll('[data-nearby-repost]').forEach(button => button.addEventListener('click', async () => {
    button.disabled = true;
    try {
      const result = unwrap(await repostReport(button.dataset.nearbyRepost));
      button.textContent = `Reposted · ${Number(result.reposts_count)} total`;
      panel.querySelector('#nearby-repost-status').textContent = 'Your confirmation was added to the existing report. No duplicate report was created. You can leave this form.';
    } catch (error) {
      button.disabled = false;
      panel.querySelector('#nearby-repost-status').textContent = error.message;
    }
  }));
  if (scroll) panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

window.checkNearbyReports = async function () {
  const latitude = document.getElementById('input-latitude')?.value;
  const longitude = document.getElementById('input-longitude')?.value;
  const panel = document.getElementById('nearby-reports');
  if (!latitude || !longitude || !panel) return;
  try {
    const response = await fetch(API + '/reports/nearby?' + new URLSearchParams({ latitude, longitude }), { headers: authHeaders() });
    const nearby = unwrap(await handleResponse(response));
    if (latitude !== document.getElementById('input-latitude').value || longitude !== document.getElementById('input-longitude').value) return;
    if (nearby.length) showNearbyReports(nearby, false);
    else panel.classList.add('hidden');
  } catch (_) {
    // Submission repeats the check on the server if this preview fails.
  }
};

function setLocationStatus(message, id = null) {
  const status = document.getElementById(id ? "edit-location-status-" + id : "location-status");
  if (status) status.innerText = message;
}

async function setCoordinateFields(position, id = null) {
  const lat = position.coords.latitude.toFixed(7);
  const lng = position.coords.longitude.toFixed(7);
  const accuracy = Math.round(position.coords.accuracy);

  const locationInput = document.getElementById(id ? "edit-location-" + id : "input-location");
  const latitudeInput = document.getElementById(id ? "edit-latitude-" + id : "input-latitude");
  const longitudeInput = document.getElementById(id ? "edit-longitude-" + id : "input-longitude");

  // Store coordinates immediately
  if (latitudeInput) latitudeInput.value = lat;
  if (longitudeInput) longitudeInput.value = lng;
  if (!id) window.checkNearbyReports();

  // Show GPS fallback while fetching real address
  if (locationInput) locationInput.value = `GPS ${Number(lat).toFixed(6)}, ${Number(lng).toFixed(6)}`;
  setLocationStatus(`Fetching address... (accuracy ${accuracy}m)`, id);

  try {
    // OpenStreetMap Nominatim - free, no API key required
    const res = await fetch(
      `https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&accept-language=en`,
      { headers: { 'User-Agent': 'RoadReportSystem/1.0 (road-reporting-app)' } }
    );

    if (!res.ok) throw new Error('Geocoding failed');
    const data = await res.json();

    if (data && data.address) {
      const addr = data.address;
      const parts = [];

      // Build a clean, readable address
      if (addr.road || addr.pedestrian || addr.path) parts.push(addr.road || addr.pedestrian || addr.path);
      if (addr.suburb || addr.neighbourhood || addr.quarter) parts.push(addr.suburb || addr.neighbourhood || addr.quarter);
      if (addr.city || addr.town || addr.village || addr.municipality) parts.push(addr.city || addr.town || addr.village || addr.municipality);
      if (addr.state) parts.push(addr.state);
      if (addr.country) parts.push(addr.country);

      const readableAddress = parts.length ? parts.join(', ') : data.display_name;
      if (locationInput) locationInput.value = readableAddress;
      setLocationStatus(`\u2713 ${Number(lat).toFixed(5)}, ${Number(lng).toFixed(5)} \u2014 accuracy ${accuracy}m`, id);
    } else {
      throw new Error('No address found');
    }
  } catch (e) {
    // Keep GPS fallback silently if API fails
    if (locationInput) locationInput.value = `GPS ${Number(lat).toFixed(6)}, ${Number(lng).toFixed(6)}`;
    setLocationStatus(`${Number(lat).toFixed(6)}, ${Number(lng).toFixed(6)} \u2014 accuracy ${accuracy}m`, id);
  }
}

function geolocationErrorMessage(error) {
  if (error.code === error.PERMISSION_DENIED) return "Location permission denied";
  if (error.code === error.POSITION_UNAVAILABLE) return "Location unavailable";
  if (error.code === error.TIMEOUT) return "Location request timed out";
  return "Could not get current location";
}

function useCurrentLocation(id = null) {
  if (!navigator.geolocation) {
    setLocationStatus("Geolocation is not supported", id);
    return;
  }

  setLocationStatus("Detecting location...", id);

  navigator.geolocation.getCurrentPosition(
    position => setCoordinateFields(position, id),
    error => setLocationStatus(geolocationErrorMessage(error), id),
    {
      enableHighAccuracy: true,
      timeout: 12000,
      maximumAge: 60000
    }
  );
}
window.useCurrentLocation = useCurrentLocation;

async function setProofLabel() {
  const input = document.getElementById("input-proof-photo");
  const label = document.getElementById("proof-photo-label");
  if (!input || !label) return;

  const file = input.files[0];
  capturedProofFile = null;
  label.innerText = file?.name || "Upload JPG, PNG, or WebP evidence";

  if (file) {
    showProofPreview(file);
    await analyseRoadPhoto(file);
  } else {
    hideProofPreview();
    resetDetectionResult();
  }
}
window.setProofLabel = setProofLabel;

function cameraErrorMessage(error) {
  if (!window.isSecureContext) return "Camera access requires localhost or HTTPS.";
  if (error?.name === "NotAllowedError") return "Camera permission was denied. Allow access and try again.";
  if (error?.name === "NotFoundError") return "No camera was found on this device.";
  if (error?.name === "NotReadableError") return "The camera is already in use by another application.";
  return "The camera could not be opened.";
}

async function startRoadCamera() {
  const panel = document.getElementById("camera-panel");
  const video = document.getElementById("road-camera");

  if (!navigator.mediaDevices?.getUserMedia) {
    alert("Camera capture is not supported by this browser. You can upload a photo instead.");
    return;
  }

  stopRoadCamera();

  try {
    roadCameraStream = await navigator.mediaDevices.getUserMedia({
      video: {
        facingMode: { ideal: "environment" },
        width: { ideal: 1920 },
        height: { ideal: 1080 }
      },
      audio: false
    });

    video.srcObject = roadCameraStream;
    panel.classList.remove("hidden");
    await video.play();
    if (window.lucide) lucide.createIcons();
  } catch (error) {
    roadCameraStream = null;
    panel?.classList.add("hidden");
    alert(cameraErrorMessage(error));
  }
}
window.startRoadCamera = startRoadCamera;

function stopRoadCamera() {
  if (roadCameraStream) {
    roadCameraStream.getTracks().forEach(track => track.stop());
    roadCameraStream = null;
  }

  const video = document.getElementById("road-camera");
  const panel = document.getElementById("camera-panel");
  if (video) video.srcObject = null;
  if (panel) panel.classList.add("hidden");
}
window.stopRoadCamera = stopRoadCamera;

async function captureRoadPhoto() {
  const video = document.getElementById("road-camera");
  const canvas = document.getElementById("road-camera-canvas");

  if (!video || !canvas || !roadCameraStream || !video.videoWidth) {
    alert("The camera is still starting. Please wait a moment and try again.");
    return;
  }

  const maxWidth = 1600;
  const scale = Math.min(1, maxWidth / video.videoWidth);
  canvas.width = Math.round(video.videoWidth * scale);
  canvas.height = Math.round(video.videoHeight * scale);
  canvas.getContext("2d").drawImage(video, 0, 0, canvas.width, canvas.height);

  const blob = await new Promise(resolve => canvas.toBlob(resolve, "image/jpeg", 0.9));
  if (!blob) {
    alert("The photo could not be captured. Please try again.");
    return;
  }

  capturedProofFile = new File([blob], `road-defect-${Date.now()}.jpg`, { type: "image/jpeg" });
  const input = document.getElementById("input-proof-photo");

  // Keep the normal file field populated where the browser permits it. The
  // capturedProofFile fallback is used during submission on stricter browsers.
  try {
    const transfer = new DataTransfer();
    transfer.items.add(capturedProofFile);
    input.files = transfer.files;
  } catch (_) {
    input.value = "";
  }

  document.getElementById("proof-photo-label").innerText = capturedProofFile.name;
  showProofPreview(capturedProofFile);
  stopRoadCamera();
  await analyseRoadPhoto(capturedProofFile);
}
window.captureRoadPhoto = captureRoadPhoto;

function showProofPreview(file) {
  const preview = document.getElementById("proof-preview");
  const image = document.getElementById("proof-preview-image");
  const canvas = document.getElementById("proof-annotated-canvas");
  if (!preview || !image) return;

  if (proofPreviewUrl) URL.revokeObjectURL(proofPreviewUrl);
  proofPreviewUrl = URL.createObjectURL(file);
  image.src = proofPreviewUrl;
  image.classList.remove("hidden");
  if (canvas) canvas.classList.add("hidden");
  preview.classList.remove("hidden");
  if (window.lucide) lucide.createIcons();
}

function hideProofPreview() {
  const preview = document.getElementById("proof-preview");
  const image = document.getElementById("proof-preview-image");
  const canvas = document.getElementById("proof-annotated-canvas");
  if (proofPreviewUrl) URL.revokeObjectURL(proofPreviewUrl);
  proofPreviewUrl = null;
  if (image) image.removeAttribute("src");
  if (canvas) {
    canvas.classList.add("hidden");
    canvas.width = 0;
    canvas.height = 0;
  }
  if (preview) preview.classList.add("hidden");
}

function clearProofPhoto() {
  const input = document.getElementById("input-proof-photo");
  if (input) input.value = "";
  capturedProofFile = null;
  latestRoadAnalysis = null;
  const label = document.getElementById("proof-photo-label");
  if (label) label.innerText = "Upload JPG, PNG, or WebP evidence";
  hideProofPreview();
  resetDetectionResult();
}
window.clearProofPhoto = clearProofPhoto;

function resetDetectionResult() {
  const result = document.getElementById("defect-detection-result");
  if (!result) return;
  result.classList.add("hidden");
  result.classList.remove("detection-positive", "detection-negative", "detection-warning", "detection-loading");
  const classes = document.getElementById("defect-detection-classes");
  const advice = document.getElementById("maintenance-advice");
  if (classes) classes.innerHTML = "";
  if (advice) advice.classList.add("hidden");
}

function renderDetectionResult(kind, title, detail) {
  const result = document.getElementById("defect-detection-result");
  const titleElement = document.getElementById("defect-detection-title");
  const detailElement = document.getElementById("defect-detection-detail");
  if (!result || !titleElement || !detailElement) return;

  result.classList.remove("hidden", "detection-positive", "detection-negative", "detection-warning", "detection-loading");
  result.classList.add(`detection-${kind}`);
  titleElement.innerText = title;
  detailElement.innerText = detail;
}

async function drawYoloDetections(analysis) {
  const image = document.getElementById("proof-preview-image");
  const canvas = document.getElementById("proof-annotated-canvas");
  if (!image || !canvas || !image.src) return;

  if (!image.complete) {
    await new Promise(resolve => image.addEventListener("load", resolve, { once: true }));
  }

  const scale = Math.min(1, 1280 / image.naturalWidth);
  canvas.width = Math.round(image.naturalWidth * scale);
  canvas.height = Math.round(image.naturalHeight * scale);
  const context = canvas.getContext("2d");
  context.drawImage(image, 0, 0, canvas.width, canvas.height);
  context.lineWidth = Math.max(2, Math.round(canvas.width / 400));
  context.font = `bold ${Math.max(14, Math.round(canvas.width / 45))}px sans-serif`;

  (analysis.detections || []).forEach((detection, index) => {
    const [x1, y1, x2, y2] = detection.box;
    const left = x1 * canvas.width;
    const top = y1 * canvas.height;
    const width = (x2 - x1) * canvas.width;
    const height = (y2 - y1) * canvas.height;
    const color = ["#ff6b6b", "#35d7ff", "#ffd43b", "#47f0a6"][index % 4];
    const label = `${detection.class_code} ${detection.defect_type} ${(detection.confidence * 100).toFixed(0)}%`;

    context.strokeStyle = color;
    context.fillStyle = color;
    context.strokeRect(left, top, width, height);
    const metrics = context.measureText(label);
    const labelHeight = parseInt(context.font, 10) + 10;
    const labelTop = Math.max(0, top - labelHeight);
    context.fillRect(left, labelTop, metrics.width + 12, labelHeight);
    context.fillStyle = "#05080e";
    context.fillText(label, left + 6, labelTop + labelHeight - 7);
  });

  image.classList.add("hidden");
  canvas.classList.remove("hidden");
}

function renderAiAnalysis(analysis) {
  const classes = document.getElementById("defect-detection-classes");
  const advice = document.getElementById("maintenance-advice");
  const actions = document.getElementById("maintenance-actions");
  const rationale = document.getElementById("maintenance-rationale");
  const recommendation = analysis.recommendation || {};

  if (classes) {
    classes.innerHTML = (analysis.detections || []).map(detection => `
      <span class="detection-class-chip">
        <strong>${escapeHtml(detection.class_code)}</strong>
        ${escapeHtml(detection.defect_type)} · ${(detection.confidence * 100).toFixed(0)}%
      </span>
    `).join("");
  }

  if (actions) {
    actions.innerHTML = [
      ...(recommendation.maintenance_actions || []),
      ...(recommendation.safety_actions || []).map(item => `Safety: ${item}`)
    ].map(item => `<li>${escapeHtml(item)}</li>`).join("");
  }
  if (rationale) rationale.innerText = recommendation.rationale || "";
  if (advice) advice.classList.remove("hidden");
}

async function analyseRoadPhoto(file) {
  latestRoadAnalysis = null;
  renderDetectionResult("loading", "Running YOLOv8 detection...", "The local AI service is classifying road defects and requesting Ollama guidance.");

  try {
    const payload = new FormData();
    payload.append("proof_photo", file);
    const location = document.getElementById("input-location")?.value.trim();
    if (location) payload.append("location", location);
    const analysis = await analyzeRoadDefect(payload);
    latestRoadAnalysis = analysis;
    const severity = document.getElementById("input-severity");
    if (severity) severity.value = analysis.suggested_severity;
    const description = document.getElementById("input-description");
    if (description && !description.value.trim() && analysis.recommendation?.report_description) {
      description.value = analysis.recommendation.report_description;
    }

    if (analysis.detected) {
      const source = analysis.recommendation_source === "ollama" ? analysis.ollama_model : "fallback guidance";
      renderDetectionResult(
        "positive",
        `${analysis.primary_class_code}: ${analysis.primary_defect_type}`,
        `YOLO confidence ${(analysis.confidence * 100).toFixed(0)}% · Severity ${analysis.suggested_severity} · Recommendation: ${source}`
      );
      renderAiAnalysis(analysis);
      await drawYoloDetections(analysis);
    } else {
      renderDetectionResult(
        "negative",
        "No supported road defect detected",
        "YOLO found no longitudinal, transverse, alligator-crack, pothole, or other distress box above the configured threshold."
      );
      renderAiAnalysis(analysis);
    }
  } catch (error) {
    renderDetectionResult("warning", "YOLO/Ollama analysis unavailable", `${error.message} You can continue by entering a description and selecting a severity manually.`);
  }
}

window.addEventListener("pagehide", stopRoadCamera);

function updateProofLabel(id) {
  const input = document.getElementById("edit-proof-photo-" + id);
  const label = document.getElementById("edit-proof-photo-label-" + id);
  if (!input || !label) return;

  label.innerText = input.files[0]?.name || "Attach JPG, PNG, or WebP evidence";
}
window.updateProofLabel = updateProofLabel;

/* ================= NAVIGATION ================= */
window.switchSection = function (name) {
  if (name !== "report") stopRoadCamera();

  if (name === "admin" && !isAdmin()) {
    switchSection("dashboard");
    return;
  }

  if (name === "users" && !isAdmin()) {
    switchSection("dashboard");
    return;
  }

  document.querySelectorAll('.content-section').forEach(sec => {
    sec.classList.remove('active');
  });

  const target = document.getElementById('section-' + name);
  if (target) target.classList.add('active');

  document.querySelectorAll('.nav-item').forEach(item => item.classList.remove('active'));
  const activeNav = document.getElementById('nav-' + name);
  if (activeNav) activeNav.classList.add('active');

  const labels = {
    dashboard: "Dashboard",
    report: "Report Issue",
    myreports: "My Reports",
    profile: "Profile",
    users: "Users",
    admin: "Admin Panel"
  };
  const title = document.getElementById("topbar-section-title");
  if (title) title.innerText = labels[name] || "Road Report";

  updateDashboardScope();

  if (name === "admin") loadAdminReports();
  if (name === "myreports") loadMyReports();
  if (name === "profile") loadProfileForm();
  if (name === "users") loadUsers();
  if (name === "dashboard") renderDashboard();
  closeSidebar();
};

/* ================= ADMIN ================= */
async function loadAdminReports() {
  const el = document.getElementById("admin");

  if (!window.USER || window.USER.role !== "admin") {
    el.innerHTML = `
      <div class="access-denied">
        <i data-lucide="lock-keyhole"></i>
        <h3>Access denied</h3>
        <p>Only admin users can operate the response console.</p>
      </div>
    `;
    refreshIcons();
    return;
  }

  // Keep the chosen order when the list is reloaded after an edit.
  const sort = document.getElementById("admin-report-sort")?.value || "latest";

  try {
    const res = await getAllReports({ page: 1, per_page: ADMIN_PAGE_SIZE, sort });
    const reports = unwrap(res);
    ADMIN_REPORTS_CACHE = reports;

    if (!reports.length) {
      el.innerHTML = emptyState("No reports found");
      refreshIcons();
      return;
    }

    el.innerHTML = `<label for="admin-report-sort">Order reports</label><select id="admin-report-sort" class="form-select"><option value="latest">Newest first</option><option value="reposts">Most reposted</option></select><div id="admin-report-results"></div><div id="admin-report-more"></div>`;
    document.getElementById("admin-report-sort").value = sort;
    document.getElementById("admin-report-sort").addEventListener("change", loadAdminReports);
    document.getElementById("admin-report-results").innerHTML = reports.map(r => adminReportCard(r)).join("");
    renderLoadMore("admin-report-more", res.meta, async page => {
      const next = await getAllReports({ page, per_page: ADMIN_PAGE_SIZE, sort });
      const more = unwrap(next);
      ADMIN_REPORTS_CACHE = ADMIN_REPORTS_CACHE.concat(more);
      document.getElementById("admin-report-results").insertAdjacentHTML("beforeend", more.map(r => adminReportCard(r)).join(""));
      return next.meta;
    });
    refreshIcons();
  } catch (err) {
    el.innerHTML = `<p>${escapeHtml(err.message)}</p>`;
  }
}

const ADMIN_PAGE_SIZE = 25;
const USERS_PAGE_SIZE = 50;

/*
 * Renders a "Load more" button under a paginated list. `loadPage(page)` must
 * append the next page and resolve to that page's meta.
 */
function renderLoadMore(containerId, meta, loadPage) {
  const container = document.getElementById(containerId);
  if (!container) return;
  if (!meta || meta.current_page >= meta.last_page) {
    container.innerHTML = meta && meta.total ? `<p class="report-date">Showing all ${Number(meta.total)}</p>` : "";
    return;
  }

  const shown = Math.min(meta.current_page * meta.per_page, meta.total);
  container.innerHTML = `<button type="button" class="btn-sm btn-view">Load more (${shown} of ${Number(meta.total)} shown)</button>`;
  container.querySelector("button").addEventListener("click", async event => {
    const button = event.currentTarget;
    button.disabled = true;
    button.textContent = "Loading…";
    try {
      const nextMeta = await loadPage(meta.current_page + 1);
      refreshIcons();
      renderLoadMore(containerId, nextMeta, loadPage);
    } catch (err) {
      button.disabled = false;
      button.textContent = "Load more (retry)";
      alert(err.message);
    }
  });
}

/* ================= UPDATE ================= */
async function updateStatus(id, status) {
  await updateReport(id, { status });
  loadAdminReports();
  renderDashboard();
}
window.updateStatus = updateStatus;

/* ================= RESOLVE WITH PROOF ================= */
function toggleResolveForm(id) {
  const form = document.getElementById("admin-report-resolve-" + id);
  if (!form) return;
  document.getElementById("admin-report-edit-" + id)?.classList.add("hidden");
  document.getElementById("admin-report-review-" + id)?.classList.add("hidden");
  form.classList.toggle("hidden");
}
window.toggleResolveForm = toggleResolveForm;

function updateResolveLabel(id) {
  const file = document.getElementById("resolve-photo-" + id)?.files[0];
  const label = document.getElementById("resolve-photo-label-" + id);
  if (label && file) label.innerText = file.name;
}
window.updateResolveLabel = updateResolveLabel;

async function resolveReport(id) {
  const report = findAdminReport(id);
  const photo = document.getElementById("resolve-photo-" + id).files[0];
  const note = document.getElementById("resolve-note-" + id).value.trim();
  const button = document.getElementById("resolve-submit-" + id);

  if (!photo && !report?.resolution_photo_url) {
    alert('Please attach an "after" photo of the repair first.');
    return;
  }

  const payload = new FormData();
  payload.append("status", "resolved");
  payload.append("resolution_note", note);
  if (photo) payload.append("resolution_photo", photo);

  button.disabled = true;
  button.textContent = "Saving…";
  try {
    await updateReport(id, payload);
    await loadAdminReports();
    await renderDashboard();
  } catch (err) {
    alert(err.message);
    button.disabled = false;
    button.textContent = "Confirm fixed";
  }
}
window.resolveReport = resolveReport;

/* ================= DELETE ================= */
async function deleteReportAPI(id) {
  await deleteReport(id);
  loadAdminReports();
  renderDashboard();
}
window.deleteReportAPI = deleteReportAPI;

function findAdminReport(id) {
  return ADMIN_REPORTS_CACHE.find(report => Number(report.id) === Number(id));
}

function toggleAdminReportReview(id) {
  const review = document.getElementById("admin-report-review-" + id);
  const edit = document.getElementById("admin-report-edit-" + id);
  if (!review) return;

  if (edit) edit.classList.add("hidden");
  document.getElementById("admin-report-resolve-" + id)?.classList.add("hidden");
  review.classList.toggle("hidden");
}
window.toggleAdminReportReview = toggleAdminReportReview;

function showAdminEditReport(id) {
  const report = findAdminReport(id);
  const edit = document.getElementById("admin-report-edit-" + id);
  const review = document.getElementById("admin-report-review-" + id);
  if (!report || !edit) return;

  if (review) review.classList.add("hidden");
  document.getElementById("admin-report-resolve-" + id)?.classList.add("hidden");
  edit.classList.remove("hidden");
}
window.showAdminEditReport = showAdminEditReport;

function hideAdminEditReport(id) {
  const edit = document.getElementById("admin-report-edit-" + id);
  if (edit) edit.classList.add("hidden");
}
window.hideAdminEditReport = hideAdminEditReport;

async function saveAdminReport(id) {
  try {
    const token = `admin-${id}`;
    const location = document.getElementById("edit-location-" + token).value.trim();
    const latitude = document.getElementById("edit-latitude-" + token).value;
    const longitude = document.getElementById("edit-longitude-" + token).value;
    const description = document.getElementById("edit-description-" + token).value.trim();
    const severity = document.getElementById("edit-severity-" + token).value;
    const status = document.getElementById("edit-status-" + token).value;
    const proofPhoto = document.getElementById("edit-proof-photo-" + token).files[0];

    if (!location || !description || !severity || !status) {
      throw new Error("Please fill in location, description, severity, and status.");
    }

    // Resolving needs repair proof, which is collected by the resolve form.
    const current = findAdminReport(id);
    if (status === "resolved" && current?.status !== "resolved" && !current?.resolution_photo_url) {
      alert('To mark this report resolved, use "Resolve" and attach an "after" photo of the repair.');
      hideAdminEditReport(id);
      toggleResolveForm(id);
      return;
    }

    const payload = new FormData();
    payload.append("location", location);
    payload.append("description", description);
    payload.append("severity", severity);
    payload.append("status", status);
    if (latitude) payload.append("latitude", latitude);
    if (longitude) payload.append("longitude", longitude);
    if (proofPhoto) payload.append("proof_photo", proofPhoto);

    await updateReport(id, payload);
    await loadAdminReports();
    await renderDashboard();
  } catch (err) {
    alert(err.message);
  }
}
window.saveAdminReport = saveAdminReport;

/* ================= MY REPORTS ================= */
async function loadMyReports() {
  const el = document.getElementById("myreports-list");

  try {
    const res = await getMyReports();
    const reports = unwrap(res);
    MY_REPORTS_CACHE = reports;

    if (!reports.length) {
      el.innerHTML = emptyState("No reports found");
      refreshIcons();
      return;
    }

    el.innerHTML = reports.map(r => myReportCard(r)).join("");
    refreshIcons();
  } catch (err) {
    el.innerHTML = `<p>${err.message}</p>`;
  }
}

function findMyReport(id) {
  return MY_REPORTS_CACHE.find(report => Number(report.id) === Number(id));
}

function toggleReportReview(id) {
  const review = document.getElementById("report-review-" + id);
  const edit = document.getElementById("report-edit-" + id);
  if (!review) return;

  if (edit) edit.classList.add("hidden");
  review.classList.toggle("hidden");
}
window.toggleReportReview = toggleReportReview;

function showEditReport(id) {
  const report = findMyReport(id);
  const edit = document.getElementById("report-edit-" + id);
  const review = document.getElementById("report-review-" + id);
  if (!report || !edit) return;

  if (review) review.classList.add("hidden");
  edit.classList.remove("hidden");
}
window.showEditReport = showEditReport;

function hideEditReport(id) {
  const edit = document.getElementById("report-edit-" + id);
  if (edit) edit.classList.add("hidden");
}
window.hideEditReport = hideEditReport;

async function saveMyReport(id) {
  try {
    const location = document.getElementById("edit-location-" + id).value.trim();
    const latitude = document.getElementById("edit-latitude-" + id).value;
    const longitude = document.getElementById("edit-longitude-" + id).value;
    const description = document.getElementById("edit-description-" + id).value.trim();
    const severity = document.getElementById("edit-severity-" + id).value;
    const proofPhoto = document.getElementById("edit-proof-photo-" + id).files[0];

    if (!location || !description || !severity) {
      throw new Error("Please fill in location, description, and severity.");
    }

    const buildPayload = (distinctIssue = false) => {
      const payload = new FormData();
      payload.append("location", location);
      payload.append("description", description);
      payload.append("severity", severity);
      if (latitude) payload.append("latitude", latitude);
      if (longitude) payload.append("longitude", longitude);
      if (proofPhoto) payload.append("proof_photo", proofPhoto);
      if (distinctIssue) payload.append("distinct_issue", "1");
      return payload;
    };

    try {
      await updateReport(id, buildPayload());
    } catch (err) {
      // Moving the report next to an existing open one: confirm it is a different defect.
      if (err.status !== 409 || err.data?.code !== "nearby_reports") throw err;
      const nearby = (err.data.data || [])
        .map(r => `#${r.id} ${r.location} (${Math.round(r.distance_meters)} m away)`)
        .join("\n");
      const confirmed = confirm(
        `These open reports are within 50 metres of the new location:\n\n${nearby}\n\n` +
        "If one of them is the same defect, cancel and repost it from the map instead.\n" +
        "Save anyway as a different defect?"
      );
      if (!confirmed) return;
      await updateReport(id, buildPayload(true));
    }
    await loadMyReports();
    await renderDashboard();
  } catch (err) {
    alert(err.message);
  }
}
window.saveMyReport = saveMyReport;

/* ================= PROFILE ================= */
function loadProfileForm() {
  if (!window.USER) return;

  const name = document.getElementById("profile-name");
  const email = document.getElementById("profile-email");
  const phone = document.getElementById("profile-phone");
  const password = document.getElementById("profile-password");

  if (name) name.value = window.USER.name || "";
  if (email) email.value = window.USER.email || "";
  if (phone) phone.value = window.USER.phone || "";
  if (password) password.value = "";
}

async function saveProfile() {
  try {
    const name = document.getElementById("profile-name").value.trim();
    const email = document.getElementById("profile-email").value.trim();
    const phone = document.getElementById("profile-phone").value.trim();
    const password = document.getElementById("profile-password").value;

    if (!name || !email) {
      throw new Error("Please fill in name and email.");
    }
    if (password && password.length < 8) {
      throw new Error("Password must be at least 8 characters.");
    }

    const payload = { name, email, phone };
    if (password) payload.password = password;

    const res = await updateProfile(payload);
    window.USER = res.user;
    localStorage.setItem("user", JSON.stringify(res.user));
    updateUserChrome();

    const message = document.getElementById("profile-message");
    if (message) {
      message.classList.remove("hidden");
      setTimeout(() => message.classList.add("hidden"), 2500);
    }

    loadProfileForm();
  } catch (err) {
    alert(err.message);
  }
}
window.saveProfile = saveProfile;

/* ================= USERS ================= */
async function loadUsers() {
  const el = document.getElementById("users-list");
  if (!el) return;

  if (!isAdmin()) {
    el.innerHTML = `
      <div class="access-denied">
        <i data-lucide="lock-keyhole"></i>
        <h3>Access denied</h3>
        <p>Only admin users can manage accounts.</p>
      </div>
    `;
    refreshIcons();
    return;
  }

  try {
    const res = await getUsers({ page: 1, per_page: USERS_PAGE_SIZE });
    const users = unwrap(res);
    USERS_CACHE = users;

    if (!users.length) {
      el.innerHTML = emptyState("No users found");
      refreshIcons();
      return;
    }

    el.innerHTML = `<div id="users-results">${users.map(user => userCard(user)).join("")}</div><div id="users-more"></div>`;
    renderLoadMore("users-more", res.meta, async page => {
      const next = await getUsers({ page, per_page: USERS_PAGE_SIZE });
      const more = unwrap(next);
      USERS_CACHE = USERS_CACHE.concat(more);
      document.getElementById("users-results").insertAdjacentHTML("beforeend", more.map(user => userCard(user)).join(""));
      return next.meta;
    });
    refreshIcons();
  } catch (err) {
    el.innerHTML = `<p>${err.message}</p>`;
  }
}

function findUser(id) {
  return USERS_CACHE.find(user => Number(user.id) === Number(id));
}

function toggleUserPreview(id) {
  const preview = document.getElementById("user-preview-" + id);
  const edit = document.getElementById("user-edit-" + id);
  if (!preview) return;

  if (edit) edit.classList.add("hidden");
  preview.classList.toggle("hidden");
}
window.toggleUserPreview = toggleUserPreview;

function showUserEdit(id) {
  const user = findUser(id);
  const edit = document.getElementById("user-edit-" + id);
  const preview = document.getElementById("user-preview-" + id);
  if (!user || !edit) return;

  if (preview) preview.classList.add("hidden");
  edit.classList.remove("hidden");
}
window.showUserEdit = showUserEdit;

function hideUserEdit(id) {
  const edit = document.getElementById("user-edit-" + id);
  if (edit) edit.classList.add("hidden");
}
window.hideUserEdit = hideUserEdit;

async function saveUser(id) {
  try {
    const name = document.getElementById("user-name-" + id).value.trim();
    const email = document.getElementById("user-email-" + id).value.trim();
    const role = document.getElementById("user-role-" + id).value;
    const password = document.getElementById("user-password-" + id).value;

    if (!name || !email || !role) {
      throw new Error("Please fill in name, email, and role.");
    }

    const payload = { name, email, role };
    if (password) payload.password = password;

    const res = await updateUser(id, payload);

    if (Number(window.USER?.id) === Number(id)) {
      window.USER = res.data;
      localStorage.setItem("user", JSON.stringify(res.data));
      updateUserChrome();
    }

    await loadUsers();
  } catch (err) {
    alert(err.message);
  }
}
window.saveUser = saveUser;

/* ================= DASHBOARD ================= */
async function renderDashboard() {
  window.ReportMap?.load();
  try {
    // Admins get totals computed on the server, so only 8 reports are downloaded.
    const res = isAdmin() ? await getAllReports({ page: 1, per_page: 8 }) : await getMyReports();
    const reports = unwrap(res);
    const counts = res.meta?.counts || {
      total: reports.length,
      pending: reports.filter(r => r.status === "new" || r.status === "pending").length,
      resolved: reports.filter(r => r.status === "resolved").length,
      critical: reports.filter(r => r.severity === "critical").length
    };

    const total = document.getElementById("dash-total");
    const pending = document.getElementById("dash-pending");
    const resolved = document.getElementById("dash-resolved");
    const critical = document.getElementById("dash-critical");

    if (total) total.innerText = counts.total;
    if (pending) pending.innerText = counts.pending;
    if (resolved) resolved.innerText = counts.resolved;
    if (critical) critical.innerText = counts.critical;

    const list = document.getElementById("dashboard-list");
    if (list) {
      list.innerHTML = reports.slice(0, 8).map(r => reportCard(r)).join("") || emptyState("No reports yet");
      refreshIcons();
    }
  } catch (err) {
    const list = document.getElementById("dashboard-list");
    if (list) list.innerHTML = `<p>${err.message}</p>`;
  }
}

/* ================= ADMIN BELL (repost alerts) ================= */
const ADMIN_BELL_POLL_MS = 60000;
let adminBellTimer = null;
let adminBellLastUnread = null;
let adminBellItems = [];

function startAdminBell() {
  if (!isAdmin() || adminBellTimer) return;
  document.getElementById("admin-bell")?.classList.remove("hidden");
  refreshAdminBell();
  adminBellTimer = setInterval(() => {
    if (!document.hidden) refreshAdminBell();
  }, ADMIN_BELL_POLL_MS);
  document.addEventListener("visibilitychange", () => {
    if (!document.hidden) refreshAdminBell();
  });
  document.addEventListener("click", event => {
    const bell = document.getElementById("admin-bell");
    if (bell && !bell.contains(event.target)) closeAdminBell();
  });
}

async function refreshAdminBell() {
  try {
    const res = await getAdminNotifications();
    adminBellItems = res.data || [];
    const unread = Number(res.unread_count || 0);

    const badge = document.getElementById("admin-bell-count");
    if (badge) {
      badge.textContent = unread > 99 ? "99+" : String(unread);
      badge.classList.toggle("hidden", unread === 0);
      badge.classList.toggle("priority", adminBellItems.some(n => !n.read && n.priority));
    }
    document.title = (unread ? `(${unread}) ` : "") + document.title.replace(/^\(\d+\+?\)\s*/, "");

    // Nudge: a toast when new alerts arrive while the admin is working.
    if (adminBellLastUnread !== null && unread > adminBellLastUnread) {
      const newest = adminBellItems.find(n => !n.read);
      if (newest) showAdminToast(newest);
    }
    adminBellLastUnread = unread;
    renderAdminBellList();
  } catch (_) {
    // Polling is best effort; the next tick retries.
  }
}

function renderAdminBellList() {
  const list = document.getElementById("admin-bell-list");
  if (!list) return;
  if (!adminBellItems.length) {
    list.innerHTML = `<p class="admin-bell-empty">No alerts yet. You will be notified here when someone reposts an open report.</p>`;
    return;
  }
  list.innerHTML = adminBellItems.map(n => `
    <button type="button" class="admin-bell-item ${n.read ? "" : "unread"} ${n.priority ? "priority" : ""}" data-alert-id="${escapeHtml(n.id)}">
      <span class="admin-bell-item-top">
        ${n.priority ? `<span class="pill pill-critical">Priority</span>` : ""}
        <strong>#${Number(n.report_id)} ${escapeHtml(n.location || "")}</strong>
      </span>
      <span class="admin-bell-item-msg">${escapeHtml(n.message || "")}</span>
      <span class="report-date">${n.created_at ? escapeHtml(new Date(n.created_at).toLocaleString()) : ""}</span>
    </button>
  `).join("");
  list.querySelectorAll("[data-alert-id]").forEach(button => {
    button.addEventListener("click", () => openAdminAlert(button.dataset.alertId));
  });
}

function toggleAdminBell() {
  const panel = document.getElementById("admin-bell-panel");
  if (!panel) return;
  const open = panel.classList.toggle("hidden") === false;
  document.getElementById("admin-bell-button")?.setAttribute("aria-expanded", String(open));
  if (open) refreshAdminBell();
}
window.toggleAdminBell = toggleAdminBell;

function closeAdminBell() {
  document.getElementById("admin-bell-panel")?.classList.add("hidden");
  document.getElementById("admin-bell-button")?.setAttribute("aria-expanded", "false");
}

async function openAdminAlert(alertId) {
  const alertItem = adminBellItems.find(n => n.id === alertId);
  closeAdminBell();
  if (!alertItem) return;
  if (!alertItem.read) {
    markAdminNotificationRead(alertId).then(refreshAdminBell).catch(() => {});
  }

  // Most-reposted order puts the alerted report at or near the top.
  switchSection("admin");
  const sort = document.getElementById("admin-report-sort");
  if (sort) sort.value = "reposts";
  await loadAdminReports();
  const card = document.getElementById("admin-report-item-" + Number(alertItem.report_id));
  if (card) {
    card.scrollIntoView({ behavior: "smooth", block: "center" });
    card.classList.add("alert-highlight");
    setTimeout(() => card.classList.remove("alert-highlight"), 2500);
  } else {
    alert(`Report #${Number(alertItem.report_id)} is no longer in the open list. It may have been deleted, or use "Load more" to find it.`);
  }
}

async function markAllAdminAlertsRead() {
  try {
    await markAllAdminNotificationsRead();
    await refreshAdminBell();
  } catch (err) {
    alert(err.message);
  }
}
window.markAllAdminAlertsRead = markAllAdminAlertsRead;

function showAdminToast(alertItem) {
  const toast = document.getElementById("admin-toast");
  if (!toast) return;
  toast.innerHTML = `<i data-lucide="bell-ring"></i><span>${escapeHtml(alertItem.message || "New community alert")}</span>`;
  toast.classList.remove("hidden");
  toast.classList.toggle("priority", !!alertItem.priority);
  toast.onclick = () => { toast.classList.add("hidden"); openAdminAlert(alertItem.id); };
  refreshIcons();
  clearTimeout(showAdminToast.timer);
  showAdminToast.timer = setTimeout(() => toast.classList.add("hidden"), 8000);
}

/* ================= INIT ================= */
window.onload = () => {
  if (window.USER) {
    document.getElementById("loginModal").classList.add("hidden");
    document.getElementById("app").classList.remove("hidden");
    updateUserChrome();
    switchSection("dashboard");

    if (isAdmin()) loadAdminReports();
    if (isAdmin()) loadUsers();
    if (isAdmin()) startAdminBell();
    loadMyReports();
    renderDashboard();

    // App shortcuts (installed PWA) open a specific screen: ?section=report
    const section = new URLSearchParams(location.search).get("section");
    const allowed = ["dashboard", "report", "myreports", "profile"].concat(isAdmin() ? ["admin", "users"] : []);
    if (section && allowed.includes(section)) switchSection(section);
  }
};

function updateUserChrome() {
  if (!window.USER) return;

  const name = document.getElementById("user-display-name");
  const role = document.getElementById("user-display-role");
  const reporter = document.getElementById("input-reporter");

  if (name) name.innerText = window.USER.name || "User";
  if (role) role.innerText = window.USER.role || "Member";
  if (reporter && !reporter.value) reporter.value = window.USER.name || "";

  const adminNav = document.getElementById("nav-admin");
  const usersNav = document.getElementById("nav-users");
  const adminSection = document.getElementById("section-admin");
  const usersSection = document.getElementById("section-users");

  if (adminNav) adminNav.classList.toggle("hidden", !isAdmin());
  if (usersNav) usersNav.classList.toggle("hidden", !isAdmin());
  if (adminSection) adminSection.setAttribute("aria-hidden", String(!isAdmin()));
  if (usersSection) usersSection.setAttribute("aria-hidden", String(!isAdmin()));
  updateDashboardScope();
}

function updateDashboardScope() {
  const eyebrow = document.getElementById("dashboard-eyebrow");
  const subtitle = document.getElementById("dashboard-subtitle");
  const panelTitle = document.getElementById("dashboard-panel-title");

  if (eyebrow) eyebrow.innerText = isAdmin() ? "Road Network Control" : "Personal Report Control";
  if (subtitle) {
    subtitle.innerText = isAdmin()
      ? "Real-time view of all reported road issues and response status."
      : "Personal view of road issues submitted from your account.";
  }
  if (panelTitle) panelTitle.innerText = isAdmin() ? "Recent Reports" : "My Recent Reports";
}

/* ================= UI TOGGLES ================= */
function showLogin() {
  document.getElementById("loginForm").classList.remove("hidden");
  document.getElementById("registerForm").classList.add("hidden");
  document.getElementById("tab-login-btn").classList.add("active");
  document.getElementById("tab-register-btn").classList.remove("active");
}
window.showLogin = showLogin;

function showRegister() {
  document.getElementById("loginForm").classList.add("hidden");
  document.getElementById("registerForm").classList.remove("hidden");
  document.getElementById("tab-register-btn").classList.add("active");
  document.getElementById("tab-login-btn").classList.remove("active");
}
window.showRegister = showRegister;

function togglePasswordVisibility(inputId, btn) {
  const input = document.getElementById(inputId);
  if (!input) return;
  const show = input.type === "password";
  input.type = show ? "text" : "password";
  btn.classList.toggle("is-visible", show);
  btn.setAttribute("aria-pressed", String(show));
  btn.setAttribute("aria-label", show ? "Hide password" : "Show password");
  input.focus();
}
window.togglePasswordVisibility = togglePasswordVisibility;

// Allow deep links from the landing page: /dashboard?mode=register
document.addEventListener("DOMContentLoaded", () => {
  if (window.USER) return;
  const mode = new URLSearchParams(location.search).get("mode");
  if (mode === "register") showRegister();
});

document.addEventListener("keydown", event => {
  if (event.key === "Escape") closeSidebar();
});

window.addEventListener("resize", () => {
  if (window.innerWidth > 900) closeSidebar();
});

/* ================= LOCATION AUTOCOMPLETE (Nominatim) ================= */
(function () {
  let _debounceTimer = null;
  let _activeIndex = -1;
  let _currentResults = [];

  const MIN_CHARS = 3;
  const DEBOUNCE_MS = 400;
  const NOMINATIM_URL = "https://nominatim.openstreetmap.org/search";

  function getElements() {
    return {
      input: document.getElementById("input-location"),
      list: document.getElementById("location-suggestions"),
      latInput: document.getElementById("input-latitude"),
      lngInput: document.getElementById("input-longitude"),
      status: document.getElementById("location-status"),
    };
  }

  function showList(items) {
    const { list } = getElements();
    if (!list) return;

    _currentResults = items;
    _activeIndex = -1;

    if (!items.length) {
      list.innerHTML = `<li class="location-autocomplete-item no-results">No results found</li>`;
      list.style.display = "block";
      return;
    }

    list.innerHTML = items
      .map(
        (item, i) =>
          `<li class="location-autocomplete-item" data-index="${i}" title="${escapeHtml(item.display_name)}">${escapeHtml(item.display_name)}</li>`
      )
      .join("");

    list.querySelectorAll(".location-autocomplete-item[data-index]").forEach((el) => {
      el.addEventListener("mousedown", (e) => {
        e.preventDefault(); // keep focus on input
        selectResult(Number(el.dataset.index));
      });
    });

    list.style.display = "block";
  }

  function hideList() {
    const { list } = getElements();
    if (list) list.style.display = "none";
    _activeIndex = -1;
    _currentResults = [];
  }

  function setActive(index) {
    const { list } = getElements();
    if (!list) return;

    const items = list.querySelectorAll(".location-autocomplete-item[data-index]");
    items.forEach((el, i) => el.classList.toggle("active", i === index));
    _activeIndex = index;

    // Scroll into view
    if (index >= 0 && items[index]) {
      items[index].scrollIntoView({ block: "nearest" });
    }
  }

  function selectResult(index) {
    const { input, latInput, lngInput, status } = getElements();
    const item = _currentResults[index];
    if (!item) return;

    // Build a readable short address from address parts
    const parts = [];
    const addr = item.address || {};
    if (addr.road || addr.pedestrian) parts.push(addr.road || addr.pedestrian);
    if (addr.suburb || addr.neighbourhood) parts.push(addr.suburb || addr.neighbourhood);
    if (addr.city || addr.town || addr.village || addr.municipality)
      parts.push(addr.city || addr.town || addr.village || addr.municipality);
    if (addr.state) parts.push(addr.state);
    if (addr.country) parts.push(addr.country);

    const label = parts.length ? parts.join(", ") : item.display_name;

    if (input) input.value = label;
    if (latInput) latInput.value = item.lat;
    if (lngInput) lngInput.value = item.lon;
    window.checkNearbyReports();
    if (status)
      status.innerText = `✓ ${Number(item.lat).toFixed(5)}, ${Number(item.lon).toFixed(5)}`;

    hideList();
  }

  async function fetchSuggestions(query) {
    const url =
      `${NOMINATIM_URL}?format=json&q=${encodeURIComponent(query)}&limit=6&addressdetails=1&accept-language=en`;

    const res = await fetch(url, {
      headers: { "User-Agent": "RoadReportSystem/1.0 (road-reporting-app)" },
    });

    if (!res.ok) throw new Error("Nominatim request failed");
    return res.json();
  }

  function attachAutocomplete() {
    const { input, status } = getElements();
    if (!input) return; // Page not ready yet; retry on section switch

    input.addEventListener("input", () => {
      const q = input.value.trim();

      // Clear coords when the user edits the field manually
      const { latInput, lngInput } = getElements();
      if (latInput) latInput.value = "";
      if (lngInput) lngInput.value = "";
      document.getElementById('nearby-reports')?.classList.add('hidden');
      if (status) status.innerText = "Manual location";

      clearTimeout(_debounceTimer);

      if (q.length < MIN_CHARS) {
        hideList();
        return;
      }

      _debounceTimer = setTimeout(async () => {
        try {
          const results = await fetchSuggestions(q);
          showList(results);
        } catch (e) {
          hideList();
        }
      }, DEBOUNCE_MS);
    });

    input.addEventListener("keydown", (e) => {
      const { list } = getElements();
      const items = list
        ? list.querySelectorAll(".location-autocomplete-item[data-index]")
        : [];

      if (e.key === "ArrowDown") {
        e.preventDefault();
        const next = Math.min(_activeIndex + 1, items.length - 1);
        setActive(next);
      } else if (e.key === "ArrowUp") {
        e.preventDefault();
        const prev = Math.max(_activeIndex - 1, 0);
        setActive(prev);
      } else if (e.key === "Enter") {
        if (_activeIndex >= 0 && _currentResults[_activeIndex]) {
          e.preventDefault();
          selectResult(_activeIndex);
        }
      } else if (e.key === "Escape") {
        hideList();
      }
    });

    input.addEventListener("blur", () => {
      // Small delay so mousedown on list item fires first
      setTimeout(hideList, 150);
    });
  }

  // Attach once DOM is ready, and again whenever the Report section becomes visible
  // (because the section is initially hidden and input may not exist yet)
  document.addEventListener("DOMContentLoaded", () => {
    attachAutocomplete();
  });

  // Patch switchSection to re-attach if needed
  const _origSwitch = window.switchSection;
  window.switchSection = function (name) {
    _origSwitch && _origSwitch(name);
    if (name === "report") {
      // Brief timeout for DOM to settle
      setTimeout(attachAutocomplete, 50);
    }
  };

  // Close on outside click
  document.addEventListener("click", (e) => {
    const { input, list } = getElements();
    if (!list) return;
    if (input && !input.contains(e.target) && !list.contains(e.target)) {
      hideList();
    }
  });
})();
