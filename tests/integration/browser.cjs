// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {install} = require('./installer.cjs');
const { launch, local, login } = require('./common.cjs');
const [address, first, second] = process.argv.slice(2);
const base = local(address);
const folder = path.resolve(__dirname, '../../dist');
const name = 'LimeControlElectionPolls';
const config = fs.readFileSync(path.join(folder, '../LimeControlElectionPolls/config.xml'), 'utf8');
const currentVersion = config.match(/<version>([0-9.]+)<\/version>/)[1];
const upgradeFrom = process.env.LCEP_TEST_UPGRADE_FROM;
if (upgradeFrom) assert.ok(['0.5.0','0.6.0','0.7.0','0.8.0','0.9.0','0.10.0','0.11.0','0.12.0','0.13.0'].includes(upgradeFrom), 'Unsupported integration upgrade fixture');
const panel = (tab, query = {}) => base + '/index.php/plugins/direct?' + new URLSearchParams({plugin: name, function: 'panel', sid: first, tab, ...query});

async function qualify(page, browser) {
  const guest = await browser.newPage();
  await guest.goto(panel('report'));
  assert.match(guest.url(), /authentication/i);
  await guest.goto(base + '/index.php/' + first + '?lang=pl&newtest=Y');
  await guest.locator('input[type=radio][value=A]').check({force: true});
  const resident = process.env.LCEP_TEST_GEO_LEVEL === 'gmina' ? 'A01' : 'P2204';
  await guest.locator('input[type=radio][value=' + resident + ']').check({force: true});
  await guest.locator('[name=move][value=movesubmit],button[value=movesubmit]').last().click();
  await guest.close();
  await page.goto(panel('history'));
  assert.match((await page.locator('.ep-total').innerText()).replace(/\s/g,''), /^14417065$/);
  await page.getByRole('link', {name:'2018',exact:true}).click();
  assert.equal((await page.locator('.ep-total').innerText()).replace(/\s/g,''), '15433536');
  await page.goto(panel('history', {year:'2024', area:'W:22'}));
  await page.getByRole('link', {name:'Użyj tego obszaru w ustawieniach fal'}).click();
  assert.equal(await page.locator('[name=area]').inputValue(), 'W:22');
  const input = (key) => page.locator('[name="' + key + '"]');
  await input('title').fill('Dwie fale testowe');
  await input('sponsor').fill('Pracownia testowa');
  await input('method').fill('Dwie niezależne próby syntetyczne');
  await input('design').selectOption('independent_srs');
  await input('wave2[sid]').fill(second);
  for (const wave of [1,2]) {
    await input('wave' + wave + '[question]').fill('VOTE');
    await input('wave' + wave + '[start]').fill(wave === 1 ? '2024-03-01' : '2024-03-12');
    await input('wave' + wave + '[end]').fill(wave === 1 ? '2024-03-05' : '2024-03-17');
  }
  await page.getByRole('button', {name:'Zapisz ustawienia fal'}).click();
  assert.match(await page.locator('body').innerText(), /Dwie fale testowe/);
  await page.getByRole('link', {name:'Wydarzenia kampanii',exact:true}).first().click();
  for (const [day, label] of [['09','Debata testowa'],['14','Drugie spotkanie']]) {
    for (const [key, value] of Object.entries({title:label,start:'2024-03-' + day,end:'2024-03-' + day,source:'Program publiczny'})) {
      await input(key).fill(value);
    }
    await page.getByRole('button',{name:'Dodaj wydarzenie'}).click();
    await page.getByText(label,{exact:true}).first().waitFor();
  }
  await page.goto(panel('report'));
  const body = await page.locator('body').innerText();
  for (const pattern of [/Lista A/, /Debata testowa/, /Drugie spotkanie/, /nakłada się/, /Fala 1 przed wydarzeniem/]) assert.match(body, pattern);
  const csv = await page.request.get(new URL(await page.locator('a[href*="export"]').first().getAttribute('href'), base).href);
  assert.equal(csv.status(), 200);
  assert.match(csv.headers()['content-type'], /^text\/csv/);
  const [header, ...data] = (await csv.text()).trim().split(/\r?\n/).map(s => s.split(';'));
  const column = k => header.indexOf(k);
  const row = (type,code,wave) => data.find(r => r[0] === type && r[column('kod')] === code && (!wave || r[column('fala')] === wave));
  assert.equal(row('wynik','A','1')[column('liczba')], '20');
  assert.equal(row('wynik','A','1')[column('odsetek')], '40');
  assert.equal(row('wynik','A','2')[column('odsetek')], '60');
  assert.equal(row('zmiana','A')[column('zmiana_pp')], '20');
  assert.equal(data.filter(r => r[0] === 'wydarzenie').length, 2);

  if (upgradeFrom) {
    if (['0.5.0','0.6.0'].includes(upgradeFrom)) assert.equal(await page.getByRole('link', {name:'Raport dla komitetu', exact:true}).count(), 0);
    let originalCampaign;
    if (['0.10.0','0.11.0','0.12.0','0.13.0'].includes(upgradeFrom)) {
      const directory = base + '/index.php/plugins/direct?' + new URLSearchParams({plugin:name, function:'plannerProjects'});
      await page.goto(directory);
      const create = page.locator('#ep-create-campaign');
      await create.locator('[name=title]').fill('Samodzielna kampania z wersji ' + upgradeFrom);
      if (['0.11.0','0.12.0','0.13.0'].includes(upgradeFrom)) await create.locator('[name=area]').selectOption('W:22');
      else await create.locator('[name=area]').fill('W:22');
      await create.getByRole('button', {name:'Utwórz kampanię',exact:true}).click();
      await page.getByRole('form', {name:'Dodaj wydarzenie',exact:true}).waitFor();
      originalCampaign = page.url();
    }
    const oldRoute = panel('routes',{route_date:'2024-03-09'});
    if (['0.8.0','0.9.0','0.10.0','0.11.0','0.12.0','0.13.0'].includes(upgradeFrom)) {
      await page.goto(oldRoute);
      const route = page.locator('#ep-route-form');
      await route.locator('[name="stops[0][location]"]').fill('Warszawa');
      await route.locator('[name="stops[1][location]"]').fill('Sala archiwalna');
      await route.locator('[name="stops[1][time]"]').fill('10:00');
      const events = route.locator('[name="stops[1][event_id]"]');
      await events.selectOption(await events.locator('option').filter({hasText:'Debata testowa'}).getAttribute('value'));
      await route.getByRole('button',{name:'Zapisz trasę',exact:true}).click();
      assert.equal(await page.locator('#ep-route-stops li').count(),2);
      assert.equal(await page.locator('#ep-saved-schedule').count(),upgradeFrom === '0.8.0' ? 0 : 1);
      assert.equal(await page.locator('#ep-field-share').count(),['0.10.0','0.11.0','0.12.0','0.13.0'].includes(upgradeFrom) ? 1 : 0);
    }
    await install(page, base, currentVersion, true);
    if (['0.8.0','0.9.0','0.10.0','0.11.0','0.12.0','0.13.0'].includes(upgradeFrom)) {
      assert.equal((await page.goto(oldRoute)).status(),200);
      const stops = page.locator('#ep-route-stops li');
      assert.equal(await stops.count(),2);
      assert.match(await stops.first().innerText(),/Warszawa/);
      assert.match(await stops.last().innerText(),/Sala archiwalna/);
      assert.match(await stops.last().innerText(),/10:00/);
      assert.ok(await stops.last().getByRole('link',{name:'Debata testowa',exact:true}).isVisible());
      assert.equal(await page.locator('#ep-route-map svg circle').count(),1);
      assert.match(await page.locator('#ep-saved-schedule').innerText(),/Brak danych/);
      assert.ok(await page.locator('#ep-field-publish').isVisible());
      assert.equal(await page.locator('#ep-field-link,#ep-field-open').count(),0,'an upgrade must not publish existing routes');
    }
    if (originalCampaign) {
      assert.equal((await page.goto(originalCampaign)).status(), 200);
      await page.getByRole('link', {name:'Archiwum PKW', exact:true}).first().click();
      assert.match(await page.locator('main h2').first().innerText(),/pomorskie/i,'Existing independent campaign retains its Polish PKW area');
      const archiveLink = page.getByRole('link', {name:'2024',exact:true}).first();
      assert.equal(new URL(await archiveLink.getAttribute('href'),base).searchParams.get('area'),'W:22');
      assert.ok(await page.getByText('Wyniki komitetów w 2024 r.',{exact:true}).isVisible());
      console.log('PASS pre-upgrade independent campaign retains Poland, its original region and PKW results');
    }
    assert.equal((await page.goto(panel('report'))).status(), 200);
    const exportAfterUpdate = await page.request.get(csv.url());
    assert.equal(exportAfterUpdate.status(), 200);
    assert.equal(await exportAfterUpdate.text(), await csv.text(), 'Updating must preserve both wave results and the two original events');
  }
  await page.goto(panel('planner'));
  const oldMap = page.getByRole('link',{name:'Mapa wyborów i kampanii',exact:true}).first();
  await oldMap.click();
  assert.ok(new URL(page.url()).searchParams.has('sid'), 'Survey-based planner retains its own map');
  assert.match(await page.locator('#ep-map-activity').innerText(),/Debata testowa/);
  await page.getByRole('link',{name:'Wróć do planera',exact:true}).click();
  await require('./planner.cjs')(page, browser, panel, base, first, second);
  await require('./committee.cjs')(page, browser, panel, base);

  for (const [user, expected] of [['firstreader', 403], ['bothreader', 200]]) {
    const reader = await browser.newPage();
    await login(reader, base, user, process.env.LCEP_READER_PASSWORD);
    assert.equal((await reader.goto(panel('report'))).status(), expected);
    assert.equal((await reader.goto(panel('setup'))).status(), 403);
    assert.equal((await reader.request.get(panel('report').replace('function=panel','function=export'))).status(), 403);
    await reader.close();
  }

  // Native RemoteControl manages a separate session from an authenticated admin browser.
  const apiContext = await browser.newContext();
  const rpc = async (method, params) => {
    const res = await apiContext.request.post(base + '/index.php/admin/remotecontrol', {data: {id: 7, method, params}});
    const result = await res.json();
    assert.ifError(result.error);
    return result.result;
  };
  const key = await rpc('get_session_key', [process.env.LCEP_TEST_USER, process.env.LCEP_TEST_PASSWORD]);
  await page.goto(panel('history', {year:'2024', area:'D:22:4'}));
  for (const wave of [1, 2]) {
    const link = page.getByRole('link', {name:'Pobierz falę ' + wave + ' (LSS)'});
    const download = await page.request.get(new URL(await link.getAttribute('href'), base).href);
    assert.equal(download.status(), 200);
    assert.match(await download.text(), /C24\d\d/);
    const sid = await rpc('import_survey', [key, (await download.body()).toString('base64'), 'lss']);
    assert.ok(Number.isInteger(sid), JSON.stringify(sid));
    assert.equal((await rpc('activate_survey', [key, sid])).status, 'OK');
  }
  await require('./local.cjs')(page, browser, rpc, key, panel, base, first);
  await require('./english.cjs')(browser, base, first);
  assert.equal((await rpc('delete_survey', [key, Number(second)])).status, 'OK');
  await page.goto(panel('report'));
  await page.getByRole('heading', {name:'Połącz dwie fale badania'}).waitFor();
  await rpc('release_session_key', [key]);
  await apiContext.close();
}

(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  page.setDefaultTimeout(Number(process.env.LCEP_TEST_BROWSER_TIMEOUT_MS || 9000));
  try {
    await login(page,base,process.env.LCEP_TEST_USER,process.env.LCEP_TEST_PASSWORD);
    if (!process.env.LCEP_ALREADY_INSTALLED) await install(page, base, upgradeFrom || currentVersion);
    await qualify(page,browser);
  } catch (error) {
    console.error(page.url(), (await page.locator('body').innerText().catch(()=> '')).slice(-1800));
    throw error;
  } finally {
    await browser.close();
  }
})().then(() => process.exit(0), error => {
  console.error(error);
  process.exit(1);
});
