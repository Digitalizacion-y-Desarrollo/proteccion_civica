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
        assert.match(await page.locator('link[href*="/diagnostico/estilo.css"]').getAttribute('href'), /estilo\.css\?v=\d+$/);
        assert.equal(await page.locator('.institutional-logos img').count(), 2);
        assert.equal(await page.locator('.institutional-logos img').evaluateAll(images =>
            images.every(image => image.complete && image.naturalWidth > 0)), true);
        assert.ok(await page.locator('.institutional-logo-conferencia').evaluate(image => image.getBoundingClientRect().width <= 68));
        await page.locator('#usuario').fill('aplicante_navegador');
        await page.locator('#password').fill(appPassword);
        await page.getByRole('button', { name: 'Ingresar al cuestionario' }).click();
        try {
            await page.waitForURL(/\/(?:index\.php\/)?diagnostico\/formulario$/, { timeout: 10000 });
        } catch {
            throw new Error(`login en ${page.url()}: ${(await page.locator('body').innerText()).slice(0, 350)}; servidor: ${serverErrors.slice(-500)}`);
        }
        await page.locator('#estado').selectOption('01');
        assert.equal(await page.locator('.institutional-logos img').count(), 2);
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

    await test('borrador, validación de No aplica, navegación y revisión sin puntuaciones', async () => {
        await page.locator('#next').click();
        const first = page.locator('section[data-step="1"] [data-question]').first();
        const second = page.locator('section[data-step="1"] [data-question]').nth(1);
        await first.locator('input[value="na"]').check();
        assert.equal(await first.locator('.observation-label-text').textContent(), 'Justificación obligatoria');
        assert.match(await first.locator('.observation-requirement').textContent(), /Obligatorio/);
        assert.equal(await first.locator('textarea').evaluate(element => element.required), true);
        await page.locator('#next').click();
        assert.equal(await page.locator('section[data-step="1"]').isVisible(), true);
        assert.equal(await first.locator('.invalid-feedback').isVisible(), true);
        assert.match(await first.locator('.invalid-feedback').textContent(), /justificación obligatoria/i);
        assert.equal(await first.locator('textarea').evaluate(element => element.classList.contains('is-invalid')), true);
        await first.locator('textarea').fill('No corresponde a este municipio ficticio.');
        assert.equal(await first.locator('.invalid-feedback').isVisible(), false);

        await second.locator('input[value="si"]').check();
        assert.equal(await second.locator('.observation-label-text').textContent(), 'Evidencia u observaciones');
        assert.match(await second.locator('.observation-requirement').textContent(), /opcional/);
        assert.equal(await second.locator('textarea').evaluate(element => element.required), false);
        await second.locator('textarea').fill('Evidencia opcional conservada en borrador.');

        await page.reload();
        await page.waitForFunction(() => document.querySelector('section[data-step="1"] [data-question] textarea')?.value === 'No corresponde a este municipio ficticio.');
        assert.equal(await page.locator('#estado').inputValue(), '01');
        assert.equal(await page.locator('#municipio').inputValue(), '01001');
        assert.equal(await first.locator('input[value="na"]').isChecked(), true);
        assert.equal(await first.locator('textarea').inputValue(), 'No corresponde a este municipio ficticio.');
        assert.equal(await first.locator('.observation-label-text').textContent(), 'Justificación obligatoria');
        assert.equal(await first.locator('textarea').evaluate(element => element.required), true);
        assert.equal(await second.locator('input[value="si"]').isChecked(), true);
        assert.equal(await second.locator('textarea').inputValue(), 'Evidencia opcional conservada en borrador.');
        assert.equal(await second.locator('.observation-label-text').textContent(), 'Evidencia u observaciones');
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

    await test('envío, observaciones capturadas, confirmación y limpieza del borrador', async () => {
        const token = await page.locator('#survey [name="token"]').inputValue();
        const requestPromise = page.waitForRequest(request =>
            request.method() === 'POST' && request.url().includes('/diagnostico/guardar'));
        await page.locator('#send').click();
        const request = await requestPromise;
        const params = new URLSearchParams(request.postData() || '');
        const observationKeys = [...params.keys()].filter(key => key.startsWith('j[')).sort();
        assert.deepEqual(observationKeys, ['j[p001]', 'j[p002]']);
        assert.equal(params.get('j[p001]'), 'No corresponde a este municipio ficticio.');
        assert.equal(params.get('j[p002]'), 'Evidencia opcional conservada en borrador.');
        for (const [key, value] of params.entries()) {
            if (key.startsWith('j[')) assert.notEqual(value.trim(), '');
        }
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
        assert.equal(await page.locator('.institutional-logos img').count(), 2);
        await page.locator('#admin-rows a').first().waitFor();
        assert.match(await page.locator('#list-count').textContent(), /^1 encuestas$/);
        await page.locator('#territory-rows tr').first().waitFor();
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
        await page.locator('#admin-rows a').first().click();
        await page.getByRole('heading', { name: 'Resultados por componente' }).waitFor();
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
        for (const heading of ['Datos generales', 'Concentrado de resultados', 'Justificaciones y observaciones', 'Validación administrativa']) {
            assert.equal(await page.locator('section.panel h2', { hasText: heading }).count() > 0, true);
        }
        const observationsSection = page.locator('#justificaciones-observaciones');
        assert.match(await observationsSection.textContent(), /No corresponde a este municipio ficticio\./);
        assert.match(await observationsSection.textContent(), /Evidencia opcional conservada en borrador\./);
        assert.equal(await observationsSection.getByText('No aplica', { exact: true }).count() > 0, true);
        assert.equal(await observationsSection.getByText('Sí', { exact: true }).count() > 0, true);
        await observationsSection.locator('a.btn').click();
        await page.getByRole('heading', { name: 'Justificaciones y observaciones', level: 1 }).waitFor();
        await page.locator('#justificaciones-rows tr').first().waitFor();
        await page.waitForFunction(() => document.querySelector('#ind-total-observaciones')?.textContent === '2');
        assert.equal(await page.locator('#ind-total-observaciones').textContent(), '2');
        assert.equal(await page.locator('#ind-total-na').textContent(), '1');
        assert.equal(await page.locator('#ind-total-si').textContent(), '1');
        assert.equal(await page.locator('#ind-total-parcial').textContent(), '0');
        assert.equal(await page.locator('#ind-total-no').textContent(), '0');
        const tableText = await page.locator('#justificaciones-rows').textContent();
        assert.match(tableText, /No corresponde a este municipio ficticio\./);
        assert.match(tableText, /Evidencia opcional conservada en borrador\./);
        await page.locator('#jf-respuesta').selectOption('na');
        await page.waitForFunction(() => document.querySelectorAll('#justificaciones-rows tr').length === 1
            && document.querySelector('#ind-total-observaciones')?.textContent === '1');
        assert.equal(await page.locator('#ind-total-na').textContent(), '1');
        assert.equal(await page.locator('#ind-total-si').textContent(), '0');
        assert.match(await page.locator('#justificaciones-rows').textContent(), /No corresponde a este municipio ficticio\./);
        await page.locator('#jf-respuesta').selectOption('');
        await page.waitForFunction(() => document.querySelectorAll('#justificaciones-rows tr').length === 2);
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
        await page.setViewportSize({ width: 1280, height: 800 });
    });
    await test('crear y guardar cuestionario, vista previa aislada', async () => {
        await page.goto(`${origin}/diagnostico/admin/cuestionarios`);
        await page.locator('#cuestionarios-rows tr').first().waitFor();
        await page.locator('#btn-abrir-crear').click();
        await page.locator('#crear-nombre').fill('Versión navegador');
        await page.locator('#crear-version').fill('navegador-1');
        await page.locator('#crear-guardar').click();
        await page.waitForURL(/cuestionarios\/editar\/\d+$/);
        await page.locator('#btn-agregar-componente').click();
        await page.locator('#componente-titulo').fill('Componente de prueba');
        await page.locator('#btn-agregar-pregunta').click();
        await page.locator('#btn-guardar').click();
        await page.waitForResponse(response => response.url().includes('/cuestionarios/guardar/') && response.request().method() === 'POST' && response.ok());
        const preview = await context.newPage();
        const previewUrl = await page.locator('#btn-vista-previa').getAttribute('href');
        await preview.goto(previewUrl);
        assert.equal(await preview.locator('#survey').getAttribute('data-preview'), '1');
        assert.match(await preview.locator('body').innerText(), /vista previa/i);
        await preview.close();
        await page.reload();
        assert.equal(await page.locator('#componente-titulo').inputValue(), 'Componente de prueba');
    });
    await test('estadísticas administrativas y filtros', async () => {
        await page.goto(`${origin}/diagnostico/admin/estadisticas`);
        await page.waitForFunction(() => !document.querySelector('#est-contenido').hidden);
        assert.match(await page.locator('#est-participacion').innerText(), /Encuestas contestadas\s*1/);
        assert.match(await page.locator('#est-cumplimiento').innerText(), /Cumplimiento agregado ponderado/);
        await page.locator('#est-estado').selectOption('01');
        await page.locator('#est-municipio option[value="01001"]').waitFor({ state: 'attached' });
        await page.locator('#est-municipio').selectOption('01001');
        await page.getByRole('button', { name: 'Aplicar filtros' }).click();
        await page.waitForFunction(() => document.querySelector('#est-estado-carga').textContent.includes('2 filtros'));
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
        await page.setViewportSize({ width: 1280, height: 800 });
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
