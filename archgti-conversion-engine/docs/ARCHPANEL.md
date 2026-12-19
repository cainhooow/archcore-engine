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
- Busca assistida de produtos/variações (hoje por ID, com o nome como ajuda).
- Se migrar para JavaScript como Cupons, usar `agce/v1` (`options`, `campaigns`, `campaigns/{id}/pause`, `report`, `interests`, `health`) e `wp/v2/agce-campaigns`.
- Prévia responsiva e configuração do GA4 ainda abrem telas nativas do motor.
