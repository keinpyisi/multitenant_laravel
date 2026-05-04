# Development Notes - F-Order Multi-Tenant Laravel Application

## Table of Contents

1. [Project Overview](#project-overview)
2. [Technology Stack](#technology-stack)
3. [Architecture](#architecture)
4. [Multi-Tenant System](#multi-tenant-system)
5. [Directory Structure](#directory-structure)
6. [Development Workflow](#development-workflow)
7. [Database & Migrations](#database--migrations)
8. [Authentication & Authorization](#authentication--authorization)
9. [Middleware System](#middleware-system)
10. [Routing](#routing)
11. [Models & Relationships](#models--relationships)
12. [Services & Repositories](#services--repositories)
13. [Frontend Development](#frontend-development)
14. [Queue & Jobs](#queue--jobs)
15. [Storage & File Management](#storage--file-management)
16. [Configuration Management](#configuration-management)
17. [Testing](#testing)
18. [Deployment](#deployment)
19. [Docker Setup](#docker-setup)
20. [Common Commands](#common-commands)
21. [Coding Standards](#coding-standards)
22. [Troubleshooting](#troubleshooting)
23. [API Documentation](#api-documentation)
24. [Delivery Tracking Integration](#delivery-tracking-integration)

---

## Project Overview

**F-Order** is a multi-tenant Laravel application designed to manage orders, products, suppliers, and users across multiple client organizations (tenants). The system provides:

- **Admin Panel**: Centralized management for all tenants
- **Tenant Backend**: Client-specific backend interfaces
- **Tenant Frontend**: Client-specific frontend interfaces
- **Order Management**: Complete order workflow from creation to shipment
- **Product Management**: Product catalogs with categories and statuses
- **User Management**: Role-based access control per tenant
- **Multi-Store Support**: Users can be associated with multiple stores

### Key Features

- **Multi-Tenancy**: Each tenant has isolated database schemas, settings, and storage
- **Schema-Based Isolation**: PostgreSQL schema switching for tenant data separation
- **Role & Permission System**: Spatie Laravel Permission package integration
- **Queue System**: Tenant-aware background job processing
- **Real-time Features**: Laravel Reverb/WebSocket support
- **File Encryption**: AES-256 encryption for sensitive data
- **Basic Authentication**: HTTP Basic Auth for additional security layer

---

## Technology Stack

### Backend

- **PHP**: 8.2+
- **Framework**: Laravel 12
- **Database**: PostgreSQL (schema-based multi-tenancy)
- **Queue**: Database/Redis driver
- **Authentication**: Laravel Sanctum
- **Authorization**: Spatie Laravel Permission
- **Image Processing**: Intervention Image 3.11
- **Spreadsheet**: PHPSpreadsheet 5.0
- **Health Checks**: Spatie Laravel Health

### Frontend

- **JavaScript**: ES6+ (ES Modules)
- **Build Tool**: Vite 7.3
- **CSS Framework**: Tailwind CSS 3.4
- **JavaScript Framework**: Alpine.js 3.15
- **HTTP Client**: Axios 1.13
- **UI Components**: 
  - SweetAlert2 (via CDN/NPM)
  - Flatpickr (date picker)
  - ApexCharts (charts)
  - CodeMirror (code editor)
  - FontAwesome 7.1

### Development Tools

- **Code Formatting**: Prettier with PHP plugin
- **Package Manager**: Composer (PHP), NPM (JavaScript)
- **Version Control**: Git
- **Containerization**: Docker (optional)

---

## Architecture

### Architecture Pattern

The application follows a **layered architecture** with clear separation of concerns:

```
Request → Middleware → Controller → Service → Repository → Database
                      ↓
                  Converter → Data Transformation
```

### Layer Responsibilities

1. **Controller**: Handles HTTP requests, delegates to services, returns responses
2. **Service Layer**: Contains business logic and orchestrates operations
3. **Repository Layer**: Data access abstraction (models only accessed here)
4. **Converter Layer**: Data transformation and formatting for API responses
5. **Interface Layer**: Defines contracts for converters and customizations
6. **Model Layer**: Eloquent ORM models with relationships

### Request Flow

1. **Request arrives** at `public/index.php`
2. **Middleware stack** processes:
   - Session initialization
   - Basic authentication (if enabled)
   - Tenant detection from URL path
   - Maintenance mode check
   - Authentication/authorization
3. **Route matching** determines controller and action
4. **Request validation** via Form Request classes
5. **Controller** delegates to Service layer
6. **Service** uses Repository for data access
7. **Converter** transforms data for response
8. **Response** returned to client

---

## Multi-Tenant System

### Tenant Identification

Tenants are identified from URL paths:

- `/backend/{tenant}/...` → Tenant backend routes
- `/frontend/{tenant}/...` → Tenant frontend routes
- `/backend/admin/...` → Admin panel (common schema)

### Database Schema Structure

The system uses **PostgreSQL schemas** for tenant isolation:

1. **`common` schema**: Shared system data (tenants table, admin users)
2. **`base_client` schema**: Base tenant structure (shared across all tenants)
3. **`{tenant_domain}` schema**: Tenant-specific data (products, orders, users, etc.)

### Schema Switching

Schema switching is handled by the `App\Http\Traits\DBTraits` trait:

```php
use App\Http\Traits\DBTraits;

class SetTenantFromPath
{
    use DBTraits;

    public function handle($request, Closure $next)
    {
        // ...
        $this->changeDB($tenant->database);
        // ...
    }
}
```

The `changeDB` method dynamically configures the database connection:
- **PostgreSQL**: Sets `search_path` to `"{tenant_schema},public"`.
- **MySQL**: Switches to the tenant-specific database.
- **Queue**: Updates queue connection to match the tenant.

### Tenant Context

The `TenantContext` facade stores tenant-specific data during request lifecycle:

```php
TenantContext::set(TenantContextKey::TENANT_NAME->value, $tenantSlug);
TenantContext::set(TenantContextKey::TENANT_ID->value, $tenant->id);
TenantContext::set(TenantContextKey::USER_ID->value, $user->id);
```

**Important**: Tenant context does NOT persist in queue jobs. Always pass `tenant_name` manually to jobs.

### Tenant Settings

Each tenant has configuration files in `/tenant/{tenant_domain}/settings/`:

- `settings.json`: General tenant settings (colors, UI preferences)
- `gtm.json`: Google Tag Manager configuration
- `firebase.json`: Firebase configuration
- `visibility.json`: Feature visibility flags
- `order/order_settings.json`: Order-specific settings
- `product/product_status.json`: Product status definitions
- `expense/expense_status.json`: Expense status definitions
- `widget.json`: Dashboard widget configuration
- `templates.json`: Email/SMS templates
- `charts/metrics.json`: Chart and metric definitions

### Tenant Storage

- **Shared Storage**: `/storage/app/private` - Shared across all tenants
- **Tenant Storage**: `/storage/tenants/{tenant_domain}/` - Tenant-specific files
- **Public Storage**: `/storage/app/public` - Publicly accessible files
- **Tenant Public Links**: `/public/{tenant_domain}/` - Symlinked tenant files

---

## Directory Structure

### Root Level

```
f-order/
├── docker/                 # Docker configuration
│   ├── conf/              # Nginx/Apache configs
│   ├── docker-compose.yml
│   └── Dockerfile
├── docs/                   # Documentation
│   ├── Coding_Rules.md
│   ├── DirectoryStructure.md
│   ├── OrderFlow.md
│   └── Deployment.Docker.md
├── front_files/            # Static HTML files (legacy?)
├── src/                    # Main application code
└── README.md, SETUP.md, DEVELOP.md, RELEASE.md
```

### Application Structure (`src/`)

```
src/
├── app/
│   ├── Console/           # Artisan commands
│   ├── Enums/             # Enum classes (constants)
│   ├── Events/            # Laravel events
│   ├── Health/            # Health check classes
│   ├── Helpers/           # Helper functions
│   ├── Http/
│   │   ├── Controllers/   # HTTP controllers
│   │   ├── Inputs/        # Service input DTOs
│   │   ├── Middleware/    # Custom middleware
│   │   ├── Requests/      # Form request validation
│   │   ├── Support/       # Support classes (TenantContext, etc.)
│   │   └── Traits/        # Reusable traits
│   ├── Mail/              # Mailable classes
│   ├── Models/            # Eloquent models
│   │   ├── Base/          # Common schema models
│   │   ├── System/        # System models
│   │   └── Tenant/        # Tenant models
│   ├── Notifications/     # Notification classes
│   ├── Providers/         # Service providers
│   ├── Rules/             # Custom validation rules
│   ├── Support/           # Support classes
│   └── View/              # View-related classes
├── bootstrap/              # Application bootstrap
├── config/                 # Configuration files
├── database/
│   ├── factories/         # Model factories
│   ├── migrations/
│   │   ├── base/          # Common schema migrations
│   │   └── tenant/        # Tenant schema migrations
│   └── seeders/           # Database seeders
├── public/                 # Public web root
├── resources/
│   ├── css/               # Stylesheets
│   ├── img/               # Images
│   ├── js/                # JavaScript files
│   │   ├── admins/        # Admin panel JS
│   │   └── tenants/       # Tenant-specific JS
│   ├── lang/              # Language files
│   └── views/             # Blade templates
├── routes/                 # Route definitions
│   ├── admin/             # Admin routes
│   ├── api/               # API routes
│   └── tenant/           # Tenant routes
├── storage/                # Storage (logs, cache, files)
│   ├── app/
│   │   ├── private/      # Shared private files
│   │   └── public/       # Public files
│   ├── logs/              # Application logs
│   └── tenants/           # Tenant-specific storage
├── tenant/                 # Tenant configuration files
│   ├── {tenant_domain}/
│   │   ├── langs/         # Tenant translations
│   │   └── settings/      # Tenant settings JSON
├── tests/                  # Test files
└── vendor/                 # Composer dependencies
```

---

## Development Workflow

### Initial Setup

1. **Install Dependencies**
   ```bash
   cd src
   composer install
   npm install
   ```

2. **Environment Configuration**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. **Database Setup**
   - Create PostgreSQL database
   - Update `.env` with database credentials
   - Run base schema migration:
     ```bash
     php artisan tenant:create-base-schema --seed
     ```
   - Run tenant schema migration:
     ```bash
     php artisan setup:base-client --seed
     ```

4. **Storage Links**
   ```bash
   php artisan storage:link
   php artisan tenants:link
   ```

### Development Server

Run both servers simultaneously:

```bash
# Terminal 1: Laravel server
php artisan serve

# Terminal 2: Vite dev server
npm run dev
```

Or use the combined command:
```bash
composer dev  # Runs both servers + queue worker + logs
```

### Code Formatting

Before committing, format code:
```bash
npm run format
```

This formats:
- PHP files (`app/`, `database/`, `routes/`, `config/`)
- Blade templates (`resources/views/`)
- JavaScript/CSS (`resources/`)

---

## Database & Migrations

### Migration Types

1. **Base Migrations** (`database/migrations/base/`)
   - Common schema tables (admin users, tenants)
   - Created with: `php artisan make:migration create_example_table --path=database/migrations/base`

2. **Tenant Migrations** (`database/migrations/tenant/`)
   - Tenant schema tables (products, orders, users)
   - Created with: `php artisan make:tenant-migration create_posts_table --create=posts`

### Migration Commands

**⚠️ CRITICAL**: Always use `tenants:migrate` instead of `migrate` in multi-tenant environment!

```bash
# Create tenant migration
php artisan make:tenant-migration create_posts_table --create=posts

# Create base migration
php artisan make:migration create_example_table --path=database/migrations/base

# Run all migrations (common + base_client + all tenants)
php artisan tenants:migrate

# Fresh migration with seed
php artisan tenants:migrate --fresh --seed

# Force (no confirmation in production)
php artisan tenants:migrate --force
```

### Migration Execution Order

1. `common` schema migrations
2. `base_client` schema migrations
3. Each tenant schema migrations (alphabetically)

---

## Authentication & Authorization

### Authentication Guards

1. **Admin Guard** (`admin`): For admin panel users
   - Model: `App\Models\Base\User`
   - Stored in `common` schema

2. **Tenant Guard** (`tenants`): For tenant backend users
   - Model: `App\Models\Tenant\Back\User`
   - Stored in tenant schema

3. **Frontend Guard** (`frontend`): For tenant frontend users
   - Model: `App\Models\Tenant\Front\FrontUser`
   - Stored in tenant schema

4. **Sanctum Guard**: For API authentication
   - Uses Laravel Sanctum tokens
   - Works with all guards

### Authorization

Uses **Spatie Laravel Permission** package:

- **Roles**: Group of permissions (e.g., "Admin", "Manager")
- **Permissions**: Specific actions (e.g., "edit-posts", "delete-users")

### Helper Functions

```php
// Role checks
has_role('admin')
has_any_roles(['admin', 'manager'])
has_all_roles(['admin', 'manager'])

// Permission checks
has_permission('edit-posts')
has_any_permission(['edit-posts', 'create-posts'])
has_all_permissions(['edit-posts', 'create-posts'])

// Combined checks
check_role_permissions('admin', ['edit-posts'], $requireAll = false)
check_roles_permissions(['admin'], ['edit-posts'], $requireAllRoles = false, $requireAllPermissions = false)
```

### Permission Management

When adding new permissions:

1. Add to `PermissionEnum`:
   ```php
   case NEW_PERMISSION = 'new-permission';
   ```

2. Generate permissions for all tenants:
   ```bash
   php artisan tenants:make-permissions-all
   ```

3. Generate roles:
   ```bash
   php artisan tenants:make-roles-all
   ```

### Basic Authentication

HTTP Basic Auth is configured via `.env`:
```env
BASIC_AUTH=true
```

Credentials stored in `/storage/tenants/.htpasswd` (Bcrypt hashed).

---

## Middleware System

### Middleware Stack

| Middleware                | Alias             | Purpose                                  |
| ------------------------- | ----------------- | ---------------------------------------- |
| `EncryptCookies`          | -                 | Encrypts cookies                         |
| `StartSession`            | `start.session`   | Initializes session                      |
| `BasicAuthMiddleware`     | `basic.auth`      | HTTP Basic authentication                |
| `MaintainenceMiddleware`  | `set.maitainence` | Checks maintenance mode                  |
| `SetTenantFromPath`       | `set.tenant`      | Detects tenant from URL, switches schema |
| `SetApiTenantFromPath`    | `set.api.tenant`  | API version of tenant detection          |
| `SetTenantCustomSettings` | -                 | Loads tenant custom settings             |
| `AdminAuthMiddleware`     | `admin.auth`      | Admin authentication check               |
| `TenentAuthMiddleware`    | `tenant.auth`     | Tenant user authentication check         |
| `CheckApiAuth`            | `check.api.auth`  | API authentication check                 |
| `TenantBroadcastSetup`    | -                 | Sets up tenant context for broadcasting  |
| `MeasureExecutionTime`    | -                 | Performance monitoring                   |

### Tenant Detection Flow

1. **URL Parsing**: Extract tenant slug from path
   - `/backend/{tenant}/...` → `$tenant = $segments[2]`
   - `/frontend/{tenant}/...` → `$tenant = $segments[2]`
   - `/backend/admin/...` → Admin panel (no tenant)

2. **Tenant Lookup**: Query `common.tenants` table (cached)

3. **Schema Switch**: `SET search_path TO "{tenant_database}", common`

4. **Settings Load**: Load tenant settings from JSON files

5. **Context Setup**: Set `TenantContext` values

6. **Authentication**: Auto-login if session exists

### Middleware Registration

Registered in `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [
        \App\Http\Middleware\StartSession::class,
        \App\Http\Middleware\BasicAuthMiddleware::class,
        \App\Http\Middleware\MaintainenceMiddleware::class,
        \App\Http\Middleware\SetTenantFromPath::class,
    ]);
})
```

---

## Routing

### Route Structure

```
routes/
├── web.php              # Common utilities (image serving, etc.)
├── admin/
│   └── admin.php        # Admin panel web routes
├── tenant/
│   ├── backend.php     # Tenant backend web routes
│   └── frontend.php    # Tenant frontend web routes
├── api/
│   ├── admin/
│   │   └── admin.php   # Admin panel API routes
│   └── tenant/
│       ├── backend.php # Tenant backend API routes
│       └── frontend.php # Tenant frontend API routes
└── channels.php        # Broadcasting channels
```

### Route Patterns

**Admin Routes**:
```php
Route::prefix('backend/admin')
    ->middleware(['web', 'start.session', 'basic.auth', 'set.tenant'])
    ->name('admin.')
    ->group(function () {
        // Public routes
        Route::get('login', [AuthController::class, 'showLoginForm']);
        
        // Authenticated routes
        Route::middleware(['admin.auth'])->group(function () {
            Route::get('dashboard', [DashboardController::class, 'index']);
        });
    });
```

**Tenant Backend Routes**:
```php
Route::prefix('backend/{tenant}')
    ->middleware(['set.tenant', 'tenant.auth'])
    ->name('tenant.')
    ->group(function () {
        Route::get('dashboard', [DashboardController::class, 'index']);
    });
```

**Tenant API Routes**:
```php
Route::prefix('backend/{tenant}')
    ->middleware(['set.api.tenant', 'tenant.auth', 'check.api.auth'])
    ->name('tenant.')
    ->group(function () {
        Route::get('api/data', [ApiController::class, 'index']);
    });
```

### Route Naming

- Admin: `admin.{resource}.{action}`
- Tenant: `tenant.{resource}.{action}`
- API: Same as above, but returns JSON

### URL Generation

**Always include tenant parameter**:

```php
// Blade
{{ route('tenant.users.check_login', ['tenant' => $tenantName]) }}

// Controller
return redirect()->route('tenant.dashboard', ['tenant' => $tenantName]);

// JavaScript (Axios)
axios.post(`/backend/${window.TENANT}/login`, data);
```

---

## Models & Relationships

### Model Organization

1. **Base Models** (`app/Models/Base/`): Common schema models
   - `User`: Admin users
   - `Tenant`: Tenant records

2. **Tenant Models** (`app/Models/Tenant/`): Tenant schema models
   - `Back/User`: Tenant backend users
   - `Back/Product`: Products
   - `Back/Order`: Orders
   - `Back/Supplier`: Suppliers
   - `Back/Store`: Stores
   - `Front/FrontUser`: Frontend users

3. **System Models** (`app/Models/System/`): Shared base classes
   - `BaseModel`: Base model with common functionality

### Key Models

#### Tenant Backend User

```php
App\Models\Tenant\Back\User
```

**Relationships**:
- `supplier()`: HasOne Supplier
- `stores()`: HasMany StoreHasUser (pivot)
- `depts()`: HasMany UserHasDept (pivot)
- `approved_stores()`: HasMany UserHasStoreApprovals
- `productMainCategories()`: BelongsToMany ProductMainCategory

**Features**:
- Spatie Permission integration
- Laravel Sanctum tokens
- Encrypted email field
- Multi-store association

#### Order Model

Order workflow states (from `OrderFlow.md`):
- 発注（本部承認待ち） → 本部承認（業者承認待ち）
- 本部承認 → 業者承認（出荷待ち）
- 業者承認 → 出荷完了
- Can be rejected at any approval stage

#### Product Model

- Category relationships (hierarchical)
- Status management
- Supplier associations
- Multi-store visibility

### Model Conventions

- Use `BaseModel` for tenant models
- Define constants for status values: `STATUS_ACTIVE = true`
- Use Eloquent relationships (avoid raw queries)
- Encrypt sensitive fields using `SecureToken` trait

---

## Services & Repositories

### Service Layer

**Location**: `app/Services/` (if exists, otherwise use Controllers directly with Repository pattern)

**Purpose**: Business logic orchestration

**Rules**:
- Business logic ONLY in Service classes
- Use Repository for data access
- Use Input classes for data passing
- Use Converter for data transformation

### Repository Layer

**Location**: `app/Repositories/` (if exists)

**Purpose**: Data access abstraction

**Rules**:
- Models accessed ONLY through Repositories
- Encapsulates all database queries
- Returns Eloquent models or collections

### Converter Layer

**Location**: `app/Converters/` (if exists)

**Purpose**: Data transformation for API responses

**Rules**:
- All JSON API responses use Interface + Converter
- Interface defines Converter usage
- Keeps transformation logic isolated

### Interface Layer

**Location**: `app/Interfaces/` (if exists)

**Purpose**: Defines contracts for Converters

**Rules**:
- Must include usage comments
- Defines how associated Converter is used

### Data Handling Objects

1. **Form Requests** (`app/Http/Requests/`)
   - Handles HTTP validation rules and authorization.
   - Automatically validates incoming data before Controller methods are executed.
   - Contains `rules()`, `messages()`, and `attributes()` methods.

2. **Input Classes** (`app/Http/Inputs/`)
   - DTOs (Data Transfer Objects) for passing data between Controller and Service.
   - Decouples Business Logic (Services) from HTTP Layer (Requests).
   - Ensures strictly typed and validated data reaches the Service layer.
   - Example: `ProductListInput`, `OrderStoreInput`.

### Example Flow

```php
// Controller
public function index(Request $request)
{
    $input = new ProductListInput($request->all());
    $products = $this->productService->list($input);
    $converter = app(ProductListConverter::class);
    return response()->json($converter->convert($products));
}

// Service
public function list(ProductListInput $input)
{
    return $this->productRepository->findByFilters($input->toArray());
}

// Repository
public function findByFilters(array $filters)
{
    $query = Product::query();
    // Apply filters...
    return $query->get();
}
```

---

## Frontend Development

### Build System

**Vite** is used for asset bundling:

- **Entry Points**: Defined in `vite.config.js`
- **Auto-discovery**: Scans `resources/js/tenants/` and `resources/js/admins/` for entry files
- **Output**: `public/build/` directory

### JavaScript Structure

```
resources/js/
├── app.js                 # Main application JS
├── admins/                # Admin panel JS
│   └── {feature}/
│       └── {page}.js
└── tenants/              # Tenant-specific JS
    └── {feature}/
        ├── default.js
        └── default_request.js
```

### CSS Structure

```
resources/css/
├── app.css               # Main application CSS
└── tenants/
    └── app.css           # Tenant-specific CSS
```

### Using Axios

**Async/Await**:
```javascript
const response = await axios.post('/api/backend/admin/tenant_users', data);
```

**Promise Chain**:
```javascript
axios.post('/api/persons/unique/alias', {
    params: { id: this.id, alias: this.alias }
})
.then((response) => {
    this.valid = response.data.unique;
});
```

**Method Override** (PUT/DELETE):
```javascript
// PUT
await axios.post(`/backend/${tenant}/categories/${id}`, {
    _method: 'PUT',
    name: 'New Name'
});

// DELETE
await axios.post(`/backend/${tenant}/categories/${id}`, {
    _method: 'DELETE'
});
```

### Using SweetAlert2

```javascript
Swal.fire({
    icon: 'question',
    title: langs.ask_create.replace(':data', 'site maintenance'),
    html: data.modal_html,
    showCancelButton: true,
    confirmButtonText: langs.yes,
    cancelButtonText: langs.no,
    preConfirm: () => {
        // Validation logic
        return false; // Prevent closing
    },
    didOpen: () => {
        // Initialize form fields
    }
});
```

### Alpine.js Usage

Alpine.js is included globally. Use `x-data`, `x-show`, etc. in Blade templates.

### Installing JavaScript Packages

**Use NPM** (not CDN) for Vite bundling:

```bash
npm install sweetalert2
```

Then import in JS:
```javascript
import Swal from 'sweetalert2';
```

### Building for Production

```bash
npm run build
```

This generates optimized files in `public/build/` with:
- Minification
- Tree-shaking
- Hash-based filenames (cache busting)
- Code splitting

**Upload entire `public/build/` directory to production server.**

---

## Queue & Jobs

### Queue Configuration

Queue driver: `database` or `redis` (configured in `.env`)

### Tenant-Aware Jobs

**All tenant jobs MUST extend `TenantJob`**:

```php
use App\Jobs\TenantJob;

class ProcessOrderJob extends TenantJob
{
    public function __construct($tenantName, $orderId, $data)
    {
        parent::__construct($tenantName); // Sets tenant context
        $this->orderId = $orderId;
        $this->data = $data;
    }
    
    public function execute()
    {
        // Job logic here
        // Tenant context is already set
    }
}
```

**Important**: Pass `tenant_name` manually to jobs. `TenantContext` does NOT persist in queue.

### Dispatching Jobs

**Single Job**:
```php
ProcessOrderJob::dispatch($tenantName, $orderId, $data);
```

**Batch Jobs**:
```php
$jobs = [
    new ProcessOrderJob($tenantName, $orderId1, $data1),
    new ProcessOrderJob($tenantName, $orderId2, $data2),
];
$batch = $this->job_dispatch($jobs, 'Order Processing Batch');
```

### Queue Workers

**Single Tenant Worker**:
```bash
php artisan tenant:queue:work {tenant_database}
```

**All Tenants Worker** (monitors and restarts):
```bash
php artisan tenant:queue:work:all
```

This command:
- Starts workers for all tenants in `queue.json`
- Monitors workers every 5 seconds
- Restarts failed workers automatically
- Detects new tenants dynamically
- Performs rolling restart every hour

### Queue Management Commands

```bash
# Clear all tenant queues
php artisan tenant:queue:clear:all

# List failed jobs
php artisan tenant:queue:failed:all

# Retry failed jobs
php artisan tenant:queue:retry:all

# Prune old batches (72 hours)
php artisan tenant:queue:prune-batches:all --hours=72

# Prune old failed jobs (7 days)
php artisan tenant:queue:prune-failed:all --days=7

# Restart all workers
php artisan tenant:queue:restart
```

### CRON Setup

For production, use Supervisor or systemd. Fallback cron:

```cron
@reboot cd /var/www/html && php artisan tenant:queue:work:all >> storage/logs/tenant-queue-monitor.log 2>&1 &
*/5 * * * * pgrep -f "artisan tenant:queue:work:all" > /dev/null || cd /var/www/html && php artisan tenant:queue:work:all >> storage/logs/tenant-queue-monitor.log 2>&1 &
```

---

## Storage & File Management

### Storage Disks

Use `DiskEnum` when using Laravel Storage:

```php
use App\Enums\DISK;

Storage::disk(DISK::SETTING->value)->get('settings.json');
```

### Storage Locations

1. **Shared Private**: `/storage/app/private`
   - Shared across all tenants
   - Use for system-wide files

2. **Tenant Private**: `/storage/tenants/{tenant_domain}/`
   - Tenant-specific files
   - Logo, files, uploads, etc.

3. **Public Storage**: `/storage/app/public`
   - Publicly accessible files
   - Linked to `/public/storage`

4. **Tenant Public**: `/public/{tenant_domain}/`
   - Symlinked from `/storage/tenants/{tenant_domain}/logo` and `/files`
   - Created via `php artisan tenants:link`

### Storage Commands

```bash
# Create public storage link
php artisan storage:link

# Create tenant storage links (all tenants)
php artisan tenants:link

# Create tenant storage link (specific tenant)
php artisan tenants:link {tenant_domain}
```

### File Upload Handling

Middleware enforces file size limits:
- Default: 10MB per file
- Configurable per tenant in settings

### Storage Priority System

The system uses a **multi-tier storage strategy** controlled by `UtalityTraits::upload()`:

1.  **SQLite Storage** (`db:{id}/{filename}`):
    - **Priority**: Highest (if `USE_SQLITE_STORAGE=true`)
    - **Use Case**: Product images, cached assets
    - **Pros**: High performance, no filesystem dependency

2.  **S3 Cloud Storage** (`s3::{path}`):
    - **Priority**: Second (if AWS credentials configured)
    - **Use Case**: General uploads when S3 is available
    - **Pros**: Scalable, off-site storage

3.  **Local Filesystem** (Standard path):
    - **Priority**: Fallback
    - **Use Case**: Default caching, local development

To enable S3, set in `.env`:
```env
AWS_ACCESS_KEY_ID=...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=...
AWS_BUCKET=...
```

### File Serving
The route `/tenant/{path}` automatically handles file retrieval from the correct source (Redirects for S3, Stream for Database/Local).

---

## Configuration Management

### Environment Variables

**Critical Variables**:

```env
APP_NAME=Laravel
APP_ENV=local
APP_KEY=base64:...          # Generated via php artisan key:generate
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=f_order_db
DB_USERNAME=db_user
DB_PASSWORD=db_password

BASIC_AUTH=true             # Enable HTTP Basic Auth
APP_JS_KEY=...              # 32-byte hex key for JS encryption

QUEUE_CONNECTION=database   # or redis
```

**⚠️ Important**: When editing `.env`, update all variants (`.env`, `.env.staging`, `.env.production`).

### Tenant Settings

Tenant settings are JSON files in `/tenant/{tenant_domain}/settings/`:

- **settings.json**: General settings (colors, UI preferences)
- **gtm.json**: Google Tag Manager
- **firebase.json**: Firebase configuration
- **visibility.json**: Feature flags
- **order/order_settings.json**: Order configuration
- **product/product_status.json**: Product statuses
- **expense/expense_status.json**: Expense statuses
- **widget.json**: Dashboard widgets
- **templates.json**: Email/SMS templates
- **charts/metrics.json**: Chart definitions

### Caching

Settings are cached for performance:
- Tenant lookup: 15 days
- GTM config: 10 minutes
- Settings bundle: 1 day

Clear cache:
```bash
php artisan cache:clear
php artisan config:clear
```

---

## Testing

### Test Structure

```
tests/
├── Feature/              # Feature tests
└── Unit/                 # Unit tests
```

### Running Tests

```bash
php artisan test
```

### Test Conventions

- All tests in `tests/` folder
- Use Laravel testing conventions
- Mock external services
- Test tenant isolation

---

## Deployment

### Pre-Deployment Checklist

1. **Build Frontend Assets**
   ```bash
   npm run build
   ```

2. **Clear and Cache**
   ```bash
   php artisan optimize:clear
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

3. **Run Migrations**
   ```bash
   php artisan tenants:migrate --force
   ```

4. **Queue Cleanup**
   ```bash
   php artisan tenant:queue:prune-batches:all --hours=72
   php artisan tenant:queue:prune-failed:all --days=7
   php artisan tenant:queue:restart
   ```

5. **Service Restart**
   ```bash
   # PHP-FPM
   systemctl reload php8.2-fpm
   
   # Web Server (Nginx)
   systemctl reload nginx
   
   # Web Server (Apache)
   apachectl configtest
   systemctl reload httpd
   
   # WebSocket (if using)
   supervisorctl restart echo-server
   ```

### Production Environment

- Set `APP_DEBUG=false` in `.env`
- Disable Laravel Debugbar
- Enable HTTPS
- Configure proper file permissions
- Set up log rotation
- Configure queue workers with Supervisor

### File Upload

Upload these to production:
- `public/build/` (entire directory)
- All code files (except `node_modules`, `.git`)
- `.env` (with production values)

---

## Docker Setup

### Docker Configuration

Located in `/docker/` directory:

- `docker-compose.yml`: Service definitions
- `Dockerfile`: Application container
- `docker-entrypoint.sh`: Entrypoint script
- `conf/`: Nginx/Apache configurations

### Docker Services

- **app**: Laravel application (CentOS 9 + Apache)
- **PostgreSQL**: Database server
- **pgAdmin**: Database management UI

### Environment Variables

Set in `.env`:
```env
TZ=Asia/Tokyo
LANG=en_US.UTF-8
LARAVEL_ROOT=/var/www/html
LARAVEL_PUBLIC=/var/www/html/public
PGDATA=/var/lib/pgsql/16/data
POSTGRES_PASSWORD=...
APP_DB=f_order_db
APP_USER=f_order
APP_PASS=...
PGADMIN_EMAIL=admin@example.com
PGADMIN_PASSWORD=...
```

### Docker Commands

```bash
# Build and start
docker-compose up -d

# View logs
docker-compose logs -f

# Stop
docker-compose down

# Rebuild
docker-compose up -d --build
```

---

## Common Commands

### Artisan Commands

#### Tenant Management
```bash
# Create base schema
php artisan tenant:create-base-schema --seed

# Setup base client
php artisan setup:base-client --seed

# Create tenant (if command exists)
php artisan tenant:create {tenant_domain}
```

#### Migrations
```bash
# Create tenant migration
php artisan make:tenant-migration create_posts_table --create=posts

# Create base migration
php artisan make:migration create_example_table --path=database/migrations/base

# Run all migrations
php artisan tenants:migrate --force
```

#### Queue
```bash
# Work single tenant
php artisan tenant:queue:work {tenant_database}

# Work all tenants (monitor)
php artisan tenant:queue:work:all

# Clear queues
php artisan tenant:queue:clear:all

# Retry failed
php artisan tenant:queue:retry:all
```

#### Permissions & Roles
```bash
# Generate permissions
php artisan tenants:make-permissions-all

# Generate roles
php artisan tenants:make-roles-all
```

#### Storage
```bash
# Link public storage
php artisan storage:link

# Link tenant storage
php artisan tenants:link
```

#### Cache
```bash
# Clear all
php artisan optimize:clear

# Cache config
php artisan config:cache

# Cache routes
php artisan route:cache

# Cache views
php artisan view:cache
```

### NPM Commands

```bash
# Install dependencies
npm install

# Development server
npm run dev

# Production build
npm run build

# Format code
npm run format
```

---

## Coding Standards

### Naming Conventions

**Class Suffixes** (MUST follow):
- `Repository`: Data access classes
- `Service`: Business logic classes
- `Controller`: HTTP controllers
- `Interface`: Interface definitions
- `Converter`: Data transformation classes
- `Json`: JSON response classes
- `Input`: Input data classes
- `Jobs`: Queue job classes
- `Request`: Form request validation
- `Traits`: Reusable traits
- `Mail`: Mailable classes

### Code Organization Rules

| Rule                                     | Level    | Scope              | Description                       |
| ---------------------------------------- | -------- | ------------------ | --------------------------------- |
| Use Interface + Converter for JSON API   | MUST     | JSON API           | Ensures consistent transformation |
| Models only in Repository                | MUST     | Model/DB           | Encapsulates DB access            |
| Use Service + Repository for data access | MUST     | DB Access          | Clean architecture                |
| Use TenantContext for tenant data        | MUST     | All                | Tenant-scoped isolation           |
| Pass tenant_name manually to jobs        | MUST     | Job                | TenantContext doesn't persist     |
| Use Input class for data passing         | MUST     | Service/Repository | Clean data structures             |
| Use TenantHelper for tenant functions    | MUST     | Tenant Features    | Tenant-scoped utilities           |
| Use log_message() for tenant logs        | MUST     | Logging            | Correct log files                 |
| Use Enum for constants                   | MUST     | Constants          | Centralized definitions           |
| Use DiskEnum for Storage                 | MUST     | Storage            | Consistent file access            |
| Register in AppServiceProvider           | MUST     | AppServiceProvider | Auto-binding                      |
| Extend TenantJob for tenant jobs         | MUST     | Tenant Jobs        | Tenant context                    |
| Use Request classes for validation       | MUST     | Controller         | Centralized validation            |
| No validation outside Request/Converter  | MUST NOT | Others             | Prevents scattered logic          |
| Tenant code under /tenant directory      | MUST     | Tenant Code        | Modular isolation                 |
| Business logic only in Service           | MUST     | Service            | Prevents bloated controllers      |
| Use Eloquent ORM                         | SHOULD   | ORM                | Modern, safe DB interactions      |
| Use migrations for DB changes            | MUST     | DB Change          | Traceable, reversible             |
| Use Seeder/Migration for data            | MUST     | Data Seeding       | Documented changes                |

### Indentation Rules

**PHP**:
- `phpVersion: 8.2`
- `singleQuote: true`
- `trailingComma: all`
- `arrowParens: always`
- `semi: true`
- `printWidth: 120`
- `tabWidth: 2`
- `useTabs: false`
- `endOfLine: lf`

**Blade**:
- `parser: blade`
- `tabWidth: 2`
- `sortTailwindcssClasses: true`
- `wrapAttributes: auto`
- `sortHtmlAttributes: alphabetical`

**JavaScript**:
- `tabWidth: 2`
- `singleQuote: true`
- `semi: true`
- `printWidth: 120`
- `arrowParens: always`

### File Organization

- **Routes**: Don't edit middleware in routes folder
- **System Folder**: Don't edit directly (ask senior)
- **bootstrap/app.php**: Ask senior before editing
- **.env**: Update all variants when editing

---

## Troubleshooting

### Common Issues

#### 1. Tenant Not Found (404)

**Symptoms**: 404 error when accessing tenant routes

**Solutions**:
- Check tenant exists in `common.tenants` table
- Verify tenant domain matches URL
- Clear cache: `php artisan cache:clear`
- Check middleware is applied: `set.tenant` or `set.api.tenant`

#### 2. Schema Not Switching

**Symptoms**: Data from wrong tenant appears

**Solutions**:
- Verify middleware order in route
- Check `search_path` is set correctly
- Ensure tenant database name matches schema
- Check PostgreSQL schema exists

#### 3. Migration Errors

**Symptoms**: `tenants:migrate` fails

**Solutions**:
- Use `tenants:migrate` NOT `migrate`
- Check migration file location (`base/` vs `tenant/`)
- Verify database connection
- Check schema exists before migration

#### 4. Queue Jobs Not Running

**Symptoms**: Jobs stuck in queue

**Solutions**:
- Start queue worker: `php artisan tenant:queue:work {tenant}`
- Check queue connection in `.env`
- Verify jobs table exists in tenant schema
- Check worker logs: `storage/logs/`

#### 5. File Upload Errors

**Symptoms**: File upload fails or size limit error

**Solutions**:
- Check PHP `upload_max_filesize` and `post_max_size`
- Verify middleware file size limits
- Check storage permissions
- Ensure storage link exists: `php artisan storage:link`

#### 6. Authentication Issues

**Symptoms**: Can't login or session expires

**Solutions**:
- Check session driver in `.env`
- Verify session storage permissions
- Clear session cache: `php artisan session:clear`
- Check guard configuration in `config/auth.php`
- Verify Basic Auth credentials in `.htpasswd`
- Run npm run build and make it production
- Add Domain SSL key in Development Server

#### 7. Frontend Assets Not Loading

**Symptoms**: CSS/JS files 404

**Solutions**:
- Run `npm run build` for production
- Check `public/build/` exists
- Verify Vite manifest in `public/build/.vite/`
- Clear browser cache
- Check `APP_URL` in `.env` matches actual URL

#### 8. Encryption Errors

**Symptoms**: "Empty after decrypt" or decryption fails

**Solutions**:
- Verify `APP_JS_KEY` is 32 bytes (64 hex chars or base64)
- Regenerate key: `php -r "echo 'APP_JS_KEY=' . bin2hex(random_bytes(32)) . PHP_EOL;"`
- Clear config cache: `php artisan config:clear`
- Check key format matches encryption method

### Debugging

**Enable Debug Mode** (development only):
```env
APP_DEBUG=true
```

**View Logs**:
```bash
# Application logs
tail -f storage/logs/laravel.log

# Tenant-specific logs
tail -f storage/logs/tenants/{tenant}/laravel.log

# Queue logs
tail -f storage/logs/tenant-queue-monitor.log
```

**Laravel Debugbar**:
- Enabled in development
- Disabled in staging/production
- Check `config/debugbar.php`

---

## Additional Resources

### Documentation Files

- `README.md`: Project overview (Japanese)
- `README.en.md`: Project overview (English)
- `SETUP.md`: Setup instructions
- `DEVELOP.md`: Development guidelines
- `RELEASE.md`: Release procedures
- `docs/Coding_Rules.md`: Detailed coding rules
- `docs/DirectoryStructure.md`: Directory structure
- `docs/OrderFlow.md`: Order workflow diagram
- `docs/Deployment.Docker.md`: Docker deployment guide

### External References

- [Laravel Documentation](https://laravel.com/docs/12.x)
- [Spatie Laravel Permission](https://spatie.be/docs/laravel-permission/)
- [Laravel Sanctum](https://laravel.com/docs/sanctum)
- [Vite Documentation](https://vitejs.dev/)
- [Tailwind CSS](https://tailwindcss.com/)
- [Alpine.js](https://alpinejs.dev/)

---

## API Documentation

### Overview
Comprehensive documentation for the F-Order API is available in two formats:

1.  **Usage Guide**: `docs/API_DOCUMENTATION.md`
    - Detailed setup instructions
    - Authentication flows (Session vs Token)
    - Error handling best practices
    - Standard response envelopes

2.  **Postman Collection**: `docs/f-order-api.postman_collection.json`
    - Importable collection for testing
    - Pre-configured requests for all endpoints
    - Example payloads for Auth, Orders, Products, and Admin APIs

### Key Endpoints
- **Base URL**: `/api/backend/{tenant}` (Tenant), `/api/backend/admin` (Admin)
- **Auth**: `/login`, `/logout`
- **Resources**: `/orders`, `/products`, `/users`

---

## Delivery Tracking Integration

### Sagawa Express Integration
The system integrates with **Sagawa Express** for automated delivery tracking.

- **Job**: `DeliveryTrackingJob` (Runs hourly)
- **Logic**:
    1.  Checks orders with "Shipping Pending" or "Shipped" status
    2.  Queries Sagawa API using tracking numbers
    3.  Updates order status based on response:
        - `発送` (Shipped)
        - `配送中` (In Transit)
        - `配送完了` (Delivered)
        - `不在` (Absent)
        - `保管中` (Held)

### Configuration
No specific configuration required other than valid tracking numbers entered by suppliers.

---

## Version History

- **Laravel**: 12.0
- **PHP**: 8.2+
- **PostgreSQL**: 16+
- **Node.js**: 23+ (for Vite)

---

## Support & Contact

For issues or questions:
1. Check this documentation
2. Review existing documentation files
3. Check Laravel/Spatie documentation
4. Consult with senior developers
5. Review codebase examples

---

**Last Updated**: 2026-02-17
**Maintained By**: ケインピィーシー

**Recent Changes (Feb 2026):**
- Added API Documentation (Usage Guide)
- Implemented Delivery Tracking Integration (Sagawa,Yamato,JP)
- Updated Storage System (S3/SQLite/Local tiers)
- Fixed Mojibake issues in `USER_SPECIFICATION.md`
