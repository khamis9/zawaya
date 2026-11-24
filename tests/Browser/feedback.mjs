/*
 * Regression check for the client feedback round, in a real browser (768px wide,
 * Arabic, light theme):
 *
 *   node tests/Browser/feedback.mjs
 *
 * Environment: APP_URL (default http://localhost:8000), LOGIN_PASSWORD (default
 * "password", the DemoSeeder password), SHOTS (a folder: screenshots are saved
 * there), SEARCH_TERMS (comma separated, a few short terms that match demo records),
 * HEADFUL=1 to watch. Needs the demo data and a built frontend.
 *
 * It checks, as the Arabic sales user: a maintenance request saves with no visit
 * date (and the visit date field shows no "required" error); an item can be
 * marked sold only with a customer, and shows the customer; moving an item to
 * the warehouse makes a stock item that can be returned to the showroom; the
 * catalog grid never says "from"; the supplier form has the contact person field
 * right after the name. As admin and as the factory user: the search palette
 * shows money to the admin only. Exits non-zero when anything fails.
 */
import { mkdirSync } from 'node:fs';
import puppeteer from 'puppeteer';

const base = process.env.APP_URL ?? 'http://localhost:8000';
const password = process.env.LOGIN_PASSWORD ?? 'password';
const shots = process.env.SHOTS;
const searchTerms = (process.env.SEARCH_TERMS ?? 'ma,an,er,il,al,or').split(
    ',',
);
const searchTerm = searchTerms[0];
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

async function newPage(width = 768, height = 1024) {
    const context = await browser.createBrowserContext();
    const page = await context.newPage();

    await page.setViewport({ width, height });
    await page.emulateMediaFeatures([
        { name: 'prefers-color-scheme', value: 'light' },
    ]);
    page.on('pageerror', (error) => check(false, `page error: ${error.stack}`));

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
        await page.screenshot({ path: `${shots}/${name}.png` });
    }
};

const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** Click the button or link whose text contains `text`. */
async function clickText(page, text, selector = 'button, a, [role=menuitem]') {
    const handle = await page.evaluateHandle(
        (text, selector) =>
            [...document.querySelectorAll(selector)].find(
                (element) =>
                    element.textContent.includes(text) &&
                    element.getClientRects().length > 0,
            ) ?? null,
        text,
        selector,
    );
    const element = handle.asElement();

    if (!element) {
        throw new Error(`Nothing to click with the text "${text}"`);
    }

    await element.click();
}

/** The control of the label that says `text` inside the open dialog or sheet. */
async function controlOfLabel(page, text) {
    const handle = await page.evaluateHandle((text) => {
        const scope =
            document.querySelector('[role=dialog][data-state=open]') ??
            document;
        const label = [...scope.querySelectorAll('label')].find((item) =>
            item.textContent.includes(text),
        );

        return label ? document.getElementById(label.htmlFor) : null;
    }, text);

    return handle.asElement();
}

/** Open a combobox by its label, search and choose the first result. */
async function pick(page, labelText, query) {
    const control = await controlOfLabel(page, labelText);

    if (!control) {
        throw new Error(`No field labelled "${labelText}"`);
    }

    await control.click();
    await pause(200);
    await page.keyboard.type(query, { delay: 30 });
    await page.waitForSelector('[cmdk-item]', { timeout: 8000 });
    await pause(400);
    await page.click('[cmdk-item]');
    await pause(300);
}

/** Open the first card of a grid and wait for its page. */
async function openFirstItem(page) {
    await Promise.all([
        page.waitForFunction(
            () =>
                /\/(showroom-display|warehouse\/stock)\/\d+$/.test(
                    location.pathname,
                ),
            { timeout: 15000 },
        ),
        page.click('article a'),
    ]);
    await pause(800);
}

