/* Pembantu Leaflet bersama (basemap OSM, penanda, batas Lampung, clustering ringan). Tanpa data karangan. */
(function () {
  'use strict';
  const MK = (window.MapKit = {});
  MK.CENTER = [-4.95, 105.15];
  MK.BOUNDS = L.latLngBounds([[-6.3, 103.5], [-3.6, 106.3]]);
  MK.base = (el, o = {}) => {
    const m = L.map(el, Object.assign({ center: MK.CENTER, zoom: 8, minZoom: 7, maxZoom: 18, maxBounds: MK.BOUNDS.pad(.3), scrollWheelZoom: false, zoomSnap: .5 }, o));
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap', maxZoom: 19 }).addTo(m);
    return m;
  };
  MK.pin = (c, shape) => L.divIcon({ className: '', iconSize: [22, 22], iconAnchor: [11, 11], popupAnchor: [0, -10], html: '<div class="mk' + (shape === 'sq' ? ' sq' : '') + '" style="background:' + c + '"></div>' });
  /* Aktifkan zoom dengan roda hanya setelah peta diklik (agar halaman tetap bisa di-scroll) */
  MK.wheelOnFocus = m => { m.on('click focus', () => m.scrollWheelZoom.enable()); m.on('mouseout', () => m.scrollWheelZoom.disable()); };

  /* Clusterer spasial ringan: viewport culling + pengelompokan grid saat titik banyak (> threshold) & belum zoom penuh */
  MK.clusterGroup = (map, opts = {}) => {
    const cell = opts.cell || 54, thr = opts.threshold || 20, maxZ = opts.disableAtZoom || 14, color = opts.color || '#059669';
    const grp = L.layerGroup();
    let items = [], active = false;
    const render = () => {
      grp.clearLayers();
      if (!active || !map) return;
      const b = map.getBounds().pad(0.25), vis = items.filter(x => b.contains([x.lat, x.lng]));
      if (vis.length <= thr || map.getZoom() >= maxZ) {
        vis.forEach(x => grp.addLayer(x.marker));
        return;
      }
      const buckets = new Map();
      vis.forEach(x => {
        const pt = map.latLngToLayerPoint([x.lat, x.lng]);
        const key = Math.floor(pt.x / cell) + ':' + Math.floor(pt.y / cell);
        let bk = buckets.get(key);
        if (!bk) { bk = { items: [], slat: 0, slng: 0 }; buckets.set(key, bk); }
        bk.items.push(x); bk.slat += x.lat; bk.slng += x.lng;
      });
      buckets.forEach(bk => {
        if (bk.items.length === 1) { grp.addLayer(bk.items[0].marker); return; }
        const n = bk.items.length, clat = bk.slat / n, clng = bk.slng / n;
        const icon = L.divIcon({ className: '', iconSize: [34, 34], iconAnchor: [17, 17], html: '<div class="mk-cl" style="--cl:' + color + '" title="' + n + ' titik — klik untuk perbesar">' + n + '</div>' });
        const cm = L.marker([clat, clng], { icon });
        cm.on('click', () => map.setView([clat, clng], Math.min(map.getMaxZoom() || 18, map.getZoom() + 2)));
        grp.addLayer(cm);
      });
    };
    const onMove = () => { if (active) render(); };
    if (map) { map.on('zoomend moveend', onMove); }
    return {
      setItems(list) { items = list || []; if (active) render(); },
      clear() { items = []; grp.clearLayers(); },
      addTo(m) { active = true; if (!map && m) { map = m; map.on('zoomend moveend', onMove); } grp.addTo(map); render(); return this; },
      removeFrom(m) { active = false; (m || map) && (m || map).removeLayer(grp); grp.clearLayers(); return this; },
      isActive() { return active; },
      refresh: render
    };
  };
})();
