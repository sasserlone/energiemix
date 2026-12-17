(() => {
    const dataElement = document.querySelector('#gas-storage-chart-data');
    if (!dataElement) return;

    const { days, tones } = JSON.parse(dataElement.textContent);
    const stage = document.querySelector('.gas-storage-stage');
    const guide = stage.querySelector('.gas-storage-guide');
    const tooltip = stage.querySelector('.gas-storage-tooltip');
    const heading = tooltip.querySelector('strong');
    const list = tooltip.querySelector('ul');
    const format = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    const years = Object.keys(tones).reverse();
    let activeDay = -1;

    stage.addEventListener('pointermove', event => {
        const area = stage.getBoundingClientRect();
        if (area.width === 0) return;

        const x = Math.max(0, Math.min(event.clientX - area.left, area.width));
        const y = event.clientY - area.top;
        const dayIndex = Math.round(x / area.width * (days.length - 1));
        if (dayIndex !== activeDay) {
            const [date, readings] = days[dayIndex];
            heading.textContent = `Gastag ${date}`;
            const rows = [];
            for (const year of years) {
                if (!Object.hasOwn(readings, year)) continue;

                const row = document.createElement('li');
                const swatch = document.createElement('span');
                swatch.className = 'swatch';
                swatch.style.setProperty('--tone', `var(${tones[year]})`);
                const value = document.createElement('span');
                const fill = `${format.format(readings[year])}\u00a0%`;
                value.textContent = year === 'all' ? fill : `${year} · ${fill}`;
                row.append(swatch, value);
                rows.push(row);
            }
            if (rows.length === 0) {
                const row = document.createElement('li');
                row.textContent = 'Keine Messwerte';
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
