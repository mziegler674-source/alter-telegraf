import CardUpload from "@/components/menu-admin/CardUpload";
import { GASSENKARTE } from "@/lib/menu/cards";

// Der Gassenverkauf wird ueber EINE zusammenhaengende PDF gepflegt, nicht
// ueber einzelne Gerichte. Der Editor fuer Einzelgerichte bleibt darunter
// stehen, solange noch keine PDF hinterlegt ist - sonst waere die
// oeffentliche Seite bis zum ersten Upload leer und die bereits erfassten
// Gerichte waeren nicht mehr erreichbar. Geloescht wird davon nichts.
export default function GassenverkaufAdminPage() {
  return (
    <main className="min-h-screen bg-[#f5f1e8] text-[#211f1b]">
      <header className="bg-[#211f1b] text-white">
        <div className="mx-auto flex max-w-4xl items-center justify-between px-6 py-5 lg:px-10">
          <div>
            <p className="text-sm font-semibold tracking-[0.18em]">ALTER TELEGRAF</p>
            <p className="mt-1 text-[10px] uppercase tracking-[0.3em] text-[#c9a96a]">
              Administration
            </p>
          </div>

          <a href="/admin" className="text-sm font-semibold underline underline-offset-4">
            Zurück
          </a>
        </div>
      </header>

      <div className="mx-auto max-w-4xl px-6 py-12 lg:px-10">
        <p className="text-sm font-bold uppercase tracking-[0.3em] text-[#b08a4a]">
          Gassenverkauf
        </p>

        <h1 className="mt-3 font-serif text-4xl">Gassenkarte</h1>

        <p className="mt-4 max-w-2xl text-sm leading-6 text-[#756f64]">
          Die gesamte Karte zum Mitnehmen liegt als eine PDF vor. Hier laden
          Sie sie hoch oder tauschen sie gegen eine neue Fassung – auf der
          Website ist sie danach sofort anklickbar.
        </p>

        <div className="mt-8">
          <CardUpload
            slug={GASSENKARTE.slug}
            publicHref="/restaurant/gassenverkauf"
          />
        </div>

        <section className="mt-16 border-t border-[#211f1b]/10 pt-10">
          <p className="text-sm font-bold uppercase tracking-[0.3em] text-[#b08a4a]">
            Zusätzlich
          </p>

          <h2 className="mt-3 font-serif text-2xl">Einzelne Gerichte</h2>

          <p className="mt-3 max-w-2xl text-sm leading-6 text-[#756f64]">
            Diese Liste stammt aus der Zeit vor der Gassenkarte. Sobald oben
            eine PDF hinterlegt ist, zeigt die Website die PDF und nicht mehr
            diese Liste. Die Einträge bleiben erhalten und werden nicht
            gelöscht.
          </p>

          <a
            href="/admin/gassenverkauf/gerichte"
            className="mt-5 inline-flex min-h-[44px] items-center rounded-full border border-[#211f1b]/20 px-6 py-3 text-sm font-bold transition hover:border-[#211f1b]/50"
          >
            Einzelne Gerichte bearbeiten →
          </a>
        </section>

      </div>
    </main>
  );
}
