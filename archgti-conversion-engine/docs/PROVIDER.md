# Fornecedor de tecnologia (contrato)

Opção `agce_provider`, separada de `agce_business` (lojista). Consumidores usam somente as funções, sempre com `function_exists`:

- `agce_provider()` — dados efetivos (padrões oficiais da ArchGTi.Tech quando nada foi salvo).
- `agce_provider_on($place)` — `footer, about, contact, account, errors, email_transactional, email_marketing, login, admin, chat`.
- `agce_provider_signature()` (telas), `agce_provider_email_signature()` (texto do link = domínio de destino), `agce_provider_links()`, `agce_provider_help($class)`.
- `agce_provider_save($input)` — única gravação; devolve `true` ou `WP_Error`.

Nunca direcionar atendimento comercial ao fornecedor. A assinatura de marketing continua literal (Marketing); aqui só é ligada/desligada.
`wp-content/maintenance.php` é gerado por `agce_provider_maintenance_sync()` e só é alterado se tiver a marca própria.
