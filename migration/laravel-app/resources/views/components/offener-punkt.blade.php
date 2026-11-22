{{-- OffenerPunkt aus components/LegalShell.tsx: macht eine fehlende Angabe sichtbar. --}}
<p class="rounded-xl border border-[#b08a4a]/40 bg-[#b08a4a]/10 px-5 py-4 text-sm leading-relaxed text-[#5c4a22]">
    <strong class="font-semibold">Noch offen: </strong>{{ $slot }}
</p>
