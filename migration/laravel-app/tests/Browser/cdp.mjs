// Minimaler Chrome-Treiber ueber das DevTools-Protokoll (CDP).
//
// Ohne zusaetzliche Pakete: Node 22 bringt WebSocket und fetch mit, Chrome
// ist auf dem Rechner installiert. Reicht fuer Navigation, Klicks,
// Eingaben, Auswertung im Seitenkontext, Bildschirmgroesse und das
// Mitschneiden bzw. Sperren von Netzwerkanfragen.
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, rmSync } from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const CANDIDATES = [
    process.env.CHROME_PATH,
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    '/usr/bin/google-chrome',
    '/usr/bin/chromium',
].filter(Boolean);

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

export async function launch({ port = 9333 } = {}) {
    const exe = CANDIDATES.find((p) => existsSync(p));
    if (!exe) throw new Error('Kein Chrome/Edge gefunden (CHROME_PATH setzen).');

    const profile = mkdtempSync(path.join(os.tmpdir(), 'at-browser-'));
    const proc = spawn(exe, [
        '--headless=new', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`,
        '--no-first-run', '--no-default-browser-check', '--disable-extensions', '--disable-gpu',
        '--lang=de-AT', '--allow-file-access-from-files', 'about:blank',
    ], { stdio: 'ignore' });

    let version;
    for (let i = 0; i < 100 && !version; i++) {
        try {
            version = await (await fetch(`http://127.0.0.1:${port}/json/version`)).json();
        } catch {
            await sleep(100);
        }
    }
    if (!version) throw new Error('Chrome antwortet nicht.');

    const browser = await connect(version.webSocketDebuggerUrl);

    return {
        async newPage() {
            const { targetId } = await browser.send('Target.createTarget', { url: 'about:blank' });
            const { sessionId } = await browser.send('Target.attachToTarget', { targetId, flatten: true });
            return makePage(browser, sessionId);
        },
        async close() {
            try { await browser.send('Browser.close'); } catch { /* bereits zu */ }
            proc.kill();
            await sleep(300);
            try { rmSync(profile, { recursive: true, force: true }); } catch { /* gesperrt */ }
        },
    };
}

async function connect(url) {
    const ws = new WebSocket(url);
    await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
    let id = 0;
    const pending = new Map();
    const listeners = new Set();
    ws.onmessage = (event) => {
        const msg = JSON.parse(event.data);
        if (msg.id && pending.has(msg.id)) {
            const { resolve, reject } = pending.get(msg.id);
            pending.delete(msg.id);
            msg.error ? reject(new Error(msg.error.message)) : resolve(msg.result);
        } else if (msg.method) {
            for (const l of listeners) l(msg);
        }
    };
    return {
        send(method, params = {}, sessionId) {
            const msgId = ++id;
            ws.send(JSON.stringify({ id: msgId, method, params, sessionId }));
            // Nie endlos auf Chrome warten: ein haengender Browser ist ein Fehlschlag (22.11.2026).
            return new Promise((resolve, reject) => {
                const timer = setTimeout(() => {
                    pending.delete(msgId);
                    reject(new Error(`Zeitueberschreitung: Chrome antwortet nicht auf ${method}`));
                }, 60000);
                pending.set(msgId, {
                    resolve: (v) => { clearTimeout(timer); resolve(v); },
                    reject: (e) => { clearTimeout(timer); reject(e); },
                });
            });
        },
        on(listener) { listeners.add(listener); },
    };
}

function makePage(browser, sessionId) {
    const send = (method, params) => browser.send(method, params, sessionId);
    const requests = [];
    const errors = [];
    browser.on((msg) => {
        if (msg.sessionId !== sessionId) return;
        if (msg.method === 'Network.requestWillBeSent') requests.push(msg.params.request.url);
        if (msg.method === 'Runtime.exceptionThrown') errors.push(msg.params.exceptionDetails?.exception?.description ?? 'Fehler');
        if (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error') {
            errors.push(msg.params.args.map((a) => a.value ?? a.description).join(' '));
        }
    });

    const page = {
        requests,
        errors,
        send,
        async init({ width = 1280, height = 900, block = [] } = {}) {
            await send('Page.enable');
            await send('Runtime.enable');
            await send('Network.enable');
            if (block.length) await send('Network.setBlockedURLs', { urls: block });
            await page.viewport(width, height);
        },
        async viewport(width, height) {
            await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 768 });
        },
        async goto(url, timeout = 30000) {
            let timer;
            const loaded = new Promise((resolve, reject) => {
                const l = (msg) => { if (msg.sessionId === sessionId && msg.method === 'Page.loadEventFired') resolve(); };
                browser.on(l);
                // Nie endlos warten: ein ausbleibendes load-Ereignis ist ein Fehlschlag.
                timer = setTimeout(() => reject(new Error(`Zeitueberschreitung beim Laden: ${url}`)), timeout);
            });
            await send('Page.navigate', { url });
            await loaded.finally(() => clearTimeout(timer));
            await sleep(150);
        },
        /** Ausdruck im Seitenkontext auswerten (Promises werden abgewartet). */
        async eval(expression) {
            const { result, exceptionDetails } = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
            if (exceptionDetails) throw new Error(`${expression}\n-> ${exceptionDetails.exception?.description ?? exceptionDetails.text}`);
            return result.value;
        },
        async waitFor(expression, timeout = 5000) {
            const end = Date.now() + timeout;
            while (Date.now() < end) {
                if (await page.eval(`Boolean(${expression})`)) return;
                await sleep(50);
            }
            throw new Error(`Zeitueberschreitung: ${expression}`);
        },
        async cookies() {
            return (await send('Network.getCookies')).cookies;
        },
    };
    return page;
}
