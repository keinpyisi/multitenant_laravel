## ✅ F-Order Rule Format

| Level | Scope | Rule | Reason |
| ----- | ----- | ---- | ------ |

* **Level**: `MUST`, `SHOULD`, or `MUST NOT`
* **Scope**: Layer or component affected (e.g., Controller, Service, Job, Repository, All)
* **Rule**: Clear directive
* **Reason**: Why this rule is necessary

---

## 🛠 Coding  Rules

| Level    | Scope                | Rule                                                                                                                                                               | Reason                                                    |
| -------- | -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------- |
| MUST     | PHP                  | Use `declare(strict_types=1);` in all PHP files                                                                                                                    | Enforces strict typing and prevents type coercion bugs    |
| MUST     | JSON API             | Use `Interface` + `Converter` for all JSON API responses                                                                                                           | Ensures transformation logic is consistent and reusable   |
| MUST     | API Documentation    | Update `docs/API_DOCUMENTATION.md` and Postman collection when changing API endpoints                                                                              | Keeps documentation in sync with code                     |
| MUST     | Model / DB           | Use models only inside `Repository` classes                                                                                                                        | Encapsulates DB access and improves maintainability       |
| MUST     | DB Access            | Use `Service` + `Repository` for new data access flows                                                                                                             | Separates logic and adheres to clean architecture         |
| MUST     | Interface            | Must define how associated `Converter` will be used                                                                                                                | Clarifies responsibilities and usage contracts            |
| MUST     | Interface            | All `Interface` classes must include usage comments                                                                                                                | Improves maintainability and documentation                |
| MUST     | All                  | Use `TenantContext` when accessing tenant data via request                                                                                                         | Ensures tenant-scoped isolation                           |
| MUST     | Job                  | Pass `tenant_name` manually, as `TenantContext` doesn't persist                                                                                                    | Avoids cross-tenant data leakage in queued jobs           |
| MUST     | Service / Repository | Use `Input` class to pass data                                                                                                                                     | Promotes clean and validated data structures              |
| MUST     | Tenant Features      | Use `TenantHelper` for functions like `tenant_trans()`                                                                                                             | Ensures tenant-scoped utilities are properly used         |
| MUST     | Logging              | Use `log_message()` when logging tenant-specific data                                                                                                              | Writes logs to correct tenant log files                   |
| MUST     | Constants            | Use `Enum` for constant values                                                                                                                                     | Centralizes and formalizes constant definitions           |
| MUST     | Model                | Tenant models MUST extend `BaseModel`                                                                                                                              | Inherits common functionality and scoped traits           |
| MUST     | Model                | Add constants to model (e.g., `STATUS_ACTIVE = true`) if applicable                                                                                                | Keeps logic and state within model scope                  |
| MUST     | Permissions          | Update `PermissionEnum` and run `php artisan tenants:make-permissions-all`                                                                                         | Registers permission across tenants                       |
| MUST     | Roles                | Update `PermissionEnum` and run `php artisan tenants:make-roles-all`                                                                                               | Registers roles across tenants                            |
| MUST     | Storage              | Use `DISK` Enum when using Laravel `Storage` facade                                                                                                                | Ensures consistency in file access points                 |
| MUST     | AppServiceProvider   | Register new data classes or converters here                                                                                                                       | Ensures auto-binding of dependencies                      |
| SHOULD   | Validation           | Create custom rules in `Rules` directory                                                                                                                           | Improves clarity and reusability of validation logic      |
| MUST     | Tenant Jobs          | Extend `TenantJob` for tenant-specific queue jobs                                                                                                                  | Ensures job executes in tenant context                    |
| MUST     | Middleware           | Update `SetApiTenantFromPath` and `SetTenantFromPath` when new settings/flags are introduced                                                                       | Ensures tenant-specific context is preserved              |
| MUST     | Controller           | Use `Request` classes for validation                                                                                                                               | Prevents scattered validation logic                       |
| MUST NOT | Others               | Do not validate outside `Request` or `Converter` classes                                                                                                           | Centralizes validation logic                              |
| MUST     | Tenant Code          | Write tenant-specific logic under `/tenant` directory                                                                                                              | Keeps code modular and isolated                           |
| MUST     | AuthController       | Add `customized` flag in `back_api_login()` if developing for specific tenant                                                                                      | Supports UI/UX changes for specific tenants               |
| MUST     | Tenant Custom Logic  | Use `Converter` to manipulate tenant-specific data                                                                                                                 | Keeps transformation isolated and testable                |
| MUST     | Service              | Put business logic only inside Service class                                                                                                                       | Prevents bloated Controllers or Repositories              |
| MUST     | Naming               | All class names must follow suffix rules:<br>`Repository`, `Service`, `Controller`, `Interface`, `Converter`, `Json`, `Input`, `Jobs`, `Request`, `Traits`, `Mail` | Improves clarity and auto-discovery                       |
| MUST     | Route Naming         | Use `admin.{resource}.{action}` (Admin) and `tenant.{resource}.{action}` (Tenant) naming convention                                                                | Ensures predictable route names                           |
| MUST     | URL Generation       | Always include `tenant` parameter when generating URLs (e.g., `route('tenant.dashboard', ['tenant' => $slug])`)                                                    | Prevents 404s and context loss                            |
| MAY      | Trait                | Traits can be used anywhere                                                                                                                                        | Flexible tool for shared logic                            |
| MUST NOT | System Folder        | Do not edit the `System` folder directly. Ask a senior if necessary                                                                                                | Protects core shared logic                                |
| SHOULD   | ORM                  | Use Laravel Eloquent ORM for data access                                                                                                                           | Promotes modern, readable, and safe DB interactions       |
| MUST     | DB Change            | Use `migration` files for schema changes — never modify DB manually                                                                                                | Ensures DB changes are traceable and reversible           |
| MUST     | Data Seeding         | Use `Seeder` or `Migration` to manipulate DB data                                                                                                                  | Prevents silent or undocumented changes                   |
| MUST     | Storage              | `/storage/app/private` is used for shared data                                                                                                                     | Ensures consistent file placement for shared content      |
| MUST     | Storage              | `/storage/tenants` is used for tenant-specific private data                                                                                                        | Isolates tenant data for privacy and compliance           |
| MUST     | Tenant               | `/tenant` root folder must contain tenant-specific setting files                                                                                                   | Keeps tenant settings centralized and clear               |
| MUST     | Storage              | `/storage/app/public` is used for publicly accessible data                                                                                                         | Segregates files that can be exposed publicly             |
| MUST     | Logs                 | Tenant-specific logs are stored in `logs/tenants`                                                                                                                  | Improves traceability by tenant                           |
| MUST     | Logs                 | System-wide logs are stored in `logs/`                                                                                                                             | Standard Laravel logging behavior                         |
| SHOULD   | Logs                 | If logs are missing in tenant logs, check system logs                                                                                                              | Handles fallback scenarios in log analysis                |
| MUST     | Auth                 | Basic authentication credentials are stored in `.htpasswd`                                                                                                         | Centralizes credential management                         |
| MUST     | Tests                | All tests must be placed under `tests/` folder                                                                                                                     | Follows Laravel testing conventions                       |
| MUST     | .env                 | When editing `.env`, update all environment variants (e.g., `.env`, `.env.staging`, etc.)                                                                          | Prevents misconfiguration between environments            |
| MUST     | bootstrap/app.php    | Ask a senior before editing `bootstrap/app.php`                                                                                                                    | Prevents breaking app-wide initialization                 |
| MUST     | Events               | `Events` folder should contain third-party or Echo-related events (e.g., Firebase)                                                                                 | Segregates external event handling                        |
| SHOULD   | View Components      | Separate reusable UI like buttons and textfields into components                                                                                                   | Improves modularity and reusability                       |
| MUST     | Routes               | Follow route rules strictly as per team conventions                                                                                                                | Ensures consistent and predictable behavior               |
| MUST NOT | Routes               | Do not edit middleware in the `routes/` folder                                                                                                                     | Middleware configuration belongs in `app/Http/Middleware` |
| MUST     | Routes               | Separate API (`json`) and web (`view`) routes                                                                                                                      | Prevents response logic conflicts                         |
| MUST     | web.php              | Use `web.php` only for common utilities like image serving, etc.                                                                                                   | Keeps file focused and minimal                            |
| MUST     | Debugbar             | Turn off Laravel Debugbar in staging/production                                                                                                                    | Prevents performance and security issues                  |
| MUST     | Command              | Use tenant-specific artisan commands for tenant-specific logic                                                                                                     | Keeps execution scoped to the correct tenant              |
| MUST     | Command              | Extend `TenantCommand` class when writing tenant-specific commands                                                                                                 | Ensures tenant context is correctly handled               |
| MAY      | Command              | You may call DB access via Service class inside commands                                                                                                           | Allows logic reuse without violating architecture         |
| MUST     | Frontend JS          | Use `async/await` for Axios calls                                                                                                                                  | Improves readability and error handling                   |
| MUST     | Frontend JS          | Use `_method: 'PUT'` or `_method: 'DELETE'` in payload for non-POST requests                                                                                       | Ensures method spoofing works with Laravel                |
| MUST     | Deployment           | Run `npm run build` locally before deploying to production                                                                                                         | Ensures assets are compiled and optimized                 |


