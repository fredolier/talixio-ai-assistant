// 1.270.0: what the interface reads and compares, run in Node on the files as they are served (script.cjs), with a fixed
// clock: the quick-add line (periods, hours, « dans 2 heures »), the filter of a table, the changes between long texts. At
// the end, in the page: the quick-add line sends the first day of a period too.
import { createRequire } from 'node:module';
const { app } = createRequire(import.meta.url)('./script.cjs');

const KEYS = ['title', 'start_date', 'due_date', 'start_time', 'end_time', 'estimate_hours'];
const NOW = '2027-01-06T10:00:00'; // a Wednesday
// the line, then what is read, in the order of KEYS
const LINES = [
  ['réunion du 3 au 5 février', 'réunion', '2027-02-03', '2027-02-05'],
  ['Salon du 28 janvier au 2 février', 'Salon', '2027-01-28', '2027-02-02'],
  ['Congés du 28 décembre au 2 janvier', 'Congés', '2027-12-28', '2028-01-02', null, null, null, '2027-06-10T09:30:00'],
  ['Salon du 3 au 5 février', 'Salon', '2028-02-03', '2028-02-05', null, null, null, '2027-06-10T09:30:00'],
  ['Salon du 1 au 10 juin', 'Salon', '2027-06-01', '2027-06-10', null, null, null, '2027-06-10T09:30:00'],
  ['Fair from Jan 28 to Feb 2', 'Fair', '2027-01-28', '2027-02-02'],
  ['Fair March 3-5 2028', 'Fair', '2028-03-03', '2028-03-05'],
  ['Salon du vendredi au mardi', 'Salon', '2027-01-08', '2027-01-12'],
  ['Salon du 3 au 5 février de 9h à 17h', 'Salon', '2027-02-03', '2027-02-05', '09:00', '17:00'],
  ['rdv demain de 14h30 à 16h', 'rdv', null, '2027-01-07', '14:30', '16:00'],
  ['rdv demain 14h-16h', 'rdv', null, '2027-01-07', '14:00', '16:00'],
  ['Call tomorrow between 2pm and 4pm', 'Call', null, '2027-01-07', '14:00', '16:00'],
  ['Déjeuner demain à midi', 'Déjeuner', null, '2027-01-07', '12:00'],
  ['Rappeler Alex dans 2 heures', 'Rappeler Alex', null, '2027-02-01', '01:47', null, null, '2027-01-31T23:47:20'],
  ['Call Alex in 30 min', 'Call Alex', null, '2027-01-06', '10:30'],
  ['Payer Alex à la fin du mois', 'Payer Alex', null, '2028-02-29', null, null, null, '2028-02-10T09:30:00'],
  ['Pay Alex by the end of the month', 'Pay Alex', null, '2027-01-31'],
  ['Relancer Alex le mois prochain', 'Relancer Alex', null, '2027-02-01'],
  ['Relancer Alex dans 2 mois', 'Relancer Alex', null, '2028-02-29', null, null, null, '2027-12-31T09:30:00'],
  // what only looks like it, and what was read before
  ['Read chapters 3 to 5', 'Read chapters 3 to 5'],
  ['Acheter 3 à 5 pommes', 'Acheter 3 à 5 pommes'],
  ['Appeler le 12-14 rue Haute', 'Appeler le 12-14 rue Haute'],
  ['Réunion demain après-midi', 'Réunion après-midi', null, '2027-01-07'],
  ['Voir Alex demain à 14h', 'Voir Alex', null, '2027-01-07', '14:00'],
  ['Report friday 2h', 'Report', null, '2027-01-08', null, null, 2],
];
function quickLines(check) {
  for (const lang of ['fr', 'en']) for (const [line, ...want] of LINES) {
    const at = want[6] || NOW, r = app({ now: at, lang }).get('parseQuick')(line), seen = KEYS.map(k => r[k] ?? null);
    check(`quick add (${lang}): « ${line} »`, JSON.stringify(seen) === JSON.stringify(KEYS.map((_, i) => want[i] ?? null)), JSON.stringify(seen));
  }
  const fr = app({ now: NOW, lang: 'fr' }).get('parseQuick');
  check('quick add: « mon » is not Monday in French', fr('Écrire à mon père').title === 'Écrire à mon père' && !fr('Écrire à mon père').due_date);
  check('quick add: days that do not exist or go backwards are no period', ['Salon du 5 au 3 février', 'Salon du 30 au 31 février', 'Fair March 5-3'].every(l => !fr(l).start_date));
  const chips = fr('Salon du 3 au 5 février de 9h à 17h').chips;
  check('quick add: a period is one chip, its two days and its hours', chips.length === 1 && /\b3\b.*\b5\b.*09:00–17:00/.test(chips[0].text), JSON.stringify(chips));
  const kept = fr('Salon du 3 au 5 février', new Set(['date']));
  check('quick add: a date dismissed stays in the title', !kept.start_date && !kept.due_date && kept.title === 'Salon du 3 au 5 février', JSON.stringify(kept));
}

