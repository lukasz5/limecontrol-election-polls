// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');

function checkCoordinates(actual, expected) {
  assert.deepEqual(actual.split(',').map(Number),expected);
}

function countVisits(page, total) {
  return page.locator('#ep-field-progress').innerText().then(text => {
    const match = text.replace(/\s+/g,' ').match(/(\d+) z (\d+)/);
    assert.ok(match, 'Visible visited-stop count: ' + text);
    assert.equal(Number(match[2]), total);
    return Number(match[1]);
  });
}

async function mark(page, index) {
  const stop = page.locator('#ep-field-stop-' + (index + 1));
  const [response] = await Promise.all([
    page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('fieldVisit')),
    stop.getByRole('button',{name:'Oznacz jako odwiedzony'}).click()
  ]);
  return response.status();
}

async function loginThroughLink(browser, share, username) {
  const ctx = await browser.newContext({viewport:{width:320,height:760}});
  const page = await ctx.newPage();
  page.setDefaultTimeout(Number(process.env.LCEP_TEST_BROWSER_TIMEOUT_MS || 8000));
  await page.goto(share);
  assert.match(page.url(),/authentication/i);
  assert.equal(await page.locator('#ep-field-stops').count(),0);
  await page.locator('#user').fill(username);
  await page.locator('#password').fill(process.env.LCEP_READER_PASSWORD);
  await page.locator('[name=login_submit]').click();
  await page.locator('#ep-field-stops').waitFor();
  assert.equal(new URL(page.url()).searchParams.get('share'),new URL(share).searchParams.get('share'));
  return page;
}

async function changeTeam(owner, recipients) {
  const form = owner.locator('#ep-field-team');
  await form.locator('[name=recipients]').fill(recipients);
  await form.getByRole('button',{name:'Zapisz skład zespołu'}).click();
}

