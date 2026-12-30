// SPDX-License-Identifier: GPL-2.0-or-later
// Visits the plugin screens as an English-speaking administrator and looks for Polish interface texts.
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {csrf, login} = require('./common.cjs');
const plugin = 'LimeControlElectionPolls';
const shots = process.env.LCEP_TEST_SCREENSHOTS;
const plain = text => text.replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').trim();

module.exports = async (browser, base, sid) => {
  const direct = query => base + '/index.php/plugins/direct?' + new URLSearchParams({plugin, ...query});
  // Fixed fragments of the Polish source texts, without those that also occur in English.
  const catalog = JSON.parse(fs.readFileSync(process.env.LCEP_ENGLISH_CATALOG, 'utf8'));
  const english = Object.values(catalog).map(plain).join('\n');
  const polish = [...new Set(Object.keys(catalog).flatMap(text => text.split(/\{\w+\}/)).map(plain))]
    .filter(text => text.length >= 9 && !english.includes(text));
  // Titles entered by the test scenarios.
  const names = ['Spotkanie'];

  const context = await browser.newContext({locale: 'en-GB'});
  const page = await context.newPage();
  page.setDefaultTimeout(Number(process.env.LCEP_TEST_BROWSER_TIMEOUT_MS || 15000));
  await login(page, base, undefined, undefined, 'en');
  // Ballots (LSS files and the exit poll paper form) stay in Polish for Polish voters, so they are not followed.
  const history = (organ, area, extra = {}) => direct({function:'panel', sid, tab:'history', year:2024, organ, area, ...extra});
  const queue = [direct({function:'plannerProjects'}), direct({function:'panel', sid}),
    ...['planner','report','committee','events','history','setup'].map(tab => direct({function:'panel', sid, tab})),
    direct({function:'exitPoll', sid}), direct({function:'panel', sid, tab:'committee', 'areas[]':'P:2204'}), direct({function:'coordination'}),
    history('mayor','G:126101'), history('gmina','G:126101'), history('mayor','PL')];
  const seen = new Set();
  const kinds = new Map();
  const problems = [];
  while (queue.length && seen.size < 140) {
    const url = queue.shift();
    if (seen.has(url)) continue;
    const query = new URL(url).searchParams;
    const kind = [query.get('function'), query.get('tab'), query.get('organ'), [...query.keys()].sort().join()].join('|');
    if ((kinds.get(kind) || 0) >= 3) continue;
    kinds.set(kind, (kinds.get(kind) || 0) + 1);
    seen.add(url);
    const response = await page.goto(url, {waitUntil: 'domcontentloaded'});
    if (!/html/.test(response.headers()['content-type'] || '')) continue;
    if (response.status() !== 200) { problems.push(response.status() + ' ' + url); continue; }
    const found = await page.evaluate(() => {
      const values = [document.title, document.body.textContent];
      for (const script of document.querySelectorAll('script,style')) values[1] = values[1].replace(script.textContent, '');
      for (const node of document.querySelectorAll('[aria-label],[placeholder],[title],[label]'))
        for (const name of ['aria-label','placeholder','title','label']) if (node.hasAttribute(name)) values.push(node.getAttribute(name));
      return {lang: document.documentElement.lang, text: values.join('\n').replace(/\s+/g, ' '),
        links: [...document.querySelectorAll('a[href*="plugins/direct"]')].map(a => new URL(a.getAttribute('href'), location.href).href.split('#')[0])};
    });
    if (found.lang !== 'en') problems.push('lang=' + found.lang + ' ' + url);
    for (const text of polish) if (found.text.includes(text) && !names.includes(text)) problems.push('"' + text + '" ' + url);
    if (shots) await page.screenshot({path: path.join(shots, String(seen.size).padStart(2, '0') + '-' + [query.get('function'), query.get('tab')].filter(Boolean).join('-') + '.png'), fullPage: true});
    if (process.env.LCEP_TEST_TEXT_DUMP) fs.appendFileSync(process.env.LCEP_TEST_TEXT_DUMP, '\n### ' + url + '\n' + found.text);
    queue.push(...found.links.filter(link => link.startsWith(base) && !/function=(ballot|csv|export|materialOpen)|paper=1|download/i.test(link)));
  }
  assert.ok(seen.size > 25, 'Too few English screens visited: ' + seen.size);
  assert.deepEqual([...new Set(problems)], []);

  // A validation message, the exported report and a ballot for Polish voters.
  await page.goto(direct({function:'panel', sid, tab:'setup'}));
  const form = page.locator('form').filter({has: page.locator('[name="wave1[geo]"]')});
  const input = await form.evaluate(node => Object.fromEntries(new FormData(node)));
  const rejected = await page.request.post(await form.evaluate(node => node.action), {form: {...input, ...await csrf(page), 'wave2[start]': '2024-99-99'}});
  assert.equal(rejected.status(), 422);
  assert.match(await rejected.text(), /Enter a valid date as YYYY-MM-DD\./);
  const csv = await page.request.get(direct({function:'export', sid}));
  assert.equal(csv.status(), 200);
  assert.match(await csv.text(), /type.+project.+area.+denominator/);
  const ballot = await page.request.get(direct({function:'ballot', sid, wave:1, year:2024, organ:'mayor', area:'G:126101', district:0, round:2}));
  assert.equal(ballot.status(), 200);
  assert.match(await ballot.text(), /Na kogo oddałaby Pani.+tura 2/s);
  console.log('PASS English interface on ' + seen.size + ' screens.');
  await context.close();
};
