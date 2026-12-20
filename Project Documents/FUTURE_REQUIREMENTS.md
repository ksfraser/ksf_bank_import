# Future Requirements Backlog

**Status:** Non-canonical backlog — not an RTM source  
**Created:** 2026-11-30  
**Purpose:** Capture verified future/TODO work without polluting the canonical requirements and traceability gate.

## Why this file is separate

`tools/ci_gate.php` requires every canonical FR to be implemented by code. Adding
future-only FRs to `Project Documents/*/Functional Requirements.md` would make the
gate fail until the work exists. This backlog is therefore **not read by**
`TraceabilityAuditTest`, `rtm_code_matrix.php`, or `ci_gate.php`.

**Promotion rule:** when work starts (or code already exists), create/update the
owning feature's `FR-*`, add the RTM row and `@BABOK` code tags, then remove the
item from this backlog. Do not add `FUT-*` IDs to RTMs.

## Priority summary

| ID | Priority | Area | Item |
|---|---|---|---|
| FUT-003 | P2 | Partner matching | Per-partner-type clustering factors |
| FUT-004 | P2 | Partner matching | Field-weighted keyword scoring |
| FUT-005 | P2 | Partner matching | Keyword-position weighting |
| FUT-006 | P3 | Partner matching | Per-partner→category occurrence tally |
| FUT-008 | P2 | Import pipeline | Parser self-registration + glob matching |
| FUT-009 | P2 | Import pipeline | Configurable OFX/QFX memo matching and chunk delimiters |
| FUT-016 | P2 | Configuration | Make `DEFAULT_DAYS_SPREAD` configurable |
| FUT-017 | P2 | FA integration | Refactor bank-account access to `fa_bank_accounts` |
| FUT-018 | P2 | FA integration | Pair transfers as `BankTransfer`, not credit/debit |
| FUT-019 | P2 | FA integration | Refactor customer displays to native `fa_customer` |
| FUT-020 | P2 | Validation | Flesh out specific transaction validation exceptions |
| FUT-021 | P3 | Observability | Implement real `PerformanceMonitor` averages |
| FUT-022 | P3 | HTML safety | Optional deep link-content validation |
| FUT-023 | P3 | Views | Move partner-subselect type ownership to the transaction |
| FUT-024 | P3 | Views | Verify/replace `QuickEntryDataProvider` placeholder |
| FUT-025 | P2 | Import pipeline | Cron-based import scheduler (scheduled file import) |

## Phased implementation plan

Phases are ordered by dependency and risk. Each phase ends with a shippable,
tested slice; do not promote a `FUT-*` item to a canonical `FR-*` until that
slice's code and tests exist.

| Phase | Scope | Depends on | Exit criteria |
|---|---|---|---|
| **0 — Baseline (done)** | Restore defensive guards, remove dead duplicates, 100% coverage, CI gate green | — | `phpunit` + `ci_gate` pass; no uncommitted production work |
| **1A — Partner scoring correctness (done)** | Real account score, real cluster size, keyword rebuild — promoted to `FR-PROC-014` | Existing scoring engine, partner repositories | Account and cluster values come from the repository; `rebuildPartnerKeywords()` is callable; unit tests cover match/no-match and single/clustered accounts |
| **1B — Posting core (done)** | `TransactionPostingService`, `RetryPolicyService`, `ArchiveServiceAdapter` — promoted into `FR-IMP-004` | Phase 0, existing posting interfaces | Concrete services satisfy the interfaces; orchestrator runs against real service implementations in unit tests; posting is now reachable from production via `php app.php post` |
| **2 — Integration hardening** | Partner `FUT-003`–`005`; import `FUT-008`–`009`; FA/config `FUT-016`–`020` | Phases 1A/1B | Review → archive → post → retry/failure works against the real schema; all promoted FRs are in RTMs |
| **3 — Polish and observability** | `FUT-006` per-partner→category tally, `FUT-021` real performance metrics, `FUT-022` deep link validation, `FUT-023` partner-subselect ownership, `FUT-024` QuickEntry provider | Phase 2 | Remaining TODO/placeholder comments are resolved or documented; no new canonical FR without code/tests; gate remains green |
| **4 — Scheduled imports** | `FUT-025` cron-based import scheduler | Phase 2 | Cron command scans configured directory and imports unprocessed statement files |

**Immediate next step:** Phase 2 (integration hardening), continuing with the
partner/import/config items. Phase 1A is complete and promoted to
`FR-PROC-014`; Phase 1B, `FUT-013`, `FUT-014`, and `FUT-015` are complete and
promoted into `FR-IMP-004`. Their completed work is no longer tracked here.

