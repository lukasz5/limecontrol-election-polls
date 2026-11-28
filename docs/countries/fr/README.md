# France · Élection présidentielle 2022

Le module FR couvre les résultats définitifs des deux tours des 10 et 24 avril 2022. Il importe les fichiers départementaux du Ministère de l’Intérieur et calcule le résultat **France entière** par addition des lignes. Le test compare ce calcul aux résultats proclamés par le Conseil constitutionnel. Les résultats par candidat se lisent dans **Voix**. Le dénominateur pour une part des voix est **Exprimés**. Les **Blancs** et les **Nuls** sont comptés séparément et seuls les **Votants** les incluent avec les **Exprimés**.

## Périmètre territorial

Chaque tour comporte 107 codes dans l’export départemental. Il couvre 96 départements métropolitains, dont `2A` et `2B`, cinq départements d’outre-mer, cinq autres entrées d’outre-mer et le total des **Français établis hors de France** (`ZZ`). La ligne `ZX` regroupe Saint-Martin et Saint-Barthélemy selon l’export. Les codes électoraux du fichier, comme `01` pour l’Ain ou `ZA` pour la Guadeloupe, sont conservés. `ZZ` contribue à **France entière** et représente le vote consulaire agrégé.

Le Ministère de l’Intérieur publie aussi des résultats par région, commune, circonscription législative et bureau de vote. Le module couvre l’export départemental, y compris ses lignes d’outre-mer et de vote consulaire. Il laisse les autres exports en dehors du périmètre de cet import. Le jeu de données permet une lecture locale dans le code PHP via `Presidential2022::load()`. Dans le planificateur, une campagne rattachée à la France donne accès aux deux tours et aux unités territoriales de cet export.

## Reproduire depuis le dépôt

Le test fonctionne hors ligne avec PHP CLI 8.0 ou ultérieur.

```sh
php tests/countries/fr/presidential-2022.php
```

La reconstruction requiert aussi l’extension PHP `iconv`. Exécuter les commandes suivantes depuis la racine du dépôt. Les deux ressources TXT utilisent Windows-1252 et le point-virgule comme séparateur.

```sh
set -e
workdir=$(mktemp -d)
trap 'rm -rf "$workdir"' EXIT
curl -fLsS https://www.data.gouv.fr/fr/datasets/r/8b4d68f6-4490-4afc-b632-6c259073a4b9 -o "$workdir/t1.txt"
curl -fLsS https://www.data.gouv.fr/fr/datasets/r/8986f174-d47e-46e5-a499-5d352d9422b3 -o "$workdir/t2.txt"
php scripts/countries/fr/import-presidential-2022.php "$workdir/t1.txt" "$workdir/t2.txt" > "$workdir/presidential-2022.json"
cmp "$workdir/presidential-2022.json" LimeControlElectionPolls/data/countries/fr/presidential-2022.json
php tests/countries/fr/presidential-2022.php "$workdir/t1.txt" "$workdir/t2.txt"
```

Le JSON contient le SHA-256 de chaque export. Le test vérifie le périmètre, la cohérence des bulletins, les voix de chaque candidat et la concordance des sommes territoriales avec les résultats nationaux des deux tours.

## Sources officielles

- Ministère de l’Intérieur, résultats définitifs. [Premier tour](https://www.data.gouv.fr/datasets/election-presidentielle-des-10-et-24-avril-2022-resultats-definitifs-du-1er-tour?resource_id=8b4d68f6-4490-4afc-b632-6c259073a4b9) · [Second tour](https://www.data.gouv.fr/datasets/election-presidentielle-des-10-et-24-avril-2022-resultats-definitifs-du-2nd-tour?resource_id=8986f174-d47e-46e5-a499-5d352d9422b3)
- Conseil constitutionnel, résultats proclamés. [Décision n° 2022-195 PDR, article 1](https://www.legifrance.gouv.fr/jorf/id/JORFTEXT000045570394) · [Décision n° 2022-197 PDR, paragraphe 22](https://www.legifrance.gouv.fr/juri/id/CONSTEXT000045802101)
- Ministère de l’Intérieur, abstentions et résultats récapitulatifs. [Archive France entière](https://www.archives-resultats-elections.interieur.gouv.fr/resultats/presidentielle-2022/FE.php)
