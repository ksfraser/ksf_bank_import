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
| FUT-001 | P1 | Partner matching | Use real account data in the 6-factor score |
| FUT-002 | P1 | Partner matching | Use real cluster size in the clustering bonus |
| FUT-003 | P2 | Partner matching | Per-partner-type clustering factors |
| FUT-004 | P2 | Partner matching | Field-weighted keyword scoring |
| FUT-005 | P2 | Partner matching | Keyword-position weighting |
| FUT-006 | P3 | Partner matching | Learn from user overrides / ML scoring |
| FUT-007 | P1 | Partner data | Implement `rebuildPartnerKeywords()` |
| FUT-008 | P2 | Import pipeline | Parser self-registration instead of hardcoded list |
| FUT-009 | P2 | OFX/QFX | Configurable memo matching and chunk delimiters |
| FUT-010 | P1 | Posting | Implement `TransactionPostingService` |
| FUT-011 | P1 | Posting | Implement `RetryPolicyService` |
| FUT-012 | P1 | Posting | Adapt/wire `ArchiveService` to `IArchiveService` |
| FUT-013 | P2 | Posting | Archive/posting audit/status migrations |
| FUT-014 | P2 | Posting | End-to-end posting integration tests |
| FUT-015 | P1 | Posting | Wire `PostingOrchestratorService` into production |
| FUT-016 | P2 | Configuration | Make `DEFAULT_DAYS_SPREAD` configurable |
| FUT-017 | P2 | FA integration | Refactor bank-account access to `fa_bank_accounts` |
| FUT-018 | P2 | FA integration | Pair transfers as `BankTransfer`, not credit/debit |
| FUT-019 | P2 | FA integration | Refactor customer displays to native `fa_customer` |
| FUT-020 | P2 | Validation | Flesh out specific transaction validation exceptions |
| FUT-021 | P3 | Observability | Implement real `PerformanceMonitor` averages |
| FUT-022 | P3 | HTML safety | Optional deep link-content validation |
| FUT-023 | P3 | Views | Move partner-subselect type ownership to the transaction |
| FUT-024 | P3 | Views | Verify/replace `QuickEntryDataProvider` placeholder |

## Phased implementation plan

Phases are ordered by dependency and risk. Each phase ends with a shippable,
tested slice; do not promote a `FUT-*` item to a canonical `FR-*` until that
slice's code and tests exist.

| Phase | Scope | Depends on | Exit criteria |
|---|---|---|---|
| **0 — Baseline (done)** | Restore defensive guards, remove dead duplicates, 100% coverage, CI gate green | — | `phpunit` + `ci_gate` pass; no uncommitted production work |
| **1A — Partner scoring correctness** | `FUT-007` rebuild keywords, `FUT-001` real account score, `FUT-002` real cluster size | Existing scoring engine, partner repositories | Account and cluster values come from the repository; `rebuildPartnerKeywords()` is callable; unit tests cover match/no-match and single/clustered accounts |
| **1B — Posting core** | `FUT-010` `TransactionPostingService`, `FUT-011` `RetryPolicyService`, `FUT-012` `IArchiveService` adapter | Phase 0, existing posting interfaces | Concrete services satisfy the interfaces; orchestrator runs against real service implementations in unit tests; posting remains unreachable from production until Phase 2 |
| **2 — Integration hardening** | `FUT-013` audit/status migrations, `FUT-014` end-to-end posting tests, `FUT-015` production wiring; partner `FUT-003`–`005`; import `FUT-008`–`009`; FA/config `FUT-016`–`020` | Phases 1A/1B | Review → archive → post → retry/failure works against the real schema; production composition root invokes the orchestrator; all promoted FRs are in RTMs |
| **3 — Polish and observability** | `FUT-006` override learning, `FUT-021` real performance metrics, `FUT-022` deep link validation, `FUT-023` partner-subselect ownership, `FUT-024` QuickEntry provider | Phase 2 | Remaining TODO/placeholder comments are resolved or documented; no new canonical FR without code/tests; gate remains green |

**Immediate next step:** Phase 1A. It unlocks the most user-visible matching
quality improvement and does not depend on the posting schema work. Start with
`FUT-007`, then `FUT-001`/`FUT-002` so the repository shape is settled once.

**Promotion checkpoint:** at the end of each phase, add/update the owning
feature's `FR-*`, RTM row, and `@BABOK` tags, then remove the completed
`FUT-*` entries from this backlog.

---

## A. Partner matching and data quality

### FUT-001 — Use real account data in the 6-factor score (P1)
**Evidence:** `src/Ksfraser/FaBankImport/Application/Partner/PartnerSearchService.php:180` currently sets `'account' => 0` with `TODO: Implement account matching from partner data`. `ScoringEngine::calculateAccountScore()` already exists.
**Current state:** Five of six factors are live; account matching is dead code.
**Done when:** Partner account associations are loaded (repository query), passed into `calculateFactors()`, and covered by unit tests for match/no-match.

### FUT-002 — Use real cluster size in the clustering bonus (P1)
**Evidence:** `PartnerSearchService.php:183` passes a hardcoded cluster size of `1` with `TODO: Get actual cluster size from DB`.
**Current state:** `calculateClusteringBonus()` is always `1.2`, so clustering cannot differentiate partners.
**Done when:** A repository method returns the number of distinct partners/patterns for the account, and scoring tests cover single vs clustered accounts.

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

