# Portugal · Eleições para a Assembleia da República 2025

Moduł obejmuje zakończone wybory do **Assembleia da República** z 18 maja 2025 r. Zapis zawiera krajowe **Total** oraz 22 **círculos eleitorais**. Określenie „Portugal” w katalogu obejmuje także głosy z okręgów **Europa** i **Fora da Europa**. Nazwy okręgów, skróty list i nazwy kategorii pochodzą od **Comissão Nacional de Eleições**. Kody w rodzaju `PT:AR:11` są identyfikatorami modułu z numerem okręgu z publikacji CNE.

Wyniki obejmują **Inscritos**, **Votantes**, **Brancos**, **Nulos**, **Votos validamente expressos**, głosy na listy i **mandatos**. Wynik zero zapisujemy liczbowo. Listę oznaczoną w źródle jako `-` pomijamy w wynikach okręgu, a `c.r.` zachowujemy w `rejected_lists` jako **candidatura rejeitada**. Koalicje `PPD/PSD.CDS-PP` i `PPD/PSD.CDS-PP.PPM` mają osobne wyniki, zgodnie z tabelą CNE.

Tabela krajowa CNE kończy się na okręgach wyborczych. Moduł nie zawiera wyników dla **concelhos**, **freguesias** ani **mesas de voto** i nie wyznacza ramy doboru próby na tych szczeblach. Retificação z 8 lipca 2025 r. koryguje nazwisko deputowanego w okręgu Castelo Branco. Import obejmuje liczbę mandatów i pomija nazwiska deputowanych.

- [Comissão Nacional de Eleições · Eleições para a Assembleia da República 2025](https://www.cne.pt/content/eleicoes-para-assembleia-da-republica-2025)
- [Diário da República · Mapa Oficial n.º 2-A/2025, de 31 de maio](https://diariodarepublica.pt/dr/detalhe/mapa-oficial/2-a-2025-920155552)
- [Comissão Nacional de Eleições · Declaração de Retificação n.º 31/2025/1](https://www.cne.pt/sites/default/files/dl/eleicoes/2025_ar/2025_ar_mapa_oficial_dr_retificacao.pdf)

## Odtworzenie danych i testy

Potrzebne są Python 3.8+, PHP 7.4+, `curl` i `pdftotext` z Popplera. Uruchom z katalogu głównego repozytorium.

```sh
pt_tmp="$(mktemp -d)"
curl -fLSs 'https://www.cne.pt/sites/default/files/dl/eleicoes/2025_ar/docs_geral/2025_ar_mapa_resultados.zip' -o "$pt_tmp/cne.zip"
curl -fLSs 'https://files.diariodarepublica.pt/1s/2025/05/104a00/0000200016.pdf' -o "$pt_tmp/mapa.pdf"

python3 scripts/countries/pt/import-ar-2025.py "$pt_tmp/cne.zip" > "$pt_tmp/ar-2025.json" &&
  cmp "$pt_tmp/ar-2025.json" LimeControlElectionPolls/data/countries/pt/ar-2025.json
python3 tests/countries/pt/verify-official-map.py "$pt_tmp/cne.zip" "$pt_tmp/mapa.pdf"
php tests/countries/pt/catalog.php
```

Importer sprawdza SHA-256 archiwum CNE przed odczytem arkusza ODS. Test źródłowy odtwarza plik bajt w bajt i porównuje 1 081 komórek z osobno opublikowanym PDF. Test PHP działa offline na dołączonym JSON-ie i sprawdza odczyt kraju oraz wybranych okręgów.

## Odczyt z PHP

```php
require 'LimeControlElectionPolls/src/Countries/PT/AssemblyCatalog.php';

use LimeControlElectionPolls\Countries\PT\AssemblyCatalog;

$portugal = AssemblyCatalog::area(2025);
$lisboa = AssemblyCatalog::area(2025, 'PT:AR:11');
$labels = AssemblyCatalog::metadata(2025)['labels'];
```

Rekord krajowy zawiera `children` z kodami, nazwami i poziomami okręgów. Katalog działa samodzielnie w PHP.
