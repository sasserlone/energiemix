(() => {
    const dataElement = document.querySelector('#gas-storage-chart-data');
    if (!dataElement) return;

    const { days, tones, showFlow, showPrice, generationLabels } = JSON.parse(dataElement.textContent);
    const stage = document.querySelector('.gas-storage-stage');
    const guide = stage.querySelector('.gas-storage-guide');
    const tooltip = stage.querySelector('.gas-storage-tooltip');
    const heading = tooltip.querySelector('strong');
    const list = tooltip.querySelector('ul');
    const digits = showPrice ? 3 : (showFlow ? 2 : 1);
    const format = new Intl.NumberFormat('de-DE', {
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
        signDisplay: showFlow ? 'exceptZero' : 'auto',
    });
    const unit = showPrice ? '€/MWh' : (generationLabels ? 'GWh' : (showFlow ? 'Prozentpunkte' : '%'));
    const series = generationLabels ? Object.keys(generationLabels) : Object.keys(tones).reverse();
    let activeDay = -1;

    stage.addEventListener('pointermove', event => {
        const area = stage.getBoundingClientRect();
        if (area.width === 0) return;

        const x = Math.max(0, Math.min(event.clientX - area.left, area.width));
        const y = event.clientY - area.top;
        const dayIndex = Math.round(x / area.width * (days.length - 1));
        if (dayIndex !== activeDay) {
            const [date, readings] = days[dayIndex];
            heading.textContent = generationLabels || showPrice ? date : `Gastag ${date}`;
            const rows = [];
            for (const year of series) {
                if (!Object.hasOwn(readings, year)) continue;

                const row = document.createElement('li');
                const swatch = document.createElement('span');
                swatch.className = 'swatch';
                const reading = readings[year];
                const tone = showFlow
                    ? (reading === 0 ? '--muted' : reading > 0 ? '--gas-storage-gain' : '--gas-storage-loss')
                    : tones[year];
                swatch.style.setProperty('--tone', `var(${tone})`);
                const value = document.createElement('span');
                const fill = `${format.format(reading)}\u00a0${unit}`;
                value.textContent = showFlow || showPrice || year === 'all'
                    ? fill : `${generationLabels?.[year] ?? year} · ${fill}`;
                row.append(swatch, value);
                rows.push(row);
            }
            if (rows.length === 0) {
                const row = document.createElement('li');
                row.textContent = showPrice ? 'Kein Preis veröffentlicht' : 'Keine Messwerte';
                rows.push(row);
            }
            list.replaceChildren(...rows);
            guide.style.left = `${100 * dayIndex / (days.length - 1)}%`;
            guide.hidden = false;
            tooltip.hidden = false;
            activeDay = dayIndex;
        }

        const right = x + 12;
        const left = right + tooltip.offsetWidth <= area.width ? right : x - tooltip.offsetWidth - 12;
        tooltip.style.left = `${Math.max(0, left)}px`;
        tooltip.style.top = `${Math.max(0, Math.min(y + 12, area.height - tooltip.offsetHeight))}px`;
    });

    stage.addEventListener('pointerleave', () => {
        guide.hidden = true;
        tooltip.hidden = true;
        activeDay = -1;
    });
})();
