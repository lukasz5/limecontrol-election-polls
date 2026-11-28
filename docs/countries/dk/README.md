# Danmark · Folketingsvalg 1. november 2022

Przykład zawiera końcowe wyniki liczenia (*Fintællingsresultat*) opublikowane przez Danmarks Statistik. Obejmuje Danię właściwą („Hele landet”), trzy *landsdele* i wszystkie dziesięć *storkredse*. Færøerne i Grønland mają osobne wyniki w rozdziałach 4 i 5 publikacji. Danmarks Statistik publikuje też dane dla *opstillingskredse* i *afstemningsområder*. Import kończy się na *storkredse* i obejmuje sumy głosów bez rozbicia na kandydatów. [Wyniki i podział terytorialny](https://www.dst.dk/valg/Valg1968094/valgopg/valgopg.htm) · [Publikacja Danmarks Statistik](https://www.dst.dk/da/Statistik/udgivelser/VisPub?pid=1532)

W pliku JSON klucze `areas_by_dst_id` odpowiadają identyfikatorom obszarów z indeksu XML. Klucz `0` oznacza „Hele landet”, a `parent_dst_id` prowadzi do obszaru nadrzędnego. `votes` zawiera liczbę ważnych głosów według liter partii oraz zbiorczą kategorię „Uden for partierne” (w XML „Uden for partier”). `totals` zawiera m.in. „Blanke stemmer” i „Andre ugyldige stemmer”. [Resultater – Hele landet](https://www.dst.dk/valg/Valg1968094/valgopg/valgopgHL.htm)

## Odtworzenie i sprawdzenie

Uruchom polecenia z katalogu głównego repozytorium. Import wymaga PHP CLI z rozszerzeniem SimpleXML. Pobieranie wymaga `curl`. Import przyjmuje lokalne pliki końcowego liczenia i zapisuje JSON na standardowe wyjście.

```sh
(
    set -eu
    dst_input=$(mktemp -d)
    trap 'rm -r "$dst_input"' EXIT
    dst_source=https://www.dst.dk/valg/Valg1968094/xml
    for file in fintal.xml fintal_0.xml fintal_7.xml fintal_8.xml fintal_9.xml \
        fintal_10.xml fintal_11.xml fintal_12.xml fintal_13.xml fintal_14.xml \
        fintal_15.xml fintal_16.xml fintal_17.xml fintal_18.xml fintal_19.xml; do
        curl -fsSL "$dst_source/$file" -o "$dst_input/$file"
    done
    php scripts/countries/dk/import.php "$dst_input" > "$dst_input/result.json"
    php tests/countries/dk/folketingsvalg-2022.php "$dst_input/result.json"
    cmp "$dst_input/result.json" LimeControlElectionPolls/data/countries/dk/folketingsvalg-2022.json
)
```

Test przykładowego pliku działa offline. Uruchom `php tests/countries/dk/folketingsvalg-2022.php`. Test porównuje wszystkie krajowe wyniki partii i głosy na kandydatów spoza partii z „Resultater – Hele landet”. Dla 14 obszarów sprawdza liczbę uprawnionych i sumy głosów z tabeli 63 (s. 74–75). Import dodatkowo uzgadnia każdą kategorię głosów w hierarchii. [Wynik krajowy](https://www.dst.dk/valg/Valg1968094/valgopg/valgopgHL.htm) · [Oficjalna publikacja z tabelą 63](https://www.dst.dk/Site/Dst/Udgivelser/GetPubFile.aspx?id=54034&sid=ftvalg2022) · [Dokumentacja XML](https://www.dst.dk/valg/xml.htm)
