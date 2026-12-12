(() => {
    const root = document.querySelector('[data-org-profile]');
    const panel = root?.querySelector('.org-map');
    if (!panel) return;

    const cities = {
        cameroun: ['Yaoundé','Douala','Bafoussam','Bamenda','Garoua','Ngaoundéré','Bertoua','Maroua','Ebolowa','Kribi','Buea','Limbe','Bafia','Ndikiniméki'],
        gabon: ['Libreville','Port-Gentil','Franceville','Oyem'],
        congo: ['Brazzaville','Pointe-Noire','Dolisie'],
        'republique democratique du congo': ['Kinshasa','Lubumbashi','Goma','Kisangani'],
        tchad: ['N’Djamena','Moundou','Sarh'], senegal: ['Dakar','Thiès','Saint-Louis'],
        'cote d’ivoire': ['Abidjan','Yamoussoukro','Bouaké'], france: ['Paris','Lyon','Marseille','Toulouse','Lille'],
    };
    const centres = {
        'cameroun|yaounde':[3.8667,11.5167], 'cameroun|douala':[4.05,9.7],
        'cameroun|bafoussam':[5.48,10.42], 'cameroun|bamenda':[5.96,10.15],
        'cameroun|kribi':[2.94,9.91], 'cameroun|bafia':[4.75,11.23],
        'gabon|libreville':[0.39,9.45], 'congo|brazzaville':[-4.26,15.28],
        'senegal|dakar':[14.69,-17.44], 'france|paris':[48.86,2.35],
    };
    const field = name => root.querySelector('[name="' + name + '"]');
    const val = name => field(name)?.value ?? '';
    const plain = text => (text ?? '').trim().toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu,'');
    const cityList = root.querySelector('#org-ville-list');
    const refreshCities = () => {
        cityList?.replaceChildren(...(cities[plain(val('pays'))] ?? []).map(city => {
            const option = document.createElement('option');
            option.value = city;
            return option;
        }));
    };
    field('pays')?.addEventListener('input', refreshCities);
    refreshCities();

    const open = panel.querySelector('[data-map-open]');
    const gps = panel.querySelector('[data-map-gps]');
    const center = panel.querySelector('[data-map-center]');
    const canvas = panel.querySelector('[data-map-canvas]');
    const status = panel.querySelector('[data-map-status]');
    const editable = Boolean(panel.dataset.lookup);
    let map, pin, loading, pending, generation = 0;
    const say = (message = '') => {
        status.textContent = message;
        status.hidden = !message;
    };

    function coordinates() {
        const a = editable ? val('latitude') : panel.dataset.lat;
        const b = editable ? val('longitude') : panel.dataset.lon;
        if (a === '' || b === '') return null;
        const lat = Number(a), lng = Number(b);
        return Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? [lat,lng] : null;
    }
    if (editable || coordinates()) open.hidden = false;
    if (gps) gps.hidden = false;

    function leaflet() {
        if (window.L) return Promise.resolve(window.L);
        if (!loading) loading = new Promise((resolve, reject) => {
            const styles = document.createElement('link');
            styles.rel = 'stylesheet';
            styles.href = panel.dataset.leafletCss;


            const script = document.createElement('script');
            script.src = panel.dataset.leafletJs;


            const timeout = setTimeout(() => fail(), 9000);
            function fail() {
                clearTimeout(timeout);
                styles.remove();
                script.remove();
                reject(new Error('Carte indisponible'));
            }
            script.addEventListener('load', () => {clearTimeout(timeout); resolve(window.L);}, {once:true});
            script.addEventListener('error', fail, {once:true});
            document.head.append(styles,script);
        }).catch(error => {loading = null; throw error;});
        return loading;
    }

    function mark(point) {
        if (pin) { pin.setLatLng(point); return; }
        pin = window.L.circleMarker(point, {radius:9,color:'#fff',weight:3,fillColor:'#136b63',fillOpacity:1,interactive:false}).addTo(map);
    }

    let outlinePromise;
    function countryOutlines() {
        return outlinePromise ??= fetch(panel.dataset.outline)
            .then(response => response.ok ? response.json() : null).catch(() => null);
    }

    function inRing(lng, lat, ring) {
        let hit = false;
        for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
            const [xi,yi] = ring[i], [xj,yj] = ring[j];
            if ((yi > lat) !== (yj > lat) && lng < (xj-xi)*(lat-yi)/(yj-yi)+xi) hit = !hit;
        }
        return hit;
    }

    async function fallbackAddress(lat, lng, current) {
        const outline = await countryOutlines();
        if (current !== generation) return;
        const country = outline?.features.find(feature => {
            const {type,coordinates} = feature.geometry ?? {};
            const polygons = type === 'MultiPolygon' ? coordinates : (type === 'Polygon' ? [coordinates] : []);
            return polygons.some(([outer, ...holes]) => inRing(lng,lat,outer) && !holes.some(hole => inRing(lng,lat,hole)));
        })?.properties?.name;
        let closest, distance = Infinity;
        for (const [place, coords] of Object.entries(centres)) {
            const [nation, city] = place.split('|');
            if (nation !== plain(country)) continue;
            const km = 111 * Math.hypot(lat-coords[0], (lng-coords[1])*Math.cos(lat*Math.PI/180));
            if (km < distance) {distance = km; closest = (cities[nation] ?? []).find(name => plain(name) === city);}
        }
        if (!country) {say('Adresse indisponible. Saisissez-la manuellement.'); return;}
        const knownCity = distance <= 15 && closest;
        const sameCity = knownCity && plain(val('ville')) === plain(knownCity) && plain(val('pays')) === plain(country);
        field('pays').value = country;
        field('ville').value = knownCity || '';
        if (!sameCity) field('adresse').value = '';
        refreshCities();
        say(knownCity ? 'Rue à compléter.' : 'Ville et rue à compléter.');
    }

    async function openMap(initial) {
        if (map) {
            if (initial) map.setView(initial,16);
            return;
        }
        const L = await leaflet();
        if (map) return;
        const existing = coordinates();
        const hint = centres[plain(val('pays') || panel.dataset.country) + '|' + plain(val('ville') || panel.dataset.city)];
        canvas.hidden = false;
        map = L.map(canvas).setView(initial || existing || hint || [5.1,12.1], initial || existing || hint ? 15 : 6);
        map.createPane('org-outline').style.zIndex = '175';
        countryOutlines().then(outline => {
            if (outline) L.geoJSON(outline, {pane:'org-outline',interactive:false, style:{color:'#678295',weight:1,fillColor:'#c8ddda',fillOpacity:.55}}).addTo(map).bringToBack();
        }).catch(() => {});
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom:19, attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        }).addTo(map);
        map.attributionControl.addAttribution('<a href="https://photon.komoot.io/">Photon</a>');
        if (existing) mark(existing);
        if (editable) {
            map.on('click', event => choose(event.latlng));
            center.hidden = false;
            canvas.classList.add('org-map-editable');
        }
        open.hidden = true;
    }

    async function choose(point) {
        const current = ++generation;
        if (pending) pending.abort();
        const latitude = Number(point.lat.toFixed(6)), longitude = Number(point.wrap().lng.toFixed(6));
        if (Math.abs(latitude)>90 || Math.abs(longitude)>180) return;
        field('latitude').value = latitude;
        field('longitude').value = longitude;
        mark([latitude,longitude]);
        say('Recherche de l’adresse…');
        pending = new AbortController();

        try {
            const csrf = root.querySelector('[name="_token"]').value;
            const response = await fetch(panel.dataset.lookup, {
                method:'POST',
                credentials:'same-origin',
                headers:{'X-CSRF-TOKEN':csrf,'Content-Type':'application/json','Accept':'application/json'},
                body:JSON.stringify({latitude,longitude}),
                signal:pending.signal,
            });
            if (current !== generation) return;
            const data = await response.json();
            if (current !== generation) return;
            if (!response.ok) {
                await fallbackAddress(latitude, longitude, current);
                return;
            }
            ['pays','ville','adresse'].forEach(name => {field(name).value = data[name] ?? '';});
            refreshCities();
            say(data.pays && data.ville && data.adresse ? '' : 'Complétez les champs que la carte n’a pas trouvés.');
        } catch (error) {
            if (current === generation && error?.name !== 'AbortError') await fallbackAddress(latitude, longitude, current);
        }
    }

    open.addEventListener('click', async () => {
        open.disabled = true;
        try { await openMap(); say(); }
        catch { say('Carte indisponible.'); }
        finally { open.disabled = false; }
    });
    center?.addEventListener('click', () => choose(map.getCenter()));
    gps?.addEventListener('click', () => {
        if (!navigator.geolocation) { say('Géolocalisation indisponible. Choisissez un point sur la carte.'); return; }
        const current = ++generation;
        pending?.abort();
        gps.disabled = true;
        say('Recherche de votre position…');
        navigator.geolocation.getCurrentPosition(async ({coords}) => {
            gps.disabled = false;
            if (current !== generation) return;
            const point = [coords.latitude,coords.longitude];
            try {
                await openMap(point);
                if (current === generation) choose(window.L.latLng(point[0],point[1]));
            } catch {
                say('Carte indisponible.');
            }
        }, error => {
            gps.disabled = false;
            if (current !== generation) return;
            say(error.code === 1 ? 'Localisation refusée. Choisissez un point sur la carte.' : 'Position introuvable. Choisissez un point sur la carte.');
        }, {enableHighAccuracy:true,timeout:15000,maximumAge:0});
    });
})();
