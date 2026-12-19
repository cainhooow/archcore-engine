# Prontidão para o Google (verificado em 14/12/2026 nas páginas oficiais)

Fontes lidas: diretrizes de marca do Sign in with Google, ajuda do Cloud Console (verificação de marca / app), Política de Dados de Usuário dos Serviços de API do Google, documento OIDC do Google.

## Situação
- Escopos `openid` + `email` são **não sensíveis**: a verificação de aplicativo (vídeo, avaliação de segurança) **não é obrigatória**. A **verificação de marca** é opcional e necessária para mostrar nome/logo na tela de consentimento.
- Sem verificação de marca a tela mostra o ID/projeto de forma genérica; ainda assim a política e os termos públicos são exigidos para publicar o app (status "Em produção").

## Dados para preencher no Google Cloud Console
| Campo | Valor |
|---|---|
| Nome do app | Mundo Masculino 12 |
| Descrição pública | "Loja de moda masculina. O login com Google permite acessar sua conta de cliente usando seu e-mail verificado, sem criar outra senha." |
| Página inicial | https://mundomasculino12.com.br/ (loja real; não só tela de login; deve linkar a política) |
| Política de privacidade | https://mundomasculino12.com.br/privacy-policy/ (v2 publicada; mesma URL na tela de consentimento e na home) |
| Termos de uso | `[URL a criar — hoje não existe; sugerida /termos-de-uso/]` |
| Domínio autorizado | mundomasculino12.com.br (verificar propriedade no Search Console por proprietário/editor do projeto) |
| Origem JavaScript | não usada (fluxo de código no servidor) |
| URI de redirecionamento (exata) | https://mundomasculino12.com.br/?mm-google=callback |
| Escopos | openid, email |
| E-mail de suporte | mundomasculino12@gmail.com *(conferir)* |
| Contato do desenvolvedor | `[A CONFIRMAR PELO OPERADOR — e-mail monitorado; Google envia avisos obrigatórios]` |
| Tipo de usuário | Externo |
| Tipo de cliente OAuth | Aplicativo da Web |

## Passo a passo
1. Console › projeto próprio da loja `[A CONFIRMAR: quem é dono do projeto Google Cloud]` › APIs e serviços › Tela de permissão OAuth.
2. Preencher a tabela acima; escopos só openid e email.
3. Credenciais › Criar ID do cliente OAuth › Aplicativo da Web › URI de redirecionamento exata acima.
4. Copiar ID e segredo → ArchPanel › Sistema › *Entrada com o Google* (segredo é só de escrita; nunca em chat, repositório ou e-mail).
5. Defina `MM_IDENTITY_KEY` no wp-config.php (chave de selagem fora do banco) **antes** de salvar o segredo.
6. Publicar o app (Em produção) só depois de política e termos no ar. Ativar a chave no ArchPanel só com aprovação do operador; modo de identidade precisa ser `enforce`.
7. Marca: usar o botão oficial branco com o "G" colorido; texto em português é permitido (localização), mas os textos PT-BR **não são publicados pelo Google**: usar "Fazer login com o Google" / "Cadastrar-se com o Google" é decisão do operador. Trocar o SVG embutido pelos ativos aprovados (signin-assets.zip da página de marca) antes de ativar.

## Políticas relevantes
- Pedir só o necessário; declarar com precisão quem pede e quais dados.
- Nenhum uso de dados do Google para anúncios, retargeting, corretores de dados ou crédito.
- App dirigido a crianças não deve usar Google Sign-In.
- Mantenha o contato do projeto atualizado; avisos ignorados podem causar perda de acesso às APIs.
