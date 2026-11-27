// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');
const {login} = require('./common.cjs');

const firstCounty = 'P:2204';
const secondCounty = 'P:2205';
const chosen = [firstCounty, secondCounty];

function cell(page, attribute, key, area) {
  return page.locator('tr[data-' + attribute + '="' + key + '"] td[data-area="' + area + '"]');
}

async function submit(page, button) {
  const [response] = await Promise.all([page.waitForNavigation(), button.click()]);
  return response.status();
}

async function choose(page, codes) {
  const filter = page.getByRole('form', {name:'Wybór obszarów'});
  const inputs = filter.locator('[name="areas[]"]');
  assert.equal(await inputs.count(), 4);
  for (let i = 0; i < 4; ++i) await inputs.nth(i).fill(codes[i] || '');
  return submit(page, filter.getByRole('button', {name:'Porównaj obszary'}));
}

async function checkListA(page, area, first, second, delta) {
  const row = cell(page, 'option', 'A', area);
  for (const [index, value] of [first, second].entries()) {
    const wave = await row.locator('[data-wave="' + (index + 1) + '"]').innerText();
    assert.ok(wave.startsWith('Fala ' + (index + 1) + ' · ' + value + ',0%'), wave);
  }
  assert.equal((await row.locator('strong').innerText()).replace('−','-'), delta + ',0 p.p.');
  assert.match(await row.innerText(), /95% przedział ufności zmiany/);
}

async function checkWaveCounts(page, areas) {
  for (const area of areas) {
    for (const [metric,n] of [['total',40],['decided',25]]) {
      for (const wave of [1,2]) {
        const count = await cell(page,'metric',metric,area).locator('[data-wave="' + wave + '"]').innerText();
        assert.ok(count.endsWith('· ' + n), count);
      }
    }
  }
}

async function editEvent(page, panel, title, values) {
  await page.goto(panel('planner'));
  await page.getByRole('link', {name:'Edytuj wydarzenie „' + title + '”', exact:true}).click();
  const form = page.getByRole('form', {name:'Edytuj wydarzenie', exact:true});
  for (const [key,value] of Object.entries(values)) await form.locator('[name="' + key + '"]').fill(value);
  assert.equal(await submit(page, form.getByRole('button', {name:'Zapisz wydarzenie'})), 200);
}

async function checkNativeResponseAccess(browser, base, sid) {
  const context = await browser.newContext();
  const rpc = async (method, params) => {
    const response = await context.request.post(base + '/index.php/admin/remotecontrol', {data:{id:1,method,params}});
    const answer = await response.json();
    assert.ifError(answer.error);
    return answer.result;
  };
  const session = await rpc('get_session_key', ['reportstaff', process.env.LCEP_READER_PASSWORD]);
  assert.equal(typeof session, 'string');
  try {
    for (const [method, arg] of [['get_response_ids','synthetic'], ['export_responses','csv']]) {
      const result = await rpc(method, [session, Number(sid), arg]);
      assert.equal(result.status, 'No permission');
    }
  } finally {
    await rpc('release_session_key', [session]);
    await context.close();
  }
}

