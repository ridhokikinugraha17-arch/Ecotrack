/* Pembantu Leaflet bersama (basemap OSM, penanda, batas Lampung). Tanpa data karangan. */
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
})();
