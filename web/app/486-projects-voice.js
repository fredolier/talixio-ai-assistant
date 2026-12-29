// Projects: speaking to all the agents from their conversation (Talia's ears and voice, without leaving the page).

// ---- Speaking in Projects (1.301.0, docs/design/projects.md) ----
// The button beside the title is Talia's light with a name: one touch, a sentence, the answer read aloud, and both are in the
// conversation. She listens again by herself when a question was read. The strip under the bar says what she is doing.
const PJ_TALK = { veille: 'Speak', ecoute: 'I have finished', pense: 'Stop', parle: 'Stop', attend: 'Speak', erreur: 'Speak' };
function pjVoiceSetup() {
  $('#pj-switch').insertAdjacentHTML('beforebegin', `<button type="button" id="pj-talk" class="btn" aria-pressed="false">${icon('audio-lines')}<span></span></button>`);
  $('.pj-bar').insertAdjacentHTML('afterend', '<div id="pj-hear" class="pj-hear" hidden><span role="status"></span></div>');
  $('#pj-talk').onclick = () => { PJ.talking = true; taliaToggle().catch(e => taliaSet('erreur', e.message)); };
  pjVoice('veille');
}
/** Talia's state, shown here when the page is the one she is spoken to from (taliaSet calls it). */
function pjVoice(state, text = '') {
  const b = $('#pj-talk'); if (!b) return;
  if (PJ.on && state === 'veille') PJ.talking = false;
  const on = PJ.on && !!PJ.talking;
  if (on && state === 'ecoute') pjTalkView(); // what is said goes there
  b.dataset.state = on ? state : 'veille'; b.setAttribute('aria-pressed', String(on && state === 'ecoute'));
  b.querySelector('span').textContent = t(PJ_TALK[on ? state : 'veille']);
  const say = $('#pj-hear'); say.hidden = !on; say.dataset.state = state;
  say.querySelector('[role=status]').textContent = on ? text : '';
  if (on && ['parle', 'attend'].includes(state)) poll().catch(() => {}); // the sentence and its answer are in the conversation
}
/** Her microphone opens (or closes, null): the bars that move with the voice, in the strip. */
function pjEar(stream) { PJ.meter?.(); PJ.meter = stream && PJ.on && PJ.talking ? voiceMeter($('#pj-hear'), stream) : null; }
/** Leaving the page: she stops listening and speaking, since her next words would go to another conversation. */
function pjVoiceEnd() { if (PJ.talking) { taliaHalt(); PJ.talking = false; pjVoice('veille'); } }
