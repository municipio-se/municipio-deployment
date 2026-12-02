# Relay staging implementation notes

Status: investigation and rollout plan only. Relay has not been installed or
enabled, and the Kubernetes deployment was not available for inspection.

## Findings in this checkout

- `docker/Dockerfile` uses OpenLiteSpeed 1.9.4 and lsphp 8.3, with a pinned
  multi-architecture base image. The OLS layer documentation identifies Ubuntu
  26.04 and amd64/arm64 builds. Verify the actual deployed image and node
  architecture before choosing Relay artifacts.
- `docker/ols/scripts/install-extensions.sh` installs PHP extensions and
  discovers the lsphp configuration under `$LS_FD/$PHP_VERSION`. Web PHP
  configuration must be checked through OpenLiteSpeed, not just PHP CLI.
- Composer pins `wp-plugin/redis-cache` 3.0.2 and copies its drop-in during the
  build. The locally installed plugin and drop-in instead report 3.0.0; they
  match each other locally. Inspect the built and deployed copies separately.
- The local drop-in selects Relay only with `WP_REDIS_CLIENT=relay`; otherwise
  it selects PhpRedis when present, or Predis. Its Relay connector accepts a
  single TCP/TLS or Unix socket endpoint, but rejects the plugin's sharding and
  cluster configurations. Inspect the deployed configuration first.
- `WP_CONF_EXTRA_WP_REDIS_CLIENT=relay` is translated to the WordPress constant
  by `docker/wordpress/config/env.php`. Startup writes `WP_CONF_*` values to a
  file read by web PHP, rather than forwarding them in the lsphp environment.

## Work still required

1. Locate and inspect the staging and production manifests, image digests,
   node architectures, container memory limits, Valkey endpoint and version,
   authentication, rollout strategy, and the init container that flushes
   Valkey. Confirm that staging does not share its Valkey instance with
   production or other workloads. Do not copy production secrets into a test.
2. Select a pinned Relay release and the vendor artifact for each supported
   architecture and PHP ABI. Verify the artifact and runtime dependencies.
   Install and load it using the lsphp scan directories and test both image
   architectures. Set `relay.maxmemory = 0` by default so an image made
   available to production does not allocate a Relay cache. Keep the existing
   PHP client installed and do not select Relay by default.
3. In the actual staging manifest, retain its existing Valkey connection and
   set `WP_CONF_EXTRA_WP_REDIS_CLIENT=relay`. Merge these directives with any
   existing `PHP_INI_SETTINGS` value rather than replacing it:

   ```ini
   relay.maxmemory = 16M
   relay.eviction_policy = lru
   relay.environment = staging
   ```

   The existing startup script writes these directives into PHP's ini scan
   directory. Restart staging pods after changing the value. Confirm that
   container limits have room for the allocation, extension overhead and peak
   workload; Relay's shared memory is outside PHP's per-request memory limit.
   The current automatic lsphp sizing reserves 512 MiB for shared overhead and
   does not explicitly reserve Relay memory. Raising the container limit can
   also change its calculated worker count, so explicitly review worker sizing
   and effective headroom. Multiple PHP master processes or CLI invocations can
   allocate additional caches.
4. Build and test the image before applying a staging-only image reference and
   manifest change. Do not update the production deployment or its client
   setting. Inspect the actual web runtime through an isolated, access-controlled
   test endpoint: check `PHP_SAPI`, `extension_loaded('relay')`,
   `phpversion('relay')`, the effective ini values, and, after WordPress loads,
   the object-cache diagnostics/client and connection status. Remove the
   endpoint immediately afterwards. Never expose phpinfo or credentials.
5. On an isolated staging backend, test reads and writes across separate HTTP
   requests and pods, changes made by another client, deletes, cache flushes,
   concurrent updates, and behavior during and after a Valkey restart. Check
   logs and ensure stale values are not served following reconnect. Do not
   restart a shared backend until its consumers and impact are understood.

## Rollback and production

Record the staging deployment's original image digest, environment, client and
resource limits before the change. To roll back, restore the original client
setting (or remove the explicit setting if it was previously absent), set
`relay.maxmemory = 0` or restore the original PHP settings, and roll out the
previous image if necessary. Keep all existing Valkey connection settings and
the existing drop-in. Verify the original client and cache operations through
web requests. Changing clients does not itself require a cache flush.

After staging passes correctness and recovery tests, compare baseline and
Relay under the same warmed workload: Tideways request duration and Redis call
time, p50/p95/p99 latency, throughput, CPU, container and node memory, OOMs,
Valkey connections and operations, and Relay cache hit/eviction metrics where
available. Repeat with representative concurrency and record cold-cache effects.
For production, separately review the actual manifests, sizing, licensing,
rollout and rollback, then make an explicit production configuration change;
no production change is included here.

## FLUSHALL during pod startup

If the init container executes `FLUSHALL` against the shared Valkey instance,
each new pod clears every database on that instance, including keys belonging
to other clients. During a rolling deployment, existing pods can experience
repeated cold caches and increased database load as each new pod starts. Relay
local caches depend on server invalidation, so confirm that the installed Relay
and Valkey versions propagate a flush correctly to all pools and test this on
an isolated instance. The init container has not been inspected or changed.
