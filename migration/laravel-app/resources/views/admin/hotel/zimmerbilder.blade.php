{{-- /admin/hotel/zimmerarten/bilder - Port von app/admin/hotel/zimmerarten/bilder/page.tsx. --}}
@extends('layouts.hotel-admin')

@section('hotel')
<div x-data="roomImagesPage">
    <x-admin.page-intro eyebrow="Zimmerarten" title="Bilder" description="Fotos je Zimmerkategorie. Das Hauptbild erscheint groß auf der Zimmerkarte, die übrigen Bilder in der Galerie." />

    @include('admin.hotel.partials.room-tabs', ['current' => 'bilder'])

    <div class="mt-8 space-y-3">
        <template x-if="!loading && data?.hotelReady === false"><x-admin.hotel-missing /></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <template x-if="roomTypes.length > 0">
        <div class="mt-8 flex flex-wrap gap-2">
            <template x-for="type in roomTypes" :key="type.id">
                <button type="button" x-on:click="selectedId = type.id" class="rounded-full border px-5 py-2.5 text-sm font-semibold transition"
                    :class="type.id === selectedId ? 'border-[#315c45] bg-[#315c45] text-white' : 'border-[#211f1b]/15 bg-white hover:border-[#315c45]'"><template x-tn="type.name"></template><span class="ml-2 opacity-70" x-text="count(type.id)"></span></button>
            </template>
        </div>
    </template>

    <template x-if="selected">
        <section class="mt-8 rounded-2xl border border-[#211f1b]/10 bg-white p-6">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 class="font-serif text-2xl" x-text="selected.name"></h2>
                    <p class="mt-1 text-sm text-[#756f64]">JPEG, PNG oder WebP, bis 6 MB je Bild, höchstens 20 Bilder.</p>
                </div>
                <label class="block">
                    <span class="sr-only">Bild auswählen</span>
                    <input type="file" accept="image/jpeg,image/png,image/webp" x-bind:disabled="busy"
                        x-on:change="const f = $event.target.files?.[0]; if (f) upload(f, $event.target)"
                        class="mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60">
                </label>
            </div>

            <template x-if="images.length === 0">
                <div class="mt-6"><x-admin.empty-state title="Noch keine Bilder">Ohne Bild zeigt die Zimmerkarte nur den Namen der Kategorie.</x-admin.empty-state></div>
            </template>
            <template x-if="images.length > 0">
                <ul class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <template x-for="(image, index) in images" :key="image.id">
                        <li class="overflow-hidden rounded-xl border border-[#211f1b]/10">
                            <div class="aspect-[4/3] bg-[#e9e2d5]">
                                <template x-if="imageSrc(image)"><img :src="imageSrc(image)" :alt="image.alt ?? ''" class="h-full w-full object-cover"></template>
                            </div>
                            <div class="p-4">
                                <div class="flex items-center justify-between gap-2">
                                    <template x-if="image.isPrimary"><x-admin.badge tone="green">Hauptbild</x-admin.badge></template>
                                    <template x-if="!image.isPrimary"><span class="text-xs text-[#756f64]" x-text="`Bild ${index + 1}`"></span></template>
                                    <template x-if="image.sizeBytes !== null"><span class="text-xs text-[#756f64]" x-text="formatImageSize(image.sizeBytes)"></span></template>
                                </div>
                                <p class="mt-2 truncate text-xs text-[#756f64]" x-text="image.fileName ?? image.url ?? '—'"></p>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <template x-if="!image.isPrimary"><x-admin.button small variant="secondary" x-bind:disabled="busy" x-on:click="makePrimary(image)">Als Hauptbild</x-admin.button></template>
                                    <x-admin.button small variant="secondary" x-bind:disabled="busy || index === 0" x-on:click="move(image, 'up')">← Nach vorn</x-admin.button>
                                    <x-admin.button small variant="secondary" x-bind:disabled="busy || index === images.length - 1" x-on:click="move(image, 'down')">Nach hinten →</x-admin.button>
                                    <x-admin.button small variant="danger" x-bind:disabled="busy" x-on:click="remove(image)">Löschen</x-admin.button>
                                </div>
                            </div>
                        </li>
                    </template>
                </ul>
            </template>
        </section>
    </template>

    <template x-if="loading"><x-admin.empty-state title="Wird geladen..." /></template>
</div>
@endsection
