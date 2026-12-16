/**
 * RT-18 Automated Real-Browser E2E Test (Zero external npm dependencies)
 * Uses Node.js + Chrome DevTools Protocol over headless Chrome/Edge:
 * 1. Logs in and opens /quotations
 * 2. Clicks "+ Buat Penawaran", fills client + 1 item, saves to DB
 * 3. Opens Edit on saved quotation, updates client + item price, saves to DB
 * 4. Reloads /quotations from server and verifies DB persistence
 * 5. Asserts 0 uncaught JS exceptions and 0 console.error messages
 */
import net from 'node:net';
import crypto from 'node:crypto';
import fs from 'node:fs';
import { spawn } from 'node:child_process';

const BASE_URL = process.env.APP_TEST_URL || 'http://127.0.0.1:8199';
const LOGIN_EMAIL = process.env.TEST_EMAIL || 'penapict@gmail.com';
const LOGIN_PASS = process.env.TEST_PASS || 'Penapict2026!';
const CDP_PORT = Number(process.env.CDP_PORT || 9229);

function findBrowser() {
    const candidates = [
        'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
        'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
        process.env.CHROME_PATH,
    ].filter(Boolean);
    for (const p of candidates) {
        if (fs.existsSync(p)) return p;
    }
    throw new Error('Chrome/Edge executable not found');
}

class MinimalCdpClient {
    constructor(wsUrl) {
        this.wsUrl = new URL(wsUrl);
        this.id = 0;
        this.pending = new Map();
        this.listeners = [];
        this.buffer = Buffer.alloc(0);
    }

    async connect() {
        await new Promise((resolve, reject) => {
            const key = crypto.randomBytes(16).toString('base64');
            this.socket = net.connect(Number(this.wsUrl.port), this.wsUrl.hostname, () => {
                const req = [
                    `GET ${this.wsUrl.pathname}${this.wsUrl.search} HTTP/1.1`,
                    `Host: ${this.wsUrl.host}`,
                    'Upgrade: websocket',
                    'Connection: Upgrade',
                    `Sec-WebSocket-Key: ${key}`,
                    'Sec-WebSocket-Version: 13',
                    '\r\n',
                ].join('\r\n');
                this.socket.write(req);
            });
            let upgraded = false;
            this.socket.on('error', reject);
            this.socket.on('data', (chunk) => {
                this.buffer = Buffer.concat([this.buffer, chunk]);
                if (!upgraded) {
                    const idx = this.buffer.indexOf('\r\n\r\n');
                    if (idx === -1) return;
                    upgraded = true;
                    this.buffer = this.buffer.subarray(idx + 4);
                    resolve();
                }
                this._drainFrames();
            });
        });
    }

    _drainFrames() {
        while (this.buffer.length >= 2) {
            const b1 = this.buffer[0];
            const b2 = this.buffer[1];
            const opcode = b1 & 0x0f;
            let len = b2 & 0x7f;
            let offset = 2;
            if (len === 126) {
                if (this.buffer.length < 4) return;
                len = this.buffer.readUInt16BE(2);
                offset = 4;
            } else if (len === 127) {
                if (this.buffer.length < 10) return;
                len = Number(this.buffer.readBigUInt64BE(2));
                offset = 10;
            }
            if (this.buffer.length < offset + len) return;
            const payload = this.buffer.subarray(offset, offset + len);
            this.buffer = this.buffer.subarray(offset + len);
            if (opcode === 0x8) {
                this.socket.end();
                return;
            }
            if (opcode === 0x1 || opcode === 0x0) {
                const msg = JSON.parse(payload.toString('utf8'));
                if (msg.id && this.pending.has(msg.id)) {
                    const { resolve, reject } = this.pending.get(msg.id);
                    this.pending.delete(msg.id);
                    if (msg.error) reject(new Error(JSON.stringify(msg.error)));
                    else resolve(msg.result);
                } else if (msg.method) {
                    for (const fn of this.listeners) fn(msg);
                }
            }
        }
    }

    send(method, params = {}) {
        const id = ++this.id;
        const json = JSON.stringify({ id, method, params });
        const payload = Buffer.from(json, 'utf8');
        const mask = crypto.randomBytes(4);
        let header;
        if (payload.length < 126) {
            header = Buffer.alloc(6);
            header[0] = 0x81;
            header[1] = 0x80 | payload.length;
            mask.copy(header, 2);
        } else if (payload.length < 65536) {
            header = Buffer.alloc(8);
            header[0] = 0x81;
            header[1] = 0x80 | 126;
            header.writeUInt16BE(payload.length, 2);
            mask.copy(header, 4);
        } else {
            header = Buffer.alloc(14);
            header[0] = 0x81;
            header[1] = 0x80 | 127;
            header.writeBigUInt64BE(BigInt(payload.length), 2);
            mask.copy(header, 10);
        }
        const masked = Buffer.alloc(payload.length);
        for (let i = 0; i < payload.length; i++) {
            masked[i] = payload[i] ^ mask[i % 4];
        }
        this.socket.write(Buffer.concat([header, masked]));
        return new Promise((resolve, reject) => {
            this.pending.set(id, { resolve, reject });
        });
    }

