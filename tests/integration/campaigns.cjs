// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {launch, local, login} = require('./common.cjs');
const {install} = require('./installer.cjs');

const base = local(process.argv[2]);
const plugin = 'LimeControlElectionPolls';
const source = path.join(__dirname, '../../', plugin);
const directory = base + '/index.php/plugins/direct?' + new URLSearchParams({plugin, function:'plannerProjects'});
const day = '2024-03-12';
const eventTitle = 'Otwarte spotkanie testowe';
const taskTitle = 'Przygotowanie sali';
const field = (form, name) => form.locator('[name="' + name + '"]');

async function fill(form, values) {
  for (const [name, value] of Object.entries(values)) await field(form, name).fill(value);
}
async function submit(form) {
  await form.locator('button[type=submit],input[type=submit]').last().click();
}
async function session(browser, user) {
  const context = await browser.newContext();
  const page = await context.newPage();
  page.setDefaultTimeout(Number(process.env.LCEP_TEST_BROWSER_TIMEOUT_MS || 6000));
  await login(page, base, user, user ? process.env.LCEP_READER_PASSWORD : undefined);
  return page;
}
async function route(page, project) {
  await page.goto(project);
  await page.locator('main a[href*="tab=routes"]').first().click();
  const picker = page.locator('#ep-route-picker');
  await field(picker, 'route_date').fill(day);
  await picker.getByRole('button', {name:'Pokaż trasę'}).click();
  return page.locator('#ep-route-form');
}

async function fitsMobile(page, name) {
  const dimensions = await page.evaluate(() => ({
    width: document.documentElement.scrollWidth, viewport: window.innerWidth
  }));
  assert.equal(dimensions.viewport, 390);
  assert.ok(dimensions.width <= dimensions.viewport, name + ' requires horizontal scrolling: ' + dimensions.width);
}

