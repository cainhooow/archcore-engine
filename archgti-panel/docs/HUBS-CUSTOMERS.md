# Operational hubs and customer management

Tools and settings organize capability-filtered links captured from actual WordPress menus together with registered extension tools. Search operates on available links, without placeholder destinations. Complete WordPress, WooCommerce and integration settings remain under their native controllers. The reports hub links to native Analytics and legacy reports, keeping their definitions and authorization.

Name search uses a bounded, paginated native WP_User_Query restricted to the customer role and WC_Customer getters; e-mail/ID search delegates to the WooCommerce customer controller. The customer list represents registered store accounts with the customer role; guest purchases remain accessible through orders. Summaries expose name and e-mail only. Authorized detail views provide operational addresses. Privileged accounts are excluded from customer management. Creation and updates use WooCommerce customer REST controllers, with explicit confirmation, object-level native permissions, nonces, request deduplication and revision checks. Roles, passwords and arbitrary metadata are not accepted. Omitted address and integration fields retain their native values.

Diagnostics export contains versions, HPOS status, timezone, registered route IDs and asset sizes. It requires manage_options and a REST nonce, and includes no credentials, fiscal paths or customer records.

The main administration replacement and route adapters are qualified separately in ARCHPANEL-07. Recovery remains available independently of menu visibility.

Continuidade local de 05/12/2026: cadastro oferece e-mail de cobrança separado do
e-mail da conta, com criação/edição/recarga qualificadas no navegador. Busca e
paginação persistem na URL e no histórico. Cancelar uma busca anterior não encerra
o indicador da requisição atual. Validação, revisão concorrente e consulta sem
edição qualificadas em laboratório. A API WooCommerce rejeita apagar billing.email
com valor vazio e preserva o valor anterior; remoção não é funcionalidade oferecida
por este adaptador. Evidência: ../../.codex-work/2026-12-05-administrative-parity/.
