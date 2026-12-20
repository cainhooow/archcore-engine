# Contrato de configuração · 20/12/2026

Base de URLs verificada por SELECT em home e siteurl. Caminhos relativos a wp-content/plugins. A opção ausente difere de uma opção salva como falsa.

|Item|Contrato|Produção|
|---|---|---|
|account-manager/custom-account-shortcodes.php:121–126|Carrega conector fora de off, requer vendor/autoload.php|Plugin ativo, modo ausente → off|
|connector/Connector.php:9–25|mm_identity_mode = off, shadow ou enforce. Só enforce permite Google. mm_identity_secret interno gerado pelo motor, 32 bytes aleatórios em hex|Ambas ausentes|
|connector/External.php:10–25|mm_identity_google com on, cid, sec. Todos obrigatórios para ativar. sec selado AES-256-GCM por engine/src/SecretBox.php, chave derivada só de MM_IDENTITY_KEY, prefixo v2:|Opção ausente, sem ID ou segredo nesse contrato|
|wp-config.php|MM_IDENTITY_KEY não vazia obrigatória para enabled(), mesmo que save aceite selo sem ela|Sem referência literal. Includes externos não avaliados|
|archgti-panel2/src/modules/72-customer-identity.php:6–12,69–98|entrada-google, enabled → on, client_id → cid, client_secret → sec. redirect e status somente leitura. ID numérico seguido de hífen e letras minúsculas/dígitos antes de .apps.googleusercontent.com, segredo novo ≥16 caracteres|Código presente, tela não aberta|
|Outros|mm_identity_passkeys independente, MM_IDENTITY_LAB_IDP só local. Não há getenv direto nem constantes de cliente Google nesse fluxo. Site Kit, GIS, Turnstile e Ultimate Member não configuram OIDC|mundom_turnstile presente|
|Início|https://mundomasculino12.com.br/?mm-google=start&purpose=login|Sem handler ativo|
|Retorno único|https://mundomasculino12.com.br/?mm-google=callback|External::redirectUri via home_url('/')|
|GoogleOidc::authorizationUrl|https://accounts.google.com/o/oauth2/v2/auth · code · openid email · S256|Sem origem JS|
|GoogleOidc::exchange / keys|https://oauth2.googleapis.com/token via POST e https://www.googleapis.com/oauth2/v3/certs via GET|Servidor, JWKS em transient por uma hora|

**Correção A2 (R8, verificada em laboratório).** O selo do segredo do cliente usa só `MM_IDENTITY_KEY` (derivação HKDF com domínio próprio `mm-google-client-secret/v2`), nunca o segredo interno do motor. Selos sem prefixo `v2:` (gravados antes da correção) aparecem como "salvo antes da correção: digite novamente" e nunca são decifrados. Sem chave de 32 caracteres ou mais, nada é selado nem gravado. Antes de gravar, o selo é aberto e comparado. O segredo interno é criado uma única vez por `INSERT IGNORE` e relido direto do banco. Testes: `connector/tests/identity-wp.php` (modos key, nokey, otherkey), `connector/tests/run-identity-race.sh`, `connector/tests/identity-http.sh`.
