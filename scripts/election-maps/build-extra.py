#!/usr/bin/env python3
"""Build election-date reference boundaries. Requires shapely 2, pyproj, pyshp. See docs/extra-election-maps.md."""
import argparse
from collections import defaultdict
import hashlib
import json
from pathlib import Path
import urllib.request
import zipfile

from pyproj import CRS, Transformer
import shapefile
import shapely
from shapely.geometry import shape, Polygon, MultiPolygon
from shapely.ops import unary_union

ROOT = Path(__file__).resolve().parents[2]
DATA = ROOT / 'LimeControlElectionPolls' / 'data'
SOURCES = json.loads(Path(__file__).with_name('extra-sources.json').read_text())


def read_json(path):
    return json.loads(path.read_text())


def crosswalk(mapping):
    """Invert explicit disjoint sets, rejecting double assignments."""
    result = {}
    for code, names in mapping.items():
        for name in names:
            if name in result:
                raise ValueError(f'Duplicate assignment: {name}')
            result[name] = code
    return result


def projected(crs):
    return Transformer.from_crs(crs, 4326, always_xy=True).transform


def shapefile_crs(path):
    with zipfile.ZipFile(path) as z:
        wkt = z.read(next(n for n in z.namelist() if n.lower().endswith('.prj'))).decode()
        return CRS.from_wkt(wkt)


def polygons(g):
    if g.geom_type == 'Polygon':
        return [g]
    if not hasattr(g, 'geoms'):
        return []
    return [p for component in g.geoms for p in polygons(component)]


def dissolve(units, crs):
    projection = projected(crs)
    return {key: shapely.transform(unary_union([shapely.make_valid(p) for p in parts]), projection, interleaved=False) for key, parts in units.items()}


def cyprus(folder):
    # DLS administrative code: Keryneia (2) has no local result in the 2023 archive.
    codes = {1:'lefkosia',3:'ammochostos',4:'larnaka',5:'lemesos',6:'pafos'}
    path = folder/'cy-old.zip'
    units = defaultdict(list)
    with shapefile.Reader(str(path)) as reader:
        for item in reader.iterShapeRecords(fields=['DIST_CODE']):
            district = item.record['DIST_CODE']
            if district != 2:
                units['CY:' + codes[district]].append(shape(item.shape.__geo_interface__))
    return dissolve(units, shapefile_crs(path))


def estonia(folder):
    # Riigikogu Election Act §8. Exclude Tallinn from Harju and Tartu city from Tartu County.
    counties = crosswalk({4:['0037','0071'],5:['0039','0056','0074'],6:['0060'],7:['0045'],8:['0052','0084'],
                          9:['0050','0079'],11:['0087','0081','0064'],12:['0068']})
    parts = crosswalk({1:['0176','0614','0339'],2:['0298','0387','0596'],3:['0482','0524']})
    units = defaultdict(list)
    seen = set()
    with shapefile.Reader(str(folder/'ee.zip')) as reader:
        for item in reader.iterShapeRecords(fields=['OKOOD','MKOOD']):
            municipality = item.record['OKOOD']
            if municipality != '0784':
                district = 10 if municipality == '0793' else counties[item.record['MKOOD']]
                units[f'EE-RK-{district:02d}'].append(shape(item.shape.__geo_interface__))
    with shapefile.Reader(str(folder/'ee-a.zip')) as reader:
        for idx, record in enumerate(reader.iterRecords(fields=['OKOOD','AKOOD'])):
            if record['OKOOD'] == '0784':
                seen.add(record['AKOOD'])
                district = parts[record['AKOOD']]
                units[f'EE-RK-{district:02d}'].append(shape(reader.shape(idx).__geo_interface__))
    assert seen == parts.keys()
    assert shapefile_crs(folder/'ee.zip') == shapefile_crs(folder/'ee-a.zip')
    return dissolve(units, shapefile_crs(folder/'ee.zip'))


def latvia(folder):
    # CVK's 2022 list also assigns Varakļānu to Vidzeme under transitional provision 12.
    groups = {1:([],['Rīgas']),
              2:('Ādažu Alūksnes Cēsu Gulbenes Ķekavas Limbažu Madonas Mārupes Ogres Olaines Ropažu Salaspils Saulkrastu Siguldas Smiltenes Valkas Valmieras Varakļānu'.split(),['Jūrmalas']),
              3:('Augšdaugavas Balvu Krāslavas Līvānu Ludzas Preiļu Rēzeknes'.split(),['Daugavpils','Rēzeknes']),
              4:('Dienvidkurzemes Kuldīgas Saldus Talsu Ventspils'.split(),['Liepājas','Ventspils']),
              5:('Aizkraukles Bauskas Dobeles Jelgavas Jēkabpils Tukuma'.split(),['Jelgavas'])}
    names = crosswalk({k:[n+' novads' for n in towns]+[n+' pilsēta' for n in cities] for k,(towns,cities) in groups.items()})
    source = read_json(folder/'lv.geojson')
    assert set(names) == {f['properties']['NOSAUKUMS'] for f in source['features']}
    units = defaultdict(list)
    for f in source['features']:
        units['LV:'+str(names[f['properties']['NOSAUKUMS']])].append(shape(f['geometry']))
    return dissolve(units, source['crs']['properties']['name'])


