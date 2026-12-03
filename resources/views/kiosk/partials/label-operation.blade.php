<section class="kiosk-label-panel" aria-labelledby="operationHeading">
    <h2 id="operationHeading" class="kiosk-label-heading">Datos de la operación</h2>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <label class="kiosk-label-caption">Persona que solicita
            <input id="leaderName" type="text" name="leader_name" value="{{ old('leader_name', $kioskUser->name) }}" minlength="3" maxlength="120" placeholder="Nombre y apellido" autocomplete="off" required class="kiosk-label-field" />
        </label>
        <label class="kiosk-label-caption">Fecha
            <input id="requestDate" type="date" name="request_date" value="{{ old('request_date', $defaultDate) }}" max="{{ $defaultDate }}" required class="kiosk-label-field" />
        </label>
        <div>
            <label for="lineSelect" class="kiosk-label-caption">Línea</label>
            <select id="lineSelect" name="line_id" required class="kiosk-label-field">
                <option value="">Selecciona una línea</option>
                @foreach($lines as $line)
                    <option value="{{ $line->id }}" data-line-type="{{ $line->line_type }}" @selected((string) old('line_id', $defaultLine ?? $kioskUser->production_line_id) === (string) $line->id)>{{ $line->code }} · {{ $line->line_type }}</option>
                @endforeach
            </select>
            @unless($hideLineFilter ?? false)
            <details>
                <summary class="w-fit cursor-pointer py-2 text-sm font-medium text-slate-700 underline underline-offset-2">Filtrar líneas por tipo</summary>
                <label class="kiosk-label-caption">Tipo de línea
                    <select id="lineTypeFilter" class="kiosk-label-field">
                        <option value="">Todos los tipos</option>
                        @foreach($lineTypes as $lineType)
                            <option value="{{ $lineType }}">{{ $lineType }}</option>
                        @endforeach
                    </select>
                </label>
                <p id="lineTypeHint" class="mt-1 text-sm text-slate-600"></p>
            </details>
            @endunless
        </div>
        <label class="kiosk-label-caption">Turno
            <select id="shiftSelect" name="shift_id" required class="kiosk-label-field">
                <option value="">Selecciona un turno</option>
                @foreach($shifts as $shift)
                    <option value="{{ $shift->id }}" @selected((string) old('shift_id', $defaultShift ?? $kioskUser->shift_id) === (string) $shift->id)>{{ $shift->code }} · {{ $shift->name }}</option>
                @endforeach
            </select>
        </label>
    </div>
</section>
