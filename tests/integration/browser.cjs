// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { launch, local, login, csrf } = require('./common.cjs');
const [address, first, second] = process.argv.slice(2);
const base = local(address);
const folder = path.resolve(__dirname, '../../dist');
const name = 'LimeControlElectionPolls';
const config = fs.readFileSync(path.join(folder, '../LimeControlElectionPolls/config.xml'), 'utf8');
const currentVersion = config.match(/<version>([0-9.]+)<\/version>/)[1];
const upgradeFrom = process.env.LCEP_TEST_UPGRADE_FROM;
if (upgradeFrom) assert.ok(['0.5.0','0.6.0'].includes(upgradeFrom), 'Unsupported integration upgrade fixture');
const panel = (tab, query = {}) => base + '/index.php/plugins/direct?' + new URLSearchParams({plugin: name, function: 'panel', sid: first, tab, ...query});

async function install(page, version, isUpdate = false) {
  const manager = base + '/index.php/admin/pluginmanager/sa';
  await page.goto(manager + '/index');
  const file = name + '-' + version + '.zip';
  const upload = await page.request.post(manager + '/upload', {multipart: {...await csrf(page),
    the_file: {name: file, mimeType: 'application/zip', buffer: fs.readFileSync(path.join(folder, file))}}});
  assert.match(upload.url(), /uploadConfirm/i, 'LimeSurvey did not recognize the package');
  await page.goto(upload.url());
  const confirmation = page.locator('form[action*=installUploadedPlugin]');
  assert.equal(await confirmation.locator('[name=isUpdate]').inputValue(), String(isUpdate));
  assert.ok((await confirmation.innerText()).includes(version), 'Unexpected ZIP version in the native manager');
  await confirmation.locator('button[type=submit],input[type=submit]').last().click();
  await page.goto(manager + '/index?pageSize=100');
  const plugin = page.locator('tr').filter({hasText: name}).first();
  await plugin.waitFor();
  const pluginId = await plugin.getAttribute('data-id');
  if (isUpdate) {
    assert.equal((await page.goto(manager + '/configure?id=' + pluginId)).status(), 200);
    const installed = page.locator('#overview .row').filter({has:page.getByText('Version:',{exact:true})});
    assert.equal(await installed.locator('.col-md-8').innerText(), version, 'Native plugin registry version after update');
    return;
  }
  const response = await page.request.post(manager + '/activate', {form: {...await csrf(page), pluginId}});
  assert.equal(response.status(), 200);
}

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
    assert.equal(await page.getByRole('link', {name:'Raport dla komitetu', exact:true}).count(), 0);
    await install(page, currentVersion, true);
    assert.equal((await page.goto(panel('report'))).status(), 200);
    const exportAfterUpdate = await page.request.get(csv.url());
    assert.equal(exportAfterUpdate.status(), 200);
    assert.equal(await exportAfterUpdate.text(), await csv.text(), 'Updating must preserve both wave results and the two original events');
  }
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
  assert.equal((await rpc('delete_survey', [key, Number(second)])).status, 'OK');
  await page.goto(panel('report'));
  await page.getByRole('heading', {name:'Połącz dwie fale badania'}).waitFor();
  await rpc('release_session_key', [key]);
  await apiContext.close();
}

(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  page.setDefaultTimeout(9000);
  try {
    await login(page,base,process.env.LCEP_TEST_USER,process.env.LCEP_TEST_PASSWORD);
    await install(page, upgradeFrom || currentVersion);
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