def luxembourg(folder):
    canton = crosswalk({'CENTRE':['Luxembourg','Mersch'], 'EST':['Echternach','Grevenmacher','Remich'],
                        'NORD':['Clervaux','Diekirch','Redange','Vianden','Wiltz'], 'SUD':['Capellen','Esch-sur-Alzette']})
    source = read_json(folder/'lu-polys')['features']
    assert set(canton) == {f['properties']['CANTON'] for f in source}
    units = defaultdict(list)
    for f in source:
        units['LU:'+canton[f['properties']['CANTON']]].append(shape(f['geometry']))
    return dissolve(units, 4326)


def slovenia(folder):
    obj = read_json(folder/'si33.json')
    scale, offset = obj['transform']['scale'], obj['transform']['translate']
    arcs = []
    for arc in obj['arcs']:
        x = y = 0
        points = []
        for dx, dy in arc:
            x += dx
            y += dy
            points.append((x * scale[0] + offset[0], y * scale[1] + offset[1]))
        arcs.append(points)
    def ring(refs):
        points = []
        for ref in refs:
            part = arcs[ref] if ref >= 0 else list(reversed(arcs[~ref]))
            if points and points[-1] != part[0]:
                raise ValueError('Disconnected TopoJSON arc')
            points.extend(part[1:] if points else part)
        return points
    results = read_json(DATA/'countries/si/dz-2022.json')['areas']
    features = {}
    for g in obj['objects']['okraji']['geometries']:
        code = 'SI:'+str(g['properties']['VDV_ID'])
        normalize = lambda name: ''.join(c for c in name.casefold() if c.isalnum())
        assert normalize('Volilni okraj '+results[code]['name']) == normalize(g['properties']['VDV_UIME'])
        encoded = [g['arcs']] if g['type'] == 'Polygon' else g['arcs']
        shapes = [[ring(refs) for refs in p] for p in encoded]
        features[code] = MultiPolygon([Polygon(shell, holes) for shell, *holes in shapes])
    return features

# Every entry binds the geometry to the snapshot in the plugin's named election/round.
LAYERS = {
    'SI': (slovenia, ['dz-2022'], 88, 'Okręgi głosowania (volilni okraji)',
           'https://www.dvk-rs.si/arhivi/dz2022/assets/maps/D33_topojson_simplifiedV2.json',
           'DVK, archiwum wyborów 2022. Geodetska uprava Republike Slovenije, register prostorskih enot, CC BY 4.0. Geometria uproszczona.',
           'Mapa obejmuje 88 okręgów głosowania powszechnego. Mandaty dwóch mniejszości narodowych pochodzą z odrębnych wyborów.', 'Udział w ważnych głosach'),
    'EE': (estonia, ['riigikogu-2023'], 12, 'Okręgi Riigikogu',
           'https://geoportaal.maaruum.ee/est/ruumiandmed/haldus-ja-asustusjaotus/ajalooline-haldusjaotus-p827.html',
           'Administrative and settlement units, Estonian Land Board, 01.01.2023. Agregacja i uproszczenie wg licencji otwartych danych Maa-amet.',
           '12 okręgów złożonych z jednostek EHAK. Tallinn podzielono według ośmiu dzielnic, a Tartu ma osobny okręg.', 'Udział w ważnych głosach'),
    'LU': (luxembourg, ['legislatives-2023'], 4, 'Okręgi Izby Deputowanych',
           'https://data.public.lu/fr/datasets/limites-administratives-du-grand-duche-de-luxembourg/',
           'Administration du cadastre et de la topographie, granice gmin 2023, CC0 1.0. Agregacja i uproszczenie.',
           'Cztery okręgi według kantonów. Kolor pokazuje część mandatów w okręgu przyznaną liście w końcowym protokole.', 'Udział w mandatach okręgu'),
    'LV': (latvia, ['saeima-2022'], 5, 'Okręgi Saeimy',
           'https://data.gov.lv/dati/dataset/atr',
           'Centrālā statistikas pārvalde, Administratīvās teritorijas 2021, CC0 1.0. Agregacja i uproszczenie.',
           'Pięć okręgów odtworzonych z 43 jednostek. W wyborach 2022 Varakļānu należało do Vidzeme. W wyniku Rygi uwzględniono również głosy z zagranicy. Procent liczony wśród ważnych kart.', 'Udział w ważnych kartach'),
    'CY': (cyprus, ['presidential-2023-r1','presidential-2023-r2'], 5, 'Dystrykty (eparchies)',
           'https://www.data.gov.cy/en/dataset/187',
           'Department of Lands and Surveys, granice sprzed 1.07.2024, CC BY 4.0. Agregacja i uproszczenie.',
           'Pięć dystryktów z wynikiem z danej tury. Granice administracyjne obejmują także części poza kontrolą rządu. Głosy zagraniczne są osobną pozycją w archiwum, a Keryneia nie ma osobnego wyniku.', 'Udział w ważnych głosach'),
}


