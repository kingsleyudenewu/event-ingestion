# Multi-Tenant Event Ingestion API

A SaaS-style event ingestion system built with Laravel 12. Designed for IoT devices and mobile apps to send event data with multi-tenant isolation and idempotency guarantees.

## Features

- Multi-tenant architecture with data isolation
- Idempotent event ingestion (duplicate requests handled gracefully)
- Background job processing for events
- RESTful API with validation
- Comprehensive test coverage

## Requirements

- PHP 8.2+
- Composer
- Node.js & npm (for frontend assets)
- SQLite (development) or MySQL/PostgreSQL (production)

## Local Setup

### Quick Setup

```bash
# Clone and install
composer setup
```

This runs migrations, generates app key, and builds assets.

### Manual Setup

```bash
# Install PHP dependencies
composer install

# Copy environment file
cp .env.example .env

# Generate application key
php artisan key:generate

# Run database migrations
php artisan migrate

# Install frontend dependencies and build
npm install
npm run build
```

### Create a Test Tenant

```bash
php artisan tinker
>>> App\Models\Tenant::create(['key' => 'acme', 'name' => 'Acme Corp'])
```

## Running the Application

### Development Server

```bash
# Start all services (server, queue, logs, vite)
composer dev
```

Or run individually:

```bash
# Start the server
php artisan serve

# Start queue worker (in separate terminal)
php artisan queue:listen
```

The API will be available at `http://localhost:8000`

## Running Tests

```bash
# Run all tests
php artisan test

# Or using composer
composer test
```

## API Endpoints

### POST /api/v1/events

Ingest a new event. Idempotent - duplicate `event_uid` per tenant returns success.

**Request:**
```json
{
  "tenant_key": "acme",
  "device_uid": "DEV-001",
  "event_uid": "evt_000001",
  "type": "location",
  "occurred_at": "2026-01-28T08:12:11Z",
  "payload": {
    "lat": 48.1486,
    "lng": 17.1077,
    "accuracy": 12
  }
}
```

**Response (201 Created):**
```json
{
  "success": true,
  "message": "Event stored successfully.",
  "data": {
    "event_id": 1,
    "event_uid": "evt_000001",
    "is_new": true
  }
}
```

**Response (200 OK - Duplicate):**
```json
{
  "success": true,
  "message": "Event already exists (idempotent).",
  "data": {
    "event_id": 1,
    "event_uid": "evt_000001",
    "is_new": false
  }
}
```

### GET /api/v1/events

List events with optional filters and pagination.

**Query Parameters:**
| Parameter | Required | Description |
|-----------|----------|-------------|
| `tenant_key` | Yes | Tenant identifier |
| `device_uid` | No | Filter by device |
| `type` | No | Filter by event type |
| `page` | No | Page number (default: 1) |

**Example:**
```bash
curl "http://localhost:8000/api/v1/events?tenant_key=acme&type=location"
```

**Response:**
```json
{
  "success": true,
  "data": {
    "current_page": 1,
    "data": [
      {
        "id": 1,
        "event_uid": "evt_000001",
        "type": "location",
        "occurred_at": "2026-01-28T08:12:11.000000Z",
        "payload": {"lat": 48.1486, "lng": 17.1077, "accuracy": 12}
      }
    ],
    "per_page": 15,
    "total": 1
  }
}
```

## Example Usage

```bash
# Create an event
curl -X POST http://localhost:8000/api/v1/events \
  -H "Content-Type: application/json" \
  -d '{
    "tenant_key": "acme",
    "device_uid": "DEV-001",
    "event_uid": "evt_000001",
    "type": "location",
    "occurred_at": "2026-01-28T08:12:11Z",
    "payload": {"lat": 48.1486, "lng": 17.1077, "accuracy": 12}
  }'

# List events
curl "http://localhost:8000/api/v1/events?tenant_key=acme"

# Filter by device
curl "http://localhost:8000/api/v1/events?tenant_key=acme&device_uid=DEV-001"

# Filter by type
curl "http://localhost:8000/api/v1/events?tenant_key=acme&type=location"
```

## Project Structure

```
app/
├── DTOs/                    # Data Transfer Objects
│   └── EventIngestionResult.php
├── Http/
│   ├── Controllers/Api/     # API Controllers
│   │   └── EventController.php
│   └── Requests/            # Form Requests
│       ├── ListEventsRequest.php
│       └── StoreEventRequest.php
├── Jobs/                    # Background Jobs
│   └── ProcessEventJob.php
├── Models/                  # Eloquent Models
│   ├── Device.php
│   ├── Event.php
│   └── Tenant.php
└── Services/                # Business Logic
    └── EventIngestionService.php

docs/
└── MULTI_TENANT_DESIGN.md   # Architecture documentation
```

## Documentation

- [Multi-Tenant Design](docs/MULTI_TENANT_DESIGN.md) - Architecture decisions, data isolation, and production considerations

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
