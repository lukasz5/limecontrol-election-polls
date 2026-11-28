# Budowa i sprawdzenie wydania 0.11.0

Polecenia uruchamiaj z katalogu głównego rozpakowanych źródeł lub klonu. Użytkownik LimeSurvey może pobrać gotowy plik `LimeControlElectionPolls-0.11.0.zip` z wydania i wgrać go w menedżerze wtyczek. [Instrukcja instalacji i pracy z przykładem](README.md)

## Odtworzenie archiwum

Do zbudowania ZIP z dostarczonych plików wystarczy Python 3.12. Opcjonalna regeneracja obu formularzy wymaga Node 20 lub nowszego. Generator znajduje się w tym repozytorium.

```sh
node scripts/examples.mjs
python3 scripts/package.py
python3 - <<'PY'
import hashlib, json
from pathlib import Path
q = json.loads(Path("tests/qualification.json").read_text())
archive = Path("dist") / q["package"]
with archive.open("rb") as f:
    actual = hashlib.file_digest(f, "sha256").hexdigest()
print(actual, archive)
if actual != q["sha256"]:
    raise SystemExit("Suma różni się od zakwalifikowanego wydania")
PY
```

Wynikiem są ZIP i `dist/SHA256SUMS`. Porównaj sumę instalatora z [raportem kwalifikacji](tests/qualification.json). Kompresory w różnych środowiskach mogą wygenerować inny strumień DEFLATE. Główny README wchodzi do archiwum.

## Dane wejściowe

Gotowe, wersjonowane katalogi danych używane przez wtyczkę i testy są w `LimeControlElectionPolls/data/`. Zawierają publiczne zestawienia wyborcze oraz wyniki symulacji. Dwa przykładowe formularze LSS zawierają fikcyjne listy. Budowa paczki i testy jednostkowe czytają te pliki bez dostępu do sieci.

Przy ponownym imporcie pliki źródłowe KBW można przechowywać w pomijanym przez Git katalogu `local-data/`. Parametry `--protocols`, `--reference` oraz dla 2024 r. `--candidates` programu `scripts/import-pkw.py` przyjmują ścieżki do pobranych archiwów. Parametr `--output` pozwala zapisać nowy zestaw w osobnym katalogu. Parametr `--retrieved-on` ustala datę wpisywaną do metadanych. Źródła, sumy i polecenia rządzące importem dla poszczególnych wyborów podano w dokumentacji. [Sejmiki](data/README.md) · [Rady](data/councils.md) · [Wójtowie, burmistrzowie i prezydenci miast](data/mayors.md) · [Wielkości historycznych obwodów](docs/exit-frame-sizes.md)

## Testy PHP i sprawdzenie symulacji

Rozpakuj lokalnie dystrybucję LimeSurvey CE 6.17.19 lub 7.11.0 zawierającą katalog `vendor/`. Podaj pełną ścieżkę do jej pliku `yii.php`. Poniższe polecenia wymagają PHP CLI z rozszerzeniami DOM, mbstring i PDO SQLite. Środowisko kwalifikacji używa PHP 8.3.28.

```sh
yii="/pełna/ścieżka/do/limesurvey/vendor/yiisoft/yii/framework/yii.php"
(
    set -e
    test -f "$yii"
    for testcase in tests/*.php; do php "$testcase" "$yii"; done
    python3 scripts/check-adaptive.py
)
```

Dodatkowo uruchom testy źródeł poleceniem <code>find tests/countries -name '*.php' -exec php {} \;</code>. Polecenie powyżej uruchamia testy PHP, w tym zapisy kampanii i tras z użyciem Yii oraz tymczasowej bazy SQLite. Skrypt Pythona sprawdza zapisane porównania planów exit poll za lata 2018 i 2024. Instrukcje odtworzenia samych symulacji znajdują się w [opisie kroku zależnego od wielkości obwodu](docs/adaptive-step.md).

## Test w przeglądarce na osobnej instalacji

Uruchomienie wymaga systemu z katalogiem `/tmp`, Pythona 3.12+, PHP z rozszerzeniami dla wybranej wersji LimeSurvey (w tym PDO MySQL), MariaDB z poleceniami `mariadb-install-db`, `mariadbd` i `mariadb`, Node oraz Playwright i Chromium. Użyj gotowego ZIP w `dist/` zbudowanego wcześniej. Przekaż w argumencie osobne archiwum dystrybucji LimeSurvey CE. Akceptowane są dokładne rewizje [6.17.19](https://codeload.github.com/LimeSurvey/LimeSurvey/tar.gz/a4a39361bd5ca1afefb85b4726d9d179ae4bad7c) oraz [7.11.0](https://download.limesurvey.org/latest-master/limesurvey7.11.0+261116.zip), sprawdzane po SHA-256 przez [skrypt integracyjny](tests/integration/run.py).

```sh
npm install --prefix tests/integration --no-save --package-lock=false playwright@1.56.1
tests/integration/node_modules/.bin/playwright install chromium
LCEP_TEST_GEO_LEVEL=gmina python3 tests/integration/run.py /pełna/ścieżka/do/limesurvey7.11.0+261116.zip --php /pełna/ścieżka/do/php
```

Skrypt sam rozpakowuje LimeSurvey w katalogu tymczasowym, zakłada osobną bazę, tworzy syntetycznych użytkowników i odpowiedzi oraz uruchamia serwer na pętli zwrotnej. Można wskazać istniejącą instalację modułu Playwright zmienną `PLAYWRIGHT` i program Chromium zmienną `CHROMIUM`.

Do **testu aktualizacji z 0.10.0** pobierz instalator poprzedniego wydania do `dist/LimeControlElectionPolls-0.10.0.zip`. Jego SHA-256 to `c87ae0f3cc9720476cbb8b32906dc6d05d1e05cdfa67253982be57dda72ca67c`. Uruchom `LCEP_TEST_UPGRADE_FROM=0.10.0 python3 tests/integration/run.py /pełna/ścieżka/do/archiwum-CE --php /pełna/ścieżka/do/php`. Scenariusz czystej instalacji rozpoczyna się bez ankiet. Komitet tworzy kampanię, zadania, budżet i trasę, a po udostępnieniu planera następuje import i podłączenie dwóch przykładowych ankiet. [Wydanie 0.10.0](https://github.com/lukasz5/limecontrol-election-polls/releases/tag/v0.10.0) · [Kwalifikacja poprzedniej paczki](tests/qualification-0.10.0.json)

## Pochodzenie zależności

Wtyczka LimeControlElectionPolls jest udostępniona na GPL-2.0-or-later. Plik `config.xml` określa wariant licencji, a główny plik `LICENSE` zawiera jej tekst. W wydaniu 0.7.0 we wstępie do `LICENSE.txt` pozostała nazwa Menu & Orders. Historyczna kopia w `scripts/release-inputs/0.7.0/` pozwala odtworzyć oryginalne bajty tego wydania.

Kod wtyczki oraz lokalne funkcje pomocnicze Playwright w `tests/integration/common.cjs`, wydzielone z testów LimeControl Menu Orders, są objęte [GPL-2.0-or-later](LICENSE). Generator `scripts/lib/lss.mjs` pochodzi z biblioteki szablonów LimeControl na [CC0 1.0](scripts/lib/LICENSE-CC0.txt). Arkusze stylów zawierają komponenty daisyUI z [licencją MIT](LimeControlElectionPolls/assets/daisyUI-LICENSE.txt).
