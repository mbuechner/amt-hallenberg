(function (Drupal, once, L) {
  'use strict';

  const selector = '.amt-stadtkarte__karte';
  const instances = new WeakMap();

  Drupal.behaviors.amtStadtkarte = {
    attach(context) {
      once('amt-stadtkarte', selector, context).forEach((element) => {
        const fallback = element.nextElementSibling;
        element.hidden = false;
        const map = L.map(element, {
          attributionControl: false, zoomControl: false, scrollWheelZoom: false,
        }).setView([50.855, 10.72], 8);
        L.control.zoom({ zoomInTitle: 'Vergrößern', zoomOutTitle: 'Verkleinern' }).addTo(map);
        L.control.attribution({ prefix: false }).addTo(map);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
          maxZoom: 19,
          referrerPolicy: 'strict-origin-when-cross-origin',
          attribution: '<a href="https://www.openstreetmap.org/copyright">© OpenStreetMap-Mitwirkende</a>',
        }).once('tileload', () => { fallback.hidden = true; }).addTo(map);
        L.circleMarker([50.700556, 10.566667], {
          radius: 7, weight: 2, color: 'white', fillColor: '#912929', fillOpacity: 1,
        }).addTo(map).bindTooltip('<strong>Steinbach-Hallenberg</strong>', {
          permanent: true, opacity: 1, direction: 'bottom', offset: [0, 5],
        });
        const resize = new ResizeObserver(() => map.invalidateSize());
        resize.observe(element);
        instances.set(element, { map, resize });
      });
    },
    detach(context, settings, trigger) {
      if (trigger === 'unload') {
        once.remove('amt-stadtkarte', selector, context).forEach((element) => {
          const state = instances.get(element);
          state?.resize.disconnect();
          state?.map.remove();
          instances.delete(element);
          element.hidden = true;
          element.nextElementSibling.hidden = false;
        });
      }
    },
  };
})(Drupal, once, L);
