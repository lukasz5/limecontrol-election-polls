// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');

module.exports = async function worldMap(page, history, country) {
  const url = new URL(history);
  url.searchParams.set('tab', 'routes');
  url.searchParams.set('route_date', '2024-06-05');
  const external = [];
  const record = request => {
    if (new URL(request.url()).origin !== url.origin) external.push(request.url());
  };
  page.on('request', record);
  try {
    const response = await page.goto(url.href);
    const policy = response.headers()['content-security-policy'];
    assert.ok(policy.includes("script-src 'nonce-") && !policy.includes('tile.openstreetmap.org'));
    const picker = page.locator('#ep-route-point-picker');
    await picker.waitFor();
    assert.ok(await page.locator('#ep-route-map svg path[fill-rule]').count() > 0, country + ' offline outline');
    if (country !== 'US') return;
    const target = picker.locator('#ep-map-target');
    const region = picker.locator('#ep-map-region');
    await target.selectOption('1');
    await region.selectOption('USK');
    const map = picker.locator('#ep-coordinate-map');
    await map.click({position: {x:90, y:90}});
    const first = await picker.locator('#ep-map-status').innerText();
    await map.press('ArrowRight');
    assert.notEqual(await picker.locator('#ep-map-status').innerText(), first);
    await picker.getByRole('button', {name:'Przybliż', exact:true}).click();
    await picker.locator('#ep-map-confirm').click();
    const form = page.locator('#ep-route-form');
    const point = await form.locator('[name="stops[1][point]"]').inputValue();
    assert.match(point, /^[-\d]+\.\d{6}, [-\d]+\.\d{6}$/);
    assert.equal(await form.locator('[name="stops[0][point]"]').inputValue(), '');
    await form.locator('[name="stops[1][location]"]').fill('Spotkanie · Alaska');
    await form.getByRole('button',{name:'Zapisz trasę',exact:true}).click();
    assert.equal(await page.locator('#ep-route-map svg circle').count(), 1);
    assert.equal(await page.locator('#ep-route-stops').getByRole('link').count(), 1);
    const query = new URL(await page.locator('#ep-route-stops').getByRole('link').getAttribute('href')).searchParams.get('query');
    assert.ok(Math.abs(parseFloat(query) - parseFloat(point)) < 1e-5);
    await page.getByRole('link',{name:'Pokaż mapę wszystkich dni kampanii'}).click();
    await page.locator('#ep-campaign-map svg a').click();
    assert.equal(new URL(page.url()).searchParams.get('route_date'),'2024-06-05');
  } finally {
    page.off('request',record);
    assert.deepEqual(external, [], country + ' default map does not contact external hosts');
  }
};
