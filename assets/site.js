{
const rm = matchMedia('(prefers-reduced-motion: reduce)');
const $ = (q, r = document) => r.querySelector(q), $$ = (q, r = document) => [...r.querySelectorAll(q)];

// Header shadow and mobile menu
const hd = $('header.top');
const onScroll = () => hd && hd.classList.toggle('scrolled', scrollY > 8);
addEventListener('scroll', onScroll, { passive: true }); onScroll();
const mb = $('#menu'), nv = $('#nav');
if (mb && nv) {
  const set = o => { nv.classList.toggle('open', o); mb.setAttribute('aria-expanded', o); document.body.classList.toggle('navopen', o); };
  mb.addEventListener('click', () => set(!nv.classList.contains('open')));
  nv.addEventListener('click', e => { if (e.target.closest('a')) set(false); });
  addEventListener('keydown', e => { if (e.key === 'Escape') set(false); });
}

// Reveal on scroll: only for things still below the fold, so nothing is hidden if scripts fail
if ('IntersectionObserver' in window && !rm.matches) {
  const els = $$('[data-r]').filter(e => e.getBoundingClientRect().top > innerHeight * 0.85);
  els.forEach(e => { e.classList.add('pre'); [...e.children].forEach((c, i) => c.style.setProperty('--d', (i * 70) + 'ms')); });
  const io = new IntersectionObserver(es => { for (const x of es) if (x.isIntersecting) { x.target.classList.remove('pre'); io.unobserve(x.target); } }, { rootMargin: '0px 0px -10% 0px' });
  els.forEach(e => io.observe(e));
}

// Copy buttons
for (const b of $$('.cmd button')) b.addEventListener('click', async () => {
  const t = b.previousElementSibling.textContent;
  try { await navigator.clipboard.writeText(t); b.textContent = 'Copied'; b.classList.add('ok'); }
  catch (e) { const r = document.createRange(); r.selectNodeContents(b.previousElementSibling); getSelection().removeAllRanges(); getSelection().addRange(r); b.textContent = 'Press Ctrl+C'; }
  setTimeout(() => { b.textContent = 'Copy'; b.classList.remove('ok'); }, 1800);
});

// Screenshot carousel
const g = $('#gal');
if (g) {
  const figs = $$('figure', g), n = $('#galn');
  const idx = () => Math.round(g.scrollLeft / (figs[0].offsetWidth + 20));
  const go = i => { i = Math.max(0, Math.min(figs.length - 1, i)); g.scrollTo({ left: figs[i].offsetLeft - g.offsetLeft, behavior: rm.matches ? 'auto' : 'smooth' }); };
  $('#prev').addEventListener('click', () => go(idx() - 1));
  $('#next').addEventListener('click', () => go(idx() + 1));
  g.addEventListener('keydown', e => { if (e.key === 'ArrowRight') { e.preventDefault(); go(idx() + 1); } if (e.key === 'ArrowLeft') { e.preventDefault(); go(idx() - 1); } });
  g.addEventListener('scroll', () => { n.textContent = (idx() + 1) + ' / ' + figs.length; }, { passive: true });
}

// Docs: highlight the section you're reading
const aside = $('.doc aside');
if (aside && 'IntersectionObserver' in window) {
  const links = $$('a', aside);
  const spy = new IntersectionObserver(es => {
    for (const x of es) if (x.isIntersecting) links.forEach(a => a.toggleAttribute('aria-current', a.hash === '#' + x.target.id));
  }, { rootMargin: '0px 0px -70% 0px' });
  $$('article h2[id]').forEach(h => spy.observe(h));
}

// Hero animation: changed files travel along the push or pull arrow
const demo = $('#demo');
if (demo) {
  const paths = { push: $('#pPush', demo), pull: $('#pPull', demo) };
  const pk = $$('.pk', demo), bar = $('#scrbar', demo), stat = $('#stat'), btnT = $('.btnT', demo);
  const btns = $$('[data-mode]');
  const D = 6000, W = 154;
  let mode = 'push', t0 = performance.now(), raf = 0, visible = true;
  const ease = u => u < .5 ? 2 * u * u : 1 - ((-2 * u + 2) ** 2) / 2;
  const frame = now => {
    const t = ((((now - t0) % D) + D) % D) / D, p = paths[mode], L = p.getTotalLength();
    pk.forEach((el, i) => {
      const s = 0.06 + i * 0.13, e = s + 0.42; let u = (t - s) / (e - s);
      if (u < 0 || u > 1) { el.setAttribute('opacity', 0); return; }
      const pt = p.getPointAtLength(ease(u) * L);
      el.setAttribute('transform', `translate(${(pt.x - 36).toFixed(1)} ${(pt.y - 11).toFixed(1)})`);
      el.setAttribute('opacity', u < .1 ? u / .1 : u > .9 ? (1 - u) / .1 : 1);
    });
    const prog = Math.min(1, t / 0.86);
    bar.setAttribute('width', (prog * W).toFixed(1));
    demo.classList.toggle('done', prog >= 1);
    const verb = mode === 'push' ? 'Pushing' : 'Pulling';
    stat.textContent = prog < 1 ? `${verb} 3 changed items, skipping the rest… ${Math.round(prog * 100)}%` : 'Done. The replaced site is kept for 24 hours, so you can undo.';
    if (!rm.matches && visible) raf = requestAnimationFrame(frame);
  };
  const setMode = m => {
    mode = m; demo.dataset.mode = m; btnT.textContent = m === 'push' ? 'Push' : 'Pull';
    btns.forEach(b => b.setAttribute('aria-pressed', b.dataset.mode === m));
    t0 = performance.now(); cancelAnimationFrame(raf);
    if (rm.matches) frame(t0 + D * 0.42); else raf = requestAnimationFrame(frame);
  };
  btns.forEach(b => b.addEventListener('click', () => setMode(b.dataset.mode)));
  if ('IntersectionObserver' in window) new IntersectionObserver(es => {
    visible = es[0].isIntersecting; cancelAnimationFrame(raf);
    if (visible && !rm.matches) raf = requestAnimationFrame(frame);
  }).observe(demo);
  setMode('push');
}
}
