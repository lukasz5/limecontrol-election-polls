# LimeControl Elections

Komitet może założyć kampanię, wybrać kraj i obszar, a następnie prowadzić kalendarz, zadania, trasy i budżet. Dwie fale sondażu można podłączyć później. Planer korzysta z archiwów 27 państw UE, Szwajcarii i USA. [Strona produktu](https://limecontrol.eu/elections/)

## Wersja 0.13.0

W **Mapie wyborów i kampanii** wybierz wybory, listę lub kandydata i okres pracy sztabu. Kliknij jednostkę, żeby zestawić jej historyczny wynik z wydarzeniami i przystankami tras. Polska ma osobne granice dla 85 okręgów sejmikowych z 2018 i 2024 r. Zakres geograficzny i miara dla każdego kraju są opisane przy mapie. [Instrukcja i źródła](../docs/election-maps.md)

Lokalny sztab prowadzi własny planer. Może przyjąć wytyczne i przydział budżetu od centrali, a następnie udostępnić jej wybrane wydarzenia i zatwierdzone trasy. Centrala może zobaczyć zespoły na wspólnej mapie. Zespół może wycofać swoje zestawienie. [Obsługa centrali](../docs/coordination.md) · [Materiały kampanii i ustawienia usług](../docs/materials.md)

## Pobranie i instalacja

1. Pobierz [instalator 0.13.0 ZIP](https://github.com/lukasz5/limecontrol-election-polls/releases/download/v0.13.0/LimeControlElectionPolls-0.13.0.zip). W menedżerze wtyczek LimeSurvey wybierz **Wgraj i zainstaluj**, a następnie aktywuj wtyczkę.
2. Otwórz **Planery kampanii**, wybierz kraj i obszar, dodaj wydarzenie oraz trasę dnia. [Instrukcja planera](../docs/planner.md)
3. Do przećwiczenia sondażu pobierz dwie przykładowe ankiety LSS z [plików wydania](https://github.com/lukasz5/limecontrol-election-polls/releases/tag/v0.13.0). Po imporcie i aktywacji ankiet wybierz w kampanii **Podłącz fale sondażu**. [Przykładowy raport modułu Polska](https://limecontrol.eu/elections/poland/#report)

Na LimeSurvey CE 6.17.19 i 7.11.0 sprawdziliśmy instalację od zera oraz aktualizację z wersji 0.11.0 i 0.12.0. [Raport kwalifikacji i SHA-256](../tests/qualification.json) · [Instrukcja budowy](../CONTRIBUTING.md)
