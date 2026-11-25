/*
 * Every top bar control stays on screen:
 *
 *   node tests/Browser/topbar.mjs
 *
 * Environment: APP_URL (default http://localhost:8000), LOGIN_PASSWORD (default
 * "password", the DemoSeeder password), SHOTS (a folder: the bar is saved
 * there at 768px), HEADFUL=1 to watch. Needs the demo data and a built frontend.
 *
 * As the demo admin, in English and Arabic, at 375, 768, 1024 and 1440px, with
 * the sidebar open and collapsed, with a mouse and with touch, it checks that
 * every button and link of the top bar (search, language, theme, bell, account
 * menu) lies inside the bar and the window, and that the page doesn't scroll
 * sideways. A 768px tablet with the sidebar open once pushed the account menu,
 * and so Log out, off the screen. Leaves the admin in English.
 */
import { mkdirSync } from 'node:fs';
import puppeteer from 'puppeteer';

const base = process.env.APP_URL ?? 'http://localhost:8000';
const password = process.env.LOGIN_PASSWORD ?? 'password';
const shots = process.env.SHOTS;
const failures = [];

if (shots) {
    mkdirSync(shots, { recursive: true });
}

const check = (ok, message) => {
    console.log(`${ok ? 'ok  ' : 'FAIL'} ${message}`);

    if (!ok) {
        failures.push(message);
    }
};

const browser = await puppeteer.launch({
    headless: process.env.HEADFUL ? false : 'shell',
});
const page = await (await browser.createBrowserContext()).newPage();
page.on('pageerror', (error) => check(false, `page error: ${error.stack}`));

const go = (path) => page.goto(`${base}${path}`, { waitUntil: 'networkidle0' });

const setLocale = (locale) =>
    page.evaluate(
        (locale) =>
            fetch('/locale', {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ locale }),
            }),
        locale,
    );

/** The bar's edges, its visible controls outside them, and sideways scroll. */
const measure = () =>
    page.evaluate(() => {
        const header = document.querySelector('main header');
        const bar = header.getBoundingClientRect();
        const outside = [...header.querySelectorAll('button, a')]
            .filter((element) => element.getClientRects().length > 0)
            .map((element) => ({
                name: (
                    element.getAttribute('aria-label') ??
                    element.textContent ??
                    ''
                )
                    .trim()
                    .slice(0, 24),
                box: element.getBoundingClientRect(),
            }))
            .filter(
                ({ box }) =>
                    box.left < Math.max(0, bar.left) - 0.5 ||
                    box.right > Math.min(window.innerWidth, bar.right) + 0.5,
            )
            .map(({ name }) => name);

        return {
            outside,
            sideways:
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
        };
    });

try {
    await page.setViewport({ width: 1024, height: 800 });
    await go('/login');
    await page.type('input[name=email]', 'admin.demo@zawaya.test');
    await page.type('input[name=password]', password);
    await Promise.all([
        page.waitForFunction(() => location.pathname === '/dashboard', {
            timeout: 20000,
        }),
        page.click('button[type=submit]'),
    ]);

    for (const locale of ['en', 'ar']) {
        await setLocale(locale);

        for (const width of [375, 768, 1024, 1440]) {
            for (const sidebar of ['true', 'false']) {
                for (const touch of [false, true]) {
                    await page.setCookie({
                        name: 'sidebar_state',
                        value: sidebar,
                        url: base,
                    });
                    await page.setViewport({
                        width,
                        height: 800,
                        hasTouch: touch,
                    });
                    await go('/dashboard');

                    const { outside, sideways } = await measure();
                    const label = `${locale} ${width}px, sidebar ${sidebar === 'true' ? 'open' : 'collapsed'}, ${touch ? 'touch' : 'mouse'}`;

                    check(
                        outside.length === 0,
                        `${label}: every top bar control on screen${outside.length > 0 ? ` (outside: ${outside.join(', ')})` : ''}`,
                    );
                    check(!sideways, `${label}: no sideways scroll`);

                    if (shots && width === 768) {
                        await page.screenshot({
                            path: `${shots}/topbar-${locale}-768-${sidebar === 'true' ? 'open' : 'collapsed'}-${touch ? 'touch' : 'mouse'}.png`,
                            clip: { x: 0, y: 0, width, height: 96 },
                        });
                    }
                }
            }
        }
    }
} catch (error) {
    check(false, `unexpected error: ${error.stack}`);
} finally {
    await setLocale('en').catch(() => {});
    await browser.close();
}

if (failures.length > 0) {
    console.log(`\n${failures.length} check(s) failed`);
    process.exit(1);
}

console.log('\nAll checks passed');
