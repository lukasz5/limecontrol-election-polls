# Słowenia · Volitve v Državni zbor 2022

Pierwszy import SI obejmuje wybory do Državni zbor Republike Slovenije z 24 kwietnia 2022 r. Dane dotyczą 88 mandatów obsadzanych w głosowaniu powszechnym (*splošna volilna pravica*). Przykład zawiera wyniki wszystkich 21 list na szczeblu krajowym, 8 jednostek *volilna enota* i 88 okręgów *volilni okraj*.

Źródłem jest końcowy plik `data/data.json` z archiwum Državna volilna komisija (DVK), oznaczony `nastavitve.is_final: true` i datowany w polu `nastavitve.datum` na `2022-05-07T18:30:00Z`. Eksporty przykładowe w sekcji *Navodila medijem* na stronie DVK mają inną zawartość. [Archiwum wyborów](https://www.dvk-rs.si/arhivi/dz2022/) · [Końcowy plik JSON](https://www.dvk-rs.si/arhivi/dz2022/data/data.json)

## Skład danych

- `SI` to kraj, `SI:1000` to *volilna enota* Kranj, a `SI:1001` to należący do niej *volilni okraj* Jesenice. Kod składa się z prefiksu kraju i numeru wyborczego. Pole `parent` opisuje hierarchię wyborczą właściwą dla tego cyklu.
- `lists` zachowuje numery, pełne nazwy i skróty list z DVK. `listVotes` wskazuje liczbę głosów według numeru listy. Listy bez wpisu dla danego obszaru zachowują brak wpisu ze źródła.
- `Glasovali` liczy osoby, które zagłosowały. `Oddane glasovnice` liczy oddane karty i dzieli się na `Veljavne glasovnice` oraz `Neveljavne glasovnice`. Na szczeblu krajowym jest to odpowiednio 1 203 522 głosujących i 1 203 373 oddane karty, w tym 1 192 293 ważne oraz 11 080 nieważnych.
- Import kończy się na *volilni okraj*. Wybrany końcowy plik nie zawiera rozbicia wyników list na pojedyncze *volišča*. Zakres obejmuje głosowanie powszechne. Osobne wybory przedstawicieli *italijanska narodna skupnost* i *madžarska narodna skupnost* DVK opisuje w części II protokołu. Wyniki mandatów i kandydatów są poza zakresem przykładu. [Protokół końcowy DVK z 7 maja 2022 r.](https://www.dvk-rs.si/fileadmin/user_upload/VDZ_2022_Zapisnik_o_ugotovitvi_izida_sprejet_7.5.2022.pdf)

## Odtworzenie i test

Polecenia uruchom z katalogu głównego repozytorium. Wymagane są PHP CLI 7.3 lub nowszy i `curl` do pobrania pliku. Import pracuje na lokalnym pliku i zapisuje JSON na standardowe wyjście.

```sh
si_tmp=$(mktemp -d)
curl --fail --location --silent --show-error \
  https://www.dvk-rs.si/arhivi/dz2022/data/data.json -o "$si_tmp/dvk-dz-2022.json"
php scripts/countries/si/import-dz-2022.php "$si_tmp/dvk-dz-2022.json" > "$si_tmp/dz-2022.json"
cmp "$si_tmp/dz-2022.json" LimeControlElectionPolls/data/countries/si/dz-2022.json
php tests/countries/si/dz-2022.php "$si_tmp/dvk-dz-2022.json"
```

Test działa również bez połączenia z siecią i bez pliku źródłowego, przez `php tests/countries/si/dz-2022.php`. Porównuje komplet sum krajowych i liczbę głosów na każdą listę z protokołem DVK oraz liczbę ważnych głosów w każdej *volilna enota* z tabelą opublikowaną przez DVK. Sprawdza także hierarchię wszystkich okręgów i próbkę dla Jesenice. Po podaniu pliku źródłowego test dodatkowo odtwarza próbkę i sprawdza odrzucenie niespójnych danych. [Protokół końcowy DVK](https://www.dvk-rs.si/fileadmin/user_upload/VDZ_2022_Zapisnik_o_ugotovitvi_izida_sprejet_7.5.2022.pdf) · [Tabela ważnych głosów według jednostek](https://www.dvk-rs.si/fileadmin/user_upload/Izracun_mandatov_dr._Andrej_Bauer.pdf)

Suma SHA-256 pobranego pliku (wraz z UTF-8 BOM) jest zapisana w `source.sha256` w przykładzie. Import sprawdza zgodność oddanych, ważnych i nieważnych kart oraz zgodność wyników list i sum terytorialnych. Moduł działa przez CLI.
