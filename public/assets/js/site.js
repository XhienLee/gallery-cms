// The Gallery: justified rows and the lightbox. No dependencies.
(() => {
  'use strict';

  // Justified rows: each piece grows in proportion to its aspect ratio, so every row
  // shares one height and nothing is cropped. Without JavaScript the CSS grid still works.
  for (const item of document.querySelectorAll('.justified > li[data-ratio]')) {
    const ratio = parseFloat(item.dataset.ratio);
    if (ratio > 0) {
      item.style.flexGrow = String(ratio);
      // Keep in step with sizes= in gallery.php (ratio × 360 px allows for rows growing to fill the width).
      item.style.flexBasis = `${Math.round(ratio * 240)}px`;
    }
  }

  const list = document.querySelector('[data-lightbox]');
  const dialog = document.getElementById('lightbox');
  if (!list || !dialog || typeof dialog.showModal !== 'function') {
    return;
  }

  const links = Array.from(list.querySelectorAll('a.piece'));
  const img = dialog.querySelector('.lb-img');
  const title = dialog.querySelector('.lb-title');
  const caption = dialog.querySelector('.lb-caption');
  const meta = dialog.querySelector('.lb-meta');
  const count = dialog.querySelector('.lb-count');
  let index = 0;
  let opener = null;
  let scrollY = 0;

  // The full-screen file for a piece, chosen for the space the lightbox gives it.
  const sharp = (link) => {
    const thumb = link.querySelector('img');
    const ratio = (Number(thumb?.getAttribute('width')) || 1) / (Number(thumb?.getAttribute('height')) || 1);
    const image = new Image();
    image.sizes = `${Math.round(Math.min(window.innerWidth * 0.92, (window.innerHeight - 260) * ratio))}px`;
    image.srcset = link.dataset.srcset || '';
    image.src = link.dataset.full;
    return image;
  };

  const preload = (i) => {
    const link = links[(i + links.length) % links.length];
    if (link) {
      sharp(link);
    }
  };

  const show = (i) => {
    index = (i + links.length) % links.length;
    const link = links[index];
    dialog.dataset.mat = link.dataset.mat || 'white';
    // Show the thumbnail already on the page at once, then swap in the sharp file when it has loaded.
    const thumb = link.querySelector('img');
    img.style.setProperty('--ratio', String((Number(thumb?.getAttribute('width')) || 1) / (Number(thumb?.getAttribute('height')) || 1)));
    img.style.setProperty('--h', thumb?.getAttribute('height') || '9999');
    img.removeAttribute('srcset');
    img.src = thumb?.currentSrc || link.dataset.full;
    const full = sharp(link);
    dialog.classList.add('is-loading');
    full.decode().then(() => {
      if (links[index] === link) {
        img.src = full.currentSrc || full.src;
      }
    }).catch(() => {}).finally(() => {
      if (links[index] === link) {
        dialog.classList.remove('is-loading');
      }
    });
    img.alt = link.dataset.alt || '';
    title.textContent = link.dataset.title || '';
    caption.textContent = link.dataset.caption || '';
    meta.textContent = link.dataset.meta || '';
    count.textContent = `${index + 1} of ${links.length}`;
    preload(index + 1);
    preload(index - 1);
  };

  const open = (i, from) => {
    opener = from;
    scrollY = window.scrollY;
    show(i);
    dialog.showModal();
    dialog.querySelector('.lb-close').focus();
  };

  links.forEach((link, i) => {
    link.addEventListener('click', (event) => {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) {
        return;
      }
      event.preventDefault();
      open(i, link);
    });
  });

  dialog.querySelector('.lb-close').addEventListener('click', () => dialog.close());
  dialog.querySelector('.lb-prev').addEventListener('click', () => show(index - 1));
  dialog.querySelector('.lb-next').addEventListener('click', () => show(index + 1));

  dialog.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowRight') {
      event.preventDefault();
      show(index + 1);
    } else if (event.key === 'ArrowLeft') {
      event.preventDefault();
      show(index - 1);
    }
  });

  // Escape closes the dialog natively; afterwards, return to the same spot and the same piece.
  dialog.addEventListener('close', () => {
    img.removeAttribute('srcset');
    window.scrollTo({ top: scrollY });
    if (opener) {
      opener.focus({ preventScroll: true });
    }
  });

  // Swipe left or right on touch screens.
  let startX = null;
  let startY = null;
  const stage = dialog.querySelector('.lb-figure');
  stage.addEventListener('touchstart', (event) => {
    startX = event.touches[0].clientX;
    startY = event.touches[0].clientY;
  }, { passive: true });
  stage.addEventListener('touchend', (event) => {
    if (startX === null) {
      return;
    }
    const dx = event.changedTouches[0].clientX - startX;
    const dy = event.changedTouches[0].clientY - startY;
    startX = null;
    if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) {
      show(index + (dx < 0 ? 1 : -1));
    }
  }, { passive: true });

  // Deep link from the home page: /gallery#work-12 opens that piece.
  const target = window.location.hash.match(/^#work-(\d+)$/);
  if (target) {
    const item = document.getElementById(`work-${target[1]}`);
    const link = item && item.querySelector('a.piece');
    if (link) {
      item.scrollIntoView({ block: 'center' });
    }
  }
})();
