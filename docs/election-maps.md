# Mapa wyborów i kampanii

W lokalnym planerze otwórz **Mapa wyborów i kampanii**. Wybierz wybory oraz listę, partię lub kandydata. Kliknij jednostkę na mapie albo wybierz ją w polu **Obszar wyników**. Pod mapą pojawi się tabela źródłowa oraz lista wydarzeń i przystanków przypisanych do tej jednostki. Filtry dat dotyczą działań kampanii. Wybory zachowują swój historyczny wynik i podział obszaru. Formularz, granice i tabela działają także po wyłączeniu JavaScriptu.

Przykład dla Mazowsza. Wybierz polskie sejmiki 2024 i okręg nr 1 w województwie mazowieckim. W tabeli KO ma 131 121 głosów z 261 250 ważnych, czyli 50,19%. Po wybraniu tego komitetu kolor okręgu znajdzie się w przedziale od 50% do poniżej 75%. Ustaw daty własnej kampanii, aby poniżej zobaczyć, które jej spotkania i przystanki przypadły w granicach tego historycznego okręgu. [Polska, źródła i sposób uzgodnienia](polish-election-map.md)

## Jak czytać działania na mapie

- Romb oznacza miejsce wydarzenia z potwierdzonymi współrzędnymi. Współrzędne pochodzą z przystanku powiązanego z tym wydarzeniem w dniu objętym jego terminem. Kilka punktów jednego spotkania liczy się w obrębie jednostki jako jedno wydarzenie.
- Przerywany obrys oznacza obszar wpisany w kalendarzu, gdy można go przyporządkować do jednej jednostki danych wyborczych. Przy braku współrzędnych pochodzenie przypisania widać na liście. Wydarzenie o zasięgu krajowym albo obejmującym kilka okręgów pozostaje na liście działań całej kampanii.
- Punkty trasy odpowiadają zapisanym przystankom. Linie łączą kolejne znane punkty jednego dnia. Brakujące współrzędne przerywają linię. Licznik tras w wybranej jednostce wymaga przynajmniej jednego przystanku w jej wnętrzu. Punkt dokładnie na krawędzi jest wykazany osobno. Przy ocenie lokalizacji blisko granicy warto sprawdzić adres w źródle urzędowym, ponieważ geometria mapy jest uproszczona.
- Widok całego kraju zaczyna się od obszaru głównego. W przypadku wysp i terytoriów zamorskich wybierz jednostkę w formularzu. Wynik, geometria i działania będą widoczne razem w zbliżeniu. Przyciski nad mapą umożliwiają dalsze powiększanie i przesuwanie.
- Kolor oznacza wartość miernika podanego przy legendzie. Szary obszar oznacza brak wartości dla tego wyboru. Pozycje bez geometrii są dostępne przez wybór obszaru wyników. Mapa podaje osobno źródło danych liczbowych i pochodzenie przebiegu granic.

## Jak czytać podgląd centrali

Centrala otwiera mapę z pulpitu **Centrale i zespoły**. Pokazane działania pochodzą z zestawień opublikowanych przez połączone sztaby. Przy każdym wydarzeniu i dniu trasy widnieje nazwa zespołu. Pole **Sztab** pozwala przełączyć się z widoku zbiorczego na działania jednego zespołu. Lokalny redaktor wybiera wydarzenia i dane lokalizacyjne oraz zatwierdzone dni tras, które mają wejść do zestawienia. W centrali przystanki są ponumerowane. Wycofanie zestawienia usuwa działania z mapy centrali. [Publikacja i uprawnienia](coordination.md)

## Wybory, jednostki i mierniki

W Polsce warstwy sejmikowe obejmują wszystkie 85 okręgów zarówno w 2018, jak i w 2024 r. Każdy rocznik ma oddzielną geometrię, opartą na PRG i protokołach PKW. Wyniki rad i wyborów włodarzy są dostępne w archiwum tabelarycznym. [Dokumentacja sejmików](polish-election-map.md) · [Archiwum PKW](../data/README.md)

Niemiecka mapa łączy 299 okręgów Bundestagu z 2025 r. z udziałem partii w ważnych drugich głosach. Przykładowo GRÜNE zdobyli w okręgu Flensburg – Schleswig 30 595 z 191 894 takich głosów, czyli 15,94%. Tabela rozdziela pierwsze i drugie głosy. [Granice Die Bundeswahlleiterin](https://www.bundeswahlleiterin.de/bundestagswahlen/2025/wahlkreiseinteilung/downloads.html)

Amerykańska mapa prezydencka obejmuje 50 stanów i Dystrykt Kolumbii. Kolor pokazuje udział kandydata w głosowaniu powszechnym w 2024 r. Głosy elektorskie mają oddzielną kolumnę w tabeli. [Granice U.S. Census Bureau](https://www.census.gov/geographies/mapping-files/2024/geo/carto-boundary-file.html) · [Wyniki FEC](../data/usa.md)

W pozostałych krajach typ jednostki zależy od wyborów. We Francji w wyborach prezydenckich dane na mapie pochodzą z departamentów i terytoriów. W Hiszpanii zakres archiwum pozwala pokazać frekwencję w okręgach do Kongresu. W Luksemburgu dostępny miernik to udział w mandatach. Część map wykorzystuje podkład poglądowy lub późniejszą geometrię referencyjną. Przy każdej warstwie podano jej pochodzenie. Szczegóły obejmują też zakres archiwum Rumunii i Grecji oraz metodę odtworzenia podziału na Malcie. [19 modułów europejskich](international-election-maps.md) · [Cypr, Estonia, Luksemburg, Łotwa i Słowenia](extra-election-maps.md) · [Grecja i Malta](mediterranean-election-maps.md)

Zestawienie współczesnej trasy z wcześniejszym głosowaniem odpowiada na pytanie, gdzie znajdowały się spotkania względem dawnego podziału i wyników. Do wnioskowania o zmianie poparcia potrzebne są porównywalne pomiary w różnych terminach. [Raport z dwóch fal](committee-report.md)
