# Sverige · Val till riksdagen 2022

Moduł SE obejmuje końcowe wyniki wyborów do Riksdagu z 11 września 2022 r.
Pakiet zawiera wynik krajowy (`Riket`) oraz wszystkie 29 okręgów
(`valkretsar`). Zachowuje szwedzkie nazwy okręgów, partii i kategorii
głosów z arkusza Valmyndigheten. Nazwa okręgu służy jako klucz w obrębie
tego cyklu, ponieważ użyty arkusz nie podaje kodów okręgów.

W `parties` pola `votes` i `seats` oznaczają liczbę głosów i mandatów.
`Övriga anmälda partier` to zbiorcza pozycja ważnych głosów na pozostałe
zgłoszone partie. `totals` zawiera `Giltiga Röster`, trzy odrębne kategorie
`Ogiltiga röster`, `Valdeltagande` jako liczbę oddanych głosów oraz
`Röstberättigade` jako liczbę uprawnionych. Udział głosów partii oblicza się
względem `Giltiga Röster`, a frekwencję względem `Röstberättigade`.

Valmyndigheten publikuje wyniki wyborów do Riksdagu również według gmin
(`kommuner`) i obwodów głosowania (`valdistrikt`). Ten pakiet kończy się
na poziomie okręgu i obejmuje wyłącznie wybory do Riksdagu. Urząd publikuje
dane na poziomie obwodu w oddzielnym arkuszu. [Rådata från val 2002–2022](https://www.val.se/valresultat-och-statistik/statistik-och-data/radata-fran-val-2002-2022)

## Odtworzenie i test

Polecenia wykonaj w katalogu głównym repozytorium wtyczki. Wystarczy
Python 3.9 lub nowszy ze standardową biblioteką. Importer odczytuje lokalny
XLSX i wypisuje JSON UTF-8 na standardowe wyjście. Sprawdza SHA-256 pliku
źródłowego, sumy głosów ważnych i nieważnych oraz zgodność liczby głosów
i mandatów z sumą wszystkich okręgów.

```sh
workdir=$(mktemp -d)
curl -fLsS 'https://www.val.se/download/18.162047b519a91d05331197bd/1786611369096/slutligt-valresultat-riksdagen-jamforande-statistik-2018-2022.xlsx' \
  -o "$workdir/riksdag-2022.xlsx"
python3 scripts/countries/se/import-riksdag-2022.py "$workdir/riksdag-2022.xlsx" \
  > "$workdir/riksdag-2022.json"
cmp "$workdir/riksdag-2022.json" LimeControlElectionPolls/data/countries/se/riksdag-2022.json
python3 tests/countries/se/test_riksdag_2022.py
```

Test działa offline. Porównuje udział głosów i mandaty wszystkich pozycji
z krajowym podsumowaniem Valmyndigheten. Sprawdza też frekwencję,
liczbę uprawnionych, sumowanie okręgów i wynik `Blekinge län` z załącznika
`Sammanställning av valresultat`, s. 6 z 16. [Podsumowanie Valmyndigheten](https://www.val.se/valresultat-och-statistik/riksdags--region--och-kommunval/valresultat-2022) · [Beslut resultat i val till riksdagen 2022](https://www.val.se/download/18.162047b519a91d05331146ae/1663951746642/Riksdag%20val%202022%20Beslut%20med%20bilagor%20-%20med%20r%C3%A4ttelse%20enligt%20FL.pdf)

Arkusz podaje 6 477 970 głosów ważnych i 6 547 801 oddanych. PDF decyzji
podaje odpowiednio 6 477 794 i 6 547 625. Różnica 176 głosów występuje
w pozycji `Övriga anmälda partier`. Pakiet korzysta wyłącznie z jednego
arkusza, którego krajowe udziały głosów, mandaty i liczba oddanych głosów
zgadzają się z internetowym podsumowaniem Valmyndigheten. [Arkusz Valmyndigheten](https://www.val.se/download/18.162047b519a91d05331197bd/1786611369096/slutligt-valresultat-riksdagen-jamforande-statistik-2018-2022.xlsx) · [Podsumowanie](https://www.val.se/valresultat-och-statistik/riksdags--region--och-kommunval/valresultat-2022) · [Decyzja PDF](https://www.val.se/download/18.162047b519a91d05331146ae/1663951746642/Riksdag%20val%202022%20Beslut%20med%20bilagor%20-%20med%20r%C3%A4ttelse%20enligt%20FL.pdf)
