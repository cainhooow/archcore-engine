# Ciclo da conta · contrato proposto

## Hoje

Em account-manager/connector/External.php::callback, exchange precede a resolução. O par lógico é google + sub após validar os dois formatos do mesmo emissor. Não há armazenamento do iss literal. Conta vinculada segue o sub mesmo com e-mail Google alterado, sem sobrescrever cadastro local. Se o e-mail já pertence a um cliente e o sub é novo, email_exists ou Engine::loginExternal retorna conflito. O aviso mm-g=exists orienta senha e Segurança. Não há modal ou continuação da prova anterior.

Account.php::confirmed e ações link-google/unlink-google exigem confirmação, com senha se existente ou autenticação recente para conta sem senha. Engine::linkExternal exige sessão fresca, autoridade, atividade, provedor verificado e vínculo único. Não confere se o e-mail do provedor pertence a outra conta local nesse caminho. A sessão do início deve sobreviver ao retorno. Cancelamento antes da troca não cria vínculo.

Em Engine.php:301–309 o cadastro Google cria conta ativa, vínculo e potencial sessão. External::wpUser reutiliza ID por vínculo wordpress ou cria customer com login derivado do e-mail e senha WP aleatória. Falha de criação ou inserção pode deixar registros parciais. Não há onboarding retomável. O motor não recebe senha nesse cadastro. Connector::syncCredential → Engine::adoptAuthorityHash:141–147 ignora ausência de credencial. Engine::resetPassword:199–204 atualiza linha existente. Não prometer acesso por senha após um reset nessa situação.

Engine::unlinkExternal recusa remover último método contado, ignora vínculo wordpress, notifica e revoga outras sessões. Contagem de passkeys ou outros provedores não garante disponibilidade. Desvincular não apaga pedidos, encerrar sessão não sai do Google, revogar acesso no Google não encerra automaticamente sessões da loja. Distinguir falha transitória de revogação. Oferecer senha e recuperação verificadas, sem excluir vínculo por erro de rede.

## Máquina proposta

```mermaid
flowchart TD
 A[Visitante] --> B[OIDC pendente]
 B --> C{Prova válida}
 C -->|não| X[Encerrado sem alteração]
 C -->|sub vinculado| D[Checar cliente e MFA]
 C -->|email ocupado| E[Confirmação no modal]
 E --> F[Prova local e MFA]
 F --> G[Vínculo único no mesmo ID]
 G --> D
 C -->|novo| H[Intenção de cadastro]
 H --> I[Credenciais]
 I --> J[Perfil]
 J --> K[Dados ou pular]
 K --> L[Endereço ou pular]
 L --> M[Confirmação atômica]
 M --> D
 D --> N[Sessão nova e retorno]
 E -->|cancelar| X
 H -->|expirar| X
```

Em qualquer etapa pendente, cancelar ou expirar invalida a intenção e limpa dados temporários. Conflito de sub, conta suspensa, staff ou identidade divergente encerra sem fusão. E-mail alterado nunca transfere o vínculo. Mesmo sub válido continua apontando ao ID original. Para editar e-mail local, verificar novo endereço e unicidade antes de alterar WP e motor. Notificar endereço anterior.

## Persistência e concorrência propostas

- Separar transação OAuth de intenção pós-validação. Armazenar no servidor hash de identificador aleatório, propósito, vínculo ao navegador e sessão, emissor canônico, sub, referência ao cliente quando aplicável, destino permitido, referência Woo, etapa, versão, expiração absoluta proposta de 10 minutos e consumo. Minimizar e proteger dados transitórios. Não guardar tokens Google, senha aberta, CPF ou foto em logs. Preferir recolher senha no fim se não puder manter apenas derivação segura temporária.
- Consumir state por operação condicional única antes da troca. Usar POST com CSRF, origem, limite e versão por etapa. Retomada apenas no navegador autorizado dentro do prazo. Em nova aba não substituir silenciosamente uma operação em andamento. No vencimento descartar o rascunho e pedir novo OIDC.
- Revalidar sob bloqueio por conta e identidade. Restrições únicas para emissor/sub, conta/provedor, ID WP, login e e-mail normalizado. Reservar e confirmar em transação quando suportado. Para efeitos Woo fora da transação, usar operação idempotente com registro de progresso, reconciliação e compensação apenas das criações próprias ainda não utilizadas. Bloquear acesso até confirmação de ambas as projeções. Adiar notificações e cookie até sucesso. Repetição retorna resultado seguro sem nova sessão.
- Preservar ID WP comercial, pedidos, endereços, preferências e perfil. Manter sessão de carrinho por referência interna, mesclar uma vez conforme política Woo e recalcular totais. Não reapresentar pagamento ou pedido automaticamente. Desvinculação e remoção de fatores devem usar o mesmo bloqueio e provar alternativa utilizável.
