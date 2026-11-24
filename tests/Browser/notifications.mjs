/*
 * Notifications and the weekly plan in a real browser:
 *
 *   node tests/Browser/notifications.mjs
 *
 * Needs the app on APP_URL (default http://localhost:8000) with the demo users,
 * a built frontend, a running queue worker (`php artisan queue:work`; on
 * Windows with OPENSSL_CONF set, see CLAUDE.md), VAPID keys in .env, internet
 * access (the push goes through Google's push service) and a weekly plan for
 * WEEK (default 2026-11-30: `php artisan weekly-plan:generate --week=2026-11-30`).
 * It uses full Chrome in headless mode: the headless shell has no push service.
 * Environment: LOGIN_PASSWORD (default "password"), SHOTS (a folder for
 * screenshots), CHROME_PATH (an installed Chrome, when Puppeteer's own isn't
 * downloaded), HEADFUL=1 to watch.
 *
 * As the admin (English, 1024px): turns notifications on for this browser,
 * sends a test notification, waits for the service worker to show it, and
 * checks that the bell's count goes up and its list shows the entry. As the
 * Arabic sales user (375px and 1024px): the weekly plan page is right to left
 * with the sales sections only, and its print is Arabic. As the factory user:
 * only the factory and warehouse sections, and no amount anywhere, on the
 * page or in print. Exits non-zero when anything fails.
 */
import { mkdirSync } from 'node:fs';
import puppeteer from 'puppeteer';

const base = process.env.APP_URL ?? 'http://localhost:8000';
const password = process.env.LOGIN_PASSWORD ?? 'password';
const shots = process.env.SHOTS;
const week = process.env.WEEK ?? '2026-11-30';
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
    headless: process.env.HEADFUL ? false : true,
    // Any installed Chrome works (CHROME_PATH), e.g. the one in Program Files.
    executablePath: process.env.CHROME_PATH || undefined,
});

// Chrome has no push in incognito contexts, so the push checks use the default one.
async function newPage(width = 1024, height = 900, { incognito = true } = {}) {
    const context = incognito
        ? await browser.createBrowserContext()
        : browser.defaultBrowserContext();
    await context.overridePermissions(base, ['notifications']);
    const page = await context.newPage();

    await page.setViewport({ width, height });
    await page.emulateMediaFeatures([
        { name: 'prefers-color-scheme', value: 'light' },
    ]);
    page.on('pageerror', (error) => check(false, `page error: ${error.stack}`));
    page.on('console', (message) => {
        if (message.type() === 'error') {
            console.log(`console error: ${message.text()}`);
        }
    });

    return page;
}

async function login(page, email) {
    await page.goto(`${base}/login`, { waitUntil: 'networkidle0' });
    await page.type('input[name=email]', email);
    await page.type('input[name=password]', password);
    await Promise.all([
        page.waitForFunction(() => location.pathname === '/dashboard', {
            timeout: 20000,
        }),
        page.click('button[type=submit]'),
    ]);
}

const shot = async (page, name) => {
    if (shots) {
        await page.screenshot({ path: `${shots}/${name}.png`, fullPage: true });
    }
};

// Headless Chrome delivers no mouse input to pages of its default (non-incognito)
// context, the only one with push, so the admin's buttons are pressed as DOM
// clicks: the same React handlers, service worker and server run.
const press = (page, selector) =>
    page.$eval(selector, (element) => element.click());

const bellCount = (page) =>
    page
        .$eval('[data-test=notification-count]', (el) => Number(el.textContent))
        .catch(() => 0);

