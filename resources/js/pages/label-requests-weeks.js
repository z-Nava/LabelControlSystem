const market = document.querySelector('[data-folio-market]');
if (market) {
    const weekField = market.form.querySelector('[data-week-field]');
    const monthField = market.form.querySelector('[data-month-field]');
    const week = weekField.querySelector('input');
    const month = monthField.querySelector('select');
    const label = weekField.querySelector('[data-period-label]');

    function updatePeriodField() {
        const monthly = market.value !== '' && market.value !== 'UL';
        weekField.hidden = monthly;
        week.disabled = monthly;
        monthField.hidden = !monthly;
        month.disabled = !monthly;
        label.textContent = market.value === 'UL' ? (week.required ? 'Semana del folio' : 'Semana') : 'Periodo';
    }

    market.addEventListener('change', updatePeriodField);

    const rating = market.form.elements.namedItem('label_part_number');
    if (rating) {
        const marketsByRating = new Map(Array.from(rating.list.options, option => [
            option.value.trim().toUpperCase(), option.dataset.market,
        ]));
        let previousRating;

        function syncRatingMarket(ratingEdited = false) {
            const part = rating.value.trim().toUpperCase();
            const catalogMarket = marketsByRating.get(part);
            if (catalogMarket || (ratingEdited && part !== previousRating)) {
                market.value = catalogMarket || '';
            }
            previousRating = part;
            updatePeriodField();
        }

        const onRatingEdit = () => syncRatingMarket(true);
        rating.addEventListener('input', onRatingEdit);
        rating.addEventListener('change', onRatingEdit);
        window.addEventListener('pageshow', () => syncRatingMarket());
        syncRatingMarket();
    } else {
        window.addEventListener('pageshow', updatePeriodField);
        updatePeriodField();
    }
}

const verifiedFolio = document.getElementById('verified-folio');
if (verifiedFolio) {
    const nextFolio = document.getElementById('next-folio');
    const format = new Intl.NumberFormat('es-MX');
    function updatePreview() {
        nextFolio.textContent = verifiedFolio.validity.valid
            ? format.format(verifiedFolio.valueAsNumber + 1)
            : '—';
    }
    verifiedFolio.addEventListener('input', updatePreview);
    window.addEventListener('pageshow', updatePreview);
    updatePreview();
}

const picker = document.querySelector('[data-rating-picker]');
if (picker) bindRatingPicker(picker);

function bindRatingPicker(picker) {
    const list = picker.querySelector('nav');
    const tabs = Array.from(list.querySelectorAll('a'));
    const panels = tabs.map(tab => document.getElementById(tab.hash.slice(1)));
    const buttons = picker.querySelectorAll('[data-rating-scroll]');

    list.setAttribute('role', 'tablist');
    tabs.forEach((tab, i) => {
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panels[i].id);
        panels[i].setAttribute('role', 'tabpanel');
        panels[i].tabIndex = 0;
    });

    function select(active) {
        tabs.forEach((tab, i) => {
            const selected = tab === active;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
            panels[i].hidden = !selected;
        });
        const bounds = list.getBoundingClientRect();
        const option = active.getBoundingClientRect();
        if (option.left < bounds.left) list.scrollLeft += option.left - bounds.left;
        else if (option.right > bounds.right) list.scrollLeft += option.right - bounds.right;
    }

    function activate(tab) {
        select(tab);
        history.replaceState(history.state, '', tab.hash);
    }

    list.addEventListener('click', event => {
        const tab = event.target.closest('a');
        if (!tab || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        activate(tab);
    });
    list.addEventListener('keydown', event => {
        const index = tabs.indexOf(event.target);
        if (index < 0) return;
        const destinations = {
            ArrowLeft: (index + tabs.length - 1) % tabs.length,
            ArrowRight: (index + 1) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
            ' ': index,
        };
        if (!Object.hasOwn(destinations, event.key)) return;
        event.preventDefault();
        const tab = tabs[destinations[event.key]];
        tab.focus({ preventScroll: true });
        activate(tab);
    });

    function updateScrollButtons() {
        const end = list.scrollWidth - list.clientWidth;
        for (const button of buttons) {
            button.hidden = end <= 1;
            button.disabled = Number(button.dataset.ratingScroll) < 0 ? list.scrollLeft <= 1 : list.scrollLeft >= end - 1;
        }
    }
    for (const button of buttons) {
        button.addEventListener('click', () => list.scrollBy({ left: Number(button.dataset.ratingScroll) * list.clientWidth * 0.8 }));
    }
    list.addEventListener('scroll', updateScrollButtons, { passive: true });
    new ResizeObserver(updateScrollButtons).observe(list);

    function selectFromAddress() {
        select(tabs.find(tab => tab.hash === location.hash) ?? tabs[0]);
    }
    updateScrollButtons();
    selectFromAddress();
    window.addEventListener('hashchange', selectFromAddress);
}
