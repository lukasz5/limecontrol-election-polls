#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later

import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess


SOURCE = {
    "authority": "Junta Electoral Central",
    "publisher": "Boletín Oficial del Estado",
    "document": "BOE-A-2023-18907",
    "url": "https://www.boe.es/boe/dias/2023/09/01/pdfs/BOE-A-2023-18907.pdf",
    "sha256": "f2146cfbf00d2b6eb6f8dd0dcdebc1e10298019589b2254e244e0ebc513d2f8a",
    "table": "Cuadro I. Resumen general",
    "page": 122202,
    "territorial_codes": "https://www.ine.es/daco/daco42/codmun/cod_provincia.htm",
}

# CPRO (Instituto Nacional de Estadística), listed in code order using BOE labels.
NAMES = (
    "Araba/Álava", "Albacete", "Alicante/Alacant", "Almería", "Ávila",
    "Badajoz", "Balears (Illes)", "Barcelona", "Burgos", "Cáceres", "Cádiz",
    "Castellón/Castelló", "Ciudad Real", "Córdoba", "Coruña (A)", "Cuenca",
    "Girona", "Granada", "Guadalajara", "Gipuzkoa", "Huelva", "Huesca",
    "Jaén", "León", "Lleida", "Rioja (La)", "Lugo", "Madrid", "Málaga",
    "Murcia", "Navarra", "Ourense", "Asturias", "Palencia", "Palmas (Las)",
    "Pontevedra", "Salamanca", "Santa Cruz de Tenerife", "Cantabria", "Segovia",
    "Sevilla", "Soria", "Tarragona", "Teruel", "Toledo", "Valencia/València",
    "Valladolid", "Bizkaia", "Zamora", "Zaragoza", "Ceuta", "Melilla",
)

LABELS = {
    "electores": "Electores",
    "votantes": "Votantes",
    "votos_validos": "Votos válidos",
    "votos_a_candidaturas": "Votos a candidaturas",
    "votos_en_blanco": "Votos en blanco",
    "votos_nulos": "Votos nulos",
}
NATIONAL = "Total estatal"
NUMBER = re.compile(r"(?:0|[1-9][0-9]{0,2}(?:\.[0-9]{3})*)")


def parse_summary(page: str) -> dict:
    names = (*NAMES, NATIONAL)
    rows = {}
    for line in page.splitlines():
        name, *values = re.split(r"\s{2,}", line.strip())
        if name not in names:
            continue
        if name in rows or len(values) != len(LABELS) or any(
            NUMBER.fullmatch(value) is None for value in values
        ):
            raise ValueError(f"Fila duplicada o inválida en el Cuadro I: {name}")
        counts = dict(zip(LABELS, (int(value.replace(".", "")) for value in values)))
        if (
            counts["votantes"] > counts["electores"]
            or counts["votantes"] != counts["votos_validos"] + counts["votos_nulos"]
            or counts["votos_validos"] != counts["votos_a_candidaturas"] + counts["votos_en_blanco"]
        ):
            raise ValueError(f"Desglose incoherente en el Cuadro I: {name}")
        rows[name] = counts

    missing = set(names) - rows.keys()
    if missing:
        raise ValueError("Faltan filas del Cuadro I: " + ", ".join(sorted(missing)))
    for key in LABELS:
        if sum(rows[name][key] for name in NAMES) != rows[NATIONAL][key]:
            raise ValueError(f"El total estatal no coincide con las circunscripciones: {LABELS[key]}")

    districts = {}
    for number, name in enumerate(NAMES, start=1):
        districts[f"ES:{number:02d}"] = {
            "name": name,
            "territory_type": "ciudad_autonoma" if name in ("Ceuta", "Melilla") else "provincia",
            "parent": "ES",
            "counts": rows[name],
        }

    return {
        "schema": 1,
        "country": {"code": "ES", "name": "España"},
        "election": {"date": "2023-07-23", "chamber": "Congreso de los Diputados"},
        "source": SOURCE,
        "count_labels": LABELS,
        "national": {"name": NATIONAL, "counts": rows[NATIONAL]},
        "constituencies": districts,
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="Importa el Cuadro I del BOE-A-2023-18907.")
    parser.add_argument("pdf", type=Path)
    args = parser.parse_args()
    try:
        pdf = args.pdf.read_bytes()
        if hashlib.sha256(pdf).hexdigest() != SOURCE["sha256"]:
            raise ValueError("El SHA-256 del PDF no coincide con BOE-A-2023-18907.")
        result = subprocess.run(
            ["pdftotext", "-f", "2", "-l", "2", "-layout", "-enc", "UTF-8", "-", "-"],
            input=pdf, stdout=subprocess.PIPE, check=True,
        )
        data = parse_summary(result.stdout.decode("utf-8"))
    except (OSError, ValueError, subprocess.CalledProcessError) as error:
        parser.exit(1, f"{error}\n")
    print(json.dumps(data, indent=2, ensure_ascii=False))


if __name__ == "__main__":
    main()
