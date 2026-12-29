// 1.279.0: « Projects ». One conversation steers everything entrusted: where it all stands, a question answered there, a
// mission opened, read, corrected, stopped, filed; the table; the chat's thread and message box lent to the page and given
// back with the space one was in; what an agent wrote stays text; on a phone one screen at a time.
import { idle, track } from './flows.mjs';

const NOW = Math.floor(Date.now() / 1000);
const mission = x => ({ kind: 'job', state: 'work', word: 'En cours', queued: false, asks: '', project: '', space: 0, agent: 'Agent de recherche', started: NOW - 600, ended: 0, at: NOW - 60, steps: [], done: 0, of: 0, note: '',
  documents: [], cost: null, cap: 0, estimated: false, ask: null, session: null, open: '', link: '', can: { stop: false, correct: false, continue: false }, ...x });
const step = (name, state) => ({ name, state });

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const json = (body, status = 200) => ({ status, contentType: 'application/json', body: JSON.stringify(body) });
  const go = async h => { await p.evaluate(h => { location.hash = h; }, h); await idle(p); };
  const wait = f => p.waitForFunction(f, null, { timeout: 5000 });
  let list = [], fails = false; const sent = [], tidied = [];
  try {
    await p.route('**/api/projects', r => r.fulfill(fails ? json({ error: 'down' }, 500) : json({ missions: list, projects: [...new Set(list.map(m => m.project).filter(Boolean))], now: NOW })));
    await p.route('**/api/projects/tidy', r => {
      const { back, project = '' } = r.request().postDataJSON(); tidied.push(project); const ids = back || list.filter(m => ['done', 'stop'].includes(m.state) && !m.aside).map(m => m.id);
      list = list.map(m => ids.includes(m.id) ? { ...m, aside: !back } : m); return r.fulfill(json(back ? { say: 'Remis.' } : { say: `${ids.length} retirées.`, ids }));
    });
    await p.route('**/api/projects/missions/**', r => {
      const [, id, act] = new URL(r.request().url()).pathname.match(/missions\/([^/]+)(?:\/(\w+))?$/), m = list.find(x => x.id === decodeURIComponent(id));
      if (!m) return r.fulfill(json({ error: 'no such mission' }, 400));
      if (!act) return r.fulfill(json({ mission: { ...m, asked: 'Compare <b>them</b>', result: '**Fait.**', rights: [['Lire vos fichiers', 'Sans demander']], technical: [['Modèle', 'x']] } }));
      const { text } = r.request().postDataJSON(); sent.push([m.id, act, text]);
      const next = { read: { state: 'done', word: 'Terminé' }, stop: { state: 'stop', word: 'Arrêté', can: {} }, answer: { state: 'work', word: 'En cours' }, project: { project: text }, aside: { aside: true }, back: { aside: false }, correct: { state: 'done', word: 'Terminé' } }[act];
      list = list.map(x => x.id === m.id ? { ...x, ...next, at: x.at + 1 } : x);
      return r.fulfill(json({ say: 'Reçu.', id: m.id }));
    });
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    const sp = await p.evaluate(async () => { const s = (await post('api/spaces', { name: 'P1279' })).space; await loadSpaces(); await switchSpace(s.id); return s; });
    const home = await p.evaluate(() => [...document.querySelector('#view-chat').children].map(x => x.id || x.className).join());
    check('projects: the space of the page is in no list of spaces', await p.evaluate(() => state.projects?.kind === 'projects' && !state.spaces.some(s => s.id === state.projects.id)));

    await p.fill('#input', 'a draft of mine');
    await p.click('.rail .nav a[data-view=projects]'); await p.waitForSelector('#pj-brief h3'); await idle(p);
    const empty = await p.evaluate(() => ({ h: document.querySelector('#pj-brief h3').textContent, box: document.querySelector('#view-projects #input')?.placeholder, val: document.querySelector('#input').value, saved: localStorage.getItem(LSK + 'talixio.space'), space: state.space }));
    check('projects: nothing entrusted yet, the page says how to begin', /confier/i.test(empty.h) && /Confier, demander/.test(empty.box), JSON.stringify(empty));
    check('projects: its conversation is its own, the space one comes from is not forgotten', empty.val === '' && empty.saved === String(sp.id) && empty.space !== sp.id, JSON.stringify(empty));

    list = [
      mission({ id: 'goal-1', kind: 'goal', state: 'wait', word: 'Question', asks: 'answer', project: 'site', title: 'Refaire l’import', note: 'Deux formats ?', ask: { why: 'Deux formats ?', text: 'Garder les deux' }, can: { stop: true } }),
      mission({ id: 'job-1', state: 'read', word: 'À lire', project: 'Téléphonie', title: 'Comparer <img src=x onerror=alert(1)>', note: 'La deuxième', ended: NOW - 60, cost: 0.4, cap: 2, documents: [{ id: 999999, name: 'Offres.md', folder: '/Reports' }], can: { correct: true } }),
      mission({ id: 'job-2', state: 'bad', word: 'Bloqué', title: 'Contrat de 2019', note: 'Plafond atteint', ended: NOW - 60, cost: 1.2, cap: 2, can: { continue: true, correct: true } }),
      mission({ id: 'roles-1', kind: 'roles', project: 'Conférence', title: 'Préparer la conférence', steps: [step('Plan', 'done'), step('Texte', 'now'), step('Images', 'todo')], done: 1, of: 3, can: { stop: true } }),
      mission({ id: 'job-3', state: 'done', word: 'Terminé', title: 'Bail', ended: NOW - 900 })];
    await p.evaluate(() => pjLoad()); await idle(p);
    const said = await p.evaluate(() => ({ sum: document.querySelector('#pj-sum').textContent, groups: [...document.querySelectorAll('#pj-groups h3')].map(x => x.textContent), asks: document.querySelectorAll('#pj-brief .pj-ask').length, lines: document.querySelectorAll('#pj-brief .pj-lines li').length, img: document.querySelectorAll('#view-projects .pj-groups img, #pj-brief img').length }));
    check('projects: where everything stands, what waits first', said.sum === '1 attend votre réponse' && /^Attendent votre réponse/.test(said.groups[0]) && said.groups.length === 5 && said.asks === 1 && said.lines === 4, JSON.stringify(said));
    check('projects: what an agent wrote is text, never a tag', said.img === 0);

    // 1.290.0: what a session made: a capture seen in small, a page, and the project's folder
    list.push(mission({ id: 'session-fleet:a', kind: 'session', project: 'site', title: 'La page', documents: [{ id: 999991, name: 'accueil.png', folder: '/Agents/mon site/Captures', kind: 'image' }, { id: 999992, name: 'maquette.html', folder: '/Agents/mon site/Pages', kind: 'text' }] }));
    await p.route('**/api/files/999991/thumb', r => r.fulfill({ status: 200, contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="60"/>' }));
    await p.evaluate(() => pjLoad()); await go('#projects/m/session-fleet%3Aa'); await p.waitForSelector('#pj-pane .pj-doc img');
    const made = await p.evaluate(() => ({ imgs: document.querySelectorAll('#pj-pane .pj-doc img').length, docs: document.querySelectorAll('#pj-pane .pj-doc').length, all: [...document.querySelectorAll('#pj-pane .pj-rules')].map(a => a.getAttribute('href')) }));
    check('projects: what a session made is seen, with everything of the project', made.imgs === 1 && made.docs === 2 && made.all.includes('#library/Agents/mon%20site'), JSON.stringify(made));
    if (process.env.SHOT) await p.screenshot({ path: process.env.SHOT });
    list.pop(); await go('#projects'); await p.evaluate(() => pjLoad()); await idle(p);

    check('projects: a question comes with the answer it suggests', await p.inputValue('#pj-brief textarea') === 'Garder les deux');
    await p.fill('#pj-brief textarea', 'Le nouveau seulement'); await p.evaluate(() => { document.querySelector('#pj-brief textarea').dataset.same = '1'; return pjLoad(); });
    check('projects: a refresh leaves the answer being written alone', await p.evaluate(() => document.querySelector('#pj-brief textarea').dataset.same === '1' && document.querySelector('#pj-brief textarea').value === 'Le nouveau seulement'));
    await p.click('#pj-brief .pj-ask button[type=submit]'); await wait(() => !document.querySelector('#pj-brief .pj-ask'));
    check('projects: answered there, it leaves what waits', JSON.stringify(sent.at(-1)) === '["goal-1","answer","Le nouveau seulement"]', JSON.stringify(sent));

    await p.click('.pj-row[href*="job-1"]'); await p.waitForSelector('#pj-pane h3');
    const one = await p.evaluate(() => ({ h: document.querySelector('#pj-pane h3').textContent, t: document.querySelector('#pj-pane').textContent, img: document.querySelectorAll('#pj-pane img').length, b: document.querySelectorAll('#pj-pane .pj-asked b').length, hash: location.hash }));
    check('projects: a mission opens beside the conversation, with its cost, its document, what its agent may do', one.hash === '#projects/m/job-1' && /0,40/.test(one.t) && /Offres/.test(one.t) && /Sans demander/.test(one.t) && one.img === 0 && one.b === 0, JSON.stringify(one));
    await p.click('[data-pa=correct]'); await p.click('#pj-pane .pj-form [type=submit]');
    check('projects: an empty correction is not sent', sent.length === 1 && await p.isVisible('#pj-pane .pj-form textarea'));
    await p.keyboard.press('Escape');
    check('projects: Escape puts the buttons back, the mission stays open', await p.isVisible('[data-pa=correct]') && await p.evaluate(() => location.hash === '#projects/m/job-1'));
    await p.click('[data-pa=project]'); await p.fill('#pj-pane .pj-form input', 'Contrats'); await p.keyboard.press('Enter'); await wait(() => /Contrats/.test(document.querySelector('#pj-pane .pj-project')?.textContent));
    check('projects: filed in another project', JSON.stringify(sent.at(-1)) === '["job-1","project","Contrats"]');
    await p.click('[data-pa=read]'); await wait(() => !document.querySelector('[data-pa=read]'));
    check('projects: « It is good » and it is finished', sent.at(-1)[1] === 'read' && /0? ?Terminé/.test(await p.textContent('#pj-pane .pj-state')));

    await p.click('.pj-row[href*="roles-1"]'); await p.waitForSelector('#pj-pane .pj-steplist'); const n = sent.length;
    await p.click('[data-pa=stop]');
    check('projects: a stop asks once more before it goes', sent.length === n && /pour de bon/.test(await p.textContent('[data-pa=stop]')));
    await p.click('[data-pa=stop]'); await wait(() => !document.querySelector('[data-pa=stop]'));
    check('projects: then the mission stops', sent.at(-1)[1] === 'stop');

    await p.click('[data-pa=talk]'); await p.fill('#input', 'ajoute un plan'); await p.click('#send'); await p.waitForSelector('#thread .msg.assistant:not(.typing)'); await idle(p);
    const mine = await p.evaluate(async () => ({ t: document.querySelector('#thread .msg.user').textContent, after: PJ.view === 'talk' && document.querySelector('#pj-point').hidden, chip: document.querySelector('#pj-about').hidden, there: (await api('api/messages?space=' + state.projects.id)).messages.length }));
    check('projects: a message about a mission carries its name, and goes to this conversation, which comes to the front', /« Préparer la conférence » : ajoute un plan/.test(mine.t) && mine.after && mine.chip && mine.there >= 2, JSON.stringify(mine));

    await p.click('[data-pj=table]'); await p.click('#pj-table [data-only=""]'); await p.waitForSelector('#pj-table tbody tr');
    const rows = () => p.evaluate(() => [...document.querySelectorAll('#pj-table tbody tr')].map(r => r.dataset.id).join());
    const all = await rows(); await p.click('#pj-table [data-sort=cost]'); const cost = await rows(); await p.click('#pj-table [data-only=ended]'); const ended = await rows();
    check('projects: the table, sorted by cost, then the ended ones only', all.split(',').length === 5 && cost.startsWith('job-2,job-1') && ended === 'job-1,roles-1,job-3', [all, cost, ended].join(' | '));
    // 1.282.0: clean up, undo, one by one
    await p.click('#pj-table [data-only=""]'); await p.click('#pj-table .pj-history button'); await wait(() => !document.querySelector('section section .pj-row[href*="job-3"]'));
    check('projects: cleaned up, the finished missions leave the list, the others stay', !(await rows()).includes('job-3') && (await rows()).includes('goal-1') === all.includes('goal-1') && (await rows()).includes('job-2'), await rows());
    await p.click('#pj-table [data-only=aside]'); check('projects: they are found again under « Off the list »', (await rows()).includes('job-3') && await p.locator('.pj-off .pj-row[href*="job-3"]').count() === 1);
    await p.click('#toast .toast-act'); await wait(() => document.querySelector('section section .pj-row[href*="job-3"]')); check('projects: undone, they are back', true);
    await go('#projects/m/job-3'); await p.click('[data-pa=aside]'); await wait(() => !location.hash.includes('job-3') && !document.querySelector('section section .pj-row[href*="job-3"]'));
    await go('#projects/m/job-3'); await p.click('[data-pa=back]'); await wait(() => document.querySelector('section section .pj-row[href*="job-3"]'));
    check('projects: one alone leaves the list and is put back from its page', sent.slice(-2).map(x => x[1]).join() === 'aside,back', JSON.stringify(sent.slice(-2)));
    // back to the list and a mission opened at once: the list, answered last, does not close it
    const raced = await p.evaluate(async () => {
      const real = window.fetch, pause = ms => new Promise(r => setTimeout(r, ms)); let n = 0;
      window.fetch = async (...a) => { const late = /api\/projects$/.test(String(a[0])) && n++ === 0; const r = await real(...a); if (late) await pause(600); return r; };
      location.hash = '#projects'; await pause(50); location.hash = '#projects/m/job-3'; await pause(1200); window.fetch = real;
      return { n, sel: PJ.sel, shown: !document.querySelector('#pj-pane').hidden };
    });
    check('projects: a mission opened while the list is still loading stays open', raced.n >= 2 && raced.sel === 'job-3' && raced.shown, JSON.stringify(raced));
    // 1.285.0: the conversation speaks first. What moved comes as a message, with a link that opens the mission
    await go('#projects'); const newsTop = await p.evaluate(async () => {
      const th = document.querySelector('#thread'); for (let i = 0; i < 30; i++) th.insertAdjacentHTML('beforeend', '<p class="filler">x</p>');
      th.style.scrollBehavior = 'auto'; th.scrollTop = 40; await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))); const top = th.scrollTop;
      const say = (id, content, meta) => appendMessages([{ id: state.lastId + id, role: 'assistant', channel: 'mission', ts: Date.now() / 1000, content, meta, files: [] }], true);
      say(1, '[Une étude](#projects/m/job-1) est bloquée.', { missions: ['job-1'] }); const old = state.lastId;
      say(1, 'Des nouvelles de vos missions :\n\n- [La <b>veille</b>](#projects/m/job-3) est terminée, à lire.\n- [Une étude](#projects/m/job-1) est bloquée.', { missions: ['job-3', 'job-1'], replaces: [old] });
      const kept = th.scrollTop === top; th.querySelectorAll('.filler').forEach(x => x.remove()); return kept;
    });
    const told = await p.evaluate(() => { const m = [...document.querySelectorAll('#thread .msg[data-channel=mission]')]; return { n: m.length, links: m[0].querySelectorAll('.bubble li a[href^="#projects/m/"]').length, b: !!m[0].querySelector('.bubble b'), chip: m[0].querySelector('.chip').textContent, retry: !!m[0].querySelector('[data-act=retry]') }; });
    check('projects: news comes in the conversation, one message at a time, without pulling away from what is read', newsTop && told.n === 1 && told.links === 2 && !told.b && !told.retry && told.chip === 'Nouvelles', JSON.stringify({ newsTop, ...told }));
    await p.click('#pj-switch [data-pj=talk]'); await p.click('#thread .msg-news summary'); await p.click('#thread .msg[data-channel=mission] a[href$="job-3"]'); await p.waitForSelector('#pj-pane [data-pa=aside]');
    check('projects: its link opens the mission', await p.evaluate(() => location.hash === '#projects/m/job-3'));
    const under = await p.evaluate(() => { pjRender(); return [document.querySelector('#thread .msg[data-channel=mission] details').tagName, !!document.querySelector('#thread #pj-brief')]; });
    check('projects: where everything stands never comes into the conversation', under[0] === 'DETAILS' && !under[1], JSON.stringify(under));
    // 1.285.0: each project has its own conversation, and shows its own missions
    const own = await p.evaluate(async () => { const s = (await post('api/spaces', { name: 'Contrats' })).space; return { ...s, kind: 'projects' }; }), asked = [];
    await p.route('**/api/projects/room', r => { const { project } = r.request().postDataJSON(); asked.push(project); return r.fulfill(project === 'Contrats' ? json({ space: own }) : json({ error: 'no such project' }, 400)); });
    await go('#projects'); await p.click('.pj-rooms summary'); await p.click('.pj-room[href$="' + encodeURIComponent('Contrats') + '"]'); await wait(() => state.space !== state.projects.id && document.querySelector('#pj-brief .pj-lines')); await idle(p);
    const room = await p.evaluate(() => ({ name: document.querySelector('#pj-name').textContent, space: state.space, rows: [...document.querySelectorAll('#pj-groups section:not(.pj-rooms) .pj-row')].map(r => decodeURIComponent(r.hash).split('/').pop()).join(), brief: document.querySelectorAll('#pj-brief .pj-lines li').length, asks: document.querySelectorAll('#pj-brief .pj-ask').length, on: document.querySelector('.pj-room.on').textContent, all: document.querySelector('#pj-all').classList.contains('on'), news: document.querySelectorAll('#thread .msg[data-channel=mission]').length, saved: localStorage.getItem(LSK + 'talixio.space') }));
    check('projects: a project opens its own conversation, with its missions only', room.name === 'Contrats' && room.space === own.id && room.rows === 'job-1' && room.asks === 0 && room.brief === 1 && /Contrats/.test(room.on) && !room.all && room.news === 0 && room.saved === String(sp.id), JSON.stringify(room));
    await p.fill('#input', 'pour ce projet'); await p.click('#send'); await p.waitForSelector('#thread .msg.assistant:not(.typing)'); await idle(p);
    check('projects: what is said there stays there', await p.evaluate(async id => (await api('api/messages?space=' + id)).messages.some(m => /pour ce projet/.test(m.content)) && !(await api('api/messages?space=' + state.projects.id)).messages.some(m => /pour ce projet/.test(m.content)), own.id));
    await p.click('#pj-groups section:not(.pj-rooms) .pj-row'); await p.waitForSelector('#pj-pane .pj-x'); const inside = await p.evaluate(() => [state.space, PJ.room].join()); await p.click('#pj-pane .pj-x'); await idle(p);
    check('projects: a mission opened and closed there comes back to its project', inside === own.id + ',Contrats' && await p.evaluate(() => location.hash === '#projects/p/' + encodeURIComponent('Contrats') + '/talk' && state.space !== state.projects.id));
    await p.click('[data-pj=table]'); await p.click('#pj-table [data-only=""]'); await p.waitForSelector('#pj-table tbody tr');
    check('projects: its table shows its missions only', await rows() === 'job-1' && await p.evaluate(() => location.hash.endsWith('/table')), await rows());
    if (await p.isVisible('#pj-table .pj-history button')) { await p.click('#pj-table .pj-history button'); await idle(p); check('projects: cleaned up from there, only its missions leave', tidied.at(-1) === 'Contrats', tidied.join()); await p.click('#toast .toast-act'); await idle(p); }
    else check('projects: cleaned up from there, only its missions leave', false, 'no button');
    await p.click('[data-pj=talk]'); await p.click('#pj-all'); await wait(() => state.space === state.projects.id); await idle(p);
    check('projects: back to all the missions and the page\'s own conversation', await p.evaluate(() => PJ.room === '' && document.querySelectorAll('#pj-groups section:not(.pj-rooms) .pj-row').length > 1 && PJ.view === 'talk' && !document.querySelector('.pj-room.on')) && asked.join() === 'Contrats');
    await go('#projects/p/Rien'); await wait(() => location.hash === '#projects' && state.space === state.projects.id);
    check('projects: a project that does not exist leads back to the page', /existe pas/.test(await p.textContent('#toast')));
    await go('#projects/table'); if (await p.locator('#pj-table').isHidden()) await p.click('[data-pj=table]');
    await p.click('#pj-table [data-only=""]'); await p.fill('#pj-table input[type=search]', 'zzz');
    check('projects: a search that finds nothing says so', await p.isVisible('#pj-table .pj-none'));
    await p.fill('#pj-table input[type=search]', '');

    await go('#chat');
    const back = await p.evaluate(() => ({ nodes: [...document.querySelector('#view-chat').children].map(x => x.id || x.className).join(), space: state.space, val: document.querySelector('#input').value, brief: !!document.querySelector('#view-chat #pj-brief') }));
    check('projects: the chat finds its thread, its message box, its space and its draft again', back.nodes === home && back.space === sp.id && back.val === 'a draft of mine' && !back.brief, JSON.stringify(back));
    // 1.280.0: a draft is only ever erased by its own message. The space opened is slow to answer; what was typed just before the
    // switch is saved 400 ms later, and the answer to a message sent from another space comes back while this one is open
    const slow = await p.evaluate(async id => {
      const box = document.querySelector('#input'), wait = ms => new Promise(r => setTimeout(r, ms)), real = window.fetch;
      const key = draftKey(), kept = () => JSON.parse(localStorage.getItem(key) || 'null')?.text;
      window.fetch = async (...a) => { if (String(a[0]).includes('api/messages?space=' + id)) await wait(700); return real(...a); };
      await switchSpace(0); box.value = 'x'; box.dispatchEvent(new Event('input')); box.value = '';
      await switchSpace(id); const typed = kept();
      await switchSpace(0); box.value = 'said in General';
      window.fetch = async (...a) => { const r = await real(...a); if (String(a[0]).includes('api/chat')) await wait(500); return r; };
      const sent = send(); await wait(50); await switchSpace(id); await sent; window.fetch = real;
      return { typed, answered: kept(), box: box.value };
    }, sp.id);
    check('projects: a draft survives what is typed or answered in another space', slow.typed === 'a draft of mine' && slow.answered === 'a draft of mine' && slow.box === 'a draft of mine', JSON.stringify(slow));
    await idle(p);
    await go('#chat/_projects');
    check('projects: a notice of this conversation opens the page', await p.evaluate(() => location.hash === '#projects/talk' && !document.querySelector('#view-projects').hidden));
    // 1.288.0: an open session of the agent team is given an objective; a refusal is said and keeps what was written
    const given = []; let refuse = true;
    await p.route('**/api/agents/goals', r => {
      given.push(r.request().postDataJSON()); if (refuse) return r.fulfill(json({ error: 'Déjà un objectif.' }, 400));
      list.push(mission({ id: 'goal-77', kind: 'goal', title: 'L’import marche', can: { stop: true } })); return r.fulfill(json({ goal: { id: 77 } }));
    });
    const before = list; list = [...list, mission({ id: 'session-fleet:cs-1', kind: 'session', title: 'Boutique', open: 'fleet:cs-1', can: { objective: true, stop: true } })];
    await p.evaluate(() => pjLoad()); await go('#projects/m/' + encodeURIComponent('session-fleet:cs-1') + '/details'); await p.click('[data-pa=objective]');
    await p.fill('#pj-pane .pj-form textarea', 'L’import marche\n10 000 lignes en test'); await p.click('#pj-pane .pj-form [type=submit]'); await wait(() => /Déjà un objectif/.test(document.querySelector('#toast').textContent));
    check('projects: an objective refused is said, and what was written stays', /10 000/.test(await p.inputValue('#pj-pane .pj-form textarea')));
    list = list.map(m => m.open === 'fleet:cs-1' ? { ...m, at: m.at + 9, note: 'Encore un pas' } : m); await p.evaluate(() => pjLoad()); await idle(p);
    check('projects: the session moves on while one writes: the words stay', /10 000/.test(await p.inputValue('#pj-pane .pj-form textarea')));
    refuse = false; await p.evaluate(() => { document.querySelector('#toast').hidden = true; }); await p.click('#pj-pane .pj-form [type=submit]'); await wait(() => location.hash === '#projects/m/goal-77' && document.querySelector('#pj-pane h3')?.textContent.includes('L’import marche')); // the pane of the session stays until the mission's is read
    check('projects: a session is given an objective, named by its first line, and its mission opens', given[1].session === 'fleet:cs-1' && given[1].title === 'L’import marche' && /10 000/.test(given[1].done));
    check('projects: only an open session of the team offers it', await p.locator('[data-pa=objective]').count() === 0);
    // 1.292.0: once merged and installed, its session looks at what is installed
    let looked; await p.route('**/api/agents/goals/77/check', r => { looked = JSON.parse(r.request().postData()); return r.fulfill(json({ goal: { id: 78 } })); });
    list = [...before, mission({ id: 'goal-77', kind: 'goal', key: '77', state: 'read', word: 'To read', title: 'L’import marche', steps: [{ name: 'Écrit', state: 'done' }, { name: 'Relu par une autre session', state: 'done' }, { name: 'Fusionné dans le projet', state: 'done' }], can: { installed: true } }),
      mission({ id: 'goal-78', kind: 'goal', title: 'Vérifier ce qui est installé' })];
    await go('#projects'); await p.evaluate(() => pjLoad()); await go('#projects/m/goal-77'); await p.click('[data-pa=installed]');
    await p.fill('#pj-pane .pj-form input', 'https://boutique.example/'); await p.click('#pj-pane .pj-form [type=submit]'); await wait(() => location.hash === '#projects/m/goal-78');
    check('projects: what is installed is checked at the address given', looked.at === 'https://boutique.example/');
    list = before; await p.unroute('**/api/agents/goals'); await go('#projects'); await p.evaluate(() => pjLoad());
    await go('#projects/m/job-404'); await wait(() => location.hash === '#projects');
    check('projects: a mission that is gone leads back to the list', await p.isHidden('#pj-pane'));
    fails = true; await p.evaluate(() => pjLoad());
    check('projects: the server does not answer: said, and what was shown stays', await p.isVisible('#pj-error') && await p.locator('.pj-row').count() > 0);
    fails = false; await p.evaluate(() => pjLoad());
    await go('#jobs');
    check('projects: the history of the work keeps its page, with the way back', await p.isVisible('#view-jobs .au-back') && await p.evaluate(() => document.querySelector('.rail .nav a[data-view=projects]').classList.contains('active')));

    for (const [w, h] of [[1024, 768], [412, 891]]) {
      await p.setViewportSize({ width: w, height: h }); await go('#projects/m/job-2'); await p.waitForSelector('#pj-pane h3');
      const fit = await p.evaluate(() => { const v = document.querySelector('#view-projects'); return { over: v.scrollWidth - v.clientWidth, small: [...v.querySelectorAll('button, a.btn')].filter(b => b.getClientRects().length && getComputedStyle(b).visibility !== 'hidden' && b.getBoundingClientRect().height < (innerWidth < 761 ? 43.5 : 23.5)).map(b => b.className + b.textContent.trim()) }; });
      check(`projects: ${w} px: nothing wider than the page, every target its size`, fit.over <= 1 && fit.small.length === 0, JSON.stringify(fit));
    }
    await p.click('.pj-back'); await wait(() => document.querySelector('#pj-pane').hidden);
    check('projects: on a phone the page opens on the list', await p.isVisible('#pj-side') && await p.isHidden('#pj-mid'));
    await p.click('#pj-all'); await p.waitForSelector('#input', { state: 'visible' }); check('projects: the assistant takes the page, and its arrow leads back to the list', await p.isHidden('#pj-side') && await p.isVisible('#input')); await p.click('#pj-mid .pj-to-list'); await wait(() => document.querySelector('#pj-side').getClientRects().length > 0);
    await p.click('#more-btn'); check('projects: on a phone, Projects is in More, Tasks in the bar', await p.isVisible('#more-sheet a[data-view=projects]') && await p.isVisible('.rail .nav a[data-view=board]') && await p.locator('#more-btn.active').count() === 1); await p.keyboard.press('Escape');
    await p.evaluate(async ids => { for (const id of ids) await post(`api/spaces/${id}/delete`); }, [sp.id, own.id]); // the suites that follow count the spaces
    check('projects: no error in the page', errors.length === 0, errors.join(' | '));
  } finally { await ctx.close(); }
};
