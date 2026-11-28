# România · Alegeri pentru Președintele României, 18 mai 2025

Moduł RO obejmuje rozstrzygającą turę wyborów prezydenckich z 2025 r. Zawiera opublikowany wynik ogólnokrajowy oraz próbkę trzech județe: Harghita, Satu Mare i Tulcea. Wynik ogólnokrajowy obejmuje także głosy z zagranicy. Pokrycie terytorialne ma wartość `sample`. Pozostałe județe, sektory Municipiul București, zagranica jako osobna jednostka, gminy (UAT), secții de votare i pierwsza tura są poza zakresem przykładu.

## Źródła

- **România.** Biroul Electoral Central opublikował protokół krajowy z 20 maja 2025 r. Curtea Constituțională a României przytoczyła jego wyniki i zatwierdziła je w pkt 1 sentencji, w Hotărârea nr. 43/2025 opublikowanej w Monitorul Oficial nr. 477. Liczby w CSV przepisano z sentencji. Podczas weryfikacji plik BEC zwracał HTTP 403, dlatego użyto dostępnej kopii orzeczenia. [Protokół BEC](https://prezidentiale2025.bec.ro/wp-content/uploads/2025/05/RFT1_2.pdf) · [Orzeczenie CCR](https://www.ccr.ro/wp-content/uploads/2025/05/Hotarare_43_2025.pdf) · [Kopia orzeczenia](https://www.stiripesurse.ro/media/documents/202505/media-174790782008932800.pdf)
- **Harghita.** Biroul Electoral Județean nr. 21 Harghita, Anexa nr. 2A, strony 1–2. [Protokół](https://hr.prefectura.mai.gov.ro/wp-content/uploads/sites/52/2025/05/PV-centralizator-18-mai-2025-ANO.pdf)
- **Satu Mare.** Biroul Electoral Județean nr. 32 Satu Mare, Anexa nr. 2A, strony 1–2. [Protokół](https://sm.prefectura.mai.gov.ro/wp-content/uploads/sites/32/2025/05/PV-centralizare-_BEJ-_-anexa-2A.pdf)
- **Tulcea.** Biroul Electoral Județean nr. 38 Tulcea, proces-verbal nr. 1274/19.05.2025, Anexa nr. 2A, strony 1–2. [Protokół](https://tl.prefectura.mai.gov.ro/wp-content/uploads/sites/20/2025/05/PV-centralizator-al-rezultatelor-18.05.2025_p2025.pdf)

Dane zachowują kategorie **voturi valabil exprimate** i **voturi nule** oraz osobną liczbę **alegători care s-au prezentat la urne**. W wyniku krajowym liczba głosujących przewyższa sumę głosów ważnych i nieważnych o 70. Import zachowuje wszystkie trzy liczby zgodnie z publikacją. Do sumowania głosów na kandydatów używa wyłącznie **voturi valabil exprimate**. Trzy județe mają oddzielne wyniki z własnych protokołów.

## Odtworzenie

W katalogu głównym repozytorium, z PHP CLI 8.x, uruchom:

```sh
php tests/countries/ro/presidential-runoff.php
(
    set -e
    ro_tmp="$(mktemp)"
    trap 'rm -f "$ro_tmp"' EXIT
    php scripts/countries/ro/import-presidential-runoff.php > "$ro_tmp"
    diff -u LimeControlElectionPolls/data/countries/ro/presidential-2025-round-2.json "$ro_tmp"
)
```

Wejście to [transkrypcja CSV](../../../scripts/countries/ro/presidential-2025-round-2.csv) w UTF-8. Aby odtworzyć ją z publikacji, dla wyniku krajowego odczytaj sentencję orzeczenia, a dla okręgów pola a, b, c, d oraz głosy na kandydatów w polu g. Przekaż ścieżkę do CSV jako opcjonalny argument importera. Importer generuje JSON na standardowe wyjście i sprawdza zgodność głosów na kandydatów z sumą głosów ważnych. Test porównuje zapisany JSON z wynikiem importu i liczbami z protokołów. Oba polecenia działają offline.

JSON ma lokalny format wersji 1. Zawiera identyfikator głosowania, lokalne etykiety, liczby całkowite i odsyłacz do źródła przy każdym wyniku. Adapter można wywołać bez LimeSurvey.
