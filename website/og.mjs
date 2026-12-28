import { readFileSync } from 'node:fs';
import { pages } from './content.mjs';

const { chromium } = await import(process.env.PLAYWRIGHT ?? 'playwright');
const root = new URL('.', import.meta.url).href;
const styles = readFileSync(new URL('styles.css', import.meta.url), 'utf8').replace(/@media \(prefers-color-scheme[\s\S]*?\n}\n/, '');
const browser = await chromium.launch();

for (const page of pages) {
    const tab = await browser.newPage({ viewport: { width: 1200, height: 630 } });
    await tab.goto(new URL('logo.svg', root).href);
    await tab.goto(root);
    await tab.setContent(`<base href="${root}"><style>${styles}
        body { width: 1200px; height: 630px; overflow: hidden; background: var(--tint); }
        main { position: absolute; left: 72px; top: 72px; width: 520px; height: 486px; display: flex; flex-direction: column; }
        h1 { font-size: 62px; margin-top: 56px; } .lead { margin-top: auto; font-size: 25px; line-height: 1.4; }
        .desktop { position: absolute; left: 650px; top: 72px; width: 960px; box-shadow: 0 24px 60px rgb(15 42 32 / 0.16); }
        </style><main><div class="brand"><img src="logo.svg" width="40" height="40"><span style="font-size:22px">${page.brand}</span></div><h1>${page.h1}</h1><p class="lead">${page.facts}</p></main>
        <div class="shot desktop"><img src="images/${page.lang === 'de' ? 'de' : 'en'}/checkout.webp" width="960"></div>`, { waitUntil: 'load' });
    await tab.evaluate(() => document.fonts.ready);
    await tab.screenshot({ path: new URL(`images/og-${page.lang}.png`, import.meta.url).pathname });
}

await browser.close();
