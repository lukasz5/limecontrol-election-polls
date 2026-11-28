# España · Congreso de los Diputados · 23 de julio de 2023

El catálogo contiene el **Total estatal** y las **52 circunscripciones** del
**Cuadro I. Resumen general**, publicado por la **Junta Electoral Central** en
el **Boletín Oficial del Estado**. Las cifras de electores incluyen residentes
en España, residentes ausentes que viven en el extranjero y certificaciones
censales específicas de alta. [BOE-A-2023-18907, p. 122202, segunda página del PDF](https://www.boe.es/boe/dias/2023/09/01/pdfs/BOE-A-2023-18907.pdf#page=2)

Cada circunscripción tiene un identificador `ES:<CPRO>` con el código de dos
cifras del **Instituto Nacional de Estadística**. El catálogo conserva los
nombres del Cuadro I. Ceuta y Melilla figuran como **ciudades autónomas** y
tienen su propia circunscripción. [Códigos CPRO](https://www.ine.es/daco/daco42/codmun/cod_provincia.htm)

Las columnas son **Electores**, **Votantes**, **Votos válidos**, **Votos a
candidaturas**, **Votos en blanco** y **Votos nulos**. Los votos válidos son
la suma de los votos a candidaturas y los votos en blanco. Los votantes
son la suma de los votos válidos y los votos nulos.

El Cuadro I llega hasta circunscripción. Los municipios y las mesas
electorales quedan fuera del catálogo. El total de **Votos a candidaturas**
agrupa todas las listas. Los Cuadros II y III contienen el desglose por candidatura y el Cuadro II
recoge los escaños. Este importador abarca el Cuadro I.
La rectificación posterior se refiere a un candidato al **Senado** en Madrid.
[Resolución BOE-A-2023-19537](https://www.boe.es/buscar/doc.php?id=BOE-A-2023-19537)

## Reproducir el catálogo

Desde la raíz del repositorio, con Python 3.10 o posterior, `pdftotext`
(Poppler), `curl` y PHP CLI. El importador comprueba el SHA-256 del PDF, exige
las 52 circunscripciones y coteja su suma con el Total estatal publicado.

```sh
(
  set -eu
  workdir="$(mktemp -d)"
  trap 'rm -rf "$workdir"' EXIT
  curl -fL 'https://www.boe.es/boe/dias/2023/09/01/pdfs/BOE-A-2023-18907.pdf' \
    -o "$workdir/BOE-A-2023-18907.pdf"
  python3 scripts/countries/es/import-congreso-2023.py "$workdir/BOE-A-2023-18907.pdf" \
    > "$workdir/congreso-2023.json"
  diff -u LimeControlElectionPolls/data/countries/es/congreso-2023.json "$workdir/congreso-2023.json"
  php tests/countries/es/congreso-2023.php
)
```

El test de PHP funciona sin red y contrasta el total estatal y cuatro
circunscripciones con cifras de referencia del Cuadro I. También comprueba
el desglose y la suma de los 52 registros.

Para leer el catálogo desde PHP, carga
[`Congreso2023Catalog.php`](../../../LimeControlElectionPolls/src/Countries/ES/Congreso2023Catalog.php)
y llama a `LcepEsCongreso2023Catalog::load()`. La clave `national` contiene
el total publicado. La clave `constituencies` contiene las circunscripciones,
por ejemplo `constituencies['ES:28']` para Madrid. El catálogo es local y
la llamada no requiere una instalación de LimeSurvey.
