# K4 Parser: SDFDO Contract and Bid-Process Findings

Review date: December 5, 2026 (America/Anchorage).

## Scope and source limitations

This is a read-only contract and bid-process review for K4 Parser's pay audit. No repository code or documentation was changed. This standalone file records the findings provided in the conversation.

Sources reviewed:

- An available K4 Parser checkout containing `CREW_BIDS.md` findings S2 and S4 and `pilot-flight-lifecycle/PAY_AUDIT_RULES.md`.
- A local, 310-page copy of `2021_CKS CBA_Final.pdf`, Part I for pilots. Three available local copies had identical SHA-256 hashes: `4245e577f9be8dff756d10fe40192ef6be4f78631905be275f50d38b49228d24`.

Limitations:

- The available checkout did not contain finding S9.
- The repository path `storage/app/private/CBA/2021_CKS CBA_Final.pdf` and actual revised Lines/award PDFs were unavailable in the reviewed checkout.
- Later amendments, established Company/Union interpretations, live award history and publication practices were not verified.
- No CBA or bid package was sent to an external service for this review.

Page references use **printed page / one-based physical PDF page**. In this edition, the PDF page is the printed page plus 12.

Evidence labels:

- **CBA text:** A requirement or rule stated in the reviewed agreement.
- **Interpretation:** An application or inference from those provisions, not a verified Company/Union ruling.
- **Company practice:** Only identified as established when supported by evidence; unknown practices are expressly marked unknown.
- **User-provided source context:** Lines PDFs explicitly mark off days as `OFF 0000–2359`; times are UTC; dates after month end are extra/transition calendar dates; Q lines are CQ Training Lines. Actual package layouts were not independently inspected in this review.

## Principal finding

**An explicit OFF cell on the pilot's awarded line is strong evidence of scheduled SDFDO, but it is not a complete pay determination.** Preserve the award baseline alongside later adjustments and assignments; work performed on an SDFDO can itself trigger compensation.

## 1. Which package revision governs?

**CBA text:** Packages contain Duty Days and SDFDO. Awards follow the bid procedures. After awards are posted there is no re-bid, but award errors may be corrected within 72 hours. The Company must retain bid packages and awards/assignments for 13 bid periods.

Sources: §17.G–J, printed pp. 123–124 / PDF pp. 135–136; §17.A.10, printed p. 116 / PDF p. 128.

**Interpretation:** Use the package revision actually underlying the official award, including a documented award correction. A subsequently uploaded Lines PDF does **not, by its filename or publication timestamp alone**, establish that the pilot's awarded days off changed. Later operational changes must be evaluated under the applicable scheduling provisions.

**Unknown Company practice:** The CBA does not define `LINES_3`, `93.PUBLISH`, revision precedence, or how an award identifies its source revision. Which specific revision governed cannot be established without the award/publication history. If a line changes after award, retain both the award baseline and the documented change; do not replace the baseline silently.

## 2. Does awarded OFF establish SDFDO, and what changes it?

**CBA text:** A Day runs 0000Z–2359Z. SDFDO means days free of Company direction, normally at the Resident Airport unless the pilot requests otherwise. Bid packages expressly contain SDFDO; Hard and Reserve Lines contain scheduled off days.

Sources: §2, printed pp. 12, 14 / PDF pp. 24, 26; §17.D.3–6, printed pp. 117–118 / PDF pp. 129–130; §17.G, printed p. 123 / PDF p. 135.

**Interpretation:** Given the user-confirmed format, an explicit `OFF 0000–2359` on the correctly matched awarded line establishes the **initial scheduled-off baseline**. It is materially stronger than the blank-cell inference discussed in S2. Distinguish a prospective schedule adjustment from an assignment that consumes an existing SDFDO and may earn additional pay.

