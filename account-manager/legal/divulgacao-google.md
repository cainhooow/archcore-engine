# Divulgação — entrada com o Google (texto para o site e para a política)

**Texto curto (perto do botão e na tela de cadastro):**
> Ao continuar com o Google, o Mundo Masculino 12 recebe o seu e-mail verificado e um identificador da sua conta Google, só para criar ou acessar a sua conta na loja. Não acessamos Gmail, Drive, contatos nem outros dados do Google, e não usamos essas informações para publicidade. Desde que reste outra forma de entrar na conta, você pode desvincular quando quiser em Minha conta › Segurança. [Política de Privacidade] · [Termos de Uso]

**Quadro para a política (mesmo conteúdo da seção 3 da política v2):**
| Item | Declaração (verificada no código/laboratório em 14/12/2026) |
|---|---|
| Escopos | `openid`, `email` (sem `profile`) |
| Dados recebidos | identificador estável (`sub`), e-mail, indicação de e-mail verificado |
| Tratamento transitório | O servidor recebe a resposta OAuth, usa o ID token para validar a identidade e não grava tokens de acesso ou atualização no cadastro. Não solicitamos acesso ao Gmail, Drive ou contatos. |
| Onde ficam | banco da própria loja (tabelas de conta e vínculos) |
| Uso | autenticar e vincular à conta; nada de anúncios, perfilamento ou venda |
| Vínculo com conta existente | nunca automático por e-mail; exige estar logado e confirmar identidade |
| Revogação | Segurança › Desvincular; Google › permissões da conta; exclusão da conta remove o vínculo |
| Último método | o sistema impede remover o único jeito de entrar |
| Responsáveis | Controlador: Mundo Masculino 12. Operador técnico: ArchGTi.Tech responde pelo tratamento técnico e pela proteção dos dados da autenticação Google nos limites do serviço contratado. A infraestrutura de identidade é própria do Mundo Masculino 12. `[A CONFIRMAR: detalhes contratuais]` |
Conformidade: Política de Dados de Usuário dos Serviços de API do Google (uso só para recursos visíveis ao usuário; sem publicidade; sem transferência além do necessário).
