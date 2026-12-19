# Documentos legais — rascunhos para aprovação do operador (MUNDO-89 / MUNDO-30)

**Nada aqui está publicado.** Publicação e ativação do Google dependem de aprovação do operador e (idealmente) de revisão jurídica.
Origem dos fatos: política publicada em https://mundomasculino12.com.br/privacy-policy/ (atualização 05/12/2026, lida em 14/12/2026) e comportamento verificado do código/laboratório.

Marcação: `[A CONFIRMAR PELO OPERADOR]` = dado que não consta em fonte verificável e **não foi inventado**.
Dados do controlador reproduzidos como estão na política vigente (CNPJ, endereço, canal): conferir antes de publicar.

| Arquivo | Para quê |
|---|---|
| `politica-de-privacidade-v2.md` | Política completa atualizada (substitui a de 05/12/2026) |
| `termos-de-uso.md` | Termos de uso (hoje **não há** página publicada nem link no rodapé) |
| `divulgacao-google.md` | Aviso curto da entrada com o Google (botão/cadastro) e seção para a política |
| `exclusao-e-desvinculo.md` | Como desvincular o Google, excluir a conta e pedir exclusão |
| `google-verificacao.md` | Prontidão para o Google (URLs, domínios, redirect, marca, contatos, passo a passo no Cloud Console) |

## Lacunas técnicas a decidir antes de publicar (verificadas)
- Exclusão: **implementada em 14/12** (`Connector::purge`, cron diário `mm_identity_purge`): apaga a conta do motor e leva a exclusão ao usuário WP (apagadores oficiais + anonimização; testada no lab, pedido preservado). Depende de WP-Cron (sem crontab no servidor) e da retenção de pedidos do Woo (conferir).
- Não existe expurgo automático dos registros de segurança (`audit`); o prazo de retenção está em aberto.
- Texto de crianças/adolescentes, encarregado (DPO), prazo de resposta e foro dependem do operador.
- **Empacotamento:** resolvido por `tools/release_contract.py` (lista de inclusão fechada; `legal/`, `connector/tests/`, `tools/`, evidências e `fake-idp.php` nunca entram; teste negativo no `verify`).
- Prévias para revisão: `preview/*.html`. Pendências consolidadas: `UNRESOLVED-FACTS.md`.
