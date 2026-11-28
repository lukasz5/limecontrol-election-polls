# Bułgaria — wybory do Народно събрание z 27 października 2024 r.

Moduł BG udostępnia historyczne wyniki wyborów do 51. Народно събрание. Dane pochodzą z tabel opublikowanych przez **Централна избирателна комисия (ЦИК)** po aktualizacji ogłoszonej 13 marca 2025 r. Podstawą weryfikacji jest sekcja I.1, pkt 7–8 decyzji № 4157-НС. [Decyzja ЦИК](https://www.cik.bg/bg/decisions/4157/2025-03-13) · [Skorygowane podsumowanie krajowe](https://results.cik.bg/pe202410_ks/rezultati/index.html)

## Zasięg danych

- `MIR:01`–`MIR:31` odpowiadają 31 okręgom wyborczym, czyli **многомандатни изборни райони (МИР)**. София 23 МИР, София 24 МИР, София 25 МИР i София област mają osobne identyfikatory.
- `ABROAD` odpowiada zakresowi **Извън страната** i wchodzi do sumy krajowej. Adres źródła kończy się na `32.html`. [Wyniki ЦИК dla Извън страната](https://results.cik.bg/pe202410_ks/rezultati/32.html)
- `BG` sumuje wyniki okręgów i głosowania za granicą. Oddzielnie wykazuje ważne głosy na listy i ważne głosy **Не подкрепям никого**. Kandydat niezależny z ПЛЕВЕН ma klucz `15/29` (pozycja `29` w okręgu i `15.29` w decyzji ЦИК). Listy pominięte w tabeli okręgu są pominięte także w wyniku adaptera. [Tabela ЦИК dla ПЛЕВЕН](https://results.cik.bg/pe202410_ks/rezultati/15.html)
- Próbka obejmuje ważne głosy według list i opcji **Не подкрепям никого**. Źródło publikuje również protokoły sekcyjne i dane o głosach nieważnych. Mandaty, preferencje, wyniki według секционни избирателни комисии (СИК), gmin i państw głosowania za granicą są poza zakresem adaptera. [Otwarte dane ЦИК](https://results.cik.bg/pe202410_ks/opendata/index.html)

## Odtworzenie lokalne

W katalogu głównym kopii wtyczki uruchom poniższe polecenia. Wystarczy PHP CLI 7.4 lub nowszy. Dane, eksport i test działają bez sieci i bez instalowania LimeSurvey.

```sh
php scripts/countries/bg/results.php --areas
php scripts/countries/bg/results.php BG
php scripts/countries/bg/results.php MIR:15
php scripts/countries/bg/results.php ABROAD
php tests/countries/bg/results.php
```

Pierwsze polecenie zwraca identyfikatory, bułgarskie nazwy i adresy tabel ЦИК. Kolejne eksportują JSON z wynikami. Test porównuje sumę z 32 tabel z decyzją № 4157-НС dla każdej z 29 pozycji na kartach i opcji **Не подкрепям никого**. Sprawdza również podział terytorialny i przykłady z ПЛЕВЕН oraz Извън страната.

Próbkę [2024-10-27.json](../../../LimeControlElectionPolls/data/countries/bg/2024-10-27.json) sporządzono z kolumny **Гласове** w skorygowanych tabelach ЦИК. Aby odtworzyć ją ze źródła, użyj adresów zwróconych przez `--areas` i widoku **актуализирани данни по КД № 33 / 2024 г.**. Dla `01.html`–`31.html` i `32.html` zapisz liczbę głosów przy każdym opublikowanym numerze. Zapisz **Не подкрепям никого** pod kluczem `none`, a pozycję 29 z `15.html` pod `15/29`. Nazwy list pochodzą z tabeli krajowej. Po uzupełnieniu danych uruchom test.

W kodzie moduł udostępnia klasę `LimeControlElectionPolls\Countries\BG\ParliamentaryResults` z metodami `areas()` i `result(string $code = 'BG')`.
