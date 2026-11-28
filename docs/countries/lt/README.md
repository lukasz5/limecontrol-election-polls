# Litwa · 2024 m. Respublikos Prezidento rinkimai

Moduł LT obejmuje cały cykl wyborów prezydenckich z 12 i 26 maja 2024 r. Import tworzy jeden plik JSON z wynikiem krajowym i 60 pozycjami w zestawieniu **Savivaldybės** dla każdej tury. Źródłem jest **Lietuvos Respublikos vyriausioji rinkimų komisija (VRK)**. [Archiwum wyborów VRK](https://pre-prod.vrk.lt/statiniai/puslapiai/rinkimai/1504/home/lt/index.html)

| Tura | Kraj | Savivaldybės |
| --- | --- | --- |
| 12 maja 2024 | [Balsavimo rezultatai](https://pre-prod.vrk.lt/statiniai/puslapiai/rinkimai/1504/1/2070/rezultatai/lt/rezultataiPreRezultatai.html) | [Balsavimo rezultatai savivaldybėse](https://pre-prod.vrk.lt/statiniai/puslapiai/rinkimai/1504/1/2070/rezultatai/lt/rezultataiPreLietuvoje.html) |
| 26 maja 2024, pakartotinis balsavimas | [Balsavimo rezultatai](https://pre-prod.vrk.lt/statiniai/puslapiai/rinkimai/1504/2/2068/rezultatai/lt/rezultataiPreRezultatai.html) | [Balsavimo rezultatai savivaldybėse](https://pre-prod.vrk.lt/statiniai/puslapiai/rinkimai/1504/2/2068/rezultatai/lt/rezultataiPreLietuvoje.html) |

## Zakres i interpretacja

- Identyfikator obszaru to numer VRK z pola `APYGARDOS_NR` dla tego cyklu. Pozycja 57, **Vilniaus miesto ir užsienio**, obejmuje miasto Wilno i litewskie placówki dyplomatyczne. Pozostałe pozycje używają nazw `SAV`. [Objaśnienie VRK pod nagłówkiem tabeli drugiej tury](https://pre-prod.vrk.lt/statiniai/puslapiai/rinkimai/1504/2/2068/rezultatai/lt/rezultataiPreLietuvoje.html)
- Źródłowe pliki „csv” to UTF-8 z BOM, pola cytowane i rozdzielane tabulatorami. Zawierają wiersz na kandydata w każdej **apylinkė**. Import liczy dane o wyborcach i kartach raz na `RPL_UNIKALUS_NUMERIS`. Zwykłe wiersze są już sumami uwzględniającymi dodatkowe protokoły. Dodanie wierszy `PAPILDOMO_PROTOKOLO_POZYMIS=T` zawyża wyniki obu tur. Wiersze obwodów służą do agregacji, a plik wynikowy kończy się na poziomie **Savivaldybės**.
- **Balsadėžėje** i **Paštu** zachowano jako osobne kategorie głosów. W danych są też **Galiojančių biuletenių skaičius** i **Negaliojančių biuletenių skaičius**. JSON zawiera liczby całkowite. Krajowa tabela VRK podaje odsetki kandydatów względem uczestniczących lub zarejestrowanych wyborców, według nagłówka kolumny.

## Odtworzenie

W katalogu głównym kopii repozytorium potrzebne są PHP CLI z `ctype` i `json`, `curl` oraz `shasum`. Test zapisanej próbki działa bez sieci.

```sh
php tests/countries/lt/presidential-2024.php
```

Aby odtworzyć dane z archiwum VRK, pobierz oba pliki, sprawdź ich sumy i uruchom import.

```sh
set -e
tmp_dir=$(mktemp -d)
base=https://pre-prod.vrk.lt/statiniai/puslapiai/rinkimai/1504
curl -fLsS "$base/1/2070/rezultatai/VN_1504_1_2070.csv" -o "$tmp_dir/first.csv"
curl -fLsS "$base/2/2068/rezultatai/VN_1504_2_2068.csv" -o "$tmp_dir/runoff.csv"

(
  cd "$tmp_dir"
  shasum -a 256 -c <<'SUMS'
7bea3b0291907c03a0a7e679844eb4c49440161ee3afb9bb401ae52ad590cda4  first.csv
09a57390ba7b731b60dba30db815c199cf5212b5ebf4bee050848cde94cd5c46  runoff.csv
SUMS
)

php scripts/countries/lt/import-2024.php "$tmp_dir/first.csv" "$tmp_dir/runoff.csv" > "$tmp_dir/presidential-2024.json"
php tests/countries/lt/presidential-2024.php "$tmp_dir/presidential-2024.json"
cmp "$tmp_dir/presidential-2024.json" LimeControlElectionPolls/data/countries/lt/presidential-2024.json
```

Test sprawdza liczbę wyborców, uczestników, kart ważnych i nieważnych oraz głosy wszystkich kandydatów według obu kategorii z krajowych tabel VRK. Dla obszarów 1 i 57 porównuje także liczby z tabel **Savivaldybės**. Sumy wszystkich 60 pozycji są sprawdzane względem wyniku krajowego.
