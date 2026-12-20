# Round 5 execution ledger (branch rc42-remediation). I=implemented R=regression-tested Q=qualified D=deployed B=blocked
| Item | I | R | Q | D | Note |
|---|---|---|---|---|---|
| 235 payment x reservation | y | y HPOS/CPT+upgrade | - | - | prod apply of tools/pickup-reconcile.php needs authorization; open: Tracking::email CTA on failed orders |
| 174/209/210/216/172/218/171/219 | y | y | - | - | Plane reopened (210 was already open) |
| 237 Turnstile | y | server y | - | - | browser re-render in Fluid untested; activation needs keys |
| 160/180 | y | y | - | - | 6a0440d; physical push device unproven |
| 181 | y | y | - | - | |
| 190 false green | y | y | - | - | 2db0963; CE has no signing policy (blocker) |
| 236 commercial risk | y | y | - | - | 437514a observation mode; check net diversity after deploy |
| 139 | y | API 8/8+6/6 | - | - | 8074580 integrated mundo139 by patch: do NOT merge that branch |
| 145 | existing | revisions-countries 8/8, api 107/107 | - | - | clicked flow / Visual QA open |
| 156, 165, 166, 193-198, 167, 168, 170 | existing | - | - | - | audit names no code defect; evidence gaps only |
| pre-existing: returns.mjs driver incident test fails on old and new code (not in qualify.sh) | | | | | |

R4 scripts (negative controls) were written against 35be43f and their stubs do not load the new code (no upgrade.php, OrderSet, WP_Error::get_error_message); not patched. Baseline failure evidence = Codex r4 logs + tests/pickup-lifecycle.mjs failing on old code (9 of 13).

## Release 2026-12-19
panel 2.0.0-rc.43 DEPLOYED (rel-panel43b, release 20261219T225640Z; G3 rc43a PASS; qualify fail=0, critical 23/23, matrix 91/112; perf 8/8 requests, total JS 238.5/240 KB). Rollback: python3 ~/mm-deploy-20261219/tools/archdeploy.py --site <public_html> rollback ~/mm-deploy-20261219/rel-panel43b . DB backup in rel-panel43b/backup (customer data): delete after rollback window (also rel-panel43/backup-check artifacts).
Not deployed: core 1.2.0-alpha.37 (Turnstile; needs core storefront gate), mundo-m-auth-form 2.0.13 (no signing policy), CE 0.12.10 (not built/qualified this round).
Production reconcile APPLIED 2026-12-19 23:50Z with operator authorization: #11465 released, 0 stuck after; backup ~/mm-deploy-20261219/reconcile/ on host.
rc.41/rc.42 manifests carried a stale notify schema smoke ('1'); either would have auto-reverted.

## Round 6 (2026-12-19/20) — releases after rc.43
Correction: the earlier line saying CE had no signing policy was wrong; CE was already qualifiable through build_plugin.py/plugin_gate.py.

| Release | Version | State | Evidence | Rollback (host ~/mm-deploy-20261220) |
|---|---|---|---|---|
| rel-core37b | Core 1.2.0-alpha.37 (Turnstile, DISABLED) | Deployed | storefront gate 23 routes/308 reports, 0 violations; rollback rehearsal 0 failures; turnstile-browser.mjs 4/4 | archdeploy.py rollback rel-core37b |
| rel-ce10 | Conversion Engine 0.12.10 | Deployed | hpos/cpt/browser gates; rehearsal 6/6; prod agce_ja_report schema 2, 196 searches since 2026-12-12 | rollback rel-ce10 |
| rel-auth213 | mundo-m-auth-form 2.0.13 (new signed policy) | Deployed | hpos/cpt/browser gates; rehearsal 6/6 | rollback rel-auth213 |

- First Core deploy (rel-core37) rolled back automatically: hard-coded release markers in commerce.css/js were not bumped. release_gate now refuses a mismatch.
- Auth form defect fixed (also present in 2.0.12): a failed login/register redirected to the home page (wp_get_referer() is false when posting to the same page).
- Lab limitation: Cloudflare api.js and Siteverify are stubbed; a real challenge was never exercised.
- Repo sync BLOCKED: `git push origin main` fails (no GitHub credential/SSH key/gh on this host). Local main is ahead of origin/main (8074580).
- Backups containing customer data still on host: ~/mm-deploy-20261219/rel-panel43b/backup and ~/mm-deploy-20261220/rel-*/backup — delete after the rollback window.
| rel-panel45 | ArchPanel 2.0.0-rc.45 | Deployed, superseded | G3 0 failures, 112/112 | rollback rel-panel45 (to rc.43) |
| rel-panel46 | ArchPanel 2.0.0-rc.46 | Deployed, superseded | G3 0 failures, 112/112 | rollback rel-panel46 |
| rel-panel47 | ArchPanel 2.0.0-rc.47 | Deployed (current) | G3 188 routes 0 failures, 112/112, critical 23/23 (after CPT group rerun) | rollback rel-panel47 (to rc.46) |

- rc.44 never published (request budget). First rc.46 G3 refused the package (touch targets in the new renderer).
- rc.47 was deployed while the CPT browser run had 2 timeouts under load (browser.mjs exited 0). Rerun 112/112; browser.mjs now exits non-zero.
- Plane: 139 and 180 done; 166 waiting operator decision (production Elementor). Open executable work: 149 tours/docs; 167/168/170 merchandising (169 looks/kits, calendar, recurrence); 145 leftovers (tax classes, e-mail font/palette; bulk/service flows not re-verified); 161 MySQL concurrency; 193 lock block.
- Customer-data backups now also: ~/mm-deploy-20261220/rel-panel45|46|47/backup. Not deleted (no retention window agreed).

## Round 6 closure (2026-12-20)
- Deployed: Core 1.2.0-alpha.38 (rel-core38, 20261220T060033Z), ArchPanel 2.0.0-rc.49 (rel-panel49, 20261220T074345Z), CE 0.12.10, mundo-m-auth-form 2.0.13. rc.49: G3 190 routes 0 failures; matrix 112/112, 23/23.
- rc.48 failed qualification (help coverage for video-plugin screens) and was never deployed; group e of rc.49 rerun after a harness-only fix (tests/help.php) on the same sealed package.
- Plane: 168, 170 done; 169, 167 in progress; 145, 149 commented.
- Not implemented: guided tours/screenshots/Studio help (149); look auto-suggestion and historical performance (169).
