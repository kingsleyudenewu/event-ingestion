# Multi-Tenant Architecture Design

This document describes the architectural considerations for building a production-ready multi-tenant SaaS system for event ingestion.

---

## 1. Tenant Identification Strategies

### Recommended: API Key in Header (for IoT/device context)

```
Authorization: Bearer tenant_sk_acme_xxxxxxxxxxxx
X-Tenant-Key: acme
```

**Why this approach for IoT/device APIs:**
- Devices can be pre-configured with API keys
- Stateless authentication suits high-volume event ingestion
- Keys can be rotated per-tenant without affecting others
- Easy to rate-limit and monitor per-tenant

### Alternative Approaches by Use Case

| Strategy | Best For | Trade-offs |
|----------|----------|------------|
| Subdomain (`acme.app.com`) | B2B SaaS with web UI | DNS complexity, SSL per tenant |
| Path prefix (`/acme/api/events`) | Simple APIs | Routing complexity |
| JWT claims | User-facing apps | Token size, refresh handling |
| Request body (current) | Development/POC | Not secure for production |

### Production Implementation Example

```php
// Middleware: ResolvesTenant
public function handle(Request $request, Closure $next)
{
    $apiKey = $request->bearerToken();
    $tenant = TenantApiKey::findByKey($apiKey)?->tenant;

    if (!$tenant || !$tenant->is_active) {
        abort(401, 'Invalid or inactive tenant.');
    }

    // Bind tenant to container for the request lifecycle
    app()->instance(Tenant::class, $tenant);

    return $next($request);
}
```

---

## 2. Data Isolation Strategies

### Option A: Shared Database, Shared Schema (Current Implementation)

```
┌─────────────────────────────────────────┐
│              Single Database            │
├─────────────────────────────────────────┤
│  tenants    │  devices    │  events     │
│  ─────────  │  ─────────  │  ─────────  │
│  id         │  tenant_id  │  tenant_id  │
│  key        │  uid        │  event_uid  │
└─────────────────────────────────────────┘
```

**Pros:** Simple operations, easy joins, single migration path
**Cons:** Risk of cross-tenant data leaks, shared resource contention

**Safeguards required:**

1. **Global scopes on models:**
```php
class Event extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            if ($tenant = app(Tenant::class)) {
                $builder->where('tenant_id', $tenant->id);
            }
        });
    }
}
```

2. **Middleware to set tenant context** (never trust request body for tenant)

3. **Database-level row security** (PostgreSQL RLS) as defense-in-depth

---

### Option B: Shared Database, Separate Schemas (PostgreSQL)

```
┌─────────────────────────────────────────┐
│              Single Database            │
├─────────────────────────────────────────┤
│  schema: acme      │  schema: globex    │
│  ├── devices       │  ├── devices       │
│  └── events        │  └── events        │
└─────────────────────────────────────────┘
```

**Pros:** Stronger isolation, per-tenant backup/restore possible
**Cons:** Migration complexity, connection switching overhead

---

### Option C: Separate Databases (Enterprise)

```
┌──────────────┐  ┌──────────────┐  ┌──────────────┐
│  db_acme     │  │  db_globex   │  │  db_tenant_n │
│  ──────────  │  │  ──────────  │  │  ──────────  │
│  devices     │  │  devices     │  │  devices     │
│  events      │  │  events      │  │  events      │
└──────────────┘  └──────────────┘  └──────────────┘
```

**Pros:** Complete isolation, per-tenant scaling, compliance-friendly
**Cons:** Operational complexity, cross-tenant reporting difficult

---

## 3. Challenges & Edge Cases

### A. Background Jobs & Queues

**Problem:** Jobs dispatched without tenant context can leak data or fail silently.

