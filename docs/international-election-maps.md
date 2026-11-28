# Granice i wyniki w 19 europejskich modułach planera

Archiwalna mapa korzysta z identyfikatorów tej samej jednostki i tego samego głosowania co tabela wyników. Wybranie innej tury zmienia wartości na mapie. Przy wyborach prezydenckich region zwykle opisuje miejsce liczenia głosów. Wynik wyłaniający prezydenta nadal jest krajowy.

| Kraj i wybory | Jednostki na mapie | Pokrycie |
| --- | --- | --- |
| Austria, Nationalrat 2024 | 9 Landeswahlkreise | Wszystkie kraje związkowe. Tabela udostępnia także poziom Regionalwahlkreis. |
| Belgia, Izba 2024 | 11 kieskringen | Dziesięć prowincji i Bruksela. |
| Bułgaria, parlament, październik 2024 | 26 MIR odpowiadających całym obwodom administracyjnym | Okręgi 16–17 Płowdiwu oraz 23–25 Sofii dzielą obwody. Są dostępne w tabelach, podobnie jak głosowanie zagraniczne. |
| Szwajcaria, Nationalrat 2023 | 26 kantonów | Wszystkie kantony. Kolor pokazuje opublikowaną przez BFS siłę partii. |
| Czechy, prezydent 2023 | 14 krajów | Obie tury. Zagranicę można wybrać w tabeli. |
| Dania, Folketing 2022 | 10 storkredse | Dania właściwa, referencyjne granice DAGI z 2025 r. |
| Hiszpania, Kongres 2023 | 52 okręgi | 50 prowincji, Ceuta i Melilla. Kolor przedstawia frekwencję, którą można obliczyć z archiwum. |
| Finlandia, Eduskunta 2023 | 13 vaalipiirit | Wszystkie okręgi, w tym Alandy. Urzędowa warstwa wyborcza za 2023 r. |
| Francja, prezydent 2022 | 106 departamentów i terytorialnych jednostek raportowania | Obie tury. Saint-Martin i Saint-Barthélemy mają wspólny wynik. Głosowanie obywateli mieszkających za granicą ma oddzielny wiersz w tabeli. |
| Chorwacja, prezydent 2024/25 | 21 obszarów raportowania | Obie tury, 20 żupanii i Zagrzeb. Rejestr terytorialny po głosowaniu. Głosowanie zagraniczne w tabeli. |
| Węgry, PE 2024 | 20 obszarów raportowania | 19 komitatów wraz z miastami na prawach komitatu oraz Budapeszt. Okręg do PE obejmuje cały kraj. |
| Irlandia, prezydent 2025 | 43 obszary liczenia w granicach okręgów Dáil | Wszystkie jednostki wyniku pierwszej preferencji z podziału po rewizji w 2023 r. |
| Włochy, Izba 2022 | 27 krajowych circoscrizioni | Głosy przypisane listom. Valle d’Aosta miała osobny okręg jednomandatowy. Pakiet wyników krajowych nie zawiera Valle d’Aosta ani zagranicy. |
| Litwa, prezydent 2024 | 59 samorządów | Obie tury. Zagregowany wynik Wilna i zagranicy pozostaje w tabeli. Podkład pochodzi z rejestru adresowego, wydanie z listopada 2026 r. |
| Holandia, Tweede Kamer 2023 | 19 kieskringen | 18 okręgów z gmin europejskich oraz karaibski Bonaire z trzema wyspami. Tabela udostępnia także okręg Hagi, łącznie z głosami oddanymi za granicą. |
| Portugalia, parlament 2025 | 20 okręgów | 18 dystryktów i dwa regiony autonomiczne. Okręgi emigracyjne pozostają w tabelach. |
| Rumunia, prezydent 2025 | 3 județe | Druga tura dla Harghita, Satu Mare i Tulcea. Taki jest zakres terytorialnych wyników pakietu. |
| Szwecja, Riksdag 2022 | 29 valkretsar | Wszystkie okręgi z granic obwodów i końcowych wyników wyborów 2022. |
| Słowacja, Rada Narodowa 2023 | 8 krajów jako obszary raportowania | Wszystkie kraje, ogólnokrajowy okręg parlamentarny. Zagranica dostępna w tabeli. |

## Geometria, wersje i prawa do danych

