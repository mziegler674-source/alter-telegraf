{{--
    GuestField aus app/hotel/buchen/page.tsx: Beschriftung, Pflichtzeichen,
    zugaengliche Fehlermeldung (Text mit Hinweiszeichen, aria-describedby,
    aria-invalid) - nicht nur farblich.
--}}
@php($max = \App\Domain\Hotel\GuestValidation::MAX[$max])
<label class="block {{ $extra }}" for="{{ $id }}">
    <span class="text-sm font-bold">{{ $label }}<span class="ml-1 text-[#b08a4a]" aria-hidden="true">*</span></span>
    <input id="{{ $id }}" name="{{ $id }}" type="{{ $type }}" :value="guest.{{ $id }}" @input="edit('{{ $id }}', $event.target.value)" @blur="markiere('{{ $id }}')"
           autocomplete="{{ $auto }}" @if ($mode) inputmode="{{ $mode }}" @endif maxlength="{{ $max }}" @if ($ph) placeholder="{{ $ph }}" @endif
           aria-required="true" :aria-invalid="fehlerFuer('{{ $id }}') ? 'true' : null" :aria-describedby="fehlerFuer('{{ $id }}') ? '{{ $id }}-fehler' : null"
           class="mt-2 w-full rounded-xl border bg-white px-4 py-3.5 text-base outline-none transition focus:ring-2 focus:ring-[#b08a4a]/40" :class="fieldClass('{{ $id }}')">
    <template x-if="fehlerFuer('{{ $id }}')">
        <span id="{{ $id }}-fehler" role="alert" class="mt-2 block text-sm font-semibold text-red-700"><span aria-hidden="true">⚠ </span><template x-tn="fehlerFuer('{{ $id }}')"></template></span>
    </template>
</label>
