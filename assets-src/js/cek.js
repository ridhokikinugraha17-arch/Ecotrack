(function () {
  'use strict';
  const el = document.getElementById('trackMap'); if (!el || !window.L) return;
  const la = +el.dataset.lat, ln = +el.dataset.lng, m = MapKit.base(el, { center: [la, ln], zoom: 15 });
  L.marker([la, ln], { icon: MapKit.pin(el.dataset.color || '#EF4444') }).addTo(m);
})();