**Promotion checkpoint:** at the end of each phase, add/update the owning
feature's `FR-*`, RTM row, and `@BABOK` tags, then remove the completed
`FUT-*` entries from this backlog.

---

## A. Partner matching and data quality

### FUT-003 — Per-partner-type clustering factors (P2)
**Evidence:** `Project Documents/CLUSTERING_BONUS_EXPLAINED.md` §Future Enhancements proposes `0.3` supplier, `0.2` customer, `0.1` quick-entry factors.
**Current state:** One global `0.2` factor in `ScoringEngine::calculateClusteringBonus()`.
**Done when:** Factors are configurable by partner type, with defaults preserving current behaviour.

### FUT-004 — Field-weighted keyword scoring (P2)
**Evidence:** `Project Documents/KEYWORD_SCORING_SYSTEM.md` §Future Enhancements proposes merchant ×2.0, category ×1.5, memo ×1.0.
**Current state:** Keyword scoring is field-agnostic.
**Done when:** Keywords carry a source field and the scorer applies configurable weights; tests prove merchant matches outrank memo-only matches.

### FUT-005 — Keyword-position weighting (P2)
**Evidence:** `Project Documents/CLUSTERING_BONUS_EXPLAINED.md` §Future Enhancements proposes first-keyword ×2.0.
**Current state:** All keyword matches score equally.
**Done when:** Position is recorded during extraction/scoring and configurable weights are tested.

### FUT-006 — Per-partner→category occurrence tally (P3)
**Evidence:** `KEYWORD_SCORING_SYSTEM.md` §Future Enhancements (user feedback, classifier) and `CLUSTERING_BONUS_EXPLAINED.md` (adaptive clustering).
**Current state:** Occurrence count is tracked per partner only. No tally of which category a user most often assigns to a given partner (e.g. Walmart → Groceries vs Walmart → Dining Out).
**Done when:** A running tally of partner→category assignments is maintained; the scorer suggests the most frequent category for a matched partner; user overrides increment the tally.

---

## B. Import pipeline

### FUT-008 — Parser self-registration with glob matching (P2)
**Evidence:** `src/Ksfraser/FaBankImport/Views/ImportUploadForm.php:33` hardcodes parser includes with `TODO: Refactor to use namespaces and the FaBankImport directory`.
**Current state:** Parser files are hardcoded in `ImportUploadForm::getParsers()`; adding a parser requires editing the file.
**Done when:** Parsers auto-register via a glob scan of `*_parser.php` files; each parser returns a description array naming the bank/service it handles.

### FUT-009 — Configurable OFX/QFX memo matching and chunk delimiters (P2)
**Evidence:** `src/Ksfraser/FaBankImport/class.AbstractQfxParser.php:10-13` asks for configuration of MEMO matching (`INTERNET TRANSFER/PAY/DEPOSIT`) and chunk delimiters (CIBC uses `;`).
**Current state:** Behaviour is implicit/hardcoded.
**Done when:** Both are configuration-driven, with defaults and parser tests.

### FUT-025 — Cron-based import scheduler (P2)
**Evidence:** No cron-based import exists; `cron/` contains only `monitor_performance.php`.
**Current state:** Imports are manual file-upload only through the UI.
**Done when:** A cron command can scan a configured directory for unprocessed statement files and import them automatically; ties to future direct-connect bank feeds.

---

## C. Duplicate review and posting

---

## D. Transaction and FA integration

### FUT-016 — Make `DEFAULT_DAYS_SPREAD` configurable (P2)
**Evidence:** `src/Ksfraser/FaBankImport/Transaction.php:17` (`TODO: until this is exposed as a config value`) and `:118` (`TODO: Until we have this as a config variable`).
**Current state:** GL matching spread is fixed at 10 days.
**Done when:** A preference/config value controls the spread, with a default of 10 and tests for overrides.

### FUT-017 — Refactor bank-account access to `fa_bank_accounts` (P2)
**Evidence:** `Transaction.php:150` (`TODO: REFACTOR to use class fa_bank_accounts instead of an array`).
**Current state:** Mixed array/class access to bank-account data.
**Done when:** Bank-account details come from `fa_bank_accounts` consistently; no duplicate array-shaped path remains.

### FUT-018 — Pair transfers as `BankTransfer` (P2)
**Evidence:** `src/Ksfraser/FaBankImport/View/BiLineItemView.php:131` (`TODO: make sure the paired transactions are set to BankTranfer rather than Credit/Debit`).
**Current state:** Paired transfers can be classified as credit/debit.
**Done when:** Paired legs are typed as bank transfer and covered by a pairing test.

