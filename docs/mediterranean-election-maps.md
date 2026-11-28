# Malta i Ateny A na mapie wyborów

## Malta, 26 marca 2022

Plik `data/election-maps/mediterranean/MT.json` obejmuje 13 okręgów wyborczych. Kolor pokazuje odsetek ważnych pierwszych preferencji oddanych na kandydatów danej afiliacji. Łączny mianownik wynosi 295 248. Wyniki pochodzą z archiwum komitetów wtyczki i są pobierane osobno od geometrii. Historyczny skład okręgów pochodzi z wykazu parlamentu dla XIV kadencji. [Parlament Malty](https://www.parlament.mt/en/14th-leg/electoral-districts/) · [Komisja Wyborcza](https://electoral.gov.mt/Media/Default/Documents/GEElectionReport/GE_Election_Report.pdf)

Volt wystawił kandydatów w okręgach 8–11, a niezależni wystartowali w okręgach 1–3 oraz 10–13. Na pozostałych obszarach mapa pokazuje brak danej afiliacji. [Kummissjoni Elettorali, pełna lista nominacji według okręgu](https://electoral.gov.mt/pr3-06-03-22-en)

LimeControl scalił urzędowe poligony 63 miejscowości należących w całości do jednego okręgu. W pięciu dalszych miejscowościach odtworzył przybliżone linie podziału z kartograficznego opracowania obwieszczenia nr 20 590 z 16 marca 2021. Są to Ħaż-Żebbuġ, Fgura, Luqa, Naxxar i San Pawl il-Baħar. Metoda zachowuje położenie Gozo i Comino oraz wydzielone części Ħal Farruġ i Burmarrad. Bezludna Filfla figuruje w zbiorze geograficznym osobno od 68 miejscowości i pozostaje poza warstwą. [Granice Research Innovation Unit](https://riu.gov.mt/malta-local-and-regional-lau2/) · [Mapa DHoggard i odniesienie do obwieszczenia](https://commons.wikimedia.org/wiki/File:Malta_general_election_2022.png)

Importer kalibruje położenie rastra za pomocą zapisanego przekształcenia afinicznego. Parametry dopasowano do brzegu głównej wyspy w EPSG:3857, z odrzuceniem 17% największych odchyleń w każdej iteracji dopasowania. Współrzędne zachowują wspólne krawędzie miejscowości. Na kontrolnym porównaniu obrysu z linią brzegową mediana odchylenia wyniosła około 14 m, a 95. percentyl około 44 m w terenie. Dokładność linii wewnętrznych zależy także od generalizacji oryginalnej mapy. Przy granicy rozstrzygające jest przypisanie adresu w rejestrze wyborczym.

Test porównuje dwie współrzędne z niezależnych pomiarów Malta Communications Authority z I kwartału 2023. Triq il-Masgar w Ħal Farruġ (I99) leży w 5. okręgu, a Triq Manuel Bonnici w Burmarrad (I81) w 11. Te same testy przypisują centrum Luqi do 6. okręgu, a St. Paul's Bay do 12. [MCA, załącznik 1](https://www.mca.org.mt/sites/default/files/Predefined%20EMF%20Audits_Quarterly%20Report_Q1%202023.pdf)

**Autorzy i warunki redystrybucji warstwy MT.** Research Innovation Unit, „Malta Local and Regional Councils (LAU2)”, 2023, zezwala na publiczne użycie z podaniem źródła. DHoggard, „Malta general election 2022.png”, 2023, udostępnił opracowanie na Creative Commons Attribution-ShareAlike 4.0 International. LimeControl dopasował obraz do współrzędnych, zwektoryzował pięć podziałów, scalił je z miejscowościami i uprościł granice. Pochodną geometrię MT można wykorzystywać również komercyjnie. Przy udostępnianiu należy zachować autorstwo, odnośniki do źródeł i licencji oraz wskazać zmiany. Dalsze opracowania warstwy podlegają tej samej lub zgodnej licencji. [Research Innovation Unit](https://riu.gov.mt/malta-local-and-regional-lau2/) · [DHoggard, plik źródłowy](https://commons.wikimedia.org/wiki/File:Malta_general_election_2022.png) · [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/)

## Grecja, 25 czerwca 2023

Archiwum udostępnia 219 107 ważnych głosów oddanych na 28 list w okręgu Ateny A. Okręg pokrywa się z gminą Ateny. LimeControl scalił siedem jednostek miejskich z publikacji miasta datowanej na 6 października 2023, uprościł wspólny obrys w EPSG:2100 i przeliczył współrzędne na WGS84. Zasięg mapy odpowiada lokalnej tabeli głosów w orzeczeniu 174/2023. Zbiorcza tabela Grecji opisuje mandaty i pozostaje dostępna w archiwum. [Greckie Ministerstwo Spraw Wewnętrznych, wykaz okręgów](https://www.ypes.gr/elections/ethnikes-ekloges/vouleutikes-ekloges/endiaferoyn-toys-syndyasmoys) · [Areios Pagos, orzeczenie 174/2023](https://www.areiospagos.gr/ekloges_2023_june/174_2023_merged_signed.pdf)

**Autor i warunki redystrybucji warstwy GR.** Δήμος Αθηναίων (Miasto Ateny), „Δημοτικές Κοινότητες Δήμου Αθηναίων”, 2023. Przy dalszym udostępnianiu zachowaj oznaczenie autora i opisz wprowadzone zmiany. Licencja danych źródłowych pozwala na użycie komercyjne. [Katalog miasta Ateny](https://opendata.cityofathens.gr/dataset/gis-athens-26fc7f34-6439-11ee-88f1-0242ac120004) · [CC BY 3.0 GR](https://creativecommons.org/licenses/by/3.0/gr/)

## Odtworzenie

Pobierz trzy oryginalne pliki. Importer działa lokalnie i sprawdza sumy kontrolne wejść. W paczce miasta Ateny odczytuje oryginalny ZIP zasobu 360. [Ateny, pakiet źródłowy](https://opendata.cityofathens.gr/dataset/037086f0-5782-419b-a05f-439ef98171fb/resource/7bf69af8-7f3b-4bf9-b1fb-c30ea4d9e2d9/download/gis-athens-26fc7f34-6439-11ee-88f1-0242ac120004-8cnh6wpe.zip) · [Malta LAU2, plik SHP](https://riu.gov.mt/wp-content/uploads/2023/10/Malta-LAU2.zip) · [Mapa okręgów, PNG](https://upload.wikimedia.org/wikipedia/commons/1/1d/Malta_general_election_2022.png)

W środowisku z Pythonem 3.12 i pakietami `numpy`, `shapely>=2.1`, `pyproj`, `pyogrio`, `Pillow`, `scipy` oraz `rasterio` wykonaj poniższe polecenia z katalogu repozytorium.

```sh
python scripts/import-mediterranean-election-maps.py \
  --athens-zip athens.zip \
  --malta-localities Malta-LAU2.zip \
  --malta-map Malta_general_election_2022.png
php tests/mediterranean_election_map.php
```
