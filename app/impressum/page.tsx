import type { Metadata } from "next";
import Link from "next/link";

import LegalShell, { LegalSection, OffenerPunkt } from "@/components/LegalShell";
import {
  ANSCHRIFT,
  KONTAKT,
  MEDIENINHABER,
  QUELLEN,
  STELLEN,
} from "@/lib/site";

export const metadata: Metadata = {
  title: "Impressum",
  description:
    "Impressum und Offenlegung nach § 5 ECG und § 25 Mediengesetz für Alter Telegraf · Hendl-Eck in Graz.",
  alternates: { canonical: "/impressum" },
  robots: { index: true, follow: true },
};

export default function ImpressumPage() {
  return (
    <LegalShell
      titel="Impressum"
      einleitung={
        <p>
          Angaben nach § 5 E-Commerce-Gesetz, § 14 Unternehmensgesetzbuch und
          § 25 Mediengesetz.
        </p>
      }
    >
      <LegalSection titel="Medieninhaber und Betreiber">
        <dl>
          <dt>Unternehmen</dt>
          <dd>{MEDIENINHABER.firma}</dd>

          <dt>Rechtsform</dt>
          <dd>{MEDIENINHABER.rechtsform}</dd>

          <dt>Inhaber</dt>
          <dd>{MEDIENINHABER.inhaber}</dd>

          <dt>Anschrift</dt>
          <dd>
            {ANSCHRIFT.strasse}
            <br />
            {ANSCHRIFT.plz} {ANSCHRIFT.stadt}
            <br />
            {ANSCHRIFT.land}
          </dd>

          <dt>Firmenbuchnummer</dt>
          <dd>{MEDIENINHABER.firmenbuch}</dd>

          <dt>Umsatzsteuer-Identifikationsnummer</dt>
          <dd>{MEDIENINHABER.uid}</dd>

          <dt>Unternehmensgegenstand</dt>
          <dd>Hotel und Gastronomie</dd>
        </dl>
      </LegalSection>

      <LegalSection titel="Kontakt">
        <dl>
          <dt>Telefon</dt>
          <dd>
            <a href={`tel:${KONTAKT.telefonRoh}`}>{KONTAKT.telefon}</a>
          </dd>

          <dt>Fax</dt>
          <dd>{KONTAKT.fax}</dd>

          <dt>E-Mail</dt>
          <dd>
            <a href={`mailto:${KONTAKT.email}`}>{KONTAKT.email}</a>
          </dd>
        </dl>

        <p>
          Weitere Wege und die Zeiten, zu denen die Rezeption besetzt ist,
          stehen auf der <Link href="/kontakt">Kontaktseite</Link>.
        </p>
      </LegalSection>

      <LegalSection titel="Offenlegung nach § 25 Mediengesetz">
        <p>
          Medieninhaber dieser Website ist {MEDIENINHABER.firma} mit Sitz in{" "}
          {ANSCHRIFT.plz} {ANSCHRIFT.stadt}. Gegenstand der Website ist die
          Darstellung des eigenen Hotel- und Gastronomiebetriebs sowie die
          Entgegennahme von Zimmerbuchungen und Tischreservierungen. Die
          Website verfolgt keine darüber hinausgehende grundlegende Richtung.
        </p>
      </LegalSection>

      <LegalSection titel="Streitbeilegung">
        <p>
          Verbraucherinnen und Verbraucher können Beschwerden zunächst direkt
          an uns richten. Wir bemühen uns, jede Beschwerde unmittelbar zu
          klären.
        </p>

        <p>
          Für außergerichtliche Streitbeilegung bei Verträgen, die über diese
          Website geschlossen wurden, steht in Österreich die{" "}
          <a
            href={STELLEN.onlineStreitbeilegung.web}
            rel="noreferrer noopener"
            target="_blank"
          >
            {STELLEN.onlineStreitbeilegung.name}
          </a>{" "}
          zur Verfügung. Eine Verpflichtung zur Teilnahme an einem solchen
          Verfahren besteht für uns nicht.
        </p>
      </LegalSection>

      <LegalSection titel="Haftung für Verweise">
        <p>
          Diese Website verweist an einzelnen Stellen auf Seiten Dritter,
          etwa auf die Lieferdienste und auf die{" "}
          <a href={QUELLEN.website} rel="noreferrer noopener" target="_blank">
            frühere Website des Betriebs
          </a>
          . Für deren Inhalte sind ausschließlich die jeweiligen Anbieter
          verantwortlich.
        </p>
      </LegalSection>

      <LegalSection titel="Angaben, die noch zu ergänzen sind">
        <OffenerPunkt>
          Firmenbuchgericht, zuständige Gewerbebehörde und die Zugehörigkeit
          zur Wirtschaftskammer sind im bestehenden Impressum des Betriebs
          nicht genannt und werden hier daher nicht behauptet. § 5 ECG verlangt
          die Nennung der Aufsichtsbehörde und der Kammer; beides ist vom
          Betreiber beizubringen, bevor die Seite veröffentlicht wird.
        </OffenerPunkt>

        <OffenerPunkt>
          Die Firmenbuchnummer ist durch eine Wirtschafts-Auskunft zur
          Anschrift belegt, nicht durch einen Firmenbuchauszug. Der Betreiber
          sollte sie anhand des Auszugs bestätigen.
        </OffenerPunkt>
      </LegalSection>
    </LegalShell>
  );
}
