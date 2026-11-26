/*
 * "Log in as" and admin-set passwords in a real browser (768px wide, Arabic):
 *
 *   node tests/Browser/impersonation.mjs
 *
 * Environment: APP_URL (default http://localhost:8000), LOGIN_PASSWORD (default
 * "password", the DemoSeeder password), SHOTS (a folder: screenshots are saved
 * there), HEADFUL=1 to watch. Needs the demo data and a built frontend.
 *
 * As the demo admin it creates a throwaway sales employee with a typed
 * password and logs in as them (banner at the top in light and dark, nothing
 * overlapping, no Users & roles), adds a living-room production
 * order with pieces without a size and prints it on one page without the
 * banner, returns, checks the timeline names both people, resets the password
 * with another typed one (confirming their own), signs in with it, switches on the "Password last
 * changed" column and saves a living-room model whose piece has no size. A run
 * that gets to the end archives the employee, removes what else it added and
 * leaves the admin in English. Exits non-zero when anything fails.
 */
import { mkdirSync } from 'node:fs';
import puppeteer from 'puppeteer';

const base = process.env.APP_URL ?? 'http://localhost:8000';
const password = process.env.LOGIN_PASSWORD ?? 'password';
const shots = process.env.SHOTS;
const admin = 'admin.demo@zawaya.test';
const stamp = Date.now();
const employee = {
    name: `موظف تجربة ${stamp}`,
    email: `browser.${stamp}@zawaya.test`,
    first: 'Typed-Password-2026!',
    second: 'Second-Password-2026!',
};
const orderName = `Browser check ${stamp}`;
const areaName = `Browser area ${stamp}`;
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
    page.on('console', (message) => {
        if (/hydrat/i.test(message.text())) {
            check(false, `console: ${message.text()}`);
        }
    });

    return page;
}

const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

const shot = async (page, name) => {
    if (shots) {
        await page.screenshot({ path: `${shots}/${name}.png` });
    }
};

const go = (page, path) =>
    page.goto(`${base}${path}`, { waitUntil: 'networkidle0' });

const bodyText = (page) => page.evaluate(() => document.body.innerText);

const waitForPath = (page, pattern) =>
    page.waitForFunction(
        (source) => new RegExp(source).test(location.pathname),
        { timeout: 20000 },
        pattern.source,
    );

async function login(page, email, secret = password) {
    await go(page, '/login');
    await page.type('input[name=email]', email);
    await page.type('input[name=password]', secret);
    await Promise.all([
        waitForPath(page, /^\/dashboard$/),
        page.click('button[type=submit]'),
    ]);
}

/**
 * A same-origin request from the page. Redirects are never followed: fetch
 * would repeat a DELETE or PUT on the page it is sent back to.
 */
const send = (page, method, path, body) =>
    page.evaluate(
        async (method, path, body) => {
            const options = {
                method,
                redirect: 'manual',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
            };

            if (body) {
                options.body = JSON.stringify(body);
            }

            return (await fetch(path, options)).status;
        },
        method,
        path,
        body ?? null,
    );

/** Click the visible button, link or menu item whose text contains `text`. */
async function clickText(page, text, selector = 'button, a, [role^=menuitem]') {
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

    const element = handle.asElement();

    if (!element) {
        throw new Error(`No field labelled "${text}"`);
    }

    return element;
}

async function fill(page, label, value) {
    const control = await controlOfLabel(page, label);

    await control.click({ count: 3 });
    await page.keyboard.type(value);
}

/** Whether the show/hide button covers the room kept for typing. */
const eyeCoversText = (page) =>
    page.evaluate(() => {
        const scope = document.querySelector('[role=dialog][data-state=open]');
        const eye = scope.querySelector('button[aria-pressed]');
        const input = eye.parentElement.querySelector('input');
        const box = input.getBoundingClientRect();
        const style = getComputedStyle(input);
        const start = box.left + parseFloat(style.paddingLeft);
        const end = box.right - parseFloat(style.paddingRight);
        const button = eye.getBoundingClientRect();

        return button.left < end - 1 && button.right > start + 1;
    });

