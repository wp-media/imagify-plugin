# MCP Module — Model Context Protocol Foundation

## Overview

The `Imagify\MCP` module integrates Imagify with the WordPress MCP (Model Context Protocol) adapter, provided by the standalone [MCP Adapter plugin](https://wordpress.org/plugins/mcp-adapter/). It exposes an MCP server endpoint that AI agents can use to discover and invoke Imagify abilities.

The adapter's three built-in tools (`discover-abilities`, `get-ability-info`, `execute-ability`) are always present. Concrete Imagify abilities are defined under `classes/Abilities/`.

## Requirements

- PHP >= 7.4
- WordPress >= 6.9 (Abilities API). On WP < 6.9 the module boots but all callbacks no-op silently.
- The MCP Adapter plugin (WordPress.org) installed and active. Imagify does not bundle the adapter; without it, Imagify abilities are not served over MCP (they remain registered in the core Abilities API). Existing MCP users are pointed to it by a [migration notice](#migration-notice).

## Boot flow

The MCP Adapter plugin boots itself; Imagify never calls `McpAdapter::instance()`. Imagify's subscribers (attached on `plugins_loaded` via `EventManager`) are always listening before the adapter fires `mcp_adapter_init` / `wp_abilities_api_*` actions from `rest_api_init` (priority 15).

The only boot step left in `imagify_init()` (`inc/main.php`, run on `plugins_loaded`, **after** `$plugin->init($providers)`) is the OAuth layer, guarded by:

```php
class_exists( 'WP\MCP\Core\McpAdapter' )
&& class_exists( \WPMedia\MCP\OAuth\Bootstrap::class )
&& function_exists( 'wp_register_ability' )
&& function_exists( 'wp_get_ability' )
&& function_exists( 'wp_get_abilities' )
&& function_exists( 'wp_register_ability_category' )
```

The adapter class is checked by string, so any loaded MCP Adapter satisfies it, whichever plugin provides it, and no adapter symbol is referenced by Imagify.

## REST endpoint

| Key | Value |
|-----|-------|
| Path | `/wp-json/mcp/mcp-adapter-default-server` |
| Method | GET / POST (JSON-RPC) |
| Registered by | MCP Adapter plugin, `DefaultServerFactory::create()` on `mcp_adapter_init` |

The endpoint returns HTTP 200 with the adapter's default three-tool set plus all registered Imagify abilities.

## OAuth (Claude Desktop / MCP clients)

Imagify bundles the shared `wp-media/mcp-oauth` library (`^2.0`) to expose an OAuth 2.1 + PKCE authenticated MCP server for clients such as Claude Desktop. Imagify contains **no custom OAuth code** — the library owns the entire flow (authorize / consent / token / revoke endpoints, `.well-known` discovery documents, and the isolated server registration).

The library is booted in `imagify_init()` in `inc/main.php`, with the guard described in [Boot flow](#boot-flow). The library wires nothing when no MCP Adapter is loaded:

```php
\WPMedia\MCP\OAuth\Bootstrap::instance();
```

The server is enabled by default from `wp-media/mcp-oauth` v1.0.2 onward, so no `wpmedia_mcp_oauth_server_enabled` filter is needed. It can still be disabled by filtering that value to `false`.

| Key | Value |
|-----|-------|
| OAuth server path | `/wp-json/mcp/mcp-oauth-server` |
| Discovery | `/.well-known/oauth-authorization-server`, `/.well-known/oauth-protected-resource` |
| Tools exposed | `mcp-adapter/discover-abilities`, `mcp-adapter/get-ability-info`, `mcp-adapter/execute-ability` |
| Auth | OAuth 2.1 + PKCE, JWT bearer tokens |

The OAuth server's fixed tool list is only the three generic mcp-adapter tools, but `discover-abilities` and `execute-ability` read from the **global** WordPress Abilities registry (`wp_get_abilities()` / `wp_get_ability()`), not a fixed category — so all `imagify/*` abilities registered by `AbilitiesSubscriber` are fully discoverable and callable through the OAuth server, with no extra wiring needed. `ConfigSubscriber`'s `mcp_adapter_default_server_config` filter is unaffected — it only customizes the unauthenticated default server, not the OAuth server created by the library.

## Classes

| Class | Responsibility |
|-------|----------------|
| `Imagify\Abilities\AbilitiesInterface` | Contract every Imagify MCP ability must implement. |
| `Imagify\Abilities\AbstractAbility` | Base class for abilities; provides `check_permissions()`, `has_site_manage_permission()`, `is_site_only_caller()`, `fire_executed()`, and `guard_credit_confirmation()` (see [Credit confirmation flow](#credit-confirmation-flow)). |
| `Imagify\Abilities\CreditConsumingAbilityInterface` | Contract for abilities that spend Imagify quota (`get_impact_estimate()`); opts an ability into `guard_credit_confirmation()`. Implemented by `OptimizeMedia`, `BulkOptimize`, `GenerateMissingNextgen`. |
| `Imagify\Abilities\BulkOptimize` | MCP ability: schedule a bulk image optimization run (`imagify/bulk-optimize`). |
| `Imagify\Abilities\GenerateMissingNextgen` | MCP ability: queue generation of missing next-gen (WebP/AVIF) versions (`imagify/generate-missing-nextgen`). |
| `Imagify\Abilities\GetAccount` | Ability `imagify/get-account` — returns account quota, plan details, and API key validity. |
| `Imagify\Abilities\GetMediaStatus` | Ability `imagify/get-media-status` — returns optimization status and metrics for a media attachment. |
| `Imagify\Abilities\GetNextgenCoverage` | Ability `imagify/get-nextgen-coverage` — returns the count of optimized images missing a next-gen version and, for `manage` holders, the configured format. |
| `Imagify\Abilities\GetSettings` | Ability `imagify/get-settings` — returns all Imagify configuration options (redacting `api_key` and `version`). |
| `Imagify\Abilities\GetStats` | Ability `imagify/get-stats` — returns optimization statistics for WP media and custom folders. |
| `Imagify\Abilities\OptimizeMedia` | Ability `imagify/optimize-media` — optimizes a WP media attachment on demand. |
| `Imagify\Abilities\RestoreMedia` | MCP ability: restore an optimized media to its original state via backup (`imagify/restore-media`). |
| `Imagify\Abilities\UpdateSettings` | MCP ability: updates one or more Imagify configuration settings. |
| `Imagify\MCP\ConfigSubscriber` | Customizes the MCP server name and description via `mcp_adapter_default_server_config`. |
| `Imagify\MCP\AbilitiesSubscriber` | Registers the `imagify` ability category and all injected abilities. |
| `Imagify\MCP\AdapterNotice` | Prints the [migration notice](#migration-notice) on `admin_notices` and `network_admin_notices`. |
| `Imagify\MCP\ServiceProvider` | DI wiring — registered in `config/providers.php`. |

## AbilitiesInterface contract

```php
namespace Imagify\Abilities;

interface AbilitiesInterface {
    public function register(): void;
    public function check_permissions( $input = null ): bool;
    public function execute();
}
```

- `register()` — calls `wp_register_ability()` (guarded by `function_exists`) wiring `execute_callback` and `permission_callback`.
- `check_permissions( $input = null )` — checks capabilities through `imagify_get_context( ... )->current_user_can( ... )`, so the `imagify_capacity`, `imagify_current_user_can` and `imagify_user_can` filters and the multisite rules apply (see [Multisite](#multisite)). The WP Abilities API passes the call's input, so the check can depend on what the input targets.
- `execute()` — returns the tool-result value (array, string, or any MCP-compatible type).

## Registered abilities

### Identifying a media

`imagify/optimize-media`, `imagify/restore-media` and `imagify/get-media-status` accept three
interchangeable identifiers, so a caller that only knows the file name or the URL of an image does
not have to look its attachment ID up first. None of the three is required on its own — exactly one
must be supplied (hence `no*` in the input tables):

| Input | Resolution |
|-------|------------|
| `media_id` | Used as-is. |
| `media_url` | `attachment_url_to_postid()`. Next-gen and thumbnail URLs (`hero-300x200.jpg.webp`) fall back to a file-name lookup on the original. |
| `media_filename` | Exact, case-insensitive match on the base name of the `_wp_attached_file` meta. A full relative path (`2026/08/hero.jpg`) is accepted too. |

`media_id` wins over `media_url`, which wins over `media_filename`. A `media_id` of `0` or less is
treated as absent, so the next identifier is tried.

Errors are explicit and actionable rather than best-effort:

| Error code | When |
|------------|------|
| `imagify_missing_media_identifier` | None of the three inputs was usable. |
| `imagify_media_not_found` | The URL or file name matches nothing in the library. |
| `imagify_ambiguous_media_filename` | Several attachments share the file name. The message lists the matching IDs so the caller can retry with `media_id`. |

Resolution lives in `Imagify\Abilities\MediaResolver::resolve_id()`, which returns an attachment ID
or a `WP_Error`. Each ability turns that `WP_Error` into its own `status: "error"` output shape.

### Credit confirmation flow

`imagify/optimize-media`, `imagify/bulk-optimize`, and `imagify/generate-missing-nextgen` consume
Imagify quota, so each one is gated by `Imagify\Abilities\AbstractAbility::guard_credit_confirmation()`
before its real side effect runs. Because MCP tool calls are made by an AI agent rather than a human
clicking a confirm dialog, the "explicit confirmation" requirement is implemented as a two-call
protocol instead of a client-side dialog:

1. **Preview call** — call the ability without `confirm` (or with `confirm: false`). The guard never
   invokes the ability's real logic; it returns a `confirmation_required` response describing the
   impact (unit, count, and — for `bulk-optimize`/`generate-missing-nextgen` — the total) and the
   current quota remaining.
2. **Confirmed call** — resend the same call with `confirm: true`. The guard re-checks the API key and
   quota (they may have changed since the preview) and, if both are still fine, invokes the ability's
   real logic and returns its normal result.

The guard runs this exact 4-step sequence on every call, confirmed or not:

1. `Imagify_Requirements::is_api_key_valid()` — if false, returns `status: invalid_api_key` and stops.
2. `Imagify_Requirements::is_over_quota()` — if true, returns `status: insufficient_quota` and stops.
3. `$args['confirm'] === true` (strict boolean check; `"true"` as a string does not count) — if not
   true, returns `status: confirmation_required` and stops.
4. Otherwise, runs the ability's real logic and returns its result unchanged.

A confirmed call is **never** allowed to skip the quota re-check — only the confirmation step is
skipped. This closes the race where quota is exhausted between the preview and the confirmed call.

**`confirmation_required` response shape:**

| Field | Type | Description |
|-------|------|-------------|
| `status` | `"confirmation_required"` | |
| `message` | string | Human-readable summary of what will happen and how much quota remains. |
| `impact` | object | `{ unit, count }` for `optimize-media`; `{ unit, count, total }` for `bulk-optimize` / `generate-missing-nextgen`. |
| `quota_remaining` | number | Percentage of quota still available. |
| `confirm_with` | object | `{ "confirm": true }` — tells the caller exactly which argument to resend. |

**`insufficient_quota` response shape:**

| Field | Type | Description |
|-------|------|-------------|
| `status` | `"insufficient_quota"` | |
| `message` | string | Human-readable explanation that quota is exhausted. |
| `next_date_update` | string | ISO date of the next quota reset, or `""` if unknown. |
| `upgrade_url` | string | Link to the Imagify subscription/upgrade page. |

**`invalid_api_key` response shape:**

| Field | Type | Description |
|-------|------|-------------|
| `status` | `"invalid_api_key"` | |
| `message` | string | Human-readable explanation that the API key is invalid or missing. |

Every credit-consuming ability's `input_schema` includes a `confirm` boolean property (default
`false`, not in `required`) and every credit-consuming ability's `output_schema` `status` enum
includes `confirmation_required`, `insufficient_quota`, and `invalid_api_key` alongside its normal
success/error values.

### `imagify/bulk-optimize`

**Class:** `Imagify\Abilities\BulkOptimize`  
**Capability required:** the Imagify `manage` capability or, on a network-activated install, `manage-site` (`manage_options` on the current site), plus `bulk-optimize` in the requested `context` (`manage_network_options` for `custom-folders` on multisite, so a site admin of a network-activated install can run `wp` only)  
**Exposed via REST:** yes (`show_in_rest: true`)  
**MCP discoverable:** yes (`mcp.public: true`)

Schedules a bulk image optimization run for the WordPress media library or custom folders. The operation is asynchronous — the ability returns immediately after dispatching via Action Scheduler / WP-Cron.

**Input schema:**

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `context` | string | yes | `"wp"` for the WordPress media library or `"custom-folders"` for custom folder sources. Enum: `["wp", "custom-folders"]`. |
| `optimization_level` | integer (0–2) | no | Overrides the global setting. 0 = normal, 1 = aggressive, 2 = ultra. |
| `confirm` | boolean | no | Set to `true` to execute after reviewing the credit-consumption preview returned by a prior call without this flag. Defaults to `false`. See [Credit confirmation flow](#credit-confirmation-flow). |

**Output schema:**

| Field | Type | Description |
|-------|------|-------------|
| `status` | `"scheduled"` \| `"error"` \| `"confirmation_required"` \| `"insufficient_quota"` \| `"invalid_api_key"` | Result status. |
| `context` | string | The requested optimization context, echoed back. Present only on `scheduled`/`error`. |
| `error_message` | string \| null | Human-readable error on failure, null on success. Present only on `scheduled`/`error`. |

`get_impact_estimate()`'s `count`/`total` figures come from cheap COUNT-only queries per context:
`imagify_count_unoptimized_attachments()` / `imagify_count_attachments()` for `"wp"`,
`Imagify_Files_Stats::count_unoptimized_files()` / `count_files()` for `"custom-folders"`. Any
context other than `"custom-folders"` (including an unrecognized value or a missing `context` key)
is normalized to `"wp"` before the counts and translatable `impact.label` are computed, so the
label always matches the branch the counts came from.

### `imagify/generate-missing-nextgen`

**Class:** `Imagify\Abilities\GenerateMissingNextgen`  
**Capability required:** the Imagify `manage` capability or, on a network-activated install, `manage-site` (`manage_options` on the current site), plus `bulk-optimize` in every context the generation runs on (`manage_network_options` for custom folders on multisite; a site admin's run covers the media library only)  
**Exposed via REST:** yes (`show_in_rest: true`)  
**MCP discoverable:** yes (`mcp.public: true`)

Queues generation of missing next-gen (WebP/AVIF) versions for all optimized media by delegating to `Bulk::run_generate_nextgen()`. Runs asynchronously via Action Scheduler.

`status=scheduled` is returned both when jobs were enqueued (`queued_count > 0`) and when there is nothing to generate (`queued_count=0`). The latter is a successful no-op, not an error.

**Input schema:**

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `confirm` | boolean | no | Set to `true` to execute after reviewing the credit-consumption preview returned by a prior call without this flag. Defaults to `false`. See [Credit confirmation flow](#credit-confirmation-flow). |

**Output schema:**

| Field | Type | Description |
|-------|------|-------------|
| `status` | `"scheduled"` \| `"error"` \| `"confirmation_required"` \| `"insufficient_quota"` \| `"invalid_api_key"` | Result status. |
| `queued_count` | integer | Number of images queued for next-gen generation. Present only on `scheduled`/`error`. |
| `error_message` | string \| null | Human-readable error on failure, null on success. Present only on `scheduled`/`error`. |

When the run includes custom folders, `get_impact_estimate()`'s `count` comes from the live `Imagify\Stats\OptimizedMediaWithoutNextGen` stat service (`get_stat()`, injected via DI, not the 2-day cached `get_cached_stat()`, since a stale count could exceed `total` and mislead the credit-spend decision), and `total` sums `imagify_count_optimized_attachments() + Imagify_Files_Stats::count_optimized_files()`. When it does not (a network-activated install outside the network admin), both only cover the run's contexts: `count` sums `has_optimized_media_without_nextgen()` of each context in `Bulk::get_contexts()`, and `total` leaves custom folders out, so network-wide files are never revealed. `count` is clamped to `total` as a defensive safeguard.

### `imagify/optimize-media`

Registered by `Imagify\Abilities\OptimizeMedia`. Optimizes a specific WordPress media library attachment on demand.

| Key | Value |
|-----|-------|
| Slug | `imagify/optimize-media` |
| Class | `Imagify\Abilities\OptimizeMedia` |
| Permission | the Imagify `manage` capability or, on a network-activated install, `manage-site` (`manage_options` on the current site) |
| Annotations | `readonly: false`, `destructive: true`, `idempotent: false` |
| MCP public | `true` |

Delegates to `Imagify\Optimization\Process\WP::optimize()` for first-time optimization or `::reoptimize()` when the media has already been processed. Because both methods queue asynchronous background jobs, the `optimized_size` and `savings_percent` fields reflect data already stored in post meta at the time of the call. Clients should poll `imagify/get-media-status` to track the final result.

**Input schema:**

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `media_id` | integer | no* | WordPress attachment ID. |
| `media_filename` | string | no* | File name of the media, for example `hero-banner.jpg`. |
| `media_url` | string | no* | Absolute URL of the media. |
| `optimization_level` | integer (0–2) | no | Overrides the global setting. 0 = normal, 1 = aggressive, 2 = ultra. |
| `confirm` | boolean | no | Set to `true` to execute after reviewing the credit-consumption preview returned by a prior call without this flag. Defaults to `false`. See [Credit confirmation flow](#credit-confirmation-flow). |

**Output schema:**

| Field | Type | Description |
|-------|------|-------------|
| `status` | `"success"` \| `"error"` \| `"confirmation_required"` \| `"insufficient_quota"` \| `"invalid_api_key"` | Result status. |
| `original_size` | integer \| null | File size in bytes before optimization, or null on error. Present only on `success`/`error`. |
| `optimized_size` | integer \| null | File size in bytes after optimization (may be null if the background job is not yet complete). Present only on `success`/`error`. |
| `savings_percent` | float \| null | Percentage savings, or null on error or when sizes are unavailable. Present only on `success`/`error`. |
| `error_message` | string \| null | Human-readable error on failure, null on success. Present only on `success`/`error`. |

`get_impact_estimate()` always returns `{ unit: "image", count: 1, label: "this media" }` — optimizing
a single media always costs exactly one unit, so `impact.total` is omitted from the
`confirmation_required` response for this ability.

### `imagify/restore-media`

**Class:** `Imagify\Abilities\RestoreMedia`  
**Capability required:** the Imagify `manage` capability or, on a network-activated install, `manage-site` (`manage_options` on the current site), plus `manual-restore` on the resolved media (`edit_post` for a library attachment, `manage_network_options` for a custom-folder file on multisite). A caller holding only `manage-site` never reaches the custom-folders table: a custom-folder file ID gets the same `Invalid media.` error as an unknown ID  
**Exposed via REST:** yes (`show_in_rest: true`)  
**MCP discoverable:** yes (`mcp.public: true`)

Restores an optimized media to its original state using the stored backup file. Requires that backup was enabled (`backup: 1` in settings) at the time of optimization.

An ID that is neither an attachment nor a known custom-folder file (no row in the custom-folders table) returns the `Invalid media.` error for every caller, instead of a permission error or a "not optimized" error.

**Input schema:**

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `media_id` | integer | no* | WordPress attachment ID to restore. |
| `media_filename` | string | no* | File name of the media, for example `hero-banner.jpg`. |
| `media_url` | string | no* | Absolute URL of the media. |

**Output schema:**

| Field | Type | Description |
|-------|------|-------------|
| `status` | `"success"` \| `"error"` | Result status. |
| `restored_size` | integer \| null | Restored original file size in bytes, or null on error. |
| `error_message` | string \| null | Human-readable error on failure, null on success. |

## Multisite

Every ability checks the Imagify `manage` capability in the `wp` context: `manage_options` on a single site or when Imagify is activated per site, `manage_network_options` when Imagify is network-activated. Abilities that only touch the current site's own media also accept the `manage-site` describer, which resolves to `manage_options` on the current site when Imagify is network-activated and to exactly what `manage` resolves to everywhere else. A site admin of a network-activated install therefore keeps those abilities; abilities that read or change network-wide data stay reserved to super admins.

Decision (#1322): site admins regain the per-site abilities on network-activated installs; `bulk-optimize` for `custom-folders` stays network-only, because the custom-folders table is network-wide.

| Ability | Scope | Single site: admin | Per-site activation: site admin | Network-activated: super admin | Network-activated: site admin |
|---------|-------|--------------------|---------------------------------|--------------------------------|-------------------------------|
| `imagify/bulk-optimize` (`wp`) | per site | allowed | allowed | allowed | allowed |
| `imagify/bulk-optimize` (`custom-folders`) | network-wide | allowed | denied (`manage_network_options` on any multisite) | allowed | denied |
| `imagify/generate-missing-nextgen` | per site, plus custom folders when the run includes them | allowed | allowed: the run covers the media library only (custom folders need `manage_network_options`) | allowed | allowed: the run covers the media library only |
| `imagify/optimize-media` | per site | allowed | allowed | allowed | allowed |
| `imagify/restore-media` (attachment) | per site | allowed | allowed | allowed | allowed |
| `imagify/restore-media` (custom-folder file) | network-wide | allowed | denied | allowed | `Invalid media.` error (same as an unknown ID) |
| `imagify/get-media-status` | per site | allowed | allowed | allowed | allowed |
| `imagify/get-nextgen-coverage` | network-wide, per site for a site admin of a network-activated install | allowed | allowed | allowed | allowed: media library count only, no `nextgen_format` |
| `imagify/get-stats` | network-wide | allowed | allowed | allowed | denied |
| `imagify/get-account` | network-wide | allowed | allowed | allowed | denied |
| `imagify/get-settings` | network-wide | allowed | allowed | allowed | denied |
| `imagify/update-settings` | network-wide | allowed | allowed | allowed | denied |

"Allowed" means a user with the administrator role (or a super admin where stated). Editors and subscribers are denied everywhere. On per-site activation `manage-site` resolves to `manage_options`, the same as `manage`.

### The `manage-site` describer

- `Imagify\Context\WP::get_capacity( 'manage-site' )` returns `manage_options` when Imagify is network-activated and `manage` resolves to `manage_network_options`; otherwise it returns what `manage` resolves to. If a site customizes `manage` through `imagify_capacity` to another capability, `manage-site` follows that value. A filter that returns `manage_network_options` for `manage` cannot be told apart from the default, so it does not keep site admins out.
- To keep the per-site abilities super-admin only on a network-activated install, filter `imagify_capacity` for the `manage-site` describer. That filter runs last, so its value is the one checked:

  ```php
  add_filter( 'imagify_capacity', function ( $capacity, $describer ) {
  	return 'manage-site' === $describer ? 'manage_network_options' : $capacity;
  }, 10, 2 );
  ```
- `Context\CustomFolders` maps `manage-site` like `manage` (`manage_network_options` on a network-activated install), so it never grants a site admin more than `manage` does there.
- The `imagify_capacity`, `imagify_current_user_can` and `imagify_user_can` filters all run for `manage-site`. For the two user-can filters, `AbstractContext::user_can()` runs them a second time with the `manage` describer as a deny-only pass: a filter written for `manage` can deny `manage-site` but never grant it. For one `manage-site` check in the `wp` context, each of these filters can therefore fire twice (`imagify_capacity` twice for `manage`, plus once for `manage-site`). An ability that checks `manage` first and then `manage-site` runs each up to three times. Filters must be idempotent.
- `imagify_mcp_permission_denied` still reports the required capability `manage`.

### Account details for site-only callers

A caller holding `manage-site` without `manage` shares the account quota but does not see account details: `insufficient_quota` responses omit `next_date_update` and `upgrade_url`, and `confirmation_required` responses omit `quota_remaining`. The status codes and messages are unchanged, and no output schema requires those keys.

## Hooks

### Filter: `mcp_adapter_default_server_config`

Subscribed by `ConfigSubscriber::customize_mcp_server()`. Sets `server_name` and `server_description`. All other keys (`server_id`, `server_route`, `tools`) are preserved.

| Param | Type | Description |
|-------|------|-------------|
| `$config` | `array` | Default server configuration from the adapter. |

Returns the modified `$config` array.

### Action: `wp_abilities_api_categories_init`

Subscribed by `AbilitiesSubscriber::register_categories()`. Registers the `imagify` ability category with label `Imagify` and a description string. No-ops on WP < 6.9.

### Action: `wp_abilities_api_init`

Subscribed by `AbilitiesSubscriber::register_abilities()`. Loops over injected `AbilitiesInterface` instances calling `->register()`. No-ops on WP < 6.9.

## Abilities

### `imagify/update-settings`

Registered by `Imagify\Abilities\UpdateSettings`. Accepts a partial settings object and updates only the supplied keys.

| Key | Value |
|-----|-------|
| Slug | `imagify/update-settings` |
| Class | `Imagify\Abilities\UpdateSettings` |
| Permission | the Imagify `manage` capability (`manage_options`, or `manage_network_options` when Imagify is network-activated) |
| Annotations | `readonly: false`, `destructive: false`, `idempotent: true` |
| MCP public | `true` |

**Input:** a partial associative array of Imagify setting key-value pairs. Only supplied keys are changed; others remain unchanged.

**Output on success:**
```json
{
  "updated":  ["<key>", ...],
  "settings": { "<key>": "<value>", ... }
}
```
`updated` lists only the keys whose value actually changed. `settings` contains the full post-update settings (excluding `api_key` and `version`).

**Error codes:**
- `imagify_unknown_setting` — a supplied key is not a recognized Imagify setting.
- `imagify_invalid_value` — a supplied value fails the constrained-field validation (`optimization_level`, `optimization_format`, `display_nextgen_method`, `display_webp_method`).
- `imagify_api_key_immutable` — the `api_key` key was supplied while `IMAGIFY_API_KEY` constant is defined.

**Constrained fields:**
- `optimization_level`: integer `0`, `1`, or `2`
- `optimization_format`: `"off"`, `"webp"`, or `"avif"`
- `display_nextgen_method` / `display_webp_method`: `"picture"` or `"rewrite"`

All other keys pass through to `Imagify_Options::set()`, which fires the `sanitize_option_<name>` WP filter for a final sanitization pass.

### `imagify/get-account`

Registered by `Imagify\Abilities\GetAccount`. Returns the current Imagify account status, quota consumption, plan details, and whether the configured API key is valid.

| Key | Value |
|-----|-------|
| Slug | `imagify/get-account` |
| Class | `Imagify\Abilities\GetAccount` |
| Permission | the Imagify `manage` capability (`manage_options`, or `manage_network_options` when Imagify is network-activated) |
| Annotations | `readonly: true`, `destructive: false`, `idempotent: true` |
| MCP public | `true` |

No input parameters.

**Output schema:**

| Field | Type | Description |
|-------|------|-------------|
| `plan_label` | string | Human-readable plan name (e.g. "Free", "Basic"). Empty string when the API key is invalid. |
| `quota` | string \| number | Total monthly quota for the plan. |
| `consumed_current_month_quota` | string \| number | Quota consumed in the current billing month. |
| `extra_quota` | string \| number | Extra (paid) quota purchased above the plan limit. |
| `extra_quota_consumed` | string \| number | Extra quota already consumed this month. |
| `next_date_update` | string | ISO date of the next quota reset. Empty string when the API key is invalid. |
| `is_api_key_valid` | boolean | `true` when the configured API key is valid; `false` otherwise. |

When `is_api_key_valid` is `false`, all numeric quota fields return `0` and string fields return `""`.

### `imagify/get-media-status`

Registered by `Imagify\Abilities\GetMediaStatus`. Returns the optimization status and key metrics for a given WordPress media library attachment.

| Key | Value |
|-----|-------|
| Slug | `imagify/get-media-status` |
| Class | `Imagify\Abilities\GetMediaStatus` |
| Permission | the Imagify `manage` capability or, on a network-activated install, `manage-site` (`manage_options` on the current site) |
| Annotations | `readonly: true`, `destructive: false`, `idempotent: true` |
| MCP public | `true` |

**Input schema:**

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `media_id` | integer | no* | WordPress attachment ID. |
| `media_filename` | string | no* | File name of the media, for example `hero-banner.jpg`. |
| `media_url` | string | no* | Absolute URL of the media. |

**Output schema:**

| Field | Type | Description |
|-------|------|-------------|
| `status` | `"success"` \| `"error"` \| `"unoptimized"` | Optimization status. `"success"` covers both optimized and already-optimized states; `"unoptimized"` means no optimization data exists yet. |
| `optimization_level` | integer \| null | 0 = lossless, 1 = aggressive, 2 = ultra. `null` when not yet optimized. |
| `original_size` | integer | File size in bytes before optimization (reads from filesystem when no optimization data exists). |
| `optimized_size` | integer | File size in bytes after optimization. `0` when not yet optimized. |
| `webp_available` | boolean | `true` when a WebP version of the full-size image has been generated. |
| `avif_available` | boolean | `true` when an AVIF version of the full-size image has been generated. |
| `error_message` | string \| null | Human-readable error message when `status` is `"error"`. `null` otherwise. |

**Error behaviour:** If no identifier resolves to an attachment, returns `status: "error"` with a descriptive `error_message`. See [Identifying a media](#identifying-a-media).

### `imagify/get-nextgen-coverage`

Registered by `Imagify\Abilities\GetNextgenCoverage`. Returns the number of optimized images that are missing a next-gen (WebP/AVIF) version, and, for a `manage` holder, the next-gen format currently configured in Imagify settings.

| Key | Value |
|-----|-------|
| Slug | `imagify/get-nextgen-coverage` |
| Class | `Imagify\Abilities\GetNextgenCoverage` |
| Permission | the Imagify `manage` capability or, on a network-activated install, `manage-site` (`manage_options` on the current site) |
| Annotations | `readonly: true`, `destructive: false`, `idempotent: true` |
| MCP public | `true` |

No input parameters. For a `manage` holder, the count is served from a cached stat (not a live query) covering every context.

A caller holding `manage-site` without `manage` gets a live count of the current site's media library only (no custom folders, which are network-wide), and no `nextgen_format`, which is a network-wide setting. This is the media library figure `imagify/generate-missing-nextgen` uses for the same caller.

**Output schema:**

| Field | Type | Description |
|-------|------|-------------|
| `missing_nextgen_count` | integer | Number of optimized media items that do not have a next-gen version. |
| `nextgen_format` | string | The currently configured next-gen format (`"off"`, `"webp"`, or `"avif"`). Omitted for a caller holding only `manage-site`. |

### `imagify/get-settings`

Registered by `Imagify\Abilities\GetSettings`. Returns all Imagify configuration options and their current values.

| Key | Value |
|-----|-------|
| Slug | `imagify/get-settings` |
| Class | `Imagify\Abilities\GetSettings` |
| Permission | the Imagify `manage` capability (`manage_options`, or `manage_network_options` when Imagify is network-activated) |
| Annotations | `readonly: true`, `destructive: false`, `idempotent: true` |
| MCP public | `true` |

No input parameters.

**Output:** A flat associative object containing all Imagify options. The `api_key` and `version` keys are always omitted from the response to avoid leaking credentials and internal metadata.

The output shape mirrors the input schema of `imagify/update-settings` — callers can pass the returned object back directly as input to `update-settings`.

### `imagify/get-stats`

Registered by `Imagify\Abilities\GetStats`. Returns aggregated optimization statistics for both WP media library and custom folders.

| Key | Value |
|-----|-------|
| Slug | `imagify/get-stats` |
| Class | `Imagify\Abilities\GetStats` |
| Permission | the Imagify `manage` capability (`manage_options`, or `manage_network_options` when Imagify is network-activated) |
| Annotations | `readonly: true`, `destructive: false`, `idempotent: true` |
| MCP public | `true` |

No input parameters.

**Output schema:**

| Field | Type | Description |
|-------|------|-------------|
| `wp.count_optimized` | integer | Number of successfully optimized WP media attachments. |
| `wp.count_errors` | integer | Number of WP media attachments in error state. |
| `wp.original_size` | integer | Total original size in bytes across all WP media (before optimization). |
| `wp.optimized_size` | integer | Total optimized size in bytes across all WP media (after optimization). |
| `wp.savings_percent` | number | Overall savings percentage for WP media. |
| `custom-folders.count_optimized` | integer | Number of successfully optimized files in custom folders. |
| `custom-folders.count_errors` | integer | Number of files in custom folders in error state. |
| `custom-folders.original_size` | integer | Total original size in bytes across all custom folder files. |
| `custom-folders.optimized_size` | integer | Total optimized size in bytes across all custom folder files. |
| `custom-folders.savings_percent` | number | Overall savings percentage for custom folder files. |

The `wp` and `custom-folders` objects are always present. Fields default to `0` when no data is available.

## Adding a new ability

1. Create `classes/Abilities/<AbilityName>.php` implementing `AbilitiesInterface`. See `OptimizeMedia` as a reference implementation.
2. Add the ability as a shared service and append it to the `AbilitiesSubscriber` arguments in `classes/MCP/ServiceProvider.php`:
   ```php
   $this->getContainer()->addShared( MyAbility::class );
   $this->getContainer()->addShared( AbilitiesSubscriber::class )
       ->addArguments( [ OptimizeMedia::class, MyAbility::class ] );
   ```
3. The loop in `AbilitiesSubscriber::register_abilities()` calls `->register()` on every injected ability automatically — no manual call is needed.
4. Add the class to the `$provides` array in `ServiceProvider`.
5. Document the new ability in this file under "Registered abilities".

## Migration notice

`Imagify\MCP\AdapterNotice` (`classes/MCP/AdapterNotice.php`, view `views/notice-mcp-adapter.php`) asks existing MCP users to install the MCP Adapter plugin. It is a plain WordPress notice (`notice notice-info`) printed on `admin_notices` and `network_admin_notices`, not through the branded `Imagify\Notices\Notices` pipeline. It links to the plugin installer search (`plugin-install.php?s=mcp-adapter&tab=search&type=term`), through `network_admin_url()` in the network admin.

`should_display(): bool` is true only when all of these hold:

1. The Abilities API is available (`is_abilities_api_available()`, protected).
2. The current user has `install_plugins` and the Imagify `manage` capability.
3. No MCP Adapter is loaded (`is_adapter_loaded()`, protected, `class_exists( 'WP\MCP\Core\McpAdapter' )`).
4. The user has used MCP: any `mcp_refresh_jti_*` user meta (OAuth connection), or a non-empty `mcp_adapter_sessions` (legacy, network-global) or `mcp_adapter_sessions_{blog_id}` user meta. In the network admin `{blog_id}` is the main site's, so `mcp_refresh_jti_*` is the reliable signal there.
5. The notice is not dismissed.

Dismissal reuses the Imagify endpoint (`get_imagify_admin_url( 'dismiss-notice', 'mcp-adapter' )`): the id `mcp-adapter` is listed in `Imagify\Notices\Notices::$notice_ids`, and the dismissal is stored per user in the `_imagify_ignore_notices` user meta. STDIO (WP-CLI) users leave no session or OAuth meta and do not see the notice.
