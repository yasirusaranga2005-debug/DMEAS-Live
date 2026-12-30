{{-- Include once inside #details so the report preview can read both coordinates. --}}
<div class="wide" id="incident-location" role="group" aria-labelledby="location-title">
    <style>
        #incident-location { border-top: 1px solid #d8dcdf; margin-top: 4px; padding-top: 18px; }
        #incident-location h2 { font-size: 20px; margin: 0; }
        #incident-location p { margin: 6px 0 12px; font-size: 15px; }
        #incident-location .location-tools { display: flex; gap: 8px 14px; align-items: center; flex-wrap: wrap; margin: 0 0 12px; }
        #incident-location button { width: auto; margin: 0; font-size: 15px; min-height: 44px; }
        #incident-location button:disabled { opacity: .7; cursor: wait; }
        #locate { display: inline-flex; align-items: center; gap: 8px; }
        #clear-location { background: white; color: #214d76; text-decoration: underline; padding-inline: 4px; }
        #incident-map { height: clamp(300px, 50vh, 420px); border: 1px solid #a7b2bd; border-radius: 4px; isolation: isolate; }
        #incident-map.leaflet-container { cursor: crosshair; background: #e9edf0; }
        #incident-map .leaflet-control-attribution { font-size: 12px; background: #fff; }
        #incident-map .leaflet-control-attribution a { color: #164d7c; }
        #location-status { overflow-wrap: anywhere; }
        #incident-location .coordinates { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 12px 22px; }
        @media (max-width: 440px) {
            #incident-location .coordinates { grid-template-columns: 100%; }
            #incident-location .location-tools { gap: 6px; }
        }
    </style>

    <h2 id="location-title">Incident location</h2>
    <p>Tap the map where the incident happened, or enter coordinates below. Use your current location only if you are at the scene.</p>
    <div class="location-tools">
        <button id="locate" type="button">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/>
                <path d="M12 0v4m0 16v4M0 12h4m16 0h4"/>
            </svg>
            Use my location
        </button>
        <button type="button" id="clear-location">Clear location</button>
    </div>
    <div id="incident-map" role="region" aria-label="Incident map of Sri Lanka" hidden></div>
    <p id="map-message" role="status">Loading map…</p>
    <p id="location-status" role="status" aria-live="polite">No location selected.</p>
    <div class="coordinates">
        <div>
            <label for="latitude">Latitude</label>
            <input id="latitude" name="latitude" type="number" min="-90" max="90"
                   step="0.000001" inputmode="decimal" required autocomplete="off">
        </div>
        <div>
            <label for="longitude">Longitude</label>
            <input id="longitude" name="longitude" type="number" min="-180" max="180"
                   step="0.000001" inputmode="decimal" required autocomplete="off">
        </div>
    </div>
    <p>Check that the location is in the district you selected. OpenStreetMap receives requests for the area shown.</p>
</div>

<script>
(() => {
    const byId = id => document.getElementById(id);
    const lat = byId('latitude'), lng = byId('longitude');
    const locate = byId('locate'), box = byId('incident-map');
    const message = byId('map-message'), status = byId('location-status');
    let map, pin, requestId = 0;

    function cancelLocationRequest() {
        requestId++;
        locate.disabled = false;
    }

    function removePin() {
        if (pin) pin.remove();
        pin = null;
    }

    function showCountry() {
        map?.fitBounds([[5.89, 79.5], [9.88, 81.9]], { padding: [10, 10], animate: false });
    }

    // Ignore taps and drags on missing map images, even if only part of the map is offline.
    function chooseOnMap(point, hint, zoomIn) {
        const position = map.latLngToContainerPoint(point);
        const rect = box.getBoundingClientRect();
        const x = rect.left + box.clientLeft + position.x;
        const y = rect.top + box.clientTop + position.y;
        const loaded = [...box.querySelectorAll('.leaflet-tile-loaded')].some(tile => {
            const bounds = tile.getBoundingClientRect();
            return x >= bounds.left && x < bounds.right && y >= bounds.top && y < bounds.bottom;
        });

        if (!loaded) {
            if (pin) pin.setLatLng([lat.valueAsNumber, lng.valueAsNumber]);
            status.textContent = 'No map image here. Wait for it to load or enter coordinates.';
            return;
        }
        choose(point.lat, point.lng, hint, zoomIn);
    }

    function showPin(zoomIn) {
        if (!map || !lat.validity.valid || !lng.validity.valid) return;
        const point = [lat.valueAsNumber, lng.valueAsNumber];
        if (Math.abs(point[0]) > 85.051128) {
            removePin();
            status.textContent = 'These coordinates are outside the visible map. Check both values.';
            return;
        }
        if (!pin) {
            const icon = L.divIcon({
                className: 'incident-pin', iconSize: [30, 40], iconAnchor: [15, 39],
                html: '<svg width="30" height="40" viewBox="0 0 30 40" aria-hidden="true">' +
                    '<path d="M15 39C12 33 1 24 1 15a14 14 0 1 1 28 0c0 9-11 18-14 24Z" fill="#ad332a" stroke="white" stroke-width="2"/>' +
                    '<circle cx="15" cy="15" r="5" fill="white"/></svg>'
            });
            pin = L.marker(point, { icon, draggable: true, title: 'Incident location' }).addTo(map);
            pin.on('dragstart', cancelLocationRequest);
            pin.on('dragend', () => {
                chooseOnMap(pin.getLatLng(), 'Pin moved. Check the location.', false);
            });
        } else {
            pin.setLatLng(point);
        }
        if (zoomIn) map.setView(point, Math.max(map.getZoom(), 15), { animate: false });
        else map.panInside(point, { padding: [42, 42], animate: false });
    }

    function choose(y, x, hint, zoomIn = true) {
        cancelLocationRequest();
        if (!Number.isFinite(y) || !Number.isFinite(x) || Math.abs(y) > 90 || Math.abs(x) > 180) {
            status.textContent = 'Choose a valid point on the map.';
            if (pin) pin.setLatLng([lat.valueAsNumber, lng.valueAsNumber]);
            return;
        }
        lat.value = y.toFixed(6);
        lng.value = x.toFixed(6);
        status.textContent = hint;
        showPin(zoomIn);
    }

    for (const field of [lat, lng]) {
        field.addEventListener('input', () => {
            cancelLocationRequest();
            removePin();
            status.textContent = lat.validity.valid && lng.validity.valid
                ? 'Coordinates entered. Check both values.'
                : 'Enter both coordinates with up to six decimal places.';
        });
        field.addEventListener('change', () => showPin(true));
    }

    byId('clear-location').addEventListener('click', () => {
        cancelLocationRequest();
        lat.value = lng.value = '';
        removePin();
        showCountry();
        status.textContent = 'No location selected.';
    });

    locate.addEventListener('click', () => {
        if (!window.isSecureContext || !navigator.geolocation) {
            status.textContent = 'Device location is unavailable. Use the map or enter coordinates.';
            return;
        }
        const current = ++requestId;
        locate.disabled = true;
        status.textContent = 'Finding your location…';
        const fail = error => {
            if (current !== requestId) return;
            cancelLocationRequest();
            const reason = error.code === 1 ? 'Location permission denied.' :
                error.code === 3 ? 'Location request timed out.' : 'Location unavailable.';
            status.textContent = reason + ' Use the map or enter coordinates.';
        };
        try {
            navigator.geolocation.getCurrentPosition(({ coords }) => {
                if (current !== requestId) return;
                const accuracy = Number.isFinite(coords.accuracy)
                    ? ' Estimated accuracy is ' + Math.ceil(coords.accuracy) + ' m.' : '';
                choose(coords.latitude, coords.longitude, 'Device location selected.' + accuracy + ' Check the location.');
            }, fail, { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 });
        } catch (error) {
            fail(error);
        }
    });

    // Ignore a late device response after the user starts reviewing the report.
    document.addEventListener('click', event => {
        if (event.target.closest('#preview') && locate.disabled) {
            cancelLocationRequest();
            status.textContent = 'Location request cancelled. Check the coordinates.';
        }
    }, true);

    function loadResource(tag, url, integrity) {
        return new Promise((resolve, reject) => {
            const el = document.createElement(tag);
            el.crossOrigin = 'anonymous';
            el.integrity = integrity;
            el.onload = resolve;
            el.onerror = reject;
            if (tag === 'link') {
                el.rel = 'stylesheet';
                el.href = url;
            } else {
                el.src = url;
            }
            document.head.appendChild(el);
        });
    }

    async function startMap() {
        const cdn = 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.';
        try {
            await Promise.all([
                loadResource('link', cdn + 'css', 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY='),
                loadResource('script', cdn + 'js', 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=')
            ]);
            box.hidden = false;
            map = L.map(box, { scrollWheelZoom: false, minZoom: 2, maxZoom: 19 });
            showCountry();
            message.hidden = true;
            const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                noWrap: true, maxZoom: 19, referrerPolicy: 'origin',
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>'
            });
            tiles.on('loading', () => { message.hidden = true; });
            tiles.on('tileerror', () => {
                message.hidden = false;
                message.textContent = 'Some map images could not load. Check the coordinates before previewing.';
            });
            tiles.addTo(map);
            map.on('click', event => {
                chooseOnMap(event.latlng, 'Pin placed. Drag it to adjust the location.', true);
            });
            showPin(true);
        } catch {
            map = null;
            box.hidden = true;
            message.hidden = false;
            message.textContent = 'Map unavailable. Use your device location or enter coordinates.';
        }
    }

    startMap();
})();
</script>
