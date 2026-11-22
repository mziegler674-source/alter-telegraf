// Wird in beide Seiten (A und Laravel) eingespielt. Liefert, was ein Gast
// sieht: Text wie innerText, Klassen und Zustand jedes SICHTBAREN Elements.
// Klassen je Element sortiert - die Reihenfolge im Attribut wirkt nicht.
// Offene fetch-Anfragen zaehlen, damit der Test auf das Ende wartet.
if (!window.__pending) {
    window.__pending = 0;
    const original = window.fetch;
    window.fetch = (...args) => {
        window.__pending++;
        return original(...args).finally(() => { window.__pending--; });
    };
}

window.__snap = (root) => {
    const items = [];
    const walk = (el) => {
        for (const child of el.children) {
            const tag = child.tagName.toLowerCase();
            if (tag === 'template' || tag === 'script' || getComputedStyle(child).display === 'none') continue;
            const cls = [...child.classList].sort().join(' ');
            let line = cls ? `${tag}.${cls}` : tag;
            if (child.disabled) line += ' [disabled]';
            if ('value' in child && (tag === 'input' || tag === 'textarea')) line += ` [value=${child.value}]`;
            if (child.getAttribute('style') && child.style.width) line += ` [width=${child.style.width}]`;
            if (tag === 'a') line += ` [href=${child.getAttribute('href')}]`;
            if (tag === 'input') line += ` [type=${child.type} placeholder=${child.placeholder} autocomplete=${child.autocomplete} inputmode=${child.inputMode}]`;
            if (tag === 'input' && (child.type === 'checkbox' || child.type === 'radio')) line += child.checked ? ' [checked]' : '';
            if (tag === 'select') line += ` [value=${child.value}]`;
            if (tag === 'details') line += child.open ? ' [open]' : '';
            for (const a of ['role', 'aria-invalid', 'aria-describedby', 'aria-label', 'id', 'for', 'min', 'maxlength']) {
                if (child.hasAttribute(a) && child.getAttribute(a) !== '') line += ` [${a}=${child.getAttribute(a)}]`;
            }
            items.push(line);
            walk(child);
        }
    };
    walk(root);
    return { text: root.innerText.replace(/[ \t]+\n/g, '\n').trim(), elements: items };
};

// Aktionen mit denselben Mitteln auf beiden Seiten.
window.__act = {
    clickText(root, text, nth = 0) {
        const hits = [...root.querySelectorAll('button')].filter((b) => b.innerText.trim() === text && getComputedStyle(b).display !== 'none');
        if (!hits[nth]) throw new Error(`Kein Knopf "${text}" (#${nth})`);
        hits[nth].click();
    },
    clickLabel(root, label) {
        const b = root.querySelector(`button[aria-label="${label}"]`);
        if (!b) throw new Error(`Kein Knopf mit aria-label "${label}"`);
        b.click();
    },
    clickDate(root, nth) {
        const buttons = [...root.querySelectorAll('.grid button')].filter((b) => !b.disabled);
        buttons[nth].click();
    },
    clickClosedDate(root) {
        const b = [...root.querySelectorAll('.grid button')].find((x) => x.disabled);
        if (b) b.click();
        return Boolean(b);
    },
    /** Wert setzen wie eine Eingabe (React und Alpine hoeren auf input/change). */
    set(el, value) {
        const proto = el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : el.tagName === 'SELECT' ? HTMLSelectElement.prototype : HTMLInputElement.prototype;
        Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, value);
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    },
    blur(el) {
        el.dispatchEvent(new FocusEvent('blur'));
        el.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
    },
    clickIn(root, selector, nth = 0) {
        const el = root.querySelectorAll(selector)[nth];
        if (!el) throw new Error(`Nicht gefunden: ${selector} #${nth}`);
        el.click();
    },
    type(root, placeholder, value) {
        const el = root.querySelector(`[placeholder="${placeholder}"]`);
        if (!el) throw new Error(`Kein Feld "${placeholder}"`);
        const proto = el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
        Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, value);
        el.dispatchEvent(new Event('input', { bubbles: true }));
    },
};
