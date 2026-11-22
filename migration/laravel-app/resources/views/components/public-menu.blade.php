{{--
    PublicMenu aus components/PublicMenu.tsx der Quelle. Laedt die aktiven
    Eintraege der Karte (Restaurant "alter-telegraf"), sortiert nach
    sort_order und Name. embedded=true: ohne eigene Navigation und Titelblock.
--}}
@props(['menu', 'eyebrow' => '', 'title' => '', 'titleAccent' => '', 'intro' => '', 'note' => null, 'embedded' => false])
@php
    $restaurant = \App\Models\Restaurant::query()->where('slug', 'alter-telegraf')->first();
    $items = $restaurant
        ? \App\Models\MenuItem::query()->where('restaurant_id', $restaurant->id)->where('menu', $menu)->where('active', true)->orderBy('sort_order')->orderBy('name')->get()
        : collect();
@endphp
<div @if (! $embedded) class="bg-[#f5f1e8] text-[#211f1b]" @endif>
    @unless ($embedded)
        <x-navbar section="restaurant" />
    @endunless

    <main>
        @unless ($embedded)
            <section class="px-6 pb-16 pt-36 lg:px-10 lg:pb-20 lg:pt-44">
                <div class="mx-auto max-w-3xl">
                    <div class="flex items-center gap-4">
                        <span class="h-px w-12 bg-[#b08a4a]"></span>
                        <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#b08a4a]">{{ $eyebrow }}</p>
                    </div>
                    <h1 class="mt-7 font-serif text-5xl leading-[0.95] sm:text-6xl">{{ $title }}<br><span class="italic text-[#b08a4a]">{{ $titleAccent }}</span></h1>
                    <p class="mt-7 max-w-xl text-base leading-7 text-[#756f64]">{{ $intro }}</p>
                    @if ($note)
                        <p class="mt-4 max-w-xl text-sm leading-6 text-[#756f64]/80">{{ $note }}</p>
                    @endif
                </div>
            </section>
        @endunless

        <section class="px-6 pb-24 lg:px-10 lg:pb-32">
            <div class="mx-auto max-w-3xl">
                @if ($items->isEmpty())
                    <p class="border-t border-[#211f1b]/10 pt-10 text-[#756f64]">Die Karte wird gerade überarbeitet. Rufen Sie uns gerne an:
                        <a href="tel:+43316686558" class="underline underline-offset-4">+43 316 686558</a>.</p>
                @else
                    <ul class="border-t border-[#211f1b]/10">
                        @foreach ($items as $item)
                            <li class="flex items-baseline justify-between gap-6 border-b border-[#211f1b]/10 py-7">
                                <div class="min-w-0">
                                    <h2 class="text-base font-bold uppercase tracking-[0.12em]">{{ $item->name }}</h2>
                                    @if ($item->description)
                                        <p class="mt-2 text-sm leading-6 text-[#756f64]">{{ $item->description }}</p>
                                    @endif
                                </div>
                                <p class="shrink-0 font-serif text-xl tabular-nums">{{ \App\Domain\Support\Money::format($item->price) }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

        {{ $footer ?? '' }}

        <footer class="border-t border-[#211f1b]/10 px-6 py-14 lg:px-10">
            <div class="mx-auto flex max-w-3xl flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="font-semibold tracking-[0.14em]">ALTER TELEGRAF · HENDL-ECK</p>
                    <p class="mt-1 text-sm text-[#756f64]">Grabenstraße 12 · 8010 Graz · <a href="tel:+43316686558" class="underline underline-offset-4">+43 316 686558</a></p>
                </div>
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#b08a4a]">Online bestellen</p>
                    <div class="mt-3"><x-delivery-buttons :dark="false" /></div>
                </div>
            </div>
            <div class="mx-auto mt-10 max-w-3xl border-t border-[#211f1b]/10 pt-6">
                <x-legal-links tone="hell" />
            </div>
        </footer>
    </main>
</div>
