# Słowacja · Voľby do Národnej rady Slovenskej republiky 2023

Wybory odbyły się 30 września 2023 r. Całe państwo tworzy jeden `volebný obvod`. Zestaw zawiera wynik krajowy, wszystkie osiem `krajov` oraz odrębną pozycję `Cudzina` dla głosowania korespondencyjnego spoza Słowacji. Oficjalne zestawienie włącza `Cudzina` do wyniku krajowego. Mandaty są przypisane do podmiotów politycznych w wyniku krajowym. [Slov-Lex, ustawa 180/2014 Z. z., § 44](https://static.slov-lex.sk/pdf/SK/ZZ/2014/180/ZZ_2014_180_20230604.pdf) · [Štatistický úrad Slovenskej republiky, wyniki zbiorcze](https://volby.statistics.sk/nrsr/nrsr2023/sk/suhrnne_vysledky.html)

Portal publikuje także wyniki dla `územný obvod`, `okres`, `obec` i `volebný okrsok` oraz `prednostné hlasy` oddane na kandydatów. Ten przykład obejmuje dwa poziomy agregacji i głosy oddane na podmioty polityczne. [Štatistický úrad Slovenskej republiky, Hlasy pre politické subjekty](https://volby.statistics.sk/nrsr/nrsr2023/sk/vysledky_hlasovania_strany.html) · [Prednostné hlasy pre kandidátov na poslancov](https://volby.statistics.sk/nrsr/nrsr2023/sk/mandaty_poslanci.html)

## Katalog

[`nrsr-2023.json`](../../../LimeControlElectionPolls/data/countries/sk/nrsr-2023.json) przechowuje lokalne nazwy terytoriów, podmiotów politycznych i kategorii głosów. Pozycje w `party_votes` używają numerów list z `political_subjects`. Poziom krajowy ma identyfikator `SK`, a regiony mają identyfikatory `SK:K:1` do `SK:K:8` z kodami serwisu ŠÚ SR. `SK:CU` oznacza `Cudzina` (kod 9, głosy korespondencyjne).

`submitted_envelopes` to `Počet odovzdaných obálok na hlasovanie`. W pozycji `Cudzina` odnotowano 58 779 uczestniczących wyborców i 58 333 oddane koperty do głosowania, z których uzyskano 57 856 ważnych głosów. W kolumnie listy nr 20 dla `Cudzina` oficjalna tabela pozostawia puste pole. Zapisane zero wynika z dwóch uzgodnień. Wartości pozostałych list sumują się do 57 856, a głosy na listę nr 20 we wszystkich ośmiu regionach sumują się do jej pełnego wyniku krajowego. [Štatistický úrad Slovenskej republiky, tabela liczby kopert](https://volby.statistics.sk/nrsr/nrsr2023/json/tab02ba.json) · [Tabela głosów według podmiotów i regionów](https://volby.statistics.sk/nrsr/nrsr2023/json/tab08a1.json)

```php
require 'LimeControlElectionPolls/src/Countries/SK/Nrsr2023Catalog.php';

$data = LcepSkNrsr2023Catalog::load();
$nationalVotes = $data['results']['SK']['valid_votes']; // 2967896
$bratislavaVotes = $data['results']['SK:K:1']['valid_votes']; // 420252
```

## Odtworzenie

Uruchom z katalogu głównego repozytorium. Wystarczą Python 3.9+, PHP CLI 7.3+ oraz `curl` do pobrania danych. Import przyjmuje lokalne pliki i wypisuje JSON na standardowe wyjście. Pobiera się te same zestawienia, z których korzystają oficjalne strony wyników. Katalog zapisuje adres i SHA-256 każdego pliku źródłowego.

```sh
(
  set -eu
  tmp=$(mktemp -d)
  trap 'rm -rf "$tmp"' EXIT
  base=https://volby.statistics.sk/nrsr/nrsr2023
  curl -fsSL "$base/select/tab03/kraje.json" -o "$tmp/kraje.json"
  for table in tab02aa tab02ba tab03a tab08a1; do
    curl -fsSL "$base/json/$table.json" -o "$tmp/$table.json"
  done
  python3 scripts/countries/sk/import_nrsr_2023.py "$tmp" > "$tmp/nrsr-2023.json"
  cmp "$tmp/nrsr-2023.json" LimeControlElectionPolls/data/countries/sk/nrsr-2023.json
  php tests/countries/sk/nrsr_2023.php
)
```

Test PHP działa również offline. Liczby referencyjne pochodzą z opublikowanego protokołu. Test sprawdza sumy krajowe, wyniki wszystkich 25 podmiotów, łączną liczbę mandatów oraz sumowanie ośmiu regionów i `Cudzina` do wyniku krajowego. Dwa przykłady terytorialne porównuje z tabelami ŠÚ SR. [Štátna komisia pre voľby a kontrolu financovania politických strán, Zápisnica, s. 1–2 i 7](https://www.minv.sk/swift_data/source/verejna_sprava/volby_a_referendum/100_nr_sr/NR20_ZapisnicaStK.pdf)
