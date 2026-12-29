// The reader's place in the conversation: it follows what is written only from the end, and nothing moves what is being read.

const TH_NEAR = 80; // px from the end: closer, one is reading the end
state.follow = true;
const thAtEnd = th => th.scrollHeight - th.scrollTop - th.clientHeight < TH_NEAR;
function thGo(top) { const th = $('#thread'); th.style.scrollBehavior = 'auto'; th.scrollTop = top; th.style.scrollBehavior = ''; }
/** To the end, when that is where one reads; `on`: one just wrote, or opened the conversation. Otherwise a button says that something came. */
function thFollow(on = false) {
  if (on) state.follow = true;
  if (state.follow) thGo($('#thread').scrollHeight);
  $('#th-down').hidden = state.follow;
}
/**
 * Draws a change while what is on the screen stays where it is: the first thing in sight that is still there afterwards keeps its
 * height on the page. A part drawn again is found by its data-mark, since its elements are new.
 */
function thKeep(draw) {
  const th = $('#thread'), top = th.scrollTop, box = th.getBoundingClientRect();
  const seen = [...th.querySelectorAll(':scope > *, [data-mark]')].filter(e => !e.querySelector('[data-mark]')).map(e => [e, e.dataset.mark, e.getBoundingClientRect()])
    .filter(([, , r]) => r.height && r.bottom > box.top && r.top < box.bottom);
  draw();
  thGo(top);
  for (const [e, mark, was] of seen) {
    const now = e.isConnected ? e : mark && th.querySelector(`[data-mark="${CSS.escape(mark)}"]`);
    const r = now && now.getBoundingClientRect(); if (!r?.height) continue;
    if (Math.abs(r.top - was.top) >= 1) thGo(th.scrollTop + r.top - was.top);
    return;
  }
}
function thPlaceWire() {
  const th = $('#thread'); let h = 0;
  // a scroll that comes with a new height (the keyboard, a request above the box) is not the reader's
  new ResizeObserver(() => { h = th.clientHeight; if (state.follow && h) thGo(th.scrollHeight); }).observe(th);
  th.addEventListener('scroll', () => { if (h !== th.clientHeight) return; state.follow = thAtEnd(th); if (state.follow) $('#th-down').hidden = true; });
  $('#th-down button').onclick = () => {
    const b = document.getElementById('pj-brief'); $('#th-down').hidden = true;
    if (b && th.lastElementChild === b) thGo(th.scrollTop + b.getBoundingClientRect().top - th.getBoundingClientRect().top - 16); else thFollow(true);
  };
}
thPlaceWire();
