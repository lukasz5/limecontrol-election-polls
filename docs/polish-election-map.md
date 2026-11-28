# Granice okręgów sejmikowych w 2018 i 2024 roku

Każda warstwa przedstawia 85 okręgów do 16 sejmików. Skład okręgu pochodzi z protokołów PKW użytych w archiwum tej samej elekcji. Geometria jest sumą obszarów z odpowiedniego rocznego wydania Państwowego Rejestru Granic. Import sprawdza 379 powiatów i miast na prawach powiatu poza Warszawą oraz 18 jednostek ewidencyjnych odpowiadających dzielnicom Warszawy. Kody dzielnic w PRG kończą się oznaczeniem rodzaju jednostki `_8`. [Archiwum PRG, Główny Urząd Geodezji i Kartografii](https://www.geoportal.gov.pl/pl/dane/panstwowy-rejestr-granic-prg/) · [Metoda weryfikacji wyników PKW](../data/README.md)

Kluczem okręgu jest rok, kod województwa i numer okręgu. Przy zmianie roku zmienia się zarówno wynik, jak i granica. Przykładowo powiat miechowski w 2018 r. należał do okręgu nr 2 w Małopolsce, a w 2024 r. do okręgu nr 1. W Warszawie Śródmieście, Wola i Praga-Północ należały odpowiednio do okręgów nr 1, 2 i 3 w obu latach. Import wymaga pełnego uzgodnienia głosów każdego komitetu w każdym okręgu z sumą głosów ze składających się na niego jednostek. [PKW 2018](https://wybory2018.pkw.gov.pl/pl/geografia/120800) · [PKW 2024](https://samorzad2024.pkw.gov.pl/samorzad2024/pl/sejmik_wojewodztwa/okregi/120000)

Wartość na mapie to 100 razy liczba głosów na listę podzielona przez liczbę wszystkich głosów ważnych w tym okręgu. W okręgu, w którym komitet nie wystawiał listy, jego wynik jest niedostępny. Łącznie zestawiono 15 433 536 ważnych głosów w 2018 r. i 14 417 065 w 2024 r. Dla okręgu mazowieckiego nr 1 w 2024 r. KO otrzymała 131 121 z 261 250 głosów ważnych, czyli 50,19%. [Obwieszczenie 2018](https://eli.gov.pl/eli/DU/2018/2069/ogl) · [Obwieszczenie 2024](https://eli.gov.pl/eli/DU/2024/543/ogl)

## Odtworzenie danych

Pobierz roczne paczki z Geoportalu. Skrypt weryfikuje ich SHA-256 oraz sumy kontrolne terytorialnych plików PKW w repozytorium. Dla zobrazowania łączy jednostki w układzie metrycznym EPSG:2180, uzgadnia węzły z dokładnością 0,1 m i wypełnia szczeliny o szerokości do 1 m. Następnie upraszcza wspólne krawędzie metodą Visvalingama–Whyatta z tolerancją 120 m. Po transformacji i zaokrągleniu skrypt sprawdza poprawność topologii całego pokrycia. Zapis zawiera zewnętrzne pierścienie, wyspy i otwory w WGS84, w kolejności długość geograficzna, szerokość geograficzna. Kreska na mapie służy orientacji, szczególnie przy adresach blisko granicy. [PRG 2018, ZIP](https://opendata.geoportal.gov.pl/prg/granice_archiwalne/PRG_jednostki_administracyjne_2018.zip) · [PRG 2024, ZIP](https://opendata.geoportal.gov.pl/prg/granice_archiwalne/PRG_jednostki_administracyjne_2024.zip)

```sh
python3 -m venv /tmp/prg-import
/tmp/prg-import/bin/pip install shapely==2.2.0 pyproj==3.8.0 pyogrio==0.13.0
/tmp/prg-import/bin/python scripts/import-polish-election-maps.py 2018 /ścieżka/PRG_jednostki_administracyjne_2018.zip
/tmp/prg-import/bin/python scripts/import-polish-election-maps.py 2024 /ścieżka/PRG_jednostki_administracyjne_2024.zip
php tests/polish_election_map.php
```
