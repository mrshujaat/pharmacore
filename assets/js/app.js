/* PharmaCore front-end helpers */

/* ---------- modal open/close (data-modal / data-close) ---------- */
document.addEventListener('click', (e) => {
  const opener = e.target.closest('[data-modal]');
  if (opener) {
    document.getElementById(opener.dataset.modal)?.classList.add('open');
  }
  if (e.target.closest('[data-close]') || e.target.classList.contains('modal-back')) {
    e.target.closest('.modal-back')?.classList.remove('open');
  }
});

/* ---------- generic confirm on destructive forms ---------- */
document.addEventListener('submit', (e) => {
  const f = e.target;
  if (f.dataset.confirm && !window.confirm(f.dataset.confirm)) e.preventDefault();
});

/* =====================================================================
   Point of sale — fully keyboard driven
   ---------------------------------------------------------------------
   F2/Insert focus barcode · F3 or / focus search
   3* quantity multiplier · ↑↓ select line · +/- qty · B pill⇄box
   Del remove line · F6 discount · F7 cash · F9 / Ctrl+Enter checkout
   Esc clear · Shift+Esc empty cart · F1 show controls
   ===================================================================== */
if (window.POS_ACTIVE) (() => {
  const root = document.getElementById('pos');
  const csrf = root.dataset.csrf;
  const cart = []; // {id, name, price_per_pill, pills_per_box, stock_pills, unit, qty}

  const $ = (id) => document.getElementById(id);
  const results = $('results');
  const lines = $('cartLines');
  const err = $('posError');
  const search = $('searchInput');   // may be null (perm off)
  const bc = $('barcodeInput');      // may be null (perm off)
  const multBadge = $('multBadge');

  let sel = -1;          // selected cart line
  let hi = -1;           // highlighted search result
  let mult = null;       // pending quantity multiplier
  let numBuf = '';       // digits typed outside inputs (for "3*")
  let lastResults = [];
  let busy = false;

  const fmt = (n) => (Math.round(n * 100) / 100).toFixed(2);
  const esc = (s) => String(s).replace(/[&<>"']/g, (m) =>
    ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));

  const unitPrice = (it) => it.unit === 'box' ? it.price_per_pill * it.pills_per_box : it.price_per_pill;
  const showErr = (m) => { err.textContent = m; err.style.display = 'block'; };
  const clearErr = () => { err.style.display = 'none'; };

  function renderMult() {
    if (!multBadge) return;
    if (mult) { multBadge.textContent = '×' + mult + ' next item'; multBadge.style.display = 'inline-block'; }
    else if (numBuf) { multBadge.textContent = numBuf + '…'; multBadge.style.display = 'inline-block'; }
    else multBadge.style.display = 'none';
  }

  function render() {
    if (!cart.length) {
      lines.innerHTML = '<div class="muted center">— cart is empty —</div>';
      sel = -1;
    } else {
      if (sel >= cart.length) sel = cart.length - 1;
      lines.innerHTML = cart.map((it, i) => `
        <div class="ln ${i === sel ? 'sel' : ''}" data-line="${i}">
          <span style="flex:1">${esc(it.name)}<br>
            <small class="muted">${it.qty} × ${esc(it.unit)} @ ${fmt(unitPrice(it))}</small></span>
          <span class="qty-ctl">
            <button data-i="${i}" data-d="-1" tabindex="-1">−</button>
            <button data-i="${i}" data-d="1" tabindex="-1">+</button>
            <button data-i="${i}" data-u="1" tabindex="-1" title="pill / box [B]">⇄</button>
          </span>
          <span style="min-width:64px;text-align:right">${fmt(unitPrice(it) * it.qty)}</span>
          <span class="del" data-i="${i}" data-x="1" title="remove [Del]">✕</span>
        </div>`).join('');
    }
    const sub = cart.reduce((s, it) => s + unitPrice(it) * it.qty, 0);
    const disc = Math.min(parseFloat($('tDisc').value) || 0, sub);
    const total = sub - disc;
    const cash = parseFloat($('tCash').value) || 0;
    $('tSub').textContent = fmt(sub);
    $('tTotal').textContent = fmt(total);
    $('tChange').textContent = fmt(Math.max(0, cash - total));
    renderMult();
  }

  function addToCart(p, qty) {
    clearErr();
    qty = qty || mult || 1;
    mult = null; numBuf = '';
    const found = cart.find((it) => it.id === p.id && it.unit === 'pill');
    if (found) { found.qty += qty; sel = cart.indexOf(found); }
    else {
      cart.push({ id: p.id, name: p.name, price_per_pill: +p.price_per_pill,
                  pills_per_box: +p.pills_per_box, stock_pills: +p.stock_pills,
                  unit: 'pill', qty });
      sel = cart.length - 1;
    }
    render();
  }

  /* split an optional "3*" prefix off a typed value */
  function splitMult(v) {
    const m = v.match(/^(\d{1,3})\s*[*@]\s*(.*)$/);
    return m ? { qty: Math.max(1, +m[1]), rest: m[2] } : { qty: null, rest: v };
  }

  /* ------- cart line clicks (mouse still works) ------- */
  lines.addEventListener('click', (e) => {
    const lineEl = e.target.closest('.ln[data-line]');
    if (lineEl && e.target === lineEl) { sel = +lineEl.dataset.line; render(); }
    const t = e.target;
    if (t.dataset.i === undefined) return;
    const i = +t.dataset.i;
    sel = i;
    if (t.dataset.x) cart.splice(i, 1);
    else if (t.dataset.u) cart[i].unit = cart[i].unit === 'pill' ? 'box' : 'pill';
    else if (t.dataset.d) cart[i].qty = Math.max(1, cart[i].qty + (+t.dataset.d));
    render();
  });
  $('tDisc').addEventListener('input', render);
  $('tCash').addEventListener('input', render);

  /* ------- manual search ------- */
  let timer;
  function renderResults() {
    results.innerHTML = lastResults.length ? lastResults.map((r, i) => `
      <div class="pos-item ${i === hi ? 'hi' : ''}" data-idx="${i}">
        <span class="nm">${esc(r.name)}
          <small>${esc(r.generic_name || '')} · ${esc(r.category || '')} · ${r.stock_pills} pills in stock</small></span>
        <span class="pr">${fmt(+r.price_per_pill)}/pill<br>
          <small class="muted">${fmt(r.price_per_pill * r.pills_per_box)}/box of ${r.pills_per_box}</small></span>
      </div>`).join('')
      : (search && search.value.trim().length >= 2
          ? '<div class="pos-item muted">No matching products.</div>' : '');
  }

  if (search) {
    search.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(async () => {
        const parsed = splitMult(search.value.trim());
        if (parsed.qty) { mult = parsed.qty; renderMult(); }
        const qv = parsed.rest;
        if (qv.length < 2) { lastResults = []; hi = -1; renderResults(); return; }
        lastResults = await (await fetch('pos.php?api=search&q=' + encodeURIComponent(qv))).json();
        hi = lastResults.length ? 0 : -1;
        renderResults();
      }, 200);
    });

    search.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') { e.preventDefault(); if (lastResults.length) { hi = (hi + 1) % lastResults.length; renderResults(); } }
      else if (e.key === 'ArrowUp') { e.preventDefault(); if (lastResults.length) { hi = (hi - 1 + lastResults.length) % lastResults.length; renderResults(); } }
      else if (e.key === 'Enter') {
        e.preventDefault();
        if (hi >= 0 && lastResults[hi]) {
          addToCart(lastResults[hi]);
          search.value = ''; lastResults = []; hi = -1; renderResults();
        }
      } else if (e.key === 'Escape') {
        search.value = ''; lastResults = []; hi = -1; mult = null; renderResults(); renderMult();
      }
    });

    results.addEventListener('click', (e) => {
      const el = e.target.closest('.pos-item[data-idx]');
      if (el) {
        addToCart(lastResults[+el.dataset.idx]);
        search.value = ''; lastResults = []; hi = -1; renderResults();
        search.focus();
      }
    });
  }

  /* ------- barcode ------- */
  if (bc) {
    bc.addEventListener('keydown', async (e) => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      const parsed = splitMult(bc.value.trim());
      bc.value = '';
      if (parsed.qty && !parsed.rest) { mult = parsed.qty; renderMult(); return; } // "3*" alone arms multiplier
      if (parsed.qty) mult = parsed.qty;
      const code = parsed.rest;
      if (!code) return;
      const r = await (await fetch('pos.php?api=barcode&code=' + encodeURIComponent(code))).json();
      if (r.error) { showErr(r.error); return; }
      addToCart(r);
    });
  }

  /* ------- checkout ------- */
  async function checkout() {
    if (busy) return;
    if (!cart.length) { showErr('Cart is empty.'); return; }
    busy = true;
    $('btnCheckout').disabled = true;
    try {
      const body = {
        items: cart.map((it) => ({ id: it.id, unit: it.unit, qty: it.qty })),
        discount: parseFloat($('tDisc').value) || 0,
        cash: parseFloat($('tCash').value) || 0,
        customer_id: $('customerSel') ? $('customerSel').value : null,
      };
      const res = await fetch('pos.php?api=checkout', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(body),
      });
      const data = await res.json();
      if (data.error) { showErr(data.error); return; }
      window.location = 'receipt.php?id=' + data.sale_id + '&print=1';
      return;
    } finally {
      busy = false;
      $('btnCheckout').disabled = false;
    }
  }
  $('btnCheckout').addEventListener('click', checkout);

  /* ------- global keyboard layer ------- */
  const isFreeTextTarget = (el) =>
    el === search || el === $('tDisc') || el === $('tCash') ||
    (el && (el.tagName === 'SELECT' || el.tagName === 'TEXTAREA'));

  document.addEventListener('keydown', (e) => {
    const a = document.activeElement;

    /* --- keys that work everywhere on the POS page --- */
    switch (e.key) {
      case 'F1':
        e.preventDefault();
        const card = $('kbdCard');
        if (card) { card.scrollIntoView({ block: 'nearest' }); card.classList.remove('pulse'); void card.offsetWidth; card.classList.add('pulse'); }
        return;
      case 'F2': case 'Insert':
        if (bc) { e.preventDefault(); bc.focus(); bc.select(); }
        return;
      case 'F3':
        if (search) { e.preventDefault(); search.focus(); search.select(); }
        return;
      case 'F6':
        e.preventDefault(); $('tDisc').focus(); $('tDisc').select(); return;
      case 'F7':
        e.preventDefault(); $('tCash').focus(); $('tCash').select(); return;
      case 'F9':
        e.preventDefault(); checkout(); return;
      case 'Enter':
        if (e.ctrlKey) { e.preventDefault(); checkout(); return; }
        break;
      case 'Escape':
        if (e.shiftKey) {
          if (cart.length && window.confirm('Empty the whole cart?')) { cart.length = 0; render(); }
          return;
        }
        if (isFreeTextTarget(a) || a === bc) break; // field-level Esc handled there / native
        mult = null; numBuf = ''; sel = -1; clearErr(); render();
        return;
    }

    /* '/' focuses search like on the web */
    if (e.key === '/' && search && !isFreeTextTarget(a) && a !== bc) {
      e.preventDefault(); search.focus(); search.select(); return;
    }

    /* --- cart keys: skip while typing text/amounts (barcode box is fine: codes are digits) --- */
    if (isFreeTextTarget(a)) return;

    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (a === bc && bc.value) return;                // typing a code — leave it alone
      if (!cart.length) return;
      e.preventDefault();
      sel = sel < 0 ? (e.key === 'ArrowDown' ? 0 : cart.length - 1)
                    : (sel + (e.key === 'ArrowDown' ? 1 : -1) + cart.length) % cart.length;
      render();
      return;
    }

    if (sel >= 0 && cart[sel]) {
      if (e.key === '+' || e.key === '=') { e.preventDefault(); cart[sel].qty++; render(); return; }
      if (e.key === '-') { e.preventDefault(); cart[sel].qty = Math.max(1, cart[sel].qty - 1); render(); return; }
      if (e.key === 'b' || e.key === 'B') {
        if (a === bc && bc.value) return;
        e.preventDefault(); cart[sel].unit = cart[sel].unit === 'pill' ? 'box' : 'pill'; render(); return;
      }
      if (e.key === 'Delete') { e.preventDefault(); cart.splice(sel, 1); render(); return; }
    }

    /* --- "3*" multiplier typed with nothing focused --- */
    if (a !== bc) {
      if (/^\d$/.test(e.key)) { numBuf = (numBuf + e.key).slice(0, 3); renderMult(); return; }
      if ((e.key === '*' || e.key === '@') && numBuf) {
        mult = Math.max(1, +numBuf); numBuf = ''; renderMult();
        (bc || search)?.focus();
        return;
      }
    }
  });

  render();
})();
