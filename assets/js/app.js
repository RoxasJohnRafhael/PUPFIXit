/* PUPFix front-end behaviour: menus, dialogs, slots, confirmations, loading states. */
(function () {
  const ROOT = document.currentScript.src.replace(/assets\/js\/app\.js.*$/, '');
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  // Password show/hide
  $$('[data-toggle-pw]').forEach(b => b.addEventListener('click', () => {
    const i = document.getElementById(b.dataset.togglePw), show = i.type === 'password';
    i.type = show ? 'text' : 'password'; b.textContent = show ? 'Hide' : 'Show';
  }));

  // Mobile sidebar
  const sb = document.getElementById('sidebar'), scrim = document.querySelector('.scrim'), menuBtn = document.querySelector('.menu-btn');
  const setNav = open => {
    if (!sb) return;
    sb.classList.toggle('open', open); document.body.classList.toggle('nav-open', open);
    menuBtn?.setAttribute('aria-expanded', String(open));
  };
  menuBtn?.addEventListener('click', () => setNav(!sb.classList.contains('open')));
  scrim?.addEventListener('click', () => setNav(false));
  sb?.querySelectorAll('nav a').forEach(a => a.addEventListener('click', () => setNav(false)));
  window.addEventListener('resize', () => { if (innerWidth > 900) setNav(false); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') setNav(false); });

  // Tables become stacked cards on phones: copy each column heading onto its cells
  $$('table').forEach(t => {
    const heads = Array.from(t.querySelectorAll('thead th')).map(th => th.textContent.trim());
    t.querySelectorAll('tbody tr').forEach(tr => Array.from(tr.children).forEach((td, i) => { if (heads[i] && !td.classList.contains('empty')) td.dataset.label = heads[i]; }));
  });

  // Notification dropdown
  const bell = document.querySelector('.bell-btn'), dd = document.querySelector('.dropdown');
  if (bell) {
    bell.addEventListener('click', e => { e.stopPropagation(); dd.hidden = !dd.hidden; bell.setAttribute('aria-expanded', String(!dd.hidden)); });
    document.addEventListener('click', e => { if (!dd.contains(e.target)) { dd.hidden = true; bell.setAttribute('aria-expanded', 'false'); } });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') dd.hidden = true; });
  }

  // Dialogs: data-open="dialog-id" fills fields named like the button's data-* attributes
  $$('[data-open]').forEach(btn => btn.addEventListener('click', () => {
    const dlg = document.getElementById(btn.dataset.open), form = dlg.querySelector('form');
    form.reset();
    Object.entries(btn.dataset).forEach(([k, v]) => {
      if (k === 'open') return;
      const f = form.querySelector('[name="' + k + '"]'); if (f) f.value = v;
      dlg.querySelectorAll('[data-text="' + k + '"]').forEach(t => t.textContent = v);
    });
    $$('[data-slots-for]', dlg).forEach(loadSlots);
    dlg.showModal();
  }));
  $$('[data-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
  $$('dialog').forEach(d => d.addEventListener('click', e => { if (e.target === d) d.close(); }));

  // Time slots for a chosen date
  function loadSlots(inp) {
    const sel = document.getElementById(inp.dataset.slotsFor); if (!sel) return;
    if (!inp.value) { sel.innerHTML = '<option value="">Choose a date first</option>'; return; }
    const ex = inp.form.querySelector('[name="id"]')?.value || 0;
    sel.innerHTML = '<option value="">Loading…</option>';
    fetch(ROOT + 'slots.php?date=' + encodeURIComponent(inp.value) + '&exclude=' + ex, { credentials: 'same-origin' })
      .then(r => r.json()).then(d => {
        if (!d.slots || !d.slots.length) { sel.innerHTML = '<option value="">' + (d.error || 'No slots available') + '</option>'; return; }
        sel.innerHTML = '<option value="">Select a time</option>';
        d.slots.forEach(s => {
          const o = document.createElement('option');
          o.value = s.value; o.textContent = s.label + (s.available ? '' : ' (taken)'); o.disabled = !s.available;
          if (s.value === sel.dataset.selected && s.available) o.selected = true;
          sel.appendChild(o);
        });
      }).catch(() => { sel.innerHTML = '<option value="">Could not load slots</option>'; });
  }
  $$('[data-slots-for]').forEach(inp => { inp.addEventListener('change', () => loadSlots(inp)); if (inp.value) loadSlots(inp); });

  // Confirmations and loading state (class only, so the clicked button's value is still submitted)
  $$('form').forEach(f => f.addEventListener('submit', ev => {
    if (f.dataset.confirm && !confirm(f.dataset.confirm)) { ev.preventDefault(); return; }
    if (f.dataset.busy) { ev.preventDefault(); return; }
    f.dataset.busy = '1';
    (ev.submitter || f.querySelector('button:not([type=button])'))?.classList.add('loading');
  }));
  window.addEventListener('pageshow', () => $$('form').forEach(f => { delete f.dataset.busy; $$('.loading', f).forEach(b => b.classList.remove('loading')); }));

  // Image picker: check count and size before upload
  $$('input[type=file][data-max]').forEach(inp => inp.addEventListener('change', () => {
    const note = inp.parentElement.querySelector('.file-note'), files = Array.from(inp.files);
    let msg = files.length ? files.length + ' file(s) selected.' : '';
    if (files.length > +inp.dataset.max) msg = 'Too many files. The limit is ' + inp.dataset.max + '.';
    else if (files.some(f => f.size > +inp.dataset.maxBytes)) msg = 'Each image must be ' + Math.round(inp.dataset.maxBytes / 1048576) + ' MB or smaller.';
    if (msg.startsWith('Too') || msg.startsWith('Each')) inp.value = '';
    if (note) note.textContent = msg;
  }));

  // Tracking page refreshes itself, like a live status board
  const live = document.querySelector('[data-autorefresh]');
  if (live) setInterval(() => { if (!document.hidden) location.reload(); }, (+live.dataset.autorefresh || 30) * 1000);

  // Fade out success messages
  $$('.alert-success').forEach(a => setTimeout(() => { a.style.transition = 'opacity .5s'; a.style.opacity = '0'; setTimeout(() => a.remove(), 600); }, 5000));

  // Numbers on stat cards count up once on load
  if (!matchMedia('(prefers-reduced-motion: reduce)').matches) $$('.stat strong').forEach(el => {
    const txt = el.textContent.trim(), n = parseInt(txt, 10);
    if (!/^\d+$/.test(txt) || n === 0) return;
    const t0 = performance.now(), dur = 800; el.textContent = '0';
    const tick = t => { const p = Math.min(1, (t - t0) / dur); el.textContent = Math.round(n * (1 - Math.pow(1 - p, 3))); if (p < 1) requestAnimationFrame(tick); };
    requestAnimationFrame(tick);
  });
})();