async function itinerary(page, project) {
  let form = await route(page, project);
  await fitsMobile(page, 'Route editor');
  const event = field(form, 'stops[0][event_id]');
  const option = event.locator('option').filter({hasText:eventTitle});
  const eventId = await option.getAttribute('value');
  await event.selectOption(eventId);
  await fill(form, {'stops[0][location]':'Sala przy rynku', 'stops[1][location]':'Biblioteka', 'stops[2][location]':'Dom kultury'});
  await form.getByRole('button',{name:'Dodaj kolejny przystanek',exact:true}).click();
  await field(form, 'stops[3][location]').waitFor();
  assert.equal(await page.locator('#ep-route-stops li').count(),0);
  assert.equal(await field(form, 'stops[0][event_id]').inputValue(), eventId);
  for (const [index, location] of ['Sala przy rynku','Biblioteka','Dom kultury'].entries()) {
    assert.equal(await field(form, 'stops['+index+'][location]').inputValue(), location);
  }
  await fill(form, {'stops[3][location]':'Plac przy dworcu', 'stops[3][time]':'18:30'});
  await form.getByRole('button',{name:'Zapisz trasę',exact:true}).click();
  const stops = page.locator('#ep-route-stops li');
  assert.equal(await stops.count(), 4);
  assert.ok((await stops.first().innerText()).includes(eventTitle));
  assert.match(await stops.last().innerText(), /Plac przy dworcu/);
  assert.match(await stops.last().innerText(), /18:30/);
  await fitsMobile(page, 'Saved route');
  form = page.locator('#ep-route-form');
  await fill(form, {'stops[0][position]':'2','stops[1][position]':'1',
    'stops[1][time]':'09:00','stops[0][time]':'10:30'});
  await field(form, 'stops[2][remove]').check();
  await field(form, 'stops[3][remove]').check();
  await form.getByRole('button',{name:'Zapisz trasę',exact:true}).click();
  assert.equal(await stops.count(), 2);
  assert.match(await stops.first().innerText(), /Biblioteka/);
  assert.ok((await stops.last().innerText()).includes(eventTitle));
  const directions = new URL(await stops.last().getByRole('link', {name:/Dojazd/}).getAttribute('href'));
  assert.equal(directions.origin, 'https://www.google.com');
  assert.equal(directions.searchParams.get('origin'), 'Biblioteka');
  assert.equal(directions.searchParams.get('destination'), 'Sala przy rynku');
}
async function mapPlanning(page, project) {
  const map = page.locator('#ep-route-map');
  const saved = page.locator('#ep-saved-schedule');
  const proposal = page.locator('#ep-proposed-schedule');
  const actions = page.locator('#ep-route-actions');
  const apply = page.locator('#ep-route-apply');
  const stops = page.locator('#ep-route-stops li');
  const osrm = local(process.env.LCEP_OSRM_URL);
  let tileRequests = 0;
  await page.route('https://tile.openstreetmap.org/**', async request => {
    ++tileRequests;
    await request.fulfill({contentType:'image/png', body:Buffer.from(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO79mvwAAAAASUVORK5CYII=', 'base64')});
  });

  let form = await route(page, project);
  assert.match(await map.innerText(), /Brak lokalizacji/);
  assert.match(await saved.innerText(), /Brak danych/);
  assert.equal(await actions.count(),0);
  await fill(form, {departure:'08:00',
    'stops[0][point]':'52,21', 'stops[0][time]':'', 'stops[0][dwell]':'1',
    'stops[1][point]':'52,21.25', 'stops[1][time]':'', 'stops[1][dwell]':'15',
    'stops[2][location]':'Spotkanie przy dworcu', 'stops[2][time]':'08:10', 'stops[2][point]':'52,21.01', 'stops[2][dwell]':'5'});
  await form.getByRole('button',{name:'Zapisz trasę',exact:true}).click();
  assert.equal(await map.locator('svg circle').count(),3);
  assert.equal(await saved.locator('tbody tr').count(),3);
  assert.match(await saved.locator('tbody tr').last().innerText(),/Spóźnienie/);
  assert.match(await saved.locator('tbody tr').nth(1).innerText(),/km/);
  await fitsMobile(page,'Mapped day');
  assert.equal(await map.locator('image').count(),0);
  assert.equal(tileRequests,0);
  await Promise.all([
    page.waitForRequest(request => request.url().startsWith('https://tile.openstreetmap.org/')),
    map.getByRole('link',{name:'Pokaż ulice z OpenStreetMap'}).click()
  ]);
  await page.waitForLoadState('load');
  assert.ok(tileRequests > 0 && await map.locator('image').count() > 0);
  await map.getByRole('link',{name:'Pokaż mapę lokalną'}).click();
  assert.equal(await map.locator('image').count(),0);

  // Default rendering and the optional local proposal do not contact the road provider.
  assert.deepEqual(await (await page.request.get(osrm+'/test/calls')).json(),[]);
  await actions.locator('[value=suggest]').click();
  assert.match(await proposal.locator('tbody tr').nth(1).innerText(),/Spotkanie przy dworcu/);
  assert.equal(await proposal.locator('.ep-route-conflict').count(),0);
  assert.match(await stops.nth(1).innerText(),/Sala przy rynku/);
  assert.deepEqual(await (await page.request.get(osrm+'/test/calls')).json(),[]);

  // Keep a real preview open while editing from a second tab in the same authorized session.
  const other = await page.context().newPage();
  try {
    const edit = await route(other, project);
    assert.match(await other.locator('#ep-route-stops li').nth(1).innerText(),/Sala przy rynku/);
    await field(edit,'stops[0][dwell]').fill('2');
    await edit.getByRole('button',{name:'Zapisz trasę',exact:true}).click();
    const [stale] = await Promise.all([
      page.waitForResponse(response => response.request().method() === 'POST' && response.url().includes('saveRoute')),
      apply.getByRole('button').click()
    ]);
    assert.equal(stale.status(),409);
  } finally { await other.close(); }
  form = await route(page, project);
  assert.equal(await field(form,'stops[0][dwell]').inputValue(),'2');
  assert.match(await stops.nth(1).innerText(),/Sala przy rynku/);

  const road = actions.locator('[value=road]');
  await road.click();
  assert.match(await saved.innerText(),/OSRM/);
  assert.match(await saved.locator('tbody tr').nth(1).innerText(),/26,0 km/);
  assert.match(await saved.locator('tbody tr').last().innerText(),/26 min/);
  const line = map.locator('svg polyline').last();
  assert.equal(await line.getAttribute('stroke-dasharray'),null);
  assert.equal((await line.getAttribute('points')).trim().split(/\s+/).length,5);
  assert.match(await proposal.locator('tbody tr').nth(1).innerText(),/Spotkanie przy dworcu/);
  assert.match(await proposal.locator('tbody tr').nth(1).innerText(),/2 min/);
  assert.match(await proposal.locator('tbody tr').last().innerText(),/25 min/);
  assert.ok((await (await page.request.get(osrm+'/test/calls')).json()).includes('route'));
  const roadLine = await line.getAttribute('points');
  // Either order of the two explicit choices produces the same road geometry over the tile layer.
  const loadRoadTiles = map.getByRole('button',{name:'Pokaż ulice z OpenStreetMap',exact:true});
  const [tileToggle] = await Promise.all([
    page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('saveRoute')),
    loadRoadTiles.click()
  ]);
  assert.equal(tileToggle.status(),200);
  assert.ok(await map.locator('image').count() > 0);
  assert.equal(await line.getAttribute('points'),roadLine);
  assert.equal(await line.getAttribute('stroke-dasharray'),null);
  assert.match(await saved.innerText(),/OSRM/);
  await map.getByRole('button',{name:'Pokaż mapę lokalną',exact:true}).click();
  assert.equal(await map.locator('image').count(),0);
  assert.equal(await line.getAttribute('points'),roadLine);
  await route(page,project);
  await map.getByRole('link',{name:'Pokaż ulice z OpenStreetMap'}).click();
  assert.ok(await map.locator('image').count() > 0);
  await road.click();
  assert.ok(await map.locator('image').count() > 0);
  assert.equal(await line.getAttribute('points'),roadLine);
  assert.equal(await line.getAttribute('stroke-dasharray'),null);
  assert.match(await proposal.locator('tbody tr').nth(1).innerText(),/Spotkanie przy dworcu/);
  await page.request.post(osrm+'/test/fail');
  try {
    await road.click();
    assert.match(await page.getByRole('alert').filter({hasText:'OSRM'}).innerText(),/OSRM/);
    assert.match(await saved.innerText(),/orientacyjny/);
    assert.equal(await apply.count(),0);
  } finally { await page.request.post(osrm+'/test/recover'); }

  await actions.locator('[value=suggest]').click();
  await apply.getByRole('button').click();
  assert.match(await stops.nth(1).innerText(),/Spotkanie przy dworcu/);
  assert.match(await stops.last().innerText(),/Sala przy rynku/);
  assert.ok(await stops.last().getByRole('link',{name:eventTitle,exact:true}).isVisible());
  assert.equal(await field(form,'stops[1][time]').inputValue(),'08:10');
  assert.equal(await field(form,'stops[1][dwell]').inputValue(),'5');
  assert.equal(await field(form,'stops[2][dwell]').inputValue(),'15');
  assert.equal(await saved.locator('.ep-route-conflict').count(),0);
  await page.goto(project);
  await checkBudget(page);
}
async function createCampaign(owner) {
  await owner.setViewportSize({width:390,height:844});
  await owner.goto(directory);
  const create = owner.locator('form[action*="createCampaign"]');
  await field(create, 'title').fill('Kampania bez ankiet');
  await submit(create);
  const project = new URL(owner.url());
  assert.ok(Number(project.searchParams.get('campaign')) > 0);
  const event = owner.getByRole('form', {name:'Dodaj wydarzenie',exact:true});
  await fill(event, {title:eventTitle, start:day, end:day, area:'PL', source:'Plan komitetu', responsible:'Koordynator', planned_cost:'1200', actual_cost:'1300'});
  await submit(event);
  const task = owner.getByRole('form', {name:'Dodaj zadanie',exact:true});
  await fill(task, {title:taskTitle, due:day, responsible:'Zespół', planned_cost:'250',actual_cost:'350'});
  const linked = field(task,'link').locator('option').filter({hasText:eventTitle});
  await field(task,'link').selectOption(await linked.getAttribute('value'));
  await submit(task);
  await checkBudget(owner);
  await fitsMobile(owner, 'Campaign calendar');
  await itinerary(owner, project.href);
  await mapPlanning(owner, project.href);
  return project.href;
}
async function checkBudget(page) {
  const budget = (await page.getByRole('region',{name:'Budżet kampanii'}).innerText()).replace(/\s/g,'');
  assert.match(budget,/1450,00/);
  assert.match(budget,/1650,00/);
}
async function share(owner, member, outsider, project) {
  await owner.goto(project);
  await owner.locator('main a[href*="tab=members"]').first().click();
  const form = owner.locator('#ep-member-form');
  await field(form, 'uid').fill(process.env.LCEP_CAMPAIGN_MEMBER);
  await field(form, 'role').selectOption('read');
  await submit(form);
  assert.equal((await member.goto(project)).status(), 200);
  await checkBudget(member);
  assert.equal(await member.getByRole('form', {name:'Dodaj zadanie', exact:true}).count(),0);
  await route(member, project);
  assert.equal(await member.locator('#ep-route-map svg circle').count(),3);
  assert.equal(await member.locator('#ep-saved-schedule tbody tr').count(),3);
  assert.equal(await member.locator('#ep-route-form,#ep-route-actions,#ep-route-apply').count(),0);
  await outsider.goto(directory);
  assert.equal(await outsider.getByRole('link',{name:'Kampania bez ankiet'}).count(),0);
  assert.ok([403,404].includes((await outsider.goto(project)).status()));
}
async function qualify(browser) {
  const admin = await session(browser);
  if (process.argv[3] === 'fresh') {
    const version = fs.readFileSync(path.join(source,'config.xml'),'utf8').match(/<version>([.\d]+)<\/version>/)[1];
    await install(admin, base, version);
  }
  const owner = await session(browser,'campaignowner');
  const member = await session(browser,'campaignmember');
  const outsider = await session(browser,'campaignoutsider');
  const project = await createCampaign(owner);
  await require('./countries.cjs')({owner, outsider, directory, fresh: process.argv[3] === 'fresh',
    ownerSession: () => session(browser, 'campaignowner')});
  await share(owner, member, outsider, project);
  await require('./coordination.cjs')({admin,owner,member,outsider,directory,project});
  await require('./field.cjs')({browser,owner,reader:member,outsider,project,openRoute:route,eventTitle});
  const rpcContext = await browser.newContext();
  const rpc = async (method, params) => {
    const response = await rpcContext.request.post(base + '/index.php/admin/remotecontrol',{data:{id:1,method,params}});
    const answer = await response.json();
    assert.ifError(answer.error);
    return answer.result;
  };
  const key = await rpc('get_session_key',[process.env.LCEP_TEST_USER,process.env.LCEP_TEST_PASSWORD]);
  const ids = [];
  for (const wave of [1,2]) {
    const lss = fs.readFileSync(path.join(source,'examples', 'fala-' + wave + '.lss')).toString('base64');
    const id = await rpc('import_survey',[key,lss,'lss']);
    assert.ok(Number.isInteger(id));
    assert.equal((await rpc('activate_survey',[key,id])).status,'OK');
    ids.push(id);
  }
  assert.equal((await admin.goto(project)).status(),200);
  assert.match(await admin.locator('main').innerText(), /Kampania bez ankiet/);
  await admin.locator('main a[href*="tab=attach"]').first().click();
  const setup = admin.locator('form[action*="attachWaves"]');
  await fill(setup, {sponsor:'Komitet testowy', method:'Badanie testowe',
    'wave1[sid]':String(ids[0]),'wave2[sid]':String(ids[1]),
    'wave1[question]':'VOTE','wave2[question]':'VOTE','wave1[start]':'2024-03-01','wave1[end]':'2024-03-03',
    'wave2[start]':'2024-03-13','wave2[end]':'2024-03-15'});
  await submit(setup);
  assert.equal(new URL(admin.url()).searchParams.get('campaign'), new URL(project).searchParams.get('campaign'));
  await admin.goto(project);
  await checkBudget(admin);
  assert.match(await admin.locator('main').innerText(),/Fala 1/);
  const researchNav = admin.getByRole('navigation',{name:'Panel sondażu'});
  const reportUrls = [];
  for (const label of ['Wyniki sondażu','Raport dla komitetu']) {
    const url = new URL(await researchNav.getByRole('link',{name:label,exact:true}).getAttribute('href'), project);
    assert.equal(url.searchParams.get('sid'), String(ids[0]));
    assert.equal((await admin.goto(url.href)).status(), 200);
    assert.match(await admin.locator('main').innerText(), /Kampania bez ankiet/);
    reportUrls.push(url.href);
    await admin.goto(project);
  }
  await route(admin, project);
  assert.match(await admin.locator('#ep-route-stops').innerText(),/Biblioteka/);
  assert.equal((await member.goto(project)).status(),200);
  await checkBudget(member);
  assert.equal(await member.locator('.ep-nav a').filter({hasText:/^(Wyniki sondażu|Raport dla komitetu)$/}).count(),0);
  for (const url of reportUrls) {
    assert.ok([403,404].includes((await member.request.get(url)).status()));
  }
  assert.equal((await rpc('delete_survey',[key,ids[0]])).status,'OK');
  await owner.goto(project);
  assert.ok(await owner.locator('main a[href*="tab=attach"]').count() > 0);
  await checkBudget(owner);
  await route(owner, project);
  assert.ok((await owner.locator('#ep-route-stops').innerText()).includes(eventTitle));
  assert.equal((await rpc('delete_survey',[key,ids[1]])).status,'OK');
  await rpc('release_session_key',[key]);
  await rpcContext.close();
}
(async () => {
  const browser = await launch();
  try { await qualify(browser); } finally { await browser.close(); }
  console.log('PASS independent campaign, membership, route, budget, wave attachment and survey removal');
  console.log('PASS approved field route, login return, navigation, mobile visits, team changes, stale forms and revocation');
  console.log('PASS map, opt-in tiles, estimates, directed road fixture, timed visits, stale preview and accepted order');
})().catch(error => { console.error(error); process.exitCode=1; });
