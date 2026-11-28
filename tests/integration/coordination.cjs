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
    else await element.fill(value);
  }
  await current.getByRole('button').click();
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
  await send(owner,'publish');
  await outsider.goto(office);
  assert.match((await outsider.locator('main').innerText()).replace(/\s/g,''),/1650,00PLN/);
  assert.match(await outsider.locator('article').innerText(),/Przyjęto/);
  assert.ok([403,404].includes((await outsider.request.get(project)).status()));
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
  await outsider.reload();
  assert.ok(await outsider.getByText('Zespół nie udostępnia obecnie zestawienia.').isVisible());
  await send(owner,'leave');
  await outsider.reload();
  assert.equal(await outsider.locator('article').count(),0);
  console.log('PASS local team enrollment, independent HQ coordinator, versioned brief acknowledgment, published budget, separate materials and withdrawal');
};
