# Entrada com Google · operação da Mundo Masculino

**20/12/2026 · NO-GO.** A loja usa o acesso tradicional. A versão instalada contém o fluxo Google, mas não entrega a confirmação em modal nem o cadastro completo. Não ligue para experimentar em produção. O checklist abaixo serve para preparar uma futura mudança aprovada.

## Antes de começar

1. Nomeie responsáveis pelo projeto, suporte, privacidade e recuperação. Use contas institucionais protegidas por MFA, cofre e projetos Google separados para homologação e produção. Garanta HTTPS, relógio sincronizado, saída para os endpoints da [matriz](GOOGLE-LOGIN-CONFIG-MATRIX.md), e-mail transacional e backup restaurável do banco e das chaves.
2. Resolva a [prontidão jurídica e técnica](GOOGLE-LOGIN-READINESS.md). Qualifique uma cópia isolada com dados sintéticos, sem pagamentos, mensagens reais ou segredos de produção. Use a URI que o painel dessa cópia exibe, nunca o retorno da loja para testar a cópia.
3. **Salvar credenciais não ativa o login.** O motor precisa estar em enforce, com clientes sob sua autoridade, a opção Google ligada, ID presente, segredo legível e chave externa definida. Não existe modo Google independente. O modo shadow mantém o WordPress como autenticador. Migrar clientes, promover autoridade e ligar Google são decisões separadas. Não altere o modo diretamente no banco.

## Google Auth Platform