| Event | Contract effect and audit treatment | Source: printed / PDF |
| --- | --- | --- |
| Award correction | **CBA text:** Errors may be corrected within 72 hours after award. **Interpretation:** Apply a documented correction to the award baseline while retaining the original. | §17.I.2, p. 124 / p. 136 |
| Trades | **CBA text:** Day Trade exchanges scheduled Work Days for SDFDO in the current or subsequent month. Flight/Reserve/Bid Line trades require Crew Resources approval; §17.N.1 prohibits granting those requests if they cause either pilot to fly on an SDFDO. **Interpretation:** Require evidence of the actual approved day exchange; an ordinary trip trade does not automatically erase SDFDO protection. | §2, p. 12 / p. 24; §17.N.1, p. 127 / p. 139 |
| Open Time pickup | **CBA text:** The Will Fly process explicitly concerns work on SDFDO. Qualifying Open Time duty on SDFDO receives hours flown ×1.5 above MBPG. **Interpretation:** Record “scheduled off, subsequently worked”; accepting the pickup does not erase its SDFDO basis for pay. | §5.L.1, p. 27 / p. 39; §17.M, pp. 126–127 / pp. 138–139 |
| Reassignment or added duty | **CBA text:** Flight duty on SDFDO must follow §17.M. Non-flight duty on SDFDO is expressly compensated under §5.L.2. **Interpretation:** A reassignment label alone cannot turn an awarded OFF into an ordinary workday for payroll. Identify the authority and whether it is a schedule adjustment or work on a protected day. | §5.L.1–2, pp. 27–28 / pp. 39–40 |
| Carry-in from the preceding award | **CBA text:** The pilot must complete the continuing trip; transition days can reduce available SDFDO and activate §17.K options. **Interpretation:** New-line OFF alone cannot establish that the pilot was actually free that day. Preserve both awards and the resulting adjustment. | §17.D.7, p. 118 / p. 130; §17.K, pp. 124–125 / pp. 136–137 |
| §17.K adjustments / Excess Day election | **CBA text:** Crew Resources drops or replaces conflicting assignments. If carry-in reduces SDFDO below the minimum, the pilot may drop sufficient days **other than carry-in days**, or work the extra days for §5 compensation. Failure to coordinate within 72 hours after award defaults to compensation. **Interpretation:** Record the resulting dates and election; do not infer them from the line calendar. | §17.K.1–2, pp. 124–125 / pp. 136–137 |
| Training scheduling | **CBA text:** CQ reserve-day modifications and later CQ placement have specific procedures. Rescheduled training cannot interfere with SDFDO without the pilot's agreement. Other training provisions can create additional SDFDO or permit waivers. **Interpretation:** Training can change the effective schedule, but its mere appearance does not eliminate training-on-SDFDO pay questions. | §17.F.2–3, pp. 120–122 / pp. 132–134; §16.F.8, p. 95 / p. 107 |
| Layover one-in-seven | **CBA text:** Layover status permits Company contact and assignment; qualifying one-in-seven designation requires advance notice under §17.D.8. **Interpretation:** A layover or its one-in-seven designation does not automatically create, relocate, or replace an awarded SDFDO. | §17.D.8, pp. 118–119 / pp. 130–131 |

An additional relevant adjustment is the pilot's election of compensatory days instead of qualifying late-return pay. Those dates also require separate evidence.

**CBA text sources:** §17.A.1.f, printed p. 107 / PDF p. 119; §17.A.6.d–g, printed p. 115 / PDF p. 127.

## 3. Carry-in overlapping new-line OFF; extra calendar days

**CBA text:** Carry-in days are duty days continuing into the next bid period. The continuing assignment must be completed, and §17.K addresses conflicts and insufficient SDFDO.

Sources: §2, printed p. 14 / PDF p. 26; §17.K, printed pp. 124–125 / PDF pp. 136–137.

### Compensation

- **CBA text, §5.M:** All PCH for the covered duty assignment originating in the current period and scheduled to transition into the new period is paid in the new period; subsection 2 governs monthly attribution during transition. Printed p. 28 / PDF p. 40.
- **CBA text, §5.L:** Qualifying Open Time on SDFDO and non-flight duty on SDFDO have separate payment rules. Printed pp. 27–28 / PDF pp. 39–40.
- **Interpretation:** Allocate transition credit and determine SDFDO/excess-day entitlement separately. Neither “carry-in exists” nor “the new line says OFF” establishes an automatic 1.5× payment. Conversely, replacing OFF with duty in the displayed calendar must not erase evidence needed for a claim.
- **Unknown:** These clauses do not expressly resolve every overlap between already-awarded carry-in, new-line OFF, §17.K adjustments and §5.L valuation. A categorical payroll rule needs a supported Company/Union interpretation or worked precedent.

### “Days Off: N” and displayed dates after month end

**Unknown as a PDF field:** The CBA does not define the summary label “Days Off: N.” Its minimum SDFDO requirement applies within the bid month; transition days are separately recognized.

