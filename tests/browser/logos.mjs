import assert from 'node:assert/strict';
import fs from 'node:fs';
import { chromium } from 'playwright-core';

const chrome = process.env.CHROME_BIN || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const css = fs.readFileSync(new URL('../../public/assets/diagnostico/estilo.css', import.meta.url), 'utf8');
const browser = await chromium.launch({ executablePath: chrome, headless: true });
try {
    const page = await browser.newPage();
    for (const width of [240, 320, 375, 576, 768, 1024]) {
        await page.setViewportSize({ width, height: 800 });
        for (const container of [220, 1200]) {
            await page.setContent(`<style>${css}</style><div style="max-width:${container}px"><div class="institutional-logos"><div class="institutional-conferencia"><img class="institutional-logo institutional-logo-conferencia" alt=""><span class="institutional-conferencia-nombre">Conferencia Nacional de Seguridad Pública Municipal</span></div><img class="institutional-logo institutional-logo-secretariado" style="height:54px" alt=""></div></div>`);
            const result = await page.evaluate(() => {
                const a = document.querySelector('.institutional-conferencia').getBoundingClientRect();
                const b = document.querySelector('.institutional-logo-secretariado').getBoundingClientRect();
                const parent = document.querySelector('.institutional-logos').getBoundingClientRect();
                const logo = document.querySelector('.institutional-logo-conferencia').getBoundingClientRect();
                const text = document.querySelector('.institutional-conferencia-nombre').getBoundingClientRect();
                return {
                    overlap: a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top,
                    innerOverlap: logo.left < text.right && logo.right > text.left && logo.top < text.bottom && logo.bottom > text.top,
                    overflow: a.left < parent.left - 1 || a.right > parent.right + 1 || b.left < parent.left - 1 || b.right > parent.right + 1,
                };
            });
            assert.deepEqual(result, { overlap: false, innerOverlap: false, overflow: false }, `Pantalla ${width}px, contenedor ${container}px`);
        }
    }
    console.log('Logos sin solapamiento ni desbordamiento en 12 combinaciones de ancho.');
} finally {
    await browser.close();
}