/** Where the banner, the top bar and the sidebar sit, and any overflow. */
const layout = (page) =>
    page.evaluate(() => {
        const box = (selector) =>
            document.querySelector(selector)?.getBoundingClientRect() ?? null;
        const banner = box('[data-test=impersonation-banner]');
        const topbar = box('main header');
        const sidebar = box('[data-sidebar=sidebar]');
        const wrapper = box('[data-slot=sidebar-wrapper]');

        return {
            dir: document.documentElement.dir,
            banner: banner && { top: banner.top, bottom: banner.bottom },
            topbarTop: topbar?.top,
            sidebarTop: sidebar?.top,
            sidebarBottom: sidebar?.bottom,
            viewport: window.innerHeight,
            wider:
                document.documentElement.scrollWidth >
                document.documentElement.clientWidth,
            // The shell must end where the document does (no band under it).
            band:
                document.documentElement.scrollHeight -
                (wrapper.bottom + window.scrollY),
        };
    });

try {
    const page = await newPage();
    await login(page, admin);
    await send(page, 'PUT', '/locale', { locale: 'ar' });

    // ---- A new employee with a typed password ------------------------------
    await go(page, '/admin/users');
    await clickText(page, 'مستخدم جديد');
    await page.waitForSelector('[role=dialog][data-state=open]');
    await pause(400);
    await fill(page, 'الاسم الكامل', employee.name);
    await fill(page, 'البريد الإلكتروني', employee.email);

    await page.click('[data-test=generate-password]');
    await pause(200);
    const generated = await (
        await controlOfLabel(page, 'كلمة المرور')
    ).evaluate((input) => ({ value: input.value, type: input.type }));
    check(
        generated.value.length >= 16 && generated.type === 'text',
        'new user: a generated password fills the field and is shown',
    );

    await fill(page, 'كلمة المرور', employee.first);
    check(
        (await bodyText(page)).includes('المطلوب:'),
        'new user: the password requirements are listed',
    );
    await shot(page, '1-new-user');
    await clickText(page, 'حفظ', '[role=dialog] button');
    await pause(1500);
    check(
        (await page.$('[role=dialog][data-state=open]')) === null,
        'new user: saved with the typed password',
    );

    // ---- Log in as them, from the list's row menu ---------------------------
    await go(page, `/admin/users?search=${stamp}`);
    await page.click('[data-test=user-actions]');
    await pause(300);
    await shot(page, '2-row-menu');
    await clickText(page, 'الدخول باسم', '[role=menuitem]');
    await page.waitForSelector('[role=dialog][data-state=open]');
    await pause(300);
    await fill(page, 'كلمة مرورك', 'not-my-password');
    check(
        !(await eyeCoversText(page)),
        'log in as: the eye button is clear of the typed password',
    );
    await clickText(page, 'تسجيل الدخول', '[role=dialog] button[type=submit]');
    await pause(1200);
    check(
        (await bodyText(page)).includes('كلمة المرور غير صحيحة'),
        'log in as: a wrong password is refused in the dialog',
    );
    await shot(page, '2-wrong-password');
    await fill(page, 'كلمة مرورك', password);
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle0' }),
        clickText(page, 'تسجيل الدخول', '[role=dialog] button[type=submit]'),
    ]);
    await pause(600);

    const banner = await bodyText(page);
    check(
        page.url().endsWith('/dashboard') &&
            banner.includes('أنت مسجّل الدخول باسم') &&
            banner.includes(employee.name) &&
            banner.includes('العودة إلى حسابي'),
        'banner: names the employee and offers the way back',
    );

    const at = await layout(page);
    check(at.dir === 'rtl', 'banner: the page is right to left');
    check(
        at.banner?.top === 0 && at.topbarTop >= at.banner.bottom,
        `layout: the banner is on top and the top bar below it (${JSON.stringify(at.banner)}, top bar ${at.topbarTop})`,
    );
    check(
        at.sidebarTop >= at.banner.bottom && at.sidebarBottom <= at.viewport,
        `layout: the sidebar fits under the banner (${at.sidebarTop} to ${at.sidebarBottom} of ${at.viewport})`,
    );
    check(!at.wider, 'layout: nothing is wider than the screen');
    check(
        Math.abs(at.band) <= 10,
        `layout: no band under the shell (${at.band})`,
    );
    await shot(page, '3-banner-light');

    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    await pause(300);
    const scrolled = await layout(page);
    check(
        scrolled.banner?.top === 0 &&
            scrolled.topbarTop >= scrolled.banner.bottom,
        'layout: the banner stays on top while scrolling',
    );

    await page.emulateMediaFeatures([
        { name: 'prefers-color-scheme', value: 'dark' },
    ]);
    await page.evaluate(() => {
        localStorage.setItem('appearance', 'dark');
        document.cookie = 'appearance=dark; path=/';
    });
    await go(page, '/dashboard');
    await shot(page, '3-banner-dark');
    check(
        await page.evaluate(() =>
            document.documentElement.classList.contains('dark'),
        ),
        'banner: checked in the dark theme too',
    );
    await page.evaluate(() => {
        localStorage.setItem('appearance', 'light');
        document.cookie = 'appearance=light; path=/';
    });
    await page.emulateMediaFeatures([
        { name: 'prefers-color-scheme', value: 'light' },
    ]);

    await page.setViewport({ width: 375, height: 800 });
    await go(page, '/dashboard');
    const phone = await layout(page);
    check(
        !phone.wider && phone.topbarTop >= phone.banner.bottom,
        'banner: fits a phone',
    );
    await shot(page, '3-banner-phone');
    await page.setViewport({ width: 768, height: 1024 });

    // ---- What the employee may not do --------------------------------------
    await go(page, '/dashboard');
    check(
        (await page.$('[data-sidebar=sidebar] a[href="/admin/users"]')) ===
            null,
        'impersonating: Users & roles is not in the menu',
    );
    await go(page, '/admin/users');
    const refused = await bodyText(page);
    check(
        refused.includes('403') && refused.includes('العودة إلى حسابي'),
        'impersonating: Users & roles is refused, with the way back',
    );
    await shot(page, '4-refused');
    await go(page, '/settings/profile');
    check(
        (await page.$('a[href="/settings/security"]')) === null &&
            (await page.$eval('input[name=email]', (input) => input.readOnly)),
        'impersonating: no security settings, and the email is read only',
    );
    await shot(page, '4-profile');
    await go(page, '/settings/notifications');
    check(
        (await page.$('[data-test=enable-push]')) === null &&
            (await page.$('[data-test=send-test-notification]')) === null,
        'impersonating: no push controls for this device',
    );

    // ---- Work done as the employee: an area, a living-room order ------------
    const areaStatus = await send(page, 'POST', '/areas', { name: areaName });
    check(
        areaStatus === 201,
        'impersonating: an area is added as the employee',
    );

    await go(page, '/preforms');
    const preformPath = await page.evaluate(() =>
        [...document.querySelectorAll('main a[href]')]
            .map((link) => new URL(link.href).pathname)
            .find((path) => /^\/preforms\/\d+$/.test(path)),
    );
    await go(page, preformPath);
    await send(page, 'POST', `${preformPath}/production-orders`, {
        type: 'living_room',
        model_name: orderName,
        color: 'Sage',
        items: [
            { size_type: 'large', quantity: 1 },
            { size_type: 'medium', quantity: 2 },
            { name: 'كراسي', quantity: 6 },
            { name: 'Corner table', quantity: 1 },
        ],
    });
    await go(page, preformPath);
    // The preform's orders are a deferred prop: ask for it as Inertia does.
    const orderId = await page.evaluate(async (name) => {
        const initial = JSON.parse(
            document.querySelector('script[data-page]').textContent,
        );
        const response = await fetch(location.pathname, {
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
            props.production_orders.find((order) => order.model_name === name)
                ?.id ?? null
        );
    }, orderName);
    check(orderId !== null, 'living room: the order with unsized pieces saved');

    await go(page, `/production-orders/${orderId}`);
    const orderPage = await bodyText(page);
    check(
        orderPage.includes('كراسي') && orderPage.includes('Corner table'),
        'living room: the pieces without a size show under the size grid',
    );
    await shot(page, '5-order');
    await clickText(page, 'تعديل');
    await page.waitForSelector('[role=dialog][data-state=open]');
    await pause(500);
    check(
        (await bodyText(page)).includes('قطع بدون مقاس'),
        'living room: the sheet edits pieces without a size',
    );
    await shot(page, '5-order-sheet');
    await clickText(page, 'حفظ', '[role=dialog] button');
    await pause(1500);
    check(
        (await page.$('[role=dialog][data-state=open]')) === null,
        'living room: the sheet saves unchanged',
    );

    // ---- Printing never shows the banner ------------------------------------
    await go(page, `/print/production-orders/${orderId}`);
    await page.waitForSelector('html[data-ready="1"]', { timeout: 15000 });
    const printed = await bodyText(page);
    check(
        printed.includes('كراسي') && !printed.includes('العودة إلى حسابي'),
        'print: the order prints its unsized pieces and no banner',
    );
    await shot(page, '6-print');
    const pdf = Buffer.from(
        await page.pdf({ preferCSSPageSize: true }),
    ).toString('latin1');
    const pages = pdf.match(/\/Type\s*\/Page(?!s)/g)?.length ?? 0;
    check(
        pages === 1,
        `print: the Arabic living-room order is one page (${pages})`,
    );

    // ---- Return --------------------------------------------------------------
    await go(page, '/dashboard');
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle0' }),
        page.click('[data-test=stop-impersonation]'),
    ]);
    await pause(900);
    const returned = await bodyText(page);
    check(
        /\/admin\/users\/\d+$/.test(page.url()) &&
            (await page.$('[data-test=impersonation-banner]')) === null,
        'return: back in the admin account, on the employee page',
    );
    check(returned.includes('عدت إلى حسابك'), 'return: says the admin is back');
    check(
        returned.includes(`بواسطة ${employee.name} (بواسطة`),
        'timeline: shows the employee with the admin beside them',
    );
    await shot(page, '7-returned');
    const userPath = new URL(page.url()).pathname;

    // ---- Reset the password with a typed one --------------------------------
    await page.click('[data-test=impersonate] ~ button[aria-haspopup=menu]');
    await pause(300);
    await clickText(page, 'إعادة تعيين كلمة المرور', '[role=menuitem]');
    await page.waitForSelector('[role=dialog][data-state=open]');
    await pause(400);
    check(
        (await bodyText(page)).includes('لا يمكن قراءة كلمات المرور الحالية'),
        'reset: explains that passwords cannot be read',
    );
    await fill(page, 'كلمة المرور الجديدة', 'short');
    await clickText(
        page,
        'إعادة تعيين كلمة المرور',
        '[role=dialog] button[type=submit]',
    );
    await pause(500);
    check(
        (await bodyText(page)).includes('يجب أن تتضمن كلمة المرور'),
        'reset: a weak password is refused',
    );
    await fill(page, 'كلمة المرور الجديدة', employee.second);
    const field = await controlOfLabel(page, 'كلمة المرور الجديدة');
    const hidden = await field.evaluate((input) => input.type);
    await page.click('[role=dialog] button[aria-pressed]');
    const revealed = await field.evaluate((input) => input.type);
    check(
        hidden === 'password' && revealed === 'text',
        'reset: the typed password can be shown and hidden',
    );
    check(
        !(await eyeCoversText(page)),
        'reset: the eye button is clear of the typed password',
    );
    await shot(page, '8-reset-dialog');
    await clickText(
        page,
        'إعادة تعيين كلمة المرور',
        '[role=dialog] button[type=submit]',
    );
    // The administrator's own password is asked for first, over the form.
    const confirm = await page.waitForSelector(
        '[data-test=confirm-password-dialog] input',
        { timeout: 10000 },
    );
    await pause(400);
    await shot(page, '8-confirm-password');
    await confirm.type(password);
    await page.keyboard.press('Enter');
    await pause(2000);
    check(
        (await page.$('[role=dialog][data-state=open]')) === null,
        'reset: confirmed with the own password, then saved',
    );
    await go(page, userPath);
    // The date and "by" sit in separate boxes: read them as one line.
    const reset = (await bodyText(page)).replace(/\s+/g, ' ');
    check(
        /آخر تغيير لكلمة المرور \d{2}\/\d{2}\/\d{4} \d{2}:\d{2} بواسطة/.test(
            reset,
        ),
        'user page: shows when the password changed and by whom',
    );
    await shot(page, '8-user-page');

    const signedIn = await newPage();
    await login(signedIn, employee.email, employee.second);
    check(
        signedIn.url().endsWith('/dashboard') &&
            (await signedIn.$('[data-test=impersonation-banner]')) === null,
        'reset: the employee signs in with the new password, with no banner',
    );

    // ---- The optional column -------------------------------------------------
    await go(page, `/admin/users?search=${stamp}`);
    await page.click('[data-test=table-columns]');
    await pause(300);
    await clickText(page, 'آخر تغيير لكلمة المرور', '[role=menuitemcheckbox]');
    await pause(1500);
    check(
        page.url().includes('columns=password_changed') &&
            (await page.$$eval('th', (cells) =>
                cells.some((cell) =>
                    cell.textContent.includes('آخر تغيير لكلمة المرور'),
                ),
            )),
        'users list: the "Password last changed" column switches on',
    );
    await shot(page, '9-column');

    // ---- A living-room model with a piece that has no size -------------------
    await go(page, '/models');
    await clickText(page, 'موديل جديد');
    await page.waitForSelector('[role=dialog][data-state=open]');
    await pause(400);
    await fill(page, 'اسم الموديل', orderName);
    await clickText(page, 'إضافة قطعة', '[role=dialog] button');
    await pause(300);
    await fill(page, 'اسم القطعة', 'كراسي');
    await fill(page, 'سعر المفرّق', '1000');
    check(
        (await bodyText(page)).includes('بدون مقاس'),
        'model: a new living-room piece starts with "No size"',
    );
    await shot(page, '10-model-sheet');
    await clickText(page, 'حفظ', '[role=dialog] button');
    await pause(1800);
    check(
        (await page.$('[role=dialog][data-state=open]')) === null,
        'model: saved with a piece without a size',
    );
    await go(page, `/models?search=${stamp}&view=table`);
    const modelPath = await page.evaluate(() =>
        [...document.querySelectorAll('main a[href]')]
            .map((link) => new URL(link.href).pathname)
            .find((path) => /^\/models\/\d+$/.test(path)),
    );
    check(modelPath !== undefined, 'model: it is in the catalog');

    // ---- Tidy up -------------------------------------------------------------
    if (modelPath) {
        await send(page, 'DELETE', modelPath);
        await send(page, 'DELETE', `${modelPath}/purge`);
    }

    await send(page, 'DELETE', userPath);
    await send(page, 'DELETE', `/production-orders/${orderId}`);
    await send(page, 'DELETE', `/production-orders/${orderId}/purge`);
    const areas = await page.evaluate(
        async (name) =>
            (
                await fetch(`/areas/search?q=${encodeURIComponent(name)}`, {
                    headers: { Accept: 'application/json' },
                })
            ).json(),
        areaName,
    );

    for (const area of areas) {
        await send(page, 'DELETE', `/areas/${area.id}`);
    }

    await send(page, 'PUT', '/locale', { locale: 'en' });
} catch (error) {
    check(false, `script error: ${error.stack}`);
} finally {
    await browser.close();
}

if (failures.length > 0) {
    console.log(`\n${failures.length} check(s) failed`);
    process.exit(1);
}

console.log('\nall checks passed');
