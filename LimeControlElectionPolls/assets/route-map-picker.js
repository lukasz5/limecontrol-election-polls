// SPDX-License-Identifier: GPL-2.0-or-later
(() => {
    'use strict';
    const picker = document.getElementById('ep-route-point-picker');
    if (!picker) return;
    const form = picker.closest('form');
    const shape = JSON.parse(picker.dataset.shape);
    const routeView = JSON.parse(picker.dataset.view);
    const svg = picker.querySelector('#ep-coordinate-map');
    const target = picker.querySelector('#ep-map-target');
    const region = picker.querySelector('#ep-map-region');
    const status = picker.querySelector('#ep-map-status');
    const confirm = picker.querySelector('#ep-map-confirm');
    const layer = name => svg.querySelector('[data-map-layer="' + name + '"]');
    const mod = (x, n) => ((x % n) + n) % n;
    const clamp = (x, min, max) => Math.max(min, Math.min(x, max));
    const polarLimit = 85.05112878;
    const width = 720, height = 400;
    let view = {...routeView};
    let selected = false;
    let tiles = new Map();

    function element(name, attrs) {
        const node = document.createElementNS('http://www.w3.org/2000/svg', name);
        for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value);
        return node;
    }

    const polygons = shape.polygons.map(rings => {
        const xs = rings[0].map(point => point[0]);
        const ys = rings[0].map(point => point[1]);
        return {rings, west: Math.min(...xs), east: Math.max(...xs), north: Math.min(...ys), south: Math.max(...ys)};
    });

    function input(index, key) {
        return form.elements.namedItem('stops[' + index + '][' + key + ']');
    }

    function readPoint(index) {
        const point = input(index, 'point').value.trim() || input(index, 'location').value.trim();
        const values = point.includes(';') ? point.replace(/,/g, '.').split(';') : point.split(',');
        if (values.length !== 2 || !values.every(value => /^[+-]?\d{1,3}(?:\.\d+)?$/.test(value.trim()))) return null;
        const [lat, lon] = values.map(Number);
        if (Math.abs(lat) > polarLimit || Math.abs(lon) > 180) return null;
        return {x: (lon + 180) / 360, y: (1 - Math.asinh(Math.tan(lat * Math.PI / 180)) / Math.PI) / 2};
    }

    function coordinates() {
        return [(Math.atan(Math.sinh(Math.PI * (1 - 2 * view.y))) * 180 / Math.PI).toFixed(6),
            (mod(view.x, 1) * 360 - 180).toFixed(6)].join(', ');
    }

    function drawLand(world, left, top) {
        const fragment = document.createDocumentFragment();
        for (const polygon of polygons) {
            if (polygon.south * world < top || polygon.north * world > top + height) continue;
            const firstWorld = Math.ceil(left / world - polygon.east);
            const lastWorld = Math.floor((left + width) / world - polygon.west);
            for (let copy = firstWorld; copy <= lastWorld; copy++) {
                const path = polygon.rings.map(ring => 'M' + ring.map(([x, y]) =>
                    ((x + copy) * world - left).toFixed(1) + ',' + (y * world - top).toFixed(1)).join(' ') + 'Z').join('');
                fragment.appendChild(element('path', {d: path}));
            }
        }
        layer('land').replaceChildren(fragment);
    }

    function drawTiles(left, top) {
        if (picker.dataset.tiles !== '1') return;
        const count = 2 ** view.z;
        const next = new Map();
        const tileLayer = layer('tiles');
        for (let y = Math.max(0, Math.floor(top / 256)); y <= Math.min(count - 1, Math.ceil((top + height) / 256) - 1); y++) {
            for (let x = Math.floor(left / 256); x < Math.ceil((left + width) / 256); x++) {
                const key = [view.z, x, y].join('/');
                let img = tiles.get(key);
                if (!img) {
                    img = element('image', {width: 256, height: 256,
                        href: 'https://tile.openstreetmap.org/' + [view.z, mod(x, count), y].join('/') + '.png'});
                    tileLayer.appendChild(img);
                }
                img.setAttribute('x', (x * 256 - left).toFixed(1));
                img.setAttribute('y', (y * 256 - top).toFixed(1));
                next.set(key, img);
            }
        }
        for (const [key, img] of tiles) if (!next.has(key)) img.remove();
        tiles = next;
    }

    function render() {
        view.x = mod(view.x, 1);
        view.y = clamp(view.y, 0, 1);
        const world = 256 * 2 ** view.z;
        const left = view.x * world - width / 2;
        const top = view.y * world - height / 2;
        drawLand(world, left, top);
        drawTiles(left, top);
        const fragment = document.createDocumentFragment();
        for (const option of target.options) {
            const p = readPoint(option.value);
            if (!p) continue;
            const x = (p.x + Math.round(view.x - p.x)) * world - left, y = p.y * world - top;
            if (x < -14 || x > width + 14 || y < -14 || y > height + 14) continue;
            fragment.appendChild(element('circle', {cx: x, cy: y, r: 12, fill: '#134e4a', stroke: '#fff'}));
            const label = element('text', {x, y: y + 4, 'text-anchor': 'middle', fill: '#fff', 'font-size': 12});
            label.textContent = String(Number(option.value) + 1);
            fragment.appendChild(label);
        }
        layer('pins').replaceChildren(fragment);
        confirm.disabled = !selected;
        status.textContent = 'Celownik WGS84 · ' + coordinates() + ' · powiększenie ' + view.z;
    }

    function move(action) {
        const step = 72 / (256 * 2 ** view.z);
        if (action === 'in' || action === 'out') view.z = clamp(view.z + (action === 'in' ? 1 : -1), 0, 19);
        if (action === 'north') view.y -= step;
        if (action === 'south') view.y += step;
        if (action === 'west') view.x -= step;
        if (action === 'east') view.x += step;
        selected = true;
        render();
    }

    picker.querySelectorAll('[data-map-action]').forEach(button =>
        button.addEventListener('click', () => move(button.dataset.mapAction)));
    svg.addEventListener('keydown', event => {
        const action = {ArrowUp:'north', ArrowDown:'south', ArrowLeft:'west', ArrowRight:'east',
            '+':'in', '=':'in', '-':'out'}[event.key];
        if (action) { event.preventDefault(); move(action); }
    });
    svg.addEventListener('click', event => {
        const transform = svg.getScreenCTM();
        if (!transform) return;
        const location = new DOMPoint(event.clientX, event.clientY).matrixTransform(transform.inverse());
        const world = 256 * 2 ** view.z;
        view.x += (location.x - width / 2) / world;
        view.y += (location.y - height / 2) / world;
        selected = true;
        render();
    });
    target.addEventListener('change', () => {
        const p = readPoint(target.value);
        if (p) view = {...p, z: Math.max(14, view.z)};
        selected = false;
        render();
    });
    region.addEventListener('change', () => {
        view = {...(region.value === '' ? routeView : region.value === 'country' ? shape.view : shape.regions[region.value].view)};
        selected = false;
        render();
    });
    confirm.addEventListener('click', () => {
        if (!selected) return;
        const point = input(target.value, 'point');
        const location = input(target.value, 'location');
        // Keep a coordinate-only stop readable when moving its pin a second time.
        const useCoordinatesAsLocation = !location.value.trim() || location.value.trim() === point.value.trim();
        point.value = coordinates();
        if (useCoordinatesAsLocation) location.value = point.value;
        selected = false;
        render();
        status.textContent = 'Uzupełniono przystanek ' + (Number(target.value) + 1) + ' · ' + point.value + '. Zapisz trasę, aby utrwalić zmianę.';
    });
    form.addEventListener('change', event => {
        if (/^stops\[\d+\]\[(point|location)\]$/.test(event.target.name || '')) render();
    });
    render();
    picker.hidden = false;
})();
