// Redesign D4 (docs/design/redesign/tech-components.md §4.3, ux-architecture.md §3.4): the ⌘K command palette and the
// « + New » button. At 1440 and 390 px: ⌘K / Ctrl+K and the search trigger open
// the palette (a full-screen sheet on a phone), typing filters, the arrows move the active option, Enter goes to the view,
// Escape closes it and gives the focus back; it is a combobox driving a listbox. The New menu opens inside the window and
// each of its actions opens the existing form or view, the same actions the palette lists. Nothing is loaded from outside
// the server.
// 1.88.0 (D15b): the check that the old interface had none of it went with Classic.
// Runs after the flows: its « New note » adds a note to the library, which the flows must not see.
import { idle } from './flows.mjs';


export default async ({ page, base, check }) => {
  for (const w of [1440, 390]) {
    const phone = w === 390;
    await page.setViewportSize({ width: w, height: phone ? 844 : 900 });
    const reqs = [], onReq = r => reqs.push(r.url());
    page.on('request', onReq);
    await page.goto(`${base}/?w=${w}#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
    await page.waitForFunction(() => document.getElementById('i-inbox') && window.TalixioUI, null, { timeout: 10000 }); await idle(page);

    // the two triggers: in the sidebar on a screen, in More on a phone
    const trig = await page.evaluate(() => {
      const vis = s => { const e = document.querySelector(s); return !!e && e.getClientRects().length > 0; };
      const r = s => { const e = document.querySelector(s); if (!e || !e.getClientRects().length) return null; const b = e.getBoundingClientRect(); return { l: Math.round(b.left), r: Math.round(b.right), h: Math.round(b.height) }; };
      return { search: vis('#search-trigger'), newBtn: vis('#new-btn'), sr: r('#search-trigger'), nr: r('#new-btn'), rail: Math.round(document.querySelector('.rail').getBoundingClientRect().right),
        searchName: document.querySelector('#search-trigger')?.getAttribute('aria-label') || '', keys: document.querySelector('#search-trigger')?.getAttribute('aria-keyshortcuts') || '',
        newPopup: document.querySelector('#new-btn')?.getAttribute('aria-haspopup'), sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth };
    });
    if (!phone) check('palette 1440: « + New » and the search trigger sit in the sidebar, named, with the shortcut announced',
      trig.search && trig.newBtn && trig.sr.r <= trig.rail && trig.nr.r <= trig.rail && trig.nr.h === 36 && trig.searchName && /Control\+K/.test(trig.keys) && trig.newPopup === 'menu', JSON.stringify(trig));
    else check('palette 390: the sidebar buttons are folded away with the sidebar, nothing overflows', !trig.search && !trig.newBtn && trig.sw <= trig.cw, JSON.stringify(trig));

    // ---- ⌘K from the page, roles, focus ----
    const opener = phone ? '#more-btn' : '#search-trigger'; // focus goes back there (visible in every view)
    await page.focus(opener);
    await page.keyboard.press(phone ? 'Control+k' : 'Meta+k');
    await page.waitForSelector('#palette[open]', { timeout: 4000 }).catch(() => {});
    const a = await page.evaluate(() => {
      const d = document.querySelector('#palette'), inp = d?.querySelector('input'), lb = inp && document.getElementById(inp.getAttribute('aria-controls') || '');
      const act = inp && document.getElementById(inp.getAttribute('aria-activedescendant') || ''), r = d?.getBoundingClientRect();
      return { open: !!d?.open, modal: !!d?.matches(':modal'), focus: document.activeElement === inp, role: inp?.getAttribute('role'), expanded: inp?.getAttribute('aria-expanded'),
        auto: inp?.getAttribute('aria-autocomplete'), name: (d?.getAttribute('aria-label') || '') + (inp?.getAttribute('aria-label') || ''), listbox: lb?.getAttribute('role'),
        options: lb ? lb.querySelectorAll('[role=option]').length : 0, groups: lb ? [...lb.querySelectorAll('[role=group]')].filter(g => g.getAttribute('aria-labelledby') && document.getElementById(g.getAttribute('aria-labelledby'))).length : 0,
        active: act?.getAttribute('role') === 'option' && act.getAttribute('aria-selected') === 'true', selected: lb ? lb.querySelectorAll('[aria-selected=true]').length : 0,
        rect: r ? [r.left, r.top, r.width, r.height].map(Math.round) : null, w: innerWidth, h: innerHeight,
        create: lb ? [...lb.querySelectorAll('[role=option][data-id^="new:"]')].map(o => o.dataset.id) : [],
        views: lb ? [...lb.querySelectorAll('[role=option][data-id^="go:"]')].map(o => o.dataset.id.slice(3)) : [],
        spaces: lb ? lb.querySelectorAll('[role=option][data-id^="space:"]').length : 0, settings: lb ? lb.querySelectorAll('[role=option][data-id^="settings:"]').length : 0 };
    });
    check(`palette ${w}: ${phone ? 'Ctrl+K' : '⌘K'} opens it as a modal dialog, the focus in its field`, a.open && a.modal && a.focus, JSON.stringify(a));
    check(`palette ${w}: a named combobox (aria-expanded, aria-autocomplete=list) driving a listbox of options in labelled groups, one active`,
      a.role === 'combobox' && a.expanded === 'true' && a.auto === 'list' && a.name && a.listbox === 'listbox' && a.options > 15 && a.groups >= 3 && a.active && a.selected === 1, JSON.stringify(a));
    const views = ['chat', 'notifications', 'board', 'library', 'people', 'mail', 'tasks', 'pilotage', 'apps', 'memory', 'privacy', 'activity', 'settings'];
    check(`palette ${w}: it lists every view, the create actions, the spaces' conversations and settings pages`,
      views.every(v => a.views.includes(v)) && a.create.length >= 5 && a.spaces >= 1 && a.settings >= 3, JSON.stringify({ views: a.views, create: a.create, spaces: a.spaces, settings: a.settings }));
    if (phone) check('palette 390: a full-screen sheet', a.rect && a.rect[0] === 0 && a.rect[1] === 0 && a.rect[2] === a.w && a.rect[3] === a.h, JSON.stringify(a.rect));
    else check('palette 1440: a centred panel in the upper part of the window', a.rect && Math.abs(a.rect[0] + a.rect[2] / 2 - a.w / 2) <= 1 && a.rect[1] > 0 && a.rect[1] < a.h / 3 && a.rect[2] >= 480 && a.rect[2] <= 720, JSON.stringify(a.rect));

    // ---- typing filters (accents and case ignored, in either language) ----
    await page.keyboard.type('PILÒT');
    const f = await page.evaluate(() => {
      const lb = document.querySelector('#palette [role=listbox]');
      const shown = [...lb.querySelectorAll('[role=option]')].filter(o => o.getClientRects().length);
      const act = document.getElementById(document.querySelector('#palette input').getAttribute('aria-activedescendant') || '');
      return { n: shown.length, ids: shown.map(o => o.dataset.id), texts: shown.map(o => o.textContent.trim()), active: act?.dataset.id || null, activeShown: !!act?.getClientRects().length,
        groups: [...lb.querySelectorAll('[role=group]')].filter(g => g.getClientRects().length).length };
    });
    check(`palette ${w}: typing filters the options, case and accents ignored (« PILÒT » leaves Pilotage first, active)`, f.n >= 1 && f.n < 5 && f.ids[0] === 'go:pilotage' && f.active === 'go:pilotage' && f.activeShown && f.groups >= 1, JSON.stringify(f));
    await page.fill('#palette input', '');
    const shown = await page.evaluate(() => t('Settings')); // the label in the page's language
    await page.keyboard.type(shown.slice(0, 6));
    const fr = await page.evaluate(() => [...document.querySelectorAll('#palette [role=option]')].filter(o => o.getClientRects().length).map(o => o.dataset.id));
    await page.fill('#palette input', '');
    await page.keyboard.type('settings');
    const en = await page.evaluate(() => [...document.querySelectorAll('#palette [role=option]')].filter(o => o.getClientRects().length).map(o => o.dataset.id));
    check(`palette ${w}: the start of the shown label and the English word « settings » both find Settings`, fr.includes('go:settings') && en.includes('go:settings'), JSON.stringify({ fr, en }));
    await page.fill('#palette input', '');
    await page.keyboard.type('zzqxw');
    const none = await page.evaluate(() => ({ n: [...document.querySelectorAll('#palette [role=option]')].filter(o => o.getClientRects().length).length,
      empty: [...document.querySelectorAll('#palette [role=status]')].map(e => e.textContent.trim()).join(''), ad: document.querySelector('#palette input').getAttribute('aria-activedescendant') }));
    check(`palette ${w}: no match: no option, the empty state said (role=status), no active option`, none.n === 0 && none.empty.length > 0 && !none.ad, JSON.stringify(none));

    // ---- arrows and Enter ----
    await page.fill('#palette input', '');
    await page.keyboard.type('a'); // many matches
    const at = () => page.evaluate(() => document.querySelector('#palette input').getAttribute('aria-activedescendant'));
    const order = await page.evaluate(() => [...document.querySelectorAll('#palette [role=option]')].filter(o => o.getClientRects().length).map(o => o.id));
    const a0 = await at(); await page.keyboard.press('ArrowDown'); const a1 = await at(); await page.keyboard.press('ArrowDown'); const a2 = await at();
    await page.keyboard.press('ArrowUp'); const a3 = await at(); await page.keyboard.press('ArrowUp'); await page.keyboard.press('ArrowUp'); const wrap = await at();
    const stillFocused = await page.evaluate(() => document.activeElement === document.querySelector('#palette input'));
    check(`palette ${w}: Down and Up move the active option, wrapping, the focus staying in the field`,
      order.length > 3 && a0 === order[0] && a1 === order[1] && a2 === order[2] && a3 === order[1] && wrap === order[order.length - 1] && stillFocused, JSON.stringify({ order: order.slice(0, 4), a0, a1, a2, a3, wrap, stillFocused }));
    await page.fill('#palette input', '');
    await page.keyboard.type('pilot');
    await page.keyboard.press('ArrowDown'); await page.keyboard.press('ArrowUp'); // back on the first
    await page.keyboard.press('Enter');
    await page.waitForFunction(() => location.hash === '#pilotage', null, { timeout: 4000 }).catch(() => {});
    await idle(page);
    const e = await page.evaluate(o => ({ hash: location.hash, shown: !document.querySelector('#view-pilotage').hidden, open: !!document.querySelector('#palette')?.open, focus: document.activeElement === document.querySelector(o) }), opener);
    check(`palette ${w}: Enter goes to the active view (Pilotage), closes the palette and gives the focus back`, e.hash === '#pilotage' && e.shown && !e.open && e.focus, JSON.stringify(e));

    // ---- a click on an option, a space's conversation ----
    await page.focus(opener); await page.keyboard.press('Control+k'); await page.waitForSelector('#palette[open]');
    const sp = await page.$('#palette [role=option][data-id^="space:"]');
    const slug = sp && (await sp.getAttribute('data-id')).slice(6);
    if (sp) await sp.click();
    await idle(page);
    const s = await page.evaluate(() => ({ hash: location.hash, chat: !document.querySelector('#view-chat').hidden, open: !!document.querySelector('#palette')?.open }));
    check(`palette ${w}: a click on a conversation opens that space's chat`, !!slug && s.hash === '#chat/' + slug && s.chat && !s.open, JSON.stringify({ slug, ...s }));

    // ---- Escape closes, focus back; the trigger opens it too ----
    if (!phone) { await page.click('#search-trigger'); }
    else { await page.click('#more-btn'); await page.waitForSelector('#more-search', { state: 'visible', timeout: 4000 }).catch(() => {}); await page.click('#more-search'); }
    await page.waitForSelector('#palette[open]', { timeout: 4000 }).catch(() => {});
    const byTrigger = await page.evaluate(() => ({ open: !!document.querySelector('#palette')?.open, focus: document.activeElement === document.querySelector('#palette input'),
      value: document.querySelector('#palette input')?.value, expanded: document.querySelector('#search-trigger')?.getAttribute('aria-expanded') }));
    await page.keyboard.press('Escape');
    await page.waitForFunction(() => !document.querySelector('#palette').contains(document.activeElement), null, { timeout: 2000 }).catch(() => {}); // the close event comes a task later
    const esc = await page.evaluate(t => ({ open: !!document.querySelector('#palette')?.open, focus: document.activeElement?.id || document.activeElement?.tagName, want: t }), phone ? 'more-btn' : 'search-trigger');
    check(`palette ${w}: the ${phone ? 'Search entry of More' : 'search trigger'} opens it, empty; Escape closes it and the focus goes back to ${phone ? 'More' : 'the trigger'}`,
      byTrigger.open && byTrigger.focus && byTrigger.value === '' && !esc.open && esc.focus === esc.want, JSON.stringify({ byTrigger, esc }));
    await page.keyboard.press('Control+k'); await page.waitForSelector('#palette[open]');
    await page.keyboard.press('Control+k');
    check(`palette ${w}: ⌘K again closes it`, await page.evaluate(() => !document.querySelector('#palette').open));
    if (phone) {
      await page.keyboard.press('Control+k'); await page.waitForSelector('#palette[open]');
      const cl = await page.$('#palette .command-close');
      const big = cl && await cl.evaluate(b => { const r = b.getBoundingClientRect(); return r.width >= 40 && r.height >= 40 && !!b.getAttribute('aria-label'); });
      if (cl) await cl.click();
      check('palette 390: the sheet has a named Close button of 40 px or more, which closes it', !!big && await page.evaluate(() => !document.querySelector('#palette').open), String(big));
    }

    // ---- the New menu ----
    const openNew = async () => {
      if (!phone) await page.click('#new-btn');
      else { await page.click('#more-btn'); await page.waitForSelector('#more-new', { state: 'visible', timeout: 4000 }).catch(() => {}); await page.click('#more-new'); }
      await page.waitForSelector('#new-menu:not([hidden])', { timeout: 4000 }).catch(() => {});
    };
    await openNew();
    const m = await page.evaluate(() => {
      const menu = document.querySelector('#new-menu'), r = menu?.getBoundingClientRect();
      const items = menu ? [...menu.querySelectorAll('[role=menuitem]')] : [];
      return { shown: !!menu && !menu.hidden && !!r.width, role: menu?.getAttribute('role'), name: menu?.getAttribute('aria-label') || menu?.getAttribute('aria-labelledby'),
        r: r ? { l: r.left, t: r.top, r: r.right, b: r.bottom } : null, w: innerWidth, h: innerHeight, ids: items.map(i => i.dataset.id), focus: document.activeElement === items[0],
        small: items.filter(i => i.getBoundingClientRect().height < (innerWidth <= 760 ? 40 : 28)).length, expanded: document.querySelector('#new-btn')?.getAttribute('aria-expanded'),
        palette: [...document.querySelectorAll('#palette [role=option][data-id^="new:"]')].map(o => o.dataset.id) };
    });
    check(`palette ${w}: the New menu opens inside the window, a named menu of items, the first focused`,
      m.shown && m.role === 'menu' && m.name && m.r.l >= 0 && m.r.t >= 0 && m.r.r <= m.w && m.r.b <= m.h && m.focus && m.small === 0 && (phone || m.expanded === 'true'), JSON.stringify(m));
    check(`palette ${w}: the New menu holds the palette's create actions`, m.ids.length >= 5 && JSON.stringify(m.ids) === JSON.stringify(m.palette), JSON.stringify({ menu: m.ids, palette: m.palette }));
    await page.keyboard.press('ArrowDown');
    const moved = await page.evaluate(() => document.activeElement?.dataset.id);
    await page.keyboard.press('Escape');
    const back = await page.evaluate(() => ({ hidden: document.querySelector('#new-menu').hidden, focus: document.activeElement?.id }));
    check(`palette ${w}: arrows move in the New menu, Escape closes it and the focus goes back`, moved === m.ids[1] && back.hidden && back.focus === (phone ? 'more-btn' : 'new-btn'), JSON.stringify({ moved, back }));

    // each action does what its view's own button does: a form, the file picker, or (« New note ») a note opened to write
    // what each action must open (evaluated in the page: the CSP forbids building a function from a string)
    const opened = id => ({
      'new:message': () => location.hash.startsWith('#chat') && document.activeElement === document.querySelector('#input'),
      'new:task': () => !!document.querySelector('#card-dialog')?.open && location.hash.startsWith('#board'),
      'new:note': () => location.hash.startsWith('#library') && !document.querySelector('#viewer').hidden,
      'new:upload': () => location.hash.startsWith('#library'),
      'new:file': () => location.hash.startsWith('#library') && !!document.querySelector('#new-file')?.open,
      'new:contact': () => location.hash.startsWith('#people') && !document.querySelector('#person').hidden && !!document.querySelector('#person form'),
      'new:space': () => !!document.querySelector('#space-dialog')?.open,
    }[id]?.() || false);
    const bad = [];
    for (const id of m.ids) {
      await page.evaluate(() => { location.hash = '#notifications'; }); await idle(page);
      await openNew();
      const chooser = id === 'new:upload' ? page.waitForEvent('filechooser', { timeout: 4000 }).then(() => true, () => false) : null;
      await page.click(`#new-menu [data-id="${id}"]`);
      const picked = chooser ? await chooser : true;
      await page.waitForFunction(opened, id, { timeout: 6000 }).catch(() => {});
      await idle(page);
      const got = await page.evaluate(opened, id);
      if (!got || !picked) bad.push(`${id}${picked ? '' : ' (no file chooser)'}`);
      const hidden = await page.evaluate(() => document.querySelector('#new-menu').hidden);
      if (!hidden) bad.push(`${id}: the menu stayed open`);
      // close what opened
      await page.evaluate(() => { for (const d of document.querySelectorAll('dialog[open]')) d.close(); const v = document.querySelector('#viewer'); if (!v.hidden) closeViewer(); });
      await idle(page);
    }
    check(`palette ${w}: each New action opens the right form or view`, m.ids.length >= 5 && bad.length === 0, bad.join(' | '));

    // C2: Background work is listed under the page's own name (its tab's), not « Missions »; the old word still finds it
    await page.keyboard.press('Control+k'); await page.waitForSelector('#palette[open]');
    const jobsName = async q => { await page.fill('#palette input', q); return page.evaluate(() => { const o = document.querySelector('#palette [role=option][data-id="go:jobs"]');
      return { label: o && o.getClientRects().length ? o.textContent.trim() : null, page: document.querySelector('#view-jobs .subtabs a[data-view=jobs] span')?.textContent.trim() }; }); };
    const byName = await jobsName('background'), byOld = await jobsName('missions');
    await page.keyboard.press('Escape');
    check(`palette ${w}: Background work is listed under the page's own name, and « missions » still finds it`,
      !!byName.page && byName.label === byName.page && byOld.label === byName.page, JSON.stringify({ byName, byOld }));

    // the palette runs the same actions: « New task » from the keyboard
    await page.evaluate(() => { location.hash = '#notifications'; }); await idle(page);
    await page.keyboard.press('Control+k'); await page.waitForSelector('#palette[open]');
    await page.keyboard.type('new task');
    const firstNew = await page.evaluate(() => document.getElementById(document.querySelector('#palette input').getAttribute('aria-activedescendant') || '')?.dataset.id);
    await page.keyboard.press('Enter');
    await page.waitForFunction(() => document.querySelector('#card-dialog')?.open, null, { timeout: 4000 }).catch(() => {});
    const card = await page.evaluate(() => ({ open: !!document.querySelector('#card-dialog')?.open, hash: location.hash, palette: !!document.querySelector('#palette')?.open }));
    check(`palette ${w}: « new task » + Enter in the palette opens the task form`, firstNew === 'new:task' && card.open && card.hash.startsWith('#board') && !card.palette, JSON.stringify({ firstNew, ...card }));
    await page.evaluate(() => { for (const d of document.querySelectorAll('dialog[open]')) d.close(); });
    // while another dialog is open, ⌘K leaves it alone
    await page.evaluate(() => document.querySelector('#trash-dialog').showModal());
    await page.keyboard.press('Control+k');
    check(`palette ${w}: ⌘K does nothing over another open dialog`, await page.evaluate(() => !document.querySelector('#palette').open && document.querySelector('#trash-dialog').open));
    await page.evaluate(() => document.querySelector('#trash-dialog').close());

    page.off('request', onReq);
    const outside = reqs.filter(u => !u.startsWith(base + '/') && !/^(data|blob):/.test(u));
    check(`palette ${w}: nothing is loaded from outside the server`, reqs.length > 0 && outside.length === 0, outside.slice(0, 4).join(' | '));
  }

  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
};

