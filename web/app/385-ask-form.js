// Several questions of an agent on one small form (1.310.0): one choice, boxes to tick, or your words; what is advised is ticked.
// The server says the questions (PlainAsk::form) and what each choice stands for: nothing here comes from an agent as HTML.
/** One form per session and turn: a page drawn again finds it as it was, with what is ticked and written. */
const ASK_FORMS = new Map();
let askFormN = 0;
/** Yes or no: two short choices side by side, without « something else ». */
const askYesNo = q => { const v = Object.values(q.options).map(x => x.trim().toLowerCase().replace(/[.!]$/, '')); return !q.many && v.length === 2 && [['oui', 'non'], ['yes', 'no']].some(p => p.every(x => v.includes(x))); };
/** The form of a session's questions, to place in a card. done(answer): once they are sent. */
function askForm(id, seq, qs, done) {
  const key = `${id} ${seq} ${qs.length} ${qs.flatMap(q => q.shows || []).map(s => s.v)}`;
  let f = ASK_FORMS.get(key);
  if (!f) {
    f = askFormNew(id, seq, qs);
    ASK_FORMS.set(key, f);
    if (ASK_FORMS.size > 30) ASK_FORMS.delete(ASK_FORMS.keys().next().value);
  }
  f.done = done;
  const at = f.at; // the field being written in, when the page was drawn again under it
  if (at) requestAnimationFrame(() => { if (f.isConnected && document.activeElement === document.body) at.focus(); });
  return f;
}
function askFormNew(id, seq, qs) {
  const f = document.createElement('form'), n = ++askFormN; f.className = 'ask-form'; f.noValidate = true;
  const choice = (q, i, k, say) => `<label class="ask-o"><input type="${q.many ? 'checkbox' : 'radio'}" name="ask${n}-${i}" value="${esc(k)}" ${q.recommended.includes(k) ? 'checked' : ''}>
      <span${k ? ' class="no-i18n"' : ''}>${esc(say)}</span>${q.recommended.includes(k) ? `<em>${esc(t('recommended'))}</em>` : ''}</label>`;
  f.innerHTML = qs.map((q, i) => {
    const opts = Object.entries(q.options), yn = askYesNo(q), label = opts.length ? t('A detail? (optional)') : t('Your answer');
    return `<fieldset class="ask-q"><legend>${qs.length > 1 ? `<span class="ask-n no-i18n">${i + 1}/${qs.length}</span> ` : ''}<span class="no-i18n">${esc(q.ask)}</span></legend>
      ${askPoints(q.points)}
      ${q.many ? `<p class="muted small">${esc(t('Tick all that you want.'))}</p>` : ''}
      ${yn ? '<div class="ask-yn">' : ''}${opts.map(([k, v]) => choice(q, i, k, v)).join('')}${yn ? '</div>' : ''}${opts.length && !q.many && !yn ? choice(q, i, '', t('Something else')) : ''}
      ${q.shows?.length ? askShows(q.shows, `ask${n}-${i}`) : yn ? '' : askSay(label, opts.length ? 1 : 3)}</fieldset>`;
  }).join('') + `<div class="ask-foot"><p class="small muted" aria-live="polite"></p><button class="btn btn-primary" type="submit">${esc(t('Send my answers'))}</button></div>`;
  const sets = [...f.querySelectorAll('.ask-q')], note = f.querySelector('.ask-foot p'), send = f.querySelector('[type=submit]');
  const read = () => sets.map((s, i) => qs[i].shows?.length ? { marks: askMarks(s) } : { keys: [...s.querySelectorAll('input:checked')].map(x => x.value).filter(Boolean), text: s.querySelector('textarea')?.value.trim() || '' });
  const look = () => {
    const left = read().filter((a, i) => a.marks ? a.marks.some(askMarkLeft) : !a.keys.length && !a.text && !qs[i].many).length;
    note.textContent = left ? t(left === 1 ? 'One question still has no answer.' : '{n} questions still have no answer.', { n: left }) : '';
    send.disabled = left > 0;
  };
  f.querySelectorAll('.ask-mic').forEach(b => { b.onclick = () => toggleDictate(b.previousElementSibling, b); });
  sets.forEach((s, i) => {
    if (qs[i].shows?.length) { askShowsWire(s, qs[i].shows); return; }
    const ta = s.querySelector('textarea');
    s.addEventListener('change', e => { if (ta && e.target.type === 'radio' && !e.target.value && matchMedia('(pointer: fine)').matches) ta.focus(); });
  });
  f.addEventListener('input', look); f.addEventListener('change', look);
  f.addEventListener('focusin', e => { f.at = e.target; });
  f.addEventListener('focusout', () => setTimeout(() => { if (f.isConnected && !f.contains(document.activeElement) && document.activeElement !== document.body) f.at = null; }));
  f.onsubmit = async e => {
    e.preventDefault(); if (send.disabled) return;
    send.disabled = true; note.textContent = t('Sending…');
    try {
      const r = await post(`api/agents/s/${encodeURIComponent(id)}/form`, { seq, answers: read() });
      f.querySelectorAll('input,textarea,button').forEach(x => { x.disabled = true; }); f.classList.add('sent'); f.at = null;
      note.textContent = t('Your answers are sent.'); f.done?.(r);
    } catch (x) { note.textContent = x.message; send.disabled = false; }
  };
  look();
  return f;
}
