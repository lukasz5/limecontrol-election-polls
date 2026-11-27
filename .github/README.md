# LimeControl Elections

LimeControl Elections pomaga komitetowi prowadzić kampanię. Koordynator planuje wydarzenia, wyznacza osoby odpowiedzialne i terminy zadań. Po wydarzeniu wpisuje rzeczywiste koszty i sprawdza, o ile różnią się od planu. Wszystko odbywa się we własnej instalacji LimeSurvey. [Strona produktu](https://limecontrol.eu/sondaze-wyborcze/)

## Moduł Polska

Po skonfigurowaniu projektu z dwiema anonimowymi ankietami komitet może korzystać z planera jeszcze przed pierwszym wywiadem. W przykładzie debaty wynajem sali i przygotowanie materiałów kosztowały razem o 199,80 zł więcej, niż zaplanowano. [Zobacz przykład planera i budżetu](https://limecontrol.eu/sondaze-wyborcze/polska/#planner)

Po obu falach komitet może zestawić swój kalendarz i wydatki ze zmianą deklarowanego poparcia w wybranych obszarach. Pracownia ma do dyspozycji archiwum PKW i osobny tryb exit poll. [Przykładowy raport dla dwóch powiatów](https://limecontrol.eu/sondaze-wyborcze/polska/#report)

## Pobranie i instalacja

1. Pobierz [ZIP wtyczki 0.7.0](https://github.com/lukasz5/limecontrol-election-polls/releases/download/v0.7.0/LimeControlElectionPolls-0.7.0.zip). W LimeSurvey wybierz **Konfiguracja → Wtyczki → Wgraj i zainstaluj**, a następnie aktywuj wtyczkę.
2. Zaimportuj dwie ankiety ćwiczeniowe dostępne w [plikach wydania](https://github.com/lukasz5/limecontrol-election-polls/releases/tag/v0.7.0). Każdą falę zaimportuj jako osobną ankietę.
3. W narzędziu **Sondaże wyborcze** połącz fale w jednym projekcie. Sposób przypisania pytań i odczytu wyników znajdziesz w [instrukcji wtyczki](https://github.com/lukasz5/limecontrol-election-polls/blob/main/README.md).

Instalację i aktualizację do 0.7.0 sprawdzono lokalnie na LimeSurvey CE 6.17.19 i 7.11.0. Kod jest udostępniony na licencji GPL-2.0-or-later. Informacje o odtworzeniu ZIP, pochodzeniu danych i testach są w [instrukcji dla deweloperów](https://github.com/lukasz5/limecontrol-election-polls/blob/main/CONTRIBUTING.md).
