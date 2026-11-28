# Schweiz · Nationalratswahlen 2023

Moduł CH udostępnia historyczne wyniki wyborów do Nationalrat z 22 października 2023 r. Przykład obejmuje Schweiz, komplet 26 Kantone i jedną Gemeinde, Zürich (BFS-Nr. 261). Kantony stanowią okręgi wyborcze. Dane pochodzą z Bundesamt für Statistik (BFS), a zweryfikowane wyniki wyborów w kantonach opisuje raport Bundesrat. [Nationalratswahlen 2023 w Bundeskanzlei](https://www.bk.admin.ch/de/nationalratswahlen-2023) · [Bericht des Bundesrates, BBl 2023 2613](https://www.fedlex.admin.ch/eli/fga/2023/2613/de)

| Poziom | Kod w katalogu | Wynik partii |
| --- | --- | --- |
| Schweiz | `CH` | Mandate, Parteistärke, Fiktive Wählende |
| Kanton | `CH:K:01` do `CH:K:26` | Mandate, Parteistimmen, Parteistärke, Fiktive Wählende |
| Gemeinde | `CH:G:0261` | Parteistimmen, Parteistärke |

Na każdym poziomie katalog przechowuje **Wahlberechtigte**, **Wahlbeteiligung** oraz **eingelegte**, **leere**, **ungültige** i **gültige Wahlzettel**. **Parteistimmen** oznaczają głosy przypisane partii i mają inną jednostkę niż **Wahlzettel**. W wyniku krajowym **Parteistärke** wykorzystuje opublikowane przez BFS **Fiktive Wählende**, ważone z uwzględnieniem liczby mandatów w każdym kantonie. Katalog zachowuje nazwy obszarów w brzmieniu z publikacji BFS oraz niemieckie, francuskie i włoskie skróty partii. [Metodyka BFS](https://statistik.admin.ch/de/themen/politik/wahlen)

BFS publikuje wyniki także dla innych Gemeinden. Zürich jest przykładem tej warstwy. Mandate są przydzielane na poziomie kantonu. Źródła użyte przez moduł kończą się na poziomie Gemeinde i pozwalają pokazać porównywalne dane bez przypisywania wyników do lokali wyborczych. [Dane partii BFS](https://statistik.admin.ch/de/asset/28845352) · [Dane frekwencji BFS](https://statistik.admin.ch/de/asset/28845368)

## Odtworzenie

Uruchom polecenia z katalogu głównego repozytorium. Import używa biblioteki standardowej Pythona 3 i przyjmuje dwa archiwalne pliki BFS. Wynik zapisuje na standardowe wyjście. Źródła i ich SHA-256 są zapisane w wygenerowanym JSON.

```sh
(
  set -eu
  ch_tmp=$(mktemp -d)
  trap 'rm -r "$ch_tmp"' EXIT
  curl -fLsS https://dam-api.bfs.admin.ch/hub/api/dam/assets/28845352/appendix \
    -o "$ch_tmp/parties.csv"
  curl -fLsS https://dam-api.bfs.admin.ch/hub/api/dam/assets/28845368/master \
    -o "$ch_tmp/turnout.json"
  python3 scripts/countries/ch/import-nationalrat-2023.py \
    --parties "$ch_tmp/parties.csv" --turnout "$ch_tmp/turnout.json" \
    > "$ch_tmp/nationalrat-2023.json"
  cmp "$ch_tmp/nationalrat-2023.json" LimeControlElectionPolls/data/countries/ch/nationalrat-2023.json
)
php tests/countries/ch/nationalrat.php
```

Test PHP działa offline. Porównuje Mandate i Parteistärke wszystkich grup krajowych z tabelą „Ergebnisse Parteien im Überblick” BFS według stanu na 24 kwietnia 2024 r. Sprawdza też 46,7% frekwencji z komunikatu Bundesrat, zgodność sum kantonów z wynikiem krajowym i odczyt przykładowych danych Zürich. Zestaw pochodzi z publikacji po korekcie krajowych Parteistärken ogłoszonej przez BFS 25 października 2023 r. [Wyniki krajowe BFS](https://wahlen.admin.ch/) · [Wyniki Kanton Zürich](https://www.wahlen.admin.ch/de/zh/) · [Komunikat Bundesrat](https://www.admin.ch/de/nsb?id=98589) · [Korekta BFS](https://statistik.admin.ch/de/news/2023-0765)

## Odczyt z PHP

Katalog odczytuje dostarczony JSON lokalnie. Przykład korzysta z publicznej metody modułu CH. Brak obszaru lub roku w tej próbce zwraca `null`.

```php
require_once 'LimeControlElectionPolls/src/Countries/CH/NationalratCatalog.php';
$schweiz = LcepChNationalratCatalog::area(2023);
$zuerich = LcepChNationalratCatalog::area(2023, 'CH:G:0261');
```

Źródło danych Bundesamt für Statistik (BFS), Wahlstatistik, OPEN-BY. [Wyniki partii](https://statistik.admin.ch/de/asset/28845352) · [Wahlbeteiligung](https://statistik.admin.ch/de/asset/28845368)
