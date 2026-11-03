# Zawaya: project guide

Zawaya (زوايا) is the management system of **Zawaya Home Furniture**, a Lebanese furniture business with a showroom (الصالة) and a factory (المعمل) in the same hangar. It replaces paper and spreadsheets for sales contracts, factory orders, deliveries, stock, suppliers, maintenance and customer accounts.

- Users: **admin, sales, accounting, factory**. One showroom. Used on PC, tablet and phone.
- Currency: **USD only**. Customers are **retail** or **wholesale** (جملة: buy in quantity, different prices).
- Languages: **English (default) and Arabic** with full RTL. Every user picks their language.

## Domain glossary

| Arabic | English | Meaning |
|---|---|---|
| بروفورما | Preform | The core document: a proforma / sales contract. Customer, phone, address, order date, delivery date, lines (model name, notes, price), total, first payment, remaining balance, payment method (cash or Whish), seller. Numbered from 1. |
| نشطة / معلقة / مؤرشفة | Active / Pending / Archived | Preform states. *Pending*: the customer postponed. *Archived*: delivered (can be reopened). |
| طلب انتاج | Production order | Work order sent to the factory for a preform (one preform → one or more). Two types: **living room** (quantities per size: large, medium, small, pouf, chaise longue) and **bedroom** (one box per piece). Has colour, notes and uploaded images. |
| الصالة | Showroom | Where sales happen. |
| المعمل | Factory | Where furniture is made. |
| كشف تواصي الصالة | Showroom orders log | Running log of orders taken at the showroom. |
| جدول التوصيل | Delivery schedule | One delivery team; the schedule is editable. |
| طلبيات الموردين | Supplier orders | Date, items, price, and what we still owe the supplier. |
| المستودع | Warehouse | Ready stock + customer orders waiting for delivery. |
| الصيانة | Maintenance | After-sales requests, linked to the original order, no cost. |
| حسابات الزبائن | Customer accounts | Ledger per customer with manual instalments (admin/accounting only). |
| الموديلات والأسعار | Models & prices | Catalog with retail, wholesale and cost prices (**cost is admin-only**). |
| جملة / مفرّق | Wholesale / Retail | Customer types. |
| Whish | Whish | Lebanese mobile payment app; a payment method next to cash. |

Product categories: living rooms (صالونات), bedrooms (غرف نوم), dining rooms (غرف سفرة), kitchens (مطابخ), tables (طاولات), curtains (ستائر).

## Stack

- Laravel 13 (PHP 8.4), PostgreSQL, Fortify (login, 2FA, password confirmation), spatie/laravel-permission v8, spatie/laravel-activitylog v5, Pest 5, Larastan, Pint.
- Inertia v3 + React 19 + TypeScript, Tailwind CSS v4, shadcn/ui (new-york, Radix), Wayfinder, TanStack Table v9, react-hook-form + zod v4, sonner.
- Tooling: Vite+ (`vp`): Oxlint (lint) and Oxfmt (format) stand in for ESLint and Prettier. Fonts are self-hosted through the Laravel Vite fonts plugin.
- On this Windows machine, run PHP/Composer/Artisan from **PowerShell**: it resolves Herd's PHP 8.4, while Git Bash resolves an older PHP 8.2.

## Folder structure

```
app/Enums/                 Locale, RoleName (role → default permissions), PermissionName (all permissions)
app/Http/Middleware/       HandleLocale (sets locale + <html dir>), HandleInertiaRequests (shared props), EnsureLocalEnvironment
app/Http/Controllers/      LocaleController (PUT /locale), Settings/*
config/zawaya.php          First admin credentials (from ADMIN_* env vars)
database/seeders/          RolesAndPermissionsSeeder, AdminUserSeeder (both idempotent)
lang/en.json, lang/ar.json UI strings (flat semantic keys); lang/ar/*.php Arabic server messages
resources/css/app.css      Design tokens (CSS variables → Tailwind theme + shadcn tokens)
resources/js/
  components/              App components: page-header, empty-state, status-badge, money, date-display,
                           confirm-dialog, module-placeholder, brand-logo, app-sidebar, app-topbar…
  components/data-table/   DataTable + typed column helper (TanStack v9 features)
  components/form/         TextField, MoneyField, TextareaField, SelectField, CheckboxField
  components/ui/           shadcn primitives (customized: logical classes, tokens, translations)
  hooks/                   use-translation (t()), use-auth (can()), use-zod-form, use-appearance…
  layouts/                 root-layout (direction, tooltips, toaster), app-layout, auth-layout, settings/layout
  lib/                     i18n.ts, format.ts, navigation.ts (modules + nav groups), permissions.ts, zod.ts
  pages/                   One folder per module (pages/preforms/index.tsx…), auth/, settings/, styleguide.tsx
public/brand/              Logos, marks, wordmarks, favicons
```