try {
    /* Push and the bell, as the admin. */
    const admin = await newPage(1024, 900, { incognito: false });
    await login(admin, 'admin.demo@zawaya.test');
    await admin.goto(`${base}/settings/notifications`, {
        waitUntil: 'networkidle0',
    });

    await admin.waitForSelector('[data-test=enable-push]:not([disabled])', {
        timeout: 15000,
    });
    await press(admin, '[data-test=enable-push]');
    const subscribed = await admin
        .waitForFunction(
            () => !document.querySelector('[data-test=enable-push]'),
            { timeout: 30000 },
        )
        .then(() => true)
        .catch(() => false);
    check(
        subscribed,
        'notifications turn on for this browser (subscribed with the VAPID key)',
    );

    const endpoint = await admin.evaluate(async () => {
        const registration = await navigator.serviceWorker.ready;
        const subscription = await registration.pushManager.getSubscription();

        return subscription?.endpoint ?? null;
    });
    check(
        endpoint !== null,
        `the browser holds a push subscription (${endpoint?.slice(0, 40)}...)`,
    );
    await shot(admin, 'settings-notifications-en');

    const before = await bellCount(admin);
    await press(admin, '[data-test=send-test-notification]');

    const shown = await admin
        .waitForFunction(
            async () => {
                const registration = await navigator.serviceWorker.ready;

                return (await registration.getNotifications()).length > 0;
            },
            { timeout: 60000, polling: 1000 },
        )
        .then(() => true)
        .catch(() => false);
    check(shown, 'the test push arrives and the service worker shows it');

    const notification = await admin.evaluate(async () => {
        const registration = await navigator.serviceWorker.ready;
        const [first] = await registration.getNotifications();

        return first
            ? { title: first.title, body: first.body, url: first.data?.url }
            : null;
    });
    check(
        notification?.body === 'Notifications work on this device.',
        `push text in the admin's language: ${JSON.stringify(notification)}`,
    );

    const bellUp = await admin
        .waitForFunction(
            (previous) =>
                Number(
                    document.querySelector('[data-test=notification-count]')
                        ?.textContent ?? 0,
                ) > previous,
            { timeout: 20000 },
            before,
        )
        .then(() => true)
        .catch(() => false);
    check(bellUp, `the bell's count goes up without reloading (was ${before})`);

    await press(admin, '[data-test=notification-bell]');
    const listed = await admin
        .waitForFunction(
            () =>
                document.body.innerText.includes(
                    'Notifications work on this device.',
                ),
            {
                timeout: 10000,
            },
        )
        .then(() => true)
        .catch(() => false);
    check(listed, 'the bell lists the test notification');
    await shot(admin, 'bell-en');
    await admin.close();

    /* The weekly plan in Arabic, as sales. */
    for (const width of [375, 1024]) {
        const sales = await newPage(width);
        await login(sales, 'sales@zawaya.test');
        await sales.goto(`${base}/weekly-plan?week=${week}`, {
            waitUntil: 'networkidle0',
        });

        const page = await sales.evaluate(() => ({
            dir: document.documentElement.dir,
            sections: [...document.querySelectorAll('section[id^=plan-]')].map(
                (el) => el.id,
            ),
            overflow: document.documentElement.scrollWidth > window.innerWidth,
        }));
        check(page.dir === 'rtl', `weekly plan is right to left at ${width}px`);
        check(
            JSON.stringify(page.sections) ===
                JSON.stringify([
                    'plan-factory',
                    'plan-deliveries',
                    'plan-maintenance',
                    'plan-warehouse',
                ]),
            `sales sees its sections at ${width}px: ${page.sections.join(', ')}`,
        );
        check(!page.overflow, `no sideways scroll at ${width}px`);
        await shot(sales, `weekly-plan-ar-${width}`);

        if (width === 1024) {
            await sales.goto(`${base}/print/weekly-plan/${week}`, {
                waitUntil: 'networkidle0',
            });
            const print = await sales.evaluate(() => ({
                lang: document.documentElement.lang,
                sheets: document.querySelectorAll('[data-sheet]').length,
                title: document.querySelector('h1')?.textContent ?? '',
            }));
            check(
                print.lang === 'ar' &&
                    print.sheets === 4 &&
                    print.title.includes('خطة الأسبوع'),
                `the print is Arabic with one sheet per section: ${JSON.stringify(print)}`,
            );
            await shot(sales, 'weekly-plan-print-ar');
        }

        await sales.browserContext().close();
    }

    /* The factory: its sections only, never money. */
    const factory = await newPage(768);
    await login(factory, 'factory@zawaya.test');
    await factory.goto(`${base}/weekly-plan?week=${week}`, {
        waitUntil: 'networkidle0',
    });
    const factoryPage = await factory.evaluate(() => ({
        sections: [...document.querySelectorAll('section[id^=plan-]')].map(
            (el) => el.id,
        ),
        text:
            document.querySelector('main')?.innerText ??
            document.body.innerText,
    }));
    check(
        JSON.stringify(factoryPage.sections) ===
            JSON.stringify(['plan-factory', 'plan-warehouse']),
        `the factory sees the factory and warehouse only: ${factoryPage.sections.join(', ')}`,
    );
    check(!factoryPage.text.includes('$'), "no amount on the factory's plan");
    await shot(factory, 'weekly-plan-factory');

    await factory.goto(`${base}/print/weekly-plan/${week}`, {
        waitUntil: 'networkidle0',
    });
    const factoryPrint = await factory.evaluate(() => document.body.innerText);
    check(!factoryPrint.includes('$'), "no amount on the factory's print");
    await factory.browserContext().close();
} finally {
    await browser.close();
}

if (failures.length > 0) {
    console.log(`\n${failures.length} check(s) failed.`);
    process.exit(1);
}

console.log('\nAll checks passed.');
