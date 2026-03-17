# Lifetechverse Wealth Market Sync

Pulls Wealth Market entities from the Lifetechverse API and creates / updates `wealth-market` CPT posts in WordPress.

## What's included

- **CPT** `wealth-market` (public, archive at `/wealth-market/`)
- **Taxonomy** `wealth-market-category` — seeded with Travel, Dining, Lifestyle, Hotels, Wellness on activation
- **Sync engine** — fetches from the API every 30 minutes (Action Scheduler when available, falls back to wp-cron)
- **Manual sync** — `Wealth Market → Sync → Sync Now`
- **API logs** — `Wealth Market → Sync → Logs` (file at `wp-content/logs/ltv_sync.log`)
- **Settings tab** — API URL + mock-data toggle
- **Featured-singleton enforcer** — when a post is saved with ACF `is_featured = true`, every other wealth-market post has its `is_featured` flag unset (via `save_post` + `acf/save_post`)
- **Archive template** — `templates/archive-wealth-market.php`, rendered automatically when the active theme doesn't supply one

## Endpoint (placeholder until live)

```
GET /api/public/wealth-market
```

No auth. Response envelope:

```json
{
  "success": true,
  "message": "OK",
  "data": [ /* items */ ]
}
```

### Documented item fields

| Field | Type |
|---|---|
| `id` | number |
| `entityName` | string |
| `website` | string \| null |
| `logoUrl` | string \| null |
| `backgroundUrl` | string \| null |

### Extended fields (used by the archive template)

The archive needs more than the published spec. The sync passes these through if present; mock data exercises the full shape.

| Field | Type | Notes |
|---|---|---|
| `isFeatured` | boolean | true = render in featured slot |
| `primaryCategory` | string | Slug of the primary category (e.g. `hotels`) |
| `categories` | string[] | All assigned category slugs |
| `bookingType` | enum | `rooms` \| `bookings` \| `session` |
| `bookingsRemaining` | int | Drives the "remaining" urgency label when < 10 |
| `memberRate` | float | |
| `standardRate` | float | Savings + % off auto-calculated from these two |
| `location` | string | Renders as the first chip in the sub-line |
| `tags` | string[] | Render `·`-separated after `location` |
| `redemptionCode` | string | Shown in the confirmation modal |
| `secondaryLabel` | string | Renders after the primary category in the tag |
| `ctaLabel` | string | Button text |
| `publish` | boolean | `false` will demote an existing post to draft |

### Urgency labels (auto-generated when `bookingsRemaining < 10`)

| `bookingType` | Label |
|---|---|
| `rooms` | `Last {n} rooms at this rate` |
| `bookings` | `Only {n} bookings remaining this weekend` |
| `session` | `Only {n} sessions remaining this week` |

## Mock data mode

Until the real endpoint exists, leave **Settings → Mock data** ON. The sync reads `mock-data/wealth-market.json`, which covers all five categories, the featured slot, and each booking-type / urgency variation.

To switch to the real API: turn the toggle off and confirm `Settings → API Endpoint URL`.

## Post meta keys

| Key | Description |
|---|---|
| `_ltv_wm_id` | Remote API id used to find existing posts |
| `_ltv_wm_background_url` | Last-imported background URL (skip re-download if unchanged) |
| `_ltv_wm_logo_url` | Last-imported logo URL |
| `_ltv_wm_logo_attachment_id` | Attachment ID for the logo |
| `_ltv_wm_primary_term_id` | Primary category term ID (mirror of Yoast's key) |
| `_yoast_wpseo_primary_wealth-market-category` | Also set, for Yoast compatibility |
| `_ltv_wm_entity_data` | JSON snapshot of the last API payload (debug) |

## ACF fields written by the sync

`is_featured`, `booking_type`, `member_rate`, `standard_rate`, `redemption_code`, `bookings_remaining`, `location`, `entity_tags` (pipe-delimited string), `website`, `secondary_label`, `cta_label`.

If ACF is installed the sync calls `update_field()`; otherwise it writes raw post meta with the same keys.

## File overview

```
lifetechverse-sync/
├── lifetechverse-sync.php          # Plugin bootstrap
├── README.md
├── uninstall.php
├── includes/
│   ├── class-ltv-sync-activator.php
│   ├── class-ltv-sync-api.php
│   ├── class-ltv-sync-config.php
│   ├── class-ltv-sync-cpt.php
│   ├── class-ltv-sync-deactivator.php
│   ├── class-ltv-sync-featured.php
│   ├── class-ltv-sync-logger.php
│   ├── class-ltv-sync-sync.php
│   └── class-ltv-sync-template-loader.php
├── admin/
│   └── class-ltv-sync-admin.php
├── mock-data/
│   └── wealth-market.json
└── templates/
    └── archive-wealth-market.php
```