### FUT-006 — Learn from user overrides / ML scoring (P3)
**Evidence:** `KEYWORD_SCORING_SYSTEM.md` §Future Enhancements (user feedback, classifier) and `CLUSTERING_BONUS_EXPLAINED.md` (adaptive clustering).
**Current state:** No override feedback loop exists.
**Done when:** Overrides are recorded with old/new partner, and a documented (initially non-ML) adjustment policy is applied and tested.

### FUT-007 — Implement `rebuildPartnerKeywords()` (P1)
**Evidence:** `src/Ksfraser/FaBankImport/Services/PartnerDataService.php:328` throws `BadMethodCallException('rebuildPartnerKeywords() not yet implemented')`.
**Current state:** There is no supported way to rebuild the keyword index after data changes.
**Done when:** The service deletes existing partner keywords, reads partner transactions, re-extracts keywords, persists occurrence counts, and is covered by tests.

---

## B. Import pipeline

### FUT-008 — Parser self-registration (P2)
**Evidence:** `src/Ksfraser/FaBankImport/Views/ImportUploadForm.php:33` hardcodes parser includes with `TODO: Refactor to use namespaces and the FaBankImport directory`.
**Current state:** Adding a parser requires editing the upload form.
**Done when:** Parsers register through a registry/factory and the hardcoded list is removed.

### FUT-009 — Configurable OFX/QFX memo matching and chunk delimiters (P2)
**Evidence:** `src/Ksfraser/FaBankImport/class.AbstractQfxParser.php:10-13` asks for configuration of MEMO matching (`INTERNET TRANSFER/PAY/DEPOSIT`) and chunk delimiters (CIBC uses `;`).
**Current state:** Behaviour is implicit/hardcoded.
**Done when:** Both are configuration-driven, with defaults and parser tests.

---

## C. Duplicate review and posting

### FUT-010 — Implement `TransactionPostingService` (P1)
**Evidence:** `PostingOrchestratorService` depends on `ITransactionPostingService` (`.../Posting/PostingOrchestratorService.php:59`), but no production class implements it. `STORY_3_4_IMPLEMENTATION_STATUS.md` still lists it as not created.
**Current state:** Only test doubles implement the interface.
**Done when:** Approved duplicates are copied to `bi_transactions` with idempotency, audit fields, and error handling; unit tests cover success, duplicate post, and failure.

### FUT-011 — Implement `RetryPolicyService` (P1)
**Evidence:** `PostingOrchestratorService.php:61` depends on `IRetryPolicy`; no production implementation exists.
**Current state:** Retry is documented but unavailable.
**Done when:** Exponential backoff/max-attempt policy is implemented and tested; posting failures use it.

### FUT-012 — Adapt/wire `ArchiveService` to `IArchiveService` (P1)
**Evidence:** `src/Ksfraser/FaBankImport/Import/Services/Archive/ArchiveService.php:36` is `class ArchiveService` (no interface), exposes `archiveRejected()`/`archiveForInvestigation()`, while `IArchiveService` requires `archive(int, string, string = ''): bool`.
**Current state:** Orchestrator cannot use the existing archive service without an adapter.
**Done when:** An adapter (or interface implementation) maps the existing methods to `IArchiveService::archive()` and is tested.

### FUT-013 — Archive/posting audit/status migrations (P2)
**Evidence:** `STORY_3_4_IMPLEMENTATION_STATUS.md` lists missing archive, GL-posting-audit, and posting-status tables. `sql/migrations/` has only duplicate-table, transactions-table, and `last_matched_ts` migrations.
**Current state:** Posting audit persistence is incomplete.
**Done when:** Idempotent migrations exist for archive, posting audit, and retry/status tracking, with indexes documented.

### FUT-014 — End-to-end posting integration tests (P2)
**Evidence:** `STORY_3_4_IMPLEMENTATION_STATUS.md` Phase 5 lists `tests/integration/TransactionPostingIntegrationTest.php` as not created.
**Current state:** Orchestrator unit tests use mocks only.
**Done when:** Review → archive → post → retry/failure flows run against the real repositories/schema.

### FUT-015 — Wire `PostingOrchestratorService` into production (P1)
**Evidence:** `PostingOrchestratorService` is only instantiated in unit tests (`rg "new PostingOrchestrator"` finds tests only).
**Current state:** The posting workflow is not reachable from the admin/CLI paths.
**Done when:** The orchestrator is constructed by the app/CLI composition root and invoked from the review/posting action, with an integration test.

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
- **Posting eligibility service** — `PostingEligibilityService` exists and has unit tests; the “NOT CREATED YET” note in `STORY_3_4_IMPLEMENTATION_STATUS.md:262` is stale.

## Stale documentation to correct during the docs pass

- `STORY_3_4_IMPLEMENTATION_STATUS.md` — still says `PostingEligibilityService` is not created.
- `PHASE_2_2_SERVICE_IMPLEMENTATION_ANALYSIS.md` — lists parser/validator/transformer/orchestrator interfaces as pending; verify current tree before using it as a source.
- `ARCHITECTURE_REFACTORING_BLUEPRINT.md` — Phase 2/3/4 still marked pending; confirm each item before promoting.
- `ImportUploadForm.php:33` — the namespace TODO is stale (the file is already namespaced); keep only the parser-registry part as FUT-008.
