# S3 Upload Implementation - Walkthrough

## Summary

Successfully implemented automatic S3 file upload support. When AWS credentials are configured in `.env`, the system now automatically uploads files to S3 instead of local storage.

## Changes Made

### 1. Helper Methods for S3 Detection

Added two helper methods to [UtalityTraits.php](/src/app/Http/Traits/UtalityTraits.php#L84-L110):

#### `isS3Configured()`
Checks if all required S3 credentials are present:
- AWS_ACCESS_KEY_ID
- AWS_SECRET_ACCESS_KEY
- AWS_DEFAULT_REGION
- AWS_BUCKET

#### `getStorageDisk()`
Automatically selects the appropriate storage disk:
- Returns SQLite disk if SQLite storage is enabled (priority)
- Returns 's3' if S3 is configured
- Returns the default disk otherwise (usually 'tenant')

---

### 2. Modified Upload Method

Updated the `upload()` method in [UtalityTraits.php](/src/app/Http/Traits/UtalityTraits.php#L1736-L1912):

**Key changes:**
- Automatically detects S3 configuration after checking for SQLite
- When uploading to S3, stores path with `s3::` prefix (e.g., `s3::tenant/uploads/file.jpg`)
- Generates proper S3 URLs for the `full_path` field
- Maintains backward compatibility with local storage

**Storage path format:**
```php
// SQLite storage
'path' => 'db:123/image.jpg'

// S3 storage
'path' => 's3::tenant/uploads/image.jpg'

// Local storage
'path' => 'tenant/uploads/image.jpg'
```

---

### 3. Updated File Serving Route

Modified the `/tenant/{file_path}` route in [web.php](/src/routes/web.php#L72-L121):

**New order of checks:**
1. **S3 files** (`s3::*`) - Redirects to S3 URL
2. **SQLite files** (`db:*`) - Serves from SQLite database
3. **Local files** - Serves from local storage
4. **404 fallback**

When a file with `s3::` prefix is requested, the route extracts the S3 path and redirects to the signed S3 URL.

---

## How It Works

### File Upload Flow

```mermaid
flowchart TD
    A[File Upload Request] --> B{SQLite Enabled?}
    B -->|Yes + Image/PDF| C[Store in SQLite]
    B -->|No| D{S3 Configured?}
    D -->|Yes| E[Upload to S3]
    D -->|No| F[Upload to Local Storage]
    
    C --> G[Return db:ID/filename]
    E --> H[Return s3::path]
    F --> I[Return local path]
```

### File Retrieval Flow

```mermaid
flowchart TD
    A[GET /tenant/file_path] --> B{Starts with s3::?}
    B -->|Yes| C[Extract S3 path]
    C --> D[Redirect to S3 URL]
    
    B -->|No| E{Starts with db:?}
    E -->|Yes| F[Query SQLite]
    F --> G[Return blob data]
    
    E -->|No| H{Exists in local storage?}
    H -->|Yes| I[Return local file]
    H -->|No| J[Return 404 image]
```

---

## Configuration

To enable S3 uploads, set these environment variables in `.env`:

```bash
AWS_ACCESS_KEY_ID=your_access_key
AWS_SECRET_ACCESS_KEY=your_secret_key
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=your-bucket-name
```

If any of these are missing or empty, the system automatically falls back to local storage.

---

## Testing Recommendations

### 1. S3 Upload Test
- Configure AWS credentials in `.env`
- Upload a product image via the UI
- Verify the image path in database starts with `s3::`
- Verify the image displays correctly (should load from S3)

### 2. Local Storage Fallback Test
- Remove or empty AWS credentials from `.env`
- Upload a product image
- Verify the image path does NOT start with `s3::`
- Verify the image displays correctly (should load from local storage)

### 3. SQLite Storage Test
- Set `USE_SQLITE_STORAGE=true`
- Upload an image
- Verify the image path starts with `db:`
- Verify S3 is NOT used even if configured

---

## Benefits

✅ **Automatic detection** - No code changes needed, just configure environment variables  
✅ **Backward compatible** - Existing local files continue to work  
✅ **SQLite priority** - SQLite storage takes precedence when enabled  
✅ **Clean separation** - S3, SQLite, and local files are clearly identified by their path prefix  
✅ **Easy migration** - Simply add AWS credentials to start using S3
