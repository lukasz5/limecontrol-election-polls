# Planer kampanii

W menu administracyjnym LimeSurvey otwórz **Planery kampanii**. Wybierz **Kraj kampanii**, kliknij **Wczytaj obszary kraju** i wskaż obszar pod nazwą kraju. Wpisz nazwę i kliknij **Utwórz kampanię**. W Polsce otwórz **Archiwum PKW**, a w pozostałych krajach **Wyniki wyborów**. Możesz zmienić wybory, turę i obszar oglądanego wyniku. Wybór w archiwum dotyczy tylko przeglądania. [Zakres poszczególnych archiwów](countries.md) Kalendarz, zadania, budżet i trasy są dostępne od chwili utworzenia kampanii. Administrator może nadać koordynatorowi globalne uprawnienie tworzenia w pozycji **Planer kampanii wyborczej**.

## Od wydarzenia do rozliczenia

1. Wybierz **Dodaj wydarzenie**. Podaj nazwę, daty rozpoczęcia i zakończenia, obszar, źródło informacji i status. Planer sugeruje walutę kraju. Przy tworzeniu samodzielnej kampanii właściciel może wybrać inną walutę. Wszystkie koszty w tej kampanii są zapisywane w jednej walucie. Kampanie z wersji 0.11 i wcześniejszych zachowują PLN. Możesz od razu wpisać osobę odpowiedzialną oraz planowany koszt, np. 1200,10 zł za wynajem sali. W polu kwoty wpisz `1200,10`.
2. Wybierz **Dodaj zadanie**, wpisz nazwę, osobę odpowiedzialną i termin. Przypisz zadanie do wydarzenia lub całej kampanii. Po podłączeniu sondażu możesz również przypisać zadanie do wybranej fali. Na przykład przygotowanie materiałów może należeć do debaty i mieć termin na dzień przed nią. Przygotowanie kwestionariusza może być powiązane z drugą falą, nawet gdy termin zadania przypada między falami.
3. W **Kalendarzu miesięcznym** wybierz dzień z wpisem, aby przejść do jego szczegółów. Obie fale oraz wielodniowe wydarzenia zajmują wszystkie dni od rozpoczęcia do zakończenia włącznie. **Lista terminów** pokazuje cały projekt w kolejności dat. Zmiana dat w ustawieniach fal aktualizuje kalendarz i położenie wpisów względem wywiadów.
4. Po realizacji edytuj istniejący wpis. Przy wydarzeniu zaznacz **Odbyło się**, a przy zadaniu **Zakończone**. Rzeczywisty koszt możesz uzupełnić, kiedy poznasz kwotę. Edycja wydarzenia aktualizuje również wydarzenie na osi czasu raportu badawczego.

## Trasa kampanii

W sekcji **Trasy kampanii** ustaw **Dzień trasy** i wybierz **Pokaż trasę**. Dla każdego przystanku wpisz miejscowość lub adres. Podaj kolejność, a jeśli godzina jest już ustalona, także czas wizyty. Możesz wybrać zapisane wydarzenie trwające tego dnia, aby w planie przejazdu pojawił się jego tytuł i odnośnik do kalendarza.

Przykładowo o 9.00 zespół odbiera materiały z drukarni, a o 10.30 dociera na spotkanie w bibliotece. Wybierz **Zapisz trasę**. Na zapisanej liście przy drukarni wybierz **Pokaż miejsce w Google Maps**, a przy bibliotece **Dojazd z poprzedniego przystanku w Google Maps**, aby otworzyć mapę przejazdu. Wtyczka zapisuje plan lokalnie. Dopiero otwarcie mapy przekazuje Google Maps lokalizację pierwszego punktu lub adresy obu przystanków wybranego odcinka. Po zmianie planu możesz dopisać przystanek, zmienić kolejność lub usunąć pozycję. Przy zmianie kolejności sprawdź także godziny. Kwoty rozliczasz przy wydarzeniach i zadaniach.

### Mapa dnia i propozycja przejazdu

1. Wybierz dzień i wpisz **Początek trasy**. Pierwszy punkt jest miejscem startu. Przy drukarni możesz wpisać 15 minut postoju, przy bibliotece godzinę spotkania 10.30 i 45 minut na jego przebieg. Pozostaw godzinę pustą przy wizytach, których porę można przesunąć.
2. Wybierz **Zapisz trasę**. W polskim module jednoznaczna nazwa miejscowości wskazuje jej punkt orientacyjny. W pozostałych krajach podaj współrzędne, aby nanieść przystanek na mapę. Do konkretnego budynku wpisz współrzędne albo użyj **Szukaj adresu w GUGiK**, wybierz trafienie i zapisz. Planer wskazuje numery przystanków, których jeszcze nie udało się umieścić na mapie.
3. Pod mapą odczytaj długość i czas poszczególnych odcinków, oczekiwanie, godzinę rozpoczęcia i zakończenia wizyty. Model lokalny mnoży odległość w linii prostej przez 1,30 i zakłada średnią 45 km/h. Jeśli administrator podłączył serwer OSRM, przycisk **Oblicz przejazd po drogach** wyznacza szacunki dla sieci drogowej. Oba tryby pomijają bieżący ruch.
4. Wybierz **Zaproponuj kolejność przejazdu**. Porównaj układ i godziny z zapisanym planem. Planer pozostawia pierwszy punkt na miejscu, zachowuje godziny spotkań i sprawdza, czy pozostałe wizyty mieszczą się między nimi. Pokazuje też przewidywane spóźnienia. Wykonalny zmieniony układ zapiszesz przyciskiem **Zastosuj proponowaną kolejność**. Powiązane wydarzenia i zadania nadal należą do tej samej kampanii.

