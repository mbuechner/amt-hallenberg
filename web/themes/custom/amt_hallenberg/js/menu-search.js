(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.amtMenuSearch = {
    attach(context) {
      once('amt-menu-search', '.amt-menu-search', context).forEach((region) => {
        const toggle = region.closest('.amt-bar-inner').querySelector('.amt-menu-toggle');
        const resultInput = () => document.querySelector('main .amt-result-search [data-amt-keywords]');

        toggle.addEventListener('shown.bs.dropdown', () => {
          const input = region.querySelector('.amt-search [name="keywords"]');
          if (!input) return;
          const current = resultInput();
          if (current) input.value = current.value;
          // Keep the links visible on touchscreens until the visitor taps the field.
          if (window.matchMedia('(pointer: fine)').matches) input.focus({ preventScroll: true });
        });

        region.addEventListener('submit', (event) => {
          const form = event.target;
          const current = resultInput();
          if (form.matches('.amt-search') && current?.form) {
            // Submit through Views to keep the current matching mode and filters.
            event.preventDefault();
            current.value = form.elements.namedItem('keywords').value;
            current.form.requestSubmit();
          }
        });
      });
    },
  };
})(Drupal, once);