## Architecture Flow Diagram

![エビフライ](./architecture_20250612.drawio.png "サンプル")


## indent rule

| Language                 | Settings                                                                                                                                                                                                   |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **PHP**                  | `phpVersion: 8.2`, `singleQuote: true`, `trailingComma: all`, `arrowParens: always`, `semi: true`, `printWidth: 120`, `tabWidth: 2`, `bracketSpacing: true`, `useTabs: false`, `endOfLine: lf`             |
| **Blade PHP**            | `parser: blade`, `tabWidth: 2`, `sortTailwindcssClasses: true`, `wrapAttributes: auto`, `sortHtmlAttributes: alphabetical`, plus global settings like `singleQuote: true`, `semi: true`, `printWidth: 120` |
| **HTML**                 | `htmlWhitespaceSensitivity: ignore`, `proseWrap: preserve`                                                                                                                                                 |
| **JavaScript / General** | `tabWidth: 2`, `useTabs: false`, `singleQuote: true`, `semi: true`, `arrowParens: always`, `printWidth: 120`, `bracketSpacing: true`, `endOfLine: lf`                                                      |
### Usage

Please run the following command to automatically format your code according to these rules:

```bash
npm run format
```

This will execute your Prettier format script and apply consistent indentation and styling across your project files.

---

※This project requires that you run a format command before you can commit.