```php
// WRONG: Job loses tenant context
ProcessEventJob::dispatch($event);

// CORRECT: Explicitly capture tenant
class ProcessEventJob implements ShouldQueue
{
    public function __construct(
        public Event $event,
        public int $tenantId  // Explicit tenant binding
    ) {}

    public function handle(): void
    {
        // Restore tenant context before processing
        $tenant = Tenant::findOrFail($this->tenantId);
        app()->instance(Tenant::class, $tenant);

        // Now safe to query with global scopes
    }
}
```

**Queue isolation options:**
- Separate queues per tenant: `QUEUE_NAME=tenant_{id}_events`
- Priority queues for high-value tenants
- Tenant-aware rate limiting on queue workers

---

### B. Caching

**Problem:** Cache keys without tenant prefix cause data leakage.

```php
// WRONG: Shared cache key
Cache::get('device_count'); // Returns wrong tenant's data!

// CORRECT: Tenant-prefixed keys
Cache::get("tenant:{$tenant->id}:device_count");

// Or use a tenant-aware cache wrapper
class TenantCache
{
    public function get(string $key): mixed
    {
        return Cache::get($this->prefixKey($key));
    }

    private function prefixKey(string $key): string
    {
        return "tenant:" . app(Tenant::class)->id . ":" . $key;
    }
}
```

---

### C. Cross-Tenant Reporting & Analytics

**Problem:** Admins need aggregate views; tenants need isolated views.

**Solution:** Separate read models

```
┌─────────────────────────────────────────────────────┐
│                   Write Path                         │
│  API → Validation → tenant-scoped tables            │
└─────────────────────────────────────────────────────┘
                        │
                        ▼
┌─────────────────────────────────────────────────────┐
│                   Read Path                          │
│  ┌─────────────────┐    ┌─────────────────────┐    │
│  │ Tenant Reports  │    │ Platform Analytics  │    │
│  │ (scoped views)  │    │ (aggregated, no PII)│    │
│  └─────────────────┘    └─────────────────────┘    │
└─────────────────────────────────────────────────────┘
```

---

### D. Data Access Mistakes (The Biggest Risk)

**Common vulnerabilities:**

1. **Forgetting global scope:**
```php
// DANGEROUS: Raw query bypasses scopes
DB::table('events')->where('type', 'location')->get();

// SAFE: Always use Eloquent with scopes
Event::where('type', 'location')->get();
```

2. **Eager loading without constraints:**
```php
// DANGEROUS: Could load other tenant's devices
$events = Event::with('device')->get();

// SAFE: Constrained eager loading
$events = Event::with(['device' => fn($q) =>
    $q->where('tenant_id', $tenant->id)
])->get();
```

3. **Mass assignment with tenant_id:**
```php
// DANGEROUS: User could override tenant_id in request
Event::create($request->all());

// SAFE: Explicitly set tenant
Event::create([
    ...$request->validated(),
    'tenant_id' => $tenant->id,
]);
```

**Mitigation strategies:**
- Code reviews focused on tenant isolation
- Automated tests that verify isolation
- Database triggers as last-resort guardrails
- Regular security audits

---

### E. Tenant Onboarding/Offboarding

**Onboarding:**
- Provision API keys
- Set up queue/cache namespaces
- Initialize tenant-specific config (rate limits, feature flags)

**Offboarding:**
- Soft-delete tenant (preserve for legal/audit)
- Revoke all API keys immediately
- Queue data export job
- Schedule hard delete after retention period

---

## 4. Recommended Production Architecture

```
                    ┌─────────────────────┐
                    │   Load Balancer     │
                    └──────────┬──────────┘
                               │
              ┌────────────────┼────────────────┐
              │                │                │
              ▼                ▼                ▼
       ┌────────────┐  ┌────────────┐  ┌────────────┐
       │ App Server │  │ App Server │  │ App Server │
       └─────┬──────┘  └─────┬──────┘  └─────┬──────┘
             │               │               │
             └───────────────┼───────────────┘
                             │
        ┌────────────────────┼────────────────────┐
        │                    │                    │
        ▼                    ▼                    ▼
 ┌─────────────┐     ┌─────────────┐     ┌─────────────┐
 │  PostgreSQL │     │    Redis    │     │  Queue      │
 │  (with RLS) │     │  (prefixed) │     │  (isolated) │
 └─────────────┘     └─────────────┘     └─────────────┘
```

