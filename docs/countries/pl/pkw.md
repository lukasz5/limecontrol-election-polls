# Polska · archiwum wyborów samorządowych PKW

Wtyczka czyta wersjonowane dane z `LimeControlElectionPolls/data/`. Wyniki dotyczą granic, list i obwodów z danego roku. Źródłowe pliki KBW, reguły importu i uzgodnienia są opisane w dokumentacji każdego zbioru. [Archiwum KBW 2014](https://danewyborcze.kbw.gov.pl/index555d.html?title=Samorz%C4%85d_2014) · [2018](https://danewyborcze.kbw.gov.pl/indexd795.html) · [2024](https://danewyborcze.kbw.gov.pl/indexbea2.html)

| Zbiór w paczce | Roczniki | Zakres i odczyt |
| --- | --- | --- |
| `pkw/` | 2018, 2024 | Sejmiki. Głosy na listy od kraju do obwodu, wyniki okręgowe i historyczny operat okręgu. `LcepPkwCatalog::area()` i `districtFrame()`. [Źródła i import](../../../data/README.md) |
| `councils/` | 2014, 2018, 2024 | Rady gmin i miast, powiatów oraz dzielnic Warszawy. Kandydatury, mandaty i wyniki okręgowe. W 2018 i 2024 także protokoły obwód × okręg. `LcepCouncilCatalog::ballot()` i `totals()`. [Źródła i import](../../../data/councils.md) |
| `mayors/` | 2014, 2018, 2024 | Wójtowie, burmistrzowie i prezydenci miast. Wyniki gminne według tury, w tym karty TAK/NIE. W 2018 i 2024 także wyniki obwodowe. `LcepMayorCatalog::area()` i `totals()`. [Źródła i import](../../../data/mayors.md) |
| `frame-size/` | 2018, 2024 | Miary wielkości obwodu do projektowania próby. Wykazy KBW z wyborów parlamentarnych 2015 i 2023 oraz mediany według typu przy braku dopasowania. `LcepExitFrameSize::forPoints()`. [Metoda i źródła](../../exit-frame-sizes.md) |

Indeksy roczników sejmików, rad i włodarzy przechowują źródła importu oraz sumy SHA-256 fragmentów danych. Katalogi sprawdzają sumę fragmentu przed odczytem. [Indeks sejmików 2024](../../../LimeControlElectionPolls/data/pkw/2024.json) · [Rady 2024](../../../LimeControlElectionPolls/data/councils/2024.json) · [Włodarze 2024](../../../LimeControlElectionPolls/data/mayors/2024.json) · [Metadane wielkości obwodów](../../../LimeControlElectionPolls/data/frame-size/manifest.json)

## Zasady interpretacji

- W sejmikach mianownikiem jest suma ważnych głosów na listy. Kod komitetu identyfikuje go w obrębie rocznika, a numer listy zależy od okręgu. Typ obszaru jest częścią identyfikatora. Przykładowe kody to `P:2204` dla powiatu, `G:220405` dla gminy, `D:22:4` dla okręgu i `O:220405:1` dla obwodu.
- W sejmikach krajowe sumy kontrolne wynoszą 15 433 536 głosów ważnych z 26 983 obwodów w 2018 r. oraz 14 417 065 z 31 456 obwodów w 2024 r. Rozbieżności w pomocniczych arkuszach terytorialnych i arkuszu kandydatów z 2024 r. opisuje manifest. Sumy w panelu pochodzą z protokołów obwodowych. [Obwieszczenie PKW z 2018 r.](https://eli.gov.pl/api/acts/DU/2018/2069/text.html) · [Obwieszczenie z 2024 r.](https://eli.gov.pl/eli/DU/2024/543/ogl)
- W radach i wyborach włodarzy mianownik dotyczy karty danego organu, okręgu lub tury. Brak głosowania i wynik zerowy mają odrębne znaczenie. Jeden obwód może obsługiwać kilka okręgów rady. Przy porównywaniu sum z arkuszy i obwieszczeń należy uwzględnić udokumentowane różnice zakresu, m.in. dla I tury wyborów włodarzy w 2014 r.

## Test kontraktu

Przykład obejmuje wybory do Sejmiku Województwa Pomorskiego z 7 kwietnia 2024 r., okręg nr 4 i obwód nr 1 w gminie Przywidz. Punkty 13 i 14 protokołu podają 354 głosy ważne oraz wyniki ośmiu list. Test porównuje te liczby z odczytem katalogu, sprawdza przynależność obwodu do gminy i operatu okręgu oraz uzgadnia 2498 głosów ważnych w gminie z sumą czterech obwodów w archiwum. [Protokół PKW](https://samorzad2024.pkw.gov.pl/samorzad2024/protocol_scans/3459/220405/SW-2024-DGD-220405-004-0001-PROT.pdf)

Uruchom z katalogu głównego repozytorium. Wystarczy PHP CLI i wersjonowane pliki wtyczki.

```sh
php tests/countries/pl/pkw_contract.php
```

Jeśli kopia korzysta z `sparse-checkout` w trybie `non-cone`, poniższe polecenie dołącza pliki potrzebne do wykonania testu.

```sh
git sparse-checkout add --stdin <<'EOF'
/LimeControlElectionPolls/src/PkwCatalog.php
/LimeControlElectionPolls/data/pkw/2024.json
/LimeControlElectionPolls/data/pkw/2024-*/22.json
EOF
```