    onEvent(fn) {
        this.listeners.push(fn);
    }

    async eval(expression) {
        const res = await this.send('Runtime.evaluate', {
            expression: `(async () => { ${expression} })()`,
            awaitPromise: true,
            returnByValue: true,
        });
        if (res.exceptionDetails) {
            throw new Error('Browser eval exception: ' + JSON.stringify(res.exceptionDetails));
        }
        return res.result ? res.result.value : undefined;
    }

    close() {
        try { this.socket.destroy(); } catch {}
    }
}

async function waitForJson(url, retries = 30) {
    for (let i = 0; i < retries; i++) {
        try {
            const r = await fetch(url);
            if (r.ok) return await r.json();
        } catch {}
        await new Promise(r => setTimeout(r, 250));
    }
    throw new Error('Timed out waiting for ' + url);
}

async function run() {
    const browserPath = findBrowser();
    const userDataDir = fs.mkdtempSync(process.env.TEMP + '\\penapict-cdp-');
    const browser = spawn(browserPath, [
        '--headless=new',
        '--disable-gpu',
        '--no-sandbox',
        `--remote-debugging-port=${CDP_PORT}`,
        `--user-data-dir=${userDataDir}`,
        'about:blank',
    ], { stdio: 'ignore' });

    let cdp;
    try {
        const targets = await waitForJson(`http://127.0.0.1:${CDP_PORT}/json/list`);
        const pageTarget = targets.find(t => t.type === 'page') || targets[0];
        if (!pageTarget?.webSocketDebuggerUrl) {
            throw new Error('No CDP page target found');
        }

        cdp = new MinimalCdpClient(pageTarget.webSocketDebuggerUrl);
        await cdp.connect();
        await cdp.send('Page.enable');
        await cdp.send('Runtime.enable');

        const pageErrors = [];
        const consoleErrors = [];
        cdp.onEvent((msg) => {
            if (msg.method === 'Runtime.exceptionThrown') {
                const desc = msg.params?.exceptionDetails?.exception?.description || msg.params?.exceptionDetails?.text || 'Unknown JS exception';
                pageErrors.push(desc);
            }
            if (msg.method === 'Runtime.consoleAPICalled' && msg.params?.type === 'error') {
                const args = (msg.params.args || []).map(a => a.value || a.description || '').join(' ');
                consoleErrors.push(args);
            }
        });

        const navigate = async (url) => {
            await cdp.send('Page.navigate', { url });
            for (let i = 0; i < 40; i++) {
                const ready = await cdp.eval(`return document.readyState;`);
                if (ready === 'complete') break;
                await new Promise(r => setTimeout(r, 150));
            }
            await new Promise(r => setTimeout(r, 400));
        };

        // 1. Login as Owner
        await navigate(`${BASE_URL}/login`);
        await cdp.eval(`
            document.querySelector('input[name="email"]').value = ${JSON.stringify(LOGIN_EMAIL)};
            document.querySelector('input[name="password"]').value = ${JSON.stringify(LOGIN_PASS)};
            document.querySelector('#login-form button[type="submit"]').click();
        `);
        await new Promise(r => setTimeout(r, 1800));
        const afterLoginUrl = await cdp.eval(`return window.location.href;`);
        if (!afterLoginUrl.includes('/dashboard')) {
            const bodySnippet = await cdp.eval(`return document.body.innerText.slice(0, 300);`);
            throw new Error(`Login gagal (URL=${afterLoginUrl}): ${bodySnippet}`);
        }

        // 2. Open /quotations
        await navigate(`${BASE_URL}/quotations`);
        const currentUrl = await cdp.eval(`return window.location.href;`);
        const hasBtn = await cdp.eval(`return Boolean(document.getElementById('btn-create-quotation'));`);
        if (!hasBtn) throw new Error('Tombol + Buat Penawaran tidak ditemukan pada ' + currentUrl);

        // 3. Click "+ Buat Penawaran"
        await cdp.eval(`document.getElementById('btn-create-quotation').click();`);
        await new Promise(r => setTimeout(r, 250));

        const modalOpened = await cdp.eval(`
            const m = document.getElementById('quotation-modal');
            const items = document.querySelectorAll('#q_items_container .item-card').length;
            return Boolean(m && m.classList.contains('show') && items === 1);
        `);
        if (!modalOpened) throw new Error('Modal Buat Penawaran gagal terbuka atau item awal tidak ter-render');

        // 4. Fill client & 1 item, then Save
        await cdp.eval(`
            document.getElementById('q_client').value = 'RT-18 Uji Browser';
            document.getElementById('q_phone').value = '081234567890';
            document.getElementById('q_event_date').value = '2026-12-29';
            document.getElementById('q_venue').value = 'Grand Hotel Purwokerto';
            const card = document.querySelector('#q_items_container .item-card');
            const inputs = card.querySelectorAll('input');
            inputs[0].value = 'Paket Utama';
            inputs[0].dispatchEvent(new Event('change'));
            inputs[1].value = 'Dokumentasi Akad';
            inputs[1].dispatchEvent(new Event('change'));
            inputs[3].value = '5000000';
            inputs[3].dispatchEvent(new Event('keyup'));
        `);
        const totalText1 = await cdp.eval(`return document.getElementById('q_sum_grandtotal').innerText;`);
        if (!totalText1.includes('5.000.000')) {
            throw new Error('Grand total tidak terhitung benar: ' + totalText1);
        }

        await cdp.eval(`document.getElementById('btn-save-quotation').click();`);
        for (let i = 0; i < 30; i++) {
            const done = await cdp.eval(`return document.body.innerText.includes('RT-18 Uji Browser') && !document.getElementById('quotation-modal').classList.contains('show');`);
            if (done) break;
            await new Promise(r => setTimeout(r, 250));
        }

        const savedVisible = await cdp.eval(`return document.body.innerText.includes('RT-18 Uji Browser');`);
        if (!savedVisible) throw new Error('Penawaran baru gagal muncul setelah simpan');

        // 5. Click Edit on the newly saved quotation
        await cdp.eval(`
            const cards = Array.from(document.querySelectorAll('#quotations-table-body .card'));
            const target = cards.find(c => c.innerText.includes('RT-18 Uji Browser'));
            const editBtn = Array.from(target.querySelectorAll('button')).find(b => b.innerText.includes('Edit'));
            editBtn.click();
        `);
        await new Promise(r => setTimeout(r, 300));

        const editOpened = await cdp.eval(`
            return document.getElementById('quotation-modal').classList.contains('show')
                && document.getElementById('q_client').value === 'RT-18 Uji Browser';
        `);
        if (!editOpened) throw new Error('Modal Edit Penawaran gagal terbuka atau data lama tidak terisi');

        // Edit client name and item price
        await cdp.eval(`
            document.getElementById('q_client').value = 'RT-18 Uji Browser Edited';
            const card = document.querySelector('#q_items_container .item-card');
            const inputs = card.querySelectorAll('input');
            inputs[3].value = '6500000';
            inputs[3].dispatchEvent(new Event('keyup'));
            document.getElementById('btn-save-quotation').click();
        `);
        for (let i = 0; i < 30; i++) {
            const done = await cdp.eval(`return document.body.innerText.includes('RT-18 Uji Browser Edited') && !document.getElementById('quotation-modal').classList.contains('show');`);
            if (done) break;
            await new Promise(r => setTimeout(r, 250));
        }

        // 6. Hard reload page to verify DB persistence (not browser memory/localStorage)
        await navigate(`${BASE_URL}/quotations`);
        await new Promise(r => setTimeout(r, 800));
        const persisted = await cdp.eval(`return document.body.innerText.includes('RT-18 Uji Browser Edited') && document.body.innerText.includes('6.500.000');`);
        if (!persisted) throw new Error('Data edit penawaran tidak bertahan setelah reload dari database');

        if (pageErrors.length > 0 || consoleErrors.length > 0) {
            throw new Error(`Console/JS errors detected!\npageErrors: ${JSON.stringify(pageErrors)}\nconsoleErrors: ${JSON.stringify(consoleErrors)}`);
        }

        console.log('BROWSER_E2E_OK: Create, Save, Edit, Reload DB persistence verified with 0 JS exceptions and 0 console.error.');
    } finally {
        if (cdp) cdp.close();
        try { browser.kill('SIGKILL'); } catch {}
        try { fs.rmSync(userDataDir, { recursive: true, force: true }); } catch {}
    }
}

run().catch((err) => {
    console.error(err);
    process.exit(1);
});
