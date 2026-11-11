import type { Metadata } from "next";
import Link from "next/link";

import LegalShell, { LegalSection, OffenerPunkt } from "@/components/LegalShell";
import { describePolicy, freeUntilDaysBefore } from "@/lib/hotel/cancellation";
import { CITY_TAX_LABEL, CITY_TAX_RATES } from "@/lib/hotel/city-tax";
import { KONTAKT, QUELLEN } from "@/lib/site";
import { db } from "@/prisma/db";

export const metadata: Metadata = {
  title: "Stornobedingungen",
  description:
    "Fristen und Gebühren bei Stornierung oder Nichtanreise einer Zimmerbuchung im Alter Telegraf in Graz.",
  alternates: { canonical: "/stornobedingungen" },
};

// Die Bedingungen stehen in der Betriebsdatenbank und werden im Admin
// gepflegt. Diese Seite liest sie bei jedem Aufruf - sie kann deshalb nicht
// etwas anderes behaupten als die Buchungsstrecke anwendet.
export const dynamic = "force-dynamic";

type AngezeigteRichtlinie = {
  name: string;
  beschreibung: string | null;
  zeilen: string[];
  freieTage: number | null;
  tarife: string[];
};

async function ladeRichtlinien(): Promise<AngezeigteRichtlinie[]> {
  const plaene = await db.orm.hotel.RatePlan
    .where({ active: true })
    .select("id", "name", "cancellationPolicyId")
    .orderBy((p) => p.id.asc())
    .all();

  const richtlinien = await db.orm.hotel.CancellationPolicy
    .where({ active: true })
    .include("rules", (r) =>
      r.select("appliesFromDaysBefore", "basis", "feePercent", "feeAmount")
    )
    .select("id", "name", "description", "noShowFeePercent")
    .orderBy((p) => p.id.asc())
    .all();

  return richtlinien
    .map((richtlinie) => {
      const tarife = plaene
        .filter((plan) => plan.cancellationPolicyId === richtlinie.id)
        .map((plan) => plan.name);

      const regeln = richtlinie.rules.map((r) => ({
        appliesFromDaysBefore: r.appliesFromDaysBefore,
        basis: r.basis,
        feePercent: r.feePercent === null ? null : String(r.feePercent),
        feeAmount: r.feeAmount === null ? null : String(r.feeAmount),
      }));

      return {
        name: richtlinie.name,
        beschreibung: richtlinie.description,
        zeilen: describePolicy({
          code: String(richtlinie.id),
          name: richtlinie.name,
          description: richtlinie.description,
          rules: regeln,
          noShowFeePercent:
            richtlinie.noShowFeePercent === null
              ? null
              : String(richtlinie.noShowFeePercent),
        }),
        freieTage: freeUntilDaysBefore(regeln),
        tarife,
      };
    })
    // Eine Richtlinie, die an keinem aktiven Tarif haengt, betrifft keinen
    // Gast - sie gehoert nicht auf eine oeffentliche Seite.
    .filter((r) => r.tarife.length > 0);
}

