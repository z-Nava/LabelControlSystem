const form = document.getElementById('label-review');
if (form) {
    initializeReview(form);
}

function initializeReview(form) {
    const market = form.elements.serial_standard;
    const release = form.querySelector('#release-proposal');
    const periods = Array.from(form.querySelectorAll('[data-rating]'), (group) => bindPeriod(group, market, form.dataset.periodUrl));
    function updateMarket() {
        const isMonthly = market.selectedOptions[0]?.dataset.periodType === 'month';
        for (const label of form.querySelectorAll('[data-operational]')) {
            label.hidden = !isMonthly;
            const input = label.querySelector('input');
            // The server also expects valid operational fields for a weekly proposal.
            if (!isMonthly && !input.validity.valid) input.value = input.dataset.default;
        }
        for (const period of periods) period.update(isMonthly);
    }

    function requireCalculation() {
        if (!release || release.disabled) return;
        release.disabled = true;
        release.hidden = true;
        for (const range of form.querySelectorAll('[data-range]')) range.hidden = true;
        form.querySelector('#proposal-status').textContent = 'Cambiaste la revisión. Recalcula la propuesta antes de liberar.';
        const calculate = form.querySelector('#calculate-proposal');
        calculate.classList.remove('border', 'border-slate-300', 'bg-white', 'text-slate-800');
        calculate.classList.add('bg-blue-700', 'text-white');
    }

    form.addEventListener('input', requireCalculation);
    form.addEventListener('change', requireCalculation);
    market.addEventListener('change', updateMarket);
}

function bindPeriod(group, market, endpoint) {
    const year = group.querySelector('[data-year]');
    const week = group.querySelector('[data-week]');
    const month = group.querySelector('[data-month]');
    const message = group.querySelector('[data-message]');
    const link = group.querySelector('[data-control-link]');
    let timer;
    let request;

    function showStatus(text, url = null) {
        message.textContent = text;
        link.hidden = !url;
        if (url) link.href = url;
        else link.removeAttribute('href');
    }

    function refresh() {
        clearTimeout(timer);
        request?.abort();
        const number = week.disabled ? month : week;
        if (!market.value) {
            showStatus('Selecciona el mercado para consultar el periodo.');
            return;
        }
        if (!year.validity.valid) {
            showStatus('Completa el año del Rating.');
            return;
        }
        if (!number.validity.valid) {
            showStatus(week.disabled ? 'Selecciona el mes del Rating.' : 'Elige una semana del 1 al 53.');
            return;
        }

        showStatus('Consultando el último folio…');
        const url = new URL(endpoint, document.baseURI);
        url.search = new URLSearchParams({ rating: group.dataset.rating, market: market.value, year: year.value, number: number.value });
        const controller = new AbortController();
        request = controller;
        timer = setTimeout(async () => {
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
                if (!response.ok) throw new Error('Period lookup failed');
                const status = await response.json();
                if (!controller.signal.aborted) showStatus(status.message, status.control_url);
            } catch {
                if (!controller.signal.aborted) showStatus('Consulta pendiente. Al calcular la propuesta se verificará el último folio.');
            }
        }, 300);
    }

    group.addEventListener('input', refresh);
    link.addEventListener('click', () => {
        window.addEventListener('focus', refresh, { once: true });
    });
    return {
        update(isMonthly) {
            group.querySelector('[data-week-field]').hidden = isMonthly;
            group.querySelector('[data-month-field]').hidden = !isMonthly;
            week.disabled = isMonthly;
            month.disabled = !isMonthly;
            refresh();
        },
    };
}
