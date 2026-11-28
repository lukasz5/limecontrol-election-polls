# Włochy · Camera dei deputati, 25 września 2022 r.

Adapter importuje zweryfikowane wyniki dla 27 *circoscrizioni del territorio nazionale* z *collegi plurinominali*. Przykład zawiera wyniki każdego z tych okręgów oraz odpowiadający im *Riepilogo nazionale delle cifre elettorali* obejmujący 28 102 222 *voti validi*. Źródłem jest zestawienie Camera dei deputati oparte na pracach Giunta delle elezioni. [Katalog Camera dei deputati](https://www.camera.it/deputati/elezioni/risultati-19-relazioni-csv-excel) · [ItaliaVotiListeCIRC.csv](https://documenti.camera.it/leg19/risultatiElettorali2022/UGE/VotiListe/ItaliaVotiListeCIRC.csv)

W tym zestawieniu krajowym pominięto *Circoscrizione XXVII — Valle d’Aosta*, która miała jeden *collegio uninominale*. *Circoscrizione Estero* ma odrębne zestawienia. Oba przypadki wymagają osobnych źródeł i pozostają poza zakresem przykładu. Katalog publikuje też osobne pliki dla *collegi plurinominali* oraz wyniki kandydatów w *collegi uninominali*. Import wykorzystuje poziom *circoscrizione* z pliku krajowego. [Katalog zestawień terytorialnych](https://www.camera.it/deputati/elezioni/risultati-19-relazioni-csv-excel)

## Dane

[Przykładowy JSON](../../../LimeControlElectionPolls/data/countries/it/camera-2022.json) zawiera liczbę *sezioni*, *elettori*, *votanti*, *voti validi*, *schede bianche*, *schede e voti nulli* oraz *cifre elettorali di lista*. Nazwy okręgów, ich numery i skróty list pochodzą z CSV. Puste pola list pomijamy, a jawne zera zachowujemy.

*Cifra elettorale circoscrizionale* obejmuje przypisane liście *voti pro quota*. W zsumowaniu do *voti validi* liczymy wyłącznie *cifre elettorali di lista*, aby nie dublować głosów z kolumn *coalizione*. *Voti validi* obejmują *voti contestati e assegnati dall’UCC*, a *schede e voti nulli* obejmują *voti contestati non assegnati dall’UCC*. Import sprawdza sumę list w każdym okręgu, bilans *votanti* oraz zgodność agregatu 27 okręgów z wierszem `TOTALE`. [Relacja Giunta delle elezioni, 24 czerwca 2025 r.](https://documenti.camera.it/leg19/resoconti/commissioni/bollettini/pdf/2025/06/24/leg.19.bol0518.data20250624.com16.pdf)

## Odtworzenie

Z katalogu głównego repozytorium, przy użyciu PHP CLI 8.0 lub nowszego:

```sh
php tests/countries/it/camera-2022.php

curl -fLsS 'https://documenti.camera.it/leg19/risultatiElettorali2022/UGE/VotiListe/ItaliaVotiListeCIRC.csv' \
  -o /tmp/ItaliaVotiListeCIRC.csv
shasum -a 256 /tmp/ItaliaVotiListeCIRC.csv
php tests/countries/it/camera-2022.php /tmp/ItaliaVotiListeCIRC.csv
php scripts/countries/it/import-camera-2022.php /tmp/ItaliaVotiListeCIRC.csv > /tmp/camera-2022.json
cmp /tmp/camera-2022.json LimeControlElectionPolls/data/countries/it/camera-2022.json
```

SHA-256 pobranego CSV to `bbda02a9c9b692c23aceaad38857052df1ad989fe182b231b679a86fb8f77f3f`. Pierwsze polecenie działa bez sieci i używa kopii danych Camera dei deputati w `tests/countries/it/ItaliaVotiListeCIRC.csv` z końcami linii LF. Test porównuje cały import z zapisanym JSON oraz osobno sprawdza sześć wartości z *Tabella 1*, wybrane *cifre elettorali nazionali* z *Tabelle E1 ed E2* i dwa wyniki okręgu *Piemonte 1* z *Tabelle A e B1*. [Tabele Giunta delle elezioni](https://documenti.camera.it/leg19/resoconti/commissioni/bollettini/pdf/2025/06/24/leg.19.bol0518.data20250624.com16.pdf)

Adapter działa samodzielnie w PHP CLI.