### Key Decisions

1. **Start with shared schema + global scopes** (current implementation)
2. **Add PostgreSQL Row-Level Security** as defense-in-depth
3. **Tenant-aware middleware** sets context for entire request
4. **All jobs explicitly capture and restore tenant context**
5. **Cache keys always prefixed** with tenant ID
6. **Monitoring/alerting** for cross-tenant query patterns

This approach balances simplicity with safety, allowing you to scale to separate databases per tenant later if compliance or performance requires it.

---

## 5. Summary Table

| Concern | Current State | Production Recommendation |
|---------|---------------|---------------------------|
| Tenant ID | Request body | API key in header |
| Data isolation | `tenant_id` column | + Global scopes + RLS |
| Job context | Implicit via model | Explicit tenant ID parameter |
| Caching | Not implemented | Tenant-prefixed keys |
| Reporting | Single query path | Separate read models |
| Offboarding | Not implemented | Soft delete + scheduled purge |

---

## 6. Production Considerations

### Performance & Scalability

- **Database indexing**: Composite indexes on `(tenant_id, occurred_at)`, `(tenant_id, device_id)`, `(tenant_id, type)` for query performance
- **Connection pooling**: Use PgBouncer or similar to handle high connection counts
- **Read replicas**: Route read-heavy queries (listing, reporting) to replicas
- **Horizontal scaling**: Stateless app servers behind load balancer; partition large tenants to dedicated infrastructure
- **Query optimization**: Eager load relationships, avoid N+1 queries, use cursor pagination for large datasets
- **Async processing**: Offload heavy work to queues; batch inserts for high-volume ingestion

### Reliability & Error Handling

- **Circuit breakers**: Prevent cascade failures when downstream services (DB, cache, queue) are degraded
- **Retry with backoff**: Exponential backoff for transient failures in jobs and external calls
- **Dead letter queues**: Capture failed jobs for inspection and replay
- **Graceful degradation**: Return cached data or partial results when services are unavailable
- **Health checks**: `/health` endpoint checking DB, cache, and queue connectivity
- **Timeout configuration**: Set appropriate timeouts for DB queries, HTTP calls, and job execution

### Security & Access Control

- **API authentication**: Bearer tokens or API keys with scoped permissions per tenant
- **Rate limiting**: Per-tenant and per-endpoint throttling to prevent abuse
- **Input validation**: Strict validation on all inputs; sanitize JSON payloads
- **HTTPS only**: Enforce TLS for all API traffic
- **Audit logging**: Log all write operations with tenant, user, and timestamp
- **Secret management**: Store API keys hashed; use vault for sensitive config
- **CORS & CSP**: Proper headers if serving web clients

### Observability

- **Structured logging**: JSON logs with `tenant_id`, `request_id`, `event_uid` for traceability
- **Metrics**: Track request latency, error rates, queue depth, and DB query times per tenant
- **Distributed tracing**: Correlation IDs across API requests, jobs, and external calls (OpenTelemetry)
- **Alerting**: Thresholds for error spikes, queue backlogs, slow queries, and failed jobs
- **Dashboards**: Per-tenant usage metrics, system health, and SLA compliance
- **Log aggregation**: Centralized logging (ELK, Datadog, or similar) with tenant-based filtering

### Data Integrity

- **Database transactions**: Wrap related writes in transactions to ensure atomicity
- **Idempotency keys**: Already implemented via `(tenant_id, event_uid)` unique constraint
- **Foreign key constraints**: Enforce referential integrity at the database level
- **Soft deletes**: Preserve data for audit trails; hard delete after retention period
- **Backups**: Automated daily backups with point-in-time recovery capability
- **Data validation**: Schema validation for JSON payloads; reject malformed data early
- **Eventual consistency handling**: Design for job failures and retries without data corruption