## Conventions

- **Logical CSS only.** Use `ms-/me-`, `ps-/pe-`, `start-/end-`, `text-start/end`, `rounded-s/e`, `border-s/e`. Never `ml-/mr-/pl-/pr-/left-/right-/text-left/text-right/rounded-l/border-r`. `LogicalUtilitiesTest` fails the build otherwise. Flip directional icons with `rtl:-scale-x-100`; mirror `translate-x` with `rtl:`. Sheets and the sidebar take `side="start" | "end"`.
- **No hardcoded UI strings**, including aria-labels, placeholders, `<Head title>` and toasts. Use `const { t } = useTranslation()`; `t()` is typed from `lang/en.json`, so unknown keys fail `tsc`. Add every key to **both** `lang/en.json` and `lang/ar.json` (`TranslationParityTest` checks keys and `:placeholders`). Keys are flat and namespaced (`nav.*`, `modules.<key>.*`, `common.*`, `fields.*`, `table.*`, `zod.*`, `toast.*`…). Never use the `auth.`, `validation.`, `passwords.` or `pagination.` prefixes in JSON: they would override Laravel's PHP language files. Server code uses the same keys: `__('toast.profile_updated')`.
- **Locale.** `users.locale` (`en`/`ar`) wins, then the session (guests), then `APP_LOCALE`. `<html lang dir>` is rendered server-side; `RootLayout` keeps it in sync after a switch. Latin-only data (emails, phone numbers, codes, IDs) uses `dir="ltr"` inputs.
- **Numbers and dates.** Western digits (0-9) in both languages. Money is shown as `$1,250.00` via `<Money>` / `formatMoney()`; dates as `dd/MM/yyyy` via `<DateDisplay>` / `formatDate()`. Tables and figures use the `tabular` utility.
- **Money in the database:** `decimal(12,2)`, USD, cast with `'decimal:2'`, and never float math in PHP or JS for stored values.
- **Authorization is server-side.** Every route is gated by a permission (`->permission(PermissionName::X)` route macro, or policies using `$user->can()`). Admin passes every check through `Gate::before`. The frontend `useAuth().can()` only hides UI. New permissions go in `PermissionName`, `RoleName::defaultPermissions()` **and** `resources/js/lib/permissions.ts` (`PermissionParityTest`), then re-run `php artisan db:seed`.
- **Activity log** on every financial and order model (preforms, payments, production orders, supplier orders, accounts…): `use LogsActivity` with `LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges()`.
- **Validation:** Form Requests on the server (translated through `lang/ar/validation.php`; add field names to its `attributes`). On the client, `useZodForm({ schema, defaultValues })`: zod messages follow the UI language automatically, and `form.setServerErrors` maps Inertia `onError` onto fields.
- **Typed Inertia props.** Shared props are typed in `resources/js/types/global.d.ts`; type every page's props.
- **Routes:** named routes + Wayfinder (`@/routes/...`, `@/actions/...`). Never hardcode URLs.
- **Adding a module page:** route in `routes/web.php` with its permission → page in `resources/js/pages/<module>/` → entry in `lib/navigation.ts` (title/description keys, icon, permission, phase) → translations in both JSON files. When the module ships, set `available: true` in `lib/navigation.ts`; that removes its "Coming soon" badge.
- **Roadmap phases are internal.** `phase` lives only in `lib/navigation.ts` and this file; never render it. Users only see "Coming soon" on modules that aren't built yet.
- **Error pages.** 403, 404, 419, 500 and 503 render the branded Inertia page `pages/errors/error.tsx` (auth-layout look, translated, button to the dashboard or to login) for full page loads and Inertia visits alike. The logic is in `app/Http/Responses/ErrorPage.php`, registered in `bootstrap/app.php`. A `Route::fallback` keeps unknown URLs inside the `web` middleware so 404s know the visitor's language and session. JSON clients still get JSON, and 500s keep Laravel's detailed page while `APP_DEBUG=true`. Note: Laravel 13 accepts same-origin browser requests without a token (`Sec-Fetch-Site`), so 419 mostly appears for cross-site posts and expired tokens on clients that don't send that header.
- **SSR-safe rendering.** Pages are server-rendered, and the server cannot know the visitor's theme, viewport or pointer. Express those differences with CSS (`dark:`, breakpoints, `pointer-coarse:`) rather than JS branches; for example, the theme toggle renders both icons and lets `dark:` pick.
- **Logical positioning gotcha:** `start-*`/`end-*` resolve against the element's *own* direction. Don't put `dir="ltr"` on an absolutely positioned element; wrap its text in an inner `<span dir="ltr">` instead.
- **Tests:** Pest on PostgreSQL (`zawaya_testing`). Seed roles in tests with `$this->seed(RolesAndPermissionsSeeder::class)`; use `User::factory()->withRole(RoleName::Sales)` and `->arabic()`.
- **Password reset** is disabled (login-only; admins reset passwords). To enable it: add `Features::resetPasswords()` in `config/fortify.php`, recreate the `auth/forgot-password` and `auth/reset-password` pages, and register their views in `FortifyServiceProvider`.

