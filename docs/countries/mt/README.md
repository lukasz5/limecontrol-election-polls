# Malta · Elezzjoni Ġenerali 2022

Moduł MT obejmuje wybory do Kamra tad-Deputati z 26 marca 2022 r. Dane Kummissjoni Elettorali mają dwa poziomy. `MT` zawiera podsumowanie dla Malty, a `MT-D01`–`MT-D13` identyfikują 13 okręgów (Distretti Elettorali). Kody okręgów są identyfikatorami modułu. [Oficjalne wyniki wyborów](https://electoral.gov.mt/ElectionResults/General?v=null&year=248)

Zestaw obejmuje Votanti Reġistrati, Voti Mitfugħa, Voti Validi, Voti Invalidi oraz L-Ewwel Preferenza. W systemie STV pierwsza preferencja jest głosem na kandydata. Zestaw sumuje te głosy według afiliacji kandydatów, z zachowaniem osobnej kategorii Indipendenti. Udział pierwszych preferencji można obliczyć względem Voti Validi. Zestaw kończy się na pierwszym liczeniu. Rozkład mandatów i transfery w kolejnych liczeniach mają odrębne źródła w raporcie i na kartach wyników. [Komunikat Kummissjoni Elettorali z 28 marca 2022 r.](https://electoral.gov.mt/pr2-28-03-22-mt)

## Źródło danych wejściowych

[2022-districts.csv](../../../scripts/countries/mt/2022-districts.csv) to transkrypcja liczb z dwóch tabel raportu Kummissjoni Elettorali. Każdy wiersz odpowiada jednemu okręgowi. Wartości wpisano jako liczby całkowite bez separatorów tysięcy. [Raport Elezzjoni Ġenerali 2022](https://electoral.gov.mt/Media/Default/Documents/GEElectionReport/GE_Election_Report.pdf)

| Tabela raportu | Kolumny CSV |
| --- | --- |
| Tabella Nru 8, s. 74 | `district`, `registered_voters`, `votes_cast`, `invalid_votes` |
| Tabella Nru 11, s. 77 | `valid_votes`, `ABBA`, `AD+PD`, `PL`, `PN`, `Volt`, `IND` |

W tekstowym odczycie Tabella Nru 11 brakuje kolumny Partit Popolari. Komunikat krajowy wymienia ją jako siódmą kategorię i podaje 1 533 głosy. Import wylicza `PP` dla każdego okręgu, odejmując sumę sześciu dostępnych kategorii od Voti Validi. Pole `district_first_preference_derivations` oznacza tę metodę w JSON. Karty okręgów 1 i 11 pozwalają sprawdzić wyliczenie niezależnie przez dodanie pierwszych preferencji kandydatów Partit Popolari. [Komunikat krajowy](https://electoral.gov.mt/pr2-28-03-22-mt) · [Okręg 1](https://electoral.gov.mt/ElectionResults/General?v=null&year=248) · [Okręg 11](https://electoral.gov.mt/ElectionResults/General?v=887&year=248)

Przegląd wyników Kummissjoni Elettorali podaje wyniki kandydatów według okręgów. Raport opisuje także miejscowości i miejsca głosowania, lecz wykorzystane tabele wyników nie przypisują im pierwszych preferencji. Pokrycie modułu kończy się na okręgach. [Raport, Tabelli Nru 1, 7, 8 i 11](https://electoral.gov.mt/Media/Default/Documents/GEElectionReport/GE_Election_Report.pdf)

## Odtworzenie i test

Uruchom poniższe polecenia z katalogu głównego repozytorium wtyczki. Potrzebujesz PHP CLI 8.x. Import i test działają offline, w tym w kopii zawierającej wyłącznie katalogi MT.

```sh
(
  set -e
  result=$(mktemp)
  trap 'rm -f "$result"' EXIT
  php scripts/countries/mt/import-2022.php > "$result"
  diff -u LimeControlElectionPolls/data/countries/mt/general-election-2022.json "$result"
  php tests/countries/mt/general-election-2022.php
)
```

Import zapisuje wynik na standardowym wyjściu. Opcjonalna ścieżka jako pierwszy argument pozwala użyć własnej transkrypcji tabel. Test porównuje wygenerowane dane z dołączonym JSON, z niezależnymi sumami krajowymi i z kartami okręgów 1 i 11. Kod jest dostępny jako samodzielny [importer PHP](../../../LimeControlElectionPolls/src/Countries/MT/GeneralElection2022.php).
