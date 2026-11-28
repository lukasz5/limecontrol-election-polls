# Österreich · Nationalratswahl 2024

Moduł `AT` zawiera ostateczne wyniki głosowania z 29 września 2024 r., ustalone przez **Bundeswahlbehörde** 16 października 2024 r. Importer odczytuje oficjalny arkusz **Bundesministerium für Inneres**. Test porównuje wynik krajowy z liczbami w rozdziale A obwieszczenia (GZ 2024-0.736.978) i sprawdza frekwencję opublikowaną w podsumowaniu BMI. [Obwieszczenie Bundeswahlbehörde](https://www.bmi.gv.at/412/nationalratswahlen/nationalratswahl_2024/files/verlautbarung_der_bundeswahlbehoerde_16102024_bf.pdf) · [Podsumowanie i arkusz BMI](https://www.bmi.gv.at/412/nationalratswahlen/nationalratswahl_2024/)

## Zakres danych

- `Bundesgebiet` (Österreich), wszystkie 9 `Landeswahlkreise` i wszystkie 39 `Regionalwahlkreise`. Identyfikatory `GKZ` i nazwy pochodzą z arkusza, np. `G00000` to Österreich, `G10000` to Burgenland, a `G1A000` to Burgenland Nord. [Podział wyborczy BMI](https://www.bmi.gv.at/412/nationalratswahlen/)
- `Wahlberechtigte`, `Abgegebene Stimmen`, `Ungültige Stimmen`, `Gültige Stimmen` oraz głosy według list. `null` zachowuje puste pole w kolumnie głosów, np. MFG w Burgenland. Liczba `0` zachowuje jawnie opublikowane zero. `KEINE` jest skrótem listy „Keine von denen”, której głosy wchodzą do `Gültige Stimmen`. [Wyniki Burgenland](https://www.bundeswahlen.gv.at/2024/nr/1.html) · [Podsumowanie BMI](https://www.bmi.gv.at/412/nationalratswahlen/nationalratswahl_2024/)
- Wynik każdego `Landeswahlkreis` obejmuje sumę jego `Regionalwahlkreise` oraz odpowiednią pozycję `Wahlkarten` z arkusza. Przykładowo `Wahlkarten - Burgenland` (`G10099`) zawiera 41 `Ungültige Stimmen`. Są to pozycje rozliczeniowe zapisane w `landeswahlkreis_wahlkarten`. Oficjalne wiersze okręgów już uwzględniają przypisane im głosy z `Wahlkarten`. [Arkusz wyników BMI](https://www.bmi.gv.at/412/nationalratswahlen/nationalratswahl_2024/files/endgueltiges_ergebnis_beschluss_bundeswahlbehoerde_16102024.xlsx)

BMI udostępnia w arkuszu również `Gemeindeergebnisse`. Ten pierwszy import obejmuje wyłącznie trzy poziomy okręgów wyborczych. Wyniki `Stimmbezirke` i `Gemeinden`, `Vorzugsstimmen` i `Mandate` są poza jego zakresem. PHP udostępnia katalog tylko do odczytu. W planerze wybierz Austrię przy zakładaniu kampanii, aby korzystać z tego katalogu.

## Odtworzenie

Z katalogu głównego kopii AT uruchom test gotowego zbioru. Wystarczy PHP CLI, bez instancji LimeSurvey i dostępu do sieci.

```sh
php tests/countries/at/nationalratswahl-2024.php
```

Do odtworzenia potrzebujesz `curl` i Pythona 3 ze standardową biblioteką. Importer weryfikuje SHA-256 pobranego XLSX i zgodność sum we wszystkich okręgach. Poniższe polecenia generują plik tymczasowy i porównują go z wersjonowanym JSON.

```sh
(
    set -eu
    workdir=$(mktemp -d)
    trap 'rm -rf "$workdir"' EXIT
    curl -fL 'https://www.bmi.gv.at/412/nationalratswahlen/nationalratswahl_2024/files/endgueltiges_ergebnis_beschluss_bundeswahlbehoerde_16102024.xlsx' \
        -o "$workdir/bmi.xlsx"
    python3 scripts/countries/at/import-nationalratswahl-2024.py "$workdir/bmi.xlsx" > "$workdir/results.json"
    cmp "$workdir/results.json" LimeControlElectionPolls/data/countries/at/nationalratswahl-2024.json
    php tests/countries/at/nationalratswahl-2024.php
)
```

## Odczyt w PHP

```php
require_once 'LimeControlElectionPolls/src/Countries/AT/NationalratswahlCatalog.php';

$austria = LcepAtNationalratswahlCatalog::area();
$burgenland = LcepAtNationalratswahlCatalog::area('G10000');
$regionalwahlkreise = LcepAtNationalratswahlCatalog::children('G10000');
$wahlkarten = LcepAtNationalratswahlCatalog::dataset()['landeswahlkreis_wahlkarten']['G10099'];
```