Mapa lokalna i szacunki orientacyjne działają offline. Opcjonalne otwarcie podkładu ulic pobiera kafelki widocznego obszaru z OpenStreetMap. Lokalny kontur Polski pochodzi z warstwy Admin 0 Countries 1:50m projektu Natural Earth (public domain). [Dane i konfiguracja dostawców](route-providers.md) · [Natural Earth](https://www.naturalearthdata.com/downloads/50m-cultural-vectors/50m-admin-0-countries-2/)

### Trasa dla zespołu w terenie

1. W zakładce **Trasy kampanii** wybierz dzień i zapisz kolejność przystanków. Osoba z prawem edycji zatwierdza trasę dla zespołu, wpisując identyfikatory kont LimeSurvey osób, które mają ją realizować. Pustą listę można wykorzystać do pracy w gronie edytorów.
2. Skopiuj link z planera i przekaż go ekipie zwykłym kanałem. Po otwarciu na telefonie zaloguj się na wskazane konto. Na ekranie masz zatwierdzone miejsca i godziny, postęp całej ekipy oraz pierwszy nieodwiedzony punkt. Sam przydział do trasy daje dostęp do tego planu dnia i oznaczania wizyt.
3. Otwórz dojazd do wybranego przystanku w nawigacji. Możesz też otworzyć kolejne punkty zatwierdzonej trasy w kolejności przejazdu. Dłuższe trasy są dzielone na części dopasowane do limitu pośrednich punktów w przeglądarce mobilnej. Po zakończeniu wizyty wróć do wtyczki i oznacz punkt jako odwiedzony. Odśwież widok, aby zobaczyć oznaczenia pozostałych osób.
4. Zmiana planu roboczego trafia do ekipy dopiero po ponownym zatwierdzeniu. Przy zmianie kolejności zachowują się wizyty przy jednoznacznie rozpoznanych, niezmienionych przystankach. Możesz osobno zmienić listę odbiorców. Wycofanie udostępnienia zamyka dotychczasowy link.

Ekran terenowy można otworzyć przez HTTPS z telefonu, jeżeli telefon ma dostęp do danej instalacji LimeSurvey. Otwarcie nawigacji przekazuje wskazane miejsca dostawcy map. Zapisanie wizyty wymaga połączenia z instalacją.

## Późniejsze podłączenie sondażu

W tej samej kampanii wybierz **Podłącz fale sondażu**. Wskaż dwie różne, anonimowe ankiety, porównywalne pytania o wybór i następujące po sobie terminy fal. Fale podłącza właściciel kampanii lub superadministrator. Potrzebne są uprawnienia do odczytu odpowiedzi w obu ankietach i edycji treści pierwszej ankiety. Dane kampanii pozostają dostępne pod tym samym adresem. Po usunięciu podłączonej ankiety można nadal korzystać z planera i ponownie skonfigurować fale.

## Jak liczyć budżet

Przy wydarzeniu zapisuj jego bezpośrednie koszty. Wydatki przypisane do zadań wpisuj tylko przy tych zadaniach. Powiązanie zadania z wydarzeniem wskazuje, czego dotyczył wydatek. W podsumowaniu każda pozycja liczy się raz.

| Pozycja | Koszt planowany | Koszt rzeczywisty |
| --- | ---: | ---: |
| Debata – wynajem sali | 1 200,10 zł | 1 300,05 zł |
| Zadanie – przygotowanie materiałów | 250,25 zł | 350,10 zł |
| **Razem** | **1 450,35 zł** | **1 650,15 zł** |

W tym przykładzie wydano **199,80 zł ponad plan**. Pole puste oznacza kwotę jeszcze nieustaloną, a `0` oznacza potwierdzony brak kosztu. Jeśli brakuje kwot, budżet pokazuje sumy znanych wartości i liczbę braków. Łączna różnica między wykonaniem a planem pojawia się po uzupełnieniu obu kwot we wszystkich pozycjach. Wydarzenia przeniesione z wcześniejszej wersji mają początkowo puste pola kosztów.

## Dostęp osób z komitetu

W samodzielnie utworzonej kampanii właściciel lub superadministrator otwiera **Dostęp do kampanii**, wpisuje ID użytkownika LimeSurvey i wybiera **Odczyt planera** albo **Edycja planera**. Samo członkostwo pozwala korzystać z planera w ustalonym zakresie. Dostęp do odpowiedzi i raportów badawczych zależy dodatkowo od uprawnień do podłączonych ankiet.

W projektach utworzonych wcześniej z poziomu ankiety administrator nadaje osobie z komitetu prawo odczytu ankiety w każdej z dwóch fal projektu. W uprawnieniach globalnych LimeSurvey wybiera **Planer kampanii wyborczej** i zaznacza odczyt. Do dodawania i zmieniania wpisów potrzebna jest także aktualizacja. Taki zestaw uprawnień daje dostęp do kalendarza, osób odpowiedzialnych i budżetu bez udostępniania odpowiedzi ankietowych ani eksportu wyników.

W polu osoby odpowiedzialnej można podać imię i nazwisko lub nazwę zespołu. Dostęp do projektu administrator nadaje osobno w LimeSurvey. Osoby z dotychczasowymi uprawnieniami badawczymi zachowują odpowiedni odczyt lub edycję w planerze. Jeżeli dwie osoby zmienią projekt równocześnie, druga otrzyma komunikat o zmianie wersji i może wczytać aktualny planer przed ponowieniem edycji.
