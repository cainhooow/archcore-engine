# Catalog, inventory, media and coupons

## Product creation

“New product” offers two actual workflows. Manual creation opens the existing complete WooCommerce editor. Guided creation uses five mobile-first stages: type, basic information/categories, pricing/stock/attributes, images and final review. Simple and variable products use native WooCommerce product/variation REST controllers.

A new guided product is first persisted as a draft. Variation batches are acknowledged before optional publication. Partial failures keep the existing product and expose a link to review it; a failed variation batch never becomes a successful publication. A single creation request can be replayed without creating another parent product. Guided generation is bounded at 50 combinations; larger or specialized configurations use the complete editor.

## Editing and inventory

The responsive catalog supports native search, status, stock and type filters, pagination and confirmed visibility changes for up to 20 selected products. Inventory links open the corresponding quantity fields or variable product sections.

Edits submit changed fields only. Third-party metadata, advanced descriptions, shipping fields, default attributes and unused restrictions are preserved. Parent product updates carry a revision check. Existing variations are fetched in pages of 20 and edited through expandable sections. Unsaved changes are protected across navigation. Unsupported product types open an explicit complete-editor workflow.

## Media

Uploads use authenticated WordPress media REST, with measured byte transfer progress followed by native server processing. Each image keeps its own preview skeleton until its actual load event. Existing previews are retained while later files upload. The native media library remains available for selection. Product galleries contain attachment IDs; remote sideload URLs and fiscal attachments are rejected by the ArchPanel write adapter.

## Coupons

Listing, search, pagination, creation and editing use the native coupon controllers. Codes, types, amounts, expiration, limits and common restrictions have responsive controls. Creation and updates require confirmation. Advanced product/category/email restrictions retain their values and remain editable in the complete native editor. Omitted metadata is never reset.

## Security and boundaries

Native capabilities are checked globally and per object, with REST nonces and request deduplication. Product and variation fields are allowlisted; the native controller retains schema/business validation and CRUD hooks. No stock SQL, payment processing or coupon calculation is implemented here. All mutable qualification uses synthetic fixtures and intercepted mail in staging.

Native media selection was additionally qualified in PT-BR, in both themes and at mobile/desktop widths. The adapter corrects the native tab/toolbar geometry after adopting border-box controls, preserves the native image selection mechanism, and themes the filename overlays introduced in WordPress 7.1. No media or third-party source file is changed.

## Continuidade administrativa — 05/12/2026

“Lista completa” no catálogo e no estoque preserva os filtros aplicados de busca,
status, tipo e disponibilidade ao abrir as ações avançadas nativas. A limpeza de
filtros e o histórico atualizam o link. A lista nativa começa na primeira página,
pois sua quantidade de itens por página pode diferir da lista dedicada. Resultado
filtrado e disponibilidade de edição em lote qualificados em navegador; controlador
de edição em lote preservado, sem nova execução da mutação. Evidência:
../../.codex-work/2026-12-05-administrative-parity/catalog.json.
