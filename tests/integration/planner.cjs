// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');
const {randomBytes} = require('node:crypto');
const {login, csrf} = require('./common.cjs');

function agenda(page) {
  return page.getByRole('region', {name:'Kalendarz kampanii i badań'});
}

function item(page, title) {
  return agenda(page).getByRole('listitem').filter({has:page.getByRole('heading', {name:title, exact:true})});
}

async function fill(form, values) {
  for (const [name, value] of Object.entries(values)) {
    const input = form.locator('[name="' + name + '"]');
    if (['status','link'].includes(name)) await input.selectOption(value);
    else await input.fill(value);
  }
}

async function edit(page, title, kind) {
  await item(page, title).getByRole('link', {name:new RegExp('Edytuj ' + kind)}).click();
  return page.getByRole('form', {name:'Edytuj ' + kind, exact:true});
}

async function save(form, kind) {
  await form.getByRole('button', {name:'Zapisz ' + kind}).click();
}

async function budgetValue(page, label) {
  const region = page.getByRole('region', {name:'Budżet kampanii'});
  const value = region.locator('dt').filter({hasText:label}).locator('xpath=following-sibling::dd[1]');
  return (await value.innerText()).replace(/\s/g, '');
}

const eventTitle = 'Debata o komunikacji';
const taskTitle = 'Przygotowanie sali';

async function checkProjectIsolation(page, panel, first, second, eventId) {
  await page.goto(panel('setup'));
  const setup = page.locator('form').filter({has:page.getByRole('heading', {name:'Projekt badania'})});
  const settings = await setup.evaluate(f => Object.fromEntries(new FormData(f)));
  const saveUrl = new URL(await setup.evaluate(f => f.action));
  saveUrl.searchParams.set('sid', second);
  const response = await page.request.post(saveUrl.href, {form:{...settings, revision:'0',
    title:'Osobny projekt testowy', 'wave1[sid]':second, 'wave2[sid]':first}});
  assert.equal(response.status(), 200);
  assert.equal((await page.goto(panel('planner', {sid:second}))).status(), 200);
  assert.equal(await item(page,eventTitle).count(), 0);
  assert.equal(await item(page,taskTitle).count(), 0);
  assert.equal((await page.request.get(panel('planner', {sid:second,edit_event:eventId}))).status(),404);
  const task = page.getByRole('form', {name:'Dodaj zadanie', exact:true});
  const payload = await task.evaluate(f => Object.fromEntries(new FormData(f)));
  const invalidLink = await page.request.post(await task.evaluate(f => f.action),
    {form:{...payload,title:'Próba powiązania obcego wydarzenia',due:'2024-03-21',
      responsible:'Ola Ryś',link:'event:'+eventId}});
  assert.equal(invalidLink.status(), 422);
  await page.reload();
  assert.equal(await agenda(page).getByRole('listitem').count(),2);
}

