# Financial contract v1/v2 compatibility

Run `php archgti-panel/tests/financial-contract/consumer.php` for deterministic
synthetic projections. This does not qualify the Conversion Engine producer.

Run `wp eval-file /path/to/producer.php` in the isolated workbench with
`ARCHPANEL_CONTRACT_MANIFEST` pointing to a JSON array. Each row requires `name`,
`order_id`, `expected` (all six exact producer fields with absolute UTC timestamps)
and `projection` (consumer fields). Orders must have
`created_via=archpanel-producer-contract`. No stub is installed. Missing API exits
2 (blocked), never PASS. Reader HTTP and database mutations are rejected. The
runner does not prepare or delete producer fixtures: their owner must clean up.

Prepare with the existing Conversion Engine verifier, not panel meta writes:

| Fixture | Required expectation |
|---|---|
| PAID bound to order, amount, currency, environment and reference | current confirmed |
| Pending/IN_ANALYSIS and explicit refusal | current unconfirmed |
| Identifier absent or inconclusive response | unknown, never refusal by inference |
| No evidence | unknown/missing, null dates |
| Timeout after valid PAID | same state/dates; valid until original expiry; then stale confirmed |
| 429/5xx/invalid response | preserve previous valid snapshot, no TTL renewal |
| Worker restart/new PHP process | same persisted snapshot in CPT and HPOS |
| Expiry boundary / TTL >900 / future timestamp | stale / rejected / rejected |
| Replaced amount/currency/reference/environment/order | never reuse old binding |
| Two attempts (declined then paid), reversed arrival order | preserve valid PAID; no cross-order evidence |
| Manual/local with explicit attestation/revocation | auditable state, no gateway-name inference |
| Partial/full refund | historical confirmation independent of refund dimension |
| processing/completed without provider evidence | unknown/missing |

Capture transition evidence before/after injected provider timeout in the existing
worker, then run producer.php in a new process; a hand-written final snapshot
alone does not prove preservation or persistence. Run both CPT/HPOS, restore HPOS,
remove fixtures. Also require the existing attribution/Marketing regression tests
for consent, purchase deduplication, known-order refund and no backfill automation.
Do not change those independent engines in order to make this runner pass.

The consumer accepts proposed v2 manual until_revoked (original checked_at, null
expires_at) and timed provider evidence (validity=expires, <=900 s). These synthetic
fixtures do not certify an implemented v2 producer. A v1 manual attestation still
expires. Test refunds separately from payment history; reject malformed amounts,
currency/source/date mismatches and unknown net retained values. Native UI QA uses
the real CE API in isolated CPT/HPOS; no manual evidence is created in production.
