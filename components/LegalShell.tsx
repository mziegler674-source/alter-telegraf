import type { ReactNode } from "react";

import Navbar from "@/components/Navbar";
import SiteFooter from "@/components/SiteFooter";

/**
 * Rahmen fuer die rechtlichen Seiten.
 *
 * Eine Textseite braucht anderes als die Schauseiten: eine begrenzte
 * Zeilenlaenge, ruhige Abstaende und eine Navigation, die auf hellem Grund
 * lesbar ist. Die Farben sind dieselben wie im uebrigen Haus.
 *
 * Die Textfarbe #3a362f auf #f5f1e8 erreicht 9.8:1, die Ueberschriften in
 * #211f1b 14.6:1 - beides deutlich ueber der AA-Schwelle von 4.5:1.
 */
export default function LegalShell({
  titel,
  stand,
  einleitung,
  children,
}: {
  titel: string;
  /** Datum des letzten Stands, z. B. "28. Oktober 2026". */
  stand?: string;
  einleitung?: ReactNode;
  children: ReactNode;
}) {
  return (
    <>
      <Navbar tone="dunkel" />

      <main className="flex-1 bg-[#f5f1e8] px-5 pb-20 pt-28 text-[#3a362f] sm:px-8 sm:pt-32 lg:px-10">
        <div className="mx-auto max-w-3xl">
          <h1 className="font-serif text-4xl leading-tight text-[#211f1b] sm:text-5xl">
            {titel}
          </h1>

          {stand && (
            <p className="mt-4 text-sm text-[#756f64]">Stand: {stand}</p>
          )}

          {einleitung && (
            <div className="mt-6 text-lg leading-relaxed text-[#3a362f]">
              {einleitung}
            </div>
          )}

          <div className="legal mt-12">{children}</div>
        </div>
      </main>

      <SiteFooter />
    </>
  );
}

/** Ein Abschnitt mit Ueberschrift. Haelt die Gliederung der Seiten gleich. */
export function LegalSection({
  titel,
  id,
  children,
}: {
  titel: string;
  id?: string;
  children: ReactNode;
}) {
  return (
    <section id={id} className="mt-10 first:mt-0">
      <h2 className="font-serif text-2xl text-[#211f1b]">{titel}</h2>

      <div className="mt-4 space-y-4 leading-relaxed">{children}</div>
    </section>
  );
}

/**
 * Ein Hinweis, der sichtbar macht, dass eine Angabe noch fehlt.
 *
 * Ein stiller Platzhalter im Text waere schlimmer als eine offene Luecke:
 * niemand sieht ihn, und irgendwann steht er im Druck. Dieser Kasten faellt
 * auf und nennt genau, wer was beisteuern muss.
 */
export function OffenerPunkt({ children }: { children: ReactNode }) {
  return (
    <p className="rounded-xl border border-[#b08a4a]/40 bg-[#b08a4a]/10 px-5 py-4 text-sm leading-relaxed text-[#5c4a22]">
      <strong className="font-semibold">Noch offen: </strong>
      {children}
    </p>
  );
}