module.exports = async function qualifyPlanner(page, browser, panel, base, first, second) {
  await page.getByRole('link', {name:'Planer kampanii', exact:true}).click();
  assert.match(await item(page,'Fala 1').innerText(), /01\.03\.2024.*05\.03\.2024/s);
  assert.match(await item(page,'Fala 2').innerText(), /12\.03\.2024.*17\.03\.2024/s);
  await item(page,'Drugie spotkanie').waitFor();
  await item(page,'Debata testowa').waitFor();

  // The two fixtures created via the legacy event screen have no planner costs.
  // Recording explicit zero on each also checks that older events can be edited in place.
  for (const title of ['Drugie spotkanie','Debata testowa']) {
    const form = await edit(page, title, 'wydarzenie');
    assert.equal(await form.locator('[name=planned_cost]').inputValue(), '');
    assert.equal(await form.locator('[name=actual_cost]').inputValue(), '');
    await fill(form, {responsible:'Zespół badania', planned_cost:'0', actual_cost:'0'});
    await save(form, 'wydarzenie');
    await item(page, title).waitFor();
    assert.equal(await item(page, title).count(), 1);
  }

  const event = page.getByRole('form', {name:'Dodaj wydarzenie', exact:true});
  await fill(event, {title:eventTitle, start:'2024-03-12', end:'2024-03-12', area:'W:22',
    source:'Harmonogram testowy', status:'planned', responsible:'Anna Lis', planned_cost:'1200,10'});
  const eventPayload = await event.evaluate(f => Object.fromEntries(new FormData(f)));
  const eventUrl = await event.evaluate(f => f.action);
  const csrfKey = Object.keys(eventPayload).find(k => /csrf/i.test(k));
  assert.ok(csrfKey);
  const csrfFree = {...eventPayload};
  delete csrfFree[csrfKey];
  // LimeSurvey may reject invalid tokens before the plugin's own CSRF check.
  const invalidCsrf = await page.request.post(eventUrl, {form:csrfFree});
  assert.ok([400,403].includes(invalidCsrf.status()), String(invalidCsrf.status()));
  assert.equal((await page.request.get(eventUrl)).status(), 405);
  await save(event,'wydarzenie');
  assert.equal((await page.request.post(eventUrl, {form:eventPayload})).status(), 200);
  const outdated = await page.request.post(eventUrl, {form:{...eventPayload, title:'Nieaktualny wpis',
    request_id:randomBytes(16).toString('hex')}});
  assert.equal(outdated.status(), 409);
  await page.reload();
  assert.equal(await item(page,eventTitle).count(), 1);
  assert.equal(await item(page,'Nieaktualny wpis').count(), 0);
  let details = await item(page,eventTitle).innerText();
  assert.match(details, /Anna Lis/);
  assert.match(details, /Planowane/i);
  assert.match(details, /fal[aięą]\s*2/i);
  assert.match(details, /Brak kwoty/i);
  const eventId = new URL(await item(page,eventTitle).getByRole('link', {name:/Edytuj wydarzenie/}).getAttribute('href'),base).searchParams.get('edit_event');
  assert.ok(eventId);

  const task = page.getByRole('form', {name:'Dodaj zadanie', exact:true});
  await fill(task, {title:taskTitle, due:'2024-03-11', responsible:'Jan Król', status:'todo',
    link:'event:'+eventId, planned_cost:'250.25', actual_cost:'0'});
  await save(task,'zadanie');
  details = await item(page,taskTitle).innerText();
  assert.ok(details.includes(eventTitle));
  assert.match(details, /Jan Król/);
  assert.match(details, /11\.03\.2024/);
  assert.ok(details.replace(/\s/g,'').includes('0,00zł'));
  assert.ok((await budgetValue(page, 'Koszty planowane')).includes('1450,35zł'));
  assert.doesNotMatch(await budgetValue(page, 'Różnica'), /\d,\d{2}zł/);

  const editEvent = await edit(page, eventTitle, 'wydarzenie');
  await fill(editEvent, {status:'held', actual_cost:'1300.05'});
  await save(editEvent,'wydarzenie');
  const editTask = await edit(page, taskTitle, 'zadanie');
  await fill(editTask, {due:'2024-03-13', responsible:'Marta Kot', status:'done', actual_cost:'350.10'});
  await save(editTask, 'zadanie');
  details = await item(page,taskTitle).innerText();
  assert.match(details, /13\.03\.2024/);
  assert.match(details, /Marta Kot/);
  assert.ok((await budgetValue(page, 'Koszty rzeczywiste')).includes('1650,15zł'));
  assert.ok((await budgetValue(page, 'Różnica')).includes('199,80zł'));
  const completed = await edit(page, taskTitle, 'zadanie');
  assert.equal(await completed.locator('[name=status]').inputValue(),'done');
  await page.goto(panel('planner',{month:'2024-03'}));
  const calendar = page.getByRole('region',{name:'Kalendarz miesięczny'});
  const march = calendar.getByRole('table',{name:'Marzec 2024'});
  for (const [day, title] of [
    ['01','Fala 1'], ['05','Fala 1'], ['12','Fala 2'], ['17','Fala 2'],
    ['12',eventTitle], ['13',taskTitle]
  ]) {
    await march.locator('[data-date="2024-03-'+day+'"]').getByRole('link',{name:title+' · '+day+'.03.2024',exact:true}).waitFor();
  }
  await calendar.getByRole('link',{name:'Następny miesiąc'}).click();
  const april = calendar.getByRole('table',{name:'Kwiecień 2024'});
  await april.waitFor();
  assert.equal(new URL(page.url()).searchParams.get('month'),'2024-04');
  assert.equal(await april.locator('[data-date]').getByRole('link').count(),0);
  await calendar.getByRole('link',{name:'Poprzedni miesiąc'}).click();
  await march.waitFor();
  await page.goto(panel('report'));
  const timeline = page.locator('li').filter({has:page.getByRole('heading',{name:eventTitle,exact:true})});
  assert.match(await timeline.innerText(),/Odbyło się/);
  assert.match(await timeline.innerText(),/nakłada się/);

  // Moving a wave boundary updates the relationship to March 12 without changing the event.
  const waveStart = page.locator('[name="wave2[start]"]');
  for (const [day, relation] of [['13',/między falami/i],['12',/fal[aięą]\s*2/i]]) {
    await page.goto(panel('setup'));
    await waveStart.fill('2024-03-'+day);
    await page.getByRole('button', {name:'Zapisz ustawienia fal'}).click();
    await page.goto(panel('planner'));
    assert.match(await item(page,'Fala 2').innerText(), new RegExp(day+'\\.03\\.2024'));
    assert.match(await item(page,eventTitle).innerText(), relation);
  }
  await checkProjectIsolation(page, panel, first, second, eventId);

  // The native LimeSurvey permissions editor exposes the plugin's read and update grants.
  const permissions = await page.goto(base+'/index.php/userManagement/userPermissions?userid='+process.env.LCEP_TEST_COMMITTEE_UID);
  assert.equal(permissions.status(),200);
  assert.ok(await page.locator('#perm_lcep_planner_read').isChecked());
  assert.ok(await page.locator('#perm_lcep_planner_update').isChecked());

  const committee = await browser.newPage();
  await login(committee, base, 'committeestaff', process.env.LCEP_READER_PASSWORD);
  const dashboard = base+'/index.php/dashboard/view';
  assert.equal((await committee.goto(dashboard)).status(),200);
  await committee.getByRole('link',{name:'Planery kampanii',exact:true}).click();
  const pickerUrl = committee.url();
  assert.equal(new URL(pickerUrl).searchParams.get('function'),'plannerProjects');
  await committee.getByRole('link',{name:'Osobny projekt testowy',exact:true}).waitFor();
  await committee.getByRole('link',{name:'Dwie fale testowe',exact:true}).click();
  assert.equal(new URL(committee.url()).searchParams.get('sid'), first);
  await committee.getByRole('heading',{name:'Planer kampanii',exact:true}).waitFor();
  const waveTask = committee.getByRole('form', {name:'Dodaj zadanie', exact:true});
  await fill(waveTask, {title:'Sprawdzenie drugiej fali', due:'2024-03-17', responsible:'Ola Ryś',
    status:'doing', link:'wave2', planned_cost:'0', actual_cost:'0'});
  const taskPayload = await waveTask.evaluate(f => Object.fromEntries(new FormData(f)));
  const taskUrl = await waveTask.evaluate(f => f.action);
  await save(waveTask,'zadanie');
  assert.match(await item(committee,'Sprawdzenie drugiej fali').innerText(), /[Ff]al[aięą]\s*2/i);
  for (const label of ['Wyniki sondażu','Ustawienia fal']) {
    assert.equal(await committee.getByRole('link', {name:label,exact:true}).count(), 0);
  }
  for (const tab of ['report','setup','events']) assert.equal((await committee.request.get(panel(tab))).status(), 403);
  assert.equal((await committee.request.get(panel('report').replace('function=panel','function=export'))).status(), 403);
  assert.equal((await committee.request.post(panel('report').replace('function=panel','function=addEvent'),
    {form:{...eventPayload,[csrfKey]:taskPayload[csrfKey]}})).status(), 403);
  assert.equal((await committee.goto(base+'/index.php/surveyAdministration/view?surveyid='+first)).status(),200);
  const tools = committee.locator('#ls-tools-button');
  const classicPlanner = committee.locator('a.dropdown-item').filter({hasText:'Planer kampanii'});
  if (await tools.isVisible() && await classicPlanner.count()) {
    await tools.click();
    if (await classicPlanner.first().isVisible()) {
      await classicPlanner.first().click();
      await item(committee, 'Sprawdzenie drugiej fali').waitFor();
    }
  }
  // A saved link opens the same project independently of the native editor variant.
  assert.equal((await committee.goto(panel('planner'))).status(),200);
  await item(committee, 'Sprawdzenie drugiej fali').waitFor();
  await committee.close();

  const guest = await browser.newPage();
  await guest.goto(pickerUrl);
  assert.match(guest.url(),/authentication/i);
  await guest.close();
  for (const [user, status] of [['firstreader',403],['bothreader',200],['committeefirst',403]]) {
    const reader = await browser.newPage();
    await login(reader, base, user, process.env.LCEP_READER_PASSWORD);
    const listing = await reader.goto(pickerUrl);
    assert.equal(listing.status(), 200);
    for (const title of ['Dwie fale testowe', 'Osobny projekt testowy']) {
      assert.equal(await reader.getByRole('link', {name:title,exact:true}).count(), status === 403 ? 0 : 1);
      if (status === 403) assert.ok(!(await reader.locator('body').innerText()).includes(title));
    }
    assert.equal((await reader.goto(panel('planner'))).status(), status);
    if (status === 200) {
      await item(reader, 'Sprawdzenie drugiej fali').waitFor();
      assert.equal(await reader.getByRole('form').count(), 0);
      assert.equal(await agenda(reader).getByRole('link', {name:/Edytuj/}).count(), 0);
      assert.equal((await reader.request.get(panel('planner',{edit_event:eventId}))).status(),403);
    }
    await reader.goto(base+'/index.php/'+first+'?lang=pl&newtest=Y');
    const response = await reader.request.post(taskUrl, {form:{...taskPayload, ...await csrf(reader)}});
    assert.equal(response.status(),403);
    await reader.close();
  }
};
