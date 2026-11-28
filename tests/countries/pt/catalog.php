<?php
// SPDX-License-Identifier: GPL-2.0-or-later

use LimeControlElectionPolls\Countries\PT\AssemblyCatalog;

require __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/PT/AssemblyCatalog.php';

function expect($actual, $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($label . ' differs from the expected value: ' . var_export($actual, true));
    }
}

// Mapa Oficial n.º 2-A/2025, pages 11–13, columns Total, Lisboa and RA Açores.
$national = AssemblyCatalog::area(2025);
expect(AssemblyCatalog::years(), [2025], 'Supported years');
expect($national['name'], 'Portugal', 'Country');
expect($national['registered'], 10848816, 'Inscritos');
expect($national['voters'], 6319969, 'Votantes');
expect($national['blank_votes'], 87654, 'Brancos');
expect($national['null_votes'], 172994, 'Nulos');
expect($national['valid_votes'], 6059321, 'Votos validamente expressos');
expect(array_sum($national['mandates']), 230, 'Mandatos');
expect(count($national['children']), 22, 'Círculos eleitorais');
expect($national['votes']['PPD/PSD.CDS-PP'], 1971602, 'AD - COLIGAÇÃO PSD/CDS');
expect($national['mandates']['PPD/PSD.CDS-PP'], 88, 'Mandatos AD - COLIGAÇÃO PSD/CDS');

$lisbon = AssemblyCatalog::area(2025, 'PT:AR:11');
expect($lisbon['name'], 'Lisboa', 'Lisboa name');
expect($lisbon['parent'], 'PT', 'Lisboa parent');
expect($lisbon['valid_votes'], 1247545, 'Lisboa valid votes');
expect($lisbon['children'], [], 'Lisboa subdivision');
expect(AssemblyCatalog::area(2025, 'PT:AR:19')['mandates']['PPD/PSD.CDS-PP.PPM'], 3, 'RA Açores coalition');
expect(AssemblyCatalog::area(2025, 'PT:AR:03')['rejected_lists'], ['PCTP/MRPP'], 'Braga candidatura rejeitada');
expect(AssemblyCatalog::area(2025, 'PT:AR:22')['null_votes'], 32960, 'Fora da Europa nulos');
expect(AssemblyCatalog::metadata(2025)['source']['authority'], 'Comissão Nacional de Eleições', 'Source authority');
expect(AssemblyCatalog::area(2025, 'PT:AR:23'), null, 'Unknown area');
expect(AssemblyCatalog::area(2024), null, 'Unknown year');

echo "PT AR 2025 catalog: OK\n";
