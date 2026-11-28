# Nederland · Tweede Kamer 2023

Moduł obejmuje wybory do Tweede Kamer z 22 listopada 2023 r. Kiesraad jako
*centraal stembureau* ustaliła wynik ostateczny 4 grudnia 2023 r. po ponownym
liczeniu głosów w czterech *stembureaus* w Tilburg.
[Proces-verbaal z 4 grudnia 2023 r.](https://www.kiesraad.nl/documenten/2023/12/04/proces-verbaal-van-de-uitslag-van-de-verkiezing-van-de-tweede-kamerverkiezing-2023)

## Zakres danych

- Zbiór obejmuje Nederland (`L528`) oraz 20 *kieskringen* (`K1`–`K20`), w tym
  Tilburg (`K17`) i Bonaire (`K20`). Kieskring `K12` ('s-Gravenhage) obejmuje
  również obszar poza Nederland. W strukturze modułu każdy *kieskring* wskazuje
  na kraj jako rodzica.
  [Wykaz kieskringen i hoofdstembureaus](https://www.kiesraad.nl/documenten/2016/5/kieskringen/kieskringen-en-hoofdstembureaus-tweede-kamerverkiezingen-en-europees-parlementsverkiezingen)
- `Opkomst` jest liczbą oddanych głosów. Składają się na nią `AantalGeldigeStemmen`
  (ważne głosy na kandydatów), `AantalBlancoStemmen` (głosy puste) i
  `AantalOngeldigeStemmen` (głosy nieważne). `Kiesgerechtigden` to liczba
  uprawnionych. `LijstAantalStemmen` podaje liczbę głosów na każdą listę.
- `LijstAantalZetels` występuje na poziomie kraju. CSV zawiera wiersze mandatów
  dla 15 list, które uzyskały mandaty. Dla pozostałych 11 list importer
  zapisuje zero zgodnie z komunikatem Kiesraad. W *kieskring* moduł zachowuje
  zestaw list z CSV. Poszczególne listy występowały w różnej liczbie okręgów.
  [Komunikat o mandatach](https://www.kiesraad.nl/actueel/nieuws/2023/12/01/kiesraad-stelt-uitslag-tweede-kamerverkiezing-22-november-2023-vast)
  [Komunikat o listach kandydatów](https://www.kiesraad.nl/actueel/nieuws/2023/10/23/kandidatenlijsten-tweede-kamerverkiezing-2023-definitief)
- Kiesraad udostępnia również dane dla *gemeenten* i *stembureaus* oraz dane
  kandydatów. W tym cyklu moduł importuje wyłącznie sumy głosów oraz wyniki
  list na dwóch wskazanych szczeblach. README wydawcy określa CSV jako
  *onderzoeksdata*. Punktem odniesienia dla wyniku urzędowego jest
  *proces-verbaal* i zaktualizowane komunikaty Kiesraad.
  [Zbiór Kiesraad w Data overheid](https://data.overheid.nl/en/dataset/verkiezingsuitslag-tweede-kamer-2023)

## Odtworzenie

W katalogu głównym repozytorium uruchom polecenia poniżej. Importer wymaga
Pythona 3 i używa biblioteki standardowej. Test uruchamia się w PHP CLI.

```sh
curl -fL 'https://data.overheid.nl/sites/default/files/dataset/e3fe6e42-06ab-4559-a466-a32b04247f68/resources/Verkiezingsuitslag%20Tweede%20Kamer%202023%20%28CSV%20formaat%29.zip' -o /tmp/tk2023-kiesraad.zip
python3 scripts/countries/nl/import-tk2023.py /tmp/tk2023-kiesraad.zip --output /tmp/tk2023-nl.json
cmp /tmp/tk2023-nl.json LimeControlElectionPolls/data/countries/nl/tk2023.json
php tests/countries/nl/tk2023.php
```

Importer sprawdza SHA-256 archiwum, czyta `TK2023_uitslag.csv` i sprawdza,
czy sumy kategorii głosów oraz głosy na każdą listę uzgadniają się między
krajem a 20 *kieskringen*. Po pominięciu `--output` zapisuje plik danych
w katalogu wtyczki. Adapter PHP można załadować bez LimeSurvey. Metoda
`area()` zwraca wynik krajowy, a `area('K17')` wynik Tilburg.

Test porównuje pięć krajowych sum, głosy na wszystkie 26 list i podział
150 mandatów z dwoma komunikatami Kiesraad. Sprawdza także identyfikatory
okręgów i uzgodnienie ich danych z sumami krajowymi.
[Frekwencja, kategorie głosów i mandaty](https://www.kiesraad.nl/actueel/nieuws/2023/12/01/kiesraad-stelt-uitslag-tweede-kamerverkiezing-22-november-2023-vast)
[Ostateczne głosy na listy po ponownym liczeniu](https://www.kiesraad.nl/actueel/nieuws/2023/12/04/kiesraad-hertelling-geen-invloed-op-zetelverdeling-of-gekozen-kandidaten)
