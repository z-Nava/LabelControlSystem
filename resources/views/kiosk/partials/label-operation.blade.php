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
            <label for="lineSelect" class="kiosk-label-caption">Línea del Job en Oracle</label>
            <select id="lineSelect" disabled class="kiosk-label-field bg-slate-100" aria-describedby="oracleLineHint">
                <option value="">Se determina con el Job</option>
                @foreach($lines as $line)
                    <option value="{{ $line->id }}" data-line-type="{{ $line->line_type }}">{{ $line->code }} · {{ $line->line_type }}</option>
                @endforeach
            </select>
            <p id="oracleLineHint" class="mt-1 text-sm text-slate-600" role="status">La línea se obtiene de Oracle Jobs.</p>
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
