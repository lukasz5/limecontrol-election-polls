# Éire / Ireland — An Toghchán Uachtaráin 2025

Głosowanie odbyło się 24 października 2025 r. Następnego dnia **Presidential Returning Officer** ogłosił wybór Catherine Connolly po **First Count**. Import obejmuje wynik krajowy i wszystkie 43 **Dáil constituencies** użyte w tym głosowaniu. Każdy okręg ma lokalny identyfikator LimeControl, np. `IE:dun-laoghaire`, i zachowuje nazwę źródłową **Dún Laoghaire**. Identyfikatory dotyczą tego rocznika i jego podziału.

- Oficjalna tabela okręgowa znajduje się na s. 53 publikacji *Toghcháin Uachtaráin 1938 – 2025 Presidential Elections* ze stycznia 2026 r. Zawiera **Electorate**, **Total Poll**, **% Poll**, głosy pierwszych preferencji na każdego kandydata i **Invalid Votes**. **Total Valid Poll** w okręgu jest sumą głosów na kandydatów. **Quota** dotyczy wyniku krajowego i wynosi połowę **Total Valid Poll** zaokrągloną w dół plus jeden. [Oficjalna publikacja](https://www.presidentialelection.ie/wp-content/uploads/2026/01/Presidential-Elections-1938-2025.pdf#page=53)
- Krajowe podsumowanie używa etykiety **Spoiled votes** dla kategorii **Invalid Votes** z tabeli okręgowej. Krajowy test sprawdza oddane głosy, głosy ważne i nieważne, frekwencję, kwotę, wynik każdego kandydata i wskazanie wybranej osoby. [Podsumowanie Presidential Returning Officer](https://www.presidentialelection.ie/2025-presidential-election/index.html)
- Tabela na s. 53 kończy się na szczeblu **Dáil constituency**. Z tego źródła można potwierdzić wynik kraju i okręgów. Szczegółowe powody odrzucenia kart są dostępne w tej publikacji jako **Categories of Invalid Ballot Papers** według okręgów na s. 55. Zakres importu obejmuje zbiorczą kategorię **Invalid Votes**. [Invalid Ballot Papers](https://www.presidentialelection.ie/wp-content/uploads/2026/01/Presidential-Elections-1938-2025.pdf#page=55)

## Odtworzenie i test

Z katalogu głównego repozytorium. Potrzebne są `curl`, Python 3, `pdftotext` z Popplera i PHP 7.3+. Import wymaga wskazanej edycji PDF i weryfikuje jej SHA-256. Test danych z repozytorium działa bez sieci.

```sh
ie_tmp=$(mktemp -d)
curl --fail --location \
  https://www.presidentialelection.ie/wp-content/uploads/2026/01/Presidential-Elections-1938-2025.pdf \
  --output "$ie_tmp/official.pdf" &&
python3 scripts/countries/ie/import_presidential_2025.py "$ie_tmp/official.pdf" > "$ie_tmp/presidential-2025.json" &&
cmp "$ie_tmp/presidential-2025.json" LimeControlElectionPolls/data/countries/ie/presidential-2025.json &&
php tests/countries/ie/presidential_2025.php
```

Oczekiwany komunikat to `IE 2025: 43 constituencies match the published national result.`

Adapter PHP działa samodzielnie z dołączonym JSON-em. `election()` zwraca metadane, wynik krajowy i okręgi. `result()` zwraca wynik kraju, a `result('IE:dun-laoghaire')` wynik wskazanego okręgu. Dla nieznanego identyfikatora zwraca `null`.

```sh
php -r 'require "LimeControlElectionPolls/src/Countries/IE/PresidentialArchive.php"; print_r(LcepIePresidentialArchive::result("IE:dun-laoghaire"));'
```
