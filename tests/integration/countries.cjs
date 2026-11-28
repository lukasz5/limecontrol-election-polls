// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');

async function campaign(page, directory, country, area, title) {
  await page.goto(directory);
  const form = page.locator('#ep-create-campaign');
  await form.locator('[name=title]').fill(title);
  await form.locator('select[name=country]').selectOption(country);
  await form.locator('button[name=intent][value=choose_country]').click();
  assert.equal(await form.locator('[name=title]').inputValue(), title, 'Switching country preserves the campaign name');
  assert.equal(await form.locator('select[name=country]').inputValue(), country);
  assert.equal(await form.locator('select[name=currency]').inputValue(), 'EUR');
  const territory = form.locator('select[name=area]');
  await territory.selectOption(area);
  assert.equal(await territory.locator('option[value="W:22"]').count(), 0);
  if (country === 'DE') {
    const values = await form.evaluate(element => Object.fromEntries(new FormData(element)));
    const action = await form.getAttribute('action');
    const invalid = await page.request.post(new URL(action, page.url()).href, {form: {...values, area: 'FR:75'}});
    assert.equal(invalid.status(), 422, 'Creating a campaign rejects an area from another country');
  }
  await form.getByRole('button', {name: 'Utwórz kampanię', exact: true}).click();
  await page.getByRole('form', {name: 'Dodaj wydarzenie', exact: true}).waitFor();
  assert.match(await page.locator('#ep-budget + dl').innerText(), /EUR/);
  const created = new URL(page.url()).searchParams.get('campaign');
  assert.ok(Number(created) > 0);

  await page.goto(directory);
  const card = page.getByRole('link', {name: title, exact: true});
  await card.click();
  assert.equal(new URL(page.url()).searchParams.get('campaign'), created, 'Directory reopens the same campaign');
  const href = page.url();
  await page.getByRole('link', {name: 'Wyniki wyborów', exact: true}).first().click();
  await page.locator('#ep-country-results').waitFor();
  assert.equal(await page.locator('select[name=area]').inputValue(), area, 'Results default to the saved campaign area');
  return href;
}

async function resultRow(page, name) {
  const table = page.locator('#ep-country-results table');
  const row = table.getByRole('row').filter({has: page.getByText(name, {exact: true})});
  await row.waitFor();
  return (await row.locator('td,th').allTextContents()).map(value => value.replace(/\s/g, ''));
}

async function chooseResultArea(page, area) {
  await page.locator('select[name=area]').selectOption(area);
  await page.getByRole('button', {name: 'Pokaż wyniki', exact: true}).click();
  await page.locator('#ep-country-results').waitFor();
  assert.equal(await page.locator('select[name=area]').inputValue(), area);
}

const countriesISO = 'AT BE BG CH CY CZ DE DK EE ES FI FR GR HR HU IE IT LT LU LV MT NL PL PT RO SE SI SK US'.split(' ');

function localUrl(value, directory) {
  const url = new URL(value, directory);
  assert.equal(url.origin, new URL(directory).origin, 'Campaign requests remain on the local test installation');
  return url;
}

async function checkArchive(page, country, areaCode) {
  const polish = country === 'PL';
  if (polish) {
    const current = page.getByRole('navigation', {name: 'Rok wyborów'}).locator('[aria-current=page]');
    const yearLink = new URL(await current.getAttribute('href'), page.url());
    assert.equal(yearLink.searchParams.get('area'), areaCode, 'PKW archive opens the saved geography');
    assert.ok(Number((await page.locator('.ep-total').innerText()).replace(/\s/g, '')) > 0);
  } else {
    const selected = page.locator('select[name=area] option:checked');
    assert.equal(await selected.getAttribute('value'), areaCode, country + ' saved result area');
    assert.equal(await page.locator('#ep-country-results h2').innerText(), await selected.innerText(), country + ' displayed result area');
  }
  const region = polish ? page.locator('main') : page.locator('#ep-country-results');
  assert.ok(await region.locator('.ep-table tbody tr').count() > 0, country + ' result rows');
  const source = polish ? region.locator('.ep-source a').first() : region.getByRole('link', {name: 'Oficjalne źródło wyników'});
  const url = new URL(await source.getAttribute('href'));
  assert.ok(['http:', 'https:'].includes(url.protocol) && url.hostname.includes('.'), country + ' source URL');
  assert.notEqual(url.origin, new URL(page.url()).origin, country + ' external source');
}

async function remainingCountries(page, directory) {
  // Collect each country's native selector before adding projects. The directory stays the same size during discovery.
  await page.goto(directory);
  const create = page.locator('#ep-create-campaign');
  const endpoint = localUrl(await create.getAttribute('action'), directory).href;
  const csrf = await create.locator('input[name*=CSRF i]').evaluate(input => ({[input.name]: input.value}));
  const choices = await create.locator('select[name=country] option').evaluateAll(options => options.map(option => option.value).sort());
  assert.deepEqual(choices, countriesISO, 'The creator offers 27 EU states, Switzerland and the USA');
  const plans = [];
  for (const country of choices.filter(code => !['DE', 'FR'].includes(code))) {
    const picker = await page.request.post(endpoint, {form: {...csrf, country, intent: 'choose_country'}});
    try {
      assert.equal(picker.status(), 200, country + ' picker');
      const plan = await page.evaluate(({html, country}) => {
        const form = new DOMParser().parseFromString(html, 'text/html').querySelector('#ep-create-campaign');
        const option = Array.from(form.elements.area.options).find(option => option.value !== country);
        const values = Object.fromEntries(new FormData(form));
        return {country, fields: {...values, area: option.value, title: 'Próba obszaru · ' + country}};
      }, {html: await picker.text(), country});
      assert.equal(plan.fields.area_country, country);
      assert.notEqual(plan.fields.area, country);
      plans.push(plan);
    } finally { await picker.dispose(); }
  }
  for (const {country, fields} of plans) {
    const created = await page.request.post(endpoint, {form: fields, maxRedirects: 0});
    let history;
    try {
      assert.ok([302, 303].includes(created.status()), country + ' create: HTTP ' + created.status());
      history = localUrl(created.headers().location, directory);
      assert.ok(Number(history.searchParams.get('campaign')) > 0, country + ' persisted campaign');
    } finally { await created.dispose(); }
    history.searchParams.set('tab', 'history');
    assert.equal((await page.goto(history.href)).status(), 200, country + ' historical results');
    await checkArchive(page, country, fields.area);
    await require('./election-maps.cjs')(page, history, country);
    if (['PL','MT','US'].includes(country)) await require('./world-map.cjs')(page, history, country);
  }
  console.log('PASS first subnational area, result rows and source for all 29 country choices, including native PKW');
}

