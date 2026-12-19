# Oportunidades no ArchPanel (CRO-11)

> Para o Codex: tela em `archgti-panel/src/Opportunities.php` (**só apresentação**). Regras, gravação e REST ficam em `archgti-conversion-engine` (agente CRO). Implementada em 04/12/2026 com autorização do operador para alterar o ArchPanel.

## O que mudou no ArchPanel
| Arquivo | Mudança |
|---|---|
| `src/Opportunities.php` | novo módulo |
| `src/Plugin.php` | `registerRoutes()`: rotas `opportunities`, `opportunity` e ação `opportunity-new`, só se `Opportunities::available()` |
| `src/Navigation.php` | `primary()`: posição de `opportunities` depois de Cupons |
| `src/Shell.php` | `assets()`: `operations.css` + `opportunities.css` nas duas rotas (sem o JS de operações) |
| `assets/opportunities.css` | novo; apenas disposição |
| `docs/OPPORTUNITIES.md` | este documento |

A versão do plugin **não** foi alterada (continua 1.1.13 em produção) para não colidir com a 1.1.14 em preparação; o CSS novo usa o sufixo `-cro1`. `NativeAdapter.php` e `extensions-workspace.css` (1.1.14 local) não foram publicados nem alterados. **Ao publicar a 1.1.14, mantenha estes arquivos.**

## Rotas
| Rota | Navegação | Conteúdo |
|---|---|---|
| `admin.php?page=archgti-panel&route=opportunities` | sim | abas `view=campaigns` (padrão), `results`, `audience`, `settings` |
| `...&route=opportunity[&id=N]` | não | criar/editar campanha |

Capacidade em rotas, ação e gravações: `manage_woocommerce`.

## Gravação (no conversion engine, `includes/admin.php`)
| Ação `admin-post.php` | Nonce | Efeito |
|---|---|---|
| `agce_panel_save` | `agce_panel_save_{id}` | cria/atualiza o CPT `agce_campaign` (`_agce_*`, sanitizados por `agce_meta_schema()`) |
| `agce_toggle` | `agce_toggle_{id}` | pausa/ativa e volta à tela de origem |
| `agce_panel_flags` | `agce_panel_flags` | opção `agce_leads_settings` (`enabled`, `interest`, `alerts`, `mint`) |

## Funções do motor usadas pela tela
`agce_campaign_summary()`, `agce_campaign()`, `agce_state()`, `agce_problem()`, `agce_report()`, `agce_interest_summary()`, `agce_preference_summary()`, `agce_lead_settings()`, constantes `AGCE_TYPES`, `AGCE_PLACEMENTS`, `AGCE_INTEREST_TYPES`, `AGCE_PREFERENCES`.

## Raciocínio anterior
Primeira versão: sem tocar no ArchPanel (havia trabalho não publicado do Codex), tela no próprio motor registrada pela Extension API 1. Substituída pela versão nativa após a autorização; o histórico está comentado em `Opportunities.php`, `Plugin.php`, `Shell.php` e `admin.php`.

## Evolução sugerida
- Se migrar para JavaScript como Cupons, usar `agce/v1` (`options`, `campaigns`, `campaigns/{id}/pause`, `report`, `interests`, `health`) e `wp/v2/agce-campaigns`.
- O item clássico WooCommerce → Resultados de campanhas continua no menu nativo.

## 04/12/2026 — seletores, prévia, duplicação e Analytics (motor 0.8.0)
| Arquivo do ArchPanel | Mudança |
|---|---|
| `assets/opportunities.js` | **novo**: seletores `.agce-picker` (busca paginada, miniatura, estoque, chips) e prévia na Modal API (`[data-agce-preview]`) |
| `src/Opportunities.php` | `picker()` substitui campos de ID e `<select multiple>`; `terms()` removido; ação Duplicar; cartão Google Analytics 4 (`analytics()`) no lugar do link para a tela clássica |
| `src/Shell.php` | enfileira `opportunities.js` e `ArchPanelOpportunities` (URL da busca e nonce); sufixo `-cro2` |
| `assets/opportunities.css` | estilos do seletor e da prévia |

Serviços no motor (`includes/catalog-search.php`): `GET agce/v1/search?type=product|variation|category|brand&q=&page=&parent=` (`manage_woocommerce`, 20 por página), `agce_pick_item()`, `agce_duplicate_campaign()` + `admin-post agce_duplicate`, `agce_ga4_health()`, `admin-post agce_panel_ga4`. O valor gravado continua o mesmo CSV; sem JavaScript o campo de texto aparece. Dependência opcional: Modal API (sem ela a prévia abre em nova aba).
Versão do ArchPanel **ainda 1.1.13**: ao publicar a 1.1.14, incluir `assets/opportunities.js`.
