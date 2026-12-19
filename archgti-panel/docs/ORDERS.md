# Orders and fulfillment

Orders use native WooCommerce REST controllers and CRUD under CPT or HPOS. The responsive list supports native search, status and date filters, pagination and browser history. Details expose selected operational fields only; raw order metadata and fiscal storage paths are never serialized.

Details and notes are independent requests. Summary, items, payment and addresses become usable as soon as their native data arrives; historical notes retain their contextual skeleton until their own query finishes. Refresh preserves completed content. List skeletons follow table/card geometry, respect reduced motion and are not timed demonstrations.

Status changes require native global and object capabilities, a REST nonce, an explicit confirmation, an optimistic revision and a request identifier. WooCommerce performs status hooks, inventory changes and notifications. ArchPanel never invokes a payment gateway or implements stock mutations. Direct refunds and checkout-draft transitions require the original native workflow. A trusted extension may restrict the available transitions with `archpanel/order_transitions`.

Internal notes use the native notes controller. Manual orders are created pending, from existing simple products, with native prices/totals. Variable items, shipping calculations, tax overrides, payment/refund actions and integration-specific fields remain available through the explicitly labeled complete editor.

The NFE adapter uses the existing protected attachment URL filter only after checking the order-document association. Upload and sending remain in the NFE plugin's original metabox and form. The storage boundary, session checks and document nonce remain owned by NFE-01. Carrier-specific actions use their native order controls; no third-party source or metadata is rewritten.

Mutation deduplication stores short-lived user/request results and an atomic object lock in WordPress options/transients. Completed requests are not repeated. Stale revisions return 409. Failed operations ask the operator to verify current state. A scheduled 15-minute lock cleanup covers interrupted PHP requests; administrators can always use native fallback.

Staging uses synthetic operators, orders, products and fiscal PDFs. Mail is intercepted and outbound HTTP blocked by an unshipped test harness. The harness creates the private directory outside the web root required by the existing fiscal plugin; it does not weaken its protection.

## Payment confirmation visibility (local candidate, 2026-12-04)

The order capability check precedes `FinancialConfirmation::read`. This presentation
adapter consumes only the proposed local-only `agce_financial_confirmation_read`
interface, documented in [FINANCIAL-CONFIRMATION.md](FINANCIAL-CONFIRMATION.md).
It never falls back to synchronous Marketing/provider verification. The producer
is not implemented yet: current integration returns unknown/missing until the
Conversion Engine owner supplies it. This is an explicit integration dependency.

`payment_confirmation` preserves state/label and adds evidence_state, freshness,
freshness_label, checked_at and expires_at. Stale evidence is presented as unknown,
separately from its historical result. Unknown is not a declined payment. Refunds
remain separate WooCommerce operational data. Lists and dashboard perform no
financial verification. Neither WooCommerce status nor paid date establishes proof.

Earlier evidence (20 checks per CPT/HPOS; 24 browser combinations) belongs to the
previous synchronous consumer. New contract evidence is kept in
`.codex-work/2026-12-04-financial-contract/`. Provider fixtures qualify only the
consumer. Official sandbox and coordinated producer migration remain outstanding.
No production release was made.
