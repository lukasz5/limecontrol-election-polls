# Mapa, adresy i odległości w planerze tras

## Współrzędne przystanku

Pole współrzędnych przyjmuje szerokość i długość w WGS84, np. `52.22977, 21.01178`. Można też wpisać `52,22977; 21,01178`. Podany punkt ma pierwszeństwo przed adresem i pozostaje przypisany do przystanku po zapisaniu. Po zmianie adresu sprawdź również jego współrzędne.

Planer rozpoznaje lokalnie pełną nazwę miejscowości występującą jednoznacznie w dołączonym polskim wykazie. Wielkość liter jest dowolna. Taki punkt wskazuje miejscowość. Dla spotkania w konkretnym budynku podaj jego współrzędne albo wyszukaj adres. Gdy nazwa występuje kilka razy lub jej brakuje, planer pozostawia punkt do uzupełnienia.

Wyszukanie adresu wysyła tekst **jednego** przystanku do publicznego serwisu GUGiK. Najlepiej podać miejscowość, ulicę i numer. Sprawdź wyświetlony adres przed wybraniem wyniku, zwłaszcza w przypadku kilku miejscowości o tej samej nazwie. Serwer LimeSurvey potrzebuje rozszerzenia PHP cURL i połączenia HTTPS z `services.gugik.gov.pl`. [Oficjalny opis usługi GUGiK](https://services.gugik.gov.pl/uug/opis.html)

## Jak czytać odległości i czasy

Model lokalny oblicza długość łuku między współrzędnymi na kuli o promieniu 6 371 008,8 m, mnoży ją przez **1,30** i dzieli przez średnią prędkość **45 km/h**. Są to założenia planistyczne. Na przykład dwa punkty oddalone o 10 km w linii prostej dają około 13 km i 17 minut przejazdu. Mosty, kierunki ruchu, korki i zamknięte drogi mogą istotnie zmieniać przejazd. Przy brakujących współrzędnych odcinek pozostaje bez szacunku.

W trybie drogowym planer pobiera kilometry i czasy dla kierunku przejazdu od pierwszego przystanku do następnego. Dane pochodzą z profilu samochodowego skonfigurowanego na serwerze OSRM. Przy braku przejezdnego połączenia między danymi punktami odcinek pozostaje bez wyniku. Serwer powinien udostępniać aktualną sieć drogową dla obszaru kampanii. Dostępność informacji o bieżącym ruchu zależy od danych serwera. [Dokumentacja OSRM](https://project-osrm.org/docs/v26.5.0/http)

## Ustawienia serwera drogowego

Administrator udostępnia zmienną środowiskową `LCEP_OSRM_URL` procesom PHP obsługującym LimeSurvey. Przykładową wartością w prywatnej sieci kontenerów jest `http://osrm:5000`. Zewnętrzny serwer należy łączyć przez HTTPS. W PHP-FPM zmienną można udostępnić w konfiguracji puli jako `env[LCEP_OSRM_URL] = http://osrm:5000`. Po zmianie przeładuj konfigurację PHP dla danej instalacji.

Wskaż bazowy URL własnego lub uzgodnionego serwera OSRM, z ewentualną ścieżką prefiksu, bez parametrów zapytania i danych logowania. Musi obsługiwać usługi `table/v1/driving` z odległościami i czasami dla co najmniej 80 punktów oraz `route/v1/driving` z geometrią GeoJSON dla 40 punktów. Przy dłuższej trasie kolejne zapytania o geometrię współdzielą punkt graniczny. Brak zmiennej pozostawia dostępny model lokalny.

Po wybraniu trybu drogowego do skonfigurowanego serwera trafiają współrzędne przystanków. Wtyczka wylicza harmonogram spotkań lokalnie. Czasy, nazwy wydarzeń, dane członków i budżet pozostają w instalacji LimeSurvey. Dla danych drogowych OpenStreetMap obowiązuje atrybucja © OpenStreetMap contributors. [Warunki wykorzystania danych OSM](https://www.openstreetmap.org/copyright)

## Źródło lokalnego wykazu miejscowości

Współrzędne i nazwy pochodzą z GeoNames, na licencji Creative Commons Attribution 4.0. Wtyczka zawiera zmodyfikowany polski wycinek z 27 listopada 2026 r. Import obejmuje 45 427 obiektów miejscowości i współczesne polskie warianty nazw. W indeksie jest 26 170 nazw jednoznacznych. Pominięto 5 262 nazwy odnoszące się do więcej niż jednego włączonego obiektu. Indeks zawiera nazwę zapisaną małymi literami i współrzędne wybranego punktu. [GeoNames](https://www.geonames.org/) · [Opis danych](https://download.geonames.org/export/dump/readme.txt) · [Licencja CC BY 4.0](https://creativecommons.org/licenses/by/4.0/)

Skrypt `scripts/import-route-localities.py` przyjmuje kolejno [polski wykaz miejscowości](https://download.geonames.org/export/dump/PL.zip) i [polski wykaz wariantów nazw](https://download.geonames.org/export/dump/alternatenames/PL.zip). GeoNames aktualizuje te archiwa. Sumy SHA-256 użytej migawki wynoszą odpowiednio `2acd0ec5604da865e40bd20b730d645aded6594e69811cdf8b444f622c3f7ce7` i `816343bd46ab52c02413e3e9f81f1cea7845feb27d23102a4b13a621ed447228`.

## Mapa kraju i mapa całej kampanii

Otwórz „Trasy kampanii”. Nawet przy pustym kalendarzu widać zarys wybranego kraju. W formularzu trasy wybierz numer przystanku i obszar mapy. Dla USA możesz przełączyć się m.in. między 48 stanami kontynentalnymi, Alaską i Hawajami. Dla Francji dostępne są m.in. Korsyka, Gujana Francuska i Reunion. Kliknięcie ustawia celownik. Strzałki przesuwają mapę, a przybliżanie pozwala doprecyzować punkt. Przycisk „Wpisz współrzędne celownika do przystanku” przenosi pozycję do formularza. Wpisz opis miejsca i zapisz trasę. Przy wyłączonym JavaScript współrzędne można wpisać ręcznie. Tekstowe linki do nawigacji używają zapisanej pozycji, jeśli przystanek ją ma.

„Pokaż mapę wszystkich dni kampanii” otwiera przystanki z zapisanych tras bieżącej kampanii. Kliknięcie znacznika lub daty otwiera plan wybranego dnia. Licznik przy dacie pokazuje, ile przystanków ma znaną lokalizację. Liczby pod tą mapą pomagają odnaleźć wszystkie daty także wtedy, gdy kilka wizyt ma te same współrzędne. Podgląd uwzględnia wersje robocze tras zapisane w planerze. Zespół terenowy korzysta ze swojej zatwierdzonej wersji trasy.

Zarysy 29 modułów pochodzą z publicznej domeny Natural Earth, z warstwy **Admin 0 Map Subunits** w skali 1:50 mln. Służą do orientacji. Granice urzędowych jednostek wyborczych i zasięg danego głosowania opisuje moduł wyborczy. Szczegóły uliczne udostępnia opcjonalny podkład OSM. Włącz go przed edycją formularza. Przeglądarka pobiera wtedy kafle aktualnego widoku, z których dostawca może odczytać oglądany obszar. W trybie lokalnym mapy i wybór punktu korzystają wyłącznie z plików instalacji. [Opis warstwy Natural Earth](https://www.naturalearthdata.com/downloads/50m-cultural-vectors/50m-admin-0-details/) · [Warunki korzystania z Natural Earth](https://www.naturalearthdata.com/about/terms-of-use/) · [Zasady korzystania z kafli OSM](https://operations.osmfoundation.org/policies/tiles/)

Zapisany w repozytorium zestaw można odtworzyć poleceniem `python3 scripts/import-route-outlines.py /sciezka/ne_50m_admin_0_map_subunits.geojson`. Skrypt sprawdza skrót SHA-256 wejścia i upraszcza geometrię proporcjonalnie do wielkości wysp i jednostek. [Przypięta wersja danych Natural Earth](https://github.com/nvkelso/natural-earth-vector/blob/v5.1.2/geojson/ne_50m_admin_0_map_subunits.geojson)
