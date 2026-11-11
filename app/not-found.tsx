import type { Metadata } from "next";
import Link from "next/link";

import Navbar from "@/components/Navbar";
import SiteFooter from "@/components/SiteFooter";
import { KONTAKT } from "@/lib/site";

export const metadata: Metadata = {
  title: "Seite nicht gefunden",
  robots: { index: false, follow: false },
};

const WEGE = [
  { href: "/", titel: "Startseite" },
  { href: "/hotel", titel: "Zimmer ansehen" },
  { href: "/hotel/buchen", titel: "Zimmer buchen" },
  { href: "/restaurant", titel: "Restaurant" },
  { href: "/restaurant/speisekarte", titel: "Speisekarte" },
  { href: "/kontakt", titel: "Kontakt" },
];

export default function NotFound() {
  return (
    <>
      <Navbar tone="dunkel" />

      <main className="flex-1 bg-[#f5f1e8] px-5 pb-20 pt-28 text-[#3a362f] sm:px-8 sm:pt-32 lg:px-10">
        <div className="mx-auto max-w-2xl">
          <p className="text-xs font-bold uppercase tracking-[0.3em] text-[#b08a4a]">
            Fehler 404
          </p>

          <h1 className="mt-4 font-serif text-4xl leading-tight text-[#211f1b] sm:text-5xl">
            Diese Seite gibt es nicht.
          </h1>

          <p className="mt-6 text-lg leading-relaxed">
            Vielleicht hat sich die Adresse geändert. Hier sind die Wege, die
            weiterhelfen:
          </p>

          <ul className="mt-8 grid gap-3">
            {WEGE.map((weg) => (
              <li key={weg.href}>
                <Link
                  href={weg.href}
                  className="inline-block border-b border-[#315c45]/40 pb-0.5 text-[#315c45] transition hover:border-[#211f1b] hover:text-[#211f1b]"
                >
                  {weg.titel}
                </Link>
              </li>
            ))}
          </ul>

          <p className="mt-10 text-[#756f64]">
            Lieber direkt fragen? Rufen Sie uns an:{" "}
            <a
              href={`tel:${KONTAKT.telefonRoh}`}
              className="text-[#315c45] underline underline-offset-4"
            >
              {KONTAKT.telefon}
            </a>
          </p>
        </div>
      </main>

      <SiteFooter />
    </>
  );
}