export default async function StornoPage() {
  const richtlinien = await ladeRichtlinien();
  const abgabeHeute = CITY_TAX_RATES[0]?.amount;
  const abgabeSpaeter = CITY_TAX_RATES[CITY_TAX_RATES.length - 1];

  return (
    <LegalShell
      titel="Stornobedingungen"
      einleitung={
        <p>
          Was eine Stornierung oder eine Nichtanreise kostet, hängt davon ab,
          wie lange sie vor dem Anreisetag erfolgt. Die folgenden Fristen
          gelten für Zimmerbuchungen über diese Website.
        </p>
      }
    >
      {richtlinien.length === 0 ? (
        <LegalSection titel="Derzeit keine Bedingungen hinterlegt">
          <p>
            Für die aktuell angebotenen Zimmer ist keine Stornierungsregel
            hinterlegt. Bitte erfragen Sie die Bedingungen vor einer Buchung
            unter <a href={`tel:${KONTAKT.telefonRoh}`}>{KONTAKT.telefon}</a>{" "}
            oder <a href={`mailto:${KONTAKT.email}`}>{KONTAKT.email}</a>.
          </p>
        </LegalSection>
      ) : (
        richtlinien.map((richtlinie) => (
          <LegalSection key={richtlinie.name} titel={richtlinie.name}>
            {richtlinie.beschreibung && <p>{richtlinie.beschreibung}</p>}

            <ul>
              {richtlinie.zeilen.map((zeile) => (
                <li key={zeile}>{zeile}</li>
              ))}
            </ul>

            <p className="text-sm text-[#756f64]">
              Gilt für: {richtlinie.tarife.join(", ")}.
            </p>
          </LegalSection>
        ))
      )}

      <LegalSection titel="Was im Buchungsvorgang passiert">
        <p>
          Die für Ihre Buchung geltenden Fristen stehen im letzten Schritt der
          Buchungsstrecke noch einmal vollständig auf dem Bildschirm, zusammen
          mit dem konkreten Datum, bis zu dem eine kostenfreie Stornierung
          möglich ist. Mit dem Absenden bestätigen Sie genau diesen Stand. Er
          wird zur Buchung gespeichert und gilt für diese Buchung unverändert
          weiter, auch wenn wir die Bedingungen später ändern.
        </p>

        {richtlinien.some((r) => r.freieTage !== null) && (
          <p>
            Eine Stornierung richten Sie bitte schriftlich an{" "}
            <a href={`mailto:${KONTAKT.email}`}>{KONTAKT.email}</a> oder
            telefonisch an <a href={`tel:${KONTAKT.telefonRoh}`}>{KONTAKT.telefon}</a>
            . Maßgeblich ist der Zeitpunkt, zu dem Ihre Erklärung bei uns
            eingeht.
          </p>
        )}
      </LegalSection>

      <LegalSection titel="Nichtanreise">
        <p>
          Erscheinen Sie ohne Stornierung nicht, berechnen wir den oben für die
          Nichtanreise genannten Anteil. Wenn Sie später als geplant anreisen,
          sagen Sie uns das bitte vorher – dann bleibt das Zimmer für Sie
          reserviert.
        </p>
      </LegalSection>

      <LegalSection titel={CITY_TAX_LABEL}>
        <p>
          Die {CITY_TAX_LABEL} ist eine Abgabe, die wir im Auftrag der Stadt
          einheben. Sie beträgt derzeit {abgabeHeute} € je Person und Nacht und
          wird pro erwachsenem Gast gerechnet.
        </p>

        {abgabeSpaeter && abgabeSpaeter.amount !== abgabeHeute && (
          <p>
            Für Nächte ab dem{" "}
            {new Date(abgabeSpaeter.from).toLocaleDateString("de-AT", {
              day: "numeric",
              month: "long",
              year: "numeric",
            })}{" "}
            beträgt sie {abgabeSpaeter.amount} € je Person und Nacht. Die
            Buchungsstrecke rechnet jede Nacht mit dem Satz, der für diese
            Nacht gilt, und weist die Abgabe getrennt aus.
          </p>
        )}

        <p>
          Bei einer Stornierung entfällt die Abgabe für die nicht in Anspruch
          genommenen Nächte.
        </p>
      </LegalSection>

      <LegalSection titel="Allgemeine Geschäftsbedingungen">
        <p>
          Ergänzend gelten die{" "}
          <Link href="/agb">Allgemeinen Geschäftsbedingungen</Link> für die
          Hotellerie in der vom Betrieb veröffentlichten Fassung. Bei
          Abweichungen gehen die oben genannten, Ihnen im Buchungsvorgang
          angezeigten Fristen vor, weil sie für Ihre Buchung ausdrücklich
          vereinbart wurden.
        </p>

        <p>
          Die vollständigen Bedingungen stehen als{" "}
          <a href={QUELLEN.agbPdf} rel="noreferrer noopener" target="_blank">
            PDF in deutscher Sprache
          </a>{" "}
          und als{" "}
          <a
            href={QUELLEN.agbPdfEnglisch}
            rel="noreferrer noopener"
            target="_blank"
          >
            englische Fassung
          </a>{" "}
          zur Verfügung.
        </p>

        <OffenerPunkt>
          Die hier angezeigten Fristen stammen aus der Betriebsdatenbank und
          weichen von der Staffelung der veröffentlichten AGBH 2006 ab. Welche
          Staffelung künftig gelten soll, ist eine Entscheidung des Betriebs
          und sollte vor der Veröffentlichung geklärt werden.
        </OffenerPunkt>
      </LegalSection>
    </LegalShell>
  );
}
