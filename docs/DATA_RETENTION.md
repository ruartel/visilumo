# Data retention

Enforced daily by `visilumo:prune` (`app/Modules/Retention/RetentionService.php`). Values live in
`config/visilumo.php` → `retention` and can be changed in `/admin/scan-settings` (bounded).

| Data | Default | What happens |
|---|---|---|
| Google Places content in evidence (`scan_results.expires_at`) and competitor snapshots (`provider_data_expires_at`) | 30 days (`VISILUMO_PLACES_CONTENT_DAYS`, max 30) | Value, source URL, rating and review count are cleared; the row is kept as `stale` so history shows that data existed |
| Raw search results (`search_results`) | 180 days | deleted; per-keyword positions in `search_queries` are kept |
| Audited page details (`website_audit_pages`) | 180 days | deleted; audit summary and check results are kept |
| Provider requests and cached responses (`provider_requests`) | 90 days | deleted (except open reservations) |
| API usage logs | 400 days | deleted |
| Scan evidence (`scan_results`) | 730 days | deleted; scores and findings are kept |
| Discovery candidates (unselected) | 7 days | deleted by `discovery:prune-candidates` |

`0` days for any value means "keep" (a misconfiguration can never delete everything), except
Places content: `0` makes it expire at collection time, so it is used for that scan's score and
cleared at the next daily prune (kept for less than a day).

## Provider terms (must be confirmed by the business owner / legal before enabling real drivers)
- **Google Places**: only the place ID may be stored indefinitely; latitude/longitude may be cached
  for up to 30 consecutive days; other Places content may not be pre-fetched, cached or stored except
  as the terms allow. Visilumo therefore stores Places-derived values for at most 30 days and Places
  responses are **not** response-cached. The strictest reading is `VISILUMO_PLACES_CONTENT_DAYS=0`.
  Displayed Places data needs Google Maps attribution and review author attribution.
  **Open question for legal review:** whether keeping a derived score/finding (not the content) after
  expiry is acceptable. Current behaviour keeps scores and findings.
- **DataForSEO**: results are bought data; storage for historical comparison is assumed allowed by
  their terms — confirm in the contract.
- **PageSpeed Insights**: Lighthouse/CrUX results are public data about the customer's own site.

## Personal data
- Website audit stores booleans and counts for contact details (phone present, WhatsApp link present),
  not the phone numbers or e-mail addresses themselves.
- Reviews are not fetched unless `VISILUMO_PLACES_INCLUDE_REVIEWS=true`; when fetched they are
  subject to the Places retention above.
- Deleting a business or organization cascades to all scan data (hard delete).
