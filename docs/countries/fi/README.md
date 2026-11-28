# Finlandia · Eduskuntavaalit 2023

Moduł FI zawiera wyniki wyborów do Eduskunta z 2 kwietnia 2023 r. Vaalipiirilautakunnat potwierdziły wyniki 5 kwietnia 2023 r. Oikeusministeriö opublikowało je w Tieto- ja tulospalvelu. [Komunikat o potwierdzeniu wyników](https://valtioneuvosto.fi/-/1410853/eduskuntavaalien-vahvistetut-tulokset-nyt-verkossa)

Katalog obejmuje **Koko maa** (`FI`) i 13 okręgów **vaalipiiri** (`V:01`–`V:13`). Zawiera nazwy fińskie i szwedzkie, sumy głosów i mandatów oraz wyniki **Ehdokasasettajat**, w tym list lokalnych. Na przykład `V:05` to **Ahvenanmaan maakunnan vaalipiiri / Landskapet Ålands valkrets**, gdzie mandat zdobyła lista **För Åland, gemensam lista**. Krajowe **Muut ryhmät** zachowujemy w postaci agregatu źródłowego. Identyfikator **Ehdokasasettaja** należy odczytywać w kontekście obszaru. [Wyniki krajowe](https://tulospalvelu.vaalit.fi/EKV-2023/fi/tulos_kokomaa.html) · [Wyniki okręgu Åland](https://tulospalvelu.vaalit.fi/EKV-2023/fi/vptulos_05.html)

Katalog przechowuje **Hyväksytyt äänet** i **Mitättömät äänet** w podziale na **Ennakkoäänet** i **Vaalipäivän äänet** oraz liczbę wszystkich kart bez podziału na tryby. W archiwum obszarowym krajowe pole `advance-votes` wynosi 1 761 676. W tabeli Ehdokasasettajat suma ważnych i nieważnych **Ennakkoäänet** wynosi 1 758 985. Oba źródła podają 3 110 038 kart ogółem. Pola kategorii pochodzą z odpowiednich atrybutów `approved-*` i `invalid-*` w XML i zgadzają się z publikacją tabelaryczną. [Wyniki krajowe](https://tulospalvelu.vaalit.fi/EKV-2023/fi/tulos_kokomaa.html)

Publikacja obejmuje też **kunta** i **äänestysalue**. Przykład kończy się na szczeblu okręgu i obejmuje wyniki zbiorcze **Ehdokasasettajat**. Dostęp do katalogu zapewnia osobna klasa PHP. [Indeks oficjalnych wyników](https://tulospalvelu.vaalit.fi/EKV-2023/fi/lasktila.html)

## Odtworzenie i test

Uruchom z głównego katalogu repozytorium. Wymagane są Python 3, PHP CLI oraz `curl`. Pobieranie wymaga dostępu do Tieto- ja tulospalvelu. Regeneracja i test działają lokalnie na pobranych danych.

```sh
set -e
source_dir="$(mktemp -d)"
base_url="https://tulospalvelu.vaalit.fi/EKV-2023"
for archive in ekv-2023_alu_maa.xml.zip ekv-2023_puo_maa.xml.zip; do
  curl -fL "$base_url/$archive" -o "$source_dir/$archive"
done

python3 scripts/countries/fi/import_eduskuntavaalit_2023.py "$source_dir" \
  --output "$source_dir/eduskuntavaalit-2023.json"
cmp "$source_dir/eduskuntavaalit-2023.json" \
  LimeControlElectionPolls/data/countries/fi/eduskuntavaalit-2023.json
php tests/countries/fi/eduskuntavaalit_2023.php
```

Importer porównuje SHA-256 plików XML wewnątrz ZIP z wartościami opublikowanymi przez Oikeusministeriö. Sprawdza etap **Tarkastuslaskenta**, zgodność sum dla **Ehdokasasettajat** i sumy okręgów. Plik `official-summary-2023.csv` utrwala wartości z niezależnych od importu stron HTML **Ehdokasasettajat**, `tulos_kokomaa.html` oraz `vptulos_01.html`–`vptulos_13.html` z tego samego serwisu. Test porównuje z nimi głosy ważne i nieważne według trybu, karty ogółem i mandaty. Sprawdza też wyniki **Kansallinen Kokoomus** w kraju i **För Åland, gemensam lista** w okręgu. [Archiwa XML i sumy SHA-256](https://tulospalvelu.vaalit.fi/EKV-2023/fi/ladattavat_tiedostot.html)

Przykładowy odczyt danych okręgu w PHP z głównego katalogu repozytorium

```php
require 'LimeControlElectionPolls/src/Countries/FI/Parliamentary2023Catalog.php';

$aland = \LimeControlElectionPolls\Countries\FI\Parliamentary2023Catalog::area('V:05');
echo $aland['valid_votes']['total'], PHP_EOL;
```