## Design system: warm minimalism / quiet luxury

Calm, warm, clear; generous spacing; thin borders, soft shadows, rounded corners (`--radius` 0.75rem); short ease-out motion (150–250ms, `motion-safe`). No neumorphism, no heavy glass (light blur only on the sticky top bar and overlays), no gradients. Brand detail: caramel **corner marks** (`corner-frame` utility, "zawaya" = corners) on the auth card and empty states. Use them sparingly.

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
- Statuses: `active` → success, `pending` (معلقة) → warning, `archived` → neutral.
- Building blocks: `PageHeader`, `DataTable`, `StatusBadge`, `EmptyState`, `ConfirmDialog`, form fields, `Money`, `DateDisplay`, sonner toasts. Review them all at **`/styleguide`** (admin, local env only).

## Roles & permissions

Permissions are `module.action` (`view`, `create`, `update`, `delete`) plus `models.view_cost` and `settings.manage`. These are defaults: change `RoleName::defaultPermissions()` and re-seed.

| Module | admin | sales | accounting | factory |
|---|---|---|---|---|
| preforms | all | view, create, update | view | – |
| production_orders | all | view, create, update | – | view |
| showroom_orders | all | view, create, update | – | – |
| deliveries | all | view | – | – |
| warehouse | all | view | – | – |
| supplier_orders | all | – | view, create, update | – |
| maintenance | all | view, create | – | – |
| customer_accounts | all | – | view, create, update | – |
| models | all (+ `view_cost`) | view | view | – |
| customers | all | view, create, update | view | – |
| suppliers | all | – | view | – |
| users (users & roles) | all | – | – | – |
| settings.manage | ✓ | – | – | – |

## Commands

```bash
composer run dev            # server (http://localhost:8000) + queue + Vite (SSR in dev)
php artisan migrate --seed  # roles, permissions and the first admin (ADMIN_EMAIL / ADMIN_PASSWORD in .env)
php artisan test --compact  # Pest (PostgreSQL database zawaya_testing)
vendor/bin/pint --format agent
composer types:check        # Larastan
npm run check               # Oxlint + Oxfmt (use check:fix to format)
npm run types:check         # tsc
npm run build               # production build (build:ssr for the SSR bundle)
php artisan wayfinder:generate --with-form
```

## Roadmap

- **Foundation (done):** design system, EN/AR + RTL, auth (login, 2FA, password confirmation), roles & permissions, app shell, placeholders, building blocks, styleguide.
- **Phase 1:** users & roles admin, customers, suppliers, models & prices, preforms, production orders (with images), printing, showroom orders log, delivery schedule.
- **Phase 2:** customer accounts & payments, supplier orders, warehouse, maintenance, dashboard stats.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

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
