# Węgry. Európai parlamenti képviselők választása 2024

Moduł HU obejmuje wybory z 9 czerwca 2024 r. Wynik ustaliła **Nemzeti Választási Bizottság** uchwałą 398/2024. Dane opublikowała **Nemzeti Választási Iroda**. [Országos eredmény jegyzőkönyv](https://valtor.valasztas.hu/valtort/jsp/orszjkv.jsp?EA=44&W=11) · [Orzeczenie Kúria w sprawie wyniku](https://kuria-birosag.hu/hu/valhat/kvkiii3913520242-szamu-hatarozat)

Katalog obejmuje kraj oraz pierwszy szczebel podziału terytorialnego, czyli 19 jednostek `vármegye` i `BUDAPEST főváros`. Każdy obszar zawiera liczbę kart ważnych (`Érvényes szavazólapok`), nieważnych (`Érvénytelen szavazólapok`) i ważne głosy na każdą z 11 list (`Listára leadott érvényes szavazatok`). Mandaty mają zakres krajowy. Publikacja NVI schodzi także do poziomu `település` i `szavazókör`. Import kończy się na zestawieniu `főváros/vármegye`. [Wyszukiwarka NVI](https://vtr.valasztas.hu/ep2024/valasztopolgaroknak/varmegyek-telepulesek) · [TOLNA vármegye](https://vtr.valasztas.hu/ep2024/valasztopolgaroknak/varmegyek-telepulesek/varmegyek/17?tab=results)

Wynik krajowy obejmuje 4 492 190 ważnych kart w obszarach krajowych, 18 422 w `Külképviseleti szavazás` i 59 008 w `Levélben szavazás`. Dwa ostatnie zestawienia wchodzą do sumy krajowej jako kanały głosowania bez przypisania do jednostek terytorialnych. Liczba ważnych kart jest mianownikiem udziału głosów na listę w danym zestawieniu. [Külképviseletek jegyzőkönyve](https://valtor.valasztas.hu/valtort/jsp/szavjkv.jsp?EA=44&MAZ=99&SORSZ=001&TAZ=999&W=11) · [Levélben szavazás eredménye](https://valtor.valasztas.hu/valtort/jsp/orszjkv.jsp?EA=44&W=38)

Identyfikatory `HU-NVI-01`–`HU-NVI-20` zawierają kod `maz` NVI. Klucz listy to pozycja `szavlap_sorsz` w plikach NVI dla tych wyborów. Archiwalny protokół HTML pokazuje pozycje 10–12 przy TISZA, MKKP i Mi Hazánk, podczas gdy pliki NVI używają dla nich 9–11. Test przypisuje wartości z protokołu według nazw list. Import zapisuje wyłącznie wyniki zbiorcze, nazwy list i obszarów oraz metadane źródeł. Gotowy JSON zawiera adres i SHA-256 każdego wejścia. [Archiwalny protokół HTML](https://valtor.valasztas.hu/valtort/jsp/orszjkv.jsp?EA=44&W=11) · [Wyniki JSON NVI](https://vtr.valasztas.hu/ep2024/data/06201531/szavossz/ListasJkv.json)

## Odtworzenie

Uruchom polecenia z katalogu głównego repozytorium. Import i test używają PHP CLI 7.4 lub nowszego. Test gotowego przykładu działa lokalnie bez pobierania źródeł.

```sh
php tests/countries/hu/ep2024.php
```

Pełne odtworzenie pobiera pięć plików z wersji NVI `06091753` i `06201531`, uruchamia test na świeżych danych i porównuje wygenerowany JSON bajt w bajt z przykładem.

```sh
(
    set -eu
    src=$(mktemp -d)
    base=https://vtr.valasztas.hu/ep2024/data
    for name in ListasJkv KuviJkv LevelJkv; do
        curl -fsS --max-time 30 "$base/06201531/szavossz/$name.json" -o "$src/$name.json"
    done
    for name in Megyek euListakEsJeloltek; do
        curl -fsS --max-time 30 "$base/06091753/ver/$name.json" -o "$src/$name.json"
    done
    php scripts/countries/hu/import-ep2024.php "$src" > "$src/ep2024.json"
    php tests/countries/hu/ep2024.php "$src"
    cmp "$src/ep2024.json" LimeControlElectionPolls/data/countries/hu/ep2024.json
)
```

Oczekiwany wynik to 4 569 620 ważnych kart, 65 949 nieważnych kart i 21 mandatów. Test sprawdza również krajowy wynik każdej listy, sumowanie głosów z 20 obszarów i 2 kanałów oraz zestawienie dla `TOLNA vármegye`.