module.exports = async function qualifyCommittee(page, browser, panel, base) {
  await page.goto(panel('planner'));
  await page.getByRole('link', {name:'Raport dla komitetu',exact:true}).click();
  await checkListA(page, 'W:22', 40, 60, '+20');
  assert.equal(await choose(page, chosen), 200);
  assert.equal(await page.locator('tr[data-option]').count(), 0);
  assert.ok((await cell(page, 'metric', 'total', firstCounty).innerText()).includes('—'));

  await page.goto(panel('setup'));
  const save = page.getByRole('button', {name:'Zapisz ustawienia fal'});
  await page.locator('[name="wave1[geo]"]').fill('AREA');
  assert.equal(await submit(page, save), 422, 'Mapping must be set for both waves.');
  assert.equal(await page.locator('[name="wave1[geo]"]').inputValue(), 'AREA');
  await page.locator('[name="wave2[geo]"]').fill('AREA');
  assert.equal(await submit(page, save), 200);

  // Existing events keep their stable IDs, so moving an event also moves its linked task costs.
  await editEvent(page, panel, 'Debata o komunikacji', {area:'G:220401'});
  await editEvent(page, panel, 'Debata testowa', {area:secondCounty, planned_cost:'90,16',actual_cost:''});
  await editEvent(page, panel, 'Drugie spotkanie', {area:'W:22',planned_cost:'700,13',actual_cost:'740,15'});

  const reader = await browser.newPage();
  await login(reader, base, 'reportstaff', process.env.LCEP_READER_PASSWORD);
  await reader.goto(base + '/index.php/dashboard/view');
  await reader.getByRole('link', {name:'Planery kampanii',exact:true}).click();
  await reader.getByRole('link', {name:'Dwie fale testowe',exact:true}).click();
  assert.equal(new URL(reader.url()).searchParams.get('tab'), 'committee');
  assert.equal(await choose(reader, chosen), 200);
  assert.deepEqual(new URL(reader.url()).searchParams.getAll('areas[]').filter(Boolean), chosen);

  await checkListA(reader, firstCounty, 20, 80, '+60');
  await checkListA(reader, secondCounty, 60, 40, '-20');
  await checkWaveCounts(reader, chosen);
  for (const [county,kind,amount] of [[firstCounty,'planned','1450,35zł'],[firstCounty,'actual','1650,15zł'],
    [secondCounty,'planned','90,16zł'],[secondCounty,'actual','Brakkwot']]) {
    const displayed = (await cell(reader,'metric',kind + '_cost',county).innerText()).replace(/\s/g,'');
    assert.ok(displayed.startsWith(amount), displayed);
  }
  const shared = reader.locator('section[data-area="shared"]');
  for (const [label,amount] of [['Wspólny koszt planowany','700,13zł'],['Wspólny koszt rzeczywisty','740,15zł']]) {
    const displayed = await shared.locator('dt').filter({hasText:label}).locator('xpath=following-sibling::dd[1]').innerText();
    assert.equal(displayed.replace(/\s/g,''),amount);
  }
  const local = await reader.locator('section[data-area="' + firstCounty + '"]').innerText();
  assert.match(local, /Debata o komunikacji/);
  assert.match(local, /Przygotowanie sali/);
  assert.ok(!local.includes('Drugie spotkanie'));
  assert.match(await shared.innerText(), /Drugie spotkanie/);
  assert.match(await shared.innerText(), /Sprawdzenie drugiej fali/);

  assert.equal(await choose(reader, [firstCounty,'G:220401']), 422);
  await reader.getByRole('alert').waitFor();
  assert.equal(await reader.locator('tr[data-option]').count(),0);
  assert.equal(await choose(reader, ['P:1201']),422);
  assert.equal(await choose(reader, ['G:220401','G:220501']),200);
  assert.equal(await reader.locator('tr[data-option]').count(),0, 'No area-specific survey data for the selected municipalities.');
  assert.match(await reader.locator('section[data-area="G:220401"]').innerText(), /Debata o komunikacji/);
  assert.doesNotMatch(await reader.locator('section[data-area="G:220501"]').innerText(), /Debata testowa/);
  assert.match(await shared.innerText(), /Debata testowa/, 'An event registered for P:2205 is shared when viewing its gmina.');
  if (process.env.LCEP_TEST_GEO_LEVEL === 'gmina') {
    const municipalities = ['G:220404','G:220503'];
    assert.equal(await choose(reader, municipalities), 200);
    for (const [index,name] of ['gm. Pruszcz Gdański','gm. Przodkowo'].entries()) {
      const header = await reader.locator('th[data-area="' + municipalities[index] + '"]').innerText();
      assert.ok(header.includes(name), header);
    }
    await checkListA(reader, municipalities[0], 20, 80, '+60');
    await checkListA(reader, municipalities[1], 60, 40, '-20');
    await checkWaveCounts(reader, municipalities);
  }
  for (const tab of ['report','setup','planner']) {
    assert.equal((await reader.request.get(panel(tab))).status(),403);
  }
  assert.equal((await reader.request.get(panel('report').replace('function=panel','function=export'))).status(),403);
  assert.equal(await reader.locator('form[method="post"]').count(), 0);
  await reader.close();

  const sid = new URL(panel('committee')).searchParams.get('sid');
  await checkNativeResponseAccess(browser,base,sid);
  for (const user of ['reportfirst','committeestaff']) {
    const restricted = await browser.newPage();
    await login(restricted, base, user, process.env.LCEP_READER_PASSWORD);
    assert.equal((await restricted.request.get(panel('committee'))).status(),403, user);
    await restricted.close();
  }
};
