{{-- Uebertragen aus app/restaurant/page.tsx der Quelle. --}}
@extends('layouts.base')

@section('title', 'Restaurant & Hendl-Eck')
@section('description', 'Hendl-Eck Alter Telegraf in Graz: traditionelle österreichische Küche, durchgehend warme Küche und Gastgarten. Speisekarte und Tischreservierung.')
@section('canonical', '/restaurant')
@section('og_title', 'Hendl-Eck Alter Telegraf Graz')
@section('og_description', 'Traditionelle österreichische Küche, durchgehend warme Küche und Gastgarten.')

@section('body')
<div class="bg-[#f5f1e8] text-[#211f1b]">
    <x-navbar section="restaurant" />

    <main>
        {{-- HERO --}}
        <section class="relative flex min-h-screen items-end overflow-hidden bg-[#211f1b]">
            {{-- object-position: am Handy bleibt sonst der Schriftzug des Hauses nicht stehen --}}
            <img src="/images/haus-strasse.jpg" alt="Hendl-Eck Alter Telegraf an der Grabenstraße in Graz" class="absolute inset-0 h-full w-full object-cover object-[50%_45%]">
            <div class="absolute inset-0 bg-black/30"></div>
            <div class="absolute inset-0 bg-gradient-to-t from-[#161410] via-[#161410]/35 to-transparent"></div>
            <div class="absolute inset-0 bg-gradient-to-r from-[#161410]/70 via-transparent to-transparent"></div>

            <div class="relative z-10 mx-auto w-full max-w-7xl px-6 pb-16 pt-40 lg:px-10 lg:pb-20">
                <div class="max-w-4xl">
                    <div class="mb-7 flex items-center gap-4">
                        <span class="h-px w-12 bg-[#d8c39a]"></span>
                        <p class="text-xs font-semibold uppercase tracking-[0.35em] text-[#d8c39a]">Hendl-Eck · Alter Telegraf · Graz</p>
                    </div>
                    <h1 class="font-serif text-6xl leading-[0.9] tracking-[-0.03em] text-[#f7f2e8] sm:text-7xl lg:text-[8.5rem]">Hendl-Eck</h1>
                    <p class="mt-5 font-serif text-3xl italic text-[#d8c39a] sm:text-4xl lg:text-5xl">Tradition, die man schmeckt.</p>
                    <p class="mt-7 max-w-xl text-base leading-7 text-white/75 sm:text-lg">Österreichische Wirtshausküche, ehrliche Gastfreundschaft und mehr als 80 Jahre Hendl-Eck in Graz.</p>
                    <div class="mt-9 flex flex-col gap-3 sm:flex-row">
                        <a href="#reservieren" class="group inline-flex items-center justify-center gap-3 rounded-full bg-[#315c45] px-7 py-4 text-sm font-semibold uppercase tracking-[0.14em] text-white transition duration-300 hover:bg-[#3c6d53]">
                            Tisch reservieren
                            <span class="transition-transform duration-300 group-hover:translate-x-1">→</span>
                        </a>
                        <a href="#speisekarte" class="inline-flex items-center justify-center rounded-full border border-white/35 bg-white/5 px-7 py-4 text-sm font-semibold uppercase tracking-[0.14em] text-white backdrop-blur-sm transition duration-300 hover:border-white/60 hover:bg-white/10">Speisekarte entdecken</a>
                    </div>
                </div>

                <a href="#ueber-uns" class="mt-16 hidden items-center gap-4 text-xs uppercase tracking-[0.25em] text-white/55 transition hover:text-white md:flex">
                    <span class="flex h-10 w-6 items-start justify-center rounded-full border border-white/30 p-1">
                        <span class="h-2 w-px animate-pulse bg-[#d8c39a]"></span>
                    </span>
                    Entdecken
                </a>
            </div>
        </section>

        {{-- INTRO / STORY --}}
        <section id="ueber-uns" class="relative overflow-hidden bg-[#f5f1e8] px-6 py-24 lg:px-10 lg:py-36">
            <div class="pointer-events-none absolute -right-32 top-20 h-80 w-80 rounded-full border border-[#315c45]/10"></div>
            <div class="pointer-events-none absolute -right-20 top-32 h-56 w-56 rounded-full border border-[#315c45]/10"></div>

            <div class="relative mx-auto max-w-7xl">
                <div class="grid gap-16 lg:grid-cols-[1.05fr_0.95fr] lg:items-center lg:gap-24">
                    <div>
                        <div class="mb-7 flex items-center gap-4">
                            <span class="h-px w-12 bg-[#315c45]"></span>
                            <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#315c45]">Ein Stück Graz</p>
                        </div>
                        <h2 class="font-serif text-5xl leading-[0.95] tracking-[-0.025em] sm:text-6xl lg:text-7xl">Mehr als ein<br><span class="italic text-[#315c45]">Restaurant.</span></h2>
                        <div class="mt-9 max-w-xl space-y-5 text-[17px] leading-8 text-[#756f64]">
                            <p>Das Hendl-Eck im Alten Telegraf gehört seit über 80 Jahren zur Grazer Wirtshauskultur.</p>
                            <p>Wir sind ein Familienbetrieb. Wirtshaus und Hotel liegen unter einem Dach, und geführt wird beides von unserer Familie – wer bei uns isst, wird meist von denselben Menschen begrüßt, die auch die Zimmer vergeben.</p>
                            <p>Bei uns treffen traditionelle österreichische Küche, gemütliches Ambiente und herzliche Gastfreundschaft aufeinander.</p>
                            <p>Ob zum Mittagessen, zum Abendessen oder auf einen gemütlichen Besuch im Gastgarten – bei uns soll gutes Essen vor allem eines sein: unkompliziert und genussvoll.</p>
                        </div>
                        <div class="mt-10">
                            <a href="#speisekarte" class="inline-flex items-center gap-3 border-b border-[#315c45] pb-2 text-sm font-bold uppercase tracking-[0.15em] text-[#315c45] transition hover:gap-5">
                                Unsere Küche
                                <span>→</span>
                            </a>
                        </div>
                    </div>

                    <div class="relative">
                        <div class="absolute -left-4 -top-4 h-full w-full border border-[#315c45]/15"></div>
                        <div class="relative bg-[#e9e2d5] p-8 sm:p-12 lg:p-14">
                            <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#315c45]">Hendl-Eck</p>
                            <div class="mt-12">
                                <p class="font-serif text-8xl leading-none text-[#211f1b] sm:text-9xl">80<span class="text-[#315c45]">+</span></p>
                                <p class="mt-4 text-sm font-semibold uppercase tracking-[0.2em] text-[#756f64]">Jahre Tradition in Graz</p>
                            </div>
                            <div class="my-10 h-px bg-[#211f1b]/10"></div>
                            <div class="grid grid-cols-2 gap-8">
                                <div>
                                    <p class="text-sm font-semibold uppercase tracking-[0.12em] text-[#211f1b]">Küche</p>
                                    <p class="mt-2 text-sm leading-6 text-[#756f64]">Österreichische Klassiker &amp; Hendl</p>
                                </div>
                                <div>
                                    <p class="text-sm font-semibold uppercase tracking-[0.12em] text-[#211f1b]">Atmosphäre</p>
                                    <p class="mt-2 text-sm leading-6 text-[#756f64]">Wirtshaus &amp; ruhiger Gastgarten</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- BILDUNTERBRECHUNG --}}
        <section class="relative h-[55vh] min-h-[420px] overflow-hidden">
            <img src="/images/gastgarten-gedeckt.jpg" alt="Gedeckter Tisch im Gastgarten des Alten Telegraf" class="absolute inset-0 h-full w-full object-cover">
            <div class="absolute inset-0 bg-[#211f1b]/35"></div>
            <div class="relative flex h-full items-center justify-center px-6 text-center">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.35em] text-[#d8c39a]">Gute Küche. Gute Zeit.</p>
                    <p class="mt-5 max-w-3xl font-serif text-4xl leading-tight text-white sm:text-5xl lg:text-6xl">„Da, wo man gerne<br>noch ein bisschen bleibt.“</p>
                </div>
            </div>
        </section>

        {{-- SPEISEKARTE --}}
        <section id="speisekarte" class="bg-[#211f1b] px-6 py-24 text-[#f5f1e8] lg:px-10 lg:py-36">
            <div class="mx-auto max-w-7xl">
                <div class="grid gap-12 lg:grid-cols-[0.8fr_1.2fr] lg:gap-24">
                    <div class="lg:sticky lg:top-24 lg:self-start">
                        <div class="mb-7 flex items-center gap-4">
                            <span class="h-px w-12 bg-[#d8c39a]"></span>
                            <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#d8c39a]">Aus unserer Küche</p>
                        </div>
                        <h2 class="font-serif text-5xl leading-[0.95] sm:text-6xl lg:text-7xl">Unsere<br><span class="italic text-[#d8c39a]">Karten.</span></h2>
                        <p class="mt-8 max-w-md text-base leading-7 text-white/55">Von unseren Hendl-Spezialitäten bis zu klassischen österreichischen Gerichten – unsere Küche steht für vertraute Aromen und ehrliches Handwerk.</p>
                        <div class="mt-9 flex flex-wrap gap-3">
                            <a href="/restaurant/gassenverkauf" class="inline-flex items-center gap-3 rounded-full bg-[#d8c39a] px-6 py-3.5 text-xs font-bold uppercase tracking-[0.16em] text-[#211f1b] transition hover:bg-[#e6d5b2]">
                                Gassenverkauf
                                <span>→</span>
                            </a>
                            <a href="#reservieren" class="inline-flex items-center gap-3 rounded-full border border-[#d8c39a]/50 px-6 py-3.5 text-xs font-bold uppercase tracking-[0.16em] text-[#d8c39a] transition hover:bg-[#d8c39a] hover:text-[#211f1b]">
                                Tisch reservieren
                                <span>→</span>
                            </a>
                        </div>
                    </div>

                    <div class="grid border-t border-white/10 sm:grid-cols-2">
                        @foreach ($cards as $item)
                            @php($tag = $item['href'] ? 'a' : 'div')
                            <{{ $tag }} @if ($item['href']) href="{{ $item['href'] }}" target="_blank" rel="noopener noreferrer" class="group border-b border-white/10 p-7 transition duration-300 hover:bg-white/[0.035] sm:p-9" @else class="border-b border-white/10 p-7 sm:p-9" @endif>
                                <div class="flex items-start justify-between gap-4">
                                    <span class="text-xs font-bold tracking-[0.25em] text-[#d8c39a]">{{ $item['number'] }}</span>
                                    {{-- Der Pfeil steht nur auf einer Kachel, die sich wirklich oeffnet. --}}
                                    @if ($item['href'])
                                        <span class="text-white/20 transition duration-300 group-hover:translate-x-1 group-hover:text-[#d8c39a]">↗</span>
                                    @endif
                                </div>
                                <h3 class="mt-14 font-serif text-2xl text-[#f5f1e8] sm:text-3xl">{{ $item['title'] }}</h3>
                                <p class="mt-4 text-sm leading-6 text-white/45">{{ $item['text'] }}</p>
                                @unless ($item['href'])
                                    <p class="mt-4 text-xs tracking-[0.12em] text-white/30 uppercase">Derzeit nicht als PDF verfügbar</p>
                                @endunless
                            </{{ $tag }}>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- TAGESEMPFEHLUNG --}}
        <section id="tagesempfehlung" class="relative overflow-hidden bg-[#315c45] px-6 py-24 text-white lg:px-10 lg:py-36">
            <div class="pointer-events-none absolute -right-20 -top-20 h-72 w-72 rounded-full border border-white/10"></div>
            <div class="pointer-events-none absolute -bottom-32 -left-20 h-96 w-96 rounded-full border border-white/10"></div>

            <div class="relative mx-auto max-w-7xl">
                <div class="grid gap-12 lg:grid-cols-[0.8fr_1.2fr] lg:items-end lg:gap-24">
                    <div>
                        <div class="mb-7 flex items-center gap-4">
                            <span class="h-px w-12 bg-[#d8c39a]"></span>
                            <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#d8c39a]">Heute bei uns</p>
                        </div>
                        <h2 class="font-serif text-5xl leading-[0.95] sm:text-6xl lg:text-7xl">Die<br><span class="italic text-[#d8c39a]">Tagesempfehlung.</span></h2>
                    </div>
                    <div>
                        <p class="max-w-2xl text-lg leading-8 text-white/75">Unsere aktuelle Empfehlung des Hauses finden Sie direkt bei uns vor Ort.</p>
                        <div class="mt-9 flex items-center gap-5">
                            <div class="flex h-12 w-12 items-center justify-center rounded-full border border-[#d8c39a]/50 text-[#d8c39a]">★</div>
                            <p class="text-sm uppercase tracking-[0.14em] text-white/65">Frisch &amp; saisonal</p>
                        </div>
                    </div>
                </div>

                <div class="mt-16 overflow-hidden border border-white/15 bg-[#244936]/40 backdrop-blur-sm">
                    <div class="divide-y divide-white/10">
                        @foreach ($days as $day)
                            <div class="grid gap-3 p-7 sm:grid-cols-[120px_1fr_auto] sm:items-center sm:p-9">
                                <p class="text-xs font-bold uppercase tracking-[0.25em] text-[#d8c39a]">{{ $day['name'] }}</p>
                                <div>
                                    @if ($day['menu'])
                                        <p class="font-serif text-2xl text-white">{{ $day['menu']->dish }}</p>
                                        @if ($day['menu']->description)
                                            <p class="mt-1 text-sm leading-6 text-white/55">{{ $day['menu']->description }}</p>
                                        @endif
                                    @else
                                        <p class="font-serif text-2xl text-white/40">Noch kein Menü eingetragen</p>
                                    @endif
                                </div>
                                <p class="text-sm font-semibold text-[#d8c39a]">{{ $day['menu'] ? \App\Domain\Support\Money::format($day['menu']->price) : '—' }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- GASTGARTEN --}}
        <section id="gastgarten" class="bg-[#e9e2d5] px-6 py-24 lg:px-10 lg:py-36">
            <div class="mx-auto max-w-7xl">
                <div class="grid gap-14 lg:grid-cols-[0.8fr_1.2fr] lg:items-center lg:gap-24">
                    <div class="order-2 lg:order-1">
                        <div class="mb-7 flex items-center gap-4">
                            <span class="h-px w-12 bg-[#315c45]"></span>
                            <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#315c45]">Draußen genießen</p>
                        </div>
                        <h2 class="font-serif text-5xl leading-[0.95] sm:text-6xl lg:text-7xl">Unser<br><span class="italic text-[#315c45]">Gastgarten.</span></h2>
                        <p class="mt-8 max-w-xl text-lg leading-8 text-[#756f64]">Unser Gastgarten liegt ruhig im Innenhof und lädt dazu ein, bei gutem Essen einfach ein wenig länger sitzen zu bleiben. Im Sommer ist er der Platz, an dem Hausgäste und Grazer Stammgäste am selben Tisch sitzen.</p>
                        <div class="mt-10 grid grid-cols-2 gap-6 border-t border-[#211f1b]/10 pt-7">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#315c45]">Atmosphäre</p>
                                <p class="mt-2 text-sm leading-6 text-[#756f64]">Ruhiger Innenhof</p>
                            </div>
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#315c45]">Perfekt für</p>
                                <p class="mt-2 text-sm leading-6 text-[#756f64]">Essen &amp; gemütliches Beisammensein</p>
                            </div>
                        </div>
                    </div>

                    <div class="order-1 lg:order-2">
                        <div class="relative">
                            <div class="absolute -bottom-5 -left-5 h-full w-full border border-[#315c45]/20"></div>
                            <div class="relative overflow-hidden">
                                <img src="/images/Gastgarten.jpg" alt="Gastgarten des Hendl-Eck Alter Telegraf" class="h-[420px] w-full object-cover object-[50%_55%] transition duration-700 hover:scale-[1.02] sm:h-[560px]">
                            </div>
                            <div class="absolute bottom-5 left-5 bg-[#f5f1e8] px-5 py-4 shadow-xl">
                                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#315c45]">Alter Telegraf</p>
                                <p class="mt-1 text-sm text-[#756f64]">Gastgarten · Graz</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- RESERVIERUNG --}}
        <section id="reservieren" class="bg-[#f5f1e8] px-6 py-24 lg:px-10 lg:py-36">
            <div class="mx-auto max-w-7xl">
                <div class="mb-14 grid gap-8 lg:grid-cols-[0.8fr_1.2fr] lg:items-end lg:gap-24">
                    <div>
                        <div class="mb-7 flex items-center gap-4">
                            <span class="h-px w-12 bg-[#315c45]"></span>
                            <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#315c45]">Tisch reservieren</p>
                        </div>
                        <h2 class="font-serif text-5xl leading-[0.95] sm:text-6xl lg:text-7xl">Wir freuen uns<br><span class="italic text-[#315c45]">auf Sie.</span></h2>
                    </div>
                    <p class="max-w-xl text-lg leading-8 text-[#756f64]">Stellen Sie bequem Ihre Reservierungsanfrage. Wir freuen uns darauf, Sie im Hendl-Eck begrüßen zu dürfen.</p>
                </div>

                <div class="border border-[#211f1b]/10 bg-white/40 p-5 shadow-[0_20px_70px_rgba(33,31,27,0.06)] sm:p-8 lg:p-10">
                    <x-reservation-widget />
                </div>
            </div>
        </section>

        {{-- KONTAKT --}}
        <section id="kontakt" class="bg-[#211f1b] px-6 py-20 text-[#f5f1e8] lg:px-10 lg:py-28">
            <div class="mx-auto max-w-7xl">
                <div class="grid gap-14 lg:grid-cols-[0.8fr_1.2fr] lg:items-center">
                    <div class="grid gap-12 sm:grid-cols-3 sm:gap-8 lg:grid-cols-1 lg:gap-12">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.25em] text-[#d8c39a]">Adresse</p>
                            <p class="mt-5 font-serif text-2xl">Grabenstraße 12</p>
                            <p class="mt-1 text-white/45">8010 Graz</p>
                        </div>
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.25em] text-[#d8c39a]">Öffnungszeiten</p>
                            <p class="mt-5 font-serif text-2xl">Dienstag – Sonntag</p>
                            <p class="mt-1 text-white/45">10:00 – 22:00 Uhr</p>
                            <p class="mt-2 text-sm text-white/35">Montag Ruhetag</p>
                        </div>
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.25em] text-[#d8c39a]">Kontakt</p>
                            <a href="tel:+43316686558" class="mt-5 block font-serif text-2xl transition hover:text-[#d8c39a]">+43 316 686558</a>
                            <p class="mt-1 text-white/45">Alter Telegraf · Graz</p>
                        </div>
                    </div>

                    <div class="h-[320px] overflow-hidden rounded-2xl sm:h-[380px] lg:h-[440px]">
                        <x-google-map />
                    </div>
                </div>
            </div>
        </section>

        {{-- FOOTER --}}
        <footer class="border-t border-white/10 bg-[#211f1b] px-6 pb-10 text-white/40 lg:px-10">
            <div class="mx-auto max-w-7xl pt-10">
                <p class="text-sm font-semibold uppercase tracking-wider text-white/50">Online bestellen</p>
                <div class="mt-4"><x-delivery-buttons /></div>
            </div>
            <div class="mx-auto mt-10 flex max-w-7xl flex-col gap-6 border-t border-white/10 pt-8 text-xs sm:flex-row sm:items-center sm:justify-between">
                <p>© {{ now(config('site.timezone'))->year }} Alter Telegraf · Hendl-Eck Graz</p>
                <div class="flex gap-6 uppercase tracking-[0.15em]">
                    <a href="#ueber-uns" class="transition hover:text-[#d8c39a]">Über uns</a>
                    <a href="#reservieren" class="transition hover:text-[#d8c39a]">Reservieren</a>
                    <a href="#kontakt" class="transition hover:text-[#d8c39a]">Kontakt</a>
                </div>
            </div>
            <div class="mx-auto mt-8 max-w-7xl border-t border-white/10 pt-8">
                <x-legal-links />
            </div>
        </footer>
    </main>
</div>
@endsection
