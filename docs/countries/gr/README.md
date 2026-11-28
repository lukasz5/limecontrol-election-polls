# Grecja · Βουλευτικές εκλογές · 25 czerwca 2023 r.

Przykład obejmuje **Επικράτεια** (wynik ogólnokrajowy) i **Α' Αθηνών** (okręg wyborczy Ateny A). Identyfikator `GR:D:05` jest lokalnym identyfikatorem LimeControl. Człon `05` odpowiada pozycji 5 w wykazie okręgów **Υπουργείο Εσωτερικών**. Jest to okręg parlamentarny `Εκλογική Περιφέρεια`. [Wykaz i pliki ministerstwa](https://www.ypes.gr/lipsi-archeion-apotelesmaton-ethnikon-eklogon/archeia-apotelesmaton-ethnikon-eklogon-25is-iouniou-2023/).

| Zakres | Głosujący | Έγκυρα ψηφοδέλτια | Άκυρα ψηφοδέλτια | Λευκά ψηφοδέλτια |
| --- | ---: | ---: | ---: | ---: |
| Επικράτεια | 5 273 699 | 5 215 207 | 32 219 | 26 273 |
| Α' Αθηνών | 221 478 | 219 107 | 1 189 | 1 182 |

Dane wejściowe są ręcznym wyciągiem z orzeczenia **Άρειος Πάγος** 174/2023. Numery stron odnoszą się do numeracji drukowanej w orzeczeniu. Str. 5 zawiera ogólnokrajowe sumy, str. 7 bilans i 28 pozycji okręgu, a str. 66 podział 300 mandatów przyjęty przez **Ανώτατη Εφορευτική Επιτροπή** w decyzji 2/2023. [Orzeczenie 174/2023](https://www.areiospagos.gr/ekloges_2023_june/174_2023_merged_signed.pdf).

Bilans krajowy pochodzi w całości ze str. 5 i uwzględnia głosowanie za granicą. Str. 6 pokazuje osobno **Εκλογική Περιφέρεια Εξωτερικού**. Przykład przechowuje krajowy bilans i podział mandatów, a głosy na poszczególne listy tylko dla Aten A. Pozostałe okręgi, zagranica jako osobny rekord, podziały gminne i obwody głosowania są poza zakresem tego wyciągu. Archiwum **Υπουργείο Εσωτερικών** zawiera oddzielne pliki okręgów. Szczegółowość ich zawartości wymaga osobnej weryfikacji. [Archiwum Υπουργείο Εσωτερικών](https://www.ypes.gr/lipsi-archeion-apotelesmaton-ethnikon-eklogon/archeia-apotelesmaton-ethnikon-eklogon-25is-iouniou-2023/).

## Odtworzenie

W katalogu głównym repozytorium uruchom poniższe polecenia. Wystarczy PHP CLI 7.3 lub nowszy. Praca na dołączonym pliku nie wymaga połączenia z siecią.

```sh
php scripts/countries/gr/import.php > /tmp/limecontrol-gr-2023-06-25.json
php tests/countries/gr/parliamentary_results.php
```

Aby odtworzyć plik wejściowy z publikacji, przepisz liczby ze wskazanych stron do kopii pliku `LimeControlElectionPolls/data/countries/gr/2023-06-25-areios-pagos.json`. Zachowaj greckie nazwy i format liczb z kropką jako separatorem tysięcy. Uruchom `php scripts/countries/gr/import.php /ścieżka/do/kopii.json`. Skrypt zwraca JSON z liczbami całkowitymi, identyfikatorami obszarów i informacją o źródle. Sprawdza sumy kategorii kart, głosów na listy w okręgu i krajowych mandatów. Test porównuje wynik z wartościami wpisanymi osobno na podstawie opublikowanych tabel.

Kod PHP udostępnia ten sam wynik przez `LcepGrParliamentaryResults::load()`. Przykład uruchamia się samodzielnie.
