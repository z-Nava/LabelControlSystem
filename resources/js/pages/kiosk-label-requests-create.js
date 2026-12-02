import Swal from '../lib/sweetalert';
import { mountCatalogPicker } from './utils/label-catalog';
import { debounce } from './utils/debounce';
import { mountLostLabelReworkFields } from './utils/lost-label-rework';

(function initializeKioskLabelRequestCreateForm() {
    const form = document.getElementById('kioskLabelRequestCreate');

    if (!form) {
        return;
    }

    const byId = (id) => document.getElementById(id);
    const inputs = {
        date: byId('requestDate'),
        lineType: byId('lineTypeFilter'),
        line: byId('lineSelect'),
        shift: byId('shiftSelect'),
        leader: byId('leaderName'),
        job: byId('jobNumber'),
        assembly: byId('assemblyInfo'),
        model: byId('modelInput'),
        po: byId('poNumber'),
        destination: byId('destination'),
        quantity: byId('quantityRequested'),
        shippingQuantity: byId('shippingQuantity'),
        serial: byId('includeSerial'),
        rating: byId('includeRating'),
        inner: byId('includeInner'),
        shipping: byId('includeShipping'),
        innerPartNumber: byId('innerPartNumber'),
        innerModel: byId('innerModel'),
        shippingPartNumber: byId('shippingPartNumber'),
        shippingModel: byId('shippingModel'),
    };
    const serialFields = byId('serialFields');
    const serialPartNumbersContainer = byId('serialPartNumbers');
    const serialPartNumberTemplate = byId('serialPartNumberTemplate');
    const addSerialPartNumberButton = byId('addSerialPartNumber');
    const ratingFields = byId('ratingFields');
    const ratingPartNumbersContainer = byId('ratingPartNumbers');
    const ratingPartNumberTemplate = byId('ratingPartNumberTemplate');
    const addRatingPartNumberButton = byId('addRatingPartNumber');
    const innerFields = byId('innerFields');
    const shippingFields = byId('shippingFields');
    const typeCards = Array.from(form.querySelectorAll('[data-label-type-card]'));
    const jobHint = byId('jobHint');
    const modelMappingHint = byId('modelMappingHint');
    const lineTypeHint = byId('lineTypeHint');
    const quantityHint = byId('quantityHint');
    const typeHint = byId('typeHint');
    const serialItemsHint = byId('serialItemsHint');
    const ratingItemsHint = byId('ratingItemsHint');
    const capacity = {
        container: byId('jobCapacitySummary'),
        jobQty: byId('jobQtyValue'),
        reserved: byId('reservedQuantityValue'),
        available: byId('availableQuantityValue'),
    };

    const catalogPickers = new Map();
    let jobLookupVersion = 0;
    let validatedJobNumber = '';
    let availableQuantity = null;
    let oraclePo = '';
    let mappedModel = '';
    let ratingCatalogOptions = [];

    const normalize = (value) => String(value || '').trim().toUpperCase();
    const setText = (element, value) => {
        if (element) element.textContent = value;
    };
    const setHint = (element, message, colorClass = 'text-slate-500') => {
        if (!element) return;
        element.className = `mt-1 text-sm ${colorClass}`;
        element.textContent = message;
    };
    const selectedTypes = () => [
        inputs.serial.checked ? 'Serial' : null,
        inputs.rating.checked ? 'Rating' : null,
        inputs.inner.checked ? 'Inner' : null,
        inputs.shipping.checked ? 'Shipping' : null,
    ].filter(Boolean);
    const serialPartNumberInputs = () => Array.from(
        serialPartNumbersContainer.querySelectorAll('.serial-part-number-input'),
    );
    const serialItems = () => Array.from(
        serialPartNumbersContainer.querySelectorAll('.serial-part-number-row'),
    ).map((row) => ({
        partNumber: row.querySelector('.serial-part-number-input')?.value.trim() || '',
        model: row.querySelector('.part-model-input')?.value.trim() || '',
    })).filter((item) => item.partNumber);
    const ratingPartNumberInputs = () => Array.from(
        ratingPartNumbersContainer.querySelectorAll('.rating-part-number-input'),
    );
    const ratingItems = () => Array.from(
        ratingPartNumbersContainer.querySelectorAll('.rating-part-number-row'),
    ).map((row) => ({
        partNumber: row.querySelector('.rating-part-number-input')?.value.trim() || '',
        model: row.querySelector('.part-model-input')?.value.trim() || '',
    })).filter((item) => item.partNumber);
    const modelInputs = () => Array.from(form.querySelectorAll('.mapped-model-input'));
    const lineOptions = Array.from(inputs.line.options).filter((option) => option.value !== '');

    function configureModelInput(input) {
        if (!input || input.dataset.modelInputConfigured === 'true') return;

        input.dataset.modelInputConfigured = 'true';
        input.dataset.manualPlaceholder = input.placeholder || 'Modelo (opcional)';
        input.dataset.hadWhiteBackground = input.classList.contains('bg-white') ? 'true' : 'false';
    }

    function setModelInputState(input, model, { clearManual = false } = {}) {
        if (!input) return;

        configureModelInput(input);

        const hasMappedModel = Boolean(model);

        if (hasMappedModel) {
            input.value = model;
        } else if (clearManual) {
            input.value = '';
        }

        input.readOnly = hasMappedModel;
        input.dataset.mappedModel = hasMappedModel ? model : '';
        input.placeholder = hasMappedModel
            ? 'Modelo mapeado'
            : input.dataset.manualPlaceholder;
        input.classList.toggle('cursor-not-allowed', hasMappedModel);
        input.classList.toggle('bg-slate-100', hasMappedModel);

        if (input.dataset.hadWhiteBackground === 'true') {
            input.classList.toggle('bg-white', !hasMappedModel);
        }
    }

    function applyMappedModel(model, { clearManual = false, status = 'resolved' } = {}) {
        mappedModel = normalize(model);
        modelInputs().forEach((input) => setModelInputState(input, mappedModel, { clearManual }));

        if (mappedModel) {
            setHint(
                modelMappingHint,
                'Modelo completado automáticamente.',
                'text-emerald-700',
            );
        } else if (status === 'resolved') {
            setHint(
                modelMappingHint,
                'Puedes capturar el modelo si lo conoces.',
                'text-amber-700',
            );
        } else {
            setHint(modelMappingHint, '');
        }
    }

    function configureCatalogFields() {
        ['serial', 'rating'].forEach((type) => {
            const container = type === 'serial' ? serialPartNumbersContainer : ratingPartNumbersContainer;
            container.querySelectorAll('.' + type + '-part-number-row').forEach((row, index) => {
                const partInput = row.querySelector('.' + type + '-part-number-input');
                let idInput = row.querySelector('.catalog-id');
                if (!idInput) {
                    idInput = document.createElement('input');
                    idInput.type = 'hidden';
                    idInput.className = 'catalog-id';
                    row.append(idInput);
                }
                idInput.name = type + '_items[' + index + '][catalog_mapping_id]';
                if (!catalogPickers.has(partInput)) {
                    const picker = mountCatalogPicker({ container: row, partInput, idInput, type, autofillSharedSerial: type === 'serial', selectionLabel: type === 'rating' ? 'NP de Rating' : '', onSelect: (option, previousId) => {
                        if (option) {
                            const counterpart = type === 'rating' ? 'serial' : 'rating';
                            if (inputs[counterpart].checked) {
                                const candidates = counterpart === 'serial' ? serialPartNumberInputs() : ratingPartNumberInputs();
                                const target = candidates.find((input) => previousId && catalogPickers.get(input)?.idInput.value === previousId)
                                    || candidates.find((input) => !input.value)
                                    || candidates.find((input) => !catalogPickers.get(input)?.idInput.value && normalize(input.value) === normalize(option[counterpart + '_part_number']));
                                if (target) catalogPickers.get(target)?.choose(option.id);
                            }
                            ['inner', 'shipping'].forEach((other) => {
                                const picker = catalogPickers.get(inputs[other + 'PartNumber']);
                                if (inputs[other].checked && (!picker.partInput.value || (previousId && picker.idInput.value === previousId))) picker.choose(option.id);
                            });
                        }
                        updateFormGuidance();
                    } });
                    catalogPickers.set(partInput, picker);
                    if (ratingCatalogOptions.length) picker.setOptions(ratingCatalogOptions);
                }
            });
        });
        ['inner', 'shipping'].forEach((type) => {
            const partInput = inputs[type + 'PartNumber'];
            if (!catalogPickers.has(partInput)) {
                catalogPickers.set(partInput, mountCatalogPicker({ container: type === 'inner' ? innerFields : shippingFields, partInput, idInput: byId(type + 'CatalogId'), type }));
            }
        });
        for (const [input] of catalogPickers) if (!input.isConnected) catalogPickers.delete(input);
    }

    function clearRatingCatalog({ clearParts = false } = {}) {
        ratingCatalogOptions = [];
        if (clearParts) for (const picker of catalogPickers.values()) picker.clear({ clearPart: true });
    }

    function applyRatingCatalog(options) {
        ratingCatalogOptions = Array.isArray(options) ? options : [];
        configureCatalogFields();
        for (const picker of catalogPickers.values()) picker.setOptions(ratingCatalogOptions);
        syncConditionalFields();
        linkSelectedSerialAndRating();
    }

    function updateRatingCatalogHint() {
        for (const picker of catalogPickers.values()) picker.refresh({ autofill: false });
    }

    function linkSelectedSerialAndRating() {
        if (!inputs.serial.checked || !inputs.rating.checked) return;

        const selectedRatings = ratingPartNumberInputs()
            .map((input) => catalogPickers.get(input)?.selected())
            .filter(Boolean);
        serialPartNumberInputs().forEach((input) => {
            const picker = catalogPickers.get(input);
            if (!picker || picker.idInput.value || !input.value) return;
            const match = selectedRatings.find((option) => normalize(option.serial_part_number) === normalize(input.value));
            if (match) picker.choose(match.id);
        });

        const selectedSerials = serialPartNumberInputs()
            .map((input) => catalogPickers.get(input)?.selected())
            .filter(Boolean);
        ratingPartNumberInputs().forEach((input) => {
            const picker = catalogPickers.get(input);
            if (!picker || picker.idInput.value || input.value) return;
            const match = selectedSerials.find((option) => option.rating_part_number);
            if (match) picker.choose(match.id);
        });
    }

    function syncConditionalFields() {
        configureCatalogFields();
        const hasSerial = inputs.serial.checked;
        const hasRating = inputs.rating.checked;
        const hasInner = inputs.inner.checked;
        const hasShipping = inputs.shipping.checked;

        serialFields.classList.toggle('hidden', !hasSerial);
        serialPartNumberInputs().forEach((input) => {
            input.required = hasSerial;
        });
        serialFields.querySelectorAll('input, select').forEach((input) => { input.disabled = !hasSerial; });

        ratingFields.classList.toggle('hidden', !hasRating);
        ratingPartNumberInputs().forEach((input) => {
            input.required = hasRating;
        });
        ratingFields.querySelectorAll('input, select').forEach((input) => { input.disabled = !hasRating; });

        innerFields.classList.toggle('hidden', !hasInner);
        inputs.innerPartNumber.required = hasInner;
        innerFields.querySelectorAll('input, select').forEach((input) => { input.disabled = !hasInner; });

        shippingFields.classList.toggle('hidden', !hasShipping);
        inputs.shippingPartNumber.required = hasShipping;
        shippingFields.querySelectorAll('input, select').forEach((input) => { input.disabled = !hasShipping; });

        inputs.shippingQuantity.required = hasShipping;
        inputs.shippingQuantity.disabled = !hasShipping;

        if (!hasShipping) inputs.shippingQuantity.value = '';

        inputs.serial.setCustomValidity(selectedTypes().length ? '' : 'Selecciona al menos un tipo de etiqueta.');
        setHint(
            typeHint,
            selectedTypes().length ? `Seleccionado: ${selectedTypes().join(' + ')}` : 'Selecciona al menos un tipo.',
            selectedTypes().length ? 'text-emerald-700' : 'text-slate-500',
        );

        updateRatingCatalogHint();
        updateTypeCards();
    }

    function updateTypeCards() {
        typeCards.forEach((card) => {
            const checkbox = card.querySelector('input[type="checkbox"]');
            const isSelected = Boolean(checkbox?.checked);

            card.classList.toggle('border-red-300', isSelected);
            card.classList.toggle('bg-red-50', isSelected);
            card.classList.toggle('ring-1', isSelected);
            card.classList.toggle('ring-red-200', isSelected);
            card.classList.toggle('border-slate-200', !isSelected);
        });
    }

    function filterLinesByType({ preserveSelection = true } = {}) {
        const selectedType = inputs.lineType.value;
        const selectedLineId = inputs.line.value;
        let visibleCount = 0;

        lineOptions.forEach((option) => {
            const isVisible = selectedType === '' || option.dataset.lineType === selectedType;
            option.hidden = !isVisible;
            option.disabled = !isVisible;
            if (isVisible) visibleCount += 1;
        });

        if (preserveSelection && selectedLineId) {
            const selectedOption = lineOptions.find((option) => option.value === selectedLineId);
            if (selectedOption?.disabled) inputs.line.value = '';
        }

        setHint(
            lineTypeHint,
            selectedType
                ? `${visibleCount} línea(s) activa(s) para ${selectedType}.`
                : `Mostrando todos los tipos (${visibleCount} líneas activas).`,
            visibleCount > 0 ? 'text-emerald-700' : 'text-red-700',
        );
    }

    function initializeLineTypeFilter() {
        const selectedLineType = inputs.line.selectedOptions?.[0]?.dataset?.lineType || '';
        if (selectedLineType) inputs.lineType.value = selectedLineType;
        filterLinesByType();
    }

    function validateQuantityAvailability() {
        inputs.quantity.setCustomValidity('');
        const mode = byId('folioMode')?.value;
        if (mode === 'lost_rework') {
            inputs.quantity.max = '100000';
            setHint(quantityHint, 'Captura los juegos faltantes de la requisición original.');
            return true;
        }
        if (availableQuantity !== null) inputs.quantity.max = String(availableQuantity);

        if (availableQuantity === null) {
            return true;
        }

        const formattedAvailability = availableQuantity.toLocaleString('es-MX');
        const requestedQuantity = Number(inputs.quantity.value || 0);

        if (!inputs.quantity.value) {
            setHint(
                quantityHint,
                `Disponible para solicitar: ${formattedAvailability}.`,
                availableQuantity > 0 ? 'text-emerald-700' : 'text-red-700',
            );
            return true;
        }

        if (requestedQuantity < 1) {
            inputs.quantity.setCustomValidity('La cantidad debe ser al menos 1.');
            setHint(quantityHint, 'Captura una cantidad de al menos 1 etiqueta.', 'text-red-700');
            return false;
        }

        if (requestedQuantity > availableQuantity) {
            inputs.quantity.setCustomValidity(`La cantidad no puede superar ${availableQuantity}.`);
            setHint(
                quantityHint,
                `Excede la disponibilidad por ${(requestedQuantity - availableQuantity).toLocaleString('es-MX')}. Reduce la cantidad a ${formattedAvailability} o menos.`,
                'text-red-700',
            );
            return false;
        }

        setHint(
            quantityHint,
            `Cantidad válida. Quedarán ${(availableQuantity - requestedQuantity).toLocaleString('es-MX')} disponibles en el Job.`,
            'text-emerald-700',
        );

        return true;
    }

    function validateDistinctPartNumbers(partNumberInputs, hint, label, isEnabled) {
        const seenValues = new Set();
        const duplicatedValues = new Set();

        partNumberInputs.forEach((input) => {
            input.setCustomValidity('');
            input.classList.remove('border-red-400', 'bg-red-50');

            if (!isEnabled) return;

            const value = normalize(input.value);
            if (!value) return;

            if (seenValues.has(value)) duplicatedValues.add(value);
            seenValues.add(value);
        });

        partNumberInputs.forEach((input) => {
            const isDuplicate = isEnabled && duplicatedValues.has(normalize(input.value));
            input.setCustomValidity(isDuplicate ? `El NP ${label} está repetido.` : '');
            input.classList.toggle('border-red-400', isDuplicate);
            input.classList.toggle('bg-red-50', isDuplicate);
        });

        if (duplicatedValues.size) {
            setHint(hint, `NP repetido: ${Array.from(duplicatedValues).join(', ')}. Conserva solo una fila por NP.`, 'text-red-700');
            return false;
        }

        setHint(hint, `No repitas el mismo NP ${label}.`);
        return true;
    }

    function updateFormGuidance() {
        const poInfo = validatedJobNumber === normalize(inputs.job.value)
            ? (oraclePo || 'Sin PO en Oracle')
            : 'Pendiente de validar el Job';
        setText(byId('innerPoInfo'), poInfo);
        setText(byId('shippingPoInfo'), poInfo);
        configureCatalogFields();
        updateRatingCatalogHint();
        updateTypeCards();
        const serialKeys = new Set();
        serialPartNumberInputs().forEach((input) => {
            const id = catalogPickers.get(input)?.idInput.value || '';
            const key = normalize(input.value) + '|' + id;
            input.setCustomValidity(inputs.serial.checked && input.value && serialKeys.has(key) ? 'Este Serial y su Rating de control están repetidos.' : '');
            serialKeys.add(key);
        });
        validateDistinctPartNumbers(ratingPartNumberInputs(), ratingItemsHint, 'Rating', inputs.rating.checked);
    }

    function clearJobResult(message = 'Pendiente de validar en Oracle.', { clearModels = false } = {}) {
        validatedJobNumber = '';
        availableQuantity = null;
        oraclePo = '';
        inputs.assembly.value = '';
        inputs.quantity.removeAttribute('max');
        inputs.quantity.setCustomValidity('');
        capacity.container.classList.add('hidden');
        capacity.container.classList.remove('grid');
        setHint(jobHint, message);
        setHint(quantityHint, 'Primero valida el Job para conocer la disponibilidad.');

        if (clearModels) {
            applyMappedModel(null, { clearManual: true, status: 'pending' });
        }
        clearRatingCatalog({ clearParts: clearModels });
    }

    const lookupJob = debounce(async () => {
        const jobNumber = normalize(inputs.job.value);
        const version = ++jobLookupVersion;

        if (!jobNumber) {
            inputs.job.setCustomValidity('');
            clearJobResult();
            updateFormGuidance();
            return;
        }

        inputs.job.setCustomValidity('Espera a que termine la validación de Oracle.');
        setHint(jobHint, 'Buscando en Oracle…');

        try {
            const url = new URL(form.dataset.lookupUrl, window.location.origin);
            url.searchParams.set('job_number', jobNumber);
            const response = await fetch(url, { headers: { Accept: 'application/json' } });

            if (!response.ok) throw new Error(`Lookup failed with HTTP ${response.status}`);

            const data = await response.json();
            if (version !== jobLookupVersion || normalize(inputs.job.value) !== jobNumber) return;

            if (!data.found) {
                clearJobResult('No encontrado en Oracle Jobs.');
                inputs.job.setCustomValidity('El Job no existe en Oracle Jobs.');
                setHint(jobHint, 'No encontrado en Oracle Jobs.', 'text-red-700');
                updateFormGuidance();
                return;
            }

            if (!data.valid_for_packaging) {
                clearJobResult('El Job no pertenece a Empaque.');
                inputs.job.setCustomValidity(data.classification_messages?.packaging || 'El Job no coincide con una regla activa de Empaque.');
                setHint(jobHint, 'El Job no pertenece a Empaque.', 'text-red-700');
                updateFormGuidance();
                return;
            }

            validatedJobNumber = normalize(data.job_number);
            availableQuantity = Number(data.available_quantity || 0);
            oraclePo = normalize(data.ttl_cust_po);
            inputs.job.setCustomValidity('');
            inputs.assembly.value = data.assembly || '';
            inputs.po.value = data.ttl_cust_po || inputs.po.value;
            inputs.destination.value = data.ship_code || inputs.destination.value;
            inputs.quantity.max = String(Math.max(availableQuantity, 0));
            applyMappedModel(data.mapped_model, { status: 'resolved' });
            applyRatingCatalog(data.rating_options);

            setText(capacity.jobQty, Number(data.job_qty || 0).toLocaleString('es-MX'));
            setText(capacity.reserved, Number(data.reserved_quantity || 0).toLocaleString('es-MX'));
            setText(capacity.available, availableQuantity.toLocaleString('es-MX'));
            capacity.container.classList.remove('hidden');
            capacity.container.classList.add('grid');

            setHint(jobHint, 'Job válido para Empaque.', 'text-emerald-700');
            setHint(quantityHint, `Máximo disponible para solicitar: ${availableQuantity.toLocaleString('es-MX')}.`, availableQuantity > 0 ? 'text-emerald-700' : 'text-red-700');
            validateQuantityAvailability();
            updateFormGuidance();
        } catch (error) {
            if (version !== jobLookupVersion || normalize(inputs.job.value) !== jobNumber) return;
            clearJobResult('No fue posible consultar Oracle. Intenta nuevamente.');
            inputs.job.setCustomValidity('No fue posible validar el Job en este momento.');
            setHint(jobHint, 'No fue posible consultar Oracle. Intenta nuevamente.', 'text-red-700');
            updateFormGuidance();
        }
    }, 350);

    [
        inputs.date,
        inputs.line,
        inputs.shift,
        inputs.leader,
        inputs.model,
        inputs.po,
        inputs.destination,
        inputs.quantity,
        inputs.shippingQuantity,
        inputs.innerPartNumber,
        inputs.innerModel,
        inputs.shippingPartNumber,
        inputs.shippingModel,
    ].forEach((input) => {
        input.addEventListener('input', () => {
            validateQuantityAvailability();
            updateFormGuidance();
        });
        input.addEventListener('change', () => {
            validateQuantityAvailability();
            updateFormGuidance();
        });
    });

    function updateRemoveSerialButtons() {
        const rows = Array.from(serialPartNumbersContainer.querySelectorAll('.serial-part-number-row'));

        rows.forEach((row, index) => {
            const partNumberInput = row.querySelector('.serial-part-number-input');
            const modelInput = row.querySelector('.part-model-input');
            if (partNumberInput) partNumberInput.name = `serial_items[${index}][part_number]`;
            if (modelInput) modelInput.name = `serial_items[${index}][model]`;
            row.querySelector('.remove-serial-part-number')?.classList.toggle('hidden', rows.length === 1);
        });
    }

    addSerialPartNumberButton.addEventListener('click', () => {
        const row = serialPartNumberTemplate.content.firstElementChild.cloneNode(true);
        serialPartNumbersContainer.append(row);
        syncConditionalFields();
        updateRemoveSerialButtons();
        setModelInputState(row.querySelector('.mapped-model-input'), mappedModel);
        row.querySelector('.serial-part-number-input')?.focus();
        updateFormGuidance();
    });

    serialPartNumbersContainer.addEventListener('input', (event) => {
        if (event.target.closest('.catalog-picker')) return;
        updateFormGuidance();
    });
    serialPartNumbersContainer.addEventListener('click', (event) => {
        const removeButton = event.target.closest('.remove-serial-part-number');

        if (!removeButton) return;

        removeButton.closest('.serial-part-number-row')?.remove();
        updateRemoveSerialButtons();
        updateFormGuidance();
    });

    function updateRemoveRatingButtons() {
        const rows = Array.from(ratingPartNumbersContainer.querySelectorAll('.rating-part-number-row'));

        rows.forEach((row, index) => {
            const partNumberInput = row.querySelector('.rating-part-number-input');
            const modelInput = row.querySelector('.part-model-input');
            if (partNumberInput) partNumberInput.name = `rating_items[${index}][part_number]`;
            if (modelInput) modelInput.name = `rating_items[${index}][model]`;
            row.querySelector('.remove-rating-part-number')?.classList.toggle('hidden', rows.length === 1);
        });
    }

    addRatingPartNumberButton.addEventListener('click', () => {
        const row = ratingPartNumberTemplate.content.firstElementChild.cloneNode(true);
        ratingPartNumbersContainer.append(row);
        syncConditionalFields();
        updateRemoveRatingButtons();
        setModelInputState(row.querySelector('.mapped-model-input'), mappedModel);
        const partInput = row.querySelector('.rating-part-number-input');
        (ratingCatalogOptions.length > 1 ? catalogPickers.get(partInput)?.select : partInput)?.focus();
        updateFormGuidance();
    });

    ratingPartNumbersContainer.addEventListener('input', (event) => {
        if (event.target.closest('.catalog-picker')) return;
        updateRatingCatalogHint();
        updateFormGuidance();
    });
    ratingPartNumbersContainer.addEventListener('click', (event) => {
        const removeButton = event.target.closest('.remove-rating-part-number');

        if (!removeButton) return;

        removeButton.closest('.rating-part-number-row')?.remove();
        updateRemoveRatingButtons();
        updateRatingCatalogHint();
        updateFormGuidance();
    });

    [inputs.serial, inputs.rating, inputs.inner, inputs.shipping].forEach((input) => {
        input.addEventListener('change', () => {
            syncConditionalFields();
            for (const picker of catalogPickers.values()) picker.refresh();
            linkSelectedSerialAndRating();
            updateFormGuidance();
        });
    });

    inputs.lineType.addEventListener('change', () => {
        filterLinesByType();
        updateFormGuidance();
    });

    inputs.job.addEventListener('input', () => {
        jobLookupVersion += 1;
        inputs.po.value = '';
        inputs.destination.value = '';
        clearJobResult('Esperando validación de Oracle…', { clearModels: true });
        inputs.job.setCustomValidity('Espera a que termine la validación de Oracle.');
        updateFormGuidance();
        lookupJob();
    });
    inputs.job.addEventListener('change', lookupJob);

    byId('folioMode')?.addEventListener('change', () => { validateQuantityAvailability(); updateFormGuidance(); });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        updateRemoveSerialButtons();
        updateRemoveRatingButtons();
        syncConditionalFields();
        validateQuantityAvailability();
        updateFormGuidance();

        if (normalize(inputs.job.value) !== validatedJobNumber) {
            inputs.job.setCustomValidity('Espera a que el Job quede validado en Oracle.');
        }

        if (!form.reportValidity()) return;

        const escapeHtml = (value) => String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
        const generalQuantity = inputs.quantity.value;
        const rows = [];
        if (inputs.serial.checked) {
            serialItems().forEach((item) => rows.push({ type: 'Serial', ...item, quantity: generalQuantity }));
        }
        if (inputs.rating.checked) {
            ratingItems().forEach((item) => rows.push({ type: 'Rating', ...item, quantity: generalQuantity }));
        }
        if (inputs.inner.checked) {
            rows.push({ type: 'Inner', partNumber: inputs.innerPartNumber.value, model: inputs.innerModel.value, quantity: generalQuantity });
        }
        if (inputs.shipping.checked) {
            rows.push({ type: 'Shipping', partNumber: inputs.shippingPartNumber.value, model: inputs.shippingModel.value, quantity: inputs.shippingQuantity.value });
        }
        const notes = byId('notesInput').value.trim();
        const html = `
            <div class="min-w-0 space-y-4 text-left text-sm text-slate-800">
                <div class="rounded-lg bg-slate-50 p-3">
                    <p class="break-all text-lg font-bold">Job ${escapeHtml(inputs.job.value)}</p>
                    <p>${escapeHtml(inputs.line.selectedOptions[0].textContent.trim())} · ${escapeHtml(inputs.shift.selectedOptions[0].textContent.trim())}</p>
                    <p>${escapeHtml(inputs.date.value)} · Persona que solicita: ${escapeHtml(inputs.leader.value)}</p>
                </div>
                <dl class="grid grid-cols-2 gap-x-3 gap-y-2">
                    <div><dt>Tipo de trabajo</dt><dd class="font-semibold">${escapeHtml(byId('folioMode').selectedOptions[0].textContent.trim())}</dd></div>
                    <div><dt>Cantidad general</dt><dd class="font-semibold">${escapeHtml(generalQuantity)}</dd></div>
                    <div><dt>Ensamble / Modelo</dt><dd class="break-words">${escapeHtml(inputs.assembly.value || '—')} / ${escapeHtml(inputs.model.value || '—')}</dd></div>
                    <div><dt>PO / Destino</dt><dd class="break-words">${escapeHtml(inputs.po.value || '—')} / ${escapeHtml(inputs.destination.value || '—')}</dd></div>
                </dl>
                ${byId('folioMode').value === 'lost_rework' ? `<p class="break-words rounded-lg bg-amber-50 p-3"><strong>Origen #${escapeHtml(byId('sourceLabelRequestId').value)}</strong><br>${escapeHtml(byId('reworkReason').value)}</p>` : ''}
                <table class="w-full border-collapse">
                    <caption class="pb-2 text-left font-bold">Etiquetas solicitadas</caption>
                    <thead class="bg-slate-100"><tr><th scope="col" class="p-2">Tipo</th><th scope="col" class="p-2">NP / Modelo</th><th scope="col" class="p-2 text-right">Cantidad</th></tr></thead>
                    <tbody>${rows.map((row) => `
                        <tr class="border-b border-slate-200">
                            <th scope="row" class="p-2">${escapeHtml(row.type)}</th>
                            <td class="break-all p-2">${escapeHtml(row.partNumber)}${row.model ? `<br><span class="text-slate-600">${escapeHtml(row.model)}</span>` : ''}</td>
                            <td class="p-2 text-right font-bold tabular-nums">${escapeHtml(row.quantity)}</td>
                        </tr>`).join('')}</tbody>
                </table>
                ${notes ? `<p class="break-words"><strong>Notas para Label Room</strong><br>${escapeHtml(notes)}</p>` : ''}
            </div>`;

        const result = await Swal.fire({
            title: 'Revisa tu requisición',
            html,
            showCancelButton: true,
            confirmButtonText: 'Confirmar requisición',
            cancelButtonText: 'Volver a editar',
            confirmButtonColor: '#dc2626',
            focusCancel: true,
        });

        if (result.isConfirmed) form.submit();
    });

    mountLostLabelReworkFields(form, () => { validateQuantityAvailability(); updateFormGuidance(); });
    updateRemoveSerialButtons();
    updateRemoveRatingButtons();
    syncConditionalFields();
    initializeLineTypeFilter();
    applyMappedModel(null, { status: 'pending' });
    clearRatingCatalog();
    updateFormGuidance();

    if (inputs.job.value.trim()) {
        clearJobResult('Esperando validación de Oracle…');
        inputs.job.setCustomValidity('Espera a que termine la validación de Oracle.');
        lookupJob();
    }
})();
