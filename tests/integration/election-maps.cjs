// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');
module.exports = async function checkElectionMap(page, panel, country) {
  const href = new URL(panel);
  href.searchParams.set('function','electionMap');
  href.searchParams.delete('tab');
  const resp = await page.goto(href.href);
  assert.equal(resp.status(),200, country + ' map HTTP');
  const form = page.locator('#ep-election-map-filter');
  const chart = page.locator('#ep-election-map');
  const result = page.locator('#ep-map-results');
  await chart.waitFor();
  assert.ok(await result.locator('tbody tr').count() > 0,country+' real result table');
  const selector = form.locator('[name=area]');
  const n = await chart.locator('a[data-area]').count();
  assert.ok(n>0,country+' linked subnational boundaries');
  if (country === 'DE' || country === 'PL' || country === 'US') {
    assert.equal(n,{DE:299,PL:85,US:51}[country]);
    const code = {DE:'DE:Wahlkreis:001',PL:'D:14:1',US:'US:AK'}[country];
    // Follow a real SVG link through the native plugin dispatcher.
    const boundary = chart.locator('a[data-area="' + code + '"]');
    await boundary.focus();
    await Promise.all([page.waitForNavigation(),boundary.press('Enter')]);
    assert.equal(await selector.inputValue(),code);
    assert.equal(await chart.locator('[aria-current=true]').count(),1);
    const metrics = form.locator('select[name=metric]');
    const metric = country==='DE' ? 'GRÜNE' : country==='US' ? 'Kamala D. Harris' : 'KKW KOALICJA OBYWATELSKA';
    await metrics.selectOption(metric);
    await Promise.all([page.waitForNavigation(),form.getByRole('button',{name:'Pokaż na mapie'}).click()]);
    await page.getByRole('list',{name:'Skala kolorów'}).waitFor();
    if (process.env.LCEP_TEST_MAP_PREVIEWS) {
      await chart.screenshot({path:require('node:path').join(process.env.LCEP_TEST_MAP_PREVIEWS,country+'.png')});
    }
    if (country === 'DE') {
      assert.match(await chart.locator('[aria-current=true]').getAttribute('aria-label'),/15,94%/);
      assert.match(await result.innerText(),/30595/);
      await form.locator('[name=from]').fill('2025-02-19');
      await form.locator('[name=to]').fill('2025-02-21');
      await Promise.all([page.waitForNavigation(),form.getByRole('button',{name:'Pokaż na mapie'}).click()]);
      assert.match(await page.locator('#ep-map-unit-activity').innerText(),/Spotkanie we Flensburgu/);
    }
    if (country === 'PL') {
      assert.match(await chart.locator('[aria-current=true]').getAttribute('aria-label'),/50,19%/);
      assert.match(await result.innerText(),/131121/);
      await form.locator('[name=contest]').selectOption('sejmik-2018');
      await Promise.all([page.waitForNavigation(),form.getByRole('button',{name:'Pokaż na mapie'}).click()]);
      assert.equal(await chart.locator('a[data-area]').count(),85);
      assert.match(await result.innerText(),/2018/);
    }
    await page.getByRole('button',{name:'Przybliż',exact:true}).click();
    assert.equal((await chart.getAttribute('viewBox')).split(' ')[2],'360');
  }
};
