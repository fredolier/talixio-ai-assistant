/* Talixio — the new interface's small behaviours (1.73.0, redesign D1: docs/design/redesign/tech-components.md §4.3).
 * Loaded by app.js only under ?ui=next, after it. No dependency, no request, nothing global but window.TalixioUI.
 * - arrow keys, Home and End in menus, tab lists and list boxes (focus moves; Enter or Space activates, as on a button);
 *   the old .space-menu keeps its own handler in app.js, which runs first and stops the key;
 * - Tab stays inside an open <dialog> (a fallback: a modal dialog already makes the page behind it inert);
 * - TalixioUI.toast(text, { title, kind: 'success' | 'error', ms }): a message in a corner, read out by screen readers;
 * - the command / commandfor buttons (<button commandfor="d" command="show-modal">) where the browser lacks them;
 * - 1.74.0 (D2): tooltips on [data-tooltip], a popover placed under the button that opened it, and closedby="any" on a
 *   <dialog> (backdrop click) where the browser lacks it. Escape closes menus (app.js), dialogs and popovers (browser).
 * Markup and ARIA follow Basecoat (MIT) and the WAI-ARIA practices; the styles are in app.css under .ui-next. */
(function () {
  'use strict';
  if (window.TalixioUI) return;
  const visible = el => !el.hidden && !el.closest('[hidden]') && el.getClientRects().length > 0;
  const GROUPS = [
    { box: '[role=menu],[role=menubar]', item: '[role=menuitem],[role=menuitemcheckbox],[role=menuitemradio]', keys: ['ArrowDown', 'ArrowUp'] },
    { box: '[role=tablist]', item: '[role=tab]', keys: ['ArrowRight', 'ArrowLeft'] },
    { box: '[role=listbox]', item: '[role=option]', keys: ['ArrowDown', 'ArrowUp'] },
  ];

  // ---- arrows, Home, End ----
  document.addEventListener('keydown', e => {
    if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey) return;
    const a = document.activeElement;
    if (!a || a.matches('input,textarea,select,[contenteditable=""],[contenteditable=true]')) return;
    for (const g of GROUPS) {
      const box = a.closest(g.box);
      if (!box || !a.matches(g.item)) continue;
      let keys = g.keys;
      if (box.getAttribute('aria-orientation') === 'vertical') keys = ['ArrowDown', 'ArrowUp'];
      if (box.getAttribute('aria-orientation') === 'horizontal') keys = ['ArrowRight', 'ArrowLeft'];
      if (![...keys, 'Home', 'End'].includes(e.key)) return;
      const items = [...box.querySelectorAll(g.item)].filter(i => i.closest(g.box) === box && visible(i) && i.getAttribute('aria-disabled') !== 'true' && !i.disabled);
      const i = items.indexOf(a);
      if (i < 0 || !items.length) return;
      e.preventDefault();
      const n = e.key === 'Home' ? 0 : e.key === 'End' ? items.length - 1 : (i + (e.key === keys[0] ? 1 : -1) + items.length) % items.length;
      if (g.box === '[role=tablist]') items.forEach((t, k) => t.setAttribute('tabindex', k === n ? '0' : '-1')); // one tab stop for the list
      items[n].focus();
      return;
    }
  });

  // ---- Tab stays in an open dialog ----
  const FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]):not([type=hidden]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"]),[contenteditable=""],[contenteditable=true]';
  document.addEventListener('keydown', e => {
    if (e.key !== 'Tab' || e.defaultPrevented) return;
    const d = document.activeElement?.closest?.('dialog[open]');
    if (!d) return;
    const f = [...d.querySelectorAll(FOCUSABLE)].filter(visible);
    if (!f.length) return;
    const first = f[0], last = f[f.length - 1];
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  });

  // ---- toasts ----
  let toaster = null;
  function toast(text, opts = {}) {
    if (!toaster || !toaster.isConnected) {
      toaster = document.createElement('div');
      toaster.className = 'toaster';
      toaster.setAttribute('role', 'status');
      toaster.setAttribute('aria-live', 'polite');
      document.body.appendChild(toaster);
    }
    const el = document.createElement('div');
    el.className = 'toast' + (opts.kind === 'success' || opts.kind === 'error' ? ' ' + opts.kind : '');
    if (opts.kind === 'error') el.setAttribute('role', 'alert');
    const ic = { success: 'circle-check-big', error: 'circle-alert' }[opts.kind] || 'info';
    el.innerHTML = `<svg class="i" aria-hidden="true"><use href="#i-${ic}"/></svg><div class="toast-body"><div class="toast-title"></div><div class="toast-text"></div></div>`;
    const title = el.querySelector('.toast-title'), body = el.querySelector('.toast-text');
    if (opts.title) title.textContent = opts.title; else title.remove();
    body.textContent = text; // text, never markup
    toaster.appendChild(el);
    const gone = () => { el.remove(); if (toaster && !toaster.children.length) { toaster.remove(); toaster = null; } };
    setTimeout(gone, opts.ms || (opts.kind === 'error' ? 8000 : 4000));
    return el;
  }

  // ---- command / commandfor, where the browser lacks them (Safari before 26.2, Firefox before 144) ----
  if (!('commandForElement' in HTMLButtonElement.prototype)) {
    document.addEventListener('click', e => {
      const b = e.target.closest?.('button[commandfor]');
      if (!b || b.disabled) return;
      const el = document.getElementById(b.getAttribute('commandfor')), c = (b.getAttribute('command') || '').toLowerCase();
      if (!el) return;
      if (c === 'show-modal' && el.showModal && !el.open) el.showModal();
      else if (c === 'close' && el.close && el.open) el.close(b.value || undefined);
      else if (c === 'request-close' && el.open) (el.requestClose ? el.requestClose(b.value || undefined) : el.close(b.value || undefined));
      else if (c === 'toggle-popover' && el.togglePopover) el.togglePopover();
      else if (c === 'show-popover' && el.showPopover && !el.matches(':popover-open')) el.showPopover();
      else if (c === 'hide-popover' && el.hidePopover && el.matches(':popover-open')) el.hidePopover();
      else return;
      e.preventDefault();
    });
  }

  // ---- tooltips (1.74.0): <button data-tooltip="Archive" aria-label="Archive">. One .tooltip, shown on hover and on
  // keyboard focus after a short wait, above its trigger (below when there is no room), which it describes; Escape, a
  // click, leaving or blurring hides it (WCAG 1.4.13). The trigger keeps its own accessible name. ----
  let tip = null, tipFor = null, tipTimer = 0;
  function hideTip() {
    clearTimeout(tipTimer);
    if (tipFor) { const d = (tipFor.getAttribute('aria-describedby') || '').split(' ').filter(x => x && x !== 'ui-tooltip'); d.length ? tipFor.setAttribute('aria-describedby', d.join(' ')) : tipFor.removeAttribute('aria-describedby'); }
    if (tip) tip.hidden = true;
    tipFor = null;
  }
  function showTip(el) {
    const text = el.getAttribute('data-tooltip');
    if (!text || !el.isConnected) return;
    if (!tip || !tip.isConnected) {
      tip = document.createElement('div'); tip.className = 'tooltip'; tip.id = 'ui-tooltip'; tip.setAttribute('role', 'tooltip'); tip.hidden = true;
      document.body.appendChild(tip);
    }
    if (tipFor && tipFor !== el) hideTip();
    tip.textContent = text; tip.hidden = false; tipFor = el;
    el.setAttribute('aria-describedby', [...(el.getAttribute('aria-describedby') || '').split(' ').filter(x => x && x !== 'ui-tooltip'), 'ui-tooltip'].join(' '));
    const r = el.getBoundingClientRect(), t = tip.getBoundingClientRect(), gap = 6;
    const top = r.top - t.height - gap >= 0 ? r.top - t.height - gap : r.bottom + gap;
    const left = Math.min(Math.max(4, r.left + r.width / 2 - t.width / 2), innerWidth - t.width - 4);
    tip.style.top = Math.round(top) + 'px'; tip.style.left = Math.round(left) + 'px';
  }
  const tipTarget = e => e.target instanceof Element ? e.target.closest('[data-tooltip]') : null;
  document.addEventListener('pointerover', e => { const el = tipTarget(e); if (el && el !== tipFor) { clearTimeout(tipTimer); tipTimer = setTimeout(() => showTip(el), 400); } });
  document.addEventListener('pointerout', e => { const el = tipTarget(e); if (el && !el.contains(e.relatedTarget)) hideTip(); });
  document.addEventListener('focusin', e => { const el = tipTarget(e); if (el && el.matches(':focus-visible')) showTip(el); });
  document.addEventListener('focusout', e => { if (tipTarget(e) === tipFor) hideTip(); });
  document.addEventListener('pointerdown', hideTip, true);
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && tipFor) hideTip(); }, true);

  // ---- popovers (1.74.0): a [popover] opened by a button (popovertarget or commandfor) is placed under it, aligned
  // with its left edge (right edge, or above, when there is no room). Light dismiss and Escape are the browser's. ----
  document.addEventListener('toggle', e => {
    const p = e.target;
    if (!(p instanceof HTMLElement) || !p.hasAttribute('popover') || e.newState !== 'open') return;
    const id = CSS.escape(p.id || '');
    const b = id && document.querySelector(`[popovertarget="${id}"],[commandfor="${id}"]`);
    if (!b) return;
    const r = b.getBoundingClientRect(), w = p.offsetWidth, h = p.offsetHeight, gap = 4;
    const left = r.left + w <= innerWidth - 4 ? r.left : Math.max(4, r.right - w);
    const top = r.bottom + gap + h <= innerHeight - 4 || r.top - gap - h < 0 ? r.bottom + gap : r.top - gap - h;
    p.style.left = Math.round(left) + 'px'; p.style.top = Math.round(top) + 'px';
  }, true);

  // ---- dialogs (1.74.0): closedby="any" (a click on the backdrop closes) where the browser lacks it ----
  if (!('closedBy' in HTMLDialogElement.prototype)) {
    document.addEventListener('click', e => {
      const d = e.target;
      if (!(d instanceof HTMLDialogElement) || !d.open || d.getAttribute('closedby') !== 'any') return;
      const r = d.getBoundingClientRect();
      if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) d.close();
    });
  }

  window.TalixioUI = Object.freeze({ toast });
})();
