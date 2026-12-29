/**
 * @file
 * Opens a managed original in Bootstrap's keyboard-accessible image dialog.
 */
((Drupal, once, bootstrap) => {
  'use strict';

  let modal;
  let trigger;

  function getDialog() {
    if (modal) {
      return modal;
    }
    modal = document.createElement('div');
    modal.className = 'modal fade amt-lightbox';
    modal.tabIndex = -1;
    modal.setAttribute('aria-label', Drupal.t('Bild in Großansicht'));
    modal.innerHTML = `
      <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header justify-content-end p-2">
            <button type="button" data-bs-dismiss="modal" class="btn-close m-0"></button>
          </div>
          <figure class="modal-body text-center m-0">
            <img class="img-fluid" alt="">
            <figcaption class="mt-2"></figcaption>
          </figure>
        </div>
      </div>`;
    modal.querySelector('button').setAttribute('aria-label', Drupal.t('Schließen'));
    modal.addEventListener('hidden.bs.modal', () => {
      modal.querySelector('img').removeAttribute('src');
      if (trigger && trigger.isConnected) {
        trigger.focus({ preventScroll: true });
      }
    });
    document.body.append(modal);
    return modal;
  }

  Drupal.behaviors.amtHallenbergLightbox = {
    attach(context) {
      if (!bootstrap || !bootstrap.Modal) {
        return;
      }
      once('amt-image', 'a[data-amt-image]', context).forEach((link) => {
        link.setAttribute('aria-haspopup', 'dialog');
        link.addEventListener('click', (event) => {
          if (event.defaultPrevented || event.button !== 0 || event.ctrlKey ||
              event.metaKey || event.shiftKey || event.altKey) {
            return;
          }
          event.preventDefault();
          trigger = link;
          const dialog = getDialog();
          const photo = dialog.querySelector('img');
          const caption = dialog.querySelector('figcaption');
          photo.alt = link.querySelector('img')?.alt || '';
          photo.src = link.href;
          caption.textContent = link.closest('figure')?.querySelector('figcaption')?.textContent.trim() || '';
          caption.hidden = !caption.textContent;
          bootstrap.Modal.getOrCreateInstance(dialog).show(link);
        });
      });
    },
  };
})(Drupal, once, window.bootstrap);
