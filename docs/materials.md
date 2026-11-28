# Materiały kampanii

Wejdź do samodzielnej kampanii i otwórz **Materiały kampanii**. Edytor może podpiąć plik, folder lub projekt. Osoba z dostępem do odczytu widzi wspólną bibliotekę tej kampanii. Odłączenie pozycji usuwa wpis z biblioteki. Plik nadal znajduje się u dostawcy.

## Praca zespołu

- **Folder lub dokument Google.** W ustawieniach udostępniania dodaj członków zespołu i skopiuj link do folderu, pliku, dokumentu, prezentacji lub arkusza. W materiałach kampanii wybierz **Dodaj odnośnik** i nadaj nazwę, np. „Wzory do druku”. Link działa bez konfiguracji API. Ustawienia Google decydują, kto może go otworzyć. Plik jest przechowywany w Google.
- **Szablon Canva dla zespołów lokalnych.** W Canva użyj menu udostępniania i skopiuj link do szablonu albo publicznego podglądu. W kampanii dodaj go tak samo jak folder. Obsługiwane są adresy `canva.link/<skrót>` i `www.canva.com/design/<id>/<klucz>/view`, także z `mode=preview`. Link ma uprawnienia wybrane przez autora. Konto autora i jego plan Canva decydują o dostępności funkcji szablonów. [Udostępnianie szablonu](https://www.canva.com/help/share-template-link/) · [Udostępnianie publicznego podglądu](https://www.canva.com/help/sharing-your-design-as-a-public-view-link/)
- **Dysk Nextcloud.** Po skonfigurowaniu integracji przez administratora edytor podaje własny identyfikator i hasło aplikacji Nextcloud. W widoku **Moje pliki** otwiera folder i podpina wybrany plik lub cały folder. Wpis zawiera nazwę i stały wewnętrzny adres oparty na identyfikatorze pliku. Członkowie zespołu otwierają go z własnymi uprawnieniami w Nextcloud. Do odczytu katalogu planner używa WebDAV. [Protokół WebDAV Nextcloud](https://docs.nextcloud.com/server/stable/developer_manual/client_apis/WebDAV/basic.html) · [Wewnętrzne adresy plików](https://github.com/nextcloud/server/blob/master/apps/files/appinfo/routes.php)
- **Nowy projekt Canva.** Po połączeniu własnego konta edytor wybiera format i nazwę, np. „Program spotkania”. Dostępne formaty to grafika 1080 × 1080 px, pionowa ulotka A5 (1748 × 2480 px przy 300 dpi) oraz prezentacja Canva. Projekt pojawia się w bibliotece. Przez **Otwórz** edytor przechodzi do Canva, gdzie przygotowuje materiał i nadaje dostęp współpracownikom. Istniejący projekt można dołączyć przez identyfikator albo zwykły adres projektu. Biblioteka przechowuje tylko identyfikator. Każde otwarcie odpytuje Canva w imieniu bieżącego użytkownika. Osoba z dostępem do odczytu otrzymuje osobisty link do podglądu. Adresy Connect `/api/design/…/edit` i `/api/design/…/view` są osobiste i tymczasowe. [Tworzenie projektu](https://www.canva.dev/docs/connect/api-reference/designs/create-design/) · [Dostęp do projektu i ważność linków](https://www.canva.dev/docs/connect/api-reference/designs/get-design/)

Centrala może przygotować jeden folder źródłowy lub szablon, a zainteresowane zespoły podpinają go do swoich bibliotek. Przed przekazaniem materiału wybierz odpowiedni poziom dostępu u dostawcy. Dla linku otwartego dla każdego posiadacza adresu odbiorca może przekazać go dalej.

## Konfiguracja na serwerze LimeSurvey

Administrator ustawia zmienne w środowisku procesu PHP obsługującego LimeSurvey i po zmianie odświeża środowisko PHP. Integracje kont wymagają PHP cURL i OpenSSL, a Nextcloud również DOM. Użytkownicy mogą dodawać zwykłe linki niezależnie od tych integracji.

| Zmienna | Wartość |
| --- | --- |
| `LCEP_MATERIALS_KEY` | Oddzielny losowy klucz 32-bajtowy zakodowany w Base64. Wygeneruj go poleceniem `openssl rand -base64 32` i umieść w magazynie sekretów instalacji. |
| `LCEP_NEXTCLOUD_URL` | Zaufany adres HTTPS instancji, np. `https://cloud.example.org/nextcloud`. Wtyczka dodaje ścieżkę WebDAV. |
| `LCEP_CANVA_CLIENT_ID` | Identyfikator aplikacji z Canva Developer Portal. |
| `LCEP_CANVA_CLIENT_SECRET` | Sekret aplikacji udostępniony tylko procesowi PHP. |
| `LCEP_CANVA_REDIRECT_URI` | Pełny, stały adres HTTPS powrotu OAuth zarejestrowany również w Canva. Kieruje do `plugins/direct` z `plugin=LimeControlElectionPolls` i `function=materialCanvaReturn`, bez numeru kampanii. |

Przykładowy adres powrotu dla instalacji z trasą Yii w parametrze `r` to `https://survey.example.org/index.php?r=plugins/direct&plugin=LimeControlElectionPolls&function=materialCanvaReturn`. Przy publicznym aliasie np. `https://survey.example.org/canva/callback` serwer musi przekazać żądanie do tej samej akcji, zachowując parametry `code` i `state`. Wyłącz rejestrowanie tych parametrów w logach adresu powrotu. W Canva zarejestruj dokładnie ten sam zewnętrzny adres i nadaj aplikacji zakresy `design:meta:read` i `design:content:write`. Odbiorca z rolą odczytu prosi tylko o pierwszy zakres. Przed udostępnieniem integracji klientom sprawdź status swojej aplikacji w portalu dostawcy. [OAuth Canva i PKCE](https://www.canva.dev/docs/connect/authentication/) · [Tryb testowy i udostępnianie integracji](https://www.canva.dev/blog/developers/canva-and-coding-agents-platforms/)

Hasło aplikacji Nextcloud i token dostępu Canva są szyfrowane w sesji zalogowanego użytkownika, osobno dla każdej kampanii. Sesja połączenia trwa maksymalnie osiem godzin i kończy się wcześniej po wygaśnięciu tokenu lub sesji LimeSurvey. Po wygaśnięciu połącz konto ponownie. Wybór **Odłącz konto w tej sesji** usuwa lokalne poświadczenie. Aby wycofać zgodę u dostawcy, usuń hasło aplikacji w Nextcloud lub odłącz aplikację w ustawieniach Canva.

Jeśli podczas tworzenia projektu połączenie zostanie przerwane, sprawdź swoje projekty w Canva i dołącz istniejący projekt po identyfikatorze. Powtórne przesłanie tego samego formularza ma ten sam identyfikator operacji.

## Weryfikacja

Polecenie `php tests/campaign_materials.php /ścieżka/do/yii/framework/yii.php` uruchamia test akcji HTTP z prawdziwą bazą SQLite i biblioteką Yii. Test podstawia odpowiedzi dostawców, sprawdza przebieg OAuth z PKCE, odmowy dostępu, powtórzenia żądań, otwieranie przez osobne konta oraz wykaz katalogów WebDAV. Test klienta na jego instancji Nextcloud i z jego zarejestrowaną aplikacją Canva wymaga własnych poświadczeń.
