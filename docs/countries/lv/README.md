# Łotwa (LV) · 14. Saeimas vēlēšanas

Moduł importuje zatwierdzone wyniki wyborów parlamentarnych z 1 października 2022 r. Obejmuje **Latvija** i pięć okręgów (*vēlēšanu apgabali*) – Rīga, Vidzeme, Latgale, Kurzeme i Zemgale. Dla każdego obszaru zapisuje liczbę uprawnionych (*Balsstiesīgie*), głosujących (*Nobalsojuši*), ważnych kopert (*Derīgās aploksnes*), ważnych kart (*Derīgās zīmes*) i wybranych deputowanych (*Ievēlētie deputāti*). Zawiera też ważne karty i mandaty dla każdej z 19 list (*Saraksti*). [Wyniki i podział na okręgi opublikowane przez Centrālā vēlēšanu komisija (CVK)](https://arhivs.cvk.lv/lv/14-saeimas-velesanu-rezultati/) · [Decyzja CVK nr 98 z 17 października 2022 r.](https://www.vestnesis.lv/op/2022/202.2)

W danych CVK grupa zagraniczna **Ārzemes** należy do okręgu **Rīga**. Głosy zagraniczne są już w wyniku Rīga oraz w wyniku kraju. Eksport CVK zawiera także niższy poziom, w tym wyniki według *vēlēšanu iecirkņi* (obwodów głosowania). Pierwszy import obejmuje poziomy `Type=0` (kraj) i `Type=1` (okręgi). Niższe poziomy oraz głosy na poszczególnych kandydatów pozostają poza zakresem tego modułu. [Dane otwarte CVK i licencja CC0 1.0](https://data.gov.lv/dati/dataset/14-saeimas-velesanas-sv2022) · [Podsumowanie wyborów CVK](https://arhivs.cvk.lv/lv/14-saeimas-velesanas/)

## Dane i uruchomienie testu

[Przykładowy plik JSON](../../../LimeControlElectionPolls/data/countries/lv/saeima-2022.json) zawiera sześć obszarów. `LV` oznacza kraj, a `LV:1` do `LV:5` to lokalne klucze utworzone z kodów okręgów CVK. Pole `source_id` zachowuje identyfikator w eksporcie CVK. Pozycje `list_results` łączą się z `lists` przez numer listy. Obiekt `labels_lv` przechowuje łotewskie etykiety.

Każdy wiersz listy zawiera liczbę kart i mandatów. Udział listy publikowany przez CVK ma w mianowniku wszystkie ważne koperty obszaru (`valid_envelopes`). Przykładowo dla Jaunā VIENOTĪBA wynik krajowy to 173 425 kart na 914 022 ważne koperty, czyli 18,97%. Łącznie oddano 903 639 ważnych kart. [Tabela wyników CVK](https://arhivs.cvk.lv/lv/14-saeimas-velesanu-rezultati/) · [Sprawozdanie CVK o wyborach](https://www.cvk.lv/lv/media/2400/download?attachment=)

W katalogu głównym repozytorium uruchom test na PHP CLI 8.1 lub nowszym. Test działa bez sieci i LimeSurvey. Porównuje plik JSON z wartościami z opublikowanych tabel CVK dla kraju i pięciu okręgów oraz z decyzją o mandatach. Sprawdza wyniki wszystkich list.

```sh
php tests/countries/lv/saeima-2022.php
```

## Ponowny import

Pobierz oficjalny `departmentresults.json`. Skrypt zapisuje wynik na standardowe wyjście. Poniższe polecenia importują dane do katalogu tymczasowego, sprawdzają zgodność z lokalnym przykładem i uruchamiają test także na pobranym wejściu.

```sh
(
    set -e
    lv_tmp=$(mktemp -d)
    curl -fLsS 'https://data.gov.lv/dati/dataset/b89db791-7f89-4969-87ac-0700b2f541a0/resource/76858736-6f50-4fdb-a495-d93b5c11dac9/download/departmentresults.json' \
        -o "$lv_tmp/departmentresults.json"
    (cd "$lv_tmp" && printf '%s\n' '43ea7028ab823458878e22d060f5bb63b77b5c61067527a58fbaf139c330bbf5  departmentresults.json' | shasum -a 256 -c -)
    php scripts/countries/lv/import-saeima-2022.php "$lv_tmp/departmentresults.json" > "$lv_tmp/saeima-2022.json"
    cmp "$lv_tmp/saeima-2022.json" LimeControlElectionPolls/data/countries/lv/saeima-2022.json
    php tests/countries/lv/saeima-2022.php "$lv_tmp/departmentresults.json"
)
```

Wybierz Łotwę przy zakładaniu kampanii. Planer pozwala odczytać wyniki kraju i pięciu okręgów.
