# Zawaya: project guide

**Solo project: commit directly to main, no feature branches.**

Zawaya (زوايا) is the management system of **Zawaya Home Furniture**, a Lebanese furniture business with a showroom (الصالة) and a factory (المعمل) in the same hangar. It replaces paper and spreadsheets for sales contracts, factory orders, deliveries, stock, suppliers, maintenance and customer accounts.

- Users: **admin, sales, accounting, factory**. One showroom. Used on PC, tablet and phone.
- Currency: **USD only**. Customers are **retail** or **wholesale** (جملة: buy in quantity, different prices).
- Languages: **English (default) and Arabic** with full RTL. Every user picks their language.

## Domain glossary

| Arabic | English | Meaning |
|---|---|---|
| بروفورما | Preform | The core document: a proforma / sales contract. Customer, phone, address, order date, delivery date, lines (model name, notes, price), total, first payment, remaining balance, payment method (cash or Whish), seller. Numbered from 1. |
| نشطة / معلقة / مؤرشفة | Active / Pending / Archived | Preform states. *Pending*: the customer postponed. *Archived*: delivered (can be reopened). |
| طلب انتاج | Production order | Work order sent to the factory for a preform (one preform → one or more). Three layouts: **living room** (quantities per size, with length × depth and a side where the size has one), **bedroom** (one box per piece) and **generic** (pieces with quantities). Has colour, notes and uploaded images. |
| الصالة | Showroom | Where sales happen. |
| المعمل | Factory | Where furniture is made. |
| كشف تواصي الصالة | Showroom orders log | Running log of orders taken at the showroom. |
| جدول التوصيل | Delivery schedule | One delivery team; the schedule is editable. |
| طلبيات الموردين | Supplier orders | Date, items, price, and what we still owe the supplier. Sent to the supplier on WhatsApp with a PDF. |
| أصناف الموردين | Supplier items | Each supplier's catalog: what they sell us, with photos and prices. |
| المستودع | Warehouse | Ready stock + customer orders waiting for delivery. |
| الصيانة | Maintenance | After-sales requests, linked to the original order, no cost. |
| حسابات الزبائن | Customer accounts | Ledger per customer with manual instalments (admin/accounting only). |
| الموديلات والأسعار | Models & prices | Catalog with retail, wholesale and cost prices (**cost is admin-only**). |
| جملة / مفرّق | Wholesale / Retail | Customer types. |
| Whish | Whish | Lebanese mobile payment app; a payment method next to cash. |

Product categories (a list the client manages, see Categories and sizes) start as: living rooms (صالونات), bedrooms (غرف نوم), dining rooms (غرف سفرة), kitchens (مطابخ), tables (طاولات), curtains (ستائر), other (أخرى).

## Stack

- Laravel 13 (PHP 8.4), PostgreSQL, Fortify (login, 2FA, password confirmation), spatie/laravel-permission v8, spatie/laravel-activitylog v5, spatie/laravel-medialibrary v11 (photos, GD driver), spatie/browsershot v5 (PDF through headless Chromium and Puppeteer), Pest 5, Larastan, Pint.
- Inertia v3 + React 19 + TypeScript, Tailwind CSS v4, shadcn/ui (new-york, Radix), Wayfinder, TanStack Table v9, react-hook-form + zod v4, react-day-picker v10 (calendar), sonner.
- Tooling: Vite+ (`vp`): Oxlint (lint) and Oxfmt (format) stand in for ESLint and Prettier. Fonts are self-hosted through the Laravel Vite fonts plugin.
- On this Windows machine, run PHP/Composer/Artisan from **PowerShell**: it resolves Herd's PHP 8.4, while Git Bash resolves an older PHP 8.2.

## Folder structure

```
app/Actions/RaiseDocumentNumber  Settings: raise the next preform or receipt number (see System settings)
app/Actions/Users/         GuardAdministrators (self-protection, "at least one active admin", admin accounts are
                           for admins), StartImpersonation, StopImpersonation, SwitchSignedInUser
app/Actions/Catalog/       SaveFurnitureModel, SaveShowroomDisplayItem (pieces sync + one activity entry per save), ChangeDisplayItemStatus
                           (sold to a customer / moved to the warehouse / back on display), MoveDisplayItemToWarehouse,
                           ReturnStockToShowroom
app/Actions/Media/         SyncPhoto (single photo), SyncImages (several photos), conversions generated right away,
                           CopyLinePhotos (a preform line's or catalog item's photos onto an order),
                           StripPhotoMetadata (re-encodes uploads: no EXIF/GPS in the public original)
app/Actions/Preforms/      PreparePreform (prices + totals), SavePreform, TakePreformNumber, ChangePreformStatus,
                           CancelPreform, RestoreCancelledPreform, MoveRecordsToCustomer
app/Actions/ProductionOrders/ SaveProductionOrder, GenerateProductionOrders
app/Actions/SupplierItems/ SaveSupplierItem
app/Actions/Profits/       UpdateLineCost (a line's own cost typed or taken back to the catalog's; see Profit)
app/Actions/Deliveries/    RescheduleDelivery (last, or at a place for Undo), ReorderDeliveries, SaveDeliveryNote
                           (postpone reuses ChangePreformStatus; mark delivered goes through DeliverPreform)
app/Actions/Payments/      RecordPayment, RecordAccountPayment (pay on account), VoidPayment, RefundPayment,
                           TransferPayment, DeliverPreform (delivered + amount collected in one transaction)
app/Actions/SupplierOrders/ SaveSupplierOrder (lines + totals in cents, locks the supplier), ChangeSupplierOrderStatus
                           (receive, undo receipt, sent, undo sent, cancel, delete, restore)
app/Actions/SupplierPayments/ RecordSupplierPayment (balance limit under lock, advance flag), VoidSupplierPayment
app/Actions/Warehouse/     ChangeWarehouseState (arrive, deliver, deliver directly, undo per order), SaveStockItem (item + pieces + photos), ChangeStockStatus
app/Actions/Maintenance/   SaveMaintenanceRequest (photos, auto open/scheduled), ChangeMaintenanceStatus
app/Actions/WeeklyPlans/   GenerateWeeklyPlan (snapshot a week, log it, notify on the first one)
app/Console/Commands/      RemindTomorrowsDeliveries, RemindOverdueDeliveries, GenerateWeeklyPlanCommand
                           PruneNotifications (all scheduled in routes/console.php)
app/Notifications/         AppNotification (the one notification class: bell + Web Push, queued after commit)
app/Actions/               TakeDocumentNumber (gapless counters: preforms, receipts)
app/Concerns/              SearchesByNameAndPhone, HasImageConversions (thumb/medium WebP), HasPhoto (single photo),
                           HasImages (several photos)
app/Enums/                 Locale, RoleName (role → default permissions), PermissionName, CustomerType, PieceSide (left | right),
                           SaleUnit (set | pieces), LineSource (factory | supplier | mixed), DisplayStatus,
                           PreformStatus, DiscountType,
                           PaymentMethod, PaymentKind, ProductionOrderType, ProductionOrderStatus,
                           SupplierOrderStatus (ordered | received | cancelled), SupplierPaymentMethod,
                           StockStatus (in_stock | sold | removed),
                           MaintenanceStatus (open | scheduled | done | cancelled), NotificationType,
                           WeeklyPlanSection (section → permission)
app/Http/Middleware/       HandleLocale (sets locale + <html dir>), HandleInertiaRequests (shared props),
                           AddSecurityHeaders (frame, sniff, referrer, permissions, narrow CSP, HSTS over https),
                           ConfirmPasswordForRoleChange,
                           ThrottlePasswordConfirmation (6 tries a minute on Fortify's confirm-password),
                           HandleImpersonation (checks a "Log in as" session; see Impersonation),
                           EnsureUserIsActive (signs out deactivated users), EnsureLocalEnvironment
app/Http/Controllers/      CustomerController, SupplierController, AreaController, FurnitureModelController,
                           ShowroomDisplayController, PreformController, PreformCancellationController,
                           ProductionOrderController, CustomerAccountController, PaymentController,
                           SupplierOrderController, SupplierPaymentController, SupplierItemController,
                           WarehouseController (receipts), StockItemController (ready stock), MaintenanceController,
                           DashboardController, LocaleController, NotificationController (bell + list),
                           WeeklyPlanController, Admin/{User,Role,Settings,Impersonation}Controller,
                           Settings/* (incl. NotificationController: push devices, test, per-type switches)
app/Http/Resources/        API resources for Inertia props (JsonResource::withoutWrapping) incl. ActivityResource
app/Support/               CatalogLineCost, PreformProfit, PreformProfits (see Profit), CatalogLists (the managed categories and sizes: names, layouts, validation rules), CatalogListKey,
                           TableQuery (server tables), Money (integer-cents arithmetic), Phone, SearchText,
                           ActivityHistory, Toast, UserSessions, PhpIni, PrintSheet, PrintFormat,
                           Impersonation ("Log in as": session state and who may), PasswordRules
                           (Password::defaults() for the forms), LogActivityWithImpersonator,
                           ProductionOrderSheets (two living-room orders per page), LineSummary (a line in a few
                           words), ShowroomOrderLog (the log's table definition), DeliverySchedule (day order, overdue),
                           PhotoRule (the one upload rule: jpg/png/webp, 10 MB, 12,000 px a side),
                           PdfRenderer (Browsershot: a print page → PDF), CustomerBalances (account figures in SQL:
                           list, summary, dashboard), CustomerLedger (a customer's ledger with running balance),
                           SupplierBalances / SupplierLedger (what we owe suppliers: SQL and PHP), SupplierOrderLog
                           (the supplier orders table definition, shared by the screen and the print),
                           WarehouseOrderLog (form 07's table, one row per order, + the dashboard count), WarehouseStates (a preform's progress, SQL and PHP), StockLog (goods list + totals),
                           MaintenanceLog (form 06's table + the dashboard count), Notifier (who hears about
                           what), NotificationRecipients (by permission, never the actor), NotificationText (key +
                           params → text), WeeklyPlanBuilder (the snapshot), WeeklyPlanView (what one viewer sees),
                           LineDestinations (where a preform line went), SupplierPrefill (a preform's lines as
                           supplier order lines), SupplierOrderWhatsApp (the wa.me link and message)
config/webpush.php         VAPID keys (VAPID_* env vars) for Web Push
config/zawaya.php          First admin credentials (ADMIN_* env vars), demo password (DEMO_PASSWORD), PDF rendering
                           (BROWSERSHOT_* env vars)
config/media-library.php   Public disk; conversions run in the request (QUEUE_CONVERSIONS_BY_DEFAULT=false)
database/seeders/          RolesAndPermissionsSeeder, AdminUserSeeder (idempotent); DemoSeeder (local only) with
                           Support/DemoCatalog (sample models) and Support/DemoPhotos (GD-drawn placeholder photos)
lang/en.json, lang/ar.json UI strings (flat semantic keys); lang/ar/*.php Arabic server messages
resources/css/app.css      Design tokens (CSS variables → Tailwind theme + shadcn tokens)
resources/css/print.css    Printed documents only (its own Vite entry, no Tailwind)
resources/views/print/     Print-only Blade pages: job (shell, auto-print), one view per document
resources/js/
  components/              App components: page-header, page-container, empty-state, status-badge, money,
                           date-display, confirm-dialog, phone-link, trans, combobox, area-combobox,
                           resource-sheet, record-actions, record-tabs, info-card, activity-timeline,
                           archived-notice, module-placeholder, brand-logo, app-sidebar, app-topbar,
                           impersonation-banner…
  components/system-settings/ the Settings tabs' forms (areas/areas-tab.tsx is the first tab; catalog-list-tab.tsx is
                           the categories and sizes tabs)
  components/images/       ImageField (one photo), MultiImageField (several), CatalogImage (photo or brand-mark
                           placeholder), ImageLightbox
  components/<module>/     Module pieces reused elsewhere: customers/ (CustomerSheet, CustomerPicker),
                           models/ (ModelSheet, ModelPicker, ModelCard, CardGrid, ModelPrice),
                           showroom-display/ (DisplayItemSheet, DisplayItemCard, status dialog),
                           preforms/ (PreformLineCard, status + cancel dialogs, RemainingAmount, PreformPicker),
                           production-orders/ (ProductionOrderSheet, status badge), suppliers/ (SupplierSheet,
                           SupplierPicker), supplier-items/ (SupplierItemSheet/Card/Picker, SupplierItemsTab),
                           users/, areas/,
                           supplier-orders/ (SupplierOrderSheet, status badge, receive + cancel dialogs,
                           SupplierAccountView, payment dialogs, SupplierOrdersTab, PreformSupplierOrders),
                           customer-accounts/ (AccountView, PaymentsList, payment dialogs, CollectedFields),
                           deliveries/ (DeliveryRouteList + DeliveryRow for the Day view, DeliveryDayColumn + DeliveryCard for
                           the strip, delivery-parts shared by both, useDeliveryDrag, dialogs),
                           warehouse/ (WarehouseTabs, ReceiveDialog, StockItemSheet/Card, stock status dialog + badge),
                           maintenance/ (MaintenanceSheet, status dialog + badge, MaintenanceRequestsTab),
                           notifications/ (NotificationBell, NotificationItem), profits/ (LineCostDialog,
                           ProfitAmount, Percent),
                           weekly-plan/ (PlanSection and its parts, one component per section)
  components/data-table/   DataTable (client), ServerDataTable (server), shared parts, typed column helper
  components/form/         TextField, MoneyField, TextareaField, SelectField, CheckboxField, AreaField,
                           SwitchField, ChoiceField, MultiChoiceField; date-field.tsx (DateField, DateInput)
  components/ui/           shadcn primitives (customized: logical classes, tokens, translations)
  hooks/                   use-translation (t()), use-auth (can()), use-catalog (category and size names, layouts), use-zod-form, use-appearance,
                           use-notifications (the bell's state), use-push-subscription (this device's push)…
  layouts/                 root-layout (direction, tooltips, toaster), app-layout, auth-layout, settings/layout
  lib/                     i18n.ts, format.ts, navigation.ts, permissions.ts, permission-labels.ts, http.ts, zod.ts,
                           catalog.ts (categories, sizes, suggested pieces, prices), image-compress.ts,
                           notifications.ts (types, icons), weekly-plan.ts (sections, permissions, plan types),
                           passwords.ts (generator, client check of the server's rules)
  pages/                   One folder per module (pages/customers/index.tsx, show.tsx…), admin/, auth/,
                           settings/, styleguide.tsx
  types/                   global.d.ts (shared props, flash), models.ts (Customer, FurnitureModel, ShowroomDisplayItem,
                           ImageValue, Paginated, TableState…)
public/brand/              Logos, marks, wordmarks, favicons, app icons (icon-192, icon-maskable-512,
                           apple-touch-icon, badge-96 for notifications)
public/sw.js               Service worker: Web Push only, caches nothing
public/manifest.webmanifest  Installable app (Home Screen), needed for push on iPhone and iPad
```

## Conventions

- **Undo arrows** are `<UndoIcon>` (`components/undo-icon.tsx`), which mirrors in Arabic; `UndoIconTest` refuses lucide's `Undo2` anywhere else.
- **Logical CSS only.** Use `ms-/me-`, `ps-/pe-`, `start-/end-`, `text-start/end`, `rounded-s/e`, `border-s/e`. Never `ml-/mr-/pl-/pr-/left-/right-/text-left/text-right/rounded-l/border-r`. `LogicalUtilitiesTest` fails the build otherwise. Flip directional icons with `rtl:-scale-x-100`; mirror `translate-x` with `rtl:`. Sheets and the sidebar take `side="start" | "end"`.
- **No hardcoded UI strings**, including aria-labels, placeholders, `<Head title>` and toasts. Use `const { t } = useTranslation()`; `t()` is typed from `lang/en.json`, so unknown keys fail `tsc`. Add every key to **both** `lang/en.json` and `lang/ar.json` (`TranslationParityTest` checks keys and `:placeholders`). Keys are flat and namespaced (`nav.*`, `modules.<key>.*`, `common.*`, `fields.*`, `table.*`, `zod.*`, `toast.*`…). Never use the `auth.`, `validation.`, `passwords.` or `pagination.` prefixes in JSON: they would override Laravel's PHP language files. Server code uses the same keys: `__('toast.profile_updated')`.
- **Locale.** `users.locale` (`en`/`ar`) wins, then the session (guests), then `APP_LOCALE`. `<html lang dir>` is rendered server-side; `RootLayout` keeps it in sync after a switch. Latin-only data (emails, phone numbers, codes, IDs) uses `dir="ltr"` inputs.
  - **One language everywhere:** `HandleLocale` resolves it on every request, keeps a signed-in user's session in step with their saved language, and sends `Content-Language`. The translations are an Inertia `once` prop keyed per language (`translations.ar`), so a client holding the other language's key is still sent the right one.
  - **Prefetch cache is keyed by language.** Inertia caches hover-prefetched pages for 30 s by URL and request parameters only, so a page prefetched in English was served after switching to Arabic (English text, `ltr`, even English translations rewritten into it). `app.tsx` therefore adds an `X-App-Locale` header to every visit and prefetch (`defaults.visitOptions`), which makes the language part of the cache key, and `LanguageToggle` calls `router.flushAll()` after a switch. Any new global request header that changes what the server renders needs the same treatment.
