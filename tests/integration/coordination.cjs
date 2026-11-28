// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');

function form(page, intent) {
  return page.locator('form').filter({has: page.locator('input[name=intent][value="' + intent + '"]')});
}
async function send(page, intent, fields = {}) {
  const current = form(page, intent);
  for (const [name, value] of Object.entries(fields)) {
    const element = current.locator('[name="' + name + '"]');
    if (await element.evaluate(el => el.tagName === 'SELECT')) await element.selectOption(value);
    else if (await element.getAttribute('type') === 'checkbox') await element.setChecked(value);
    else await element.fill(value);
  }
  const button = intent === 'publish' ? current.getByRole('button',{name:'Opublikuj zestawienie dla centrali'}) : current.getByRole('button');
  await button.click();
  assert.equal(await page.getByRole('alert').count(), 0, 'Submission ' + intent);
}

module.exports = async function coordination({admin,owner,member,outsider,directory,project}) {
  await admin.goto(directory);
  await admin.getByRole('link',{name:'Centrale i zespoły'}).click();
  await send(admin,'create',{title:'Centrala testowa',country:'PL'});
  const office = admin.url();
  const code = await admin.locator('#ep-hq-teams + p strong').innerText();
  await send(admin,'addMember',{uid:'campaignoutsider'});
  await owner.goto(project);
  await owner.getByRole('link',{name:'Współpraca z centralą'}).click();
  const team = owner.url();
  await send(owner,'request',{join_code:code,kind:'district'});
  assert.equal((await outsider.goto(office)).status(),200);
  await send(outsider,'approve');
  assert.ok(await outsider.getByText('Zespół nie udostępnia obecnie zestawienia.').isVisible());
  await send(outsider,'allocation',{allocation_amount:'1800,00'});
  await send(outsider,'brief',{title:'Materiały na spotkanie',body:'Sprawdź folder i potwierdź odbiór.',due:'2026-12-10',
    material_name:'Pliki do druku',material_url:'https://drive.google.com/drive/folders/ExampleFolder'});
  await owner.goto(team);
  assert.match((await owner.locator('main').innerText()).replace(/\s/g,''), /1800,00PLN/);
  await send(owner,'ack');
  const selected = form(owner,'publish').locator('input[name="map_events[]"]').first();
  const eventId = await selected.getAttribute('value');
  const [title, day] = (await selected.locator('xpath=ancestor::label').innerText()).trim().split(' · ');
  const route = new URL(project);
  route.searchParams.set('tab','routes');
  route.searchParams.set('route_date',day);
  await owner.goto(route.href);
  await owner.locator('#ep-field-publish button[type=submit]').click();
  assert.ok(await owner.locator('#ep-field-revoke').isVisible());
  const secondDay = '2024-03-17';
  const nextRoute = new URL(route);
  nextRoute.searchParams.set('route_date',secondDay);
  await owner.goto(nextRoute.href);
  const nextForm = owner.locator('#ep-route-form');
  await nextForm.locator('[name="stops[0][location]"]').fill('54.36, 18.65');
  await nextForm.getByRole('button',{name:'Zapisz trasę',exact:true}).click();
  await owner.locator('#ep-field-publish button[type=submit]').click();
  await owner.goto(team);
  const publish = form(owner,'publish');
  await publish.locator('input[name="map_events[]"][value="'+eventId+'"]').check();
  await publish.locator('[name=event_map]').check();
  for (const date of [day,secondDay]) await publish.locator('input[name="map_routes[]"][value="'+date+'"]').check();
  await publish.getByRole('button',{name:'Sprawdź wybrane aktywności'}).click();
  const preview = await owner.locator('#ep-publication-preview').innerText();
  assert.ok(preview.includes(day) && preview.includes(secondDay) && preview.includes('54.36, 18.65'));
  assert.equal(await form(owner,'withdraw').count(),0, 'Preview does not publish');
  await send(owner,'publish');
  await outsider.goto(office);
  assert.match((await outsider.locator('main').innerText()).replace(/\s/g,''),/1650,00PLN/);
  assert.match(await outsider.locator('article').innerText(),/Przyjęto/);
  assert.ok([403,404].includes((await outsider.request.get(project)).status()));
  const officeMap = new URL(await outsider.getByRole('link',{name:'Mapa wyborów i kampanii'}).getAttribute('href'),office).href;
  assert.equal((await outsider.goto(officeMap)).status(),200);
  assert.ok((await outsider.locator('#ep-map-activity').innerText()).includes(title));
  assert.ok((await outsider.locator('#ep-map-activity').innerText()).includes(day));
  assert.ok((await outsider.locator('#ep-map-activity').innerText()).includes(secondDay));
  assert.ok(!(await outsider.locator('#ep-map-activity').innerText()).includes('Sala przy rynku'), 'The HQ map does not reveal local stop labels');
  const teamFilter = outsider.locator('#ep-election-map-filter [name=team]');
  await teamFilter.selectOption(new URL(project).searchParams.get('campaign'));
  const display = outsider.locator('#ep-election-map-filter');
  await display.locator('[name=metric]').selectOption('KKW KOALICJA OBYWATELSKA');
  await Promise.all([outsider.waitForNavigation(), display.getByRole('button',{name:'Pokaż na mapie'}).click()]);
  assert.ok((await outsider.locator('#ep-map-activity').innerText()).includes(title));
  assert.ok(await outsider.locator('svg .ep-day-route circle').count() >= 1);
  if (process.env.LCEP_TEST_MAP_PREVIEWS) {
    const initial = outsider.viewportSize();
    await outsider.setViewportSize({width:1100,height:820});
    await outsider.locator('section[aria-labelledby=ep-map-layer]').screenshot({
      path:require('node:path').join(process.env.LCEP_TEST_MAP_PREVIEWS,'centrala-polska.png')});
    await outsider.setViewportSize(initial);
  }
  await member.goto(project);
  await member.getByRole('link',{name:'Mapa wyborów i kampanii',exact:true}).first().click();
  assert.ok((await member.locator('#ep-map-activity').innerText()).includes(title));
  assert.ok([403,404].includes((await outsider.request.get(member.url())).status()));
  assert.ok([403,404].includes((await member.request.get(officeMap)).status()));
  await outsider.goto(office);
  await owner.goto(project);
  await owner.getByRole('link',{name:'Materiały kampanii'}).click();
  const library = owner.url();
  await send(owner,'attachLink',{label:'Dokument lokalny',link:'https://docs.google.com/document/d/ExampleLocalDocument/edit'});
  await member.goto(library);
  const document = member.getByRole('link',{name:'Otwórz Dokument lokalny'});
  assert.ok(await document.isVisible());
  const openUrl = new URL(await document.getAttribute('href'), library);
  const resource = await member.request.get(openUrl.href, {maxRedirects:0});
  assert.ok([302,303].includes(resource.status()));
  assert.equal(resource.headers().location,'https://docs.google.com/document/d/ExampleLocalDocument/edit');
  assert.ok([403,404].includes((await outsider.request.get(openUrl.href, {maxRedirects:0})).status()));
  assert.equal(await form(member,'attachLink').count(),0);
  assert.ok([403,404].includes((await outsider.request.get(library)).status()));
  assert.doesNotMatch(await outsider.locator('main').innerText(),/Dokument lokalny/);
  await owner.goto(team);
  await send(owner,'withdraw');
  await outsider.goto(officeMap);
  assert.ok(!(await outsider.locator('#ep-map-activity').innerText()).includes(title), 'Withdrawal clears the previously released map event');
  for (const saved of [route,nextRoute]) {
    await owner.goto(saved.href);
    await owner.locator('#ep-field-revoke button[type=submit]').click();
  }
  await owner.goto(team);
  await outsider.goto(office);
  assert.ok(await outsider.getByText('Zespół nie udostępnia obecnie zestawienia.').isVisible());
  await send(owner,'leave');
  await outsider.reload();
  assert.equal(await outsider.locator('article').count(),0);
  console.log('PASS local team enrollment, independent HQ coordinator, versioned brief acknowledgment, published budget, separate materials and withdrawal');
};