- Austria, Belgia, Bułgaria, Szwajcaria, Czechy, Hiszpania, Węgry, Portugalia, Rumunia, Słowacja oraz karaibskie wyspy Holandii korzystają z poglądowego podkładu Natural Earth 1:10m, edycja 5.1.2 z 2022 r. Jawna tabela powiązań przypisuje kody ISO 3166-2 do kodów wyborczych. Sprawdzenie zgodności kodu i zakresu administracyjnego nie odtwarza każdej drobnej korekty granicy w dacie wyborów. Dane Natural Earth są udostępnione w domenie publicznej. [Natural Earth](https://www.naturalearthdata.com/downloads/10m-cultural-vectors/10m-admin-1-states-provinces/) · [Warunki](https://www.naturalearthdata.com/about/terms-of-use/)
- Dania korzysta z DAGI, Klimadatastyrelsen. Warstwa Geoinfo identyfikuje 10 obszarów 1–10 i podaje datę obowiązywania geometrii w 2025 r. Importer łączy numery z identyfikatorami 10–19 Danmarks Statistik. [Rejestr DAGI](https://www.klimadatastyrelsen.dk/data/danmarks-administrative-geografiske-inddeling) · [CC BY 4.0](https://datafordeler.dk/vejledning/brugervilkaar/kds-geografiske-data/)
- Finlandia korzysta z warstwy Statistics Finland o nazwie `vaalipiiri4500k_2023`. Importer sprawdza rok i urzędowy kod okręgu. [Statistics Finland, obszary statystyczne](https://stat.fi/en/services/statistical-data-services/geographic-data/statistical-areas/municipality-based-statistical-units) · [CC BY 4.0](https://stat.fi/en/services/statistical-data-services/terms-of-use)
- Francja korzysta z departamentów i terytoriów zamorskich Etalab z 2022 r. Kody zamorskich obszarów głosowania mają osobny słownik zgodności. [Contours administratifs 2022](https://etalab-datasets.geo.data.gouv.fr/contours-administratifs/2022/geojson/departements-1000m.geojson) · [Licence Ouverte 2.0](https://www.etalab.gouv.fr/licence-ouverte-open-licence/)
- Chorwacja korzysta z warstwy županije w rejestrze RPJ Državna geodetska uprava (DGU), opublikowanej w HAKOM. Identyfikatorem jest `ZU_RB`. Internetową migawkę pobrano w listopadzie 2026 r. [Dane DGU i Otvorena dozvola](https://data.gov.hr/ckan/hr/dataset/upravne-jedinice-inspire) · [Warstwa HAKOM](https://ekarta.hakom.hr/server/rest/services/DGU/RPJ/MapServer/6)
- Irlandia korzysta z National Electoral Boundaries 2023 Tailte Éireann. Import grupuje wyspy i kontynentalne części każdej jednostki według nazwy okręgu. [Tailte Éireann i licencja CC BY 4.0](https://www.arcgis.com/home/item.html?id=a37ad6a3a6ff47e4a5a0ff313b418448)
- Włochy korzystają z warstwy Istat `Circo_Camera_2020` opublikowanej dla wyborów 2022. Import wiąże kody `CIRC_COD` z numerami obszarów w archiwum Izby. [Istat, bazy geograficzne](https://www.istat.it/notizia/le-basi-geografiche-dei-nuovi-collegi-elettorali-2/) · [Warunki Istat](https://www.istat.it/note-legali/)
- Litwa korzysta z otwartych danych Registrų centras. Migawka ma datę utworzenia 3 listopada 2026 r. Importer rozwija urzędowe skróty nazw, sprawdza datę rejestracji jednostki i wyłącza miasto Wilno, gdzie archiwum VRK agreguje również diasporę. [Adresų registro i licencja CC BY 4.0](https://data.gov.lt/datasets/1345/)
- Holandia korzysta z warstwy CBS `gemeente_gegeneraliseerd` za 2023 r. Przypisanie 342 gmin do ich kieskring pochodzi z pary kodów `RegioCode` i `OuderRegioCode` w archiwum Kiesraad. Kod NBSB jest jednostką głosowania zagranicznego. [CBS, geografia](https://www.cbs.nl/nl-nl/dossier/nederland-regionaal/geografische-data/) · [PDOK, WFS i licencja CC BY 4.0](https://service.pdok.nl/cbs/gebiedsindelingen/2023/wfs/v1_0?service=WFS&request=GetCapabilities) · [Archiwum Kiesraad](https://data.overheid.nl/en/dataset/verkiezingsuitslag-tweede-kamer-2023)
- Szwecja korzysta z granic obwodów ze wszystkich 21 län i tabeli końcowych wyników według obwodu Valmyndigheten. Połączenie po kodzie obwodu przypisuje także jednostki w hrabstwach podzielonych na kilka okręgów parlamentarnych. Wydawca pozwala ponownie używać danych z podaniem źródła. [Dane wyborów 2022](https://www.val.se/valresultat-och-statistik/statistik-och-data/radata-fran-val-2002-2022) · [Warunki Valmyndigheten](https://www.val.se/valresultat-och-statistik/statistik-och-data/om-var-oppna-data)

Wtyczka dostarcza przeliczone, uproszczone wielokąty WGS84. Importer uzgadnia wspólne krawędzie wszystkich jednostek jednocześnie i sprawdza poprawność pokrycia. Niewielkie części sporne, które w danych źródłowych należą do dwóch jednostek, pozostawia bez przypisania. Transformacja układu współrzędnych, grupowanie części terytorium, generalizacja linii oraz zaokrąglenie współrzędnych do pięciu miejsc (z zachowaniem dokładności nowych węzłów wspólnych granic) są zmianami dokonanymi przez LimeControl. Dla podkładów referencyjnych przy dokładnej ocenie przystanku przy granicy warto sprawdzić geometrię urzędową z rocznika wyborów. Warunki [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) mają zastosowanie do oznaczonych źródeł.

## Odtworzenie

Instalacja wtyczki i odczyt mapy działają offline. Importer służy do przygotowania danych w repozytorium. Wymaga PHP CLI i Pythona 3.11 lub nowszego. Zestaw odtworzono z Shapely 2.2.0, pyproj 3.8.0 i pyshp 3.1.9.

```sh
python3 -m venv /tmp/lcep-map-venv
/tmp/lcep-map-venv/bin/pip install 'shapely==2.2.0' 'pyproj==3.8.0' 'pyshp==3.1.9'
/tmp/lcep-map-venv/bin/python scripts/election-maps/import-international.py /tmp/lcep-map-input --download
php tests/international_election_map.php
```

Aby odtworzyć jeden kraj z wcześniej pobranych surowych plików, wykonaj np. `python scripts/election-maps/import-international.py /tmp/lcep-map-input SE` w przygotowanym środowisku. Importer porównuje SHA-256 ze stanem zapisanym w manifeście. Zmiana pliku urzędu wymaga sprawdzenia daty, jednostek, powiązania z konkretnymi wyborami i warunków użycia przed aktualizacją manifestu. Lista dopuszczonych wyborów jest zamknięta dla każdego kraju. [Adresy źródeł i SHA-256](../scripts/election-maps/international-sources.json)