def encode_multipolygon(boundary):
    parts = []
    for polygon in polygons(boundary):
        rings = [polygon.exterior, *polygon.interiors]
        parts.append([[[round(x, 5), round(y, 5)] for x,y in ring.coords] for ring in rings])
    return parts


def display_coverage(features):
    """Simplify one shared network of district boundaries on the final coordinate grid."""
    codes = sorted(features)
    originals = [unary_union(polygons(shapely.make_valid(features[code]))) for code in codes]
    grid = 0.00001
    shapes = shapely.set_precision(originals, grid)
    if not shapely.coverage_is_valid(shapes):
        # Edge-match intersections already present in the source or introduced by grid snapping.
        # Do not fill water bodies/enclaves or snap distant boundaries together.
        shapes = shapely.coverage_clean(shapes, gap_width=0, snapping_distance=0)
    if not shapely.coverage_is_valid(shapes):
        raise ValueError('Source district edges could not be reconciled')
    simplified = shapely.set_precision(shapely.coverage_simplify(shapes, 0.00065), grid)
    output = {}
    for code, original, boundary in zip(codes, originals, simplified):
        if boundary.is_empty or original.symmetric_difference(boundary).area > original.area * 0.01:
            raise ValueError('Boundary simplification changed more than 1% of the area: ' + code)
        parts = encode_multipolygon(boundary)
        rounded = shape({'type':'MultiPolygon','coordinates':parts})
        if not rounded.is_valid:
            # A component narrower than the precision grid may collapse to a point/line.
            parts = encode_multipolygon(unary_union(polygons(shapely.make_valid(rounded))))
        output[code] = parts
    # Check coordinates as delivered to PHP, after decimal serialization.
    delivered = [shape({'type':'MultiPolygon','coordinates':parts}) for parts in output.values()]
    if not shapely.is_valid(delivered).all() or not shapely.coverage_is_valid(delivered):
        raise ValueError('Output districts overlap or have mismatched edges')
    return output


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('cache', type=Path, help='Directory for the verified original files')
    parser.add_argument('--output', type=Path, default=DATA/'election-maps/extra')
    parser.add_argument('--check', action='store_true', help='Compare the regenerated files with the packaged bytes')
    args = parser.parse_args()
    args.cache.mkdir(parents=True, exist_ok=True)
    args.output.mkdir(parents=True, exist_ok=True)
    for name, source in SOURCES.items():
        target = args.cache/name
        if not target.exists():
            with urllib.request.urlopen(source['url'], timeout=90) as response:
                raw = response.read()
        else:
            raw = target.read_bytes()
        if hashlib.sha256(raw).hexdigest() != source['sha256']:
            raise ValueError('Changed source checksum: '+name)
        if not target.exists():
            target.write_bytes(raw)
    for country, (build, contests, count, unit, source, attribution, note, metric) in LAYERS.items():
        raw_features = build(args.cache)
        if len(raw_features) != count:
            raise ValueError(f'{country}: expected {count} electoral units, found {len(raw_features)}')
        features = display_coverage(raw_features)
        layer = dict(contests=contests, unit=unit, source=source, attribution=attribution, note=note, metricLabel=metric, features=features)
        encoded = (json.dumps(layer, ensure_ascii=False,separators=(',',':'))+'\n').encode('utf-8')
        target = args.output/f'{country}.json'
        if args.check:
            if target.read_bytes() != encoded:
                raise ValueError('Packaged boundary differs from verified build: ' + country)
        else:
            target.write_bytes(encoded)
        print(country, len(features), flush=True)


if __name__ == '__main__':
    main()