**Interpretation:** Exclude post-month display extensions from an **in-month OFF count**, but do not claim the printed `N` uses that scope without checking the actual package.

Source: §17.B–D.3, printed pp. 116–117 / PDF pp. 128–129.

Preserve the special January–March compensation-month boundaries; calendar-month clipping is not universally the compensation-period rule.

**CBA text source:** §2, printed p. 13 / PDF p. 25.

## 4. CQ Training Lines

**CBA text:** CQ Lines expressly contain **CQ Training Days, suggested Reserve Days and SDFDO**. The pilot may modify suggested Reserve Days through Crew Resources within 72 hours after award; modified reserve blocks normally require at least five days. Later-added CQ lines require mutual agreement on training, reserve and SDFDO dates. Where simulator slots prevented publication, CQ is placed within the awarded line's footprint through consultation.

Source: §17.F.2.a(i)–(vi), printed pp. 120–121 / PDF pp. 132–133.

**Interpretation:** Q-line OFF days have the same initial SDFDO significance as OFF days on other awarded lines. The distinctive issue is that the reserve dates are expressly suggested and subject to the specified adjustment process.

### Training on SDFDO

| Provision | CBA text | Source: printed / PDF |
| --- | --- | --- |
| §5.L.2 | Non-flight duty on SDFDO, expressly including training, pays the greatest of four PCH, assignment-specific PCH or actual duty hours, above Monthly Guarantee, subject to the reserve caveat. | p. 28 / p. 40 |
| §5.N.5 | Training on SDFDO pays four PCH in addition to MBPG. | p. 29 / p. 41 |
| §5.N.2–3 | Fewer than 16 scheduled training days uses four PCH per training day; at least 16 uses Monthly Guarantee. | p. 28 / p. 40 |

**Interpretation / unresolved interaction:** Ordinary training days already scheduled on the awarded Q line are not SDFDO merely because they are training. If training consumes an established SDFDO, assess both cited provisions, but do not automatically stack their payments. Their different bases and guarantee wording need a validated interpretation.

### Guarantees and extended training

**CBA text:** The supplied CBA states no separate CQ-specific MBPG. Published line guarantees and entitlement conditions are addressed in §§5.F and 17.E; reserve lines have a publication exception.

**Interpretation:** A Q prefix alone does not establish the payable guarantee, particularly for non-current pilots required to bid CQ.

Sources: §5.C, printed p. 25 / PDF p. 37; §5.F, printed p. 26 / PDF p. 38; §17.E–F.2, printed pp. 119–121 / PDF pp. 131–133.

The extended-training exception is a separate rule, not an automatic feature of every Q line.

**CBA text source:** §17.F.2.b–c, printed pp. 121–122 / PDF pp. 133–134.

## 5. Can the package establish company-assigned one-in-sevens?

**Interpretation: Potentially yes, if it expressly communicates the designation; separate evidence is otherwise needed.**

- **CBA text:** §17.D.8 requires notification before the layover day starts for a qualifying layover to count as the pilot's one-in-seven. Printed pp. 118–119 / PDF pp. 130–131.
- **CBA text:** A one-in-seven may be moved before commencement with notice, and cannot be assigned retroactively. §18.G.3, printed p. 137 / PDF p. 149.
- **CBA text:** Post-duty assignment procedures expressly provide for assigning one-in-sevens. §17.L.1–2, printed pp. 125–126 / PDF pp. 137–138.
- **Interpretation:** An explicit designation in an awarded schedule, communicated before commencement, could supply notice. The cited clauses do not require a separate document or communication channel. An OFF cell, a generic layover, or a calculated 24-hour gap alone does not establish the company-assigned occurrence needed for a pay audit.

### Definition and notice tension

There is a textual tension: §2 generally treats a layover of at least 24 hours as a one-in-seven unless instructed otherwise, while §17.D.8 expressly requires notice for layover-day counting. Preserve that distinction instead of silently resolving it through calendar arithmetic.

**CBA text sources:** §2, printed p. 13 / PDF p. 25; §17.D.8, printed pp. 118–119 / PDF pp. 130–131.

### Additional one-in-seven compensation

**CBA text:** No more than three unpaid one-in-sevens per bid month; each additional Company-assigned occurrence earns four PCH.

Source: §5.D.6, printed p. 26 / PDF p. 38.

**Interpretation:** Retain evidence of qualifying Company assignments and whether occurrences were unpaid. Actual bid-package markers and the Company's notice practice remain unverified.
