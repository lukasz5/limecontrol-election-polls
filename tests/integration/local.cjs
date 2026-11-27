// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');
const {login} = require('./common.cjs');

module.exports = async function qualifyLocal(page, browser, rpc, key, panel, base, first) {
  const exitPage = (action, query = {}) => base + '/index.php/plugins/direct?' +
    new URLSearchParams({plugin:'LimeControlElectionPolls', function:action, sid:first, ...query});
  for (const organ of ['gmina', 'powiat', 'dzielnica']) {
    const area = {gmina:'G:220404', powiat:'P:2204', dzielnica:'B:146502'}[organ];
    for (const year of [2014, 2018, 2024]) {
      assert.equal((await page.goto(panel('history', {organ, year, area}))).status(), 200);
      const district = page.getByRole('link', {name:'Okręg nr 1', exact:true});
      await district.click();
      assert.match(await page.locator('body').innerText(), /Kandydaci w tym głosowaniu|bez głosowania/i);
    }
  }
  await page.goto(panel('history', {year:2018, organ:'mayor', area:'G:100402', round:2}));
  assert.match(await page.locator('tbody').innerText(), /TAK.*WOJTERA/);
  const one = page.locator('details a').first();
  const precinctUrl = await one.getAttribute('href');
  assert.ok(precinctUrl.includes('precinct'));
  await page.goto(new URL(precinctUrl, base).href);
  await page.getByRole('link', {name:'Wynik całego głosowania'}).waitFor();
  assert.equal((await page.goto(panel('history',{year:2024,organ:'mayor',area:'G:146501',round:2}))).status(),404);
  await page.goto(panel('history',{year:2018,organ:'mayor',area:'G:320304'}));
  assert.equal(await page.getByRole('link',{name:'Pobierz falę 1 (LSS)'}).count(),0);
  await page.goto(panel('history',{year:2024,organ:'mayor',area:'PL'}));
  assert.match((await page.locator('tbody').innerText()).replace(/\s/g,''), /14873064/);
  await page.goto(panel('history', {year:2024, organ:'mayor', area:'G:126101'}));
  await page.getByRole('link', {name:'II tura', exact:true}).click();
  for (const candidate of [/MISZALSKI/i, /GIBAŁA/i]) {
    await page.getByRole('rowheader', {name:candidate}).first().waitFor();
  }
  const lss = await page.getByRole('link', {name:'Pobierz falę 1 (LSS)'}).getAttribute('href');
  const download = await page.request.get(new URL(lss, base).href);
  assert.equal(download.status(), 200);
  const imported = await rpc('import_survey', [key, (await download.body()).toString('base64'), 'lss']);
  assert.ok(Number.isInteger(imported), JSON.stringify(imported));
  assert.equal((await rpc('activate_survey', [key, imported])).status, 'OK');
  await page.getByRole('link', {name:'Przygotuj exit poll dla tej karty'}).click();
  assert.equal(await page.locator('[name=date]').inputValue(), '2024-04-21');
  const options = await page.locator('[name=options_text]').inputValue();
  assert.equal(options.split('\n').length, 2);
  await page.getByText('Jak dobrać liczbę obwodów i krok?', {exact:true}).click();
  const guide = page.getByRole('table', {name:'Symulacja na ważnych głosach w okręgach sejmikowych'});
  const limited = guide.locator('tbody tr').filter({hasText:'Ograniczona obsada'}).filter({hasText:'2024'});
  assert.deepEqual((await limited.locator('td').allTextContents()).slice(0, 6),
    ['4', '10', '2024', '94,24%', '18,08%', '17,04%']);
  const frame = await page.locator('[name=frame_text]').inputValue();
  assert.ok(frame.split('\n').length > 100);
  const codes = options.split('\n').map(line => line.split(';')[0]);
  await page.locator('[name=per_stratum]').fill('2');
  await page.getByRole('button', {name:'Zapisz projekt i wylosuj obwody'}).click();
  const shifts = page.getByRole('link', {name:'Rozlicz zmianę 1',exact:true});
  await shifts.first().waitFor();
  const links = await shifts.evaluateAll(
    anchors => anchors.map(anchor => new URL(anchor.href).searchParams.get('point')));
  assert.equal(new Set(links).size, 2);
  for (const point of links) assert.ok(frame.includes(';' + point + ';'));
  await page.getByRole('link', {name:/kartę do wydruku/}).click();
  assert.match(await page.locator('body').innerText(), /MISZALSKI/i);

  const staff = await browser.newPage();
  staff.setDefaultTimeout(Number(process.env.LCEP_TEST_BROWSER_TIMEOUT_MS || 9000));
  await login(staff, base, 'fieldstaff', process.env.LCEP_READER_PASSWORD);
  for (const [index, point] of links.entries()) {
    const aVotes = index === 0 ? 6 : 10;
    for (const shift of [1, 2]) {
      await staff.goto(exitPage('exitPoll', {point, shift}));
      const form = staff.locator('#entry');
      const values = {batch_id:'K' + index + '-' + shift, invited:'22', refused:'2', ['votes[' + codes[0] + ']']:String(aVotes),
        ['votes[' + codes[1] + ']']:String(20 - aVotes)};
      for (const [field,value] of Object.entries(values)) await form.locator('[name="' + field + '"]').fill(value);
      const payload = await form.evaluate(f => Object.fromEntries(new FormData(f)));
      await form.getByRole('button', {name:'Zapisz paczkę'}).click();
      await staff.getByText('Zapisano dane exit poll.').waitFor();
      assert.equal((await staff.request.post(exitPage('exitBatch'), {form:payload})).status(), 200);
      assert.equal((await staff.request.post(exitPage('exitFreeze'), {form:payload})).status(), 403);
      assert.equal(await staff.getByRole('heading', {name:'Raport prywatny'}).count(), 0);
    }
  }
  await page.goto(exitPage('exitPoll'));
  assert.equal(await page.getByRole('heading',{name:'Raport prywatny'}).count(), 0);
  const refusalHeading = {name:'Wrażliwość na odmowy udziału'};
  assert.equal(await page.getByRole('heading', refusalHeading).count(), 0);
  const freeze = page.locator('form[action*=exitFreeze]');
  await freeze.locator('[name=source]').fill('Potwierdzenie testowe zakończenia głosowania');
  await freeze.locator('[type=checkbox]').check();
  await freeze.getByRole('button').click();
  const report = page.locator('section').filter({has:page.getByRole('heading',{name:'Raport prywatny'})});
  assert.match(await report.innerText(), /40,0%/);
  const intervalHeader = report.getByRole('columnheader', {name:'95% przedział ufności'});
  await intervalHeader.waitFor();
  const intervalTable = report.getByRole('table').filter({has:page.getByRole('columnheader', {name:'95% przedział ufności'})});
  const bounds = await intervalTable.locator('tbody tr').first().locator('td').last().innerText();
  const numbers = [...bounds.matchAll(/([0-9]+,[0-9]+)%/g)].map(m => Number(m[1].replace(',','.')));
  assert.equal(numbers.length, 2, bounds);
  assert.ok(numbers[0] < 40 && 40 < numbers[1], bounds);
  const refusalTable = page.getByRole('table', {name:'Udział opcji w całym badaniu przy zmianie jej szansy wśród odmawiających'});
  const scenarioCells = refusalTable.locator('tbody tr').first().locator('td');
  const expectedScenarios = ['37,7%', '38,6%', '40,0%', '41,6%', '43,0%'];
  await page.getByRole('heading', refusalHeading).waitFor();
  assert.deepEqual(await scenarioCells.allTextContents(), expectedScenarios);
  for (const point of links) {
    const protocol = page.locator('form[action*=exitProtocol]');
    await protocol.locator('[name=point]').selectOption(point);
    await protocol.locator('[name=reference]').fill('Syntetyczny protokół ' + point);
    await protocol.locator('[name=valid]').fill('100');
    for (const [i, code] of codes.entries()) {
      await protocol.locator('[name="votes[' + code + ']"]').fill(i === 0 ? '55' : '45');
    }
    await protocol.getByRole('button').click();
  }
  assert.equal(await intervalHeader.count(), 1);
  assert.match(await report.innerText(), /55,0%/);
  assert.match(await report.innerText(), /40,0%/);
  assert.deepEqual(await scenarioCells.allTextContents(), expectedScenarios);
  await staff.goto(exitPage('exitPoll'));
  assert.equal(await staff.getByRole('heading',{name:'Raport prywatny'}).count(), 0);
  assert.equal(await staff.locator('meter').count(), 0);
  assert.equal(await staff.getByRole('columnheader',{name:'95% przedział ufności'}).count(),0);
  assert.equal(await staff.getByRole('heading', refusalHeading).count(), 0);
  assert.equal(await staff.getByRole('region', {name:'Scenariusze odmów udziału'}).count(), 0);
  await staff.close();
  await require('./adaptive.cjs')(page, exitPage, imported);
};
