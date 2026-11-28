# Centrala i zespoły kampanii

Partia lub komitet może założyć centralę dla konkretnej kampanii i kraju. Zespół kandydata, listy lub okręgu nadal prowadzi własny kalendarz, zadania, budżet, trasy i bibliotekę materiałów. Kampania może przez cały okres działać samodzielnie. Ankiety można podłączyć niezależnie od zgłoszenia do centrali.

## Uruchomienie współpracy

1. Osoba z uprawnieniem tworzenia planerów otwiera **Planery kampanii → Centrale i zespoły**, wybiera kraj i tworzy centralę. Otrzymuje kod do przekazania właścicielom lokalnych planerów. Właściciel centrali może dodać koordynatora po loginie lub ID istniejącego konta LimeSurvey.
2. Właściciel lokalnego planera wybiera **Współpraca z centralą**, podaje kod i wskazuje typ zespołu. Centrala widzi nazwę kampanii, obszar, rodzaj zespołu i walutę budżetu. Przyjmuje albo odrzuca zgłoszenie. Jedna kampania może współpracować z jedną centralą w swoim kraju. Centrala może przyjąć wiele kampanii.
3. Po przyjęciu centrala publikuje wytyczne ze wspólnym terminem i opcjonalnym nazwanym materiałem. Lokalni czytelnicy widzą treść, a właściciel lub redaktor potwierdza jej przyjęcie w imieniu zespołu. Centrala widzi wersję i czas potwierdzenia. Opublikowanie nowych wytycznych wymaga nowego potwierdzenia. W każdej chwili obowiązuje jedna wersja dla wszystkich połączonych zespołów.
4. Przed odprawą lokalny redaktor sprawdza **Podgląd przed publikacją**. Może wybrać wydarzenie z kalendarza i zatwierdzoną trasę terenową jednego dnia. Po wybraniu **Opublikuj zestawienie dla centrali** koordynator otrzymuje dokładnie ten zakres i czas publikacji w UTC.
5. Właściciel lokalnego planera może wycofać zgłoszenie lub odłączyć kampanię. Koordynator centrali może odrzucić zgłoszenie lub odłączyć aktywny zespół. Kolejne dołączenie wymaga ponownego zgłoszenia i przyjęcia. Właściciel centrali może w dowolnym momencie odebrać dostęp koordynatorowi.

## Przydział operacyjny budżetu

Po przyjęciu zespołu właściciel lub koordynator centrali otwiera jego kartę i wybiera **Przydział budżetu → Zapisz przydział**. Podaje kwotę w walucie tej kampanii. Wpisanie zera ustala przydział 0. Wyczyszczenie pola zdejmuje przydział. Wszyscy członkowie lokalnego planera widzą tę kwotę. Wpis służy planowaniu i pozostawia lokalną ewidencję kosztów oraz dyspozycje finansowe w gestii zespołu.

Po publikacji zestawienia oba zespoły widzą osobno różnicę względem kosztów planowanych i rzeczywistych. Przykładowo, przy przydziale 4 000 EUR i kompletnym wykonaniu 3 200 EUR różnica wynosi 800 EUR poniżej przydziału. Kiedy w zestawieniu brakuje kosztów, wyliczenie wskazuje brak danych. Jeżeli już znane koszty przekraczają przydział, pokazuje co najmniej o ile. Wycofanie zestawienia usuwa porównanie. Przydział utrzymuje się do czasu jego zdjęcia albo odłączenia zespołu.

## Dane widoczne dla centrali

| Informacja | Kiedy pojawia się na pulpicie |
| --- | --- |
| Nazwa, obszar, typ zespołu i waluta budżetu | Po wysłaniu zgłoszenia przez właściciela lokalnego planera |
| Potwierdzenie aktualnych wytycznych | Po przyjęciu konkretnej wersji przez właściciela lub redaktora lokalnego |
| Suma kosztów planowanych, rzeczywistych, liczba pozycji oraz brakujących kwot | Po opublikowaniu zestawienia przez lokalny zespół |
| Liczba zadań wykonanych, wszystkich oraz niewykonanych po terminie | Obliczona w dniu publikacji zestawienia |
| Tytuły i daty wybranych wydarzeń | Jeżeli lokalny zespół wybierze je podczas publikacji |
| Obszar wydarzenia oraz współrzędne powiązanych z nim przystanków | Po zaznaczeniu opcji mapy wydarzenia. Punkty pochodzą z dołączonych zatwierdzonych tras. |
| Dni, kolejność i zapisane współrzędne przystanków | Po wskazaniu zatwierdzonych tras przy publikacji |