module.exports = async function countries({owner, outsider, ownerSession, fresh, directory}) {
  const germanTitle = 'Planer Schleswig-Holstein';
  const frenchTitle = 'Planer wyborów prezydenckich Francji';
  const german = await campaign(owner, directory, 'DE', 'DE:Land:01', germanTitle);
  const germanHistory = owner.url();
  await checkArchive(owner, 'DE', 'DE:Land:01');
  const signedInAgain = await ownerSession();
  try {
    assert.equal((await signedInAgain.goto(germanHistory)).status(), 200);
    await checkArchive(signedInAgain, 'DE', 'DE:Land:01');
    assert.equal(await signedInAgain.locator('#ep-country-results h2').innerText(), 'Land · Schleswig-Holstein');
  } finally { await signedInAgain.context().close(); }
  assert.match(await owner.locator('select[name=area] option:checked').innerText(), /Schleswig-Holstein/);
  assert.match(await owner.locator('#ep-country-results').innerText(), /Zweitstimmen/);
  assert.deepEqual((await resultRow(owner, 'SPD')).slice(-1), ['352546']);
  await chooseResultArea(owner, 'DE:Wahlkreis:001');
  assert.deepEqual((await resultRow(owner, 'GRÜNE')).slice(-2), ['43298','30595']);

  await owner.goto(german);
  const event = owner.getByRole('form', {name: 'Dodaj wydarzenie', exact: true});
  assert.equal(await event.locator('[name=area]').inputValue(), 'DE:Land:01');
  await event.locator('[name=area]').selectOption('DE:Wahlkreis:001');
  await event.locator('[name=title]').fill('Spotkanie we Flensburgu');
  await event.locator('[name=start]').fill('2025-02-20');
  await event.locator('[name=end]').fill('2025-02-20');
  await event.locator('[name=source]').fill('Kalendarz testowy');
  await event.getByRole('button', {name: 'Zapisz wydarzenie', exact: true}).click();
  const saved = owner.locator('.ep-planner-agenda li').filter({hasText: 'Spotkanie we Flensburgu'});
  await saved.waitFor();
  await owner.goto(german);
  assert.equal(await saved.count(), 1, 'The German calendar persisted the event');
  await owner.getByRole('link', {name: 'Wyniki wyborów', exact: true}).first().click();
  assert.equal(await owner.locator('select[name=area]').inputValue(), 'DE:Land:01', 'Browsing another result does not change the campaign area');

  const french = await campaign(owner, directory, 'FR', 'FR:01', frenchTitle);
  await checkArchive(owner, 'FR', 'FR:01');
  assert.notEqual(new URL(french).searchParams.get('campaign'), new URL(german).searchParams.get('campaign'));
  assert.deepEqual((await resultRow(owner, 'Emmanuel MACRON')).slice(1, 2), ['92206']);
  await chooseResultArea(owner, 'FR');
  assert.deepEqual((await resultRow(owner, 'Emmanuel MACRON')).slice(1, 2), ['9783058']);
  await owner.locator('a[href*="contest=president-2022-2"]').first().click();
  assert.deepEqual((await resultRow(owner, 'Emmanuel MACRON')).slice(1, 2), ['18768639']);
  await chooseResultArea(owner, 'FR:75');
  assert.deepEqual((await resultRow(owner, 'Emmanuel MACRON')).slice(1, 2), ['808107']);
  assert.equal(await owner.locator('select[name=area] option[value="DE:Land:01"]').count(), 0);
  const foreignArea = new URL(owner.url());
  foreignArea.searchParams.set('area', 'DE:Land:01');
  assert.equal((await owner.request.get(foreignArea.href)).status(), 404, 'A result cannot use another country’s area');
  const foreignContest = new URL(owner.url());
  foreignContest.searchParams.set('contest', 'bundestag-2025');
  assert.equal((await owner.request.get(foreignContest.href)).status(), 404, 'A result cannot use another country’s contest');

  await outsider.goto(directory);
  for (const title of [germanTitle, frenchTitle]) {
    assert.equal(await outsider.getByRole('link', {name:title, exact:true}).count(), 0);
  }
  for (const url of [german, germanHistory, french, owner.url()]) {
    assert.ok([403, 404].includes((await outsider.request.get(url)).status()), 'Country results require access to the campaign');
  }
  await require('./election-maps.cjs')(owner, german, 'DE');
  await require('./election-maps.cjs')(owner, french, 'FR');
  if (fresh) await remainingCountries(owner, directory);
  console.log('PASS country selection, persisted German Land and event, district results, French rounds, foreign geography and project access');
};
