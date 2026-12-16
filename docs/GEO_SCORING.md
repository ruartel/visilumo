# AI visibility score (method `geo-v1`)

The AI visibility score is **separate from the Visilumo score** and never changes it.

## Inputs (per run)
* **Valid observations**: completed answers to **non-branded** questions.
* **Branded observations**: completed answers to branded questions (reported separately).
* **Failed**: blocked/failed/not executed answers (excluded, refunded).
* Mentions with confidence ≥ 60 only (ambiguous mentions never count).

## Rates (percent of valid observations, rounded)
| Rate | An observation counts when |
|---|---|
| mention_rate | the business is mentioned |
| recommendation_rate | the business is mentioned as a recommendation |
| citation_rate | a citation URL points to the business domain |
| competitor_mention_rate | at least one accepted competitor is mentioned |
| branded_mention_rate | (branded answers) the business is mentioned |

## Score
```
ai_visibility_score = round(0.5 × mention_rate + 0.3 × recommendation_rate + 0.2 × citation_rate)
```
Range 0–100. Shown only when `valid_observations ≥ min_observations` (default 5); otherwise the status is
`insufficient_data` and the score and headline rates are `NULL` (not 0).

`data_coverage = round(100 × valid / planned non-branded answers)`.

Per provider and per question rates and competitor mention rates are stored in `geo_scores.by_provider`,
`by_query` and `competitors`.

## Changing the method
Changing weights, thresholds or detection rules requires a new `visilumo.ai.geo.method_version`; the version
is part of the comparability key, so old and new runs are not trended together.
