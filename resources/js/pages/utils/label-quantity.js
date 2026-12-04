const format = new Intl.NumberFormat('es-MX');

export function updateQuantityBalance(input, hint, available) {
    const requested = input.valueAsNumber;
    let remaining = null;
    let message = '';
    let error = '';
    let color = 'text-slate-700';

    if (available !== null) {
        if (input.validity.badInput || (input.value !== '' && (!Number.isSafeInteger(requested) || requested < 1))) {
            error = 'Captura una cantidad entera mayor que cero.';
        } else if (input.value === '') {
            remaining = available;
            if (!input.readOnly) message = `Disponibles para solicitar · ${format.format(available)}`;
        } else if (requested > available) {
            remaining = available - requested;
            error = `Excedes la disponibilidad por ${format.format(-remaining)}. El máximo disponible es ${format.format(available)}.`;
        } else if (input.validity.rangeOverflow) {
            error = `El máximo por captura es ${format.format(Number(input.max))}.`;
        } else {
            remaining = available - requested;
            message = remaining === 0
                ? 'Cantidad completa · 0 pendientes.'
                : `Pendientes de solicitar · ${format.format(remaining)} de ${format.format(available)}.`;
            if (remaining === 0) color = 'text-emerald-700';
        }
    }

    input.setCustomValidity(error);
    const feedback = error || message;
    if (hint.textContent !== feedback) hint.textContent = feedback;
    hint.className = `mt-1 text-sm font-semibold tabular-nums empty:hidden ${error ? 'text-red-700' : color}`;
    return remaining;
}
