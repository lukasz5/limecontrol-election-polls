# Czechy (CZ) — Volba prezidenta republiky 2023

Moduł obejmuje obie tury wyborów prezydenckich z 13–14 i 27–28 stycznia 2023 r. Dane pochodzą z Český statistický úřad (ČSÚ) i uwzględniają przeliczenie zgodne z postanowieniem Nejvyšší správní soud Vol 100/2023 - 74. [Otevřená data ČSÚ](https://volby.gov.cz/opendata/prez2023nss/prez2023nss_opendata.htm)

Każda tura zawiera wynik dla Česká republika, 14 jednostek szczebla *kraj* z kodami `NUTS_KRAJ` z plików ČSÚ oraz zbiorczy wynik *Zahraničí*. Wynik krajowy zawiera głosy zagraniczne. Import odczytuje krajowe podsumowanie oraz węzły `CELKEM` dla krajów i zagranicy. Wyniki szczebli *okres*, *obec* i *volební okrsek* są dostępne u ČSÚ i wykraczają poza zakres tego modułu. [Zakres publikacji ČSÚ](https://volby.gov.cz/opendata/prez2023nss/prez2023nss_opendata.htm)

Pakiet zapisuje liczby bezwzględne, w tym *Platné hlasy*, *Vydané obálky* i *Odevzdané obálky*. Pole `candidate_votes` zawiera ważne głosy według oficjalnego numeru kandydata `PORADOVE_CISLO`. W drugiej turze występują wyłącznie kandydaci, którzy do niej przeszli. [Výsledek volby](https://volby.gov.cz/pls/prez2023nss/pe2?xjazyk=CZ)

## Odtworzenie

Uruchom w katalogu głównym repozytorium. Import używa standardowej biblioteki Python 3. Test katalogu wymaga PHP 7.3 lub nowszego. Pobieranie używa `curl`.

```sh
set -eu
cz_src="$(mktemp -d)"
cz_base='https://volby.gov.cz/pls/prez2023nss'
curl -fsSL "$cz_base/vysledky" -o "$cz_src/national.xml"
for round in 1 2; do
  curl -fsSL "$cz_base/vysledky_krajmesta?kolo=$round" -o "$cz_src/regions-$round.xml"
  curl -fsSL "$cz_base/vysledky_zahranici?kolo=$round" -o "$cz_src/abroad-$round.xml"
done
python3 scripts/countries/cz/import_president_2023.py "$cz_src" > "$cz_src/president-2023.json"
cmp "$cz_src/president-2023.json" LimeControlElectionPolls/data/countries/cz/president-2023.json
php tests/countries/cz/president_2023.php
```

Importer sprawdza kompletność okręgów głosowania i uzgadnia dane krajów oraz zagranicy z wynikiem krajowym dla każdej zapisanej kategorii i każdego kandydata. Pomija czas wygenerowania XML, więc ponowne pobranie tych samych wyników daje identyczny JSON. Test PHP działa również offline. Oczekiwane liczby krajowe pochodzą z publicznej tabeli *Výsledek volby*, a liczba *Platné hlasy* dla każdego kraju i zagranicy z tabeli 32-6 rocznika ČSÚ. [Výsledek volby](https://volby.gov.cz/pls/prez2023nss/pe2?xjazyk=CZ), [Statistická ročenka České republiky 2023](https://csu.gov.cz/docs/107508/e5686b88-741a-5e6a-b21c-91927ca56903/32019823.pdf)

## Odczyt w PHP

Wczytaj `LimeControlElectionPolls/src/Countries/CZ/President2023Catalog.php`. Metoda `LimeControlElectionPolls\Countries\CZ\President2023Catalog::area(2, 'CZ010')` zwraca wynik drugiej tury dla *Hlavní město Praha*. Użyj kodu `CZ` dla wyniku krajowego albo `ZAHRANICI` dla głosowania za granicą. Metoda `metadata()` udostępnia pełny pakiet, także słownik kandydatów i czeskie etykiety.

Źródło danych to Český statistický úřad. Plik JSON przekształca, grupuje i wybiera pola z oficjalnej publikacji. [Podmínky pro využívání a další zveřejňování statistických údajů ČSÚ](https://csu.gov.cz/podminky_pro_vyuzivani_a_dalsi_zverejnovani_statistickych_udaju_csu)
