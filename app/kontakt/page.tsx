import type { Metadata } from "next";
import Link from "next/link";

import LegalShell, { LegalSection } from "@/components/LegalShell";
import {
  ANSCHRIFT,
  BETRIEB,
  KONTAKT,
  MEDIENINHABER,
  ZEITEN,
} from "@/lib/site";

export const metadata: Metadata = {
  title: "Kontakt",
  description:
    "Anschrift, Telefonnummer, E-Mail und Öffnungszeiten von Hotel und Restaurant Alter Telegraf · Hendl-Eck in Graz.",
  alternates: { canonical: "/kontakt" },
};

export default function KontaktPage() {
  return (
    <LegalShell
      titel="Kontakt"
      einleitung={
        <p>
          Am schnellsten erreichen Sie uns telefonisch. Für Zimmerbuchungen und
          Tischreservierungen gibt es außerdem die Formulare auf dieser
          Website.
        </p>
      }
    >
      <LegalSection titel="So erreichen Sie uns">
        <dl>
          <dt>Telefon</dt>
          <dd>
            <a href={`tel:${KONTAKT.telefonRoh}`}>{KONTAKT.telefon}</a>
          </dd>

          <dt>E-Mail</dt>
          <dd>
            <a href={`mailto:${KONTAKT.email}`}>{KONTAKT.email}</a>
          </dd>

          <dt>Fax</dt>
          <dd>{KONTAKT.fax}</dd>

          <dt>Anschrift</dt>
          <dd>
            {BETRIEB.name} · {BETRIEB.zusatz}
            <br />
            {ANSCHRIFT.strasse}
            <br />
            {ANSCHRIFT.plz} {ANSCHRIFT.stadt}
            <br />
            {ANSCHRIFT.land}
          </dd>
        </dl>
      </LegalSection>

      <LegalSection titel="Zeiten">
        <dl>
          <dt>Rezeption</dt>
          <dd>{ZEITEN.rezeption}</dd>

          <dt>Restaurant</dt>
          <dd>
            {ZEITEN.restaurant}
            <br />
            {ZEITEN.ruhetag}
          </dd>
        </dl>
      </LegalSection>

      <LegalSection titel="Zimmer und Tisch">
        <ul>
          <li>
            <Link href="/hotel/buchen">Zimmer online buchen</Link> – mit
            Preisübersicht und sofortiger Bestätigung.
          </li>
          <li>
            <Link href="/restaurant#reservieren">Tisch reservieren</Link> – wir
            bestätigen Ihre Anfrage persönlich.
          </li>
          <li>
            <Link href="/restaurant/gassenverkauf">Gassenverkauf</Link> – zum
            Mitnehmen.
          </li>
        </ul>
      </LegalSection>

      <LegalSection titel="Beschwerden">
        <p>
          Wenn etwas nicht gestimmt hat, sagen Sie es uns bitte direkt – am
          besten telefonisch oder per E-Mail. Verantwortlich ist{" "}
          {MEDIENINHABER.firma}; die vollständigen Angaben stehen im{" "}
          <Link href="/impressum">Impressum</Link>.
        </p>
      </LegalSection>
    </LegalShell>
  );
}
