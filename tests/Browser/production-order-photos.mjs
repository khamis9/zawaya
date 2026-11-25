/*
 * Bedroom production order: each box's saved photos in the edit sheet.
 *
 *   node tests/Browser/production-order-photos.mjs
 *
 * Environment: APP_URL (default http://localhost:8000), LOGIN_PASSWORD (default
 * "password", the DemoSeeder password), SHOTS (a folder for screenshots),
 * HEADFUL=1 to watch. Needs the demo data and a built frontend.
 *
 * As the demo admin (in whichever language they use) it adds a bedroom order with two boxes to the
 * first active preform, a photo on the first box only, opens the edit sheet
 * and checks the photo shows in that box and nowhere else. It then removes the
 * photo in the sheet, saves, and checks the server dropped it. The order is
 * deleted at the end. Exits non-zero when anything fails.
 */
import { mkdirSync } from 'node:fs';
import puppeteer from 'puppeteer';

const base = process.env.APP_URL ?? 'http://localhost:8000';
const password = process.env.LOGIN_PASSWORD ?? 'password';
const shots = process.env.SHOTS;
const orderName = `Photo check ${Date.now()}`;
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

const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

const browser = await puppeteer.launch({
    headless: process.env.HEADFUL ? false : 'shell',
});
const page = await (await browser.createBrowserContext()).newPage();
await page.setViewport({ width: 1024, height: 900 });
page.on('pageerror', (error) => check(false, `page error: ${error.stack}`));

const go = (path) => page.goto(`${base}${path}`, { waitUntil: 'networkidle0' });

/** Same-origin request from the page, redirects not followed. */
const send = (method, path) =>
    page.evaluate(
        async (method, path) =>
            (
                await fetch(path, {
                    method,
                    redirect: 'manual',
                    headers: { Accept: 'application/json' },
                })
            ).status,
        method,
        path,
    );

/** The order as the page receives it (its props, through Inertia). */
const orderProps = (orderId) =>
    page.evaluate(async (orderId) => {
        const initial = JSON.parse(
            document.querySelector('script[data-page]').textContent,
        );
        const response = await fetch(`/production-orders/${orderId}`, {
            headers: {
                Accept: 'application/json',
                'X-Inertia': 'true',
                'X-Inertia-Version': initial.version,
            },
        });

        return (await response.json()).props.order;
    }, orderId);

/** A UI string in the signed-in user's language, read from the page. */
const label = (key) =>
    page.evaluate((key) => {
        const { props } = JSON.parse(
            document.querySelector('script[data-page]').textContent,
        );

        return props.translations[key];
    }, key);

let orderId = null;

try {
    await go('/login');
    await page.type('input[name=email]', 'admin.demo@zawaya.test');
    await page.type('input[name=password]', password);
    await Promise.all([
        page.waitForFunction(() => location.pathname === '/dashboard', {
            timeout: 20000,
        }),
        page.click('button[type=submit]'),
    ]);

    await go('/preforms');
    const preformPath = await page.evaluate(() =>
        [...document.querySelectorAll('main a[href]')]
            .map((link) => new URL(link.href).pathname)
            .find((path) => /^\/preforms\/\d+$/.test(path)),
    );
    check(Boolean(preformPath), 'an active preform to add the order to');
    await go(preformPath);

    // A bedroom order: a photo on the first box, none on the second.
    orderId = await page.evaluate(
        async (preformPath, name) => {
            const canvas = document.createElement('canvas');
            canvas.width = 64;
            canvas.height = 64;
            const context = canvas.getContext('2d');
            context.fillStyle = '#CA9768';
            context.fillRect(0, 0, 64, 64);
            const photo = await new Promise((resolve) =>
                canvas.toBlob(resolve, 'image/png'),
            );

            const data = new FormData();
            data.append('type', 'bedroom');
            data.append('model_name', name);
            data.append('items[0][name]', 'Bed');
            data.append('items[0][quantity]', '1');
            data.append('items[0][images][0]', photo, 'bed.png');
            data.append('items[1][name]', 'Wardrobe');
            data.append('items[1][quantity]', '1');
            await fetch(`${preformPath}/production-orders`, {
                method: 'POST',
                body: data,
                redirect: 'manual',
                headers: { Accept: 'application/json' },
            });

            const initial = JSON.parse(
                document.querySelector('script[data-page]').textContent,
            );
            const response = await fetch(preformPath, {
                headers: {
                    Accept: 'application/json',
                    'X-Inertia': 'true',
                    'X-Inertia-Version': initial.version,
                    'X-Inertia-Partial-Component': initial.component,
                    'X-Inertia-Partial-Data': 'production_orders',
                },
            });
            const { props } = await response.json();

            return (
                props.production_orders.find(
                    (order) => order.model_name === name,
                )?.id ?? null
            );
        },
        preformPath,
        orderName,
    );
    check(orderId !== null, 'the bedroom order with a box photo saved');

    await go(`/production-orders/${orderId}`);
    const [editText, removeText, saveText] = [
        await label('common.edit'),
        await label('images.remove'),
        await label('common.save'),
    ];
    const edit = await page.evaluateHandle(
        (text) =>
            [...document.querySelectorAll('main button, main a')].find(
                (element) => element.textContent.trim() === text,
            ),
        editText,
    );
    await edit.asElement().click();
    await page.waitForSelector('[role=dialog][data-state=open]');
    await pause(600);

    // Photos per box: the saved one is in the first box only.
    const perBox = await page.evaluate(() =>
        [
            ...document.querySelectorAll(
                '[role=dialog] form fieldset > div.rounded-lg.border',
            ),
        ].map((box) => box.querySelectorAll('img[src*="/storage/"]').length),
    );
    check(
        perBox.length === 2 && perBox[0] === 1 && perBox[1] === 0,
        `the edit sheet shows the first box's saved photo (photos per box: ${JSON.stringify(perBox)})`,
    );

    if (shots) {
        await page.screenshot({ path: `${shots}/bedroom-sheet.png` });
    }

    // Remove it in the sheet and save.
    await page.evaluate(
        (text) =>
            [...document.querySelectorAll('[role=dialog] button')]
                .find((button) => button.textContent.includes(text))
                ?.click(),
        removeText,
    );
    await page.evaluate(
        (text) =>
            [...document.querySelectorAll('[role=dialog] button')]
                .find((button) => button.textContent.trim() === text)
                ?.click(),
        saveText,
    );
    await page.waitForFunction(
        () => document.querySelector('[role=dialog][data-state=open]') === null,
        { timeout: 20000 },
    );

    const saved = await orderProps(orderId);
    check(
        saved.items.length === 2 &&
            saved.items.every((item) => item.images.length === 0),
        'removing the box photo in the sheet removes it on the server',
    );
} catch (error) {
    check(false, `unexpected error: ${error.stack}`);
} finally {
    if (orderId !== null) {
        await send('DELETE', `/production-orders/${orderId}`);
        await send('DELETE', `/production-orders/${orderId}/purge`);
    }

    await browser.close();
}

if (failures.length > 0) {
    console.log(`\n${failures.length} check(s) failed`);
    process.exit(1);
}

console.log('\nAll checks passed');
