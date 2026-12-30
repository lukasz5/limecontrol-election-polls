// SPDX-License-Identifier: GPL-2.0-or-later
'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const {csrf} = require('./common.cjs');
const folder = path.resolve(__dirname, '../../dist');
const name = 'LimeControlElectionPolls';

async function install(page, base, version, isUpdate = false) {
  // Uploading and extracting the complete archive on a slow disk can take longer than a normal form click.
  const installTimeout = Number(process.env.LCEP_TEST_INSTALL_TIMEOUT_MS || 240000);
  const manager = base + '/index.php/admin/pluginmanager/sa';
  await page.goto(manager + '/index');
  const file = name + '-' + version + '.zip';
  const upload = await page.request.post(manager + '/upload', {timeout: installTimeout, multipart: {...await csrf(page),
    the_file: {name: file, mimeType: 'application/zip', buffer: fs.readFileSync(path.join(folder, file))}}});
  assert.match(upload.url(), /uploadConfirm/i, 'LimeSurvey did not recognize the package');
  await page.goto(upload.url());
  const confirmation = page.locator('form[action*=installUploadedPlugin]');
  assert.equal(await confirmation.locator('[name=isUpdate]').inputValue(), String(isUpdate));
  assert.ok((await confirmation.innerText()).includes(version), 'Unexpected ZIP version in the native manager');
  await confirmation.locator('button[type=submit],input[type=submit]').last().click({timeout: installTimeout});
  await page.goto(manager + '/index?pageSize=100');
  const plugin = page.locator('tr').filter({hasText: name}).first();
  await plugin.waitFor();
  const pluginId = await plugin.getAttribute('data-id');
  if (isUpdate) {
    assert.equal((await page.goto(manager + '/configure?id=' + pluginId)).status(), 200);
    const installed = page.locator('#overview .row').filter({has:page.getByText(/^\s*(Version|Wersja):\s*$/)});
    assert.equal(await installed.locator('.col-md-8').innerText(), version, 'Native plugin registry version after update');
    return;
  }
  const response = await page.request.post(manager + '/activate', {form: {...await csrf(page), pluginId}});
  assert.equal(response.status(), 200);
}

module.exports = {install};
