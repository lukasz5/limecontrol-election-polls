#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Rebuild the 2022 Malta and 2023 Athens A boundary layers from downloaded source files."""
import argparse
import hashlib
import json
from pathlib import Path
from zipfile import ZipFile

import numpy as np
import shapely as geo
from PIL import Image
from pyogrio.raw import read
from pyproj import Transformer
from rasterio.features import shapes
from scipy.ndimage import distance_transform_edt, label
from shapely.affinity import affine_transform
from shapely.geometry import shape

OUTPUT = Path(__file__).resolve().parents[1] / 'LimeControlElectionPolls/data/election-maps/mediterranean'
ATHENS = 'https://opendata.cityofathens.gr/dataset/gis-athens-26fc7f34-6439-11ee-88f1-0242ac120004'
RIU = 'https://riu.gov.mt/malta-local-and-regional-lau2/'
COMMONS = 'https://commons.wikimedia.org/wiki/File:Malta_general_election_2022.png'

# RIU LocalityId, using the 14th legislature's register (not the 2025 redistribution).
WHOLE = {
    1: [1, 18, 27, 34, 47, 58], 2: [3, 4, 5, 8, 29, 65], 3: [10, 26, 35, 36],
    4: [20, 45, 57, 62], 5: [15, 40, 31, 49, 51, 67], 6: [6, 9],
    7: [16, 38, 68, 50], 8: [13, 14, 28, 32], 9: [24, 41, 53, 60, 61],
    10: [21, 46, 52, 59], 11: [2, 12, 39], 12: [37],
    13: [11, 19, 22, 23, 25, 30, 42, 43, 48, 54, 56, 63, 64, 66],
}
# Pixel component IDs 105 and 111 distinguish the detached hamlets from their main districts.
# For each colour in DHoggard's map, order connected components by decreasing filled area.
COLOURS = {
    (235, 1, 43): [7], (84, 152, 254): [12], (187, 0, 0): [6, 1],
    (136, 0, 0): [5, 4, 105], (119, 0, 0): [3, 2], (18, 60, 254): [11, 111],
    (0, 0, 187): [10], (0, 0, 221): [9], (18, 113, 254): [8],
}
# Locality -> (minority component in this locality, district, remaining district).
SPLIT = {7: (6, 6, 7), 17: (2, 2, 4), 33: (105, 5, 6), 44: (10, 10, 12), 55: (111, 11, 12)}
# Pixel to RIU EPSG:3857, fitted to the main island coastline by trimmed nearest-neighbour
# least squares. Ground residual at latitude 36°: median 14 m, 95th percentile 44 m.
PIXEL_FRAME = [16.9803626, 0.082795636, 0.0977044662, -17.0818935, 1580587.75, 4301588.85]


def require(condition, message):
    if not condition:
        raise ValueError(message)


def checked_bytes(path, digest):
    data = path.read_bytes()
    require(hashlib.sha256(data).hexdigest() == digest, f'Source file has changed: {path}')


def coordinates(geometries, crs):
    project = Transformer.from_crs(crs, 4326, always_xy=True)
    result = {}
    for code, geometry in geometries.items():
        wgs84 = geo.transform(geometry, project.transform, interleaved=False)
        # Snap shared edges to the same precision grid. Check that each ring survives export.
        geometry = geo.set_precision(wgs84, 0.000001)
        parts = geo.get_parts(geo.normalize(geometry))
        require(len(parts) > 0 and all(g.geom_type == 'Polygon' and g.is_valid for g in parts), code)
        result[code] = [[np.round(np.asarray(ring.coords), 6).tolist()
                         for ring in [polygon.exterior, *polygon.interiors]] for polygon in parts]
    round_trip = [shape({'type': 'MultiPolygon', 'coordinates': polygons}) for polygons in result.values()]
    require(all(g.is_valid for g in round_trip) and geo.coverage_is_valid(round_trip), 'Invalid exported coverage')
    return result


def athens(path):
    # The city portal wraps the original shapefile download (resource 360) in a CKAN bundle.
    with ZipFile(path) as bundle:
        original = bundle.read('360')
    require(hashlib.sha256(original).hexdigest() == '997192609d714155c3c4a7888de455d8675455aff7f5b9fa9549fffc7bdb5f21',
            'Athens original source archive has changed')
    meta, _, wkbs, attrs = read(original)
    numbers = attrs[list(meta['fields']).index('no')]
    require(sorted(numbers) == list(range(1, 8)) and meta['crs'] == 'EPSG:2100', 'Athens 7 communities')
    city = geo.union_all(geo.from_wkb(wkbs))
    require(city.geom_type == 'Polygon' and 37e6 < city.area < 40e6, 'Athens extent')
    return {
        'unit': 'Okręg parlamentarny Ateny A',
        'source': ATHENS,
        'attribution': 'Δήμος Αθηναίων (Miasto Ateny), 6.10.2023, CC BY 3.0 GR '
                       '(https://creativecommons.org/licenses/by/3.0/gr/). Scalono siedem jednostek miasta i uproszczono granicę.',
        'note': 'Mapa obejmuje okręg Ateny A, odpowiadający gminie Ateny. '
                'W archiwum z 25 czerwca 2023 tylko ten okręg ma wyniki głosowania na listy.',
        'metricLabel': 'Udział listy w ważnych głosach (%)',
        'features': coordinates({'GR:D:05': city.simplify(5)}, meta['crs']),
    }