1. No [Console](https://console.cloud.google.com/auth/overview), selecione o projeto da loja ou crie um na organização aprovada. Em Google Auth Platform → Visão geral, use Começar se solicitado. Informe nome e suporte, selecione público externo, informe contato técnico monitorado, leia e aceite os termos com a conta autorizada.
2. Em **Branding**, use o nome comercial validado pelo operador (proposta dos rascunhos “Mundo Masculino 12”). Escolha o e-mail de suporte elegível e confirme o contato de desenvolvedor. Cadastre em Domínios autorizados `mundomasculino12.com.br`, sem protocolo ou www. Confirme propriedade no [Search Console](https://search.google.com/search-console/) com proprietário/editor do projeto. Use a página inicial https://mundomasculino12.com.br/ e a política https://mundomasculino12.com.br/privacy-policy/ depois de revisada. Termos aguardam URL publicada. Não use a prévia. Só envie logotipo aprovado. [Campos de marca](https://support.google.com/cloud/answer/15549049)
3. Em **Audience / Público**, escolha External e mantenha Testing. Em Test users → Add users, inclua contas Google controladas de teste e salve. Escopos básicos de identidade têm exceção à restrição usual de testadores e à expiração de autorização em sete dias. Restrinja acesso no laboratório também. [Regras de público](https://support.google.com/cloud/answer/15549945)
4. Em **Data Access / Acesso a dados**, adicione apenas `openid` e `email` (pode aparecer como `https://www.googleapis.com/auth/userinfo.email`). Atualize e salve. Não adicione profile para tentar obter foto agora. O conector descarta esses dados.
5. Em **Clients → Create client**, escolha **Web application / Aplicativo da Web**. Nome interno sugerido “Mundo Masculino · produção”. Deixe **Origens JavaScript autorizadas** vazio. Em **URIs de redirecionamento autorizados**, adicione exatamente uma entrada de produção e salve.

```text
https://mundomasculino12.com.br/?mm-google=callback
```

6. Copie ID e segredo diretamente para o cofre na criação. Se houver JSON, proteja-o e elimine cópias temporárias. Nunca envie pelo chat. O fluxo é de [servidor web](https://developers.google.com/identity/protocols/oauth2/web-server), sem SDK [JavaScript](https://developers.google.com/identity/gsi/web/guides/get-google-api-clientid). Não cadastre a URL de início como retorno.

## Configuração futura na loja

Após autorização, o responsável técnico deve gerar 32 bytes aleatórios em ambiente privado (por exemplo, `openssl rand -hex 32` sem gravação da sessão) e guardar em cofre. Em `/home/u447830793/domains/mundomasculino12.com.br/public_html/wp-config.php`, antes de carregar wp-settings.php, inserir uma única definição substituindo o exemplo. Nunca versionar o arquivo com a chave real.

```php
define('MM_IDENTITY_KEY', '<SUBSTITUIR_POR_64_CARACTERES_HEXADECIMAIS_ALEATORIOS>');
```

1. Antes de salvar o segredo, confirme chave carregada e inicialização persistente do segredo interno do motor no ambiente aprovado. Abrir a tela administrativa pode instalar tabelas. Salvar antes da inicialização pode invalidar o selo. Não crie constantes de ID ou segredo OAuth.
2. Com permissão manage_options, abra **ArchPanel → Sistema → Entrada com o Google**. Compare a URI exibida. Cole ID do cliente OAuth e Segredo do cliente OAuth. Mantenha “Ativar entrada com o Google” desligado e preserve a opção de passkeys. Salve e reabra. Campo de segredo vazio é esperado. Em branco mantém, um traço isolado apaga. Confira Situação e modo. “Configurado” sozinho não comprova a chave externa nem a aceitação pelo Google.
3. Em homologação, ensaie importação shadow, reconciliação de IDs, promoção autorizada, recuperação e reversão. Teste primeiro a senha em enforce. Só então marque a ativação Google no laboratório. Exija “Ativo”, botão único por formulário, consentimento e retorno à origem. Execute a [matriz de testes](GOOGLE-IDENTITY-ACCEPTANCE-MATRIX.md).
4. Para produção, exija evidências aprovadas, páginas públicas e decisão sobre marca. Em Audience → Publish app, confirme In production e acompanhe Verification Center. Publicar no Google não altera a loja. Faça a transição de identidade somente em janela autorizada com plano próprio MUNDO-230. Após validar senha, checkout e sessões, habilite a opção Google por último, invalide páginas de autenticação em cache e valide em janela privada.

## Conferência e incidentes

- Cliente existente deve confirmar o vínculo e provar posse local. Hoje a mensagem orienta entrar por senha e ir a Minha conta → Segurança → Vincular minha conta. Não crie outro cliente. Cliente novo deve completar credenciais antes de acessar a conta. Essa etapa ainda falta.
- Sem botão ou “em breve”, confira modo, Situação, chave, opção, visitante desconectado, template e cache. Em off a rota pode servir a home. Em shadow também não há handler Google. Em enforce com Google desligado o handler retorna 404.
- redirect_uri_mismatch exige comparar protocolo, domínio, barra, query e projeto. invalid_client exige verificar par ID/segredo e eventual rotação. Em falha de retorno, reinicie em uma aba, confira cookies HTTPS, prazo de dez minutos, relógio, cache e conectividade. Nunca copie URL de callback em chamados.
- Para rotacionar, crie novo segredo no mesmo cliente, mantenha o anterior válido durante o teste quando permitido, atualize o painel, valide ida e volta e retire o antigo. Em comprometimento, desligue e revogue imediatamente. Se o selo ficar ilegível, restaure a chave confiável ou grave novamente sob chave nova. Não altere o segredo interno do motor para rotacionar OAuth.
- Para parar, garanta acesso alternativo aos clientes Google, desligue só Google, mantenha passkeys e vínculos, limpe cache e reteste senha, recuperação e checkout. Em incidente invalide sessões afetadas separadamente. Desligar não encerra sessões nem revoga consentimento. Para remoção definitiva, apague o segredo com traço e retire o cliente no Google após conferir consumidores.
- Para reverter uma promoção do motor, acione o plano ensaiado MUNDO-230 com reconciliação das contas novas, hashes alterados e recuperação assistida. Não basta mudar para off. Não restaure banco antigo sobre pedidos recentes.
