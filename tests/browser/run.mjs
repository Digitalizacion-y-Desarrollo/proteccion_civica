import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import net from 'node:net';
import { spawn, spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright-core';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const php = process.env.PHP_BIN || 'php';
const chrome = process.env.CHROME_BIN || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'diagnostico-browser-'));
const database = path.join(temp, 'browser.sqlite');
const appPassword = 'ClaveFicticiaAplicante';
const adminPassword = 'ClaveFicticiaAdmin';
let server;
let browser;
let passed = 0;
let failed = 0;

async function freePort() {
    const socket = net.createServer();
    await new Promise(resolve => socket.listen(0, '127.0.0.1', resolve));
    const port = socket.address().port;
    await new Promise(resolve => socket.close(resolve));
    return port;
}

async function test(name, fn) {
    try {
        await fn();
        passed++;
        console.log(`OK ${name}`);
    } catch (error) {
        failed++;
        console.error(`FAIL ${name}: ${error.message}`);
        throw error;
    }
}

try {
    if (!fs.existsSync(chrome)) throw new Error(`Chrome no disponible: ${chrome}`);
    const setup = spawnSync(php, [path.join(here, 'create-db.php'), database], { cwd: root, encoding: 'utf8' });
    if (setup.status !== 0) throw new Error(`No se creó la base de prueba: ${setup.stderr}`);
    const port = await freePort();
    const origin = `http://127.0.0.1:${port}`;
    server = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', path.join(root, 'public'), path.join(here, 'router.php')], {
        cwd: root,
        env: { ...process.env, BROWSER_TEST_DB: database, BROWSER_TEST_ORIGIN: origin,
            BROWSER_TEST_APP_PASSWORD: appPassword, BROWSER_TEST_ADMIN_PASSWORD: adminPassword },
        stdio: ['ignore', 'pipe', 'pipe'],
        windowsHide: true,
    });
    let serverErrors = '';
    server.stderr.on('data', chunk => { serverErrors += chunk.toString(); });
    let ready = false;
    for (let attempt = 0; attempt < 50; attempt++) {
        try {
            const response = await fetch(`${origin}/diagnostico`);
            if (response.status === 200) { ready = true; break; }
        } catch {}
        await new Promise(resolve => setTimeout(resolve, 200));
    }
    if (!ready) throw new Error(`Servidor de prueba no inició: ${serverErrors.slice(-1000)}`);

    browser = await chromium.launch({ executablePath: chrome, headless: true });
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await context.newPage();
    const pageErrors = [];
    page.on('pageerror', error => pageErrors.push(error.message));

    await test('inicio de sesión y catálogo AJAX', async () => {
        await page.goto(`${origin}/diagnostico`);
        await page.locator('#usuario').fill('aplicante_navegador');
        await page.locator('#password').fill(appPassword);
        await page.getByRole('button', { name: 'Ingresar al cuestionario' }).click();
        try {
            await page.waitForURL(/\/(?:index\.php\/)?diagnostico\/formulario$/, { timeout: 10000 });
        } catch {
            throw new Error(`login en ${page.url()}: ${(await page.locator('body').innerText()).slice(0, 350)}; servidor: ${serverErrors.slice(-500)}`);
        }
        await page.locator('#estado').selectOption('01');
        await page.locator('#municipio option[value="01001"]').waitFor({ state: 'attached' });
        await page.locator('#municipio').selectOption('01001');
        assert.ok((await page.locator('#presidente_municipal').inputValue()).length > 3);
        await page.locator('#nombre_cargo').fill('Persona ficticia de prueba');
        for (const width of [390, 768]) {
            await page.setViewportSize({ width, height: 844 });
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
        }
        await page.setViewportSize({ width: 1280, height: 800 });
    });

    await test('borrador, navegación y revisión sin puntuaciones', async () => {
        await page.locator('#next').click();
        const first = page.locator('section[data-step="1"] [data-question]').first();
        await first.locator('input[value="si"]').check();
        await page.reload();
        await page.waitForFunction(() => document.querySelector('#municipio')?.value === '01001');
        assert.equal(await page.locator('#estado').inputValue(), '01');
        assert.equal(await page.locator('#municipio').inputValue(), '01001');
        assert.equal(await page.locator('section[data-step="1"] [data-question]').first().locator('input[value="si"]').isChecked(), true);
        for (let step = 1; step <= 10; step++) {
            const panel = page.locator(`section[data-step="${step}"]`);
            const questions = panel.locator('[data-question]');
            const total = await questions.count();
            for (let i = 0; i < total; i++) {
                const question = questions.nth(i);
                if (step === 1 && i === 0) {
                    await question.locator('input[value="na"]').check();
                    await question.locator('textarea').fill('No corresponde a este municipio ficticio.');
                } else {
                    await question.locator('input[value="si"]').check();
                }
            }
            await page.locator('#next').click();
        }
        await page.getByRole('heading', { name: 'Revisión y envío' }).waitFor();
        const config = JSON.parse(fs.readFileSync(path.join(root, 'app/Config/diagnostico_preguntas.json'), 'utf8'));
        const total = config.bloques.reduce((sum, block) => sum + block.preguntas.length, 0);
        assert.equal(await page.locator('#review-total').textContent(), String(total));
        assert.equal(await page.locator('#review-pending').textContent(), '0');
        assert.equal(await page.locator('#review-blocks .review-badge.completo').count(), config.bloques.length + 1);
        assert.equal(await page.locator('#send').isEnabled(), true);
        assert.equal(await page.locator('#review-results, #review-p, #global-result').count(), 0);
        await page.locator('#review-blocks [data-review-step="1"]').click();
        assert.equal(await page.locator('section[data-step="1"]').isVisible(), true);
        await page.locator('.step').last().click();
        assert.equal(await page.locator('#send').isEnabled(), true);
    });

    await test('envío, confirmación y limpieza del borrador', async () => {
        const token = await page.locator('#survey [name="token"]').inputValue();
        await page.locator('#send').click();
        await page.getByRole('heading', { name: '¡Cuestionario registrado exitosamente!' }).waitFor();
        assert.match(await page.locator('#folio').textContent(), /^\d+$/);
        assert.equal(await page.locator('#done-municipio').textContent(), 'Aguascalientes');
        assert.equal(await page.evaluate(() => Object.keys(sessionStorage).filter(key => key.startsWith('justicia_civica:')).length), 0);
        const status = await context.request.get(`${origin}/diagnostico/envio/${token}`);
        const data = await status.json();
        assert.equal(data.registrado, true);
        for (const key of ['puntos', 'maximo_aplicable', 'porcentaje', 'nivel']) assert.equal(key in data, false);
        const denied = await context.request.get(`${origin}/diagnostico/admin/datos`, { headers: { Accept: 'application/json' } });
        assert.equal(denied.status(), 401);
    });

    await test('módulo administrativo y diseño móvil', async () => {
        await page.goto(`${origin}/diagnostico/admin/login`);
        await page.locator('#usuario').fill('admin_navegador');
        await page.locator('#password').fill(adminPassword);
        await page.getByRole('button', { name: 'Ingresar al concentrado' }).click();
        await page.waitForURL(/\/(?:index\.php\/)?diagnostico\/admin$/);
        await page.locator('#admin-rows a').first().waitFor();
        assert.match(await page.locator('#list-count').textContent(), /^1 encuestas$/);
        await page.locator('#territory-rows tr').first().waitFor();
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
        await page.locator('#admin-rows a').first().click();
        await page.getByRole('heading', { name: 'Resultados por componente' }).waitFor();
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
    });
    await test('sin errores de JavaScript en el navegador', async () => {
        assert.deepEqual(pageErrors, []);
    });
    await context.close();
} finally {
    if (browser) await browser.close();
    if (server) {
        server.kill();
        await new Promise(resolve => { if (server.exitCode !== null) resolve(); else server.once('exit', resolve); });
    }
    const resolvedTemp = path.resolve(temp);
    if (path.dirname(resolvedTemp) === path.resolve(os.tmpdir()) && path.basename(resolvedTemp).startsWith('diagnostico-browser-')) {
        fs.rmSync(resolvedTemp, { recursive: true, force: true });
    }
    console.log(`Navegador: ${passed} aprobadas, ${failed} fallidas`);
}
