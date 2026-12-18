// 1.126.2 (Talia, J2-1): cards in an answer. A fenced « ```card » block of JSON is drawn as a figure, a curve or a table;
// every value is escaped (a title that holds HTML stays text); anything that is not a card stays a code block.
export default async ({ page, check }) => {
  const r = await page.evaluate(() => {
    const box = document.createElement('div'); document.body.append(box);
    const draw = src => { box.innerHTML = md(src); return box; };
    const out = {};
    let b = draw('Visites :\n\n```card\n{"type":"number","title":"Visites","value":1240.5,"unit":"/sem.","delta":"+12 %"}\n```');
    out.number = { card: !!b.querySelector('.mdcard-number'), value: b.querySelector('.mdcard-value')?.textContent, delta: b.querySelector('.mdcard-delta')?.textContent };
    b = draw('```card\n{"type":"line","title":"Courbe","points":[["lun",1],["mar",5],["mer",3]]}\n```');
    const pl = b.querySelector('.mdcard-line svg polyline');
    out.line = { points: pl?.getAttribute('points').split(' ').length, axis: b.querySelector('.mdcard-axis')?.textContent, h: b.querySelector('.mdcard-svg')?.getBoundingClientRect().height };
    b = draw('```card\n{"type":"table","title":"Parc","columns":["Nom","État"],"rows":[["nas","ok"],["i3","<b>x</b>"]]}\n```');
    out.table = { th: b.querySelectorAll('th').length, td: b.querySelectorAll('td').length, bold: !!b.querySelector('td b'), last: b.querySelectorAll('td')[3]?.textContent };
    b = draw('```card\n{"type":"number","title":"<img src=x onerror=window.__pwned=1>","value":1}\n```');
    out.xss = { img: !!b.querySelector('img'), title: b.querySelector('.mdcard-title')?.textContent };
    b = draw('```card\nnot json\n```');
    out.bad = { pre: !!b.querySelector('pre'), card: !!b.querySelector('.mdcard') };
    box.remove();
    return out;
  });
  check('cards: a figure, its unit and its change', r.number.card && /1\D?240/.test(r.number.value) && r.number.value.includes('/sem.') && r.number.delta === '+12 %', JSON.stringify(r.number));
  check('cards: a curve, one point per value, its span and ends', r.line.points === 3 && r.line.axis.includes('lun') && r.line.axis.includes('mer') && r.line.h > 40, JSON.stringify(r.line));
  check('cards: a table, its headers and cells, HTML inside a cell is text', r.table.th === 2 && r.table.td === 4 && !r.table.bold && r.table.last === '<b>x</b>', JSON.stringify(r.table));
  check('cards: a title holding HTML stays text', !r.xss.img && r.xss.title.startsWith('<img'), JSON.stringify(r.xss));
  check('cards: what is not a card stays a code block', r.bad.pre && !r.bad.card);
};
