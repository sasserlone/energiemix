'use strict';

const priceMapElement = document.querySelector('#pricemap');
const priceMapStatus = document.querySelector('#pricemap-status');
const formatter = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const axisFormatter = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 });

function futurePriceRange(steps, now, zones = null) {
    let first = -1;
    let last = -1;
    for (const [index, step] of steps.entries()) {
        if (step.startsAt <= now) continue;
        const codes = zones ?? Object.keys(step.prices);
        if (!codes.some(code => Number.isFinite(step.prices[code]?.price))) continue;
        if (first === -1) first = index;
        last = index;
    }
    return first === -1 ? null : { first, last };
}

function priceDeliveryLabel(step, now) {
    const future = step.startsAt > now && Object.keys(step.prices).length > 0;
    return future ? `${step.label} · Day-Ahead (Lieferung bevorstehend)` : step.label;
}

function priceTimeline({ overview, steps, meanMetric, stepMetric }) {
    const slider = document.querySelector('#pricemap-slider');
    const deliveryRange = document.querySelector('#pricemap-delivery-range');
    const deliveryNote = document.querySelector('#pricemap-delivery-note');
    const rows = [...document.querySelectorAll('[data-price-zone]')].map(row => ({
        element: row,
        zone: row.dataset.priceZone,
        name: row.querySelector('.pricemap-zone-name').textContent,
        price: row.querySelector('.pricemap-table-price'),
        source: row.querySelector('.pricemap-table-source'),
    }));
    const allStepPrices = steps.flatMap(step => Object.values(step.prices).map(market => market.price));
    const overviewPrices = Object.values(overview.prices).map(market => market.price);
    let updateView = () => {};
    let deliveryTimer;

    function render() {
        clearTimeout(deliveryTimer);
        const now = Date.now() / 1000;
        const future = futurePriceRange(steps, now);
        const nextStep = future ? steps[future.first] : overview.startsAt > now && overviewPrices.length ? overview : null;
        if (nextStep) {
            deliveryTimer = setTimeout(render, Math.ceil((nextStep.startsAt - now) * 1000));
        }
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
        const includesFuture = isOverview && overview.startsAt <= now && future;
        const deliveryLabel = priceDeliveryLabel(selection, now);
        const label = includesFuture
            ? `${selection.label} · enthält Day-Ahead-Preise für künftige Lieferzeiten`
            : deliveryLabel;
        const visibleLabel = includesFuture ? `${selection.label} · mit Day-Ahead`
            : deliveryLabel === selection.label ? selection.label : `${selection.label} · Day-Ahead`;
        document.querySelector('#pricemap-mode').textContent = visibleLabel;
        document.querySelector('#pricemap-count').textContent = available;
        document.querySelector('#pricemap-zone-count').textContent = rows.length - selection.hiddenZones.length;
        document.querySelector('#pricemap-no-prices').hidden = available > 0;
        document.querySelector('#pricemap-table-metric').textContent = (isOverview ? meanMetric : stepMetric) + ' (€/MWh)';
        const scale = document.querySelector('#pricemap-scale');
        if (scale) scale.hidden = values.length === 0;
        if (scale && values.length > 0) {
            document.querySelector('#pricemap-min').textContent = formatter.format(low);
            document.querySelector('#pricemap-max').textContent = formatter.format(high);
            document.querySelector('#pricemap-gradient').classList.toggle('pricemap-gradient-uniform', high === low);
        }
        if (slider) {
            deliveryRange.hidden = deliveryNote.hidden = !future;
            if (future) {
                deliveryRange.style.setProperty('--delivery-start', `${(future.first + 0.5) / steps.length * 100}%`);
                deliveryRange.style.setProperty('--delivery-end', `${Math.min(1, (future.last + 1.5) / steps.length) * 100}%`);
                deliveryNote.textContent = `Day-Ahead · bevorstehende Lieferung ab ${steps[future.first].label}`;
            }
            slider.setAttribute('aria-valuetext', label);
            const output = document.querySelector('#pricemap-time-value');
            output.value = visibleLabel;
            output.title = label;
            document.querySelector('#pricemap-reset').disabled = isOverview;
        }
        updateView({ markets, selection, index, low, high, now });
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
        updateView = callback;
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

    subscribe(({ markets: nextMarkets, low: minimum, high: maximum, selection }) => {
        markets = selection.oldGermany ? { ...nextMarkets, AT: nextMarkets['DE-AT-LU'], 'DE-LU': nextMarkets['DE-AT-LU'] } : nextMarkets;
        low = minimum;
        high = maximum;
        if (selection.italyEra !== era) setEra(selection.italyEra);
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

function svgElement(tag, attributes = {}, label = '') {
    const element = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [name, value] of Object.entries(attributes)) element.setAttribute(name, value);
    if (label) element.textContent = label;
    return element;
}

function priceChartAxis(chart, width, values, showZero) {
    let low = Math.min(...values);
    let high = Math.max(...values);
    if (showZero) {
        low = Math.min(0, low);
        high = Math.max(0, high);
    }
    const minimumTickSize = 10;
    const targetIntervals = 5;
    const tickSize = Math.max(minimumTickSize, Math.ceil((high - low) / (targetIntervals * minimumTickSize)) * minimumTickSize);
    low = Math.floor(low / tickSize) * tickSize;
    high = Math.max(low + tickSize, Math.ceil(high / tickSize) * tickSize);
    const left = 73;
    const right = width - 18;
    const top = 33;
    const bottom = 267;
    const y = value => bottom - (value - low) / (high - low) * (bottom - top);
    const height = showZero ? 355 : 300;
    chart.setAttribute('viewBox', `0 0 ${width} ${height}`);
    chart.setAttribute('width', width);
    chart.setAttribute('height', height);
    chart.append(svgElement('text', { x: left, y: 17 }, '€/MWh'));
    for (let price = low; price <= high; price += tickSize) {
        const position = y(price);
        chart.append(
            svgElement('line', { x1: left, x2: right, y1: position, y2: position }),
            svgElement('text', { x: left - 8, y: position, 'text-anchor': 'end', 'dominant-baseline': 'middle' }, axisFormatter.format(price || 0)),
        );
    }
    if (low <= 0 && high >= 0) {
        chart.append(svgElement('line', { class: 'price-chart-zero', x1: left, x2: right, y1: y(0), y2: y(0) }));
    }
    return { left, right, top, bottom, y };
}

function drawPriceBars(chart, { markets, selection }, viewportWidth) {
    const zones = Object.entries(markets)
        .filter(([code]) => !selection.hiddenZones.includes(code))
        .sort(([codeA, a], [codeB, b]) => (b.price ?? -Infinity) - (a.price ?? -Infinity) || codeA.localeCompare(codeB));
    const values = zones.map(([, market]) => market.price).filter(Number.isFinite);
    if (!values.length) return false;
    const width = Math.max(viewportWidth, 560, 91 + zones.length * 27);
    const { left, right, bottom, y } = priceChartAxis(chart, width, values, true);
    const slot = (right - left) / zones.length;
    const zero = y(0);
    for (const [index, [code, market]] of zones.entries()) {
        const center = left + slot * (index + 0.5);
        const hasPrice = Number.isFinite(market.price);
        const position = hasPrice ? y(market.price) : zero;
        const value = hasPrice ? `${formatter.format(market.price)} €/MWh` : 'Keine Daten';
        const label = `${market.name} (${code}): ${value}${market.source ? ' · ' + market.source : ''}`;
        const bar = svgElement('rect', {
            class: hasPrice ? 'price-chart-bar' : 'price-chart-missing',
            x: center - slot * 0.33, y: Math.min(position, zero) - (hasPrice ? 0 : 1),
            width: slot * 0.66, height: Math.max(1, Math.abs(position - zero)), tabindex: 0, 'aria-label': label,
        });
        bar.append(svgElement('title', {}, label));
        chart.append(bar, svgElement('text', {
            transform: `translate(${center}, ${bottom + 11}) rotate(-55)`, 'text-anchor': 'end', 'dominant-baseline': 'middle',
        }, code));
    }
    return true;
}

function drawPriceLines(chart, timeline, selected, { index, now }, viewportWidth) {
    const steps = timeline.steps.length ? timeline.steps : [timeline.overview];
    const values = selected.flatMap(({ code }) => steps.map(step => step.prices[code]?.price)).filter(Number.isFinite);
    if (!values.length) return null;
    const { left, right, top, bottom, y } = priceChartAxis(chart, Math.max(viewportWidth, 620), values, false);
    const x = step => steps.length === 1 ? (left + right) / 2 : left + step / (steps.length - 1) * (right - left);
    const future = futurePriceRange(steps, now, selected.map(({ code }) => code));
    if (future) {
        const start = future.first === 0 ? left : x(future.first - 0.5);
        const end = future.last === steps.length - 1 ? right : x(future.last + 0.5);
        chart.append(
            svgElement('rect', { class: 'price-chart-delivery-band', x: start, y: top, width: end - start, height: bottom - top }),
            svgElement('line', { class: 'price-chart-delivery-start', x1: start, x2: start, y1: top, y2: bottom }),
            svgElement('text', { class: 'price-chart-delivery-label', x: right, y: 17, 'text-anchor': 'end' }, `Day-Ahead ab ${steps[future.first].label}`),
        );
    }
    chart.append(svgElement('rect', { x: left, y: top, width: right - left, height: bottom - top, fill: 'transparent' }));
    if (index >= 0) {
        chart.append(svgElement('line', { class: 'price-chart-cursor', x1: x(index), x2: x(index), y1: top, y2: bottom }));
    }
    const labels = Math.min(5, steps.length);
    for (let tick = 0; tick < labels; tick++) {
        const step = labels === 1 ? 0 : Math.round(tick * (steps.length - 1) / (labels - 1));
        const anchor = labels === 1 ? 'middle' : tick === 0 ? 'start' : tick === labels - 1 ? 'end' : 'middle';
        chart.append(svgElement('text', { x: x(step), y: bottom + 21, 'text-anchor': anchor }, steps[step].label));
    }
    for (const { code, color } of selected) {
        const prices = steps.map(step => step.prices[code]?.price);
        let path = '';
        for (const [step, price] of prices.entries()) {
            if (!Number.isFinite(price)) continue;
            const followsValue = Number.isFinite(prices[step - 1]);
            path += `${followsValue ? 'L' : 'M'}${x(step)} ${y(price)} `;
            if (step === index || (!followsValue && !Number.isFinite(prices[step + 1]))) {
                const point = svgElement('circle', { class: 'price-chart-point', cx: x(step), cy: y(price), r: 3.5 });
                point.style.setProperty('--price-series-color', color);
                chart.append(point);
            }
        }
        const line = svgElement('path', { d: path, class: 'price-chart-line' });
        line.style.setProperty('--price-series-color', color);
        chart.append(line);
    }
    return { left, right, top, bottom, steps, selected, x, now };
}

function priceChartHover(chart, tooltip) {
    const viewport = chart.parentElement;
    const stage = viewport.parentElement;
    const heading = tooltip.querySelector('strong');
    const list = tooltip.querySelector('ul');
    let plot;
    let cursor;
    let hoveredIndex = -1;

    function hide() {
        tooltip.hidden = true;
        cursor?.setAttribute('visibility', 'hidden');
        hoveredIndex = -1;
    }

    chart.addEventListener('pointermove', event => {
        if (!plot) return;
        const bounds = chart.getBoundingClientRect();
        const chartX = (event.clientX - bounds.left) / bounds.width * Number(chart.getAttribute('width'));
        const chartY = (event.clientY - bounds.top) / bounds.height * Number(chart.getAttribute('height'));
        if (chartX < plot.left || chartX > plot.right || chartY < plot.top || chartY > plot.bottom) {
            hide();
            return;
        }

        const index = Math.round((chartX - plot.left) / (plot.right - plot.left) * (plot.steps.length - 1));
        if (index !== hoveredIndex) {
            hoveredIndex = index;
            const step = plot.steps[index];
            heading.textContent = `${priceDeliveryLabel(step, plot.now)} · €/MWh`;
            list.replaceChildren(...plot.selected.map(({ code, color }) => {
                const item = document.createElement('li');
                const zone = document.createElement('span');
                const value = document.createElement('span');
                const price = step.prices[code]?.price;
                item.style.setProperty('--price-series-color', color);
                zone.textContent = code;
                value.textContent = Number.isFinite(price) ? formatter.format(price) : 'Keine Daten';
                item.append(zone, value);
                return item;
            }));
            const position = plot.x(index);
            cursor.setAttribute('x1', position);
            cursor.setAttribute('x2', position);
            cursor.setAttribute('visibility', 'visible');
            tooltip.hidden = false;
        }

        const area = stage.getBoundingClientRect();
        const x = event.clientX - area.left;
        const y = event.clientY - area.top;
        const left = x + 12 + tooltip.offsetWidth <= area.width ? x + 12 : x - tooltip.offsetWidth - 12;
        tooltip.style.left = `${Math.max(0, left)}px`;
        tooltip.style.top = `${Math.max(0, Math.min(y + 12, area.height - tooltip.offsetHeight))}px`;
    });
    chart.addEventListener('pointerleave', hide);
    viewport.addEventListener('scroll', hide);

    return nextPlot => {
        hide();
        plot = nextPlot;
        if (!plot) return;
        tooltip.style.inlineSize = `${Math.min(4, Math.ceil(plot.selected.length / 8)) * 11}rem`;
        cursor = svgElement('line', {
            class: 'price-chart-hover-cursor', y1: plot.top, y2: plot.bottom, visibility: 'hidden',
        });
        chart.append(cursor);
    };
}

function showPriceChart(chart, timeline, subscribe) {
    const isBarChart = chart.dataset.view === 'bars';
    const options = [...document.querySelectorAll('.price-zone-options button')].map((button, index) => {
        const color = `hsl(${index * 137.5 % 360} 65% var(--price-line-lightness))`;
        button.style.setProperty('--price-series-color', color);
        return { button, code: button.value, color };
    });
    const empty = document.querySelector('#price-chart-empty');
    const legend = document.querySelector('.price-chart-legend');
    const tooltip = document.querySelector('#price-chart-tooltip');
    const updateHover = tooltip ? priceChartHover(chart, tooltip) : null;
    const viewport = chart.parentElement;
    let viewportWidth = viewport.clientWidth;
    let current;
    function render(state) {
        current = state;
        chart.replaceChildren();
        const label = isBarChart ? `Börsenstrompreise · ${state.selection.label}` : 'Preisverlauf der ausgewählten Gebotszonen';
        chart.setAttribute('aria-label', label);
        const selected = options.filter(({ button }) => button.getAttribute('aria-pressed') === 'true');
        const linePlot = isBarChart ? null : drawPriceLines(chart, timeline, selected, state, viewportWidth);
        const hasPrices = isBarChart ? drawPriceBars(chart, state, viewportWidth) : linePlot !== null;
        viewport.hidden = !hasPrices;
        updateHover?.(linePlot);
        if (legend) {
            const items = selected.map(({ code, color }) => {
                const item = document.createElement('li');
                item.textContent = code;
                item.title = state.markets[code].name;
                item.style.setProperty('--price-series-color', color);
                return item;
            });
            legend.replaceChildren(...items);
            legend.hidden = !hasPrices;
        }
        empty.hidden = hasPrices || isBarChart;
        if (!empty.hidden) {
            empty.textContent = options.length && !selected.length
                ? 'Wähle mindestens eine Gebotszone aus.' : 'Für den gewählten Zeitraum liegen keine vollständigen Preisverläufe vor.';
        }
    }
    for (const { button } of options) {
        button.addEventListener('click', () => {
            button.setAttribute('aria-pressed', button.getAttribute('aria-pressed') === 'false' ? 'true' : 'false');
            render(current);
        });
    }
    subscribe(render);
    new ResizeObserver(([entry]) => {
        const width = Math.floor(entry.contentRect.width);
        if (width === viewportWidth) return;
        viewportWidth = width;
        render(current);
    }).observe(viewport);
}

const priceChartElement = document.querySelector('#price-chart');
if (priceMapElement || priceChartElement) {
    const timeline = JSON.parse(document.querySelector('#pricemap-prices').textContent);
    const subscribe = priceTimeline(timeline);
    if (priceChartElement) {
        showPriceChart(priceChartElement, timeline, subscribe);
    } else {
        showPriceMap(subscribe).catch(() => {
            priceMapElement.hidden = true;
            priceMapStatus.textContent = 'Die Karte konnte nicht geladen werden. Die Preistabelle enthält die verfügbaren Werte.';
        });
    }
}