- **No em or en dashes anywhere** (product, print views, lang files, seeded data, comments, this guide): write commas, colons and periods, and ranges as "to" / "إلى" (`common.date_range`). An empty value is a muted translated "Not set" / "غير محدد" in detail views (`<InfoItem>` provides it to `<Money>` and `<DateDisplay>` through `EmptyValueProvider` in `components/not-set.tsx`; use `<NotSet />` directly elsewhere) and a visually empty cell in tables. `NoDashesTest` fails the build otherwise. The minus sign U+2212 before negative money is not a dash.
- **Numbers and dates.** Western digits (0-9) in both languages. Money is shown as `$1,250.00` via `<Money>` / `formatMoney()`; dates as `dd/MM/yyyy` via `<DateDisplay>` / `formatDate()`. Tables and figures use the `tabular` utility.
- **Time zone: Asia/Beirut everywhere.** `config/app.php` (`APP_TIMEZONE`, default Asia/Beirut, and `schedule_timezone`), every scheduled entry (`->timezone('Asia/Beirut')`), and the browser: `lib/format.ts` reads moments in time (an ISO string with a time) through `Intl.DateTimeFormat` with `TIME_ZONE`, so a device set to another zone and the SSR server show Lebanon's clock; calendar dates (`yyyy-MM-dd`) are never shifted. `todayIsoDate()` is Beirut's today, the same day the server calls today. Pass the original value to the formatters (not a `Date` built from it), as `<DateDisplay>` does. `formatRelativeTime()` ("5 minutes ago", Western digits in Arabic) is for the bell.
- **Entering dates:** always `<DateField>` (`components/form/date-field.tsx`), never `<input type="date">`, whose format follows the device locale (a US tablet would show 11/07/2026 for 7 November). It shows and accepts dd/mm/yyyy (7/11/2026, 07-11-2026, 07.11.26) and has a calendar with Levantine month names in Arabic, Western digits, Monday first and mirrored navigation in RTL, plus Today and Clear. The value is an ISO `yyyy-MM-dd` string: validate with `isoDate()` from `@/lib/zod` and `date_format:Y-m-d` on the server.
- **Optional and bounded dates:** an empty `DateField` hands over `null` (and the form starts with `''`), so an optional date uses `optionalIsoDate()` from `@/lib/zod`, never `z.union([isoDate(), z.literal('')])` (that failed as "required" after the box was touched). A date the server limits with `before_or_equal:today` uses `pastIsoDate(t('zod.date_future'))` plus `max={todayIsoDate()}` on the field; a date that must not precede another is checked in the schema's `superRefine` (`zod.date_before`) and with `min` on the field.
- **One rule for required fields:** a field's `*`, its hint, its zod schema and its Form Request must agree. Required means `*` + `min(1)`/non-null in zod + `required` on the server; optional means no `*`, a hint only when it helps ("Optional. …"), `nullable` on the server. `RequiredMark` (`components/form/form-fields.tsx`) draws the asterisk where a form doesn't use the field components (settings, login).
- **Entering money:** `<MoneyField>` with `moneyString(t('zod.money'), { required })` from `@/lib/zod`; amounts stay strings end to end. Server rule: `numeric|decimal:0,2|min:0|max:9999999.99`.
- **User-entered names in mixed scripts** (an English "3-seater sofa" piece in the Arabic UI) are wrapped in `<bdi>` where displayed, and their inputs use `dir="auto"`.
- **Money in the database:** `decimal(12,2)`, USD, cast with `'decimal:2'`, and never float math in PHP or JS for stored values.
- **Authorization is server-side.** Every route is gated by a permission (`->permission(PermissionName::X)` route macro, or policies using `$user->can()`). Admin passes every check through `Gate::before`. The frontend `useAuth().can()` only hides UI. New permissions go in `PermissionName`, `RoleName::defaultPermissions()` **and** `resources/js/lib/permissions.ts` (`PermissionParityTest`), then re-run `php artisan db:seed`.
- **Activity log** on every financial and order model (preforms, payments, production orders, supplier orders, accounts…): `use LogsActivity` with `LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges()`.
- **Validation:** Form Requests on the server (translated through `lang/ar/validation.php`; add field names to its `attributes`). On the client, `useZodForm({ schema, defaultValues })`: zod messages follow the UI language automatically, and `form.setServerErrors` maps Inertia `onError` onto fields.
- **Typed Inertia props.** Shared props are typed in `resources/js/types/global.d.ts`; type every page's props.
- **Routes:** named routes + Wayfinder (`@/routes/...`, `@/actions/...`). Never hardcode URLs.
- **Adding a module page:** route in `routes/web.php` with its permission → page in `resources/js/pages/<module>/` → entry in `lib/navigation.ts` (title/description keys, icon, permission, phase) → translations in both JSON files. When the module ships, set `available: true` in `lib/navigation.ts`. Every module is built today, so no "Coming soon" badge shows; the flag stays for any future module.
- **Roadmap phases are internal.** `phase` lives only in `lib/navigation.ts` and this file; never render it. Users would only see "Coming soon" on a module that isn't built yet (there is none now).
- **Error pages.** 403, 404, 419, 429, 500 and 503 render the branded Inertia page `pages/errors/error.tsx` (auth-layout look, translated, button to the dashboard or to login) for full page loads and Inertia visits alike. The logic is in `app/Http/Responses/ErrorPage.php`, registered in `bootstrap/app.php`. A `Route::fallback` keeps unknown URLs inside the `web` middleware so 404s know the visitor's language and session. JSON clients still get JSON, and 500s keep Laravel's detailed page while `APP_DEBUG=true`. Note: Laravel 13 accepts same-origin browser requests without a token (`Sec-Fetch-Site`), so 419 mostly appears for cross-site posts and expired tokens on clients that don't send that header. Record ids in URLs must be digits (`Route::patterns` in `AppServiceProvider`): `/preforms/abc` is a 404, not a database error; add a new id parameter name there.
- **Password confirmation** (Laravel's `password.confirm`, 3-hour window) guards a password reset and a change of role (`ConfirmPasswordForRoleChange`, only when the submitted role differs); creating a user and other edits need none. On the client use `usePasswordConfirmation()` (`confirmThen(action)` + `{passwordDialog}`): it asks over the form, so nothing typed is lost. The server checks again.
- **Sessions.** "Remember me" lasts 30 days (`auth.guards.web.remember`).
- **Locks for rules that money or status depends on.** A check made on the route-bound model is stale by the time the write commits (a double tap, two devices, a cancel racing a delivery). Preform status changes, delivery, postpone, cancel, restore, edit and delete run in a transaction that starts with `$preform->refreshLocked()` (re-read under a row lock) and check their rule again on it; `RecordPayment` takes the same lock. **Lock order everywhere: preform(s) in id order, then payments**; suppliers before their orders. One-shot transitions (sending a production order) use a conditional update (`whereNull('sent_at')`) so a repeat does nothing.
- **Trusted hosts and proxies.** Outside local, only `APP_URL`'s host (and subdomains) and `TRUSTED_HOSTS` are answered (`trustHosts` in `bootstrap/app.php`); anything else is a 400. This is what keeps a forged `Host` header from steering generated URLs and the PDF renderer. Behind a proxy that ends HTTPS, set `TRUSTED_PROXIES` (`config/trustedproxy.php`).
- **No server-side rendering** (`INERTIA_SSR_ENABLED=false`, the default): pages render in the browser from the Blade shell, which already carries `<html lang dir>` and the theme. Still express theme, viewport and pointer differences with CSS (`dark:`, breakpoints, `pointer-coarse:`) rather than JS branches (the theme toggle renders both icons and lets `dark:` pick), so SSR stays an option.
- **Fixed overlays go in a portal.** Page content sits in a wrapper with `motion-safe:animate-enter` (a transform), which becomes the containing block of any `position: fixed` descendant, so a chip placed at the pointer's `clientX/Y` lands far from it. Render pointer-following chips (the delivery drag chip) with `createPortal(..., document.body)`.
- **The app shell never outgrows itself.** `SidebarProvider`'s wrapper has `overflow-y-clip` (clip, not hidden, so `sticky` still works and no scroll container appears). Anything translated or placed past the end of the content (the Roles save bar, hidden with `translate-y-full`, did this) can't make the document taller than the shell and show the page background as a band under the sidebar and panel. Hide such bars with `invisible opacity-0`, not a translate. To re-check a page, scroll to the bottom and compare `documentElement.scrollHeight` with the wrapper's bottom edge.
- **Dialog close buttons.** `DialogContent` draws its own X in the top corner; pass `showCloseButton={false}` when the dialog puts one in its own row (the search palette uses `CommandInput`'s `trailing` slot: a 28px ghost button with a 44px `pointer-coarse:after` hit area).
- **Logical positioning gotcha:** `start-*`/`end-*` resolve against the element's *own* direction. Don't put `dir="ltr"` on an absolutely positioned element; wrap its text in an inner `<span dir="ltr">` instead.
- **Tests:** Pest on PostgreSQL (`zawaya_testing`). Seed roles in tests with `$this->seed(RolesAndPermissionsSeeder::class)`; use `User::factory()->withRole(RoleName::Sales)` and `->arabic()`. Factory states: `Customer::factory()->wholesale()|retail()|withSecondaryPhone()`, `Supplier::factory()->inactive()|supplying([...])`, `User::factory()->inactive()|withPhone()`. Feature tests that render a new page need `npm run build` first (the Vite manifest).

## Module patterns

Users, customers and suppliers set the patterns every later module follows.

- **Server tables.** Lists that grow use `App\Support\TableQuery` on the server and `<ServerDataTable>` on the client. The controller declares a search closure, a sortable whitelist (`key => column` or closure) with a default, and filters (`key => closure`, with allowed values); unknown sort/filter keys and page sizes are ignored. It returns `paginate()` (through an API resource) and `state()` as the `table` prop. The query string holds the state (`search`, `sort`, `direction`, `filter[key]`, `per_page`, `page`), so URLs are shareable and Back works; search replaces the history entry, everything else pushes. Column ids must equal the sort keys. Make rows clickable with `rowHref` and keep a real `<Link>` in the name cell. Short lists already on the page use the client `<DataTable>`.
- **Sheet forms.** Create and edit happen in a sheet from the inline end: `<ResourceSheet>` + `<ResourceSheetForm>` (header, scrolling body, sticky Cancel/Save). The form remounts each time the sheet opens. Submit with `router.post/put` + `preserveState`, map `onError` through `form.setServerErrors`, and rename server keys when the field differs (`area_id` → `area`). Controllers answer with `back()`, a toast (`App\Support\Toast::success('…')`) and the saved record as flash (`Inertia::flash('saved', ['customer' => …])`), read in `onFlash`; that is how `<CustomerPicker>` selects a customer it just created. Keep module sheets in `components/<module>/` so other modules can reuse them.
- **Detail pages.** `PageHeader` (breadcrumbs, badges, Edit + `<RecordActions>` menu) → `<ArchivedNotice>` when archived → `<InfoCard>`/`<InfoItem>` cards → `<RecordTabs>`. Every module is built, so no tab shows "Coming soon"; the Activity tab renders `<ActivityTimeline>` from a deferred `activity` prop (`ActivityHistory::forSubject($model)` through `ActivityResource`).
- **Optional columns.** A server table may hide columns until asked for: `TableQuery::columns(['x'])` keeps the chosen ones in the URL (`?columns=a,b`, `table.columns`), `<ServerDataTable columnOptions>` adds the "Columns" menu, and the page appends the column when it is in `table.columns`.
- **Activity.** Business models use `LogsActivity` with `useLogName('<module>')->logOnly([...business fields])->logOnlyDirty()->dontLogEmptyChanges()`; never log passwords, tokens, `search_name` or `last_login_at`. Changes that aren't attribute updates are logged by hand with `activity('<log>')->performedOn()->event()->withChanges([...])` (role change, permission matrix, password reset, area merge). `ActivityResource` turns area ids into names and phones into display form; the timeline translates field labels, enum values and booleans (add new fields to its `fieldLabels`).
- **Phones.** Validate with `new PhoneNumber`, store `Phone::normalize()` (Lebanese numbers as 8 digits `03123456`, foreign as `+` digits), send `Phone::present()` (`value`, `display` "03 123 456", `tel`, `whatsapp`), and show with `<PhoneLink phone={…} actions? />` (always `dir="ltr"`). Phone inputs are `type="tel" dir="ltr"`.
- **Search.** Names are matched through a hidden `search_name` column (`SearchText::normalize`: lowercase, Arabic letter variants folded, diacritics stripped) set in the model's `saving` hook; phones by their digits. Both are trigram-indexed (`pg_trgm`). Escape user input in LIKE with `SearchText::escapeLike()`.
  - **Every word, any order, any digits.** `SearchText::words()` splits a term and each word must be found ("haddad rami" finds "Rami Haddad"; the `SearchesByNameAndPhone` trait, `FurnitureModel::search`, `ProductionOrder::matching`). `SearchText::asciiDigits()` (also inside `normalize()`) turns Arabic-Indic and Persian digits into 0-9, so "#١٦" finds preform 16 and "٠٣١٢٣٤٥٦" finds a phone.
  - **A search is never hidden by a default view.** Lists that open on a default (Active tab, "Unfinished", "Upcoming", "In warehouse", "Ordered", "Owing", "On display", "In stock") pass `searchDefault:` to `TableQuery::filter()`, naming the explicit "all" value: while a term is typed and the URL doesn't choose, the filter is that value, and `state().filter_defaults` reports it, so the UI shows the "All" tab or option selected. A tab chosen in the URL still narrows the search. Preforms have an explicit `all` status for this. Any new list with a default filter gets the same.
  - **Global search** (`GlobalSearchController` `GET /search?q=` JSON, `App\Support\GlobalSearch`): the top bar field and Ctrl/⌘ K open a command palette (`components/search/search-palette.tsx`, `hooks/use-global-search.ts`; a dialog on every screen size, cmdk for arrows, Enter and Esc). It looks in preforms, customers, models, suppliers, production orders and maintenance, each only for users with that module's `view` permission, at most 5 rows per module (`has_more`), with a "See all" link into the module's list (`see_all_url`, carrying `search` and the explicit "all" filter where a list has a default). It reuses each module's own search scope, so the palette and the lists agree. A row is a whitelist of display fields (title, subtitle, phone, status, date, thumbnail, and the money below): **costs never, and money only where the viewer may see it anyway** (the keys are absent, not null, otherwise): `price` on a model (the catalog's one price), `total` + `remaining` on a preform (`preforms.view` and not the factory's view), `balance` on a customer (`customer_accounts.view`, from `CustomerBalances` for the rows shown) and on a supplier (`supplier_orders.view`, from `SupplierBalances`). The factory view only finds sent production orders, by preform number or customer name, and gets no phone and no preform link (`GlobalSearchTest` checks all of this). Terms under 2 characters return nothing. Add a module by adding an entry to `GlobalSearch::definitions()` (permission, query, see-all url, row) and its row rendering in `search-palette.tsx`.
- **Categories and sizes** (`product_categories`, `living_room_sizes`, `CatalogLists`, `Admin\ProductCategoryController` / `LivingRoomSizeController`, `components/system-settings/catalog-list-tab.tsx`, `hooks/use-catalog.ts`): two lists the client manages in Administration › Settings (`settings.manage`), replacing the old `ProductCategory` and `LivingRoomSize` enums. Records keep storing the entry's **key** (a string: `furniture_models.category`, `preform_lines.category`, `suppliers.categories`, the three `size_type` columns), so a list entry is never renamed in place by key. The migration seeds the old values (living_rooms, bedrooms, dining_rooms, kitchens, tables, curtains, other; large, medium, small, pouf, chaise_longue) plus corner (has a side) and chairs.
  - **Entries:** `name_ar` (required) and `name_en` (optional: English shows the Arabic name), `sort_order`, `archived_at`. A category has a `layout` (`ProductionOrderType`: living_room, bedroom or generic) that decides the production orders made for it; a size has `has_side`. The key is a slug of the English name (`category_N` / `size_N` when there is none) and never changes.
  - **Archive, don't delete:** an archived entry is not offered for new data (`CatalogLists::categoryRule()` / `sizeRule()` allow an archived key only where the record already holds it) but still shows its name everywhere. One in use (`isInUse()`) can't be deleted, only archived; an unused one can. Reordering sends the whole id list (refused if it doesn't match). Everything is logged (log `catalog`).
  - **Reading them:** server code asks `app(CatalogLists::class)` (`categoryName`, `sizeName`, `layoutFor`, `sizeHasSide`, `activeSizes`…; scoped per request, forgotten on every save). Pages read the shared prop `catalog` through `useCatalog()` (`categoryName`, `sizeName`, `layoutOf`, `categoriesFor(current)` / `sizesFor(current)` for pickers: the offered entries plus any archived one the record has). Never branch on a category key: branch on its layout.
  - **Suggested pieces** (`suggestedPiecesFor` in `lib/catalog.ts`): a living-room layout suggests one piece per size on offer, a bedroom the bedroom pieces, dining rooms the table set, and every category pouf and chairs.
- **Areas.** One managed list (`areas`). Production starts empty: staff add areas while entering customers (`DatabaseSeeder` creates none and never deletes any). Sample areas live in `DemoSeeder::AREAS`. Pick with `<AreaField>`/`<AreaCombobox>`; users with `areas.create` can add one inline (an existing name, ignoring case and Arabic variants, is reused). Rename, merge (moves customers and suppliers, archived ones too) and delete-if-unused live in Administration › Settings (`settings.manage`).
- **Deleting is two-step.** "Archive" soft-deletes (the module's `delete` permission); archived records are hidden from lists and searches, listed under the *Archived* status filter for those who may delete, and can be restored. Customers can also be restored by anyone who may create them: the duplicate-phone check finds archived customers and offers **Restore** instead of creating a duplicate. "Delete permanently" is admin-only, only on archived records (`common.archive_first`), and refused while `hasLinkedData()` is true; extend that method when a module starts depending on the record. Users are normally deactivated, not archived.
- **A user with any history is never deleted for good** (`User::hasLinkedData()`): activity they caused, or any column naming them (`User::LINKED_COLUMNS`; a test compares it with the foreign keys, so add new ones there). What others did to the account (created, edited, archived) doesn't count, and signing in leaves no record. The user page gets `can_purge` and offers the action only then; `forceDelete` refuses regardless. Otherwise deactivate or archive.
- **User safety rules** (`GuardAdministrators`, server-side): nobody deactivates, demotes, archives or resets the password of their own account here, the last active administrator can't lose the role or be deactivated or archived, and **only an administrator** edits, resets, archives or restores an administrator account or gives anyone the admin role (even if someone else holds `users.*` through the matrix; `can_manage` hides those actions). Deactivating, archiving or resetting a password signs the user out everywhere (`UserSessions::invalidate`); `EnsureUserIsActive` and `Fortify::authenticateUsing` keep disabled accounts out with a translated message. `last_login_at` is recorded by the `RecordLastLogin` listener.
- **Passwords.** The admin types one or generates it (`<PasswordField>`, rules from `PasswordRules::describe()`, so production's `Password::defaults()` is shown and checked in the browser too), copies it, and it is never shown again: only the hash is stored (the reset dialog says so). **Every change goes through `User::setPassword($password, $changedBy)`**, which records `password_changed_at` / `password_changed_by` (null = system; older accounts show "Not recorded"). It is explicit rather than a model hook, so a hash upgrade at sign-in doesn't count. "Password last changed" is on the user page and an optional, sortable column of the users list.
- **Log in as (impersonation)** (`Impersonation`, `HandleImpersonation`, `Actions/Users/*Impersonation`, `ImpersonationController`, `<ImpersonationBanner>`). An admin uses an employee's account to check their work, from the users list row menu or the user page.
  - **Who:** `Impersonation::allows()` is the only rule: an active admin, never themselves, another admin, a disabled or archived account, and never on top of another impersonation. `POST admin/users/{user}/impersonate` is `role:admin`, throttled, and asks for the admin's own password every time (not the 3-hour confirmation).
  - **How:** the session is signed in as the employee (exactly their permissions) through `SwitchSignedInUser`, **not `Auth::login()`**: no `Login` event, so their last sign-in and remember token stay theirs. Start and "Return to my account" (`DELETE impersonation`) answer with `Inertia::location()` (full reload: prefetch cache, history and bell state of the other account are dropped). Any real `Login`/`Logout` forgets the state (`ForgetImpersonation`).
  - **Every request** (`HandleImpersonation`, placed before `auth` in the middleware priority): signs the session out if the admin is no longer an active admin or changed password; returns the admin if the employee was disabled, archived or promoted; on logout restores the admin first so both end; and answers 403 for `admin/users*`, `admin/roles*`, `user/*` (password confirmation and two-factor, secrets included), `settings/security`, `settings/password`, push subscribe/test/preferences and marking notifications read. A new route that touches someone's own sign-in or devices belongs in `BLOCKED_URIS` / `BLOCKED_ROUTES`.
  - **Also:** the email can't be changed (`ProfileUpdateRequest`); a language switch stays in the session; `users.*` permissions aren't shared with the page; unsubscribing a device (sign-out) removes the **admin's** subscription. Notification recipients are computed as if the employee acted; the bell shows theirs, read-only.
  - **Audit:** every activity entry made meanwhile keeps the employee as causer and gets `impersonated_by {id, name}` (`LogActivityWithImpersonator`, set in `config/activitylog.php`); timelines read "<user> (by <admin>)". `impersonation_started` / `impersonation_stopped` are logged on the employee with the admin as causer. A session that expires or is deleted leaves no "stopped" entry. Areas log create, rename and delete too, so no write goes unrecorded.
  - **Banner:** rendered by `RootLayout` (error pages included), never on print pages. Its height is the CSS variable `--impersonation-h`: anything pinned to the top or filling the screen height must subtract it (top bar, sidebar, shells).
- **Roles matrix.** Only an administrator edits role permissions at Users & roles › Roles (`roles.update` is `role:admin`; the page gets `editable` from the server). Anyone else who may view users sees it read-only: a user manager holding `users.update` could otherwise grant their own role costs or money. The admin role is locked. `RolesAndPermissionsSeeder` is non-destructive: admin always gets everything, other roles get their defaults only when first created plus permissions introduced later, so edits survive `db:seed`.
- **Photos** (`HasPhoto` / `HasImageConversions`, medialibrary on the `public` disk, `php artisan storage:link`):
  - Each photo keeps its original plus `thumb` (≤640px) and `medium` (≤1600px) WebP conversions, generated during the upload request (`nonQueued`, no optimizer binaries). `SyncPhoto` raises `memory_limit` to 512M while decoding.
  - **Uploads are re-encoded before storing** (`StripPhotoMetadata`, called by `SyncPhoto` and `SyncImages`): GD turns the pixels upright from the EXIF orientation and saves without metadata, so the public original carries no GPS position (maintenance photos are taken in customers' homes) and nothing appended to the image data.
  - **Photo URLs are relative** (`/storage/...`): the `public` disk's `url` is `/storage`, not built from `APP_URL`. A phone on the LAN (`php artisan serve --host=0.0.0.0`, opened by the laptop's IP), another port or the production domain all reach photos through the host they used; an absolute `APP_URL` link would point the phone at itself. Never build a media URL from `config('app.url')` (`MediaUrlsTest`).
  - Send photos as `ImageResource` (`thumb`, `medium`, `original` URLs). Show them with `<CatalogImage>`, which falls back to a brand-mark placeholder when there is no photo or it fails to load; open them full screen with `<ImageLightbox>` (arrows and keys follow the reading direction).
  - Upload with `<ImageField>` (form value `{ file, remove }`): drag and drop on computers, Take photo / Choose photo on touch screens, preview, replace, remove and upload progress. Photos over 1.5 MB or 2560px are resized in the browser first.
  - Forms with files post with `router.post(url, { ...data, _method: 'put' }, { forceFormData: true, onProgress })` (PHP doesn't parse multipart PUT). Validate with `PhotoRule::make()` (jpg/jpeg/png/webp by content, 10 MB, at most 12,000 px a side: a small file can decode to a bitmap that exhausts memory).
  - The limit users see is the shared prop `uploads.max_image_bytes`: our 10 MB rule, or PHP's `upload_max_filesize`/`post_max_size` when lower (Herd ships 2 MB; raise it in Herd's PHP settings). Production orders will reuse this pipeline with a multi-photo collection.
- **Card grids.** `ServerDataTable` takes `grid={(rows) => …}` for a card view with a cards/table toggle (`?view=grid|table`, declared with `TableQuery::views()`), `sortOptions` for the card view, and per-table page sizes (`TableQuery::perPage([12, 24, 48, 96], 24)` so rows fill up). `TableQuery::filter(..., default: 'x')` applies a filter unless the URL sets another value; the UI only counts it as chosen when it differs from the default. Cards are stretched links (`after:absolute after:inset-0`) inside `<CardGrid>`.
- **Catalog pricing** (`furniture_models`, `furniture_model_pieces`; PHP classes `FurnitureModel`, `FurnitureModelPiece`):
  - A model is sold as a full set when it has a set retail price, and/or by piece. Pieces have their own retail/wholesale/cost prices and a sort order. A piece of a category with the living-room layout may have a size (see Categories and sizes), which production orders count per size, or none ("No size": custom pieces), listed by name on the order. A piece also has a standard `length_cm` and `depth_cm` (optional, whole centimetres, any category) that generating a production order copies onto its row.
  - Rule: a set retail price, or at least one piece retail price.
  - **One price per model, everywhere, never "From $X":** `FurnitureModel::retailPrice()` = the set retail price, else the sum of all its pieces' retail prices; `wholesalePrice()` = the set wholesale price, else the set retail price, else the sum of the pieces' wholesale prices (a piece without one counts at retail). `FurnitureModelResource` sends them as `price` / `wholesale_price` (with the pieces loaded); `modelPrice()` in `lib/catalog.ts` and `<ModelPrice>` mirror it (grid, table, picker, model page, search rows, the price sort, the display price prefill).
  - Wholesale is optional and falls back to retail: `FurnitureModel::setPriceFor(CustomerType)`, `FurnitureModelPiece::priceFor(CustomerType)`, `priceFor()` in `lib/catalog.ts`.
  - **Retail and wholesale prices** are only sent with `models.view` (the picker also serves people who display, stock or write preforms): `FurnitureModelResource` and `FurnitureModelPieceResource` leave the keys out, `sells_set` still says how a model sells, `<ModelPrice>` draws nothing, and `ActivityResource` strips price changes. For such a writer `PreparePreform` doesn't fill a blank price from the catalog (saving would reveal it): they type it; prices already on the preform are kept. A display item's price tag and a preform's line prices are their own records, not catalog prices.
  - **Cost prices** are only sent with `models.view_cost`: resources use `$this->when(...)`, so the keys are absent rather than null. Cost input from users without it is ignored and existing costs are kept. `ActivityResource` strips cost changes, and `ActivityHistory::forSubject($model, $viewer)` drops entries that only changed costs.
  - A model update is one activity entry: changed fields, a `pieces` map (piece id → snapshot, null when added or removed) and `photo`. The timeline renders "Added piece…", "Removed piece…" and "3-seater sofa · Retail price: $1,200 → $1,350".
  - **Preform lines** reference a model like display items do: `furniture_model_id` + `sale_unit` (`set` | `pieces`) + a child table of pieces (`furniture_model_piece_id` nullable, name/size snapshot, `quantity`, unit price prefilled by customer type and editable).
- **Showroom display** (`showroom_display_items` + `showroom_display_item_pieces`): what stands on the floor now.
  - Each item has a model (the picker shows active models only), shown as the full set or as pieces with quantities, and a colour (free text: colours are chosen at the shop).
  - The display price is prefilled from retail and follows the selection until the user types over it.
  - Each item also has a display date, an optional photo of its own (otherwise the model photo is shown), notes, and a status: `on_display`, `sold` or `removed`, with `status_changed_on`.
  - Quick actions (`PUT showroom-display/{item}/status` with a date, through `ChangeDisplayItemStatus`, one transaction with the item locked) are logged; "Put back on display" sets a new display date. They only move *from* the floor (sold, moved) or *back to* it.
  - A sale or a move is dated today at the latest (client and server) and not before the item went on display.
  - **Sold** needs a customer (`CustomerPicker`, with "+ New customer") and may name one of that customer's live, non-cancelled preforms (`sold_customer_id`, `sold_preform_id`). The customer is on the item's page, card, table row, activity and a *Showroom* tab on the customer's page (`display_items`, `showroom_display.view`); `Customer::hasLinkedData()` counts these items.
  - **Moved to the warehouse** (stored status is still `removed`; the screens say "Moved to warehouse"): `MoveDisplayItemToWarehouse` makes a ready-stock item (same model, `contents` = the displayed pieces with quantities or the model's piece names, colour, quantity 1, `stocked_on` = the date, never in the future, note "From showroom", the item's photo or else the model's copied) and links both ways (`showroom_display_items.stock_item_id`, `stock_items.showroom_display_item_id`); both sides log `moved_to_warehouse` / `moved_from_showroom`. Older `removed` items have no stock item.
  - **Returning:** `ReturnStockToShowroom` (the stock item's "Return to showroom", `warehouse.update` + `showroom_display.update`, or "Put back on display" on a moved item) puts the display item back on display from the date and marks the stock item removed, both logged `returned_to_showroom`, in one transaction (display item locked first, then stock). Refused when the stock was sold or taken out meanwhile; stock whose display item is back on the floor can't be put back in stock.
  - A model with display items (archived ones too) can't be deleted permanently.
- **Preforms** (`preforms`, `preform_lines`, `preform_line_pieces`):
  - **Flow:** full-page form (`pages/preforms/form.tsx`) → detail page → production orders. `SavePreformRequest` checks the shape, then `PreparePreform` snapshots, prices and totals into a `PreformDraft`, and `SavePreform` writes it in one transaction.
  - **Numbering:** `TakePreformNumber` runs one atomic `INSERT … ON CONFLICT … RETURNING` on `document_counters` inside the saving transaction, so concurrent saves queue and a rollback gives the number back (a Postgres sequence would leave gaps). Numbers are never reused, which is why preforms have **no permanent delete**: `preforms.delete` hides one entered by mistake (refused with payments or sent orders: cancel instead) and can restore it. Soft delete is labelled "Delete" because "Archived" means delivered.
  - **Lines:** catalog lines keep the `item_name`, `category`, piece names and prices of the moment of sale; an edit keeps them while the model is unchanged, so catalog changes never alter a preform. Custom ("other") lines have no model and an optional `category` (the picker lists the categories, "Other" included, with no "none" choice), which sets their production order type; a preform may be all custom lines. A new preform starts with no line (the add buttons are the empty state); saving needs at least one (`preforms.errors.no_lines`). Line ids survive edits (production orders link to them); removing a line leaves its production order in place.
  - **Line photos** (`PreformLine` `HasImages`, at most 8 per line, `SavePreformRequest::MAX_LINE_PHOTOS`): details and measurements, on the show page and never on the customer's print. Files are matched to lines by their index in the submitted `lines` array (`lineImages()`), removal ids by the line's id. The form posts multipart (`_method: put` on edit) and **guards each save**: new photos over `uploads.max_file_uploads` or `max_post_bytes` aren't sent (save, then add the rest); `photo_count` lets the server refuse a save when PHP dropped files past `max_file_uploads`.
  - **Prices:** the browser prefills by customer type (`setPrefill`, `piecePrefill` in `lib/preforms.ts`), and new lines follow a customer-type change until someone types a price. A blank price sent to the server is filled from the catalog the same way. Prices are never trusted as totals.
  - **Money:** every figure is calculated in `PreparePreform` with `App\Support\Money` (integer cents). Subtotal = sum of line totals; one optional discount (`discount_type` amount | percent, `discount_value` as typed, `discount_amount` resolved in dollars, percent rounded half up, never above the subtotal); total = subtotal − discount. Remaining is always read from `payments` (see Customer accounts below). The figures in the form's sticky footer are a preview.
  - **Payments** (`payments`): see Customer accounts and payments. The preform form still records and edits the first payment (sales keeps doing that); at most one non-voided first payment per preform (partial unique index). The preform's Activity tab merges payment entries (`ActivityHistory::forPreform`).
  - **Changing the customer** moves what was recorded for the preform in the same transaction (`MoveRecordsToCustomer`): payments, supplier orders and maintenance requests naming it, and display items sold on it, deleted and voided ones too. Each logs its own change; the preform logs `customer_changed`, the customers `preform_moved_out` / `preform_moved_in`. **Refused when any payment is part of a transfer** (voided too: the other half stays). Anything that points a record at a preform (`SaveMaintenanceRequest`, `SaveSupplierOrder`, selling a display item) locks the preform first.
  - **Statuses:** active → pending/archived, pending → active/archived, archived → active (`PreformStatus::canMoveTo`). Active and pending are editable; archived and cancelled are read-only, and so are their production orders. Status changes are logged by hand with who, when and an optional note (`status` is not in the auto-logged fields).
  - **Cancel** is self-contained so it can be removed: `PreformCancellationController`, `CancelPreform`, `RestoreCancelledPreform`, its own migration, `preforms.cancellation.*` translations and `PreformCancellationTest`. It needs a reason, keeps payments as they are, and sets `cancelled_at` on the production orders. Only an admin restores to active, and the orders then return to draft or sent.
- **Production orders** (`production_orders`, `production_order_items`):
  - Customer, address, preform number and dates are always read from the preform; the order stores none of them.
  - **Types** come from the layout of the line's category (`GenerateProductionOrders::typeFor` asks `CatalogLists::layoutFor`) and stay fixed on the order: `living_room` (rows per size, stored only when above 0, then pieces without a size as named rows: `size_type` null, `name` set; on screen and print a row per size on the order, with the pieces without a size under them), `bedroom` (one row per piece, with notes and photos of its own), `generic` (pieces with quantities: other categories and custom lines). Every row may carry `length_cm` and `depth_cm` (prefilled from the catalog piece, editable), and a size with a side (a corner) carries `side` (`PieceSide`, null for any other size). Measurements and the side are part of `ProductionOrderItem::summary()`, so changing one is a real change (logged, "Updated after sending"). Living-room size rows take photos too (a sketch), printed with the order's photos. The living-room print lists only the sizes used (every active size, blank, on an empty order) and `ProductionOrderSheets::fitsHalfPage` counts those lines (`SIZE_COLUMN_LINES`): re-check against a real PDF when the layout changes.
  - **Status** is derived, never stored: `cancelled_at` → cancelled, `sent_at` → sent, else draft.
  - **Sent orders are cancelled, never deleted** (`ProductionOrderController::cancel`, `production_orders.update`, reason required, logged, shown to the factory with the reason). Drafts keep the two-step delete. `hasLinkedData()` is true once sent.
  - **When the preform line changes after the order was made** (`SavePreform::syncLines`, line ids survive edits):
    - *Line removed:* a sent order is cancelled with the reason "Line removed from preform" (`RetireProductionOrders`) so the factory sees it cancelled; a draft is soft-deleted. A cancelled order no longer counts as the line's order, so "Create production orders" can make a new one.
    - *Quantity, pieces or how it is sold changed:* the order is **kept** (the factory keeps working from it) and flagged for review (`FlagOrdersForReview`, drafts too). The first change stores `review_baseline` (the line as the order was last checked: `LineScope::of`) and `review_flagged_at`; the banner shows `LineScope::diff(baseline, line now)` ("Quantity 2 → 3", pieces added, removed or changed), so several edits add up and changing something back clears the flag. Price, colour and notes don't count.
    - *The showroom answers by saving the order* (`SaveProductionOrder` clears the flag). If that save really changes the order, the existing "Updated after sending" flag tells the factory to re-check it. The banner (`ProductionOrderReviewBanner`, with an "Update order" shortcut) and the "Needs review" badge are showroom-only: `review` is in `ProductionOrderResource`, never in `FactoryProductionOrderResource`.
    - Cancelling the preform marks its orders `cancelled_with_preform`, so restoring it brings back only those, not ones cancelled earlier for a removed line.
  - "Create production orders" makes one prefilled draft per line without an order that the factory makes (`source` factory or mixed, see Made by and supplier sourcing) (a full set takes the model's pieces × line quantity; a custom living room gets one named row). "+ Add production order" adds an unlinked one by hand.
  - **Line photos reach the order** as copies on the order's `images` (`App\Actions\Media\CopyLinePhotos`, each copy tagged `preform_line_media_id`), so the factory view and every print layout show them. Generating copies them all; a later change on the line is applied as a delta to the line's **draft** orders (a copy the showroom removed never returns, its own photos stay). A **sent** order is left alone and flagged for review instead: `LineScope` includes the line's photo ids (`photos_added` / `photos_removed` in the banner; drafts compare without them). No backfill for older orders.
  - Sending records `sent_at`/`sent_by` and is logged. A real change to a sent order sets `updated_after_sending_at` ("Updated after sending"); saving unchanged does not.
  - **Seller picker:** only active users with `preforms.create` (`User::sellers()`); a preform keeps its existing seller even if they lost the permission.
  - **Factory rules:** `User::seesFactoryViewOnly()` (the factory role, or anyone without `preforms.view`) gets only orders with `sent_at`, so a cancelled order it received stays visible while a cancelled draft never appears. Those users get `FactoryProductionOrderResource`, a whitelist with no prices, preform ids, payments, phones or activity, and they search by preform number or customer name only. Add to that resource with care: `ProductionOrderResource` extends it for the showroom.
  - Delete is two-step like other modules (`production_orders.delete`, then admin purge).
- **Made by and supplier sourcing** (`preform_lines.source`, `LineSource`, `LineDestinations`, `SupplierPrefill`):
  - Every preform line says who makes it: **factory** (the default, so older lines are unchanged), **supplier** or **mixed** (part each). Anyone who writes preforms sets it (sales asks the client when unsure). A request without the key keeps the line's value. It is in the preform's activity.
  - `GenerateProductionOrders` and the page's "Create production orders" skip supplier lines. A mixed line's production order holds the **whole line**: while it is a draft, the showroom (never the factory) is reminded "Part of this item is ordered from a supplier. Remove those parts before sending to the factory." (`ProductionOrderResource::mixed_line_reminder`, `components/production-orders/mixed-line-reminder.tsx`).
  - **Changing the source never deletes or cancels anything**: the factory may already be working. The preform line (and the production order page) shows a warning derived on read ("has a production order but is now supplier only", "has a supplier order but is now made by the factory"), and the person cancels the order themselves, with a reason the factory sees.
  - **One supplier order per supplier.** "Create supplier orders" (preform page, Supplier orders tab, `supplier_orders.create`, so admin and accounting; sales sees status only) opens the supplier order sheet prefilled with the supplier and mixed lines that have none yet. `supplier_order_lines.preform_line_id` links them, so one preform line can be split across several orders and suppliers (a line already ordered is added by hand from the sheet's select).
  - **Details, never Notes.** The prefill's details are the pieces, the colour and the line's `notes` (labelled "Details"). `remarks` (labelled "Notes") are internal: never copied to a supplier line, its PDF or the WhatsApp text (`SupplierPrefill`; tests guard it).
  - **Where it shows** (`LineDestinations`, the one definition): each preform line, and the showroom orders log (screen and print), say Factory and/or each supplier with: no order yet, not sent, sent (date), arrived or delivered. The supplier orders list (filter `sent`), the supplier page and the preform's tab show Sent / Not sent. The customer's statement does not mention suppliers: it is handed to the customer and is about money.
  - **The factory never sees any of it**: no supplier orders, items or names, no `source`, and no supplier line anywhere it can open (`FactoryIsolationTest`; `FactoryProductionOrderResource` gains nothing).
- **Supplier items** (`supplier_items`, `SupplierItemController`, `SupplierItemResource`, `pages/supplier-items`): what each supplier sells us: name, category (`CatalogLists` key, optional), description, photos (`HasImages`, at most 8), buy, wholesale and retail prices (all optional), `archived_at`. Listed under the catalog nav group and on the supplier page; the list searches item and supplier names.
  - **Permissions** `supplier_items.*` (admin all; accounting view, create, update; sales view; factory none). These defaults are ours: confirm with the client.
  - **Prices:** the buy price is sent and taken with `models.view_cost` **or** `supplier_orders.view` (they read it on every order anyway); wholesale and retail with `models.view`. Keys are absent otherwise, input is ignored and stored values kept; `ActivityResource` strips them the same way.
  - An item never moves to another supplier. Archived items aren't offered (an order line keeps the one it has). "Delete permanently" is admin-only, on archived items never ordered. `Supplier::hasLinkedData()` counts items.
  - **On a supplier order line** (`SupplierItemPicker`, the chosen supplier's active items): fills the description, details and buy price, and its photos are copied on save. Changing the order's supplier drops the picked items.
  - Filling a preform "Other item" from a supplier item was proposed and left for later.
- **Printing** (`PrintController`, `resources/views/print`, `resources/css/print.css`):
  - **Blade, not Inertia.** Print pages have no app shell or React, so they load fast on tablets and render the print language regardless of the user's UI language. Routes live in the `print.` group (`/print/...`) behind `UsePrintLanguage`: `?lang=ar|en`, else the default print language of the system settings (Arabic unless changed).
  - **A job is a list of `PrintSheet`s** (Blade view + data). `print/job.blade.php` renders them in order, each starting a new page. It waits for fonts and images, then calls `window.print()`; its screen-only toolbar (Print, language, photos) is the fallback where a tablet blocks the automatic dialog.
  - **One sheet per page, on any device.** The job view sets a fixed layout viewport the size of the sheet (`width=794`, landscape `1123`), never `device-width`, so a phone lays the page out like the paper. **The page budget:** A4 less the 10mm margins is 277mm tall, but a document meant to fill a page stops at **258mm** (the preform's filler `FULL_PAGE`, the living-room halves at 126mm + 6mm gap, bedroom boxes); the 19mm left over absorbs margins a phone or tablet browser adds. Never size anything to the full 277mm, and keep heights that only suit the paper preview (`min-height: 297mm`) inside `@media screen`: a 210mm landscape `min-height` once left a blank second sheet on every landscape print (`PrintingTest` guards the viewport, the fill height and the CSS heights). Headless `page.pdf` ignores the phone viewport, so verify one-page fits by adding margin (`@page { margin: 15mm }`) in the test run, not only by phone emulation.
  - **Paper rules.** A4 portrait, 10mm margins, black on white, thin lines, no fills, photos in greyscale (`.photo`). Logical properties only. Wrap numbers, dates and money in `.num` (never on a cell: it sets `direction` and would flip logical borders); user text in `<bdi>`. Format with `PrintFormat` (`money`, `date`, `address`, `photos`, at most 4 per area, using `thumb`). Labels are `print.*`, in the wording of the paper forms; the factory's labels must never include prices.
  - **Page breaks.** `thead` repeats by itself; rows have `break-inside: avoid`. Keep a block whole with a wrapper using `break-inside: avoid` (never `tfoot`, which repeats on every page). An element with `data-fills-page` and a `data-filler` row stretches to the page bottom when it fits on one page, as the preform does. Cancelled documents get `print.partials.watermark` (needs `print-color-adjust: exact`, or the browser darkens it).
  - **Living-room halves.** `ProductionOrderSheets` pairs living-room orders two per A4 page, keeping their order. An order estimated not to fit in a half (details length, wrapped header, marks, photos, or too many pieces without a size under the size quantities: `SIZE_COLUMN_LINES`) takes a full page rather than being cut off; if the half-page layout changes, re-check `HALF_PAGE_LINES*` against a generated PDF.
  - **Business details** (system settings): preforms, payment receipts and customer and supplier statements include `print.partials.letterhead` and `print.partials.footer-note` with `$business` (`PrintController::businessDetails()`, in the print language). Empty fields print nothing. Field lengths keep the letterhead to a couple of lines; it counts against the page budget below.
  - **Print options** are query parameters every `PrintMenu` understands: `lang=ar|en` (sent only when chosen; the menu starts on the shared `print.default_language`), `photos=0`, `amounts=0` (delivery sheet), `prices=1` (the supplier's order), `cancelled=1` (a preform's batch includes cancelled orders; off by default). `PrintMenu` is one joined split button (main action, divider, options arrow) built with logical classes, so it mirrors in RTL; add options through its `photos` / `prices` / `amounts` / `cancelled` props rather than new controls.
  - **Server-side PDF** (`PdfRenderer`, `?format=pdf`): iOS/iPadOS Safari applies its own margins and page breaks to a web page but prints a PDF exactly, and we can't test Safari here, so every print page can also come back as a PDF rendered by headless Chromium. Nothing is laid out twice: the PDF *is* the print page.
  - **Same route, same everything.** Add `?format=pdf` to any `print.*` URL (`&download=1` for an attachment instead of inline). The action runs as usual (permission, 404 when there is nothing to print, the factory's sent-only rule), then `PrintController::job()` returns the PDF instead of the view. Chromium opens the same URL without `format`/`download`, carrying the visitor's session cookie (only that cookie, set for the page's host: `PrintController::rawCookie`, `useCookies`), so it gets exactly what that person would see (no prices for the factory, no amounts without `preforms.view`) and every option (`lang`, `photos`, `amounts`, `cancelled`, `ids[]`, `date`). `@page` (A4 portrait or landscape, 10mm) is honoured through `preferCSSPageSize`. A new printable document needs nothing extra beyond a `filename:` for `job()`.
  - **Host.** Chromium goes to the host the request came in on (`$request->getSchemeAndHttpHost()`), so photos and fonts load from where the visitor got them. That host is always a trusted one (see Trusted hosts): without that check a forged `Host` header sent Chromium, with the cookie, to any address and returned the page as a PDF. `BROWSERSHOT_BASE_URL` overrides it when the server can't reach itself by the public address (container, proxy). The session cookie only ever goes to that host, and the browser options go through a temp file (`writeOptionsToFile`), not the command line, so a failed render never logs the cookie.
  - **Ready flag.** `print/job.blade.php` sets `<html data-ready="1">` once fonts are in and short documents are stretched; `PdfRenderer` waits for it (and for `[data-sheet]`). The automatic `window.print()` is skipped when `navigator.webdriver` is true.
  - **Filenames:** `preform-16.pdf`, `production-orders-preform-16.pdf`, `preform-16-with-orders.pdf`, `production-order-<id>.pdf`, `production-orders.pdf` (picked), `delivery-sheet-2026-11-10.pdf`, `showroom-orders-log-<date>.pdf`, `showroom-price-list-<date>.pdf`, `statement-customer-<id>-<date>.pdf`, `receipt-<number>.pdf`, `supplier-orders-log-<date>.pdf`, `statement-supplier-<id>-<date>.pdf`, `warehouse-orders-<date>.pdf`, `warehouse-stock-<date>.pdf`, `maintenance-schedule-<date>.pdf`, `supplier-order-<id>.pdf`.
  - **Failure.** The render has a timeout (`BROWSERSHOT_TIMEOUT`, 60 s; PHP's time limit is raised to match, and `memory_limit` to at least `BROWSERSHOT_MEMORY_LIMIT`). Any failure is reported and answered with `print/pdf-failed.blade.php` (500, translated into the print language, with a button to the same document's print page).
  - **PrintMenu.** *Download PDF* (a submenu when the menu has several actions). On iOS/iPadOS (`useIsIos()`: iPhone/iPod/iPad user agents, or a touch "Mac" for iPadOS 13+) every print action opens the PDF instead of the print page; everywhere else they keep opening the print page. The first render is always non-iOS (SSR); the real answer arrives after hydration.
  - **Needs a server that answers two requests at once** (Chromium requests the page and its assets while the first request is still waiting): Herd, or nginx/Apache with PHP-FPM. PHP's built-in server (`php artisan serve`) on Windows has one worker and times out. To check PDFs there, run a second `php artisan serve --port=8001` and call it with the header `Host: localhost:8000`, so the first server answers Chromium.
  - **Tests** fake `PdfRenderer` (`fakePdfRenderer()` in `PrintingTest`) and check permissions, `application/pdf`, filenames, the URL and options handed to Chromium, and the failure page. After changing print layouts, check a real render by hand: a preform, a paired living-room sheet and the delivery sheet in Arabic must each be exactly 1 page.
- **Marks.** Production order prints carry a Draft mark (not yet sent), Updated after sending and Cancelled (also a watermark). "Print all" skips cancelled orders; a single cancelled order still prints from its own page. A job can be `landscape` (`PrintController::job(..., orientation: 'landscape')`).
  - **Permissions.** Whoever can view a document can print it. The route carries the permission; `visibleOrders()` keeps the factory to sent orders. Printed orders use only what `FactoryProductionOrderResource` allows: no prices, payments or phones.
  - **Adding a printable document:** (1) a view in `resources/views/print/`, labels as `print.*` in both language files; (2) a `PrintController` action returning `$this->job($title, [new PrintSheet('print.x', [...])])`; (3) a route in the `print.` group with the module's view permission; (4) `<PrintMenu actions={[{ label, url: (query) => route.url(id, { query }) }]} />` on the page (`php artisan wayfinder:generate --with-form`); (5) a test that the permission holds and the key content appears, then check a PDF from headless Chrome (`page.pdf` with `preferCSSPageSize`) at one line and at many.
- **Showroom orders log** (`ShowroomOrdersController`, `ShowroomOrderLog`, `pages/showroom-orders`): read-only, nothing is typed into it. Rows are active and pending preforms.
  - **Grouped by delivery date.** `ServerDataTable` takes `groupHeader` (a heading row where a group starts); the log uses it while sorted by delivery date, with true counts per date for the whole selection (`date_counts`, not just the page).
  - **Dates.** `filter[period]` is `upcoming` (default, today onward) or `all`; a chosen from/to range replaces it. A `TableQuery` default can't be cleared, which is why "all dates" is an explicit choice rather than an empty filter.
  - **Print** (`print.showroom-orders-log`, landscape) reads the same `ShowroomOrderLog::table()` through `TableQuery::rows()`, so it prints exactly what the filters select. Money never appears in the log.
  - Lines are described by `LineSummary` (shared with deliveries and both printed sheets).
- **Delivery schedule** (`DeliveryController`, `DeliverySchedule`, `pages/deliveries`): every **active** preform is a delivery on its `delivery_date`; one delivery team.
  - **Order within a day:** `preforms.delivery_position` (null sorts last, then preform number). Reordering sends the day's full ordered id list and is refused if it doesn't match the day exactly (`ReorderDeliveries`); each delivery that moved gets an activity entry (`delivery_position`). Rescheduling changes `delivery_date` (logged by the model) and puts the delivery last on its new day. `delivery_note` is logged like any preform field.
  - **Permissions:** `deliveries.view` to see, `deliveries.update` for every edit; neither needs `preforms.update`. Money (`remaining`, the printed amounts) is only sent to people with `preforms.view`. The migration that introduced the schedule grants `deliveries.update` to an existing sales role once; the seeder won't override later matrix edits.
  - **Delivered / Postpone** reuse `ChangePreformStatus` (active → archived / pending) and are refused for any other status. Postponing requires a note.
  - **UI:** Day and Week. The Day view is a **full-width route list** (`DeliveryRouteList`, one `DeliveryRow` per stop in route order, aligned with the header and the overdue banner); the Week view is the strip below. The menu always has Move up/down for keyboard users; the arrows show on `pointer-coarse:`. An overdue notice (active preforms with a past delivery date) links to the oldest.
  - **The Week view is a strip of days that slides** (`components/deliveries/delivery-strip.tsx`), not a Monday-to-Sunday week: `?view=week&date=` is the day the strip *starts on*, and the server sends a window of 42 consecutive days (`DeliverySchedule::window()`: 14 before, 27 after) so it can slide without a request. The strip is a horizontal scroll box (`scroll-snap`, `motion-safe:scroll-smooth`, hidden scrollbar); how many days show at once (1 to 7, at least 10.5rem each) is a **container query** (`@min-[…]` on the columns), so the server-rendered page is already right and no JS measures widths. Arrows slide one day, the double arrows a week (`rtl:-scale-x-100`), Today and the date picker slide too; `scrollToDay()` is the strip's handle, and a day the loaded window can't show first (or beyond its end) is loaded as a new window instead (pushed to history). Direction needs no mirroring: "start" is the inline-start edge, and `scrollIntoView`-style alignment is computed from `getBoundingClientRect` against it.
  - **Keeping the URL and the window in step.** When scrolling rests (debounced, snapped to a day) the strip tells the page which day it starts on (`onSettled`); the page replaces the URL (`?date=`, `replace: true`, `preserveState`, partial `only`) and the server returns a window around the new start. A layout effect then puts the *wanted* start day back at the edge before paint (`wanted` ref in the strip), so new days arriving never flicker or jump. Pitfalls handled on purpose: quick clicks accumulate in the page's `asked` ref; a slide the page asked for survives pauses on the way (`goalUntil`); a far jump ignores settles until its window arrives (`jumping`); the URL visit waits for reorder/reschedule requests in flight (`editing`), because a new visit cancels them. Back/Forward moves the strip (the `start` prop changes by itself).
  - **Day view rows** (`DeliveryRow`): inline-start zone (drag handle, place, `#number`), middle zone (name, phone with call/WhatsApp, `area · address · floor`, goods one line per item, text wraps rather than being cut), inline-end zone (progress badge (Ready for delivery, Partly arrived n of m, Waiting), amount to collect, note or Add note) and the actions menu at the corner. The zones are a grid that answers to the **list's width** (`@container` on the `<ul>`, `@3xl`), not the window: side by side when wide, stacked under the header row when narrow, so tablets and phones need no JS. The menu, badges, handle, amount and note live in `delivery-parts.tsx`, shared with the strip's card. An empty day is a centered `EmptyState`.
  - **Linking to one delivery:** `/deliveries?date=<day>&highlight=<preform id>` (the weekly plan's delivery rows). The controller passes `highlight` (digits only, else null); the page scrolls the `[data-delivery-id]` element to the middle and rings it for 2.5 seconds (`FLASH_CLASSES`, no motion with reduced motion). The row's menu has *Open preform*.
  - **Compact card** (`DeliveryCard`, used in the strip; the Day view uses rows): header (handle, place, number, menu), badges under it, then name, phone, area, address and floor muted, goods one line each, the amount to collect on its own row, all single lines cut with an ellipsis and their full text as the tooltip (`<Clip>`: `dir="auto"`, so an English address in the Arabic UI is cut at its end). `LineSummaryList` and every inline list use `listSeparator(locale)` (Arabic comma in Arabic, Latin comma otherwise), never a hardcoded one.
  - **Drag** (`useDeliveryDrag`, `pointer-fine:` handle) uses **pointer events**, not native HTML5 drag (which synthetic mouse input, and so headless Chrome, can't drive). The pointer is hit-tested with `elementFromPoint` against `[data-delivery-id]`/`[data-delivery-date]` cards and `[data-delivery-day]` columns. Dropping on the same day reorders; dropping on another day reschedules (same rules as the Reschedule dialog: not before the order date, logged). Both use `router.optimistic`. **A drop lands where the caramel line is.** `targetAt` reads the slot from the pointer's height against the middles of the day's *other* cards (over a card, a gap or the heading alike; an empty day gives `id: null`), `slotPosition()` turns it into the 1-based `position` the reschedule endpoint takes (`RescheduleDelivery` shifts the others and renumbers the day), and the optimistic update splices the card in at that place. The line is the dragged card's `before`/`after` marker on the neighbour (`dropEdgeOf`), or a line at the top of an empty day; the not-allowed message overlays the column so cards never shift while dragging. Escape cancels; a day before the order date shows as not allowed. **Holding a card near the left or right edge of the strip slides it** (`scrollerRef`; a `requestAnimationFrame` loop at a speed in pixels per *second*, so it doesn't depend on the refresh rate, and the direction is physical in both languages), re-hit-testing each frame, so a card can be dropped on a day that was out of view; the strip asks for more days (`onNearEdge`) before the loaded ones run out, and snapping and smooth scrolling are off while dragging. Check drags with Puppeteer's `page.mouse` (down, move in steps, hold near the edge until the target day is under the pointer, up), in English and Arabic.
  - **Strip columns carry their own padding** (`p-2.5`, transparent border), and the drop highlight is a tint plus an inset ring on the whole column (header and cards). Text therefore never touches the ring or the scroller's edge, so the first and last visible columns are never cut in either direction. Don't pad the scroller itself: `offsetOf`, `measure().count` and the `settle` check would have to subtract it.
  - **Undo.** Every reschedule answers with a toast whose Undo button (`Toast::success(..., action: [...])`) sends the delivery back to its old date and place (`position`). A toast `action` is `{label, url, method, data}`; `useFlashToast` turns it into an Inertia visit.
  - **Dashboard** "Deliveries this week" counts active preforms due Monday to Sunday of the current week, for anyone with `deliveries.view`.
  - **Print** (`print.delivery-sheet`, A4 portrait): the day in route order; `?amounts=0` hides the amount column (and it is never sent without `preforms.view`).
- **Customer accounts and payments** (`CustomerAccountController`, `PaymentController`, `app/Actions/Payments`, `CustomerBalances`, `CustomerLedger`, `pages/customer-accounts`). Admin and accounting only: `customer_accounts.view` for the list, accounts, statements and receipts, `.create` to record a payment, `.update` to void, refund or move.
  - **Without `customer_accounts.view`** (sales), a preform shows only its first payment (while not voided) and the paid and remaining totals: instalments, refunds, transfers, voids, receipt numbers and `held` never reach the props, the activity timeline (`ActivityHistory::forPreform`, `ActivityResource::isHiddenFrom`, user pages too) or the print. One rule: `Payment::scopeShownWithoutAccounts()` / `isShownWithoutAccounts()`; `PaymentResource` leaves out `receipt_number`.
  - **Dates:** no payment, refund or move is dated before its preform's order date (`RecordPayment::ensureNotBeforeOrder`, both preforms of a move; collected on delivery is dated today), checked in the dialogs too. An order date can't move later than a payment already recorded (an unchanged date is left alone).
  - **Payment kinds** (`PaymentKind`): `first_payment` and `installment` are money received; `refund` gives money back from a cancelled preform; a transfer is two linked rows (`transfer_out` on the cancelled preform, `transfer_in` on the other, `related_payment_id` both ways, no method). `PaymentKind::sign()` is the one rule (refund and transfer_out subtract). `SIGNED_AMOUNT_SQL` and `RECEIVED_SQL` spell it out for SQL and `PaymentKindTest` keeps them equal.
  - **One calculation.** Paid = Σ signed amounts of payments that aren't voided. A preform's remaining = total − paid, and **0 when cancelled**: what was paid on it is *held* (`heldCents`) until refunded or moved. Read it through `Preform::paidCents()`/`owedCents()`/`remainingAmount()` (PHP, or `withPaid()` for lists) and `Preform::OWED_SQL` for sorting. Never `withSum('payments', 'amount')`.
  - **Account figures.** Ordered = totals of the customer's preforms that aren't cancelled (deleted preforms never count); paid = net paid on all of them (money held on cancelled preforms included); remaining = ordered − paid. A move doesn't change the balance; a refund raises it. Outstanding = Σ positive remainings. Collected = first payments + instalments by `paid_on` (not refunds or transfers). The list, its summary cards and the dashboard use `CustomerBalances` (SQL); the account page, the Account tab and the statement use `CustomerLedger` (PHP). `BalancesAgree` tests keep them equal.
  - **Limits** are checked in the actions under `lockForUpdate` on the preform(s): a payment ≤ remaining (not on cancelled or deleted preforms; pending and delivered are fine); a refund or move ≤ held; a move only to a live preform of the same customer and ≤ its remaining.
  - **Pay on account** (`RecordAccountPayment`, `POST customer-accounts/{customer}/payments`, `account-payment-dialog.tsx`, `customer_accounts.create`): the account page's "Record payment" (the per-preform dialog is only on the preform's page). The split stays hidden behind "Change split" (not offered when only one preform owes), and no `allocations` are sent unless it was opened. One amount spread over the customer's preforms that accept payments and still owe. Oldest first by order date then number (the server's default when no `allocations` are sent; the dialog mirrors it), editable before saving. The shares must add up to the amount, each at most its preform's remaining, and the amount at most the total still owed (nothing paid ahead). Each share is an ordinary instalment through `RecordPayment`; all in one transaction with all the customer's preforms locked in id order. A next payment date goes on **every** preform still owing afterwards.
    - The rows share `account_payment_id` and are **one receipt with one number**: only the first row takes `receipt_number`, the others read it from `account_receipt` (`Payment::displayReceiptNumber()`). `account_receipt` holds the figures as they were (each preform's applied and remaining after, the total remaining, the next date), so `print/account-receipt.blade.php` never changes on reprint; voided parts are marked, all voided is watermarked.
    - A group of one row is a normal payment on screen: `PaymentResource` sends `account_payment_id` only when the group has more than one row, so the list's label and the void dialog follow, and it prints the ordinary receipt (`payment-receipt`), not the pay-on-account one.
    - Voiding a part asks: the whole payment (`scope=group`, the default) or only that part.
    - A preform that shared a pay on account with another preform can't change customer (`Preform::sharesAccountPayment()`), like one with a transfer.
  - **Never deleted.** A mistake is **voided** (`voided_at`, `voided_by`, `void_reason`, logged by hand as `voided`): it stays, struck through, and stops counting. Voiding a transfer voids both rows. A void is refused if it would leave a preform paid less than $0 (the money was already refunded or moved).
  - **Collected on delivery.** Marking delivered (preform page or schedule) takes an optional `collected_amount` + `collected_method`, prefilled with the remaining, only for `customer_accounts.create` (403 otherwise). `DeliverPreform` records the instalment (dated today, note "Collected on delivery") and archives in one transaction.
  - **Ledger** (`CustomerLedger::for`): preform created (charge +total, order date), preform cancelled (charge −total, cancellation date), payments, refunds (negative payment), transfers (one line, no effect), voided payments (struck, no effect); running balance in cents, sorted by date, then created → payments → cancelled → refunds. Entries are types + numbers, translated by `useLedgerDescription()` and `CustomerLedger::describe()` with the same `customer_accounts.ledger.*` keys.
  - **Receipts:** `receipt_number` from the `receipts` counter (`TakeDocumentNumber`), given in `Payment::saving` to money that changed hands (received or refunded, amount > 0). Transfers and $0 rows have none.
  - **Prints:** statement (`print.customer-statement`, A4) and receipt (`print.payment-receipt`, **A5**: `job(..., paper: 'a5')` sets `@page A5`, viewport 559 and `.sheet-a5`; keep it under 171mm).
- **Supplier orders and balances** (`SupplierOrderController`, `SupplierPaymentController`, `app/Actions/SupplierOrders`, `app/Actions/SupplierPayments`, `SupplierBalances`, `SupplierLedger`, `SupplierOrderLog`, `pages/supplier-orders`, `components/supplier-orders`). Goods ordered from outside suppliers, often for a customer. Permissions are the existing `supplier_orders.*` (accounting and admin); paying and voiding use `supplier_orders.update`; there is no new permission.
  - **Order** (`supplier_orders`, `supplier_order_lines`): supplier (active ones only for a new order), optional customer and/or preform (a preform brings its own customer), order date, expected receipt date, voucher number (رقم البون), notes, lines (description, details, integer quantity, optional buy price, photos, optional preform line and supplier item) and a `total`. Every figure is worked out in `SaveSupplierOrder` in integer cents (`App\Support\Money`); the browser's totals are never read, and the form's total is a preview. Orders are referred to as `#<id>` (no document counter). A model update is one activity entry with the changed fields and a `lines` map (like preforms).
  - **Buy price is optional** (`unit_price` null): the line counts $0 until priced. The "owed from the order date" rule is unchanged, the total just grows when a price is entered.
  - **Line photos** (`SupplierOrderLine` `HasImages`, at most 8): copies of the linked preform line's and supplier item's photos (`CopyLinePhotos`, tagged so a relink replaces only its own copies) plus uploads. A later change to the preform line's photos reaches orders that are still ordered and **not sent**. The sheet posts multipart (`_method: put` on edit).
  - **Sent** (`sent_at`, `sent_by`; null = "Not sent yet"), separate from status: it says nothing about the goods or the balance. `ChangeSupplierOrderStatus::markSent` / `undoSent`, logged `sent_to_supplier` / `sending_undone`, `supplier_orders.update`, refused once cancelled or deleted. Changing what the supplier received (dates, a line's description, details, quantity or photos; not prices) sets `updated_after_sending_at` until it is sent again; moving the order to another supplier makes it not sent.
  - **Send on WhatsApp** (`SupplierOrderWhatsApp`, free, no API): the dialog offers the PDF download, opens `https://wa.me/<supplier phone>?text=…` (order number, item lines, expected date, "The PDF is attached", in the default print language; the file is attached by hand), and stamps sent only when "Yes, I sent it" is pressed. Disabled with the reason when the phone is blank (the supplier form requires one).
  - **The supplier's PDF** (`print.supplier-order`, `supplier_orders.view`, A4): supplier, order number and dates, lines with quantity, details and photos in **colour** (the one exception to the greyscale rule: the supplier matches fabrics). Never the customer, preform number, voucher or notes, and no prices unless `?prices=1` (the print menu's "With prices").
  - **Status** is stored (`SupplierOrderStatus`), changed only through `ChangeSupplierOrderStatus`, each change logged by hand: *ordered* → *received* (a date, not before the order date or in the future; **Undo receipt** goes back to ordered) and *ordered* → *cancelled* (reason required, final). Edit only while *ordered*. **Delete** hides an order entered by mistake (not once received), a user with `supplier_orders.delete` can restore it, and there is **no permanent delete**: orders are money.
  - **Design rules that are ours, not the client's (flag them, confirm with the client):**
    1. **What we owe counts from the order date**, for every order that isn't cancelled or deleted. Receiving the goods changes nothing. (The alternative is to count only received orders.)
    2. **Balance = owed − payments that aren't voided**, and it can be negative (credit with the supplier). The suppliers list, the dashboard's "Owed to suppliers" and the ledger agree; "owed" in the totals only sums balances above 0.
    3. **A payment can't exceed the balance** unless "Advance payment" is ticked (`is_advance`); with a balance of 0 or less every payment needs the tick. Checked in `RecordSupplierPayment` under `lockForUpdate` on the supplier (order actions lock it too).
    4. Payments belong to the supplier, not to one order.
  - **One calculation.** `SupplierBalances` (SQL: the suppliers list's `balance` column and sort, `outstandingCents()`, `awaitingReceiptCount()`, and `balanceCents()` for the limit) and `SupplierLedger::for()` (PHP: summary, orders, payments and the ledger) must always give the same figure; `SupplierBalancesTest` ("one calculation everywhere") keeps them equal. Ledger: order placed (+total, order date), cancelled (−total, cancellation date), payments (−), voided payments struck through with no effect; running balance in cents, sorted by date, then placed → payment → cancelled. Entries are types + numbers, translated by `useSupplierLedgerDescription()` and `SupplierLedger::describe()` with the same `supplier_orders.ledger.*` keys.
  - **Supplier payments** (`supplier_payments`): amount, method (`SupplierPaymentMethod`: cash, Whish, other with `method_note`), date (not in the future), note, `paid_by`. **Never deleted**: a mistake is **voided** (`voided_at`, `voided_by`, `void_reason`, logged by hand as `voided`); it stays struck through and the balance goes back up.
  - **List** (`SupplierOrderLog::table()`, shared with the print): columns like the paper form 08 (customer, order date, supplier, receipt date, voucher number, details) plus total and status. Search: supplier, customer, voucher number. Filters: status (default **ordered**; `all` is an explicit choice because a default can't be cleared, `deleted` only with the delete permission), supplier, and an order-date range (`from`/`to`). The receipt date shown is the received date, else the expected one.
  - **Supplier page:** Orders and Balance tabs (only with `supplier_orders.view`; the page is also reachable with only `suppliers.view`, and then `account` is `null`). The suppliers list has a Balance column and sort for the same people (`SupplierResource` sends `balance` only then). `Supplier::hasLinkedData()` is true once it has orders or payments.
  - **Sales sees no prices.** The preform page has a *Supplier orders* tab for anyone with `preforms.view`, fed by `PreformSupplierOrderResource`, a whitelist: supplier, status, order/expected/received dates and the items, never totals, prices, voucher or notes. Add to it with care. Rows link to the order only for people with `supplier_orders.view`.
  - **Dashboard:** `owed_to_suppliers` and `supplier_orders_awaiting` for `supplier_orders.view`.
  - **Prints:** `print.supplier-orders-log` (A4 **landscape**, the filtered list in form 08's columns; `?amounts=0` hides the total) and `print.supplier-statement` (A4, ledger with running balance). Both need `supplier_orders.view`; filenames `supplier-orders-log-<date>.pdf` and `statement-supplier-<id>-<date>.pdf`. A quantity is printed as one `<bdi>` ("4 × Brass legs", `SupplierOrderLine::summary()`): a separate `× 4` span lands on the wrong side in Arabic.
  - **Pickers:** `SupplierPicker` (`suppliers.search`, active suppliers) and `PreformPicker` (`preforms.search`, live preforms), both registered before the `{id}` routes.
- **Warehouse** (`WarehouseController`, `StockItemController`, `app/Actions/Warehouse`, `WarehouseOrderLog`, `WarehouseEntry`, `WarehouseStates`, `StockLog`, `pages/warehouse`). Two tabs. Permissions are `warehouse.view/create/update/delete`.
  - **State per order, not per preform.** Every sent, not cancelled production order and every not cancelled supplier order linked to a preform has a `warehouse_state` (`WarehouseState`): `waiting` (default) → `arrived` (date, by, note) → `delivered` (date, by), or `waiting` → `delivered_directly` (date, by). Undo goes one step back (delivered → arrived, arrived or delivered directly → waiting). `ChangeWarehouseState` (arrive, deliver, deliverDirectly, undo) locks the **preform first**, then the supplier, then the order, checks the rule again and logs by hand on the order's log (`warehouse_arrived`, `warehouse_delivered`, `delivered_directly` and their `..._undone`). The date defaults to today, any past day is fine, never the future; a delivery can't precede the arrival. An order can change only while it is live (sent and not cancelled, for a production order) and its preform is **active or pending**.
  - **Supplier orders: "received" is "arrived".** One concept: `ChangeSupplierOrderStatus::receive` sets the status, `received_on`/`received_by` **and** `warehouse_state = arrived`; `undoReceipt` resets all of them (and is refused while the goods are `delivered`: undo the delivery first). "Delivered directly" sets the status to received, `received_on` and `warehouse_delivered_on` to the day and the state to `delivered_directly`; its undo goes back to ordered. An order not linked to a preform keeps the plain Received / Undo buttons; a linked one gets the warehouse buttons instead (`SupplierOrderResource::warehouse.can_change`). Rule 1 of supplier balances (owed from the order date) is untouched.
  - **Who presses:** production orders need `warehouse.update`; supplier orders `warehouse.update` **or** `supplier_orders.update` (`WarehouseStates::canChange`; the factory view never). The buttons sit at the top of the production order and supplier order pages (`WarehouseStateActions`) and in the warehouse list's row menu; both open `WarehouseStateDialog`. Routes: `warehouse/{production-orders|supplier-orders}/{order}/{arrive|deliver|deliver-directly}` (POST) and `.../{order}` (DELETE, undo).
  - **The preform's progress is derived** (`WarehouseStates`, the one definition in SQL and PHP): its orders are its sent, not cancelled production orders (drafts don't count: the factory hasn't got them) and its not cancelled supplier orders; an order is *complete* when it is not waiting. **Ready for delivery** = at least one order and all complete; **Partly arrived (n of m)** = some; **Waiting** = none; no badge when it has no order or is no longer waiting for its delivery. `Preform::scopeWithWarehouseProgress()` (lists), `scopeReadyForDelivery()`, `scopeInWarehouse()` and `WarehouseStates::progress()` agree (`WarehouseStatesTest`). `preform.warehouse_progress` is on the preform page, `delivery.warehouse_progress` on the schedule's card and row, and the weekly plan.
  - **Delivering the preform** (`DeliverPreform`: the schedule's "Delivered" and the preform page's archive) marks every *arrived* order delivered, dated **today** (the same day the collected payment is dated: `DeliverPreform` takes no date), by the actor, in the same transaction. Waiting orders are left alone. Marking every order delivered does **not** archive the preform: delivery stays the schedule's decision.
  - **The old stamp is retired.** `preforms.warehouse_received_on/_note/_by` are still in the table (a later cleanup drops them) but nothing reads or writes them. The migration backfilled them: the stamped preform's sent, live production orders became `arrived` on that date by that user, received supplier orders `arrived`, and orders of preforms already archived `delivered` (dated by the last move to archived).
  - **List (form 07), one row per order** (`WarehouseOrderLog::table()`, rows are `WarehouseEntry`, a read-only model over a `UNION ALL` of both order tables, orders loaded in two queries by `WarehouseEntry::loadOrders`): customer, preform number (link), the order (link, with its kind and a supplier order's items), where it is, arrival date, delivery date, notes. `filter[stage]` is `in_warehouse` (default: arrived orders of active or pending preforms), `waiting`, `ready` (arrived orders of a preform whose every order is in, marked "Ready for delivery"), `delivered` (delivered and delivered directly) or `all` (explicit; a typed search starts on it); also an area filter and a delivery-date range. Rows of deleted or cancelled preforms never show. The factory view gets no supplier rows (and no preform link, prices, payments or phones). The dashboard's **"Orders in warehouse" counts orders** (arrived), the same query as the list's default view; the summary also shows the preforms ready for delivery.
  - **Goods (`stock_items`), "Add goods".** Showroom stock or **customer goods** (`StockKind`): customer goods need a customer, may name one of **that customer's** preforms (old goods from before the system have none; the preform is locked while linked) and carry a reason. Entered like a production order: a catalogue model (optional) or a name, its category (`CatalogLists`), **pieces** (`stock_item_pieces`: name, size from the living-room sizes, a side for sizes that have one, quantity, length and depth in cm; picking a model fills them in), colour, several photos (`HasImages`, `images`), date in, place, notes. The old free-text `contents` became one named piece per item. `SaveStockItem` writes the item, pieces and photos in one transaction and logs one entry. Customers with goods can't be deleted for good (`Customer::hasLinkedData`), and `MoveRecordsToCustomer` moves goods with their preform.
  - **Prices reuse the catalogue's gates exactly:** `sale_price` is sent and taken only with `models.view`, `cost_price` only with `models.view_cost` (keys absent, not null; input from others is ignored and the stored values kept; `ActivityResource` strips both). The list's header totals (`StockLog::totals`): items and units in stock for everyone, the sale value (price × quantity) with `models.view`, the cost value with `models.view_cost`. Filters: kind, customer, status (default in stock).
  - Status (in stock / sold / removed) still changes only through `ChangeStockStatus`; "Delete" archives, `warehouse.delete` restores, only an admin deletes for good. Stock made from a display item (`showroom_display_item_id`) shows "From the showroom", gets its pieces from the displayed pieces (or the model's) and has **Return to showroom** (see Showroom display); a showroom item's stock is created even for a user without `warehouse.create`, because it is a consequence of moving it.
  - **Permissions that are ours, not the client's (flag them):** sales sees, records arrivals and keeps goods (`view`, `create`, `update`); accounting and the **factory** can view (the factory may need to know what is already finished). The migration grants these once to existing roles; the seeder won't override later matrix edits.
  - **Prints** (`print.warehouse-orders`, A4 landscape, form 07's columns, one row per order, honours the filters; `print.stock-list`, the filtered goods with their pieces). No money anywhere.
- **Maintenance** (`MaintenanceController`, `app/Actions/Maintenance`, `MaintenanceLog`, `pages/maintenance`): after-sales requests, **no cost** (repairs are on us). Permissions `maintenance.*`; sales has view and create.
  - **Fields:** customer (picker; phone and area shown), optional original preform (only that customer's), request date (default today), visit date (the paper form's receipt date), details, photos (`HasImages`, the shared pipeline), `handled_by` (free text: the team aren't system users), status.
  - **Status** (`MaintenanceStatus`) is stored and changes only through `ChangeMaintenanceStatus`, logged by hand: open → scheduled (visit date) → done (completion date, not in the future, and what was done), cancelled from open or scheduled (reason), and back to open to correct a mistake (clears the visit, completion and notes; the activity log keeps them). Saving a visit date on an open request makes it scheduled. **Visit and completion dates may be before the request date** (requests are often logged a day late); the only date limit is that completion isn't in the future.
  - **List (form 06):** customer, phone, request date, visit date, area, details and status. `filter[status]` defaults to `unfinished` (open + scheduled), with each status, `all` (explicit) and `archived` (with the delete permission); an area filter, a request-date range, search by customer name/phone or details. `MaintenanceLog::table()` is shared with the print (`print.maintenance-list`, A4 landscape, file `maintenance-schedule-<date>.pdf`) and the dashboard's "Open maintenance" (`unfinishedCount()`).
  - **Where it shows:** a *Maintenance* tab on the customer and the preform pages (`MaintenanceRequestsTab`). "Delete" archives a mistaken request, `maintenance.delete` restores it, admin deletes for good.
- **Employees** (`EmployeeController`, `EmployeeResource`, `pages/employees`, `components/employees/employee-sheet.tsx`): built like Suppliers. Permissions `employees.view` / `employees.manage` (admin and accounting; a migration grants them to existing roles once). Manage adds, edits, archives and restores; there is no permanent delete yet. The **salary** key is sent, taken and logged only with `employees.manage` (`ActivityResource` strips it for others). ID photos are the `images` collection, at most 2 (`Employee::MAX_PHOTOS`). The show page has an empty *Advances* tab: the cash box will fill it.
- **Dashboard** (`DashboardController`, `pages/dashboard.tsx`): each card is gated by the permission of its module and grouped on the client into titled sections that only render when they have cards (**Orders**: open and pending preforms, deliveries this week, orders in warehouse; **Money**: outstanding balance, collected this month, owed to suppliers; **Operations**: supplier orders awaiting receipt, open maintenance). A section is a wrapping flex row whose cards `grow` (`components/dashboard/`), so any count fills the row evenly, with no grey cell. Each card is computed by that module's own class (`CustomerBalances`, `SupplierBalances`, `DeliverySchedule`, `WarehouseOrderLog::inWarehouseCount()`, `MaintenanceLog::unfinishedCount()`), never a second query; `DashboardTest` checks the figures against the modules.
  - **Cards and titles are links** (`DashboardController::links()` sends `links`, a map of card key to a relative URL; `StatCard` `href`, `DashboardSection` `href`). Each card opens its list with the matching filter in the URL (`filter[status]=pending`, `filter[balance]=owing`, `filter[stage]=in_warehouse`, `filter[status]=unfinished`, `filter[status]=ordered`, and the suppliers list's `filter[balance]=owing`, offered only with `supplier_orders.view`). A card is left out of `links` when the viewer can't open that list (the suppliers list needs `suppliers.view` too), so it shows without a link. A section title opens the page of its first linked card. `DashboardLinksTest` follows every link and compares the rows with the figure.
- **Notifications** (`App\Notifications\AppNotification`, `App\Support\Notifier`, `NotificationRecipients`, `NotificationController`, `Settings\NotificationController`, `components/notifications/`, `public/sw.js`): standard Web Push with VAPID keys (`laravel-notification-channels/webpush`, no Firebase or any third party) plus Laravel database notifications for the bell.
  - **One class, stored as data.** `AppNotification(type, params, url, key?, translate?)` keeps a translation key and its parameters (`notifications.text.<type>`, or a variant such as `..._many`), never rendered text; the `type` column is the `NotificationType` value. `NotificationText::render()` turns it into text in the reader's language, for the bell (`NotificationResource`) and for push (queued notifications run in the recipient's `preferredLocale()`). A parameter named in `translate` is itself a key (the order type). Links are relative (`route(..., absolute: false)`). **Texts never carry money**; factory texts name the order type, model, preform number and customer only.
  - **Retention** (daily, Asia/Beirut): `notifications:prune` deletes read notifications older than 90 days (unread ones stay), and `queue:prune-failed --hours=720` drops failed jobs older than 30 days.
  - **Queued after commit.** `ShouldQueue` + `afterCommit()` (the database queue; `phpunit.xml` runs it `sync`). `via()` is always `database`, plus `WebPushChannel` when the user has a device and hasn't muted the type (`users.notification_preferences`, a map of muted types: **the switches mute push only**, the bell keeps everything). Expired subscriptions are deleted by the package when a push service rejects them.
  - **Recipients by permission, never by role name, never the actor** (`NotificationRecipients`: active users holding the permission, admins included; `factoryViewers()` = `production_orders.view` and `seesFactoryViewOnly()`; `showroomViewers()` = the permission and *not* the factory view). The events, all called through `Notifier` with the actor's id: production order sent (`send`, `sendAll` as one notification with the count), updated after sending (`SaveProductionOrder::logUpdate`), cancelled (`cancel`, `RetireProductionOrders` for removed lines, `CancelPreform` for its sent orders) → the factory view only; supplier order received with a preform → `preforms.view` outside the factory ("Goods for preform #N arrived"); new maintenance request → `maintenance.update`; preform cancelled → `preforms.view` outside the factory; tomorrow's deliveries (18:00, only if any, with the count) → `deliveries.view`; overdue deliveries (08:00, only if any) → `deliveries.update`; weekly plan ready → everyone with a section. Overdue customer payments are **not** notified (they are in the weekly plan). `NotificationType::relevantTo()` mirrors these rules for the settings switches; keep both in step, and `NOTIFICATION_TYPES` in `lib/notifications.ts` (`ParityOfSharedListsTest`).
  - **The bell** (`NotificationBell` in the top bar): the count comes from the shared prop `notifications.unread` on each visit, then `useNotifications` refreshes it with plain JSON (`notifications.latest`, never an Inertia visit, which would cancel one in progress): when the popover opens, when the service worker posts `{type: 'notification'}` after a push, when the tab comes back, and every minute while visible. Mark one (`notifications.read`, 404 for someone else's) or all; the full list is `pages/notifications/index.tsx`.
  - **Push on a device** (`use-push-subscription.ts`, Settings › Notifications): the service worker is registered on every page (`app.tsx`; it caches nothing), the browser subscribes with the shared `push.vapid_public_key` and posts the subscription (only `https` endpoints of the browsers' push services are accepted, `PushSubscriptionRequest::PUSH_SERVICE_HOSTS`: the server POSTs to every saved endpoint, so any other address would reach into its own network); a user can have several devices, and a device belongs to whoever subscribed it last. Signing out first unsubscribes the device (`UserMenuContent`), so a shared showroom tablet stops getting the previous person's pushes. iPhone/iPad only deliver to a web app opened from the Home Screen (iOS 16.4+): the settings page shows the steps instead of the button there. The manifest and icons make the app installable. **Locally on Windows**, PHP's OpenSSL needs a config file to make the EC keys push encryption uses: start the queue worker with `OPENSSL_CONF` pointing at Herd's `extras\ssl\openssl.cnf` (and generate the VAPID keys with Node, see Deployment); Linux needs nothing.
- **Weekly plan** (`GenerateWeeklyPlan`, `WeeklyPlanBuilder`, `WeeklyPlanView`, `WeeklyPlanController`, `pages/weekly-plan`, `components/weekly-plan/`, `print/weekly-plan/*`): a **snapshot** (`weekly_plans`: `week_start` Monday, `generated_at`, `generated_by`, `data` jsonb), taken every **Sunday at 22:00 (Asia/Beirut)** for the week starting the next day, so it is ready on Monday and doesn't change under people's feet. `php artisan weekly-plan:generate [--week=<any date>]` runs it by hand; an admin (`weekly_plan.regenerate`) can regenerate from the page (logged as `regenerated`; only the first snapshot of a week notifies).
  - **Raw values only** in the snapshot (ids, names, ISO dates, enum values, decimal strings), so it reads in either language; `jsonb` reorders object keys, so compare with `toEqual` in tests. Each figure comes from its module: production orders of active preforms delivered that week (and overdue ones) still waiting in the warehouse state (`warehouse_state = waiting`), grouped by day, with type, model, colour, quantities and sent/draft/updated/needs-review; `DeliverySchedule` day by day in route order with `LineSummary`, its `warehouse_progress` (ready, partly arrived, waiting) and the remaining amount; supplier orders still *ordered* expected that week or earlier; maintenance visits of the week and open requests without a date; the orders in the warehouse now (one row per arrived production or supplier order with its preform's ready flag; the factory view drops supplier orders); money: to collect on the week's deliveries, customers owing with no payment for 30 days (`WeeklyPlanBuilder::STALE_PAYMENT_DAYS`, counted from the last payment or, if none, the first order), and `SupplierBalances::outstandingCents()`.
  - **Who sees what** (`WeeklyPlanSection::permission()`, mirrored in `lib/weekly-plan.ts`): factory `production_orders.view`, deliveries `deliveries.view`, suppliers `supplier_orders.view`, maintenance `maintenance.view`, warehouse `warehouse.view`, money `customer_accounts.view`. `WeeklyPlanView::for()` is the only way plan data leaves the server: the factory view gets sent orders only and no review flag or preform id; a delivery's `remaining` needs `preforms.view` outside the factory view; `owed_to_suppliers` needs `supplier_orders.view`. The page and the sidebar entry (under Dashboard) need at least one section (`view-weekly-plan` gate, `canSeeWeeklyPlan()`).
  - **Print** (`print.weekly-plan`, `/print/weekly-plan/{monday}`, `?section=` for one): one A4 portrait sheet per visible section, in the print language; long sections flow onto the next page with the header row repeated (nothing is sized to fill a page). A section the viewer may not see is 403. Files `weekly-plan-<monday>.pdf` and `weekly-plan-<monday>-<section>.pdf`.
  - **Clicks:** a section title opens its module page with the matching filter (`sectionHref()` in `lib/weekly-plan.ts`). A whole row opens its record: the row's main link is stretched over it (`stretchedLinkClass` in `plan-sections.tsx`, `PlanRow` is `relative`), and other links in the row (the preform number) sit above it with `z-10`. Delivery rows open the schedule on their day, flashing that delivery.
- **Profit** (`ProfitController`, `PreformProfit`, `PreformProfits`, `CatalogLineCost`, `UpdateLineCost`, `pages/profits`): what was earned on each preform after the discount. Its **own place**, behind `profits.view` (admin; grantable to accounting): list (`/profits`), a page per preform (`/profits/{preform}`) and the print `print.profits` (A4 landscape, `profits-<date>.pdf`). Nothing about cost appears on the preform form or page, in any other resource or in the preform's activity tab (the only trace is a "View profit" menu item for people with the permission). Cancelled and deleted preforms have no profit.
  - **Own cost** is on the line: `preform_lines.cost_total` (the whole line), `cost_source` (`catalog`, `estimated` = backfilled by the migration, `manual`), `cost_incomplete`, `cost_baseline`, `cost_entered_at/_by`. The columns are `$hidden` on `PreformLine`. Cost never comes from a preform request: `PreparePreform::costChanges` computes it, whoever saves.
  - **From the catalog** (`CatalogLineCost`): a **factory** catalog line only: set cost × quantity, else the pieces' costs. A piece without a cost leaves the known sum, marked incomplete. It is a snapshot: taken again only when the line's model, sale unit, quantity, pieces or source change. Custom, supplier and **mixed** lines get none (a catalog cost is for the whole item, so mixed would count the supplier's part twice); switching to one of them clears a catalog or estimated cost.
  - **Typed cost** (`profits.view` **and** `models.view_cost`; not on supplier lines): always kept by later saves. When the line's model, source, sale unit, quantity or pieces differ from `cost_baseline`, the page says "Line changed since the cost was entered" until it is saved again. "Use catalog cost" goes back (factory catalog lines only). Logged by hand on the preform (log `profits`, `line_cost_updated`), shown on the profit page; `ActivityResource` hides it without `profits.view`.
  - **Supplier cost** is live, never stored: `line_total` of the supplier order lines **linked to the preform line**, whatever the line's source, orders cancelled or deleted aside. A factory line with one also shows the "now made by the factory" warning on the profit page. 
  - **Other supplier costs:** supplier order lines linked to **no** preform line, on a counted order (`SupplierOrder::counted()`, not deleted) attached to the preform: orders from before the line link, added by hand, or whose preform line was removed. They are added to the preform's cost (list, totals, print, detail), shown in their own row on the profit page, never spread over the lines or given a discount share; one without a price marks the preform as missing cost.
  - **Line cost:** own cost (factory and mixed lines) + supplier cost (any line with linked supplier lines). **Missing cost** (the cost counts as 0, so profit is too high): no own cost or an incomplete one (factory and mixed), no supplier order line (supplier and mixed), or a linked one without a price.
  - **Maths** (integer cents): the preform discount is shared by line total, rounded half up, the last line takes the rest, so the lines add up to `preform.total`. Margin = profit / sale; the header's average is total profit / total sales. `PreformProfit` (PHP, one preform) and `PreformProfits` (SQL: list, filters, totals, print) must agree (a test checks).
- **Cash box** (`CashBoxController`, `App\Support\CashBox`, `app/Actions/CashBox`, `CashBoxEntry`, `pages/cash-box`, `components/cash-box`): one box, two balances (cash and Whish). Permissions `cash_box.view` / `cash_box.manage` (admin and accounting, granted once by the migration).
  - **Derived, like the customer ledger.** In: customer payments of kind first payment or instalment. Out: customer refunds and supplier payments paid by cash or Whish (supplier "other" is not in the box). Voided rows are listed but count for nothing; transfers are ignored. Only manual entries are stored (`cash_box_entries`: opening balance, deposit, expense, advance, advance return, adjustment; `direction` is fixed by the type except for an adjustment). `CashBox::balances()` (SQL) and `CashBox::rows()` (the log, merged in PHP and paged by hand) must agree (`CashBoxTest`).
  - **Advances** stay open on the employee until returned, in parts (`advance_id` on the return); a return is checked under a lock against what is open. An advance with live returns can't be voided. The employee page's Advances tab (`advances` prop, only with `cash_box.view`) lists them. One opening balance at a time.
  - **Never deleted:** an entry is voided with a reason (`VoidCashEntry`, logged `cash_box`).
  - **Daily closing** (`cash_box_closings`, `CloseCashDay`, `ReopenCashDay`, `CashBox::dayReport()`, `print.cash-report`): one closing per day, never a future day. Expected cash is `CashBox::balances($date)` (the derived ledger up to the end of that day), stored with the counted cash, the difference and the Whish balance as snapshots. A difference becomes an adjustment entry (cash, dated that day) only when the box is ticked. Only an administrator reopens (deletes) a closing, logged `reopened`. The page's Days tab lists closings, a banner warns when the last day with movements before today is open (`CashBox::unclosedDay()`), and the A4 daily report (opening, ins and outs by group, closing, the count) prints for any day up to today.
  - **Vouchers** (`print.cash-voucher`, A5, `cash_box.view`): a payment voucher (سند صرف) for an expense, an advance, a customer refund or a supplier payment; a returned advance prints a cash receipt (إيصال قبض). The number is taken at the first print and kept (`TakeVoucherNumber`, series `voucher`, receipts for a returned advance; `voucher_number` on entries, payments and supplier payments).- **System settings** (Administration › Settings, `pages/admin/settings`, `SettingsController`, `SystemSetting`). Tabs: Areas, Categories and Living-room sizes (anyone with `settings.manage`), then Business details, Document numbering and Defaults (**administrators only**: the routes are `role:admin` and others get `null` props). One row in `system_settings`, read with `SystemSetting::current()`; every change is on the activity log (`settings`).
  - **Business details:** shop name and address in Arabic and English, up to 3 phones, a footer note; all optional, printed as under Printing. A name or address missing in a language is taken from the other.
  - **Numbering** (`RaiseDocumentNumber`): the next preform and receipt numbers, raised only, never onto a used one, with the `document_counters` row locked (the one `TakeDocumentNumber` holds while saving).
  - **Defaults:** the print language used when none is chosen, and the delivery lead time in days (0 = none) that prefills a new preform's delivery date and follows the order date until another date is chosen.
- **Password reset** is disabled (login-only; admins reset passwords). To enable it: add `Features::resetPasswords()` in `config/fortify.php`, recreate the `auth/forgot-password` and `auth/reset-password` pages, and register their views in `FortifyServiceProvider`.

## Design system: warm minimalism / quiet luxury

Calm, warm, clear; generous spacing; thin borders, soft shadows, rounded corners (`--radius` 0.75rem); short ease-out motion (150 to 250ms, `motion-safe`). No neumorphism, no heavy glass (light blur only on the sticky top bar and overlays), no gradients. Brand detail: caramel **corner marks** (`corner-frame` utility, "zawaya" = corners) on the auth card and empty states. Use them sparingly.

| Token | Light | Dark | Use |
|---|---|---|---|
| `--background` | `#FFFDF0` cream | `#0F0E0C` | Page |
| `--card` / `--popover` | `#FFFEF8` | `#181613` / `#1B1916` | Cards, menus, dialogs |
| `--sidebar` / `--muted` | `#F7F4EF` / `#F4F0E6` | `#131210` / `#201D19` | Chrome, quiet fills |
| `--foreground` | `#111111` | `#F7F4EF` | Text |
| `--muted-foreground` | `#6B6258` | `#A39A8E` | Secondary text (AA) |
| `--primary` (caramel) | `#CA9768` + `#111` text | same | Primary buttons, active nav, focus ring, key figures |
| `--caramel-ink` | `#8F6338` | `#D9AE84` | Caramel-coloured **text/links** (caramel itself fails AA on cream) |
| `--caramel-soft` | `#F3E7D7` | `#2B241C` | Active nav pill, icon tiles |
| status inks/softs | success `#3F6B4A`, warning `#8A5A12`, danger `#B42318`, info `#2D5B7A` | lighter inks on dark tints | `StatusBadge`, alerts |

- Text must meet WCAG AA (verified for every pair above). Never put caramel text on cream; use `text-caramel-ink`.
- Fonts: **IBM Plex Sans Arabic** for UI and data (`font-sans`); **Playfair Display** + **Noto Naskh Arabic** for headings (`font-heading`, page titles and display only). Arabic gets taller line-heights and zero letter-spacing automatically.
- Logos: `<BrandLogo variant="logo" | "mark" | "wordmark">` swaps the color and white artwork with the theme.
- Touch: interactive controls are ≥44px on touch devices (`pointer-coarse:` sizes are built into Button, Input, Select, Tabs, table sort headers, dialog and sheet close buttons, and nav). Fine-pointer-only extras (such as the `Ctrl K` hint) use `pointer-fine:`.
- Responsive: phones (<768px) get the sidebar as a start-side sheet and search as an icon button that opens a dialog. Wide tables scroll horizontally, with a fade on the edge that hides more columns. Check every page at 375, 768 and 1024px in both directions.
- **Sidebar.** The collapsed icon rail only shows tooltips on hover; nothing expands or blurs (a hover "peek" was tried and removed: the logo swapping to the full one and the blurred page felt jumpy). It expands, pinned and remembered in the `sidebar_state` cookie, from the top bar toggle, Ctrl/Cmd+B, or a click on the logo mark in the rail (`AppSidebar`; the keyboard still follows the link home).
- **Browser checks on this machine:** `php artisan serve` has one worker on Windows and sometimes never answers one of a page's parallel asset requests, which a script reports as "Failed to fetch dynamically imported module" (with no SSR, the page then stays empty). Run the checks against a server that handles concurrent requests (Herd, nginx), or put a small proxy in front that serves `public/` itself, and set `APP_URL` to it.
- **First page after login must respond.** Check it with `node tests/Browser/post-login.mjs` (needs the app on `APP_URL`, default http://localhost:8000, and the demo users; Puppeteer's headless shell): clean browser context per run, logs in, acts at once, and fails on an inert body (`pointer-events: none`), an open modal layer, a covered sidebar link, a page error or hydration warning. Two causes were found: (1) on phones the sidebar sheet is part of the layout, which survives page visits, so a nav tap left its modal layer open over the new page (`SidebarProvider` now closes it on every `navigate`), and `RootLayout` lifts a stale `pointer-events: none` from the body once no modal layer is open; (2) in `vp dev`, the dependency scan never saw what only lazily loaded pages import (Radix popover and select, the date picker), so the first visit re-bundled, reloaded the page and served old chunk URLs as 504 "Outdated Optimize Dep" until a manual reload: `optimizeDeps.entries` in `vite.config.ts` now covers every page. With SSR switched on, a stale `bootstrap/ssr` bundle would give the same symptom through a hydration mismatch.
- **Feedback regression check:** `node tests/Browser/feedback.mjs` (same setup as above, plus a built frontend; `SHOTS=<folder>` saves screenshots) drives the Arabic UI at 768px in light theme: a maintenance request saves without a visit date, a display item is sold only with a customer, moved to the warehouse and returned from the stock item, the catalog never says "from", the supplier form has the contact person right after the name, and the search shows money to the admin only. It switches the demo admin to Arabic and back, and leaves test rows behind (maintenance requests, stock items) that you can delete.
- **Top bar check:** `node tests/Browser/topbar.mjs` (same setup as above; `SHOTS=<folder>`). As the demo admin, both languages, 375/768/1024/1440px, sidebar open and collapsed, mouse and touch: every top bar control lies inside the bar and the window. The bar is a size container (`@container/topbar`): the search field and the language name switch at the **bar's** width (`@xl/topbar`, `@lg/topbar`), not the window's, because a 768px tablet with the sidebar open leaves it under 500px (that once pushed the account menu and Log out off screen). Leaves the admin in English.
- **Bedroom photos check:** `node tests/Browser/production-order-photos.mjs` (same setup). Adds a bedroom order with a photo on one box, opens the edit sheet and checks the photo is in that box only, removes it in the sheet and checks the server dropped it, then deletes the order. In field arrays, a row's saved id comes from the form values (`form.getValues('items.N.id')`), never from `fields[N].id`, which is react-hook-form's generated key.
- **Log in as and passwords check:** `node tests/Browser/impersonation.mjs` (same setup as the feedback check; `SHOTS=<folder>`). At 768px in Arabic: a new employee with a typed password, "Log in as" them (banner in light, dark and on a phone), the refused pages, a living-room order with pieces without a size printed on one page without the banner, the way back, the timeline's "(by admin)", a reset with a typed password and the optional column. It removes what it adds and leaves the admin in English.
- **Notifications and weekly plan check:** `node tests/Browser/notifications.mjs` (same setup, plus a queue worker, VAPID keys, internet access and a plan for `WEEK`, default 2026-11-30). It needs **full Chrome** in headless mode (the headless shell has no push service; `CHROME_PATH` points at an installed Chrome when Puppeteer's own isn't downloaded). Push only works in Chrome's default context (never incognito), and headless Chrome sends no mouse input to that context's pages, so the admin's buttons are pressed as DOM clicks. It turns push on, sends a test, waits for the service worker to show it and the bell to update, then checks the weekly plan page and print in Arabic for sales (375 and 1024px) and the factory (no amounts). Logging in four times in a row trips the login throttle if you rerun it within a minute.
- Statuses: `active` → success, `pending` (معلقة) → warning, `archived` → neutral.
- Building blocks: `PageHeader`, `DataTable`, `ServerDataTable` (table or cards), `StatusBadge`, `EmptyState`, `ConfirmDialog`, form fields, `DateField`, `ImageField`, `CatalogImage`, `ImageLightbox`, `Money`, `DateDisplay`, `PhoneLink`, `InfoCard`, `CustomerPicker`, `ModelPicker`, `AreaCombobox`, sonner toasts. Review them all at **`/styleguide`** (admin, local env only).

## Roles & permissions

Permissions are `module.action` (`view`, `create`, `update`, `delete`) plus `preforms.cancel`, `production_orders.send`, `models.view_cost`, `areas.create` (add an area inline) and `settings.manage` (the Settings page and renaming, merging and deleting areas; its other tabs are administrators only). These are the defaults for new roles; admins change them in the roles matrix, and re-seeding keeps those changes. Restoring an archived record uses the module's `delete` permission; deleting permanently is admin-only.

| Module | admin | sales | accounting | factory |
|---|---|---|---|---|
| preforms | all | view, create, update, cancel | view | none |
| production_orders | all | view, create, update, send | none | view (sent only) |
| showroom_orders | all | view, create, update | none | none |
| deliveries | all | view, update | view | none |
| warehouse | all | view, create, update | view | view (designed by us: it may need to see what is finished) |
| supplier_orders (also supplier payments and balances) | all | none (sees status and dates on a preform, no prices) | view, create, update | none |
| maintenance | all | view, create | none | none |
| customer_accounts | all | none | view, create, update | none |
| profits (`view` only; grant in the roles matrix) | view | none | none | none |
| models | all (+ `view_cost`) | view | view | view (catalog pages only: it never sees a price, `User::seesPrices()`; `create`, `update`, `delete` and `view_cost` can never be given to it) |
| showroom_display | all | view, create, update | view | none |
| customers | all | view, create, update | view | none |
| suppliers | all | none | view | none |
| supplier_items (designed by us) | all | view | view, create, update | none |
| users (users & roles) | all | none | none | none |
| areas.create | ✓ | ✓ | none | none |
| settings.manage | ✓ | none | none | none |
| weekly_plan.regenerate | ✓ | none | none | none |

The weekly plan itself needs no permission of its own: each section follows its module's `view` permission (see Weekly plan).

## Deployment

- **Server:** PHP 8.5.4 (Ubuntu 26.04 packages; composer allows 8.3+, CI tests on 8.5, local development stays on 8.4) with PHP-FPM behind nginx (or any server that handles concurrent requests: see the PDF note under Printing), PostgreSQL with the `pg_trgm` extension available, Node 20.19+ or 22.12+, Chromium (see PDF rendering).
  - **PHP extensions:** `pdo_pgsql`, `gd` built with JPEG, PNG and **WebP** (conversions are WebP), `exif` (photos stand upright), `fileinfo`, `mbstring`, `openssl`, `curl`, `intl` (recommended).
  - **php.ini:** `upload_max_filesize = 12M`, `post_max_size = 64M`, `max_file_uploads = 50` (a maintenance request or production order takes up to 20 photos at once, and PHP silently drops files past `max_file_uploads`), `memory_limit = 256M` or more, `display_errors = Off` (with it on, an oversized upload answers 200 with a PHP warning instead of 413), `expose_php = Off`. The upload limit users see follows these (`uploads.max_image_bytes`).
  - **nginx:** `client_max_body_size 64m;`, `fastcgi_read_timeout 90s;` (PDFs), and the MIME and caching notes under HTTPS below. In the PHP location also set `fastcgi_buffer_size 32k;` and `fastcgi_buffers 16 16k;`: the `Link` preload header for the built assets is large, and without them the login page answers 502 ("upstream sent too big header").
  - **System user:** the app runs as a dedicated user, `zawaya`, which owns `/var/www/zawaya`. A PHP-FPM pool runs with user and group `zawaya`, and the queue worker (Supervisor) and the scheduler (cron) run as that user too.
  - **npm:** Ubuntu's `npm` package is npm 9, which fails `npm ci` on a lock file made on Windows (the Linux native packages are missing). Upgrade with `npm install -g npm@10` before the first `npm ci`.
- **Environment (`.env`):** start from `.env.example`, whose comments mark every production value: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domain>` (requests for any other host get a 400: add the server's LAN address or other names to `TRUSTED_HOSTS`), `TRUSTED_PROXIES` when a proxy or load balancer ends HTTPS in front of PHP (otherwise asset URLs come out `http://` and the page loads blank), `LOG_STACK=daily`, `LOG_LEVEL=warning`, `INERTIA_SSR_ENABLED=false`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `INERTIA_DEVTOOLS_ENABLED=false`, a real `VAPID_SUBJECT`, and `php artisan key:generate` once. **Never deploy with `APP_ENV=local`**: it opens the styleguide and Inertia DevTools (every user's page data to anyone who asks), relaxes password rules and lets `DemoSeeder` create accounts with a known password.
- **First install:** `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`, `php artisan migrate --force`, `php artisan storage:link`, `php artisan db:seed --force` (roles, permissions and the first admin from `ADMIN_EMAIL`/`ADMIN_PASSWORD`, which must pass the production password rules; remove both from `.env` afterwards), VAPID keys (below), `php artisan optimize` (caches config, events, routes and views; `config:cache route:cache view:cache` in one line does not work: artisan runs one command).
- **Every deploy:** `php artisan down`, pull, `php artisan optimize:clear` (right after the pull and before the build: Wayfinder reads the cached routes during `npm run build` and fails on new routes), `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`, `php artisan migrate --force`, `php artisan db:seed --force` (new permissions; the admin seeder does nothing once an admin exists), `php artisan optimize`, `php artisan queue:restart`, `php artisan up`. `composer update` (development only) runs Boost's guideline update, which rewrites the Boost section of this file with em dashes: restore it before committing.
- **No SSR.** Production runs with `INERTIA_SSR_ENABLED=false`: there is no SSR bundle to build and no SSR server to supervise; the browser renders every page from the data in the HTML (the first paint waits for JavaScript). Turning SSR on would need `npm run build:ssr` and a supervised `php artisan inertia:start-ssr`.
- **Backups:** a nightly encrypted restic snapshot of a `pg_dump` of the database, `storage/app` (every photo) **and** the `.env`, sent to S3-compatible storage off the server, keeping 30 daily and 6 monthly snapshots. A restore is part of the setup: test it, not only the backup. The `.env` matters (APP_KEY, VAPID keys): losing the APP_KEY signs everyone out, losing the VAPID keys silences every subscribed device.
- **Outbound network:** the server must reach the browsers' push services over HTTPS (Google, Mozilla, Apple, Microsoft) and `api.pwnedpasswords.com` (production password rules check leaked passwords). The build machine needs `fonts.bunny.net` (the Vite fonts plugin downloads the fonts at build time).
- **Logs:** `storage/logs/laravel-YYYY-MM-DD.log` with `LOG_STACK=daily` (kept `LOG_DAILY_DAYS`, 14 by default). Old rows are pruned by the scheduler: read notifications after 90 days, failed jobs after 30.
- **PDF rendering (Browsershot) needs Node and Chromium on the production server.**
  - **Node.js** 20.19+ (or 22.12+; Puppeteer 25 is ESM-only) as `node` on the PHP user's `PATH`, or set `BROWSERSHOT_NODE_BINARY` (and `BROWSERSHOT_NPM_BINARY`).
  - **Puppeteer** is a normal npm dependency (`npm ci` installs it into `node_modules`; `PdfRenderer` points Node at that folder). Install Chromium as the user that runs PHP: `npx puppeteer browsers install chrome-headless-shell` (kept in that user's `~/.cache/puppeteer`; set `PUPPETEER_CACHE_DIR` to share it). Or install the system Chromium and set `BROWSERSHOT_CHROME_PATH=/usr/bin/chromium`. Re-run it after a Puppeteer upgrade: each version wants its own Chromium build.
  - **Linux libraries** Chromium needs, on Ubuntu 26.04: `apt install libnss3 libatk-bridge2.0-0t64 libcups2t64 libdrm2 libgbm1 libxkbcommon0 libxcomposite1 libxdamage1 libxrandr2 libasound2t64 libpango-1.0-0 fonts-liberation`. The print pages use the self-hosted IBM Plex Sans Arabic, so no system fonts are needed for the text.
  - **As root / in Docker** Chromium refuses to start its sandbox: set `BROWSERSHOT_NO_SANDBOX=true` (better: run PHP as a normal user).
  - **Ubuntu 23.10+: AppArmor blocks Chrome's sandbox** ("No usable sandbox"). The fix used in production is a profile that lets that binary create user namespaces, keeping `BROWSERSHOT_NO_SANDBOX=false`. `/etc/apparmor.d/chrome-headless-shell`:
    ```
    abi <abi/4.0>,
    include <tunables/global>

    profile chrome-headless-shell /home/zawaya/.cache/puppeteer/chrome-headless-shell/*/chrome-headless-shell-linux64/chrome-headless-shell flags=(unconfined) {
      userns,
    }
    ```
    Load it with `sudo apparmor_parser -r /etc/apparmor.d/chrome-headless-shell`. The `*` covers the new folder a Puppeteer upgrade installs.
  - **PHP limits:** `memory_limit` 256M or more (the action raises it to `BROWSERSHOT_MEMORY_LIMIT`, 512M, when lower; Chromium's own memory is a separate process, roughly 150-300 MB per render), and `max_execution_time` above `BROWSERSHOT_TIMEOUT` + 15 s (the action sets it per request). With PHP-FPM, also keep `request_terminate_timeout` and the web server's read timeout (nginx `fastcgi_read_timeout`) at 90 s or more, and have enough workers for two requests per PDF: the page Chromium opens is a second request to the same server.
  - **Network:** the server must reach its own public address, or set `BROWSERSHOT_BASE_URL` (for example `http://127.0.0.1`). The temp directory must be writable (Browsershot writes its options file there).
  - **Check after deploying:** open a preform, then print menu → Download PDF. A failure shows the translated "The PDF could not be made" page, and the cause is in `storage/logs/laravel.log`.
- **Photos and fonts:** `public/storage` (the storage link) and `public/build` are served by the web server like any static file; Chromium fetches them over HTTP.
- **Scheduler (cron).** One cron entry in the `zawaya` user's crontab: `* * * * * cd /var/www/zawaya && php artisan schedule:run >> /dev/null 2>&1`. It runs tomorrow's deliveries (18:00), overdue deliveries (08:00), the weekly plan (Sunday 22:00) and the nightly pruning (03:00 and 03:15), all in Asia/Beirut whatever the server's clock. Locally: `php artisan schedule:work`.
- **Queue worker (supervised).** Notifications and pushes are queued (`QUEUE_CONNECTION=database`). Keep one worker running under Supervisor or systemd and restart it on every deploy (`php artisan queue:restart`). Supervisor example:
  ```ini
  [program:zawaya-queue]
  command=php /var/www/zawaya/artisan queue:work --sleep=3 --tries=3 --max-time=3600
  user=zawaya
  autostart=true
  autorestart=true
  stopwaitsecs=60
  stdout_logfile=/var/www/zawaya/storage/logs/queue.log
  ```
  Locally: `composer run dev` already starts one, or `php artisan queue:work`.
- **Web Push (VAPID).** Generate the keys once per installation with `php artisan webpush:vapid` (writes `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` to `.env`), set `VAPID_SUBJECT` (a `mailto:` address or https URL the push services can contact), then `php artisan config:cache`. **Never change the keys afterwards**: every subscribed device would stop receiving. On a Windows dev machine where `webpush:vapid` fails with "Unable to create the key", generate them with Node (`crypto.createECDH('prime256v1')`, public and private key as base64url).
- **HTTPS is required** for service workers and push (browsers allow them on `http://localhost` only). Serve the app over HTTPS in production; a phone opening the dev server by its LAN IP gets the bell but no push. The web server should send `manifest.webmanifest` as `application/manifest+json` (nginx: add it to `mime.types`) and `sw.js` without long caching (`Cache-Control: no-cache`), so a new service worker reaches devices.

## Commands

```bash
composer run dev            # server (http://localhost:8000) + queue + Vite
php artisan migrate --seed  # roles, permissions and the first admin (ADMIN_EMAIL / ADMIN_PASSWORD in .env)
php artisan storage:link    # once per machine: serves uploaded photos from public/storage
npx puppeteer browsers install chrome-headless-shell  # once per machine: Chromium for PDFs (see Deployment)
php artisan db:seed --class=DemoSeeder  # local only; fills each empty section: one user per role, sample areas,
                            # ~60 customers, 12 suppliers, 25 models with photos, 10 showroom display items,
                            # 15 preforms in every status with payments and production orders,
                            # instalments, a voided payment and money held on a cancelled preform,
                            # 15 supplier orders (waiting, received, cancelled; some for preforms), supplier
                            # payments, one paid ahead and one voided; supplier items, a mixed and a supplier-only
                            # preform line, one split across two orders (sent and not sent)
                            # (admin.demo@, sales@, accounting@, factory@zawaya.test; password from DEMO_PASSWORD, default "password")
php artisan schedule:work   # local scheduler (reminders, Sunday's weekly plan); production uses cron
php artisan queue:work      # notifications and pushes are queued (composer run dev starts one)
php artisan weekly-plan:generate [--week=2026-11-30]  # snapshot a week now (default: the coming week)
php artisan notifications:deliveries-tomorrow / notifications:deliveries-overdue  # the daily reminders by hand
php artisan notifications:prune  # read notifications older than 90 days (scheduled daily)
php artisan test --compact  # Pest (PostgreSQL database zawaya_testing)
vendor/bin/pint --format agent
composer types:check        # Larastan
npm run check               # Oxlint + Oxfmt (use check:fix to format)
npm run types:check         # tsc
npm run build               # production build
php artisan wayfinder:generate --with-form
```

## Roadmap

- **Foundation (done):** design system, EN/AR + RTL, auth (login, 2FA, password confirmation), roles & permissions, app shell, placeholders, building blocks, styleguide.
- **Phase 1:** users & roles admin, customers, suppliers, models & prices, showroom display, preforms, production orders with images, printing, showroom orders log, delivery schedule (all done).
- **Phase 2 (all done):** customer accounts & payments (with the delivery drag between days), supplier orders & supplier balances, warehouse, maintenance, dashboard stats.
- **Phase 3 (done):** notifications (Web Push + bell, daily delivery reminders) and the automatic weekly plan.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package, and do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain, and don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

=== spatie/laravel-activitylog/core rules ===

## Activitylog

- `spatie/laravel-activitylog` logs model events and manual activities to a database table, with subjects, causers, tracked attribute changes, and custom properties.
- Always activate the `activitylog-development` skill when working with activity logging or any code that uses the `LogsActivity`, `CausesActivity`, or `HasActivity` traits, `LogOptions`, the `Activity` model, or the `activity()` helper.
- If the skill is unavailable, read `vendor/spatie/laravel-activitylog/resources/boost/skills/activitylog-development/SKILL.md` before making changes.

</laravel-boost-guidelines>
