#!/usr/bin/env python3
"""Convert the pinned German election and US Census shapefiles; requires pyshp 2.3.1."""
import argparse
import hashlib
import json
from pathlib import Path
import shapefile

ROOT = Path(__file__).resolve().parents[1] / 'LimeControlElectionPolls/data'
SOURCES = {
    'DE': ('3e6fc89bba314a7840ad1dde3de29e7cd4116962b3f92aef698083e27a05784a',
           'https://www.bundeswahlleiterin.de/dam/jcr/556bec9c-be80-4818-a368-fe6596f15f08/btw25_geometrie_wahlkreise_shp_geo.zip'),
    'US': ('7bc773d83c01b6df69b8aada9c2b5983d97f22f4551947cc5c00b87c663223ef',
           'https://www2.census.gov/geo/tiger/GENZ2024/shp/cb_2024_us_state_20m.zip'),
}

def convert(country, archive):
    if hashlib.sha256(archive.read_bytes()).hexdigest() != SOURCES[country][0]:
        raise ValueError('Unrecognized source archive: ' + SOURCES[country][1])
    if country == 'DE':
        areas = json.loads((ROOT / 'countries/de/bundestagswahl-2025.json').read_bytes())['areas']
        expected = {'DE:' + code for code in areas if code.startswith('Wahlkreis:')}
    else:
        areas = json.loads((ROOT / 'us/president-2024.json').read_bytes())['jurisdictions']
        expected = {'US:' + code for code in areas if code != 'US'}
    result = {}
    with shapefile.Reader(str(archive), encoding='utf-8') as shp:
        for record in shp.iterShapeRecords():
            props = record.record.as_dict()
            if country == 'DE':
                code = 'Wahlkreis:%03d' % props['WKR_NR']
                if areas[code]['parent'] != 'Land:' + props['LAND_NR']:
                    raise ValueError('Land differs for ' + code)
                key = 'DE:' + code
            else:
                if props['STUSPS'] == 'PR':
                    continue  # Puerto Rico is in the cartographic file but has no presidential votes.
                key = 'US:' + props['STUSPS']
            if key in result or key not in expected:
                raise ValueError('Unexpected or duplicate election unit ' + key)
            geometry = record.shape.__geo_interface__
            polygons = geometry['coordinates']
            if geometry['type'] == 'Polygon':
                polygons = [polygons]
            elif geometry['type'] != 'MultiPolygon':
                raise ValueError(geometry['type'])
            result[key] = [[[[round(x, 5), round(y, 5)] for x, y in ring] for ring in polygon] for polygon in polygons]
    if result.keys() != expected:
        raise ValueError('Missing map features: ' + str(expected - result.keys()))
    (ROOT / 'election-maps' / (country + '.json')).write_text(json.dumps(result,sort_keys=True,separators=(',', ':')) + '\n')

if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('country', choices=SOURCES)
    parser.add_argument('archive', type=Path)
    args = parser.parse_args()
    convert(args.country,args.archive)
