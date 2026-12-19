/* CartMuse Free. GPL-2.0-or-later. */
(() => {
  'use strict';
  const copy = window.cartMuseFree || {};
  document.querySelectorAll('.cartmuse-search').forEach((root) => {
    if (root.dataset.ready) return;
    root.dataset.ready = '1';
    const form = root.querySelector('form');
    const input = form.querySelector('input[type="search"]');
    const panel = root.querySelector('.cartmuse-search__panel');
    const status = root.querySelector('.cartmuse-search__status');
    const items = root.querySelector('.cartmuse-search__items');
    const all = root.querySelector('.cartmuse-search__all');
    let timer;
    let controller;
    let sequence = 0;
    const close = () => {
      sequence += 1;
      clearTimeout(timer);
      controller?.abort();
      root.classList.remove('is-loading');
      panel.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      status.setAttribute('aria-busy', 'false');
    };
    const search = async () => {
      const query = input.value.trim();
      if (query.length < 2) { close(); return; }
      const current = ++sequence;
      controller?.abort();
      const request = new AbortController();
      controller = request;
      panel.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      status.setAttribute('aria-busy', 'true');
      root.classList.add('is-loading');
      status.textContent = copy.loading || 'Searching...';
      items.replaceChildren();
      all.hidden = true;
      try {
        const url = new URL(root.dataset.endpoint);
        url.searchParams.set('q', query);
        const response = await fetch(url, { signal: request.signal, credentials: 'same-origin' });
        const data = await response.json();
        if (current !== sequence) return;
        if (!response.ok || !Array.isArray(data.products)) throw new Error('Search unavailable');
        status.textContent = data.products.length ? (copy.found || 'Products found: %d').replace('%d', String(data.products.length)) : (copy.empty || 'No matching products found.');
        data.products.forEach((product) => {
          const link = document.createElement('a');
          link.className = 'cartmuse-search__product';
          link.href = product.url;
          const img = document.createElement('img');
          img.src = product.image;
          img.alt = '';
          img.width = 52;
          img.height = 52;
          img.loading = 'lazy';
          const details = document.createElement('span');
          const title = document.createElement('strong');
          title.textContent = product.name;
          const price = document.createElement('span');
          price.className = 'cartmuse-search__price';
          // This markup comes from wc_get_price_html(), sanitized with wp_kses_post().
          price.innerHTML = product.price_html;
          details.append(title, price);
          link.append(img, details);
          items.append(link);
        });
        const destination = new URL(form.action);
        destination.searchParams.set('s', query);
        destination.searchParams.set('post_type', 'product');
        all.href = destination.href;
        all.textContent = copy.viewAll || 'View all results';
        all.hidden = false;
      } catch (error) {
        if (error.name !== 'AbortError' && current === sequence) status.textContent = copy.error || 'Search is temporarily unavailable. Please try again.';
      } finally {
        if (current === sequence) {
          root.classList.remove('is-loading');
          status.setAttribute('aria-busy', 'false');
        }
      }
    };
    input.addEventListener('input', () => {
      close();
      if (input.value.trim().length >= 2) timer = setTimeout(search, 250);
    });
    form.addEventListener('submit', (event) => { event.preventDefault(); clearTimeout(timer); search(); });
    root.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') { close(); input.focus({ preventScroll: true }); }
      if (event.key === 'ArrowDown' && event.target === input && !panel.hidden) {
        const first = items.querySelector('a');
        if (first) { event.preventDefault(); first.focus(); }
      }
    });
    document.addEventListener('pointerdown', (event) => { if (!root.contains(event.target)) close(); });
    root.addEventListener('focusout', () => setTimeout(() => { if (!root.contains(document.activeElement)) close(); }, 0));
  });
})();
