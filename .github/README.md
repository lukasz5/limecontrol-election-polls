# LimeControl Elections

LimeControl Elections pomaga komitetowi prowadzić kampanię. Koordynator planuje wydarzenia, wyznacza osoby odpowiedzialne i terminy zadań. Po wydarzeniu wpisuje rzeczywiste koszty i sprawdza, o ile różnią się od planu. Wszystko odbywa się we własnej instalacji LimeSurvey. [Strona produktu](https://limecontrol.eu/sondaze-wyborcze/)

Prace nad 0.12.0 obejmują centralę z osobnymi budżetami zespołów, mapy we wszystkich modułach krajowych oraz integracje materiałów. [Instrukcja centrali](../docs/coordination.md) · [Materiały i ustawienia usług](../docs/materials.md)

## Moduł Polska

Komitet może założyć kampanię i od razu planować zadania, budżet oraz trasę dnia. Na mapie sprawdzi dojazdy i czas postoju przed umówionym spotkaniem, a następnie może zatwierdzić proponowaną kolejność. Po zatwierdzeniu planu ekipa może otworzyć trasę na telefonie i oznaczać odwiedzone przystanki. Dwie fale sondażu można podłączyć później do tej samej kampanii. W przykładzie debaty wynajem sali i przygotowanie materiałów kosztowały razem o 199,80 zł więcej, niż zaplanowano. [Zobacz przykład planera i budżetu](https://limecontrol.eu/sondaze-wyborcze/polska/#planner)

Po obu falach komitet może zestawić swój kalendarz i wydatki ze zmianą deklarowanego poparcia w wybranych obszarach. Pracownia ma do dyspozycji archiwum PKW i osobny tryb exit poll. [Przykładowy raport dla dwóch powiatów](https://limecontrol.eu/sondaze-wyborcze/polska/#report)

W wersji rozwojowej 0.13.0 lokalny planer i centrala mają wspólną mapę historycznych wyników, wydarzeń i przystanków tras. [Instrukcja dla tej wersji](../docs/election-maps.md)

## Pobranie i instalacja

1. Pobierz [ZIP wtyczki 0.11.0](https://github.com/lukasz5/limecontrol-election-polls/releases/download/v0.11.0/LimeControlElectionPolls-0.11.0.zip). W LimeSurvey wybierz **Konfiguracja → Wtyczki → Wgraj i zainstaluj**, a następnie aktywuj wtyczkę.
2. Otwórz **Planery kampanii** w menu administracyjnym i wybierz kraj oraz lokalny obszar kampanii. Oficjalne wyniki znajdziesz w planerze od razu po utworzeniu kampanii. [Kraje i zakres danych](../docs/countries.md) Dodaj wydarzenie i trasę dnia. [Instrukcja planera](../docs/planner.md)
3. Aby przećwiczyć sondaż, zaimportuj dwie ankiety ćwiczeniowe dostępne w [plikach wydania](https://github.com/lukasz5/limecontrol-election-polls/releases/tag/v0.11.0). Każdą falę zaimportuj jako osobną ankietę.
4. Otwórz tę samą kampanię i wybierz **Podłącz fale sondażu**. Sposób przypisania pytań i odczytu wyników znajdziesz w [instrukcji wtyczki](https://github.com/lukasz5/limecontrol-election-polls/blob/main/README.md).

Instalację i aktualizację do 0.11.0 sprawdzono na LimeSurvey CE 6.17.19 i 7.11.0. [Wyniki czterech testów instalacji](https://github.com/lukasz5/limecontrol-election-polls/actions/runs/46134752474). Kod jest udostępniony na licencji GPL-2.0-or-later. Informacje o odtworzeniu ZIP, pochodzeniu danych i testach są w [instrukcji dla deweloperów](https://github.com/lukasz5/limecontrol-election-polls/blob/main/CONTRIBUTING.md).
