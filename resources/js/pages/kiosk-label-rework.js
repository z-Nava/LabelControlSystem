const form = document.getElementById('reworkForm');
const choices = Array.from(form.querySelectorAll('[name="selected[]"]:not(:disabled)'));
const normalize = value => value.trim().toUpperCase();
let selectionVersion = 0;

async function updateSelection() {
    const version = ++selectionVersion;
    const selected = choices.filter(choice => choice.checked);
    for (const choice of choices) {
        const fields = document.getElementById(choice.getAttribute('aria-controls'));
        fields.disabled = fields.hidden = !choice.checked;
    }
    document.getElementById('selectionCount').textContent = 'Renglones seleccionados: ' + selected.length;
    choices[0]?.setCustomValidity(selected.length ? '' : 'Selecciona una etiqueta para retrabajar.');
    const line = document.getElementById('lineSelect');
    const hint = document.getElementById('oracleLineHint');
    line.value = '';
    if (!selected.length) {
        hint.textContent = 'La línea se obtiene de Oracle Jobs.';
        return;
    }
    choices[0]?.setCustomValidity('Espera a que se validen los Jobs en Oracle.');
    hint.textContent = 'Consultando líneas de los Jobs…';
    try {
        const jobs = [...new Set(selected.flatMap(choice => JSON.parse(choice.dataset.jobs)))];
        const results = await Promise.all(jobs.map(async job => {
            const url = new URL(form.dataset.lookupUrl, window.location.origin);
            url.searchParams.set('job_number', job);
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('lookup');
            return { job, data: await response.json() };
        }));
        if (version !== selectionVersion) return;
        let first = null;
        for (const { job, data } of results) {
            const info = data.production_line;
            if (!data.found || !info?.id) {
                throw new Error(!data.found ? `El Job ${job} no existe en Oracle Jobs.` : info?.code
                    ? `La línea ${info.code} del Job ${job} no existe o no está activa en el catálogo.`
                    : `El Job ${job} no tiene línea en Oracle Jobs.`);
            }
            if (first && first.id !== info.id) throw new Error(`El Job ${job} pertenece a ${info.code}; todos los Jobs deben ser de ${first.code}.`);
            first = info;
        }
        line.value = String(first.id);
        hint.textContent = `Línea ${first.code} obtenida de Oracle Jobs.`;
        choices[0]?.setCustomValidity('');
    } catch (error) {
        if (version !== selectionVersion) return;
        const message = error.message === 'lookup' ? 'No fue posible consultar Oracle Jobs. Intenta nuevamente.' : error.message;
        hint.textContent = message;
        choices[0]?.setCustomValidity(message);
    }
}

function bindPoFields(fields) {
    const po = fields.querySelector('[data-po]');
    const destination = fields.querySelector('[data-destination]');
    const status = fields.querySelector('[data-po-status]');
    const suggestions = fields.querySelector('[data-po-choices]');
    const originalPo = normalize(po.dataset.original);
    let currentPo = originalPo;
    let options = [];
    let timer;
    let controller;

    function describeDestination() {
        const match = options.find(option => normalize(option.destination) === normalize(destination.value));
        destination.setCustomValidity('');
        if (match) {
            status.textContent = match.source === 'ship_code'
                ? 'Se está usando el ship_code de Oracle Jobs como destino.'
                : 'Esta PO no tiene ship_code. Se está usando el ship_to de Oracle Jobs.';
            if (destination.value.length > destination.maxLength) {
                status.textContent += ' El destino supera los 80 caracteres. Captura una referencia más corta.';
                destination.setCustomValidity('El destino admite hasta 80 caracteres.');
            }
        } else if (options.length > 1 && !destination.value.trim()) {
            status.textContent = 'Esta PO tiene varios destinos en Oracle Jobs. Selecciona el que corresponde.';
            destination.setCustomValidity('Indica el destino de esta PO.');
        } else if (destination.value.trim()) {
            status.textContent = 'Destino capturado manualmente.';
        } else {
            status.textContent = options.length ? 'El destino de Oracle se usará al enviar.' : 'Oracle Jobs no tiene destino para esta PO. Puedes capturarlo manualmente.';
        }
    }

    async function lookup(value, signal) {
        try {
            const url = new URL(form.dataset.poUrl, window.location.origin);
            url.searchParams.set('po_number', value);
            const response = await fetch(url, { signal, headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('PO lookup failed');
            const result = await response.json();
            if (signal.aborted) return;
            options = result.options;
            if (options.length === 1 && !destination.value.trim()) destination.value = options[0].destination;
            if (options.length > 1) {
                for (const option of options) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'kiosk-label-secondary';
                    button.textContent = option.destination;
                    button.addEventListener('click', () => {
                        destination.value = option.destination;
                        describeDestination();
                    });
                    suggestions.append(button);
                }
            }
            describeDestination();
        } catch (error) {
            if (!signal.aborted) status.textContent = 'No se pudo consultar Oracle Jobs. Revisa la PO o captura el destino.';
        } finally {
            if (!signal.aborted) po.setCustomValidity('');
        }
    }

    function refresh(keepDestination = false) {
        const value = normalize(po.value);
        if (value === currentPo) return;
        currentPo = value;
        clearTimeout(timer);
        controller?.abort();
        options = [];
        suggestions.replaceChildren();
        po.setCustomValidity('');
        destination.setCustomValidity('');
        if (!keepDestination) destination.value = value === originalPo ? destination.dataset.original : '';
        status.textContent = '';
        if (!value || value === originalPo) return;
        controller = new AbortController();
        const { signal } = controller;
        status.textContent = 'Consultando el destino en Oracle Jobs…';
        po.setCustomValidity('Espera a que termine la consulta de la PO.');
        timer = setTimeout(() => lookup(value, signal), 300);
    }

    po.addEventListener('input', () => refresh());
    po.addEventListener('change', () => refresh());
    destination.addEventListener('input', () => {
        if (currentPo && currentPo !== originalPo) describeDestination();
    });
    refresh(true);
}

choices.forEach(choice => choice.addEventListener('change', updateSelection));
updateSelection();
form.querySelectorAll('[data-po-fields]').forEach(bindPoFields);
