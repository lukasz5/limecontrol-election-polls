# LimeControl Elections

LimeControl Elections wspiera pracownie badawcze i komitety wyborcze. Pracownia porównuje dwie fale sondażu. Komitet widzi zmiany poparcia na tle wydarzeń i kosztów kampanii. Odrębny tryb służy do prowadzenia exit poll. Wtyczka działa w instalacji LimeSurvey. [Strona produktu](https://limecontrol.eu/sondaze-wyborcze/)

## Moduł Polska

Pierwszy dostępny moduł zawiera historyczne karty i wyniki wyborów samorządowych z archiwum PKW. Zobacz, jak odczytać zmianę poparcia i koszty w przykładowym raporcie dla dwóch powiatów. [Opis modułu Polska i pilotażu dla pracowni](https://limecontrol.eu/sondaze-wyborcze/polska/)

## Pobranie i instalacja

1. Pobierz [ZIP wtyczki 0.7.0](https://github.com/lukasz5/limecontrol-election-polls/releases/download/v0.7.0/LimeControlElectionPolls-0.7.0.zip). W LimeSurvey wybierz **Konfiguracja → Wtyczki → Wgraj i zainstaluj**, a następnie aktywuj wtyczkę.
2. Zaimportuj dwie ankiety ćwiczeniowe dostępne w [plikach wydania](https://github.com/lukasz5/limecontrol-election-polls/releases/tag/v0.7.0). Każdą falę zaimportuj jako osobną ankietę.
3. W narzędziu **Sondaże wyborcze** połącz fale w jednym projekcie. Sposób przypisania pytań i odczytu wyników znajdziesz w [instrukcji wtyczki](https://github.com/lukasz5/limecontrol-election-polls/blob/main/README.md).

Instalację i aktualizację do 0.7.0 sprawdzono lokalnie na LimeSurvey CE 6.17.19 i 7.11.0. Kod jest udostępniony na licencji GPL-2.0-or-later. Informacje o odtworzeniu ZIP, pochodzeniu danych i testach są w [instrukcji dla deweloperów](https://github.com/lukasz5/limecontrol-election-polls/blob/main/CONTRIBUTING.md).