/** Switch the signed-in user's language (saved on the user). */
async function setLocale(page, locale) {
    await page.evaluate(async (locale) => {
        await fetch('/locale', {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify({ locale }),
        });
    }, locale);
    await page.reload({ waitUntil: 'networkidle0' });
}

const bodyText = (page) => page.evaluate(() => document.body.innerText);

try {
    // ---- Arabic sales user -------------------------------------------------
    const page = await newPage();
    await login(page, 'sales@zawaya.test');

    // 1. A maintenance request without a visit date.
    await page.goto(`${base}/maintenance`, { waitUntil: 'networkidle0' });
    await clickText(page, 'طلب صيانة جديد');
    await page.waitForSelector('[role=dialog][data-state=open]');
    await pick(page, 'الزبون', 'a');
    await page.type('textarea', 'اختبار بدون تاريخ زيارة');
    // Touch the visit date and leave it empty: this sent null and failed as "required".
    const visit = await controlOfLabel(page, 'تاريخ الزيارة');
    await visit.click();
    await page.keyboard.press('Tab');
    await pause(300);
    await shot(page, '1-maintenance-form');
    check(
        !(await bodyText(page)).includes('هذا الحقل مطلوب'),
        'maintenance form: an empty visit date shows no "required" error',
    );
    await clickText(page, 'حفظ', '[role=dialog] button');
    await pause(1500);
    check(
        (await page.$('[role=dialog][data-state=open]')) === null,
        'maintenance form: saved without a visit date (the sheet closed)',
    );
    await shot(page, '1-maintenance-saved');

    // 2. Mark as sold needs a customer; then it shows the customer.
    await page.goto(`${base}/showroom-display`, { waitUntil: 'networkidle0' });
    await openFirstItem(page);
    await clickText(page, 'تحديد كمُباع');
    await page.waitForSelector('[role=dialog][data-state=open]');
    await clickText(page, 'تحديد كمُباع', '[role=dialog] button[type=submit]');
    await pause(500);
    check(
        (await bodyText(page)).includes('هذا الحقل مطلوب'),
        'mark as sold: asks for the customer',
    );
    await pick(page, 'بيع إلى', 'a');
    await shot(page, '2-sold-dialog');
    await clickText(page, 'تحديد كمُباع', '[role=dialog] button[type=submit]');
    await pause(1500);
    const soldPage = await bodyText(page);
    check(
        soldPage.includes('بيع إلى'),
        'mark as sold: the item page shows the customer',
    );
    await shot(page, '2-sold-item');
    // Put it back so the check can run again.
    await clickText(page, 'إعادة إلى العرض');
    await page.waitForSelector('[role=dialog][data-state=open]');
    await clickText(
        page,
        'إعادة إلى العرض',
        '[role=dialog] button[type=submit]',
    );
    await pause(1200);

    // 3. Move to the warehouse, then return it from the stock item.
    await page.goto(`${base}/showroom-display`, { waitUntil: 'networkidle0' });
    await openFirstItem(page);
    const itemUrl = page.url();
    await clickText(page, 'نقل إلى المستودع');
    await page.waitForSelector('[role=dialog][data-state=open]');
    await shot(page, '3-move-dialog');
    await clickText(
        page,
        'نقل إلى المستودع',
        '[role=dialog] button[type=submit]',
    );
    await pause(1500);
    check(
        (await bodyText(page)).includes('نُقل إلى المستودع'),
        'move to warehouse: the item shows "moved to warehouse"',
    );
    await shot(page, '3-moved-item');
    await Promise.all([
        page.waitForFunction(
            () => location.pathname.includes('/warehouse/stock/'),
            { timeout: 15000 },
        ),
        page.click('main a[href*="/warehouse/stock/"]'),
    ]);
    await pause(800);
    check(
        page.url().includes('/warehouse/stock/'),
        'move to warehouse: the stock item exists and links back',
    );
    await shot(page, '3-stock-item');
    await clickText(page, 'إعادة إلى الصالة');
    await page.waitForSelector('[role=dialog][data-state=open]');
    await clickText(
        page,
        'إعادة إلى الصالة',
        '[role=dialog] button[type=submit]',
    );
    await pause(1500);
    await page.goto(itemUrl, { waitUntil: 'networkidle0' });
    check(
        (await bodyText(page)).includes('معروض'),
        'return to showroom: the display item is on display again',
    );
    await shot(page, '3-returned-item');

    // 4. Catalog prices: one price, never "from".
    await page.goto(`${base}/models`, { waitUntil: 'networkidle0' });
    await shot(page, '4-models-grid');
    check(
        !(await bodyText(page)).includes('ابتداءً من'),
        'catalog grid: no "from" price',
    );
    await page.goto(`${base}/models?view=table`, { waitUntil: 'networkidle0' });
    check(
        !(await bodyText(page)).includes('ابتداءً من'),
        'catalog table: no "from" price',
    );

    // 5. The supplier form (admin only; shown in Arabic): contact person right after the name.
    const adminPage = await newPage();
    await login(adminPage, 'admin.demo@zawaya.test');
    await setLocale(adminPage, 'ar');
    await adminPage.goto(`${base}/suppliers`, { waitUntil: 'networkidle0' });
    await clickText(adminPage, 'مورّد جديد');
    await adminPage.waitForSelector('[role=dialog][data-state=open]');
    await pause(400);
    const labels = await adminPage.evaluate(() =>
        [...document.querySelectorAll('[role=dialog] label')].map((label) =>
            label.textContent.replace('*', '').trim(),
        ),
    );
    await shot(adminPage, '5-supplier-form');
    check(
        labels[1] === 'الشخص المسؤول' && labels[0] !== labels[1],
        `supplier form: "الشخص المسؤول" comes right after the name (${labels.slice(0, 3).join(' | ')})`,
    );

    // ---- Search: money for the admin, none for the factory ------------------
    const search = async (email, name) => {
        const searchPage = await newPage();

        await login(searchPage, email);

        if (email.startsWith('admin')) {
            await setLocale(searchPage, 'ar');
        }

        // Several short terms, so every module has a match somewhere.
        const keys = new Set();

        for (const term of searchTerms) {
            const result = await searchPage.evaluate(async (term) => {
                const response = await fetch(
                    `/search?q=${encodeURIComponent(term)}`,
                    { headers: { Accept: 'application/json' } },
                );

                return response.json();
            }, term);

            for (const group of result.groups) {
                for (const item of group.items) {
                    Object.keys(item).forEach((key) => keys.add(key));
                }
            }
        }

        await searchPage.keyboard.down('Control');
        await searchPage.keyboard.press('k');
        await searchPage.keyboard.up('Control');
        await searchPage.keyboard.type(searchTerm, { delay: 30 });
        await pause(1500);
        await shot(searchPage, `6-search-${name}`);
        await searchPage.close();

        return keys;
    };

    const adminKeys = await search('admin.demo@zawaya.test', 'admin');
    check(
        ['total', 'remaining', 'balance', 'price'].every((key) =>
            adminKeys.has(key),
        ),
        `search: the admin sees money (${[...adminKeys].join(', ')})`,
    );
    const factoryKeys = await search('factory@zawaya.test', 'factory');
    check(
        !['total', 'remaining', 'balance', 'price'].some((key) =>
            factoryKeys.has(key),
        ),
        'search: the factory sees no money',
    );
    const salesKeys = await search('sales@zawaya.test', 'sales');
    check(
        !salesKeys.has('balance'),
        'search: sales sees no customer or supplier balance',
    );
    // Leave the demo admin the way it was (English).
    await setLocale(adminPage, 'en');
} catch (error) {
    check(false, `script error: ${error.message}`);
} finally {
    await browser.close();
}

if (failures.length > 0) {
    console.log(`\n${failures.length} check(s) failed`);
    process.exit(1);
}

console.log('\nall checks passed');
