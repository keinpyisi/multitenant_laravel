# Laravel Repository Pattern

This project follows the **Repository Pattern** in Laravel to separate concerns between HTTP request handling, business logic, and data access.

---

## Request Lifecycle Overview

The request flows through the following layers:

```
public/index.php → Middleware → Request Validation → Controller → Service Layer → Database  
                                                        ↘ Converter Layer → Data Manipulations
```

---

## Architecture Flow Diagram

![エビフライ](./architecture_20250612.drawio.png "サンプル")

---

## Explanation of Each Layer


- **Controller**: Acts as the coordinator that handles validated requests and delegates to the service and converter layer.

- **Service Layer**: It encapsulates the business logic and mediates communication with the repository layer.

- **Converter Layer**: Responsible for data manipulations and abstracting database queries away from the service layer.
 Specifically, it is responsible for converting data retrieved from the service layer into tenant-specific objects.

- **Repository **: The actual data storage system accessed via repositories and services.
- **Interface Layer** : Binds with Converter Layer so that We know which Customized Functions are Added inside the Converter

- **Support/**  : The Support folder is commonly used to hold custom utility classes or framework overrides that support core logic (but aren’t Controllers, Models, etc.).
---

This architecture promotes separation of concerns, maintainability, and testability by isolating request handling, validation, business logic, and data access.

---
## Folder Structure
![エビフライ](./laravel.drawio.png "サンプル")


---

# 📁 Laravel Project Folder Structure

This document outlines the high-level structure and purpose of the Laravel folders depicted in the diagram.

## 🌱 Laravel Root

The root of your Laravel project contains essential files like `.env`, `artisan`, `composer.json`, and the following key directories:

---

### 📂 `app/`

Application-specific code lives here.

* **Console/**: Artisan commands.
* **Http/**

  * `Controllers/`: Route logic controllers.
  * `Middleware/`: HTTP request filtering logic.
  * `Services/`: Business logic orchestration.
  * `Repositories/`: Data access abstraction.
  * `Requests/`: Form request validation classes.
  * `Converters/`: Data transformation (JSON response) classes.
  * `Inputs/`: Data transfer objects (DTOs) for Services.
  * `Interfaces/`: Contracts for repositories and services.
  * `Traits/`: Reusable code blocks (e.g., File Uploads).
  * `Facades/`: Custom facades.
* **Enums/**: Enumerations for constants.
* **Events/**: Custom Laravel events.
* **Helpers/**: Helper functions.
* **Jobs/**: Asynchronous queued jobs.
* **Logging/**: Custom logging utilities.
* **Mail/**: Mailable classes.
* **Models/**: Eloquent ORM models.
* **Notifications/**: Notification classes.
* **Providers/**: Service providers.
* **Support/**: Shared utilities or base classes.
* **View/**: View-related classes or logic.

---

### 📂 `docs/`

Contains project documentation:

* `API_DOCUMENTATION.md`: API usage guide and reference.
* `Coding_Rules.md`: Coding standards and guidelines.
* `DEVELOPMENT_NOTES.md`: Comprehensive development guide.
* `Deployment.Docker.md`: Docker deployment instructions.
* `OrderFlow.md`: Order processing logic documentation.
* `USER_SPECIFICATION.md`: Detailed user specifications.

---

### 📂 `bootstrap/`

Contains files for bootstrapping the application, including `app.php` and the `cache/` directory.

---

### 📂 `config/`

Holds all of the configuration files used by the application (e.g., `app.php`, `database.php`, etc).

---

### 📂 `database/`

Database-related files, including:

* **migrations/**

  * `base/`: Core/base migration files.
  * `tenant/`: Tenant-specific migration files.

---

### 📂 `resources/`

Contains front-end assets like views, raw CSS/JS, and language files.

---

### 📂 `routes/`

Defines route files for the app.

* **Admin/**: Admin-specific route definitions.
* **API/**

  * `Admin/`: API routes for admin panel.
  * `Tenant/`: API routes for tenant-specific access.
* **Tenant/**: Web routes for tenant users.

---

### 📂 `storage/`

Used for logs, compiled Blade views, file uploads, etc.

* **logs/**: Application log files.
* **tenants/**: Tenant-specific data storage.

---

### 📂 `tenant/`

Custom application logic and structure related to tenant management.

---

## ✅ Best Practices

* Keep your logic organized according to **tenant** or **context**.
* Separate tenant and base logic to simplify multi-tenancy.
---
