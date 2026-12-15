'use strict';

const priceMapElement = document.querySelector('#pricemap');
const priceMapStatus = document.querySelector('#pricemap-status');
const formatter = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function priceTimeline({ overview, steps, meanMetric, stepMetric }) {
    const slider = document.querySelector('#pricemap-slider');
    const rows = [...document.querySelectorAll('[data-price-zone]')].map(row => ({
        element: row,
        zone: row.dataset.priceZone,
        name: row.querySelector('.pricemap-zone-name').textContent,
        price: row.querySelector('.pricemap-table-price'),
        source: row.querySelector('.pricemap-table-source'),
    }));
    const allStepPrices = steps.flatMap(step => Object.values(step.prices).map(market => market.price));
    const overviewPrices = Object.values(overview.prices).map(market => market.price);
    let updateMap = () => {};

    function render() {
        const index = Number(slider?.value ?? -1);
        const selection = steps[index] ?? overview;
        const isOverview = selection === overview;
        const values = isOverview ? overviewPrices : allStepPrices;
        const low = Math.min(...values);
        const high = Math.max(...values);
        const markets = {};
        let available = 0;
        for (const row of rows) {
            const market = selection.prices[row.zone];
            markets[row.zone] = { name: row.name, price: market?.price, source: market?.source };
            row.element.hidden = selection.hiddenZones.includes(row.zone);
            if (market) available++;
            row.price.textContent = market ? formatter.format(market.price) : 'Keine Daten';
            row.source.textContent = market?.source ?? '';
            row.source.hidden = !market?.source;
        }
        if (selection.oldGermany) {
            markets.AT = markets['DE-LU'] = markets['DE-AT-LU'];
        }
        const label = selection.label;
        document.querySelector('#pricemap-mode').textContent = label;
        document.querySelector('#pricemap-count').textContent = available;
        document.querySelector('#pricemap-zone-count').textContent = rows.length - selection.hiddenZones.length;
        document.querySelector('#pricemap-no-prices').hidden = available > 0;
        document.querySelector('#pricemap-table-metric').textContent = (isOverview ? meanMetric : stepMetric) + ' (€/MWh)';
        document.querySelector('#pricemap-scale').hidden = values.length === 0;
        if (values.length > 0) {
            document.querySelector('#pricemap-min').textContent = formatter.format(low);
            document.querySelector('#pricemap-max').textContent = formatter.format(high);
            document.querySelector('#pricemap-gradient').classList.toggle('pricemap-gradient-uniform', high === low);
        }
        if (slider) {
            slider.setAttribute('aria-valuetext', label);
            document.querySelector('#pricemap-time-value').value = label;
            document.querySelector('#pricemap-reset').disabled = isOverview;
        }
        updateMap(markets, low, high, selection.italyEra);
    }

    if (slider) {
        slider.addEventListener('input', render);
        document.querySelector('#pricemap-reset').addEventListener('click', () => {
            slider.value = '-1';
            slider.focus();
            render();
        });
        document.querySelector('#pricemap-time').hidden = false;
        render();
    }

    return callback => {
        updateMap = callback;
        render();
    };
}

async function showPriceMap(subscribe) {
    if (!window.L) {
        throw new Error('Leaflet konnte nicht geladen werden.');
    }

    const response = await fetch(priceMapElement.dataset.boundaries);
    if (!response.ok) {
        throw new Error('Gebotszonengrenzen konnten nicht geladen werden.');
    }
    const boundaries = await response.json();
    const colors = [[16, 105, 75], [255, 232, 153], [194, 48, 62]];
    let zones = [];
    let markets;
    let era;
    let overlay;
    let marketLayer;
    let low = 0;
    let high = 0;

    function colorFor(price) {
        if (!Number.isFinite(price)) {
            return 'var(--map-no-price)';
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

    function setEra(nextEra) {
        overlay?.remove();
        era = nextEra;
        zones = [];
        overlay = L.layerGroup().addTo(map);
        marketLayer = L.geoJSON(boundaries, {
            filter(feature) {
                return !feature.properties.era || feature.properties.era === era;
            },
            style(feature) {
                const price = markets[feature.properties.zone]?.price;
                return { className: 'pricemap-zone', weight: 1.15, fillColor: colorFor(price), fillOpacity: Number.isFinite(price) ? 0.83 : 0.45 };
            },
            onEachFeature(feature, layer) {
                const market = markets[feature.properties.zone];
                if (!market) {
                    return;
                }
                const popup = document.createElement('div');
                const title = document.createElement('strong');
                title.textContent = market.name;
                const value = document.createElement('p');
                const source = document.createElement('small');
                popup.append(title, value, source);
                layer.bindPopup(popup);

                const [longitude, latitude] = feature.properties.label;
                const label = document.createElement('span');
                L.marker([latitude, longitude], {
                    icon: L.divIcon({ className: 'pricemap-marker', html: label, iconSize: [0, 0] }),
                    interactive: false,
                    keyboard: false,
                }).on('add', event => event.target.getElement().setAttribute('aria-hidden', 'true')).addTo(overlay);
                zones.push({ code: feature.properties.zone, label, title, value, source });
            },
        }).addTo(overlay);
    }

    function arrangeLabels() {
        const occupied = [];
        const bounds = priceMapElement.getBoundingClientRect();
        for (const { label } of zones) {
            if (label.hidden) continue;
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

    subscribe((nextMarkets, minimum, maximum, nextEra) => {
        markets = nextMarkets;
        low = minimum;
        high = maximum;
        if (nextEra !== era) setEra(nextEra);
        marketLayer.setStyle(marketLayer.options.style);
        for (const zone of zones) {
            const market = markets[zone.code];
            const hasPrice = Number.isFinite(market.price);
            zone.label.hidden = !hasPrice;
            zone.label.textContent = hasPrice ? formatter.format(market.price) : '';
            zone.value.textContent = hasPrice ? `${zone.label.textContent} €/MWh` : 'Keine Daten';
            zone.title.textContent = market.name;
            zone.source.textContent = market.source ?? '';
            zone.source.hidden = !market.source;
        }
        arrangeLabels();
    });
    map.on('moveend resize', arrangeLabels);
    priceMapStatus.hidden = true;
}

if (priceMapElement) {
    const timeline = JSON.parse(document.querySelector('#pricemap-prices').textContent);
    showPriceMap(priceTimeline(timeline)).catch(() => {
        priceMapElement.hidden = true;
        priceMapStatus.textContent = 'Die Karte konnte nicht geladen werden. Die Preistabelle enthält die verfügbaren Werte.';
    });
}
