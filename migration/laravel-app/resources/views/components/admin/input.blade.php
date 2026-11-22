{{--
    Field + Eingabe mit inputClass (input() der Hotelseiten der Quelle).
    model: Alpine-Pfad (z. B. form.code). Wert bleibt Text wie e.target.value.
    after: zusaetzlicher Alpine-Code nach jeder Eingabe.
--}}
@props(['label', 'model', 'required' => false, 'type' => 'text', 'hint' => null, 'min' => null, 'max' => null, 'step' => null, 'placeholder' => null, 'class' => '', 'after' => null, 'disabled' => null, 'inputClass' => ''])
<x-admin.field :label="$label" :required="$required" :hint="$hint" :class="$class">
    <input type="{{ $type }}" @if ($min !== null) min="{{ $min }}" @endif @if ($max !== null) max="{{ $max }}" @endif @if ($step !== null) step="{{ $step }}" @endif @if ($placeholder !== null) placeholder="{{ $placeholder }}" @endif
        x-bind:value="{{ $model }}" x-on:input="{{ $model }} = $event.target.value{{ $after ? '; '.$after : '' }}"
        @if ($disabled) x-bind:disabled="{{ $disabled }}" @endif
        class="mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60{{ $inputClass ? ' '.$inputClass : '' }}">
</x-admin.field>
