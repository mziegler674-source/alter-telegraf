import Link from "next/link";

import { DeliveryButtons } from "@/components/DeliveryLinks";
import { ANSCHRIFT, BETRIEB, KONTAKT, RECHTLICHES, SEITEN, ZEITEN } from "@/lib/site";

/**
 * Die rechtlichen Verweise als eine Zeile.
 *
 * Gedacht fuer die bereits gestalteten Fussbereiche der Start- und der
 * Restaurantseite: dort soll nur die fehlende Zeile dazukommen, nicht ein
 * zweiter Fussbereich. Die Liste kommt aus lib/site.ts, damit eine neue
 * rechtliche Seite ueberall gleichzeitig auftaucht.
 */
export function LegalLinks({
  className = "",
  tone = "dunkel",
}: {
  className?: string;
  /** "dunkel" = heller Text auf dunklem Grund, "hell" = umgekehrt. */
  tone?: "dunkel" | "hell";
}) {
  // Beide Richtungen sind gegen ihren Grund geprueft: #d8c39a auf #211f1b
  // erreicht 9.1:1, #315c45 auf #f5f1e8 erreicht 6.8:1.
  const farbe =
    tone === "dunkel" ? "hover:text-[#d8c39a]" : "text-[#756f64] hover:text-[#315c45]";

  return (
    <nav aria-label="Rechtliche Hinweise" className={className}>
      <ul className="flex flex-wrap gap-x-6 gap-y-2 text-xs uppercase tracking-[0.15em]">
        {RECHTLICHES.map((seite) => (
          <li key={seite.href}>
            <Link
              href={seite.href}
              className={`underline-offset-4 transition hover:underline ${farbe}`}
            >
              {seite.titel}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}

/**
 * Der vollstaendige Fussbereich.
 *
 * Fuer Seiten, die bisher keinen hatten - die Zimmerseite, die
 * Buchungsstrecke, die Speisekarte und die rechtlichen Seiten selbst. Auf
 * Start- und Restaurantseite bleibt der eigens gestaltete Fussbereich
 * stehen; dort kommt nur `LegalLinks` dazu.
 */
export default function SiteFooter({
  lieferdienste = false,
}: {
  /** Die Bestellknoepfe gehoeren nur auf Seiten mit Restaurantbezug. */
  lieferdienste?: boolean;
}) {
  return (
    <footer className="mt-auto bg-[#211f1b] px-5 py-14 text-white sm:px-8 lg:px-10">
      <div className="mx-auto max-w-7xl">
        <div className="grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <p className="text-lg font-semibold tracking-[0.18em]">
              {BETRIEB.name.toUpperCase()}
            </p>

            <p className="mt-2 text-[10px] uppercase tracking-[0.35em] text-[#c9a96a]">
              {BETRIEB.zusatz} · {BETRIEB.ort}
            </p>
          </div>

          <div>
            <h2 className="text-sm font-semibold uppercase tracking-wider text-white/50">
              Adresse
            </h2>

            <p className="mt-3 text-white/80">
              {ANSCHRIFT.strasse}
              <br />
              {ANSCHRIFT.plz} {ANSCHRIFT.stadt}
            </p>
          </div>

          <div>
            <h2 className="text-sm font-semibold uppercase tracking-wider text-white/50">
              Kontakt
            </h2>

            <a
              href={`tel:${KONTAKT.telefonRoh}`}
              className="mt-3 block text-white/80 transition hover:text-[#c9a96a]"
            >
              {KONTAKT.telefon}
            </a>

            <a
              href={`mailto:${KONTAKT.email}`}
              className="mt-1 block break-all text-white/80 transition hover:text-[#c9a96a]"
            >
              {KONTAKT.email}
            </a>
          </div>

          <div>
            <h2 className="text-sm font-semibold uppercase tracking-wider text-white/50">
              Rezeption
            </h2>

            <p className="mt-3 text-white/80">{ZEITEN.rezeption}</p>

            <p className="mt-1 text-sm text-white/50">{ZEITEN.ruhetag}</p>
          </div>
        </div>

        {lieferdienste && (
          <div className="mt-12 border-t border-white/10 pt-8">
            <h2 className="text-sm font-semibold uppercase tracking-wider text-white/50">
              Online bestellen
            </h2>

            <div className="mt-4">
              <DeliveryButtons />
            </div>
          </div>
        )}

        {/*
          Wegweiser zurueck in die Website. Der Fussbereich kannte bisher
          nur die rechtlichen Seiten; wer unten angekommen war, musste nach
          oben scrollen, um ueberhaupt weiterzukommen.
        */}
        <nav aria-label="Seiten" className="mt-12 border-t border-white/10 pt-8">
          <ul className="flex flex-wrap gap-x-6 gap-y-3 text-sm">
            {SEITEN.map((seite) => (
              <li key={seite.href}>
                <Link
                  href={seite.href}
                  className="text-white/70 underline-offset-4 transition hover:text-[#c9a96a] hover:underline"
                >
                  {seite.titel}
                </Link>
              </li>
            ))}
          </ul>
        </nav>

        <div className="mt-10 flex flex-col gap-5 border-t border-white/10 pt-6 text-white/45 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-sm">
            © {new Date().getFullYear()} {BETRIEB.langName}
          </p>

          <LegalLinks />
        </div>
      </div>
    </footer>
  );
}
