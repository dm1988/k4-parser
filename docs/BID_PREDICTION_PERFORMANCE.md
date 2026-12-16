# K4 bid prediction performance

| Bid month | Fleet | Seat | App prediction | Actual award | Difference in bid preference |
| --- | --- | --- | --- | --- | --- |
| December 2026 | 777 | FO | Exact line unknown | F36 | About 2–3 choices lower than predicted |

## December 2026

The pilot reported receiving **F36**, roughly two or three places below the app’s prediction in their bid order. The December Lines PDF and Overview workbook identify line 36 as F36. The bid receipt confirms receipt of a 777 FO bid. The award and estimated gap come from the pilot’s recollection.

## How to compare months

Use the order submitted for that month, with the first choice ranked 1. Subtract the predicted choice’s rank from the awarded choice’s rank. A positive difference means the award was less preferred, a negative difference means it was more preferred, and zero means an exact match. Keep estimated gaps separate from exact rank calculations.

## January 2027 — 777 FO

On December 16, 2026, the pilot reported that **Likely hold** had moved from **F37 (choice 3)** to **F19 (choice 10)**. That is a seven-place drop between projections. The actual award is unknown, so the January prediction error remains open. Add January to the performance table once the award and the prediction used for comparison are confirmed.

### Submitted choices

Both receipts show the same first ten choices. The December 16 receipt adds R103 after F19, the last flying line. Adding a lower preference alone cannot change which of the first ten choices is available.

| Rank | December 15 receipt (.eml) | December 16 receipt (.msg) | FO positions |
| ---: | --- | --- | ---: |
| 1 | F38 | F38 | 2 |
| 2 | F22 | F22 | 2 |
| 3 | F37 | F37 | 2 |
| 4 | F54 | F54 | 2 |
| 5 | F49 | F49 | 2 |
| 6 | F44 | F44 | 2 |
| 7 | F16 | F16 | 2 |
| 8 | F65 | F65 | 2 |
| 9 | F2 | F2 | 2 |
| 10 | F19 | F19 | 2 |
| 11 | — | R103 | 6 |

The January 777 FO list places the pilot **96th of 191**, with 95 pilots ahead. The number of those pilots eligible to bid and the number still outstanding at each projection are unknown. The workbook lists vacation, CQ, simulator and operating experience assignments separately. Verify how each affects eligibility before including or excluding pilots.

Source files under `storage/app/private/Bid_Packages/` are `January 2027 Bid List.xlsx` (777 sheet), `777 January 2027 Overview.xlsx` (crew complements), and both `Submitted/Bid Received - 777 - FO` receipts. The receipts establish submitted preferences. The two projections come from the pilot’s report.

### What could explain the movement

`PredictCrewBidLines` assigns each known senior bidder their highest available choice in seniority order, then finds the pilot’s first open choice. It uses the current workspace list when populated and falls back to the shared submitted order when empty. A new or revised senior bid can take a position directly or displace another pilot into a lower choice, affecting several lines.

`SyncCrewBidSnapshot` replaces the shared snapshot for each period, fleet and seat. The local database held only December data at review time. Without both January snapshots and the order used for each projection, the cause of this movement cannot be established.

## Proposed prediction improvements

### First release — show coverage and explain changes

1. **Import the monthly bid list.** Match the period, fleet and seat to the package. Reconcile the monthly order with verified pilot identities and flag ambiguous matches or unresolved eligibility.
2. **Show senior bid coverage.** Count eligible senior pilots with valid submissions, the eligible total and those outstanding. Report unresolved cases separately. Show when the shared bids were retrieved and whether the order is a draft or a submission.
3. **Label the current hold.** Show the first available choice, its rank and the positions left after senior allocation. Flag a last remaining seat, the last selected flying line and exhaustion of all choices separately. Keep uncertainty visible when data is stale or incomplete.
4. **Retain changed snapshots.** Keep encrypted, access-controlled history with a retention limit. Record retrieval time, package revision, seniority source, bid order and projection so each result can be replayed. Compare successive allocations to distinguish new bids, revisions, indirect displacement and changes to the pilot’s own list.
5. **Warn about limited fallbacks.** For the December 16 order, show that F19 has no flying choices below it and R103 is the only remaining selection. Distinguish a reserve fallback from having no selected line available.

### Later releases — forecast the closing result

Keep the current allocation as a baseline. Simulate outstanding eligible pilots’ preferences using observed demand among similar seniority groups. Preserve known submissions in the initial model, run the same allocation for each scenario and count outcomes by line, reserve and no selected line. Evaluate late revisions separately as history accumulates.

Learn from line characteristics across months, including credit, pay, days off, weekends, holidays, trip patterns, carry-in, carry-out, report and release times, and commutability. Track when bids arrive and change. Run simulations in the background and cache results by snapshot, package revision, eligibility data, bid order and model version.

Show a closing forecast separately from the current hold. Publish probabilities only after calibration against actual awards. Let pilots compare additional acceptable flying lines and their effect on exhaustion risk while preserving the existing order.

### Validation against awards

Replay each period using only information available 72, 48, 24, 12 and 1 hour before closing, plus the final snapshot. Compare the current allocation and the forecast against confirmed awards at each interval. Record missing snapshots and changes to the pilot’s order so they do not distort rank comparisons.

Track exact-line accuracy, signed and absolute preference gaps, probability calibration and how often a reassuring forecast preceded exhaustion of all selected lines. Report awards outside the submitted list separately because they have no preference rank. Use earlier months for model development and later months for evaluation.

### Recommended implementation order

| Priority | Improvement | Effort | Value | Status |
| --- | --- | --- | --- | --- |
| 1 | Monthly bidding list import | Medium | Very high | Implemented |
| 2 | Outstanding senior bidder coverage | Low | Very high | Implemented |
| 3 | Current hold and vulnerability indicators | Low | Very high | Implemented |
| 4 | Historical snapshots and movement explanations | Medium | High | Implemented |
| 5 | Bid exhaustion warnings | Low | High | Implemented |
| 6 | Monte Carlo forecasting | High | Very high | Implemented |
| 7 | Historical behavior modeling | High | High | Planned |
| 8 | Alternative line recommendations | Medium | High | Planned |
