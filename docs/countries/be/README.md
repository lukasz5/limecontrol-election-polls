# Belgia · wybory federalne z 9 czerwca 2024 r.

Dane obejmują **Chambre des représentants / Kamer van Volksvertegenwoordigers**. Publikatorem jest **Service public fédéral Intérieur / Federale Overheidsdienst Binnenlandse Zaken**. Moduł zawiera wynik dla **Royaume / Koninkrijk / Königreich** oraz wszystkich 11 **circonscriptions électorales / kieskringen / Wahlkreise**. Każdy wynik obejmuje liczby kart, wyniki list i mandaty. Kody typu `BE:brussel-hoofdstad` są identyfikatorami technicznymi modułu. Nazwy obszarów pochodzą z eksportu i zachowują wersje francuską, niderlandzką, niemiecką i angielską.

[Oficjalne podsumowanie krajowe](https://resultatselection.belgium.be/fr/election-results/chambre-des-repr%C3%A9sentants/2024/royaume/251712) podaje 8 368 029 zarejestrowanych wyborców, 7 401 483 oddane karty, 6 984 906 ważnych kart i 416 577 kart pustych lub nieważnych. Zestawienie list daje 150 mandatów. Test porównuje też wszystkie 25 krajowych wyników list, mandaty w każdym okręgu i kategorie B–E dla listy MR w Bruxelles-Capitale. [Fiche 09.02 Chambre des représentants](https://www.lachambre.be/pdf_sections/pri/fiche/fr_09_02.pdf), [oficjalny wynik Bruxelles-Capitale](https://resultatselection.belgium.be/fr/election-results/chambre-des-repr%C3%A9sentants/2024/circonscription-%C3%A9lectorale/250990).

## Kategorie głosów

| Pole danych | Etykieta portalu |
| --- | --- |
| `registered_voters` | Électeurs inscrits |
| `cast_ballots` | Votes déposés |
| `valid_ballots` | Votes valables |
| `blank_or_invalid_ballots` | Blancs/Nuls |

Eksport publikuje karty puste i nieważne łącznie. **Partij BLANCO** jest nazwą listy i jej 75 683 głosy wchodzą do liczby głosów ważnych. Zestawienie zachowuje grupy wyborców **BB**, **E1/E2**, **E3/E4** i **E5** oraz ich kombinacje podane przez urząd. BB oznacza wyborców zamieszkałych w Belgii. E1/E2 i E3/E4 oznaczają wyborców mieszkających za granicą, którzy głosują osobiście lub przez pełnomocnika, odpowiednio w gminie w Belgii albo w belgijskiej placówce dyplomatycznej lub konsularnej. E5 oznacza głosowanie korespondencyjne.

Wynik listy (**chiffre électoral de la liste**) jest sumą czterech kategorii kart z eksportu. B oznacza **tête de liste**, C wybór wyłącznie **candidats titulaires**, D wybór **candidats titulaires et suppléants**, a E wybór wyłącznie **candidats suppléants**. Własne nazwy i numery list są zachowane z danego poziomu źródła. Numer listy może się powtórzyć w jednym zestawieniu, więc import używa pary numer i nazwa w obrębie obszaru. Podsumowanie krajowe pochodzi bezpośrednio z rekordu krajowego, który może posługiwać się inną nazwą listy niż okręg, np. `PVDA` w kraju i `PTB-PVDA` w Brukseli.

Eksport zawiera też poziomy `Canton` i `Municipality` oraz informacje o kandydatach. Pierwszy zakres importu kończy się na okręgach, czyli jednostkach rozdziału mandatów. W przekroju terytorialnym eksport schodzi do gmin. Katalog nie zawiera wyników poszczególnych biur głosowania. [Wykaz otwartych danych XML](https://resultatselection.belgium.be/fr/XmlOverview/Index), [tabele wyników z 9 czerwca 2024 r.](https://elections.fgov.be/elections-du-9-juin-2024-tableaux-des-resultats).

## Odtworzenie

Uruchom polecenia z katalogu głównego repozytorium. Do importu potrzeba PHP CLI z rozszerzeniami SimpleXML i ctype. Skrypt zapisuje JSON na standardowe wyjście.

```sh
curl -fL 'https://resultatselection.belgium.be/xml/2024_Chamber.xml' -o /tmp/2024_Chamber.xml
php scripts/countries/be/import-chamber-2024.php /tmp/2024_Chamber.xml > /tmp/be-chamber-2024.json
cmp /tmp/be-chamber-2024.json LimeControlElectionPolls/data/countries/be/chamber-2024.json
php tests/countries/be/chamber-2024.php /tmp/2024_Chamber.xml
```

Sam test bez argumentu sprawdza zapisany katalog offline. Pole `source.sha256` identyfikuje pobrany plik XML. Jeżeli dostawca zmieni plik, przed aktualizacją katalogu sprawdź różnice w danych i porównaj je z podsumowaniem urzędu.
