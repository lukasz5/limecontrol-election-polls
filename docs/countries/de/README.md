# Niemcy · Bundestagswahl 2025

Adapter DE importuje oficjalne wyniki wyborów do 21. Deutscher Bundestag z 23 lutego 2025 r. Bundeswahlausschuss ustalił ostateczny wynik 14 marca 2025 r. Źródłem jest `kerg2.csv` opublikowany przez Die Bundeswahlleiterin. Użyta wersja ma status **Endgültig** i oznaczenie `Stand: 14.03.2025 10:50`. [Komunikat o ostatecznym wyniku](https://www.bundeswahlleiterin.de/info/presse/mitteilungen/bundestagswahl-2025/29_25_endgueltiges-ergebnis.html) · [Opis formatu kerg2.csv](https://www.bundeswahlleiterin.de/dam/jcr/8cd89641-9121-4652-84bb-d1c914da90ed/btw25_dsb_kerg2.pdf)

## Zakres danych

[Wynik JSON](../../../LimeControlElectionPolls/data/countries/de/bundestagswahl-2025.json) obejmuje **Bund** (Bundesgebiet), wszystkie 16 **Länder** i 299 **Wahlkreise**. Klucze obszarów zachowują wiodące zera, np. `Bund:99` → `Land:01` (Schleswig-Holstein) → `Wahlkreis:001` (Flensburg – Schleswig). Pole `parent` wskazuje klucz jednostki nadrzędnej. Każdy wpis zawiera oficjalne liczby `Wahlberechtigte`, `Wählende` oraz liczby ważnych i nieważnych głosów osobno dla `Erststimmen` i `Zweitstimmen`.

Pole `votes` przechowuje opublikowane liczby według rodzaju głosu, typu grupy (`Partei` lub `Einzelbewerber/Wählergruppe`) i jej oficjalnej krótkiej nazwy. Brak wartości w `Anzahl` oznacza pominięcie danego wpisu. Opublikowane zero trafia do JSON jako liczba. W tabelach HTML zbiorcza pozycja `Übrige` obejmuje m.in. aktualne wyniki innych Kreiswahlvorschläge. W CSV ta liczba znajduje się w grupie `Einzelbewerber/Wählergruppe`, a wiersze systemowe nazwane `Übrige` zawierają dane porównawcze za 2021 r.

Federalny plik `kerg2.csv` kończy się na szczeblu Wahlkreis. Die Bundeswahlleiterin publikuje wyniki dla Wahlbezirke oraz kreisfreie Städte i Landkreise w oddzielnych zestawieniach. Ten import obejmuje bieżące liczby głosów z `kerg2.csv`. Mandaty, `Gewählt` i dane porównawcze z 2021 r. pozostają poza jego zakresem. [Federalne Open Data](https://www.bundeswahlleiterin.de/bundestagswahlen/2025/ergebnisse/opendata.html) · [Wahlbezirksstatistik](https://www.bundeswahlleiterin.de/bundestagswahlen/2025/ergebnisse/weitere-ergebnisse.html)

## Odtworzenie

Polecenia uruchom z katalogu głównego repozytorium. Import wymaga PHP CLI 8.0 lub nowszego. Plik źródłowy ma format CSV z separatorem średnikowym i kodowaniem UTF-8 z BOM. Dane pochodzą od Die Bundeswahlleiterin, Wiesbaden 2025, i są udostępnione na warunkach [Datenlizenz Deutschland – Namensnennung – Version 2.0](https://www.govdata.de/dl-de/by-2-0). JSON stanowi przekształcenie formatu i wybór kolumn z oficjalnego CSV.

```sh
set -e
work_dir="$(mktemp -d)"
curl --fail --location --silent --show-error \
  https://www.bundeswahlleiterin.de/bundestagswahlen/2025/ergebnisse/opendata/btw25/csv/kerg2.csv \
  --output "$work_dir/kerg2.csv"
(
  cd "$work_dir"
  printf '%s  %s\n' c68b097e37da16b13a21c0b21871a7e06b1fd8d6c32e01a415d434becf761288 kerg2.csv |
    shasum -a 256 -c -
)
php scripts/countries/de/import-bundestagswahl-2025.php "$work_dir/kerg2.csv" \
  > "$work_dir/bundestagswahl-2025.json"
cmp "$work_dir/bundestagswahl-2025.json" LimeControlElectionPolls/data/countries/de/bundestagswahl-2025.json
php tests/countries/de/bundestagswahl-2025.php "$work_dir/kerg2.csv"
```

Import sprawdza kompletność obszarów, sumy ważnych i nieważnych głosów oraz ich zgodność między szczeblami. Test można uruchomić bez sieci poleceniem `php tests/countries/de/bundestagswahl-2025.php`. Sprawdza liczby uprawnionych, głosujących, głosy ważne i nieważne oraz wybrane wyniki partii w trzech niezależnie przepisanych oficjalnych tabelach. Podanie ścieżki do CSV dodaje porównanie całego ponownego importu. [Bund](https://bundeswahlleiterin.de/bundestagswahlen/2025/ergebnisse/bund-99.html) · [Land Schleswig-Holstein](https://bundeswahlleiterin.de/bundestagswahlen/2025/ergebnisse/bund-99/land-1.html) · [Wahlkreis Flensburg – Schleswig](https://bundeswahlleiterin.de/bundestagswahlen/2025/ergebnisse/bund-99/land-1/wahlkreis-1.html)
