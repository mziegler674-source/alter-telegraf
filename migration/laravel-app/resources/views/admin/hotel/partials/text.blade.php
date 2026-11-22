{{-- text() der Stammdatenseite: Field + Eingabe, gebunden an form[$key]. --}}
<x-admin.field :label="$label" :required="$required ?? false" :hint="$hint ?? null" :class="$class ?? ''">
    <input type="{{ $type ?? 'text' }}" x-model="form.{{ $key }}" @isset($placeholder) placeholder="{{ $placeholder }}" @endisset x-bind:disabled="loading" class="mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60">
</x-admin.field>
