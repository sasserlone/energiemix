'use strict';

const priceMapElement = document.querySelector('#pricemap');
const priceMapStatus = document.querySelector('#pricemap-status');

async function showPriceMap() {
    if (!window.L) {
        throw new Error('Leaflet konnte nicht geladen werden.');
    }

    const markets = JSON.parse(document.querySelector('#pricemap-prices').textContent);
    const response = await fetch(priceMapElement.dataset.boundaries);
    if (!response.ok) {
        throw new Error('Gebotszonengrenzen konnten nicht geladen werden.');
    }
    const boundaries = await response.json();
    const prices = Object.values(markets).map(market => market.price).filter(Number.isFinite);
    const low = Math.min(...prices);
    const high = Math.max(...prices);
    const colors = [[16, 105, 75], [255, 232, 153], [194, 48, 62]];
    const formatter = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const labels = [];

    function colorFor(price) {
        if (!Number.isFinite(price)) {
            return '#b9c1be';
        }
        const ratio = high === low ? 0.5 : (price - low) / (high - low);
        const start = ratio < 0.5 ? 0 : 1;
        const weight = ratio * 2 - start;
        const channels = colors[start].map((value, i) => Math.round(value + (colors[start + 1][i] - value) * weight));
        return `rgb(${channels.join(', ')})`;
    }

    priceMapElement.hidden = false;
    const map = L.map(priceMapElement, { minZoom: 2, maxZoom: 9, scrollWheelZoom: false });
    map.attributionControl.setPrefix(false);
    map.fitBounds([[36, -11], [71, 31]], { padding: [12, 12], maxZoom: 5 });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>-Mitwirkende',
        className: 'pricemap-tiles',
        noWrap: true,
    }).addTo(map);

    const marketLayer = L.geoJSON(boundaries, {
        filter(feature) {
            return !feature.properties.era || feature.properties.era === priceMapElement.dataset.italyEra;
        },
        style(feature) {
            const price = markets[feature.properties.zone]?.price;
            return { color: '#fff', weight: 1.15, fillColor: colorFor(price), fillOpacity: Number.isFinite(price) ? 0.83 : 0.45 };
        },
        onEachFeature(feature, layer) {
            const market = markets[feature.properties.zone];
            if (!market) {
                return;
            }
            const hasPrice = Number.isFinite(market.price);
            const popup = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = market.name;
            const value = document.createElement('p');
            value.textContent = hasPrice ? `${formatter.format(market.price)} €/MWh` : 'Keine Daten';
            popup.append(title, value);
            if (market.source) {
                const source = document.createElement('small');
                source.textContent = market.source;
                popup.append(source);
            }
            layer.bindPopup(popup);
            layer.on('mouseover', () => layer.setStyle({ color: '#284438', weight: 1.7 }));
            layer.on('mouseout', () => marketLayer.resetStyle(layer));

            if (hasPrice) {
                const [longitude, latitude] = feature.properties.label;
                const label = document.createElement('span');
                label.textContent = formatter.format(market.price);
                const marker = L.marker([latitude, longitude], {
                    icon: L.divIcon({ className: 'pricemap-marker', html: label, iconSize: [0, 0] }),
                    interactive: false,
                    keyboard: false,
                }).addTo(map);
                marker.getElement().setAttribute('aria-hidden', 'true');
                labels.push(label);
            }
        },
    }).addTo(map);

    function arrangeLabels() {
        const occupied = [];
        const bounds = priceMapElement.getBoundingClientRect();
        for (const label of labels) {
            const rect = label.getBoundingClientRect();
            const inside = rect.left >= bounds.left && rect.right <= bounds.right && rect.top >= bounds.top && rect.bottom <= bounds.bottom;
            const overlaps = occupied.some(other => rect.left < other.right + 4 && rect.right > other.left - 4
                && rect.top < other.bottom + 3 && rect.bottom > other.top - 3);
            label.style.visibility = inside && !overlaps ? 'visible' : 'hidden';
            if (inside && !overlaps) {
                occupied.push(rect);
            }
        }
    }

    map.on('moveend resize', arrangeLabels);
    arrangeLabels();
    priceMapStatus.hidden = true;
}

if (priceMapElement) {
    showPriceMap().catch(() => {
        priceMapElement.hidden = true;
        priceMapStatus.textContent = 'Die Karte konnte nicht geladen werden. Die Preistabelle enthält die verfügbaren Werte.';
    });
}
