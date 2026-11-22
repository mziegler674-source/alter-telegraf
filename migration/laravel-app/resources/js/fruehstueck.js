// Slideshow und Vollbild-Galerie der Fruehstuecksseite - Verhalten wie
// components/FruehstueckGalerie.tsx der Quelle:
//   - Wechsel alle 7 s, anhaltbar; bei "weniger Bewegung" (Betriebssystem)
//     gar kein automatischer Wechsel, solange der Gast nichts entscheidet
//   - Pfeiltasten blaettern, Wischen ab 50 px, Escape schliesst das Vollbild
//   - Vollbild: Fokus bleibt im Dialog, kehrt beim Schliessen zurueck,
//     die Seite dahinter scrollt nicht mit
const WECHSEL_MS = 7000;
const WISCH_SCHWELLE = 50;
const WENIGER_BEWEGUNG = '(prefers-reduced-motion: reduce)';

export function fruehstueckSlideshow(count) {
    return {
        index: 0,
        count,
        vomGast: null,
        wenigerBewegung: false,
        uhr: null,
        wischStart: null,
        init() {
            const abfrage = window.matchMedia(WENIGER_BEWEGUNG);
            this.wenigerBewegung = abfrage.matches;
            abfrage.addEventListener('change', () => { this.wenigerBewegung = abfrage.matches; this.planen(); });
            this.planen();
        },
        get laeuft() { return this.vomGast ?? !this.wenigerBewegung; },
        planen() {
            window.clearInterval(this.uhr);
            if (this.laeuft) this.uhr = window.setInterval(() => this.weiter(1), WECHSEL_MS);
        },
        anhalten() { this.vomGast = false; this.planen(); },
        umschalten() { this.vomGast = !this.laeuft; this.planen(); },
        weiter(richtung) { this.index = (this.index + richtung + this.count) % this.count; },
        zeige(nr) { this.anhalten(); this.index = nr; },
        taste(event) {
            if (event.key === 'ArrowLeft') { event.preventDefault(); this.anhalten(); this.weiter(-1); }
            if (event.key === 'ArrowRight') { event.preventDefault(); this.anhalten(); this.weiter(1); }
        },
        wischAnfang(event) { this.wischStart = event.touches[0].clientX; },
        wischEnde(event) {
            if (this.wischStart === null) return;
            const strecke = event.changedTouches[0].clientX - this.wischStart;
            this.wischStart = null;
            if (Math.abs(strecke) < WISCH_SCHWELLE) return;
            this.anhalten();
            this.weiter(strecke < 0 ? 1 : -1);
        },
    };
}

export function fruehstueckGalerie(count) {
    return {
        offen: null,
        count,
        ausloeser: null,
        vorherOverflow: '',
        wischStart: null,
        oeffnen(nr, event) {
            this.ausloeser = event.currentTarget;
            this.offen = nr;
            this.vorherOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            this.$nextTick(() => this.$refs.schliessen?.focus());
        },
        schliessen() {
            this.offen = null;
            document.body.style.overflow = this.vorherOverflow;
            this.ausloeser?.focus();
        },
        weiter(richtung) { this.offen = (this.offen + richtung + this.count) % this.count; },
        taste(event) {
            if (this.offen === null) return;
            if (event.key === 'Escape') { event.preventDefault(); this.schliessen(); return; }
            if (event.key === 'ArrowLeft') { event.preventDefault(); this.weiter(-1); return; }
            if (event.key === 'ArrowRight') { event.preventDefault(); this.weiter(1); return; }
            if (event.key === 'Tab') {
                const ziele = this.$refs.rahmen?.querySelectorAll('button');
                if (!ziele || ziele.length === 0) return;
                const erstes = ziele[0];
                const letztes = ziele[ziele.length - 1];
                if (event.shiftKey && document.activeElement === erstes) { event.preventDefault(); letztes.focus(); }
                else if (!event.shiftKey && document.activeElement === letztes) { event.preventDefault(); erstes.focus(); }
            }
        },
        wischAnfang(event) { this.wischStart = event.touches[0].clientX; },
        wischEnde(event) {
            if (this.wischStart === null) return;
            const strecke = event.changedTouches[0].clientX - this.wischStart;
            this.wischStart = null;
            if (Math.abs(strecke) >= WISCH_SCHWELLE) this.weiter(strecke < 0 ? 1 : -1);
        },
    };
}
