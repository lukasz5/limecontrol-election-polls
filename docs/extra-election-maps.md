# Granice archiwalne Cypru, Estonii, Luksemburga, Łotwy i Słowenii

Pliki w `LimeControlElectionPolls/data/election-maps/extra/` zawierają geometrię dla wskazanych wyborów. Moduł odczytuje wyniki dla wybranej tury z pakietu danego kraju i łączy je po kodzie jednostki. Dane mapy są lokalne. Kolor opisuje udział listy lub kandydata w ważnych głosach lub kartach. W Luksemburgu archiwum wtyczki udostępnia przydzielone mandaty. Legenda i opis warstwy wskazują tam udział mandatów w danym okręgu.

| Wybory | Podział i źródło |
| --- | --- |
| Cypr, prezydenckie 2023, obie tury | Historyczny plik DLS opisany jako obowiązujący do 30 czerwca 2024, CC BY 4.0. Gminy i wspólnoty zagregowano po `DIST_CODE`. Mapa pokazuje pięć dystryktów z wynikiem wyborczym. Granice administracyjne obejmują także części poza kontrolą rządu. Oddzielnego wyniku Kerynei brak w obu turach, a głosy zagraniczne pozostają w tabeli. [Katalog i licencja DLS](https://www.data.gov.cy/en/dataset/187) |
| Estonia, Riigikogu 2023 | Jednostki administracyjne i osadnicze EHAK na 1 stycznia 2023. Połączono gminy według pełnych kodów EHAK, wyodrębniono miasto Tartu i przydzielono osiem dzielnic Tallinna do trzech okręgów. Powstało 12 okręgów. Administrative and settlement units, Estonian Land Board, 01.01.2023. [Archiwum](https://geoportaal.maaruum.ee/est/ruumiandmed/haldus-ja-asustusjaotus/ajalooline-haldusjaotus-p827.html) · [Podręcznik wyborczy 2023](https://www.valimised.ee/sites/default/files/2023-01/Riigikogu%20valimiste%20k%C3%A4siraamat%202023.pdf) · [Licencja danych otwartych](https://geoportaal.maaamet.ee/opendata-licence) |
| Luksemburg, Izba Deputowanych 2023 | Granice 100 gmin z edycji ACT z listopada 2023, CC0 1.0. Pole `CANTON` pozwala przypisać wszystkie jednostki do czterech okręgów zgodnie z oficjalnym składem kantonalnym. [Granice gmin ACT](https://data.public.lu/fr/datasets/limites-administratives-du-grand-duche-de-luxembourg/) · [Podział wyborczy](https://elections.public.lu/fr/systeme-electoral/legislatives-mode-emploi/principes.html) |
| Łotwa, Saeima 2022 | 43 jednostki administracyjne z 2021, CC0 1.0. Przydział do pięciu okręgów obejmuje regułę przejściową włączającą Varakļānu do Vidzeme w wyborach 2022. Wynik Rygi zawiera głosy zagraniczne. Mianownik stanowią ważne karty z głosem na listę. [Granice CSP](https://data.gov.lv/dati/dataset/atr) · [Wykaz CVK dla wyborów 2022](https://arhivs.cvk.lv/lv/balsosanas-kartiba-velesanu-iecirkni/) |
| Słowenia, Državni zbor 2022 | TopoJSON okręgów użyty przez DVK do tych wyborów. `VDV_ID` wiąże każdy z 88 obszarów głosowania powszechnego z archiwum wyników. Import sprawdza też nazwy. Dane geodezyjne pochodzą z rejestru jednostek przestrzennych GURS, CC BY 4.0. [Mapa DVK z 2022](https://www.dvk-rs.si/arhivi/dz2022/) · [Rejestr](https://www.e-prostor.gov.si/podrocja/prostorske-enote-in-naslovi/register-prostorskih-enot/) · [Licencja danych geodezyjnych](https://www.e-prostor.gov.si/en/access-to-geodetic-data/) |

## Odtworzenie

Manifest podaje adresy i SHA-256 wszystkich plików wejściowych. [Manifest źródeł](../scripts/election-maps/extra-sources.json) Generator przyjmuje katalog pobrań, weryfikuje zawartość i ponownie wykorzystuje lokalne kopie. Składa wielokąty przed obliczeniem uproszczonej geometrii do wyświetlenia. Po reprojekcji zaokrągla wierzchołki do siatki `0.00001°`. Sprawdza spójność granic całego kraju i w razie potrzeby uzgadnia wspólne krawędzie. Uproszczenie wspólnej sieci ma tolerancję `0.00065°`. Zachowuje odrębne części i otwory widoczne w tej precyzji. Po zapisaniu współrzędnych sprawdza rozłączność wnętrz i zgodność wierzchołków sąsiednich jednostek. Dla każdej jednostki różnica symetryczna względem geometrii źródłowej musi obejmować mniej niż 1% jej powierzchni mierzonej w układzie WGS84. Punkty na wspólnej linii mają status graniczny.

```sh
python3 -m venv /tmp/election-map-build
/tmp/election-map-build/bin/pip install 'shapely==2.2.0' 'pyproj>=3.6,<4' 'pyshp>=3,<4'
/tmp/election-map-build/bin/python scripts/election-maps/build-extra.py /tmp/election-map-sources
/tmp/election-map-build/bin/python scripts/election-maps/build-extra.py /tmp/election-map-sources --check
php tests/extra_election_map.php
```
