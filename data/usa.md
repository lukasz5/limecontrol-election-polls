# Archiwum USA

W planerze wybierz **Stany Zjednoczone** przy tworzeniu kampanii. Archiwum wyborów prezydenckich z 5 listopada 2024 r. udostępnia wynik krajowy oraz wyniki 50 stanów i Dystryktu Kolumbii. Wybierz Maine, aby zobaczyć stan, w którym głosy elektorskie podzieliły się 3 do 1.

Pierwszy cykl obejmuje wybory powszechne na prezydenta USA. Archiwum zawiera wszystkie 24 kolumny kandydatów z arkusza zbiorczego i obie dodatkowe kategorie FEC. Wiersze głosów elektorskich pochodzą z arkusza i są prezentowane osobno. Udziały głosów powszechnych są liczone w obrębie wybranego obszaru, z uwzględnieniem kategorii pozostałych głosów na dopisane osoby oraz opcji „Żaden z tych kandydatów” wykazanej w Nevadzie. Nazwiska większości kandydatów mają pisownię z nagłówków arkusza.

Federal Election Commission wydała zestawienie 16 stycznia 2025 r. Głosy powszechne pochodzą ze stanowych biur wyborczych, a elektorskie z certyfikatów głosowania zebranych przez National Archives and Records Administration. [Oficjalny arkusz FEC (XLSX)](https://www.fec.gov/documents/5645/2024presgeresults.xlsx) · [Publikacja FEC (PDF)](https://www.fec.gov/documents/5644/2024presgeresults.pdf)

## Odtworzenie danych

Zapisz arkusz lokalnie i uruchom z katalogu źródeł wtyczki:

```sh
python3 scripts/import-fec-president-2024.py local-data/2024presgeresults.xlsx LimeControlElectionPolls/data/us/president-2024.json
php tests/us_archive.php
```

Importer sprawdza SHA-256 arkusza, pokrycie wszystkich jurysdykcji, sumy głosów w każdym wierszu oraz zgodność każdej kolumny z krajowym wierszem FEC. Zainstalowana wtyczka korzysta z gotowego JSON i działa bez dostępu do sieci.
