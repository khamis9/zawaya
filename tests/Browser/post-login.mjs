/*
 * Regression check: the first page after a fresh login must respond at once.
 *
 *   node tests/Browser/post-login.mjs
 *
 * Environment: APP_URL (default http://localhost:8000), LOGIN_EMAIL (one
 * account instead of the English and Arabic demo users), LOGIN_PASSWORD (default "password", the DemoSeeder
 * password), RUNS (default 6), ONLY (one variant name such as "ar 375"),
 * HEADFUL=1 to watch.
 *
 * Each run uses a clean browser context (no cookies, storage or cache), logs in
 * through the form, and acts on the dashboard immediately, with no waiting for
 * idle: it checks that nothing blocks the pointer (body pointer-events, an open
 * modal layer, a stuck overlay), that a sidebar link under the pointer is the
 * element hit, that clicking it navigates, and that no page error or
 * hydration warning was logged. Exits non-zero when any run fails.
 */
import puppeteer from 'puppeteer';

const base = process.env.APP_URL ?? 'http://localhost:8000';
const password = process.env.LOGIN_PASSWORD ?? 'password';
const runs = Number(process.env.RUNS ?? 6);

// The demo accounts' own languages decide the UI language: admin.demo@ is
// English, sales@ is Arabic. LOGIN_EMAIL runs only that account.
const english = process.env.LOGIN_EMAIL ?? 'admin.demo@zawaya.test';
const arabic = process.env.LOGIN_EMAIL ?? 'sales@zawaya.test';
const variants = [
    { name: 'en 1440', width: 1440, height: 900, email: english },
    { name: 'ar 1440', width: 1440, height: 900, email: arabic },
    { name: 'en 768', width: 768, height: 1024, email: english },
    { name: 'ar 375', width: 375, height: 812, email: arabic },
];

// The login form allows 5 attempts a minute per account, successful or not, so
// wait when an account has been used 5 times in the last minute.
const used = new Map();
async function respectLoginThrottle(account) {
    const times = (used.get(account) ?? []).filter(
        (at) => Date.now() - at < 61000,
    );

    if (times.length >= 5) {
        await new Promise((resolve) =>
            setTimeout(resolve, 61000 - (Date.now() - times[0])),
        );
    }

    used.set(account, [
        ...times.filter((at) => Date.now() - at < 61000),
        Date.now(),
    ]);
}

const only = process.env.ONLY;
const browser = await puppeteer.launch({
    headless: process.env.HEADFUL ? false : 'shell',
});
const failures = [];

for (const variant of variants.filter((v) => !only || v.name === only)) {
    for (let run = 1; run <= runs; run++) {
        const label = `${variant.name} #${run}`;
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        const problems = [];

        await page.setViewport({
            width: variant.width,
            height: variant.height,
        });
        page.on('pageerror', (error) =>
            problems.push(`pageerror: ${error.message}`),
        );
        page.on('console', (message) => {
            const text = message.text();

            if (
                message.type() === 'error' ||
                /hydrat|did not match|mismatch/i.test(text)
            ) {
                problems.push(
                    `console ${message.type()}: ${text.slice(0, 200)}`,
                );
            }
        });

        try {
            await respectLoginThrottle(variant.email);
            await page.goto(`${base}/login`, { waitUntil: 'networkidle0' });

            await page.type('input[name=email]', variant.email);
            await page.type('input[name=password]', password);
            await Promise.all([
                page.waitForFunction(() => location.pathname === '/dashboard', {
                    timeout: 15000,
                }),
                page.click('button[type=submit]'),
            ]);

            // Act at once: no waiting for idle.
            const state = await page.evaluate(() => {
                const body = getComputedStyle(document.body);
                const link = document.querySelector(
                    '[data-sidebar="sidebar"] a[href$="/customers"], [data-slot="sidebar"] a[href$="/customers"]',
                );
                const rect = link?.getBoundingClientRect();
                const visible = rect && rect.width > 0 && rect.height > 0;
                const hit = visible
                    ? document.elementFromPoint(
                          rect.left + rect.width / 2,
                          rect.top + rect.height / 2,
                      )
                    : null;

                return {
                    pointerEvents: body.pointerEvents,
                    scrollLocked:
                        document.body.hasAttribute('data-scroll-locked'),
                    modalLayers: document.querySelectorAll(
                        '[role=dialog][data-state=open], [data-radix-popper-content-wrapper]',
                    ).length,
                    linkVisible: Boolean(visible),
                    linkHit: Boolean(hit && link.contains(hit)),
                };
            });

            if (state.pointerEvents === 'none') {
                problems.push('body has pointer-events: none');
            }

            if (state.scrollLocked) {
                problems.push('body is scroll locked');
            }

            if (state.modalLayers > 0) {
                problems.push(`${state.modalLayers} modal layer(s) open`);
            }

            if (state.linkVisible && !state.linkHit) {
                problems.push('the sidebar link is covered by another element');
            }

            if (!state.linkVisible) {
                // Phones keep the sidebar in a sheet: open it with the top bar trigger.
                const trigger = await page.$('[data-sidebar="trigger"]');
                await trigger?.click();
            }

            const navLink = '[data-sidebar="sidebar"] a[href$="/customers"]';
            await page.waitForSelector(navLink, {
                visible: true,
                timeout: 5000,
            });
            await Promise.all([
                page.waitForFunction(() => location.pathname === '/customers', {
                    timeout: 8000,
                }),
                page.click(navLink),
            ]);

            const after = await page.evaluate(() => ({
                pointerEvents: getComputedStyle(document.body).pointerEvents,
                dialogs: document.querySelectorAll(
                    '[role=dialog][data-state=open]',
                ).length,
            }));

            // A phone's sheet closes on navigation, or the page behind it stays inert.
            if (after.pointerEvents === 'none' || after.dialogs > 0) {
                problems.push('the page behind a nav click is inert');
            }
        } catch (error) {
            problems.push(`did not respond: ${error.message.split('\n')[0]}`);
        }

        console.log(
            `${problems.length === 0 ? 'ok  ' : 'FAIL'} ${label}${problems.length ? `: ${problems.join('; ')}` : ''}`,
        );

        if (problems.length > 0) {
            failures.push(label);
        }

        await context.close();
    }
}

await browser.close();

if (failures.length > 0) {
    console.error(`\n${failures.length} run(s) failed.`);
    process.exit(1);
}
