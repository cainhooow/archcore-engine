# Canonical deployment entrypoint and release governance (English, 2026-12-09 order; legacy PT-BR text below is kept as history)

## Single entrypoint
`plugins/.codex-work/cro-claude/deploy/archdeploy.py` (copied with the release to a folder outside `public_html`). Flow: `build.py <label>` -> `archdeploy.py preflight` -> `backup-check` -> `deploy` (operator authorization) -> `rollback` if needed.
`deploy` and `preflight` verify a **signed Ed25519 G3 attestation** (`release_gate.py verify`) twice, the second time immediately before publishing. No flag or environment variable skips it
(`test_no_flag_or_environment_skips_the_gate`). `mkrelease.py --no-visual-gate` only records a waiver and yields a package that `archdeploy` still refuses.
Rollback does not need a gate by design.

## Legacy scripts
Historical copies (`archdeploy.py` rc19-rc24 and earlier, `release.py`, `publish.sh`, `deploy*.sh`, old `rehearsal.sh`) are quarantined by `quarantine_legacy.py`: the original bytes are kept as `<name>.legacy-evidence`
(mode 0444, sha256 in `LEGACY-QUARANTINE.json`) and the original name is a stub that exits 2 pointing here. Pending (needs the operator's SSH session): the same quarantine for `~/mm-rc*` folders on the production host.

## Trust boundaries and key protection
- Private signing key: `~/.config/archgti/release-gate-ed25519.pem`, mode 0600, outside every repository and artifact; never copied into a release, lab or log. The matching public key is pinned in `release_gate.py` (`PROD_PUBKEY`; verified equal to the private key on 2026-12-09).
- A lab key (`ARCHDEPLOY_LAB=1`, `ARCHDEPLOY_LAB_PUBKEY`) can only produce `environment=lab` attestations, refused in production mode; adapters/faults are lab-only.
- The attestation binds: canonical manifest hash, final file-map hash of the plugin, the three G3 `gate.json` (desktop/mobile/webkit), the qualified runtime hash, environment and `not_after` (<=24 h).
- Residual risk (documented, not hidden): whoever can read the private key *and* fabricate a self-consistent set of gate reports can still sign. The signer re-derives the runtime hash from the candidate tree and re-runs `gate.cjs` on each profile, but gate reports are produced by the same user account. Mitigation path: keep the key on a separate account/hardware token and have the signer re-run the G3 itself (tracked in Plane).

## Qualification requirements per independently deployed plugin
The G3 run hashes **only the archgti-panel2 runtime**; its gate says nothing about other plugins. `release_gate.QUALIFIABLE = {archgti-panel2}`; every other plugin fails closed with "no qualification policy" (`test_core_and_other_plugins_have_no_production_signing_path`). There is no bypass for non-ArchPanel releases. To make a plugin signable, all of the following must exist and be bound to *that plugin's own runtime hash*:
1. G3 visual gate (desktop + mobile + WebKit) run against a snapshot of the candidate, for storefront-facing plugins (`STOREFRONT` in `mkrelease.py`: core, conversion-engine, wishlist, reviews, consent, ...).
2. PHP lint of the whole tree; plugin test suite green on both HPOS and CPT order storage (api suite for Core/CE; checkout and payment flows for Core).
3. Migration rehearsal and rollback test (`tests/rollback.mjs` equivalent) against a lab built from the production baseline.
4. Backup verification (`backup-check`) and immutable snapshot of the candidate (hash recorded in the manifest).
5. Entry added to `QUALIFIABLE` plus a `PLUGIN_RUNTIME_TOPS` entry, with a test that an incomplete or foreign gate is refused.
archgti-mundom-core became qualifiable on 2026-12-11 (MUNDO-220): `POLICY` in `release_gate.py` binds a single Chromium storefront run (archcore-studio visual-qa, 14 widths; no WebKit profile) to the core runtime hash (src, assets, templates, main file) recorded at run start and end. Still required before signing: items 2-4 above. CE, Wishlist, Reviews, Marketing remain non-deployable through the canonical path.

Account Manager became qualifiable on 2026-12-14 (MUNDO-227..230): `QUALIFIABLE` + `SUITE_PLUGINS['account-manager']` bind three profiles (`engine`, `connector`, `rollback`, gates under `cro-claude/plugin-gates/<label>-<profile>/`, produced by `account_manager_gate.py`) to the runtime hash of the RELEASE-CONTRACT tree (`account-manager/tools/release_contract.py build`: runtime only, no tests/evidence/legal/dev files, vendor rebuilt `--no-dev --classmap-authoritative`). `engine`: contract verify, dev==package diff, composer audit, lint on PHP 8.2/8.3/8.5, engine suites + real MariaDB. `connector`: MM_IDENTITY_KEY contract + lab suites (lab, Google, checkout, passkey) on the contract tree. `rollback`: `connector/tests/schema-rollback.sh` (production 2.4.2 -> 2.5.0 shadow/migrate/promote -> `Migration::rollback` -> 2.4.2, users and login intact, DB snapshot restore). Package with `build_plugin.py account-manager <label> --base <production copy> --tree <contract tree>`; the smoke asserts version, package completeness, mode off and Google off, and does NOT require the connector to be loaded (it is dormant in mode off). Tests: `test_account_manager_needs_engine_connector_rollback_bound_to_its_own_runtime`. Rollback rehearsal of a real package: lab-signed with a throwaway key (`build*.py --environment lab --key`, `ARCHDEPLOY_LAB=1`, `ARCHDEPLOY_LAB_PUBKEY`), see `final232b/rehearsal-panel.sh`.
Gotcha: `build.py` keeps the previous release's Core pin; after Core alpha.33 the next panel build needs `--core-version 1.2.0-alpha.33` or smoke 3 fails in production and reverts itself.

# Publicação fail-closed (INFRA-02)

Substitui `release.py`/`publish.sh` para publicações novas. Os antigos permanecem só para reverter releases já feitas.

## Causa da falha anterior
O PHP do host bloqueia `exec`, `shell_exec`, `popen` e afins, e `wp db export` falhou sem interromper a publicação.
`archdeploy.py` chama `mariadb-dump` direto (conferido em produção, somente estrutura: 148/148 tabelas, com marca de conclusão).

## Uso
1. Copie a produção do plugin para uma pasta `base/` (é o que o preflight compara; documentação inclusive).
2. Gate Visual QA (obrigatório para plugins da vitrine, ver `STOREFRONT` em `mkrelease.py`):
   `node ../archcore-studio/visual-qa/run.js <rótulo> [--base=<laboratório>]` e `node ../archcore-studio/visual-qa/gate.js <rótulo>`.
   Exceções intencionais (camadas fixas, overlays, trilhos/carrosséis com rolagem) ficam documentadas em `visual-qa/exceptions.json`.
2b. `python3 mkrelease.py /tmp/rel --plugin <local> --base base/<plugin> --extra spec.json --visual-gate ../archcore-studio/visual-qa/reports/<rótulo>/gate.json`
   (sem gate aprovado com menos de 24 h o pacote não é montado; dispensa só com `--no-visual-gate "<motivo>"`, gravada no manifest)
3. Envie `rel/` e `archdeploy.py` para uma pasta fora do `public_html`.
4. `python3 archdeploy.py preflight rel --site $HOME/domains/<dominio>/public_html`
5. `python3 archdeploy.py backup-check rel --site ...` faz e valida o backup completo sem publicar (a cópia é apagada; fica `backup-check.json`).
6. `python3 archdeploy.py deploy rel --site ...` (exige autorização do operador).
7. Reverter: `python3 archdeploy.py rollback rel --site ...`

Depois de publicar assets, continue conferindo o CDN com `../verify-assets.sh`.

`spec.json`:
```json
{"migration": {"type": "additive", "option": "agme_db", "from": "6", "to": "7", "tables": ["agme_scenarios"]},
 "required_tables": ["wc_orders", "agme_contacts"],
 "smoke": [{"wp_eval": "echo agme_settings()['mode'];", "expect": "test"}]}
```

## Garantias
| Situação | Resultado |
|---|---|
| dump com erro, vazio, truncado ou sem uma tabela | aborta, nada muda |
| arquivo de produção diferente da base (inclusive `.md`) | aborta; aceitar só declarando o hash em `accepted_drift` |
| candidato alterado ou com erro de sintaxe | aborta |
| disco insuficiente, trava ocupada, migração não aditiva, esquema inesperado | aborta |
| versão nova montada fora do ar | a pasta do plugin é trocada por renomeação, nunca arquivo a arquivo |
| falha na troca, na migração ou no smoke | arquivos revertidos automaticamente |
| processo morto no meio | próximo deploy é recusado até `rollback` |
| arquivo editado por outra pessoa depois do deploy | rollback recusa sobrescrever |

## Limites
- A troca usa `renameat2(RENAME_EXCHANGE)` quando disponível (sem intervalo); sem ela, volta às duas renomeações, em que o plugin some por um instante.
- OPcache (`validate_timestamps=1`, `revalidate_freq=2` lidos pela CLI; a web pode diferir): por alguns segundos um processo pode misturar
  bytecode antigo e novo. Chamada a função de arquivo novo, feita por arquivo já existente, deve usar `function_exists`; assinaturas só ganham parâmetros opcionais.
- O banco nunca é restaurado automaticamente (perderia pedidos novos). Restauração manual, com a loja em manutenção:
  `gunzip -c rel/backup/database.sql.gz | mariadb <banco>`.
- Tabelas criadas por migração aditiva permanecem após o rollback.
- O backup contém dados de clientes: fica em `rel/backup/` (0600), fora do `public_html`; apague quando não for mais necessário.
- O dump com dados ainda não foi executado em produção (só a estrutura).

## Testes
`python3 -B -m unittest test_archdeploy` (falhas, interrupção e rollback em pasta temporária).
`rehearsal.sh` ensaia com WordPress, WooCommerce e MariaDB reais, incluindo restauração do dump.

## Account Manager: downgrade guard (R3, 2026-12-16)
`archdeploy.py` guards every restore (manual and automatic) of a release containing `account-manager`, SQL only:
it takes the connector purge lock and refuses while any account is `purging`, a worker lease is fresh, or
`mm_identity_mode` is not `off`. Recovery: with the NEW code installed run `Connector::purge()` until no row is
`purging`, set the mode to `off`, then `rollback`. A blocked automatic revert stays open (`rollback-blocked`).
Rehearsal (HPOS and CPT): `final233am/rehearsal-am-251c.sh hpos|cpt`.

## Exact inventory check (read only)
`verify_inventory.py <release-dir> <site-root> [--before]` compares every file on the host with the signed manifest.
Never use a WooCommerce tree below `woocommerce_min` (11.3.2) as lab, deploy or rollback input.

## Post-deploy content verification and the Core release sync (MUNDO-234, 2026-12-19)
- A purge hook returning proves nothing. LiteSpeed delivers a purge as a response header (dropped if headers are already sent) or as a stored queue that only leaves on a LATER uncached PHP request; cached pages never run PHP. Reproduced in `qualification/ols-lab` (OpenLiteSpeed + LiteSpeed Cache 7.9.4).
- Core `Invalidator` (alpha.36): states requested → acknowledged → verified | stale | failed; `archgti_mundom_asset_release` is written only on verified (HTML meta `agm-release`, CSS `--agm-release` in commerce.css, JS `agmRelease` in commerce.js, all of which MUST equal `ARCHGTI_MUNDOM_VERSION`: `tests/cache-scope.php` enforces it, so bump all three on every Core release). Max 4 purge requests, lock, loopback requests never start work, verification runs in cron/post-response, never on the visitor path. JS marker only exists where commerce.js loads (storefront pages), so verify URLs are home and shop.
- Pipeline: manifest `content_verify` (urls, release, origin_resolve, wait_s, fallback_purge) makes `archdeploy deploy` kick an uncached request, then compare normal URLs on CDN AND origin; at most ONE contingency `wp litespeed-purge all`; failure rolls back and the rollback is verified the same way (`verify_reverted`). Add this block to the spec of every Core release; omit it for panel/AM releases and for lab rehearsals (no public URL).
- Stages `core-cache-ols` (17 assertions, real OLS) and `unit-gate` (`test_content_verify`) are part of the canonical qualification.
- Candidate packages for the panel must not contain development paths (`.github` etc.): prune them in the candidate copy and re-run G3 on it (the G3 runtime hash covers the whole src tree). The main `qa-snapshot` must equal the candidate before `build.py`.


### Route asset contracts and the performance gate (MUNDO-190, 2026-12-19)
- `content_verify.urls` accepts plain URLs (HTML+CSS+JS required: storefront default) or route contracts from `content_contracts.json`:
  `assets.css|js` = `required` | `absent` (absent by design; any release marker there is reported stale, never "absent") | `any`; `private: true` fails if the
  response looks shared-cached (`x-litespeed-cache: hit`, `cf-cache-status: HIT`, public Cache-Control), so account/cart/checkout never leak across sessions;
  `status` allows a by-design redirect (anonymous checkout 302). The HTML `agm-release` meta is required on every 200 route (it is emitted dynamically by `wp_head`).
  Measured contracts: home/shop css+js required; product/cart/account css required, js absent (commerce.js is storefront-only); checkout 302 or any.
  Copy `routes` and `origin_resolve` into the release spec's `content_verify`. Contracts are anonymous GETs: no session cookies, no writes.
- `release_gate sign` for `archgti-panel2` (production) now REQUIRES the panel performance evidence (`archpanel2/tests/performance.json`, or `--perf`):
  every check ok, same dist fingerprint and version as the candidate, <24 h. A failed check blocks signing unless `--waiver FILE` names this release
  label, exactly the failed checks, a reason and `operator_approved: true`; the waiver is stored in the signed attestation and `verify` rejects any
  production panel attestation without the evidence or with a failure not covered by it. Pass `--perf/--waiver` through `build.py`.

### Third-party (vendor) release workflow (MUNDO-46, 2026-12-19)
Vendor plugins cannot be signed by `release_gate`, so each update has its own fail-closed evidence record (`vendor_release.py`, tests in `test_vendor_release.py`):
1. **Provenance**: zip from `downloads.wordpress.org`, sha256 pinned, and compared with a FRESH download (`collect --official`); header version must equal the release version. (2026-12-19: the Codex bundle of CFE 2.2.1 did NOT match the official zip; the official one is the pinned baseline.)
2. **SBOM**: composer components from the zip (runtime vs dev shipped), file-map digest.
3. **Advisories**: every advisory classified `not-applicable | applies-fixed-by-update | unresolved-pending-operator | accepted-residual` with rationale. `accepted-residual` is valid ONLY with the operator's `acceptance {by, at, advisory}`; an unfixed advisory is `unresolved-pending-operator` and the approval must explicitly acknowledge it (`approve --ack-unresolved`). Never presume risk acceptance. Embedded vendor dependencies are never patched by hand.
4. **Compatibility**: `ols-lab/vendor-lab-run.sh` with `LAB_PROFILE=prod85` (PHP 8.5.14 + WP 7.2 + Apache + MariaDB, same PHP patch as production; `ols83` is the OpenLiteSpeed cache lab). Baseline (production version) → upgrade → rollback, each with storefront/REST/checkout/COD order/shipping rates/Elementor data/admin smoke, DB table+option diff, PHP-fatal log delta, HPOS and CPT (`ORDERS=cpt`, mode recorded from the real option).
5. **Migration/rollback**: tables left after rollback require an explicit decision; rollback must pass.
6. **Operator approval** per package (`vendor_release.py approve`), bound to the zip sha256; one vendor at a time.
7. **Deploy executor** (`vendor_deploy.py inventory|deploy|rollback|recover <release-dir> --site <wp-root>`; tests `test_vendor_deploy.py`, lab rehearsal `ols-lab/vendor-deploy-rehearsal.py`). The release dir holds `record.json` (collected with `--baseline-zip` = the OFFICIAL zip of the version installed in production), `package.zip` and `acceptance.json` (`{checks:[{name,url,contains,absent}|{name,wp_eval,expect}]}`; at least one `wp_eval` check is mandatory because cached pages can pass on old HTML). Flow, each step in `execution.json`/`journal.json`: record problems at stage `deploy` (approval bound to the zip sha256, evidence <= 14 days, advisories acknowledged) -> package sha + header/filemap -> installed version AND tree digest equal the approved baseline (any drift, e.g. a plugin writing into its folder, aborts before touching anything) -> migration assessment -> acceptance on the baseline -> verified backup -> atomic folder exchange (renameat2; fallback two renames healed by `recover`) -> installed inventory + still-active check -> acceptance on the new version -> any failure after the swap restores the plugin FILES from the backup and re-verifies digest, activation and acceptance; a rollback that cannot be verified leaves the deploy OPEN (`rollback-failed`) and blocks every other deploy. The DB dump is disaster recovery only (never auto-restored: it would lose orders). Lab fault points (`VENDOR_DEPLOY_FAULT`, `ARCHDEPLOY_LAB=1` only): `before-exchange`, `between-renames`, `after-exchange` (SIGKILL). Production needs the SSH credential in the environment only; the executor never stores it.
Not covered by the lab: real payment gateways (PagBank), Google for WooCommerce with a connected Merchant account (needs an operator test account; unrelated to the disabled identity/Google login), live shipping carriers.
