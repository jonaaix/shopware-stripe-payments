import { cpSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { pages } from './content.mjs';

const root = dirname(fileURLToPath(import.meta.url));
const out = join(root, 'dist');
const site = (process.env.SITE_URL ?? 'https://jonaaix.github.io/shopware-stripe-payments').replace(/\/$/, '') + '/';
const repository = 'https://github.com/jonaaix/shopware-stripe-payments';
const { version } = JSON.parse(readFileSync(join(root, '../composer.json'), 'utf8'));
const methods = JSON.parse(readFileSync(join(root, 'payment-methods.json'), 'utf8'));
const styles = readFileSync(join(root, 'styles.css'), 'utf8');
const sizes = {
    checkout: [1960, 1190], 'checkout-phone': [804, 1560], payouts: [2880, 1730], order: [1920, 774],
    refund: [1000, 880], rule: [2192, 1020], transactions: [3120, 2000], settings: [1984, 1480], datev: [1920, 1656],
};

const escape = (text) => String(text).replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');
const urlOf = (page) => site + page.path;
// The plugin itself speaks German and English, so all other pages show its English screens.
const screenshotsOf = (page) => page.lang === 'de' ? 'de' : 'en';
const json = (data) => `<script type="application/ld+json">${JSON.stringify(data).replaceAll('<', '\\u003c')}</script>`;

function image(page, name, alt, displaySizes, eager = false) {
    const [width, height] = sizes[name];
    const file = `${page.up}images/${screenshotsOf(page)}/${name}`;

    return `<img src="${file}-1x.webp" srcset="${file}-1x.webp ${width / 2}w, ${file}.webp ${width}w" sizes="${displaySizes}" width="${width / 2}" height="${height / 2}" alt="${escape(alt)}"${eager ? ' fetchpriority="high"' : ' loading="lazy" decoding="async"'}>`;
}

const figure = (page, name, alt, displaySizes, className = '') =>
    `<figure class="shot ${className}"><a href="${page.up}images/${screenshotsOf(page)}/${name}.webp">${image(page, name, alt, displaySizes)}</a></figure>`;

function statement({ ledger, locale }) {
    const amount = (value) => new Intl.NumberFormat(locale, { minimumFractionDigits: 2 }).format(value).replace('-', '−');
    const euros = new Intl.NumberFormat(locale, { style: 'currency', currency: 'EUR' }).format(ledger.net);
    const [order, invoice, method, gross, fee, net] = ledger.columns.map(escape);
    const rows = ledger.rows.map(([number, invoiceNumber, kind, ...figures]) => `
                    <tr><td>${number}</td><td class="optional">${invoiceNumber}</td><td>${escape(ledger.names[kind])}</td><td class="figure optional">${amount(figures[0])}</td><td class="figure optional">${amount(figures[1])}</td><td class="figure total">${amount(figures[2])}</td></tr>`);

    return `<table class="statement">
                <caption><span>${escape(ledger.bankLine)}</span> <strong>${euros}</strong></caption>
                <thead><tr><th scope="col">${order}</th><th scope="col" class="optional">${invoice}</th><th scope="col">${method}</th><th scope="col" class="figure optional">${gross}</th><th scope="col" class="figure optional">${fee}</th><th scope="col" class="figure">${net}</th></tr></thead>
                <tbody>${rows.join('')}
                </tbody>
            </table>`;
}

function bookings({ datev, locale }) {
    const amount = new Intl.NumberFormat(locale, { minimumFractionDigits: 2 });
    const day = new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit', timeZone: 'UTC' });
    const classes = ['', 'figure', 'optional', 'optional', 'optional', 'optional', ''];
    const cells = (tag, values) => values.map((value, column) => `<${tag}${tag === 'th' ? ' scope="col"' : ''}${classes[column] && ` class="${classes[column]}"`}>${escape(value)}</${tag}>`).join('');

    return `<div class="bookings"><table>
                <caption>${escape(datev.caption)}</caption>
                <thead><tr>${cells('th', datev.columns)}</tr></thead>
                <tbody>${datev.rows.map(([date, value, ...rest]) => `
                    <tr>${cells('td', [day.format(new Date(date)), amount.format(value), ...rest])}</tr>`).join('')}
                </tbody>
            </table></div>`;
}

function structuredData(page) {
    const author = { '@type': 'Person', name: 'Jonas Gnioui', url: 'https://github.com/jonaaix' };

    return [
        {
            '@context': 'https://schema.org', '@type': 'SoftwareApplication', name: page.brand, description: page.description, url: urlOf(page), inLanguage: page.lang,
            applicationCategory: 'BusinessApplication', applicationSubCategory: 'Shopware plugin', operatingSystem: 'Shopware 6.7', softwareRequirements: 'Shopware 6.7, PHP 8.2', softwareVersion: version,
            license: 'https://www.gnu.org/licenses/gpl-3.0.html', isAccessibleForFree: true, offers: { '@type': 'Offer', price: '0', priceCurrency: 'EUR', url: repository },
            image: `${site}images/og-${page.lang}.png`, screenshot: ['checkout', 'payouts', 'datev', 'order'].map((name) => `${site}images/${screenshotsOf(page)}/${name}.webp`), sameAs: repository, author,
        },
        {
            '@context': 'https://schema.org', '@type': 'FAQPage', inLanguage: page.lang,
            mainEntity: page.faq.items.map(([question, answer]) => ({ '@type': 'Question', name: question, acceptedAnswer: { '@type': 'Answer', text: answer } })),
        },
    ].map(json).join('\n    ');
}

const assets = (page) => `    <link rel="icon" type="image/svg+xml" href="${page.up}logo.svg">
    <link rel="preload" href="${page.up}fonts/schibsted-grotesk-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="${page.up}fonts/ibm-plex-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <style>${styles.replaceAll('url("fonts/', `url("${page.up}fonts/`)}</style>`;

function languages(page, addressOf) {
    const entries = pages.map((entry) => `<li><a href="${addressOf(entry)}" hreflang="${entry.lang}" lang="${entry.lang}"${entry.lang === page.lang ? ' aria-current="page"' : ''}>${entry.language}</a></li>`);

    return `<details class="languages">
                <summary><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 0 1 7.843 4.582M12 3a8.997 8.997 0 0 0-7.843 4.582m15.686 0A11.953 11.953 0 0 1 12 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0 1 21 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0 1 12 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 0 1 3 12c0-1.605.42-3.113 1.157-4.418"/></svg><span class="hidden">${escape(page.chooseLanguage)}:</span><span class="name">${page.language}</span><span class="code">${page.lang.toUpperCase()}</span></summary>
                <ul>${entries.join('')}</ul>
            </details>`;
}

const languageScript = `<script>
        const menu = document.querySelector('.languages');
        document.addEventListener('click', (event) => menu.contains(event.target) || menu.removeAttribute('open'));
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && menu.open) {
                menu.open = false;
                menu.firstElementChild.focus();
            }
        });
    </script>`;

function top(page, home = '', addressOf = (entry) => page.up + entry.path || './') {
    return `    <a class="skip" href="#main">${escape(page.skip)}</a>
    <aside class="notice" aria-label="${escape(page.notice.title)}"><p class="wrap"><strong>${escape(page.notice.title)}</strong> <span>${escape(page.notice.text)}</span></p></aside>
    <header class="wrap header">
        <a class="brand" href="${home || './'}"><img src="${page.up}logo.svg" width="32" height="32" alt=""><span>${escape(page.brand)}</span></a>
        <nav class="nav" aria-label="${escape(page.brand)}">
            <a href="${home}#benefits">${escape(page.nav.benefits)}</a>
            <a href="${home}#payouts">${escape(page.nav.payouts)}</a>
            <a href="${home}#datev">${escape(page.nav.datev)}</a>
            <a href="${home}#installation">${escape(page.nav.install)}</a>
            <a href="${home}#faq">${escape(page.nav.faq)}</a>
            ${languages(page, addressOf)}
            <a class="github" href="${repository}" aria-label="GitHub"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2A10 10 0 0 0 2 12c0 4.42 2.87 8.17 6.84 9.5.5.08.66-.23.66-.5v-1.69c-2.77.6-3.36-1.34-3.36-1.34-.46-1.16-1.11-1.47-1.11-1.47-.91-.62.07-.6.07-.6 1 .07 1.53 1.03 1.53 1.03.87 1.52 2.34 1.07 2.91.83.09-.65.35-1.09.63-1.34-2.22-.25-4.55-1.11-4.55-4.92 0-1.11.38-2 1.03-2.71-.1-.25-.45-1.29.1-2.64 0 0 .84-.27 2.75 1.02.79-.22 1.65-.33 2.5-.33s1.71.11 2.5.33c1.91-1.29 2.75-1.02 2.75-1.02.55 1.35.2 2.39.1 2.64.65.71 1.03 1.6 1.03 2.71 0 3.82-2.34 4.66-4.57 4.91.36.31.69.92.69 1.85V21c0 .27.16.59.67.5A10 10 0 0 0 22 12 10 10 0 0 0 12 2z"/></svg><span>GitHub</span></a>
        </nav>
    </header>`;
}

const bottom = (page, home = '') => `    <footer class="footer">
        <div class="wrap">
            <p>${escape(page.footer.note)}</p>
            <nav aria-label="${escape(page.footer.label)}"><a href="${home}${page.legal.slug}/">${escape(page.legal.title)}</a><a href="${repository}">GitHub</a><a href="${repository}/blob/main/LICENSE">${escape(page.footer.license)}</a><a href="${repository}/blob/main/SECURITY.md">${escape(page.footer.security)}</a></nav>
        </div>
    </footer>`;

function renderLegal(page) {
    const nested = { ...page, up: `../${page.up}` };

    return `<!doctype html>
<html lang="${page.lang}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>${escape(page.legal.title)} | ${escape(page.brand)}</title>
    <meta name="robots" content="noindex, follow">
${assets(nested)}
</head>
<body>
${top(nested, '../', (entry) => `${nested.up}${entry.path}${entry.legal.slug}/`)}
    <main class="wrap legal" id="main">
        <h1>${escape(page.legal.title)}</h1>
        <p class="lead">${escape(page.legal.text)}</p>
    </main>
${bottom(nested, '../')}
    ${languageScript}
</body>
</html>
`;
}

function render(page) {
    const alternates = pages.map((entry) => `<link rel="alternate" hreflang="${entry.lang}" href="${urlOf(entry)}">`).join('\n    ');

    return `<!doctype html>
<html lang="${page.lang}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>${escape(page.title)}</title>
    <meta name="description" content="${escape(page.description)}">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <link rel="canonical" href="${urlOf(page)}">
    ${alternates}
    <link rel="alternate" hreflang="x-default" href="${site}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="${escape(page.brand)}">
    <meta property="og:title" content="${escape(page.title)}">
    <meta property="og:description" content="${escape(page.description)}">
    <meta property="og:url" content="${urlOf(page)}">
    <meta property="og:locale" content="${page.ogLocale}">
    ${pages.filter((entry) => entry !== page).map((entry) => `<meta property="og:locale:alternate" content="${entry.ogLocale}">`).join('\n    ')}
    <meta property="og:image" content="${site}images/og-${page.lang}.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="${escape(page.checkoutAlt)}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0c1814" media="(prefers-color-scheme: dark)">
${assets(page)}
    ${structuredData(page)}
</head>
<body>
${top(page)}
    <main id="main">
        <section class="hero">
            <div class="wrap">
                <div class="hero-text">
                    <h1>${escape(page.h1)}</h1>
                    <p class="lead">${escape(page.lead)}</p>
                    <div class="actions"><a class="button primary" href="#installation">${escape(page.install)}</a><a class="button" href="${repository}">${escape(page.source)}</a></div>
                    <p class="small">${escape(page.facts)}</p>
                </div>
                <div class="hero-shots">
                    <div class="shot desktop">${image(page, 'checkout', page.checkoutAlt, '(max-width: 640px) 600px, 960px', true)}</div>
                    <div class="shot phone">${image(page, 'checkout-phone', page.phoneAlt, '236px', true)}</div>
                </div>
            </div>
        </section>

        <section class="wrap split" id="benefits">
            <div class="copy"><h2>${escape(page.benefits.heading)}</h2><p class="soft">${escape(page.benefits.text)}</p></div>
            <dl class="benefits">${page.benefits.items.map(([name, text]) => `<div><dt>${escape(name)}</dt><dd>${escape(text)}</dd></div>`).join('')}</dl>
        </section>

        <section class="ledger" id="payouts">
            <div class="wrap">
                <div class="section-head"><h2>${escape(page.ledger.heading)}</h2><p class="soft">${escape(page.ledger.text)}</p></div>
                ${statement(page)}
                ${figure(page, 'payouts', page.ledger.alt, '(max-width: 1440px) 90vw, 1248px')}
            </div>
        </section>

        <section class="wrap block" id="datev">
            <div class="section-head"><h2>${escape(page.datev.heading)}</h2><p class="soft">${escape(page.datev.text)}</p></div>
            ${bookings(page)}
            <div class="split media flip">
                <div class="points">${page.datev.points.map(([name, text]) => `<div><h3>${escape(name)}</h3><p>${escape(text)}</p></div>`).join('')}<p class="small">${escape(page.datev.note)}</p></div>
                ${figure(page, 'datev', page.datev.alt, '(max-width: 1080px) 90vw, 700px')}
            </div>
        </section>

        <section class="tinted">
            <div class="wrap split media">
                <div>${figure(page, 'order', page.order.alt, '(max-width: 1080px) 90vw, 700px')}${figure(page, 'refund', page.order.refundAlt, '330px', 'refund')}</div>
                <div class="copy"><h2>${escape(page.order.heading)}</h2><p class="soft">${escape(page.order.text)}</p></div>
            </div>
        </section>

        <section class="wrap split media flip">
            <div class="copy"><h2>${escape(page.rules.heading)}</h2><p class="soft">${escape(page.rules.text)}</p><ul class="rules">${page.rules.list.map((rule) => `<li>${escape(rule)}</li>`).join('')}</ul></div>
            ${figure(page, 'rule', page.rules.alt, '(max-width: 1080px) 90vw, 700px')}
        </section>

        <section class="tinted">
            <div class="wrap block">
                <h2>${escape(page.more.heading)}</h2>
                <div class="more">${page.more.items.map(([name, text]) => `<div><h3>${escape(name)}</h3><p>${escape(text)}</p></div>`).join('')}</div>
            </div>
        </section>

        <section class="wrap block">
            <div class="section-head"><h2>${escape(page.transactions.heading)}</h2><p class="soft">${escape(page.transactions.text)}</p></div>
            ${figure(page, 'transactions', page.transactions.alt, '(max-width: 1440px) 90vw, 1248px')}
            <div class="methods">
                <h2>${escape(page.methods.heading)}</h2>
                <div><p class="soft">${escape(page.methods.text)}</p><details><summary>${escape(page.methods.all)}</summary><ul class="all-methods">${methods.map((method) => `<li>${escape(page.methods.names[method.type] ?? method.name)}</li>`).join('')}</ul></details></div>
            </div>
        </section>

        <section class="tinted" id="installation">
            <div class="wrap split media">
                ${figure(page, 'settings', page.installation.alt, '(max-width: 1080px) 90vw, 700px')}
                <div class="copy">
                    <h2>${escape(page.installation.heading)}</h2><p class="soft">${escape(page.installation.text)}</p>
                    <ol class="steps">${page.installation.steps.map(([step, hint]) => `<li><div>${escape(step)}<span>${escape(hint)}</span></div></li>`).join('')}</ol>
                </div>
            </div>
        </section>

        <section class="wrap split faq" id="faq">
            <h2>${escape(page.faq.heading)}</h2>
            <div>${page.faq.items.map(([question, answer]) => `<details><summary>${escape(question)}</summary><p>${escape(answer)}</p></details>`).join('')}</div>
        </section>
    </main>
${bottom(page)}
    ${languageScript}
</body>
</html>
`;
}

rmSync(out, { recursive: true, force: true });
for (const page of pages) {
    page.up = page.path ? '../' : '';
    mkdirSync(join(out, page.path), { recursive: true });
    writeFileSync(join(out, page.path, 'index.html'), render(page));
    mkdirSync(join(out, page.path, page.legal.slug), { recursive: true });
    writeFileSync(join(out, page.path, page.legal.slug, 'index.html'), renderLegal(page));
}
for (const asset of ['images', 'fonts', 'logo.svg']) cpSync(join(root, asset), join(out, asset), { recursive: true });

const links = pages.map((page) => `<xhtml:link rel="alternate" hreflang="${page.lang}" href="${urlOf(page)}"/>`).join('');
writeFileSync(join(out, 'sitemap.xml'), `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
${pages.map((page) => `<url><loc>${urlOf(page)}</loc>${links}</url>`).join('\n')}
</urlset>
`);
writeFileSync(join(out, 'robots.txt'), `User-agent: *\nAllow: /\n\nSitemap: ${site}sitemap.xml\n`);
console.log(`Built ${pages.length} pages for ${site}`);