def district_masks(image):
    pixels = np.asarray(image.convert('RGB'))
    classes = np.zeros(pixels.shape[:2], dtype=np.uint8)
    for rgb, components in COLOURS.items():
        groups, _ = label((pixels == rgb).all(axis=2))
        counts = np.bincount(groups.ravel())
        counts[0] = 0
        for part, code in zip(np.argsort(counts)[::-1], components):
            require(counts[part] >= 1000, f'Missing historical component {code}')
            classes[groups == part] = code
    return classes


def class_polygons(classes, codes):
    # Restrict interpolation to only the two legally admissible components in each split locality.
    missing = ~np.isin(classes, codes)
    nearest = distance_transform_edt(missing, return_distances=False, return_indices=True)
    labels = classes[tuple(nearest)]
    groups = {}
    for geometry, value in shapes(labels):
        groups.setdefault(int(value), []).append(affine_transform(shape(geometry), PIXEL_FRAME))
    return {value: geo.union_all(parts) for value, parts in groups.items()}


def malta(locality_zip, historical_map):
    checked_bytes(locality_zip, 'c65759616cefaf0e2109ea95026de31e9e50f64be2e5de3d7df88c1e52a19d50')
    checked_bytes(historical_map, 'c658c3a51cb72e02dbf9c723b3fd9a580b4452dc3947857f8ed554a0ceb39905')
    meta, _, wkbs, attrs = read('/vsizip/' + str(locality_zip.resolve()) + '/Malta LAU2/Malta_LAU2.shp')
    local = dict(zip(attrs[list(meta['fields']).index('LocalityId')], geo.from_wkb(wkbs)))
    require(meta['crs'] == 'EPSG:3857' and set(local) == set(range(1, 70)), 'Unexpected RIU localities')
    # RIU lists the uninhabited reserve Filfla separately as ID 69. No electorate is attributed to it.
    whole_codes = [i for ids in WHOLE.values() for i in ids]
    require(sorted(whole_codes + list(SPLIT)) == list(range(1, 69)), 'Incomplete register')
    districts = {k: [local[i] for i in ids] for k, ids in WHOLE.items()}
    with Image.open(historical_map) as image:
        classes = district_masks(image)
    for index, (component, small_district, rest_district) in SPLIT.items():
        pair = class_polygons(classes, (component, rest_district))
        clipped = local[index].intersection(pair[component])
        # One sub-area per split locality. Raster/shoreline differences can create edge slivers.
        part = max(geo.get_parts(clipped), key=lambda g: g.area)
        require(0.015 < part.area / local[index].area < 0.45, f'Review split in locality {index}')
        districts[small_district].append(part)
        districts[rest_district].append(local[index].difference(part))
    dissolved = [geo.union_all(districts[k], grid_size=0.01) for k in sorted(districts)]
    require(abs(sum(g.area for g in dissolved) - sum(local[k].area for k in range(1, 69))) < 200,
            'Area lost in subdivision')
    require(geo.coverage_is_valid(dissolved), 'Overlapping or misaligned district boundaries')
    simplified = geo.coverage_simplify(dissolved, 10)
    keys = [f'MT-D{k:02d}' for k in sorted(districts)]
    return {
        'unit': 'Okręgi wyborcze do Kamra tad-Deputati',
        'source': RIU,
        'attribution': f'Research Innovation Unit ({RIU}), granice miejscowości. DHoggard, mapa „Malta general election 2022” '
                       f'({COMMONS}). Dopasowanie, cyfryzacja podziałów i uproszczenie przez LimeControl. '
                       'Pochodna warstwa MT — Creative Commons Attribution-ShareAlike 4.0 International (https://creativecommons.org/licenses/by-sa/4.0/).',
        'note': 'Wszystkie 13 okręgów z marca 2022. Granice wewnątrz Fgury, Naxxar, Ħaż-Żebbuġ, Luqi i San Pawl il-Baħar '
                'odtworzono w przybliżeniu z mapy historycznej. Ustalając okręg adresu przy takiej granicy, sprawdź rejestr wyborczy. '
                'Wynik przedstawia pierwsze preferencje według afiliacji kandydata.',
        'metricLabel': 'Udział w ważnych pierwszych preferencjach (%)',
        'features': coordinates(dict(zip(keys, simplified)), meta['crs']),
    }


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--athens-zip', type=Path)
    p.add_argument('--malta-localities', type=Path)
    p.add_argument('--malta-map', type=Path)
    p.add_argument('--output', type=Path, default=OUTPUT)
    args = p.parse_args()
    if bool(args.malta_map) != bool(args.malta_localities) or not (args.athens_zip or args.malta_map):
        p.error('Supply --athens-zip and/or both Malta source files')
    args.output.mkdir(parents=True, exist_ok=True)
    layers = {}
    if args.athens_zip:
        layers['GR'] = athens(args.athens_zip)
    if args.malta_map:
        layers['MT'] = malta(args.malta_localities, args.malta_map)
    for code, layer in layers.items():
        (args.output / f'{code}.json').write_text(json.dumps(layer, ensure_ascii=False, separators=(',', ':')) + '\n')


if __name__ == '__main__':
    main()
