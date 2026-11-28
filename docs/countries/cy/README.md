# Cypr (CY) · Προεδρικές Εκλογές 2023

Przykład obejmuje wybory prezydenckie Republiki Cypryjskiej z 5 i 12 lutego 2023 r. Dane pochodzą z raportów TXT opublikowanych przez Υπουργείο Εσωτερικών. Z raportów wyodrębniono agregaty i zapisano liczby jako wartości całkowite w JSON. Nazwy obszarów i kandydatów zachowano w brzmieniu z raportów. Oba zbiory źródłowe udostępniono na licencji [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). [Α΄ Γύρος](https://www.data.gov.cy/index.php/el/dataset/1214), [Β΄ Γύρος](https://www.data.gov.cy/el/dataset/episima-apotelesmata-proedrikon-eklogon-2023-b-gyros).

## Zakres danych

Dla każdej tury dostępny jest wynik ogólnokrajowy `ΠΑΓΚΥΠΡΙΑ` i wyniki pięciu okręgów raportowania `Εκλογικές Περιφέρειες`.

| Kod modułu | Nazwa w raporcie | Poziom |
| --- | --- | --- |
| `CY` | ΠΑΓΚΥΠΡΙΑ | kraj |
| `CY:lefkosia` | ΛΕΥΚΩΣΙΑ | okręg |
| `CY:ammochostos` | ΑΜΜΟΧΩΣΤΟΣ | okręg |
| `CY:larnaka` | ΛΑΡΝΑΚΑ | okręg |
| `CY:lemesos` | ΛΕΜΕΣΟΣ | okręg |
| `CY:pafos` | ΠΑΦΟΣ | okręg |
| `CY:abroad` | ΕΞΩΤΕΡΙΚΟ | głosowanie zagraniczne |

`ΕΞΩΤΕΡΙΚΟ` wchodzi do sumy krajowej. Raporty prezydenckie z 2023 r. nie podają odrębnego agregatu `ΚΕΡΥΝΕΙΑ`. Moduł odwzorowuje podział tych raportów. Portal publikuje też dane niższych szczebli, m.in. dla `Δήμοι και Κοινότητες` oraz `Εκλογικά Κέντρα`. Przykład kończy się na agregatach z tabeli.

JSON zachowuje lokalne etykiety `Εγγεγραμμένοι` (zarejestrowani), `Ψήφισαν` (głosujący), `Αποχή` (absencja), `Έγκυρα` (ważne), `Άκυρα` (nieważne), `Λευκά` (puste) i `Εκλογικά κέντρα` (punkty głosowania). Raport liczy `Άκυρα` i `Λευκά` jako dwie osobne pozycje. Suma obu pozycji i `Έγκυρα` daje `Ψήφισαν`. Suma głosów na kandydatów daje `Έγκυρα`.

## Odtworzenie i test

W katalogu głównym kopii repozytorium uruchom poniższe polecenia. Python 3 korzysta z biblioteki standardowej. Pobranie raportów wymaga dostępu do internetu. Test PHP korzysta z dołączonego JSON i można uruchomić go osobno bez sieci.

```sh
set -e
cy_tmp=$(mktemp -d)
curl -fsSL https://www.data.gov.cy/sites/default/files/results_0.txt -o "$cy_tmp/round-1.txt"
curl -fsSL https://www.data.gov.cy/sites/default/files/results_1.txt -o "$cy_tmp/round-2.txt"

python3 scripts/countries/cy/import_presidential_2023.py \
  "$cy_tmp/round-1.txt" "$cy_tmp/round-2.txt" > "$cy_tmp/presidential-2023.json"
cmp "$cy_tmp/presidential-2023.json" LimeControlElectionPolls/data/countries/cy/presidential-2023.json
php tests/countries/cy/presidential_2023.php
```

Każda tura w JSON ma adres raportu i skrót SHA-256 pobranego pliku. `cmp` sprawdza odtworzenie danych bajt po bajcie. Test PHP porównuje wartości krajowe z oficjalnymi podsumowaniami Κεντρική Υπηρεσία Εκλογών, sprawdza wybrane wyniki dla ΛΕΥΚΩΣΙΑ oraz uzgadnia sumy wszystkich obszarów z wynikiem krajowym w obu turach. [Podsumowanie Α΄ Γύρος](https://results.elections.moi.gov.cy/english/presidential_elections_2023_154/islandwide), [Podsumowanie Β΄ Γύρος](https://results.elections.moi.gov.cy/greek/presidential_runoff_elections_2023_157/islandwide).

Adapter PHP zwraca dane całego cyklu przez `LcepCyPresidentialCatalog::election()` lub pojedynczy agregat przez `LcepCyPresidentialCatalog::area()`. Moduł działa samodzielnie z lokalnym plikiem danych.

```sh
php -r 'require "LimeControlElectionPolls/src/Countries/CY/PresidentialCatalog.php"; print_r(LcepCyPresidentialCatalog::area(2, "CY:lefkosia"));'
```
