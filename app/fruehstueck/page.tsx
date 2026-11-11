import type { Metadata } from "next";
import Link from "next/link";

import FruehstueckGalerie from "@/components/FruehstueckGalerie";
import Navbar from "@/components/Navbar";
import SiteFooter from "@/components/SiteFooter";
import { FOTOS, SLIDESHOW, TITELBILD, bildPfad } from "@/lib/fruehstueck";

export const metadata: Metadata = {
  title: "Frühstück",
  description:
    "Das Frühstück im Alter Telegraf in Graz: Buffet mit Gebäck, Aufschnitt, Käse, Eiern und Obst, dazu Kaffee aus der Siebträgermaschine – in Bildern.",
  alternates: { canonical: "/fruehstueck" },
  openGraph: {
    title: "Frühstück im Alter Telegraf Graz",
    description:
      "Ein guter Morgen beginnt bei uns. Unser Frühstück in Bildern.",
    url: "/fruehstueck",
    images: [bildPfad(TITELBILD.datei, 1600)],
  },
};

export default function FruehstueckPage() {
  return (
    <>
      <Navbar section="hotel" />

      <main className="flex min-h-screen flex-col bg-[#f5f1e8] text-[#211f1b]">
        {/* TITELBILD */}
        <section className="relative overflow-hidden bg-[#211f1b]">
          {/*
            Das Titelbild steht als echtes <img> im Dokument, nicht als
            Hintergrund: So kennt der Browser Maße und Quellen vorab, kann
            die passende Breite waehlen und haelt den Platz frei, statt den
            Text beim Laden zu verschieben.
          */}
          {/* eslint-disable-next-line @next/next/no-img-element --
              Das Titelbild liegt in drei festen Breiten als WebP vor und
              wird ueber srcset ausgewaehlt. */}
          <img
            src={bildPfad(TITELBILD.datei, 1600)}
            srcSet={`${bildPfad(TITELBILD.datei, 800)} 800w, ${bildPfad(TITELBILD.datei, 1600)} 1600w, ${bildPfad(TITELBILD.datei, 2400)} 2400w`}
            sizes="100vw"
            alt={TITELBILD.beschreibung}
            width={2400}
            height={1350}
            fetchPriority="high"
            className="absolute inset-0 h-full w-full object-cover object-[50%_55%]"
          />

          <div className="absolute inset-0 bg-gradient-to-b from-[#211f1b]/80 via-[#211f1b]/55 to-[#211f1b]/85" />

          <div className="relative mx-auto flex min-h-[78vh] max-w-7xl items-end px-6 py-28 lg:px-10 lg:py-36">
            <div className="max-w-3xl">
              <p className="mb-6 text-sm font-bold uppercase tracking-[0.35em] text-[#d8c39a]">
                Frühstück
              </p>

              <h1 className="text-5xl leading-[1.02] text-[#f5f1e8] sm:text-6xl lg:text-7xl">
                Ein guter Morgen
                <br />
                <span className="italic text-[#d8c39a]">beginnt bei uns.</span>
              </h1>

              <p className="mt-8 max-w-xl text-lg leading-8 text-white/80">
                Beginnen Sie Ihren Tag in gemütlicher Atmosphäre und genießen
                Sie einen entspannten Start in den Morgen.
              </p>
            </div>
          </div>
        </section>

        {/* EINFÜHRUNG */}
        <section className="mx-auto w-full max-w-3xl px-6 py-20 text-center lg:px-10 lg:py-24">
          <h2 className="text-3xl leading-tight sm:text-4xl">
            Unser Frühstück in Bildern
          </h2>

          <p className="mt-6 text-lg leading-8 text-[#756f64]">
            Vom Buffet holen Sie sich, worauf Sie Lust haben: Gebäck und Brot,
            Aufschnitt und Käse, Eier, Obst und Müsli. Den Kaffee bereiten wir
            an der Siebträgermaschine zu. Freuen Sie sich auf eine angenehme
            Auszeit im Alter Telegraf.
          </p>
        </section>

        {/* SLIDESHOW UND GALERIE */}
        <section className="mx-auto w-full max-w-6xl px-6 pb-20 lg:px-10 lg:pb-24">
          <FruehstueckGalerie slideshow={SLIDESHOW} galerie={FOTOS} />

          <p className="mt-6 text-center text-xs text-[#756f64]">
            Fotos: Erik Farid
          </p>
        </section>

        {/* BUCHEN */}
        <section className="bg-[#211f1b] px-6 py-20 text-center lg:px-10 lg:py-24">
          <h2 className="text-3xl leading-tight text-[#f5f1e8] sm:text-4xl">
            Mit Frühstück übernachten
          </h2>

          {/*
            Hier steht bewusst kein Preis und kein "im Zimmerpreis
            enthalten". Beides haengt am gewaehlten Angebot und wird im
            Buchungsvorgang ausgewiesen - eine Zahl auf dieser Seite waere
            eine zweite Wahrheit, die irgendwann nicht mehr stimmt.
          */}
          <p className="mx-auto mt-5 max-w-xl text-lg leading-8 text-white/70">
            Unsere Zimmer sind mit und ohne Frühstück buchbar. Was im
            jeweiligen Angebot enthalten ist und was es kostet, sehen Sie
            direkt bei der Auswahl.
          </p>

          <div className="mt-10 flex flex-col items-center justify-center gap-4 sm:flex-row">
            <Link
              href="/hotel/buchen"
              className="rounded-full bg-[#b08a4a] px-9 py-4 text-sm font-bold uppercase tracking-[0.2em] text-[#211f1b] transition hover:bg-[#d8c39a] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d8c39a]"
            >
              Zimmer buchen
            </Link>

            <Link
              href="/hotel"
              className="rounded-full border border-white/25 px-9 py-4 text-sm font-bold uppercase tracking-[0.2em] text-white transition hover:border-[#d8c39a] hover:text-[#d8c39a] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d8c39a]"
            >
              Zimmer ansehen
            </Link>
          </div>
        </section>
      </main>

      <SiteFooter />
    </>
  );
}