### FUT-019 — Refactor customer displays to native `fa_customer` (P2)
**Evidence:** `BiLineItemView.php:576`, `Views/SettledPaymentTable.php:24`, and `Views/SettledDepositTable.php:26` carry `TODO: Refactor to use fa_customer`.
**Current state:** Customer data access is duplicated in display code.
**Done when:** Display code uses FA's native customer API/class and tests pin the rendering.

### FUT-020 — Specific transaction validation exceptions (P2)
**Evidence:** `src/Ksfraser/FaBankImport/Exceptions/TransactionValidationException.php:5` (`TODO: flesh out specific validations and their resulting exceptions`).
**Current state:** One generic exception carries an error array.
**Done when:** Distinct validation failures have stable codes/types and tests.

---

## E. Observability and low-priority cleanup

### FUT-021 — Real `PerformanceMonitor` averages (P3)
**Evidence:** `src/Ksfraser/FaBankImport/Services/PerformanceMonitor.php:95` returns zeros with `This is a placeholder - real implementation would parse the log file`.
**Current state:** `getAverageMetrics()` always reports zero.
**Done when:** Metrics are aggregated from the real log source with tests for empty/non-empty windows.

### FUT-022 — Optional deep link-content validation (P3)
**Evidence:** `Project Documents/LINK_CONTENT_VALIDATION.md` §Future Enhancement Possibilities (visitor traversal, `containsLinks()`, opt-in `validateDeep`).
**Current state:** Only direct nested links are validated.
**Done when:** Opt-in deep validation exists and is covered; default behaviour remains unchanged.

### FUT-023 — Move partner-subselect type ownership to the transaction (P3)
**Evidence:** `src/Ksfraser/FaBankImport/Views/PartnerSubSelect.php:15` (`TODO: Refactor so that the transaction provides this!!`).
**Current state:** The subselect infers transaction type context.
**Done when:** The transaction supplies the partner-type context explicitly.

### FUT-024 — Verify/replace `QuickEntryDataProvider` placeholder (P3)
**Evidence:** `src/Ksfraser/FaBankImport/Views/DataProviders/QuickEntryDataProvider.php:278` says the implementation is a placeholder depending on FA structure, though a `get_quick_entries()` fallback exists.
**Current state:** Fallback works; the placeholder comment is misleading.
**Done when:** The real FA path is verified and the placeholder comment is removed, or the fallback is documented as intentional.

---

## Already implemented — do not re-add as future work

These were proposed in older docs but are present in code:

- **Phrase matching** — `KeywordExtractor::KNOWN_PHRASES` and phrase extraction.
- **Stopword filtering** — `KeywordExtractor::STOPWORDS`.
- **Recency decay** — `ScoringEngine::calculateRecencyMultiplier()` with 365-day half-life.
- **Occurrence multiplier** — `ScoringEngine::calculateOccurrenceMultiplier()`.
- **Occurrence/last-matched persistence** — `occurrence_count` and `last_matched_ts` migrations.
- **Account scoring from settled transactions** — `FR-PROC-014`; `DatabasePartnerTransactionProvider::findPartnerAccountAssociations()` feeds `ScoringEngine::calculateAccountScore()`.
- **Real account cluster size** — `FR-PROC-014`; `DatabasePartnerTransactionProvider::countDistinctPartnersForAccount()` feeds `ScoringEngine::calculateClusteringBonus()`.
- **Keyword index rebuild** — `FR-PROC-014`; `PartnerDataService::rebuildPartnerKeywords()` reads settled transactions through `PartnerTransactionProviderInterface`.
- **Posting eligibility service** — `PostingEligibilityService` exists and has unit tests.
- **Posting core services** — `TransactionPostingService`, `RetryPolicyService`, and `ArchiveServiceAdapter` implement the posting interfaces and are covered by unit tests.
- **Posting archive/audit/status migrations** — `Migration003CreatePostingAuditTables` creates the archive, posting audit, and posting status tables plus the `source`, `duplicate_id`, and `decision_status` columns.

## Stale documentation to correct during the docs pass

- `PHASE_2_2_SERVICE_IMPLEMENTATION_ANALYSIS.md` — lists parser/validator/transformer/orchestrator interfaces as pending; verify current tree before using it as a source.
- `ARCHITECTURE_REFACTORING_BLUEPRINT.md` — Phase 2/3/4 still marked pending; confirm each item before promoting.
- `ImportUploadForm.php:33` — the namespace TODO is stale (the file is already namespaced); keep only the parser-registry part as FUT-008.
