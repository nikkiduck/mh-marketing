/**
 * photo-tabs.js: one photo chooser for every template. Four tabs, in this
 * order and with these names, on every chooser (Nikki, 2026-12-23: "Anywhere
 * there is a photo chooser whether it is for a featured photo, a background
 * image, ANYTHING should show: Upload / Listing Photos / Stock Photos /
 * Content Library"). Until then there were three (2026-12-16: Listing Photos,
 * Stock Library, Upload Your Own, the last one listing the library).
 *
 * Each builder still draws its own tiles into its own box, as it did. This
 * sorts what it drew into the tabs and shows one at a time:
 *
 *   MHPhotoTabs(box, {
 *     drop:    the upload drop zone (an element or a list), shown on Upload only
 *     listing: an element shown on Listing Photos only (a "Choose a listing" box), optional
 *     tile:    the tiles' selector, default '.sp-photo'
 *     id:      tile => its photo id, default the tile's input value or data-id
 *     picked:  () => the ids in use, default the tiles whose input is checked
 *     empty:   { listing, stock, library }: what a tab with nothing in it says
 *     start:   the tab the chooser opens on ('upload', 'listing', 'stock' or 'library'), or a function giving it;
 *              none (or '') = the tab of the photo in use
 *   })  →  { show(tab), tab(), refresh(), follow() }
 *
 * Upload holds the drop zone and nothing else: a photo added there goes into the design and into the person's
 * Content Library (inc/library.php), where its tile is. The builder that has just taken an upload calls
 * show('upload'), which keeps the person where they are.
 *
 * Where it stands (Nikki, 2026-12-21): on the builder's `start` tab (a listing template on Listing Photos, a
 * general one on Upload), and after that wherever the person went. With no `start` (a saved design, the
 * admin's other kinds) it stands with the photo in use. It never moves by itself because photos arrived;
 * follow() sends it back to the start (another listing, another kind).
 *
 * A photo's tab is read from its id: 'upload:…' is one of the Content Library's, 'stock:…' (and the Mont Haus
 * 'placeholder') a stock photo, anything else a listing's. A 'none' tile is on every tab but Upload. Listing
 * Photos and Content Library show their photos at once (their one header is dropped); Stock Photos keeps its
 * areas, each shut until opened. The box scrolls inside itself.
 */
(function () {
  const TABS = [['upload', 'Upload'], ['listing', 'Listing Photos'], ['stock', 'Stock Photos'], ['library', 'Content Library']];

  window.MHPhotoTabs = function (box, opt) {
    opt = opt || {};
    if (!box || box.dataset.ptReady) return null;
    box.dataset.ptReady = '1';
    box.classList.add('pt-box');
    const tileSel = opt.tile || '.sp-photo';
    const idOf = opt.id || (t => { const i = t.querySelector('input'); return (i && i.value) || t.dataset.id || ''; });
    const picked = opt.picked || (() => [...box.querySelectorAll(tileSel)].filter(t => { const i = t.querySelector('input'); return i && i.checked; }).map(idOf));
    const tabOf = id => /^upload:/.test(id) ? 'library' : ((/^stock:/.test(id) || id === 'placeholder') ? 'stock' : (id === 'none' ? 'all' : 'listing'));
    const list = x => !x ? [] : (x.nodeType ? [x] : [...x]);
    const says = Object.assign({ listing: 'No listing photos here.', stock: 'There are no stock photos yet.', library: 'Your Content Library has no photos yet. A photo you upload is kept in it.' }, opt.empty || {});
    says.upload = '';   // Upload is the drop zone: nothing to say

    const bar = document.createElement('div');
    bar.className = 'pt-tabs'; bar.setAttribute('role', 'tablist');
    bar.innerHTML = TABS.map(([k, t]) => '<button type="button" role="tab" data-tab="' + k + '">' + t + '</button>').join('');
    const note = document.createElement('div'); note.className = 'pt-note'; note.hidden = true;
    box.parentNode.insertBefore(bar, box);
    box.parentNode.insertBefore(note, box);
    list(opt.listing).forEach(el => box.parentNode.insertBefore(el, note));   // the "Choose a listing" box sits under the tabs
    list(opt.drop).forEach(el => box.parentNode.insertBefore(el, note));      // and so does the drop zone, on its own tab

    let cur = '', chosen = false, counts = { listing: 0, stock: 0, library: 0 };
    const start = () => { const s = typeof opt.start === 'function' ? opt.start() : opt.start; return TABS.some(t => t[0] === s) ? s : ''; };

    function paint() {
      box.dataset.tab = cur;
      bar.querySelectorAll('button').forEach(b => { const on = b.dataset.tab === cur; b.classList.toggle('on', on); b.setAttribute('aria-selected', String(on)); });
      list(opt.drop).forEach(el => el.classList.toggle('pt-off', cur !== 'upload'));
      list(opt.listing).forEach(el => el.classList.toggle('pt-off', cur !== 'listing'));
      const waiting = !!box.querySelector('.sp-wait');
      const text = (!waiting && cur && cur !== 'upload' && !counts[cur]) ? (says[cur] || '') : '';
      note.textContent = text; note.hidden = text === '';
      box.classList.toggle('pt-none', cur === 'upload' || (!waiting && !!cur && !counts[cur]));
    }

    function sort() {
      counts = { listing: 0, stock: 0, library: 0 };
      let head = null;
      for (const el of [...box.children]) {
        if (el.matches(tileSel)) {
          const t = tabOf(idOf(el));
          el.dataset.pt = t;
          if (t !== 'all') counts[t]++;
          if (head && !head.dataset.pt) head.dataset.pt = t;
          // A listing's photos and the library's are shown at once: their header is dropped and nothing stays folded.
          if (t === 'listing' || t === 'library') { if (el.hidden) el.hidden = false; if (head && head.dataset.pt === t) head.dataset.ptSkip = '1'; }
        } else if (el.matches('.sp-grp, .sp-group, .mp-group')) {
          head = el; delete el.dataset.pt; delete el.dataset.ptSkip;
        } else {
          el.dataset.pt = 'all'; head = null;
        }
      }
      [...box.children].forEach(el => { if (!el.dataset.pt) el.dataset.pt = 'all'; });
      // Where to stand: where the person went; else the builder's start tab; else with the photo in use; else the
      // first tab that has photos.
      if (!chosen || !cur) {
        const used = picked().map(tabOf).filter(t => t !== 'all');
        cur = start() || used[0] || (['listing', 'stock', 'library'].find(k => counts[k]) || 'upload');
      }
      paint();
    }

    bar.addEventListener('click', e => { const b = e.target.closest('button[data-tab]'); if (!b) return; cur = b.dataset.tab; chosen = true; paint(); });
    new MutationObserver(sort).observe(box, { childList: true });
    sort();
    return { show: t => { cur = t; chosen = true; paint(); }, tab: () => cur, refresh: sort, follow: () => { chosen = false; sort(); } };
  };
})();
