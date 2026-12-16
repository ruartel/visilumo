# Visilumo Score (model v2)

Deterministic, explainable, no AI. Code: `app/Modules/Scoring/ScoreCalculator.php`.
It measures the business's **online presence**; it is not a Google ranking factor and must not be
presented as one.

## Formula
```
overall  = Σ(category score × weight) / Σ(weights of categories that have data)
coverage = Σ(weight × category coverage %) / Σ(all weights)
```
- A category with no data has score `NULL` and is excluded. It lowers **coverage**, never the score.
- `coverage < scoring.min_coverage` (60) → the score is **provisional** (`is_partial`), shown grey with a label.
- Results from fake providers are flagged `simulated` and labelled as demo data in the UI.

## Weights (config `visilumo.scoring.weights`, editable in /admin/scan-settings)
| Category | Weight | How the 0-100 category score is computed |
|---|---|---|
| Search visibility | 30 | Per keyword, weighted by priority (1→3, 2→2, 3→1): organic position 1-3 = 100, 4-10 = 70, 11-20 = 40, deeper = 20, not found = 0. Appearing in a shown local pack counts as at least 85. Ads never count. |
| Profile completeness | 20 | Share of present fields: listing name, address, phone, website, category, opening hours (when a listing was read) plus the business's own phone, website, address, category, description, services. |
| Website health | 20 | Native audit: technical 50%, on-page 30%, conversion 20% (re-normalized over available parts). Check points: pass 1, warning 0.5, fail 0, weighted by severity (critical 5, high 3, medium 2, low 1); checks that could not be run are excluded. |
| Reputation | 15 | 70% rating part `(rating − 3) / 2` clamped to 0..1, 30% volume part `log10(reviews + 1) / log10(101)` capped at 1. Zero reviews (a verified fact) scores 0; no listing = no data. |
| Website speed | 10 | Mobile Lighthouse performance 60%, desktop 25%, mobile real-user (CrUX) category 15% (FAST 100, AVERAGE 60, SLOW 20). |
| Information consistency | 5 | Share of matching phone, website and name between the business record and its listing. |

## Comparing scores
`ScoreComparator` compares two scores only if: same `version`; both non-provisional with coverage ≥
`min_coverage`; coverage differs by at most `max_coverage_gap` (15) points. Otherwise the UI says why
(`version_changed`, `low_coverage`, `coverage_changed`). The history chart connects only comparable points.

## Changing the model
Change weights in the admin panel for tuning. Any change to the formulas must bump
`visilumo.scoring.version` so old and new scores are never compared, and update this file and the
`ScoringAndRetentionTest` weight test.
