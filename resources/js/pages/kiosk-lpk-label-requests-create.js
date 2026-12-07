import Swal from '../lib/sweetalert';
import { mountCatalogPicker } from './utils/label-catalog';
import { updateQuantityBalance } from './utils/label-quantity';

(() => {
    const form = document.getElementById('kioskLpkLabelRequestCreate');

    if (!form) return;

    const labelGroupsContainer = document.getElementById('lpkLabelGroups');
    const shippingFields = document.getElementById('lpkShippingFields');
    const shippingGroup = shippingFields.querySelector('.lpk-shipping-group');
    const labelGroupTemplate = document.getElementById('lpkLabelGroupTemplate');
    const labelItemTemplate = document.getElementById('lpkLabelItemTemplate');
    const shippingItemTemplate = document.getElementById('lpkShippingItemTemplate');
    const lookupTimers = new WeakMap();
    const lookupCache = new Map();
    const jobCatalogs = new WeakMap();
    const catalogPickers = new Map();
    let lookupSequence = 0;
    let lineSequence = 0;

    const normalize = (value) => String(value || '').trim().toUpperCase();
    const field = (container, name) => container.querySelector(`[data-field="${name}"]`);
    const setStatus = (input, message, color = 'text-slate-500') => {
        const status = input.closest('.lpk-label-item, .lpk-shipping-item')?.querySelector('[data-job-status]');

        if (!status) return;

        status.textContent = message;
        status.className = `mt-1 text-sm ${color}`;
    };
    const modelInputForJob = (jobInput) => {
        const item = jobInput.closest('.lpk-label-item, .lpk-shipping-item');

        return item ? field(item, 'model') : null;
    };
    const setModelStatus = (jobInput, message, color = 'text-slate-500') => {
        const status = jobInput.closest('.lpk-label-item, .lpk-shipping-item')?.querySelector('[data-model-status]');

        if (!status) return;

        status.textContent = message;
        status.className = `mt-1 text-sm ${color}`;
    };

    function setJobModelState(jobInput, model, { clearManual = false, status = 'resolved' } = {}) {
        const modelInput = modelInputForJob(jobInput);

        if (!modelInput) return;

        if (modelInput.dataset.modelInputConfigured !== 'true') {
            modelInput.dataset.modelInputConfigured = 'true';
            modelInput.dataset.manualPlaceholder = modelInput.placeholder || 'Modelo (opcional)';
        }

        const mappedModel = normalize(model);
        const hasMappedModel = Boolean(mappedModel);

        if (hasMappedModel) {
            modelInput.value = mappedModel;
        } else if (clearManual) {
            modelInput.value = '';
        }

        modelInput.readOnly = hasMappedModel;
        modelInput.dataset.mappedModel = hasMappedModel ? mappedModel : '';
        modelInput.placeholder = hasMappedModel
            ? 'Modelo mapeado'
            : modelInput.dataset.manualPlaceholder;
        modelInput.classList.toggle('cursor-not-allowed', hasMappedModel);
        modelInput.classList.toggle('bg-slate-100', hasMappedModel);

        setModelStatus(jobInput, status === 'resolved' && !hasMappedModel ? 'Puedes capturar el modelo.' : '');
    }

    function appendTemplate(template, container) {
        const element = template.content.firstElementChild.cloneNode(true);
        container.append(element);

        return element;
    }

    function ensureGroupHasItem(group, shipping) {
        const items = group.querySelector('[data-items]');
        const rowSelector = shipping ? '.lpk-shipping-item' : '.lpk-label-item';

        if (!items.querySelector(rowSelector)) {
            appendTemplate(shipping ? shippingItemTemplate : labelItemTemplate, items);
        }
    }

    function catalogPicker(jobInput) {
        if (!catalogPickers.has(jobInput)) {
            const item = jobInput.closest('.lpk-label-item, .lpk-shipping-item');
            const group = jobInput.closest('.lpk-label-group, .lpk-shipping-group');
            const picker = mountCatalogPicker({
                container: item.querySelector('[data-relation-slot]') || item,
                partInput: field(group, 'part_number'),
                idInput: field(item, 'catalog_mapping_id'),
                type: group.matches('.lpk-shipping-group') ? 'shipping' : field(group, 'label_type').value,
                limitToPart: true,
                onSelect: () => { refreshGroupCatalog(group, false); validateGroupUniqueness(); },
            });
            picker.select.closest('.catalog-picker').classList.add('mt-3', 'border-t', 'border-slate-100', 'pt-3');
            catalogPickers.set(jobInput, picker);
        }
        return catalogPickers.get(jobInput);
    }

    function refreshGroupCatalog(group, autofill = true) {
        const type = group.matches('.lpk-shipping-group') ? 'shipping' : field(group, 'label_type').value;
        group.querySelectorAll('.lpk-job-input').forEach((input) => {
            input.closest('.lpk-label-item, .lpk-shipping-item').querySelector('[data-relation-slot]').hidden = !input.dataset.validatedJob;
            if (jobCatalogs.has(input)) catalogPicker(input).setOptions(jobCatalogs.get(input), type, { autofill });
            else catalogPicker(input).refresh({ autofill: false });
            const poDisplay = input.closest('.lpk-label-item, .lpk-shipping-item')?.querySelector('[data-job-po]');
            if (poDisplay) {
                poDisplay.hidden = !['inner', 'shipping'].includes(type) || !input.dataset.validatedJob;
                poDisplay.textContent = 'PO del Job: ' + (input.dataset.oraclePo || 'Sin PO en Oracle');
            }
        });
        updateMarketHint();
    }

    function updateMarketHint() {
        const markets = new Set();
        for (const [input, picker] of catalogPickers) {
            if (!input.isConnected) { catalogPickers.delete(input); continue; }
            if (input.matches(':disabled')) continue;
            const selected = picker.selected();
            if (selected) markets.add(selected.market);
        }
        document.getElementById('lpkCatalogMarketHint').textContent = markets.size === 1
            ? 'Mercado: ' + [...markets][0]
            : markets.size > 1 ? 'Hay distintos mercados. Separa los Jobs que requieren folios de mercados diferentes.'
            : '';
    }

    function clearJobCatalog(input) {
        const group = input.closest('.lpk-label-group, .lpk-shipping-group');
        const others = [...group.querySelectorAll('.lpk-job-input')].filter((other) => other !== input && other.dataset.validatedJob);
        catalogPicker(input).clear({ clearPart: others.length === 0 });
        jobCatalogs.delete(input);
        refreshGroupCatalog(group, false);
    }

    function clearAutoShippingMetadata(jobInput) {
        const item = jobInput.closest('.lpk-shipping-item');
        if (!item) return;
        ['po_number', 'destination'].forEach((name) => {
            const input = field(item, name);
            if (input.dataset.oracleAuto === normalize(input.value)) input.value = '';
            delete input.dataset.oracleAuto;
        });
    }

    function hasShippingDetails() {
        return !shippingFields.disabled && Array.from(shippingGroup.querySelectorAll('[data-field]'))
            .some((input) => input.value.trim() !== '' || input.validity.badInput);
    }

    function syncShippingRequirements() {
        const required = hasShippingDetails();
        field(shippingGroup, 'part_number').required = required;
        field(shippingGroup, 'quantity').required = required;
        shippingGroup.querySelectorAll('.lpk-job-input').forEach((input) => { input.required = required; });
    }

    function reindexForm() {
        const labelGroups = Array.from(labelGroupsContainer.querySelectorAll('.lpk-label-group'));

        labelGroups.forEach((group, groupIndex) => {
            ensureGroupHasItem(group, false);
            const items = Array.from(group.querySelectorAll('.lpk-label-item'));
            field(group, 'label_type').name = `lpk_label_groups[${groupIndex}][label_type]`;
            field(group, 'part_number').name = `lpk_label_groups[${groupIndex}][part_number]`;

            items.forEach((item, itemIndex) => {
                field(item, 'job_number').name = `lpk_label_groups[${groupIndex}][items][${itemIndex}][job_number]`;
                field(item, 'model').name = `lpk_label_groups[${groupIndex}][items][${itemIndex}][model]`;
                field(item, 'catalog_mapping_id').name = `lpk_label_groups[${groupIndex}][items][${itemIndex}][catalog_mapping_id]`;
                catalogPicker(field(item, 'job_number'));
                const quantity = field(item, 'quantity');
                quantity.name = `lpk_label_groups[${groupIndex}][items][${itemIndex}][quantity]`;
                const hint = item.querySelector('[data-quantity-hint]');
                hint.id = `lpk-quantity-hint-${groupIndex}-${itemIndex}`;
                const balance = item.querySelector('[data-quantity-balance]');
                balance.id = `lpk-quantity-balance-${groupIndex}-${itemIndex}`;
                quantity.setAttribute('aria-describedby', `${balance.id} ${hint.id}`);
                item.querySelector('.remove-lpk-label-item')?.classList.toggle('hidden', items.length === 1);
            });
        });

        ensureGroupHasItem(shippingGroup, true);
        const items = Array.from(shippingGroup.querySelectorAll('.lpk-shipping-item'));
        field(shippingGroup, 'part_number').name = `lpk_shipping_groups[0][part_number]`;
        field(shippingGroup, 'quantity').name = `lpk_shipping_groups[0][quantity]`;
        items.forEach((item, itemIndex) => {
            field(item, 'job_number').name = `lpk_shipping_groups[0][items][${itemIndex}][job_number]`;
            field(item, 'model').name = `lpk_shipping_groups[0][items][${itemIndex}][model]`;
            field(item, 'po_number').name = `lpk_shipping_groups[0][items][${itemIndex}][po_number]`;
            field(item, 'destination').name = `lpk_shipping_groups[0][items][${itemIndex}][destination]`;
            field(item, 'catalog_mapping_id').name = `lpk_shipping_groups[0][items][${itemIndex}][catalog_mapping_id]`;
            catalogPicker(field(item, 'job_number'));
            item.querySelector('.remove-lpk-shipping-item')?.classList.toggle('hidden', items.length === 1);
        });

        validateGroupUniqueness();
        updateMarketHint();
        updatePreview();
    }

    function validateGroupUniqueness() {
        const seen = new Set();

        labelGroupsContainer.querySelectorAll('.lpk-label-group').forEach((group) => {
            const typeInput = field(group, 'label_type');
            const partInput = field(group, 'part_number');
            const key = `${typeInput.value}|${normalize(partInput.value)}`;
            partInput.setCustomValidity('');

            if (!normalize(partInput.value)) return;

            if (seen.has(key)) {
                partInput.setCustomValidity('Este tipo y NP ya existen. Agrega los modelos y Jobs al grupo existente.');
            }

            seen.add(key);
        });
    }

    function syncSerialQuantities() {
        const ratings = new Map();
        const serials = [];
        for (const group of labelGroupsContainer.querySelectorAll('.lpk-label-group')) {
            const type = field(group, 'label_type').value;
            const part = normalize(field(group, 'part_number').value);
            for (const item of group.querySelectorAll('.lpk-label-item')) {
                const job = field(item, 'job_number');
                const key = JSON.stringify([normalize(job.value), normalize(field(item, 'model').value)]);
                const quantity = field(item, 'quantity');
                const hint = item.querySelector('[data-quantity-hint]');
                quantity.max = type === 'inner' ? '5000' : '100000';
                quantity.readOnly = type === 'serial';
                quantity.required = !quantity.readOnly;
                if (type === 'serial') {
                    serials.push({ job, key, quantity, hint });
                } else {
                    hint.textContent = type === 'inner' ? 'Cantidad independiente del Job; máximo 5,000.' : '';
                    if (type === 'rating' && job.dataset.validatedJob && part) {
                        if (!ratings.has(key)) ratings.set(key, []);
                        ratings.get(key).push({ part, quantity });
                    }
                }
            }
        }

        const pairedRatings = new Set();
        let firstError = null;
        for (const { job, key, quantity, hint } of serials) {
            const picker = catalogPickers.get(job);
            const control = normalize(picker?.selected()?.rating_part_number);
            const candidates = (ratings.get(key) || []).filter((rating) => !control || rating.part === control);
            const rating = candidates[0];
            let message = '';
            if (!job.dataset.validatedJob) {
                message = 'La cantidad se toma de Rating al validar el Job.';
            } else if (picker?.select.required) {
                message = 'Selecciona la relación de catálogo que identifica el Rating de este Serial.';
            } else if (candidates.length > 1) {
                message = 'Hay varios Ratings para este Job y modelo. Elige el Rating en el catálogo o solicita cada pareja por separado.';
            } else if (!rating) {
                message = `Agrega Rating${control ? ' ' + control : ''} para el mismo Job y modelo.`;
            } else if (pairedRatings.has(rating)) {
                message = 'Este Rating ya está ligado a otro Serial del mismo Job y modelo.';
            }
            if (message) {
                quantity.value = '';
                hint.textContent = message;
                firstError ??= { job, message };
            } else {
                pairedRatings.add(rating);
                quantity.value = rating.quantity.value;
                hint.textContent = `La cantidad se captura en Rating ${rating.part}.`;
            }
        }
        return firstError;
    }

    function updateProductionBalances() {
        const reservations = new Map();

        labelGroupsContainer.querySelectorAll('.lpk-label-item').forEach((item) => {
            const job = field(item, 'job_number');
            const type = field(item.closest('.lpk-label-group'), 'label_type').value;
            const jobNumber = job.dataset.validatedJob;
            const available = jobNumber ? Number(job.dataset.availableQuantity) : null;
            const input = field(item, 'quantity');
            const remaining = updateQuantityBalance(input, item.querySelector('[data-quantity-balance]'), type === 'inner' ? null : available);
            const quantity = input.valueAsNumber;
            if (remaining !== null && quantity > (reservations.get(jobNumber)?.quantity ?? 0)) {
                reservations.set(jobNumber, { quantity, remaining });
            }
        });

        document.getElementById('lpkReservationSummary').hidden = !reservations.size;
        document.getElementById('lpkPreviewReservations').textContent =
            Array.from(reservations, ([job, { quantity, remaining }]) => {
                const balance = remaining < 0
                    ? `Exceso ${(-remaining).toLocaleString('es-MX')}`
                    : `Pendientes ${remaining.toLocaleString('es-MX')}`;
                return `${job} · Reserva ${quantity.toLocaleString('es-MX')} · ${balance}`;
            }).join('\n');
    }

    async function fetchJob(jobNumber) {
        if (lookupCache.has(jobNumber)) return lookupCache.get(jobNumber);

        const lookup = (async () => {
            const url = new URL(form.dataset.lookupUrl, window.location.origin);
            url.searchParams.set('job_number', jobNumber);
            const response = await fetch(url, { headers: { Accept: 'application/json' } });

            if (!response.ok) throw new Error(`Lookup failed with HTTP ${response.status}`);

            return response.json();
        })();

        lookupCache.set(jobNumber, lookup);

        try {
            return await lookup;
        } catch (error) {
            lookupCache.delete(jobNumber);
            throw error;
        }
    }

    async function validateJob(input) {
        const jobNumber = normalize(input.value);
        const previousOrder = input.dataset.validatedJob === jobNumber ? input.dataset.lineOrder : null;
        input.value = jobNumber;
        delete input.dataset.validatedJob;
        delete input.dataset.availableQuantity;
        delete input.dataset.oraclePo;
        delete input.dataset.oracleLine;
        delete input.dataset.oracleLineId;
        delete input.dataset.lineOrder;

        if (!jobNumber) {
            clearJobCatalog(input);
            input.setCustomValidity('');
            setStatus(input, 'Pendiente de validar.');
            setJobModelState(input, null, { clearManual: true, status: 'pending' });
            updatePreview();
            return;
        }

        const token = String(++lookupSequence);
        input.dataset.lookupToken = token;
        input.setCustomValidity('Espera a que termine la validación de Oracle.');
        setStatus(input, 'Validando en Oracle…', 'text-blue-700');

        try {
            const data = await fetchJob(jobNumber);

            if (input.dataset.lookupToken !== token || normalize(input.value) !== jobNumber) return;

            if (!data.found) {
                clearJobCatalog(input);
                input.setCustomValidity('El Job no existe en Oracle Jobs.');
                setStatus(input, 'No encontrado en Oracle Jobs.', 'text-red-700');
                setJobModelState(input, null, { status: 'pending' });
                return;
            }

            if (!data.valid_for_packaging) {
                clearJobCatalog(input);
                input.setCustomValidity(data.classification_messages?.packaging || 'El Job no pertenece a Empaque.');
                setStatus(input, 'El Job no pertenece a Empaque.', 'text-red-700');
                setJobModelState(input, null, { status: 'pending' });
                return;
            }

            if (!data.production_line?.id) {
                const message = data.production_line?.code
                    ? `La línea ${data.production_line.code} no existe o no está activa en el catálogo.`
                    : 'El Job no tiene línea en Oracle Jobs.';
                clearJobCatalog(input);
                input.setCustomValidity(message);
                setStatus(input, message, 'text-red-700');
                return;
            }

            input.dataset.validatedJob = normalize(data.job_number);
            input.dataset.oracleLine = data.production_line.code;
            input.dataset.oracleLineId = String(data.production_line.id);
            input.dataset.lineOrder = previousOrder || String(++lineSequence);
            input.dataset.availableQuantity = String(Number(data.available_quantity || 0));
            input.dataset.oraclePo = normalize(data.ttl_cust_po);
            input.setCustomValidity('');

            const isShipping = Boolean(input.closest('.lpk-shipping-item'));
            const detail = data.assembly ? ` · ${data.assembly}` : '';
            const availability = isShipping ? 'Job válido (informativo)'
                : `Job válido · disponible al iniciar ${Number(data.available_quantity || 0).toLocaleString('es-MX')}`;
            setStatus(input, `${availability}${detail}`, 'text-emerald-700');
            setJobModelState(input, data.mapped_model, { status: 'resolved' });
            jobCatalogs.set(input, data.rating_options || []);
            refreshGroupCatalog(input.closest('.lpk-label-group, .lpk-shipping-group'));

            if (isShipping) {
                const item = input.closest('.lpk-shipping-item');
                for (const [name, oracleValue] of [['po_number', data.ttl_cust_po], ['destination', data.ship_code]]) {
                    const metadataInput = field(item, name);
                    if (!metadataInput.value && oracleValue) {
                        metadataInput.value = normalize(oracleValue);
                        metadataInput.dataset.oracleAuto = normalize(oracleValue);
                    }
                }
            }
        } catch (error) {
            if (input.dataset.lookupToken !== token || normalize(input.value) !== jobNumber) return;
            clearJobCatalog(input);
            input.setCustomValidity('No fue posible validar el Job en este momento.');
            setStatus(input, 'No fue posible consultar Oracle. Intenta nuevamente.', 'text-red-700');
            setJobModelState(input, null, { status: 'pending' });
        } finally {
            if (input.dataset.lookupToken === token && normalize(input.value) === jobNumber) updatePreview();
        }
    }

    function scheduleJobValidation(input, { clearModel = true } = {}) {
        clearTimeout(lookupTimers.get(input));
        input.dataset.lookupToken = String(++lookupSequence);
        clearAutoShippingMetadata(input);
        if (clearModel) clearJobCatalog(input);
        input.setCustomValidity(input.value.trim() ? 'Espera a que termine la validación de Oracle.' : '');
        delete input.dataset.validatedJob;
        delete input.dataset.availableQuantity;
        delete input.dataset.oraclePo;
        delete input.dataset.oracleLine;
        delete input.dataset.oracleLineId;
        delete input.dataset.lineOrder;
        const poDisplay = input.closest('.lpk-label-item, .lpk-shipping-item')?.querySelector('[data-job-po]');
        if (poDisplay) poDisplay.hidden = true;
        setStatus(input, input.value.trim() ? 'Esperando validación…' : 'Pendiente de validar.');
        setJobModelState(input, null, { clearManual: clearModel, status: 'pending' });
        lookupTimers.set(input, setTimeout(() => validateJob(input), 350));
    }

    function updatePreview() {
        syncShippingRequirements();
        reconcileJobLines();
        const pairingError = syncSerialQuantities();
        updateProductionBalances();
        return pairingError;
    }

    function reconcileJobLines() {
        const jobs = [...form.querySelectorAll('.lpk-job-input')]
            .filter((input) => !input.matches(':disabled') && input.dataset.validatedJob === normalize(input.value) && input.dataset.oracleLineId)
            .sort((a, b) => Number(a.dataset.lineOrder) - Number(b.dataset.lineOrder));
        const first = jobs[0];
        const line = document.getElementById('lineSelect');
        line.value = first?.dataset.oracleLineId || '';
        for (const input of jobs) {
            const mismatch = input.dataset.oracleLineId !== first.dataset.oracleLineId;
            const message = mismatch
                ? `El Job pertenece a ${input.dataset.oracleLine}; todos los Jobs deben ser de ${first.dataset.oracleLine}.`
                : '';
            input.setCustomValidity(message);
            setStatus(input, message || `Job válido · línea ${input.dataset.oracleLine}`, mismatch ? 'text-red-700' : 'text-emerald-700');
        }
    }

    document.getElementById('addLpkLabelGroup').addEventListener('click', () => {
        const group = appendTemplate(labelGroupTemplate, labelGroupsContainer);
        ensureGroupHasItem(group, false);
        reindexForm();
        field(group.querySelector('.lpk-label-item'), 'job_number').focus();
    });

    form.addEventListener('click', (event) => {
        const addLabelItem = event.target.closest('.add-lpk-label-item');
        const addShippingItem = event.target.closest('.add-lpk-shipping-item');
        const removeLabelItem = event.target.closest('.remove-lpk-label-item');
        const removeShippingItem = event.target.closest('.remove-lpk-shipping-item');
        const removeLabelGroup = event.target.closest('.remove-lpk-label-group');

        if (addLabelItem) {
            const item = appendTemplate(labelItemTemplate, addLabelItem.closest('.lpk-label-group').querySelector('[data-items]'));
            reindexForm();
            field(item, 'job_number').focus();
        } else if (addShippingItem) {
            const item = appendTemplate(shippingItemTemplate, addShippingItem.closest('.lpk-shipping-group').querySelector('[data-items]'));
            reindexForm();
            field(item, 'job_number').focus();
        } else if (removeLabelItem) {
            const group = removeLabelItem.closest('.lpk-label-group');
            const item = removeLabelItem.closest('.lpk-label-item');
            catalogPickers.delete(field(item, 'job_number'));
            item.remove();
            ensureGroupHasItem(group, false);
            reindexForm();
        } else if (removeShippingItem) {
            const group = removeShippingItem.closest('.lpk-shipping-group');
            const item = removeShippingItem.closest('.lpk-shipping-item');
            catalogPickers.delete(field(item, 'job_number'));
            item.remove();
            ensureGroupHasItem(group, true);
            reindexForm();
        } else if (removeLabelGroup) {
            removeLabelGroup.closest('.lpk-label-group').remove();
            reindexForm();
        }
    });

    form.addEventListener('input', (event) => {
        if (event.target.matches('.lpk-job-input')) scheduleJobValidation(event.target);
        if (event.target.matches('.lpk-shipping-item [data-field="po_number"], .lpk-shipping-item [data-field="destination"]')) {
            delete event.target.dataset.oracleAuto;
        }
        if (event.target.matches('[data-field="part_number"]')) {
            const group = event.target.closest('.lpk-label-group, .lpk-shipping-group');
            delete event.target.dataset.catalogAuto;
            refreshGroupCatalog(group, false);
            validateGroupUniqueness();
        }
        updatePreview();
    });

    form.addEventListener('change', (event) => {
        if (event.target.matches('.lpk-job-input')) validateJob(event.target);
        if (event.target.matches('[data-field="label_type"]')) {
            const group = event.target.closest('.lpk-label-group');
            const partInput = field(group, 'part_number');
            if (partInput.dataset.catalogAuto === partInput.value) partInput.value = '';
            group.querySelectorAll('[data-field="catalog_mapping_id"]').forEach((input) => { input.value = ''; });
            refreshGroupCatalog(group);
        }
        validateGroupUniqueness();
        updatePreview();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        reindexForm();

        const groups = Array.from(labelGroupsContainer.querySelectorAll('.lpk-label-group'));
        if (hasShippingDetails()) groups.push(shippingGroup);
        const jobInputs = groups.flatMap((group) => Array.from(group.querySelectorAll('.lpk-job-input')));
        jobInputs.forEach((input) => {
            if (!input.validationMessage && normalize(input.value) !== input.dataset.validatedJob) {
                input.setCustomValidity('Espera a que el Job quede validado en Oracle.');
            }
        });

        if (!groups.length) {
            await Swal.fire({
                icon: 'warning',
                title: 'Agrega al menos un grupo',
                text: 'La requisición necesita una etiqueta Serial, Rating, Inner o Shipping.',
                confirmButtonColor: '#dc2626',
            });
            return;
        }


        groups.forEach((group) => refreshGroupCatalog(group, false));
        const pairingError = updatePreview();
        if (!form.reportValidity()) return;
        if (pairingError) {
            await Swal.fire({
                icon: 'warning',
                title: 'Revisa el Rating de este Serial',
                text: `Job ${pairingError.job.value}. ${pairingError.message}`,
            });
            pairingError.job.focus();
            return;
        }

        const review = document.createElement('div');
        review.className = 'space-y-3 text-left text-sm text-slate-800';
        const addText = (parent, tag, classes, value) => {
            const element = document.createElement(tag);
            element.className = classes;
            element.textContent = value;
            parent.append(element);
            return element;
        };
        const selectedText = (id) => document.getElementById(id).selectedOptions[0].textContent.trim();
        const operation = addText(review, 'div', 'rounded-lg bg-slate-50 p-3', '');
        addText(operation, 'p', 'font-bold', `${selectedText('lineSelect')} · ${selectedText('shiftSelect')}`);
        addText(operation, 'p', '', `${document.getElementById('requestDate').value} · Persona que solicita: ${document.getElementById('leaderName').value}`);

        groups.forEach((group) => {
            const shipping = group === shippingGroup;
            const type = shipping ? 'Shipping' : field(group, 'label_type').selectedOptions[0].textContent;
            const colors = shipping ? 'border-amber-200 bg-amber-50' : 'border-slate-200';
            const section = addText(review, 'section', `rounded-lg border p-3 ${colors}`, '');
            addText(section, 'h3', 'break-words font-bold', `${type} · NP ${field(group, 'part_number').value}`);
            if (shipping) {
                addText(section, 'p', 'font-semibold', `Total del grupo: ${field(group, 'quantity').value} etiquetas`);
            }
            group.querySelectorAll('.lpk-label-item, .lpk-shipping-item').forEach((item) => {
                const row = addText(section, 'div', 'mt-2 flex flex-wrap items-baseline justify-between gap-x-3 border-t border-slate-200 pt-2', '');
                const job = field(item, 'job_number').value;
                const model = field(item, 'model').value;
                addText(row, 'p', 'min-w-0 break-all font-medium', `Job ${job}${model ? ' · ' + model : ''}`);
                if (shipping) {
                    addText(row, 'p', 'w-full break-words text-slate-600', `PO: ${field(item, 'po_number').value || '—'} · Destino: ${field(item, 'destination').value || '—'}`);
                } else {
                    addText(row, 'p', 'font-bold tabular-nums', `${field(item, 'quantity').value} etiquetas`);
                }
            });
        });
        const reservationSummary = document.getElementById('lpkReservationSummary');
        if (!reservationSummary.hidden) {
            addText(review, 'p', 'font-semibold', document.getElementById('lpkReservationHeading').textContent);
            addText(review, 'p', 'whitespace-pre-line break-words', document.getElementById('lpkPreviewReservations').textContent);
        }
        const notes = document.getElementById('notes').value.trim();
        if (notes) addText(review, 'p', 'whitespace-pre-line break-words', `Notas: ${notes}`);

        const result = await Swal.fire({
            title: 'Revisa tu requisición LPK',
            html: review,
            showCancelButton: true,
            confirmButtonText: 'Confirmar requisición',
            cancelButtonText: 'Volver a editar',
            confirmButtonColor: '#dc2626',
            focusCancel: true,
        });

        if (result.isConfirmed) form.submit();
    });

    reindexForm();
    form.querySelectorAll('.lpk-job-input').forEach((input) => {
        setJobModelState(input, null, { status: 'pending' });
        if (input.value.trim()) scheduleJobValidation(input, { clearModel: false });
    });
})();