const ROWS = [['Ville', 'Montant', 'Date de vente', 'Note'],
  ['Paris', '1 200,50', '2027-01-31', 'livré à Lyon'], ['Lyon', '80', '15/02/2027', ''], ['Saint-Étienne', '100', '2026-12-05', 'à rappeler demain'],
  ['Paris Nord', '', '', 'rdv 10:30'], ['lyon', '-5', '01/01/2027', 'voir https://example.com'], ['Nice', 'n/a', '31/01/2027', ' ']];
const ALL = [1, 2, 3, 4, 5, 6];
const QUERIES = [
  ['', ALL], ['etienne', [3]], ['nord paris', [4]], ['"rappeler demain"', [3]], ['"demain rappeler"', []], ['paris -nord', [1]],
  ['ville:paris', [1, 4]], ['ville=paris', [1]], ['ville!=paris', [2, 3, 4, 5, 6]], ['montant:', [4]], ['-montant:', [1, 2, 3, 5, 6]],
  ['"date de vente":2027', [1, 2, 5, 6]], ['a:paris', [1, 4]], ['montant>100', [1]], ['montant>=100', [1, 3]], ['montant<=80', [2, 5]],
  ['montant=1200,5', [1]], ['c>=31/01/2027', [1, 2, 6]], ['c=2027-01-31', [1, 6]], ['ville>5', []], ['ville=paris|lyon', [1, 2, 5]], ['nord|etienne', [3, 4]],
  ['10:30', [4]], ['https://example.com', [5]], ['pays:france', []], ['montant>', ALL], ['ville:"paris n', [4]], ['"', ALL],
];
function filters(check) {
  const { filter } = app().window.TalixioCsv;
  for (const [q, want] of QUERIES) { const seen = Array.from(filter(ROWS, true, q)); check(`csv filter: ${q || '(empty)'}`, JSON.stringify(seen) === JSON.stringify(want), JSON.stringify(seen)); }
  check('csv filter: without a header, columns by letter and the first row too', JSON.stringify(Array.from(filter(ROWS, false, 'a:ville'))) === '[0]');
}

function longTexts(check) {
  const D = app().window.TalixioDiff, text = n => Array.from({ length: n }, (_, i) => (i % 4 === 3 ? '' : `line ${i} of the text`));
  const size = H => H.reduce((s, h) => s + h.del.length + h.add.length, 0), all = H => H.map(() => true), same = (a, b) => a.join('\n') === b.join('\n');
  const a = text(5000), b = a.slice(); b[10] = 'x'; b[4900] = 'y';
  check('diff: two lines changed in 5,000 are two changes', D.hunks(a, b).length === 2 && size(D.hunks(a, b)) === 4, String(size(D.hunks(a, b))));
  const base = text(3000), mine = base.slice(), theirs = base.slice(); mine[5] = 'mine'; mine[2990] = 'mine too'; theirs[1500] = 'theirs';
  const m = D.merge3(base.join('\n'), mine.join('\n'), theirs.join('\n'));
  check('merge: two people in different places of a long page, both kept', m.conflicts === 0 && ['mine', 'mine too', 'theirs'].every(l => m.text.split('\n').includes(l)), String(m.conflicts));
  const c = text(20000), other = c.map(l => l + '!'), half = c.map((l, i) => (i % 2 ? l : l + '!')), t = Date.now();
  check('diff: 20,000 lines all changed, or one in two, still right', [other, half].every(o => same(D.apply(c, D.hunks(c, o), all(D.hunks(c, o))), o) && same(D.apply(c, D.hunks(c, o), D.hunks(c, o).map(() => false)), c)));
  check('diff: and in a time a person accepts', Date.now() - t < 20000, `${Date.now() - t} ms`); // eight comparisons
  const w = Array.from({ length: 700 }, (_, i) => 'word' + i), x = w.join(' '); w[350] = 'other';
  const [l, r] = D.words(x, w.join(' ')).map(side => side.filter(p => p[1]).map(p => p[0]).join());
  check('diff: one word changed in a line of 700 is the only one marked', l === 'word350' && r === 'other', `${l.slice(0, 40)} / ${r.slice(0, 40)}`);
}

export default async ({ page, base, check }) => {
  quickLines(check); filters(check); longTexts(check);
  await page.goto(`${base}/#board`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
  const card = await page.evaluate(() => new Promise((done, fail) => {
    const f = quickAdd({ onAdded: c => { f.remove(); done(c); } }); document.body.append(f); setTimeout(() => fail(new Error('no card added')), 8000);
    f.querySelector('.qa-in').value = 'Salon du 3 au 5 mars 2031'; f.requestSubmit();
  }));
  check('quick add: the first day of a period is sent with the last', card.start_date === '2031-03-03' && card.due_date === '2031-03-05' && card.title === 'Salon', JSON.stringify(card).slice(0, 200));
  await page.evaluate(id => post(`api/board/${id}/delete`), card.id);
};
