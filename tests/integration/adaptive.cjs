// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');

module.exports = async function qualifyAdaptive(page, exitPage, sid) {
  for (const [year, previous] of [[2018, '2015'], [2024, '2023']]) {
    await page.goto(exitPage('exitPoll', {sid, preset:1, organ:'sejmik', year, area:'D:22:4'}));
    assert.ok((await page.locator('[name=size_source]').inputValue()).includes(previous));
    const sizes = await page.locator('[name=sizes_text]').inputValue();
    assert.equal(sizes.trim().split('\n').length, (await page.locator('[name=frame_text]').inputValue()).trim().split('\n').length);
  }
  await page.getByText('Czy zmienny krok pomaga przy podobnej liczbie wywiadów?', {exact:true}).click();
  const evidence = page.getByRole('table', {name:'Dobór kroku przy czterech obwodach na warstwę'});
  assert.equal(await evidence.locator('tbody tr').count(), 6);
  const expected = require('../../LimeControlElectionPolls/data/adaptive-evidence.json').rows;
  for (const [index, row] of expected.entries()) {
    assert.deepEqual(await evidence.locator('tbody tr').nth(index).locator('td').allTextContents(),
      [String(row.year), Math.round(row.completed).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' '),
        ...['available', 'coverage', 'joint'].map(key => row[key].toFixed(2).replace('.', ',')+'%')]);
  }
  await page.getByText('Wielkości obwodów do planowania zmiennego kroku', {exact:true}).click();
  const field = name => page.locator('[name="' + name + '"]');
  assert.equal(await field('step_mode').inputValue(), 'fixed');
  await field('step_mode').selectOption('size');
  // A two-precinct census fixture makes the persisted local steps and the expected weighted result observable.
  await field('title').fill('Sprawdzenie doboru według wielkości');
  await field('source').fill('Operat syntetyczny');
  await field('frame_text').fill('X;P1;Mały obwód\nX;P2;Duży obwód');
  await field('options_text').fill('A;Opcja A\nB;Opcja B');
  await field('size_source').fill('Rejestr syntetyczny 2024-01-01');
  await field('sizes_text').fill('P1;100');
  const save = page.getByRole('button', {name:'Zapisz projekt i wylosuj obwody'});
  await save.click();
  await page.getByRole('alert').waitFor();
  assert.equal(await field('step_mode').inputValue(), 'size');
  await field('sizes_text').fill('P1;100\nP2;900');
  await field('per_stratum').fill('2');
  await field('step').fill('5');
  await save.click();
  const startTable = page.getByRole('region', {name:'Wylosowane obwody i zmiany'});
  const localSteps = {};
  for (const point of ['P1','P2']) {
    const row = startTable.getByRole('row').filter({hasText:point});
    const cells = row.locator('td');
    localSteps[point] = Number(await cells.nth(1).innerText());
    for (const column of [2,3]) {
      const start = Number((await cells.nth(column).innerText()).match(/Start od osoby nr (\d+)/)[1]);
      assert.ok(start >= 1 && start <= localSteps[point]);
    }
  }
  assert.ok(localSteps.P1 < localSteps.P2);
  for (const [point, a] of [['P1',4], ['P2',16]]) {
    for (const shift of [1,2]) {
      await page.goto(exitPage('exitPoll', {sid, point, shift}));
      const form = page.locator('#entry');
      assert.ok((await form.innerText()).includes('Krok w tym obwodzie wynosi '+localSteps[point]+'.'));
      for (const [name,value] of Object.entries({
        batch_id:'S-'+point+'-'+shift, invited:22, refused:2, 'votes[A]':a, 'votes[B]':20-a
      })) await form.locator('[name="'+name+'"]').fill(String(value));
      await form.getByRole('button', {name:'Zapisz paczkę'}).click();
      await page.getByText('Zapisano dane exit poll.').waitFor();
    }
  }
  const freeze = page.locator('form[action*=exitFreeze]');
  await freeze.locator('[name=source]').fill('Potwierdzenie testowe');
  await freeze.locator('[type=checkbox]').check();
  await freeze.getByRole('button').click();
  const pctA = 100 * (4*localSteps.P1 + 16*localSteps.P2) / (20 * (localSteps.P1+localSteps.P2));
  const region = page.getByRole('region', {name:'Udziały opcji · Exit poll'});
  const cells = region.getByRole('row').filter({hasText:'Opcja A'}).locator('td');
  assert.equal((await cells.first().innerText()).trim(), pctA.toFixed(1).replace('.',',')+'%');
  const bounds = [...(await cells.last().innerText()).matchAll(/([0-9]+,[0-9]+)%/g)].map(m => Number(m[1].replace(',','.')));
  assert.equal(bounds.length, 2);
  assert.ok(bounds[0] < pctA && pctA < bounds[1]);
};