Pulpit sumuje wyłącznie opublikowane kwoty, oddzielnie dla każdej waluty. Brak kwoty, jawne zero i brak zestawienia mają oddzielne oznaczenia. Jeżeli jeden koszt pokrywany jest wspólnie, zespoły ustalają, który planer ujmuje go w budżecie. Publikacja zapisuje stan na dany moment. Zmiany w kalendarzu i kosztach pojawią się po kolejnej publikacji. Każdy lokalny redaktor może wycofać zestawienie. Wycofanie usuwa je z pulpitu i sum. Odłączenie usuwa także potwierdzenie wytycznych i wpis zespołu z widoku centrali.

Dostęp koordynatora do centrali jest odrębny od uprawnień lokalnego planera. Szczegóły zadań i kosztów, osoby odpowiedzialne, prywatne materiały, robocze trasy, treść ankiet i odpowiedzi pozostają dostępne według swoich dotychczasowych uprawnień. Administrator instalacji zachowuje natywne uprawnienia administracyjne LimeSurvey.

## Wydarzenie i trasa na mapie centrali

Lokalny sztab może nałożyć własne zapisane trasy i wydarzenia na warstwę historycznych wyników w widoku **Mapa wyborów i kampanii**. Punkt wydarzenia pochodzi z zapisanych współrzędnych przystanku powiązanego z nim w dniu wydarzenia. Przy wydarzeniu przypisanym wyłącznie do jednostki terytorialnej mapa pokazuje ten obszar w wykazie aktywności. Nazwa miejscowości lub kod jednostki nie wyznaczają dokładnego miejsca spotkania.

Jako redaktor sztabu otwórz **Współpraca z centralą → Podgląd przed publikacją**. Zaznacz wydarzenia z kalendarza oraz dni zatwierdzone wcześniej w **Trasach kampanii**. Dla wydarzeń można dołączyć obszar i zapisane punkty powiązanych przystanków. Tytuły i daty można przekazać również bez lokalizacji wydarzeń. Trasy przekazują daty, kolejność i współrzędne przystanków. Adresy tekstowe, nazwy przystanków, godziny, stan odwiedzin i skład ekipy pozostają w lokalnym planerze.

Wybierz **Sprawdź wybrane aktywności**, aby obejrzeć tytuły, daty, obszary oraz dokładne punkty, które dostanie centrala. **Opublikuj zestawienie dla centrali** zastępuje aktualne zestawienie. Jeśli wybrane dni z dużą liczbą przystanków przekraczają pojemność raportu (65 535 bajtów), formularz poprosi o ograniczenie wyboru i zachowa dotychczasowy raport. Budżet i liczniki zadań można opublikować także bez aktywności.

Na pulpicie centrali wybierz **Mapa wyborów i kampanii**. Możesz porównać aktywności zgłoszone przez jeden lub kilka zespołów. Zmiana lokalnej trasy lub jej dostępu dla ekipy terenowej nie aktualizuje kopii centrali. Wycofanie zestawienia lub odłączenie kampanii usuwa wszystkie jej aktywności z mapy centrali. Zestawienia opublikowane w 0.12 zachowują zakres ujawniony w tamtej wersji.

## Przekazanie projektu graficznego

W wytycznych dodaj nazwę i adres HTTPS folderu lub widoku projektu Canva. Przykładowo centrala przekazuje folder „Materiały do druku” przez adres dysku albo widok projektu w postaci `https://www.canva.com/design/ID/KLUCZ/view`. Przed publikacją ustaw dostęp zespołów u dostawcy. Dla Canvy formularz akceptuje adresy widoków i katalogowych szablonów. Formularz usuwa typowe oznaczenia śledzące z okna udostępniania. Zachowuje tryb podglądu Canva i klucz `resourcekey` podany przez Google w linku do folderu Drive. Ten klucz umożliwia pierwsze otwarcie niektórych udostępnionych folderów. [Udostępnianie zasobów Drive](https://developers.google.com/workspace/drive/api/guides/resource-keys) Każdy aktualny i przyszły zespół przyjęty do tej centrali widzi aktualne wytyczne i odnośnik. Ustawienia udostępniania dokumentu i uprawnienia redakcyjne pozostają po stronie dostawcy.

Więcej o podziale odpowiedzialności w różnych systemach wyborczych znajdziesz w [przykładach organizacji kampanii](campaign-organisation.md). Do pracy zespołu na własnych plikach służą [materiały kampanii](materials.md).

## Weryfikacja lokalna

Test używa oryginalnej warstwy bazodanowej Yii i tymczasowej bazy SQLite z prefiksem tabel. Sprawdza rozdzielenie kont, dwustronne dołączenie, wycofanie, konflikt krajów, niezależne waluty, nieaktualne formularze, ochronę CSRF i renderowanie stron.

```sh
php tests/coordination.php /sciezka/do/limesurvey/vendor/yiisoft/yii/framework/yii.php
```
