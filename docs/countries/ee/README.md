# Estonia · Riigikogu valimised 2023

Przykład obejmuje wybory do **Riigikogu** z 5 marca 2023 r. Źródłem jest **Riigi valimisteenistus**. Opublikowany wynik krajowy wynosi **610 299 ważnych głosów**, w tym **312 181 E-hääled** i **298 118 ważnych głosów papierowych**. W głosowaniu uczestniczyło 613 801 osób (63,5%), a partie uzyskały łącznie 101 mandatów. [Hääletamis- ja valimistulemus](https://rk2023.valimised.ee/et/election-result/index.htm) · [Detailne hääletamistulemus](https://rk2023.valimised.ee/et/detailed-voting-result/index.html)

## Zakres danych

- **Eesti Vabariik** i wszystkie 12 jednostek **Valimisringkond**. Estońskie nazwy pochodzą z raportów. Pole `number` to numer urzędowy, a `code` to identyfikator w danych LimeControl. Przykładowo `EE-RK-07` oznacza okręg nr 7, **Ida-Virumaa**.
- Na obu poziomach podajemy liczbę uprawnionych, frekwencję, wszystkie ważne głosy, nieważne karty, ważne głosy papierowe i **E-hääled** oraz wynik każdej startującej listy. Głosy **Üksikkandidaadid** są zsumowane w osobnej kategorii. Brak kodu w `list_votes` oznacza brak tej kategorii w tabeli danego okręgu.
- Wyniki list i mandaty krajowe pochodzą z `RESULTS.xml`. Liczby uprawnionych i głosujących oraz **E-hääled** pochodzą z `VOTING_RESULT_IN_COUNTIES.xml`. Ważne głosy papierowe to różnica wszystkich ważnych głosów i **E-hääled**. Nieważne karty to różnica liczby głosujących i ważnych głosów. Import sprawdza domknięcie sum okręgów do wyniku krajowego.
- Wynik na poziomie **Valimisringkond** pozwala pokazać obie formy głosowania. W raporcie kolumna **E-hääled** jest wykazywana osobno od kolumn miejscowości i głosów zagranicznych. Ten zestaw obejmuje jednostki **Valimisringkond**. Szczegóły dla **maakond**, **vald**, **linn** i **valimisjaoskond** pozostają poza zakresem zestawu. [Valimiste avaandmete kasutusjuhend](https://ria.ee/riigi-infosusteem/valimiste-avaandmete-kasutusjuhend)

Dane wejściowe są udostępnione na licencji [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) przez [Riigi valimisteenistus](https://opendata.valimised.ee/). JSON jest przekształceniem tych danych w układ kraj–okręg.

## Odtworzenie

Uruchom z katalogu głównego repozytorium. Wystarczy Python 3.9 lub nowszy. Polecenia pobierają pierwotne raporty do katalogu tymczasowego, generują JSON i porównują go z dołączonym plikiem.

```sh
ee_src=$(mktemp -d)
ee_api=https://opendata.valimised.ee/api/RK_2023
curl -fsSL "$ee_api/RESULTS.xml" -o "$ee_src/RESULTS.xml"
curl -fsSL "$ee_api/VOTING_RESULT_IN_COUNTIES.xml" -o "$ee_src/VOTING_RESULT_IN_COUNTIES.xml"

python3 scripts/countries/ee/import_riigikogu_2023.py \
  --results "$ee_src/RESULTS.xml" \
  --detail "$ee_src/VOTING_RESULT_IN_COUNTIES.xml" \
  > "$ee_src/riigikogu-2023.json"
cmp "$ee_src/riigikogu-2023.json" LimeControlElectionPolls/data/countries/ee/riigikogu-2023.json
python3 tests/countries/ee/test_riigikogu_2023.py -v
```

Test działa bez dostępu do sieci. Porównuje dane dla kraju i wszystkich 12 okręgów z wartościami odczytanymi z dwóch publicznych podsumowań oznaczonych datą 20.04.2023 15:33. Obejmuje rozkład mandatów, frekwencję oraz krajową liczbę głosów papierowych i elektronicznych.

Sumy SHA-256 wejść użytych do odtworzenia przykładu. API podaje własny czas wygenerowania raportu w polu `generated`. Ten znacznik jest pomijany przy generowaniu JSON, więc zmiana samego znacznika nie wpływa na wynik.

| Raport | SHA-256 |
| --- | --- |
| `RESULTS.xml` | `53926042f49894362f702509e364f87bcc97586d0b057608321a005dada8d09e` |
| `VOTING_RESULT_IN_COUNTIES.xml` | `0082da9ca3b62e6d2b14acbe7891b71c93c850d90df9590beb7776a1eddb54c3` |
