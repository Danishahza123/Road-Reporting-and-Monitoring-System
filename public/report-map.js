/* Community map shows public report fields and private per-user repost state. */
window.ReportMap = (() => {
  let map, layers, reports = [], visible = [], selected = null, loading = false, truncatedNote = '';
  let center = null, fence = null, positionMarker = null, locationRequest = 0;
  const markers = new Map();
  const el = id => document.getElementById(id);
  const colors = { critical: '#e45151', high: '#e78b29', medium: '#ba921c', low: '#4485cf', resolved: '#168c72' };
  const safe = value => escapeHtml(value ?? '');
  const distance = r => center ? map.distance(center, [Number(r.latitude), Number(r.longitude)]) : null;
  const distanceLabel = r => {
    const meters = distance(r);
    return meters === null ? '' : meters < 1000 ? `${Math.round(meters)} m away` : `${(meters / 1000).toFixed(1)} km away`;
  };

  function drawFence() {
    if (fence) map.removeLayer(fence);
    if (positionMarker) map.removeLayer(positionMarker);
    fence = positionMarker = null;
    if (!center) return;
    fence = L.circle(center, { radius: Number(el('map-radius').value), color: '#6c5ce7', fillOpacity: 0.08, weight: 2, interactive: false }).addTo(map);
    positionMarker = L.circleMarker(center, { radius: 7, color: '#fff', weight: 3, fillColor: '#6c5ce7', fillOpacity: 1 }).addTo(map).bindTooltip('Your location');
  }

  function nearMe() {
    const status = el('map-location-status');
    if (!navigator.geolocation || !window.isSecureContext) {
      status.textContent = 'Location requires HTTPS or localhost and a browser with location support.';
      return;
    }
    const request = ++locationRequest;
    el('map-near-me').disabled = true;
    status.textContent = 'Finding your location…';
    navigator.geolocation.getCurrentPosition(position => {
      if (request !== locationRequest) return;
      center = [position.coords.latitude, position.coords.longitude];
      el('map-near-me').disabled = false;
      el('map-clear-radius').disabled = false;
      status.textContent = `Using your current location (accuracy ±${Math.round(position.coords.accuracy)} m). Click Near me to update.`;
      drawFence();
      filter();
    }, error => {
      if (request !== locationRequest) return;
      el('map-near-me').disabled = false;
      status.textContent = ({ 1: 'Location permission denied. Allow location access and try again.', 2: 'Location unavailable. Please try again.', 3: 'Location request timed out. Please try again.' })[error.code] || 'Could not get your location.';
    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
  }

  function clearRadius() {
    ++locationRequest;
    center = null;
    el('map-near-me').disabled = false;
    el('map-clear-radius').disabled = true;
    el('map-location-status').textContent = 'Radius cleared. Showing reports from all locations.';
    drawFence();
    filter();
  }

  function details(report) {
    selected = report?.id ?? null;
    markers.forEach((marker, id) => marker.setZIndexOffset(id === selected ? 1000 : 0));
    if (!report) {
      el('map-details').innerHTML = '<div class="map-placeholder"><h3>Explore your community</h3><p>Select a location on the map or a report below to see its photo, description and latest status.</p></div>';
      return;
    }
    const date = value => value ? safe(new Date(value).toLocaleString()) : 'Unavailable';
    el('map-details').innerHTML = `
      ${report.proof_photo_url ? `<a href="${safe(report.proof_photo_url)}" target="_blank" rel="noopener"><img class="map-proof" src="${safe(report.proof_photo_url)}" alt="Photo submitted with this road report"></a>` : '<div class="map-no-photo">No photo attached</div>'}
      <div class="map-detail-body"><p class="eyebrow">Report #${Number(report.id)}</p>
      <div class="map-badges"><span class="pill">${safe(report.status)}</span><span class="pill" style="color:${colors[report.severity] || colors.low}">${safe(report.severity)} severity</span></div>
      <h3>${safe(report.location)}</h3>${center ? `<p>${distanceLabel(report)} · straight-line distance</p>` : ''}<p class="map-description">${safe(report.description)}</p>
      ${typeof beforeAfterProof === 'function' ? beforeAfterProof(report) : ''}
      <div class="map-repost"><strong>${Number(report.reposts_count || 0)} reposts</strong><p>Confirm this same issue is still present. One repost per person; the original reporter is not included.</p>
      ${report.last_reposted_at ? `<p>Last confirmed: ${date(report.last_reposted_at)}</p>` : ''}
      <button type="button" class="map-directions" id="map-repost-action" ${report.is_owner || (!report.has_reposted && ['resolved', 'rejected'].includes(report.status)) ? 'disabled' : ''}>${report.is_owner ? 'You reported this issue' : report.has_reposted ? 'Undo my repost' : ['resolved', 'rejected'].includes(report.status) ? 'Report closed' : 'Still an issue — repost'}</button><p id="map-repost-status" role="status"></p></div>
      <dl><dt>Reported</dt><dd>${date(report.created_at)}</dd><dt>Last updated</dt><dd>${date(report.updated_at)}</dd><dt>Coordinates</dt><dd>${Number(report.latitude).toFixed(6)}, ${Number(report.longitude).toFixed(6)}</dd></dl>
      <a class="map-directions" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&destination=${Number(report.latitude)},${Number(report.longitude)}">Get directions ↗</a></div>`;
    if (typeof refreshIcons === 'function') refreshIcons();
    el('map-repost-action').addEventListener('click', async event => {
      const button = event.currentTarget;
      button.disabled = true;
      try {
        const activity = unwrap(await repostReport(report.id, !!report.has_reposted));
        Object.assign(report, activity);
        filter(false);
      } catch (error) {
        el('map-repost-status').textContent = error.message;
        button.disabled = false;
      }
    });
  }

  function select(report) {
    details(report);
    map.setView([Number(report.latitude), Number(report.longitude)], Math.max(map.getZoom(), 15));
  }

  function fit() {
    map.invalidateSize();
    if (fence) {
      map.fitBounds(fence.getBounds(), { padding: [20, 20], maxZoom: 16 });
      return;
    }
    if (visible.length) map.fitBounds(visible.map(r => [Number(r.latitude), Number(r.longitude)]), { padding: [35, 35], maxZoom: 16 });
  }

  function filter(fitView = true) {
    const search = el('map-search').value.trim().toLowerCase();
    visible = reports.filter(r => (!el('map-severity').value || r.severity === el('map-severity').value)
      && (!el('map-status').value || r.status === el('map-status').value)
      && `${r.id} ${r.location} ${r.description}`.toLowerCase().includes(search)
      && (!center || distance(r) <= Number(el('map-radius').value)));
    if (center) visible.sort((a, b) => distance(a) - distance(b));
    layers.clearLayers();
    markers.clear();
    visible.forEach(r => {
      const color = colors[r.status === 'resolved' ? 'resolved' : r.severity] || colors.low;
      const marker = L.marker([Number(r.latitude), Number(r.longitude)], {
        title: `Report #${r.id}: ${r.location} (${r.severity}, ${r.status})`,
        icon: L.divIcon({ className: 'incident-marker', html: `<span style="background:${color}">${r.status === 'resolved' ? '✓' : '!'}</span>`, iconSize: [30, 30], iconAnchor: [15, 15] })
      }).addTo(layers).on('click', () => select(r));
      markers.set(r.id, marker);
    });
    el('map-count').textContent = `${visible.length} mapped report${visible.length === 1 ? '' : 's'}${center ? ' within your radius' : ''}${truncatedNote}`;
    const list = el('map-report-list');
    list.replaceChildren();
    visible.forEach(r => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'map-report-option';
      button.textContent = `#${r.id} · ${r.location} · ${r.status} · ${Number(r.reposts_count || 0)} reposts`;
      if (center) button.textContent += ` · ${distanceLabel(r)}`;
      button.addEventListener('click', () => select(r));
      list.append(button);
    });
    if (!visible.length) list.innerHTML = '<p class="map-placeholder">No matching reports with GPS coordinates. Try changing your filters.</p>';
    details(visible.find(r => r.id === selected));
    if (fitView) fit();
  }

  async function load() {
    if (loading || !el('incident-map')) return;
    if (!window.L) {
      el('map-count').textContent = 'Map library unavailable. Reload to retry.';
      return;
    }
    if (!map) {
      map = L.map('incident-map').setView([4.2105, 101.9758], 6);
      const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' }).addTo(map);
      tiles.on('tileerror', () => { el('map-count').textContent = 'Map tiles unavailable. Reports can still be selected below.'; });
      layers = L.layerGroup().addTo(map);
      el('map-search').addEventListener('input', () => filter());
      ['map-severity', 'map-status'].forEach(id => el(id).addEventListener('change', () => filter()));
      el('map-fit').addEventListener('click', fit);
      el('map-near-me').addEventListener('click', nearMe);
      el('map-clear-radius').addEventListener('click', clearRadius);
      el('map-radius').addEventListener('change', () => { drawFence(); filter(); });
      el('map-close').addEventListener('click', () => details(null));
      new ResizeObserver(() => map.invalidateSize()).observe(el('incident-map'));
      details(null);
    }
    loading = true;
    try {
      const response = await fetch(API + '/reports/map', { headers: authHeaders() });
      const result = await handleResponse(response);
      // The server caps the map at the newest reports; say so rather than hide it.
      truncatedNote = result.meta?.truncated
        ? ` (newest ${Number(result.meta.limit)} of ${Number(result.meta.total)} shown)`
        : '';
      reports = unwrap(result).filter(r =>
        r.latitude !== null && r.longitude !== null && r.latitude !== '' && r.longitude !== ''
        && Number.isFinite(Number(r.latitude)) && Number.isFinite(Number(r.longitude))
        && Math.abs(Number(r.latitude)) <= 90 && Math.abs(Number(r.longitude)) <= 180);
      filter();
    } catch (error) {
      el('map-count').textContent = 'Could not load community reports.';
      el('map-details').textContent = error.message;
      el('map-report-list').replaceChildren();
      layers.clearLayers();
    } finally {
      loading = false;
    }
  }
  return { load };
})();
