# HR · Izbori za predsjednika Republike Hrvatske 2024./2025.

Katalog obejmuje obie tury wyborów prezydenckich, przeprowadzone 29 grudnia 2024 r. i 12 stycznia 2025 r. Dane pochodzą z archiwum otwartych danych opublikowanego przez **Državno izborno povjerenstvo Republike Hrvatske (DIP)**. Import sumuje wyniki z 6 755 miejsc głosowania w każdej turze, w tym z miejsc specjalnych. [Katalog otwartych danych DIP](https://www.izbori.hr/site/UserDocsImages/478) · [Rezultati.zip](https://www.izbori.hr/site/UserDocsImages/2024/Izbori_za_predsjednika_Republike_Hrvatske/Rezultati/Otvoreni%20podaci/Rezultati.zip)

Każda tura ma 23 pozycje. Kod `HR` oznacza ogólnokrajowy wynik wyborów łącznie z głosami oddanymi za granicą. Kody `HR:01`–`HR:20` odpowiadają numerom żupanii (županije) w CSV, a `HR:21` oznacza **Grad Zagreb**. Kod `HR:inozemstvo` to osobna pozycja dla głosowania poza krajem, z pustym numerem żupanii w źródle. DIP publikuje także wiersze dla pojedynczych miejsc głosowania (biračka mjesta) opisanych przez `Grad/općina/država`. Ten katalog udostępnia agregaty krajowe i regionalne. [Raport DIP, s. 3–26](https://www.izbori.hr/site/UserDocsImages/2024/Izbori_za_predsjednika_Republike_Hrvatske/Rezultati/Predsjednik%202024.%20Izvje%C5%A1%C4%87e%20o%20provedenim%20izborima.pdf)

Katalog zachowuje osobno **Glasovalo birača** i **Glasovalo birača (po listićima)**, ponieważ DIP podaje różne liczby dla tych kategorii. **Važeći listići** i **Nevažeći listići** razem dają liczbę kart oddanych. Suma **Broj glasova** dla kandydatów daje liczbę kart ważnych. Import pracuje na liczbach całkowitych. Kolumny z procentami z pierwszej tury pomija, dzięki czemu agregaty nie zależą od zaokrągleń. [Decyzja DIP z 30 grudnia 2024 r., I–II](https://www.izbori.hr/site/UserDocsImages/2024/Izbori_za_predsjednika_Republike_Hrvatske/Rezultati/Odluka%20o%20potpunim%20rezultatima%20izbora%20za%20predsjednika%20RH.pdf) · [Decyzja DIP z 16 stycznia 2025 r., I–II](https://www.izbori.hr/site/UserDocsImages/2024/Izbori_za_predsjednika_Republike_Hrvatske/Rezultati/Odluka%20o%20Kona%C4%8Dnim%20rezultatima%20izbora%20za%20predsjednika%20Republike%20Hrvatske.pdf)

## Odtworzenie i test

Uruchom z katalogu głównego repozytorium. Import wymaga Pythona 3.9 lub nowszego. Skrypt sprawdza SHA-256 archiwum i czyta z niego `rezultati_1krug.csv` oraz `rezultati_2krug.csv`. W teście offline PHP CLI porównuje wyniki krajowe obu tur z decyzjami DIP oraz sprawdza przykłady terytorialne z raportu DIP (s. 5, 25 i 26).

```sh
set -eu
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
curl -fL 'https://www.izbori.hr/site/UserDocsImages/2024/Izbori_za_predsjednika_Republike_Hrvatske/Rezultati/Otvoreni%20podaci/Rezultati.zip' -o "$work/Rezultati.zip"
python3 scripts/countries/hr/import-presidential.py "$work/Rezultati.zip" > "$work/presidential-2024-2025.json"
cmp "$work/presidential-2024-2025.json" LimeControlElectionPolls/data/countries/hr/presidential-2024-2025.json
php tests/countries/hr/presidential.php
```

## Odczyt katalogu

Moduł działa lokalnie jako samodzielny katalog PHP. Wywołanie `election()` zwraca metadane, chorwackie etykiety i dane obu tur. `result()` zwraca rekord wybranej tury i terytorium.

```php
require 'LimeControlElectionPolls/src/Countries/HR/PresidentialCatalog.php';

$country = \LimeControlElectionPolls\Countries\HR\PresidentialCatalog::result(2);
$zagreb = \LimeControlElectionPolls\Countries\HR\PresidentialCatalog::result(2, 'HR:21');
```
