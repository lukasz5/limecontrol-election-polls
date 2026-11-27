// SPDX-License-Identifier: GPL-2.0-or-later
import { writeFileSync } from 'node:fs';
import { buildLss } from './lib/lss.mjs';

const options = [
  ['A', 'Lista A (fikcyjna)'], ['B', 'Lista B (fikcyjna)'],
  ['DK', 'Jeszcze nie wiem'], ['NOST', 'Nie zamierzam głosować'], ['REF', 'Wolę nie odpowiadać'],
].map(([code, label]) => ({ code, text: { pl: label } }));

for (const wave of [1, 2]) {
  const survey = {
    id: 'sejmik-fala-' + wave,
    languages: ['pl'],
    title: { pl: 'Sondaż do sejmiku · fala ' + wave + ' (przykład)' },
    description: { pl: 'Przykład techniczny na fikcyjnych listach.' },
    settings: { showwelcome: 'N', format: 'A' },
    groups: [{
      title: { pl: 'Deklaracja wyborcza' },
      questions: [{
        type: 'radio', code: 'VOTE', text: { pl: 'Gdyby wybory do sejmiku odbywały się w najbliższą niedzielę, na którą listę zamierza Pan/Pani głosować?' },
        mandatory: false, options,
      }, {
        type: 'radio', code: 'AREA', text: { pl: 'W którym powiecie Pani lub Pan mieszka?' },
        mandatory: false,
        options: [
          ['P2204', 'Powiat gdański'], ['P2205', 'Powiat kartuski'], ['REF', 'Wolę nie odpowiadać'],
        ].map(([code, pl]) => ({ code, text: { pl } })),
      }],
    }],
  };
  const output = new URL('../LimeControlElectionPolls/examples/fala-' + wave + '.lss', import.meta.url);
  writeFileSync(output, buildLss(survey, { sid: 461870 + wave }));
}