module.exports = async function qualifyField({browser,owner,reader,outsider,project,openRoute,eventTitle}) {
  const uid = process.env.LCEP_FIELD_RECIPIENT;
  const readerId = process.env.LCEP_CAMPAIGN_MEMBER;
  assert.ok(uid && readerId && uid !== readerId);
  // Capture the URL handed to the phone's share sheet and clipboard without sending it anywhere.
  await owner.addInitScript(() => {
    Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async text=>{window.fieldCopiedText=text;}}});
    Object.defineProperty(navigator,'share',{configurable:true,value:async data=>{window.fieldSharedUrl=data.url;}});
    Object.defineProperty(navigator,'canShare',{configurable:true,value:()=>true});
  });
  await openRoute(owner,project);
  const publish = owner.locator('#ep-field-publish');
  const shared = owner.locator('#ep-field-link');
  await publish.waitFor();
  assert.equal(await shared.count(),0,'saving and accepting a planning suggestion did not share the itinerary');
  await openRoute(reader,project);
  assert.equal(await reader.locator('#ep-field-publish,#ep-field-team,#ep-field-link').count(),0);
  await publish.locator('[name=recipients]').fill(uid);
  await publish.getByRole('button').click();
  await shared.waitFor();
  let share = await shared.inputValue();
  assert.equal(new URL(share).origin,new URL(project).origin);
  assert.equal(new URL(share).searchParams.get('function'),'fieldRoute');
  assert.match(new URL(share).searchParams.get('share'),/^[0-9a-f]{32}$/);
  assert.equal(await owner.locator('#ep-field-open').evaluate(a=>a.href),share);
  await owner.locator('#ep-field-copy').click();
  assert.equal(await owner.evaluate(()=>window.fieldCopiedText),share);
  assert.match(await owner.locator('#ep-field-share-status').innerText(),/Skopiowano/);
  await owner.locator('#ep-field-native-share').click();
  assert.equal(await owner.evaluate(()=>window.fieldSharedUrl),share);
  assert.ok([403,404].includes((await reader.goto(share)).status()),'planner read permission alone cannot read field link');
  assert.ok([403,404].includes((await outsider.goto(project)).status()),'field-only recipient cannot open the main planner');

  const phone = await loginThroughLink(browser,share,'campaignoutsider');
  const first = phone.locator('#ep-field-stop-1');
  const second = phone.locator('#ep-field-stop-2');
  const last = phone.locator('#ep-field-stop-3');
  assert.equal(await countVisits(phone,3),0);
  assert.match(await first.innerText(),/Biblioteka/);
  assert.match(await second.innerText(),/08:10/);
  assert.match(await last.innerText(),new RegExp(eventTitle));
  assert.doesNotMatch(await phone.locator('body').innerText(),/Budżet kampanii|Plan komitetu|1450[,.]00|1650[,.]00|Wyniki sondażu/);
  assert.equal(await phone.locator('a[href*="tab=committee"],a[href*="tab=planner"]').count(),0);
  for (const width of [320,390]) {
    await phone.setViewportSize({width,height:800});
    const layout = await phone.evaluate(() => [document.documentElement.scrollWidth,innerWidth]);
    assert.equal(layout[1],width);
    assert.ok(layout[0] <= width,'field itinerary overflows at '+width+' px: '+layout[0]);
  }

  const directions = new URL(await first.locator('a.ep-field-directions').first().getAttribute('href'));
  assert.equal(directions.protocol,'https:');
  assert.equal(directions.hostname,'www.google.com');
  assert.equal(directions.searchParams.get('api'),'1');
  assert.equal(directions.searchParams.get('dir_action'),'navigate');
  assert.equal(directions.searchParams.has('origin'),false,'the device supplies current position');
  checkCoordinates(directions.searchParams.get('destination'),[52,21]);
  const overview = new URL(await phone.locator('#ep-field-navigation a[href*="google.com"]').first().getAttribute('href'));
  checkCoordinates(overview.searchParams.get('origin'),[52,21]);
  checkCoordinates(overview.searchParams.get('waypoints'),[52,21.01]);
  checkCoordinates(overview.searchParams.get('destination'),[52,21.25]);

  // Two authenticated handsets submit the same old stop view. A repeated check-in leaves one mark.
  assert.equal((await outsider.goto(share)).status(),200);
  for (const status of await Promise.all([mark(phone,0),mark(outsider,0)])) assert.ok(status < 400);
  await phone.reload();
  assert.equal(await countVisits(phone,3),1);
  assert.equal(await first.getByRole('button').count(),0);
  assert.ok((await mark(phone,1)) < 400);
  await phone.reload();
  assert.equal(await countVisits(phone,3),2);
  assert.equal(await last.getByRole('button').count(),1);
  await outsider.goto(share);

  // A draft edit does not change the route, revision or available visit actions on either phone.
  const edit = await openRoute(owner,project);
  await edit.locator('[name="stops[2][label]"]').fill('Nowe wejście do sali');
  await edit.getByRole('button',{name:'Zapisz trasę',exact:true}).click();
  await phone.reload();
  assert.doesNotMatch(await last.innerText(),/Nowe wejście do sali/);
  assert.equal(await countVisits(phone,3),2);

  // Redistributing to another account keeps progress but withdraws the first recipient's field access.
  await changeTeam(owner,readerId);
  assert.ok([403,404].includes((await phone.goto(share)).status()));
  assert.equal((await reader.goto(share)).status(),200);
  assert.equal(await countVisits(reader,3),2);
  await changeTeam(owner,[uid,readerId].join(', '));
  await phone.goto(share);
  assert.equal(await countVisits(phone,3),2);

  await publish.getByRole('button',{name:'Zatwierdź zmienioną trasę'}).click();
  share = await shared.inputValue();
  assert.equal(await mark(outsider,2),409,'stale mobile page cannot mark a different approved version');
  assert.equal((await phone.goto(share)).status(),200);
  assert.match(await last.innerText(),/Nowe wejście do sali/);
  assert.equal(await countVisits(phone,3),2);
  assert.ok((await mark(phone,2)) < 400);
  await phone.reload();
  assert.equal(await countVisits(phone,3),3);
  assert.equal(await phone.locator('#ep-field-stops button').count(),0);
  await owner.locator('#ep-field-revoke').getByRole('button').click();
  assert.ok([403,404].includes((await phone.goto(share)).status()));
  assert.ok([403,404].includes((await reader.goto(share)).status()));
  await phone.context().close();
};
