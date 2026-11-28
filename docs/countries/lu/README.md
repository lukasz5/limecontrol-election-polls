# Luxembourg (LU) – Élections législatives 2023

Cykl obejmuje głosowanie z 8 października 2023 r. do **Chambre des députés**. Dane obejmują cztery *circonscriptions électorales* oraz krajowy agregat ich wyników. Każdy wynik okręgowy pochodzi z *procès-verbal du recensement général* sporządzonego przez **Bureau principal de la circonscription électorale**. Wydawcą zbioru jest **Service information et presse du gouvernement**. Dane przepisano z tabel i list wybranych kandydatów. [Résultats officiels](https://elections.public.lu/fr/elections-legislatives/2023/resultats-officiels.html) · [Portail Open Data i licencja CC BY 4.0](https://data.public.lu/fr/datasets/elections-legislatives-2023-resultats-officiels-parliamentary-elections-2023-official-results/)

| Kod modułu | Circonscription | Mandats | Strony PDF |
| --- | --- | ---: | --- |
| `LU:CENTRE` | Centre | 21 | 2 i 16. [Procès-verbal – Centre](https://elections.public.lu/content/dam/elections/fr/elections-legislatives/2023/pv-du-recensement-gnral-centre.pdf) |
| `LU:EST` | Est | 7 | 3 i 5. [Procès-verbal – Est](https://elections.public.lu/content/dam/elections/fr/elections-legislatives/2023/pv-du-recensement-gnral-est.pdf) |
| `LU:NORD` | Nord | 9 | 2 i 7. [Procès-verbal – Nord](https://elections.public.lu/content/dam/elections/fr/elections-legislatives/2023/pv-du-recensement-gnral-nord.pdf) |
| `LU:SUD` | Sud | 23 | 2, 7 i 8. [Procès-verbal – Sud](https://elections.public.lu/content/dam/elections/fr/elections-legislatives/2023/pv-du-recensement-gnral-sud.pdf) |

## Zakres danych

- `bulletinsComptabilises` odpowiada pozycji *Bulletins trouvés dans les urnes*, a w protokole Centre pozycji *Nombre de votants*. Suma składa się z *Bulletins blancs*, *Bulletins nuls* i *Bulletins valables*.
- `suffragesValables` oznacza łączną liczbę *suffrages valables* wszystkich list. Na jednej ważnej karcie wyborca może oddać wiele głosów. Zestaw zawiera wspólny dla czterech protokołów wynik łączny. Szczegółowy rozkład na *Suffrages de liste* i *Suffrages nominatifs* pozostaje poza zakresem importu.
- `mandatsParListe` na poziomie okręgu zawiera listy z co najmniej jednym mandatem. Agregat krajowy pokazuje także listy z zerem mandatów według oficjalnego zestawienia krajowego.
- Strona *Résultats officiels* publikuje cztery protokoły okręgowe. W serwisie wyborczym istnieje też osobna publikacja z danymi dla *communes* oznaczona *Résultats officieux*. Katalog obejmuje wyłącznie kraj i okręgi potwierdzone w publikacji oficjalnej. [Résultats officieux par commune](https://elections.public.lu/fr/elections-legislatives/2023/resultats/communes.html)

Wynik `LU` powstaje przez sumowanie czterech okręgów. Zawiera 250 034 kart, w tym 231 343 ważne, oraz 3 763 400 ważnych głosów. Test porównuje również wszystkie 60 mandatów według list z kolumną 2023 w tabeli podziału miejsc w **Chambre des députés** opublikowanej przez **Service information et presse du gouvernement**. [Le gouvernement du Grand-Duché de Luxembourg – 2023](https://sip.gouvernement.lu/dam-assets/publications/brochure-livre/minist-etat/sip/brochure/le-gouvernement-du-grand-duche-de-luxembourg/gouvernement-2023/le-gouvernement-du-grand-duche-de-luxembourg-2023.pdf)

## Odtworzenie lokalne

Uruchom z katalogu głównego repozytorium. Wymagany jest PHP CLI 8.0 lub nowszy. Import korzysta z dołączonej transkrypcji i działa offline.

```sh
(
    set -e
    wynik=$(mktemp)
    trap 'rm -f "$wynik"' EXIT
    php scripts/countries/lu/import-legislatives-2023.php > "$wynik"
    cmp "$wynik" LimeControlElectionPolls/data/countries/lu/legislatives-2023.json
    php tests/countries/lu/legislatives-2023.php
)
```

Aby sprawdzić transkrypcję, pobierz pliki PDF podlinkowane w tabeli i porównaj wynik `shasum -a 256 plik.pdf` z polem `sha256` właściwego protokołu w [transkrypcji](../../../LimeControlElectionPolls/data/countries/lu/legislatives-2023-proces-verbaux.json). Numery w tabeli odpowiadają kolejności stron w pliku. Użyj wskazanych tabel podsumowujących i końcowego podziału mandatów. W protokołach Est i Nord podział mandatów odtworzono przez policzenie wybranych kandydatów według listy. Metadane transkrypcji zawierają źródło dla każdego okręgu.

Importer przyjmuje też ścieżkę do pliku transkrypcji jako opcjonalny argument i wypisuje wynik JSON na standardowe wyjście. Przykład jest dostępny jako [legislatives-2023.json](../../../LimeControlElectionPolls/data/countries/lu/legislatives-2023.json). Moduł można uruchomić samodzielnie z CLI.
