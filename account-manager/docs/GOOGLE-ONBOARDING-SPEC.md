# Experiência proposta · sem implementação

## Retorno e confirmação

Após validação no servidor, devolver 303 para a página de origem permitida e limpa. Cookie opaco exclusivo de retomada, Secure, HttpOnly, SameSite=Lax e prazo curto. Usar no-store, private e Referrer-Policy no-referrer. Não transportar dados pessoais, identificadores de cliente, tokens ou intenção na URL, HTML compartilhado, storage ou analytics. Antes de renderizar tags de terceiros, excluir a rota de captura. Consultar o estado por POST de mesma origem com CSRF e resposta mínima privada. Sem JS, oferecer página equivalente no mesmo layout.

Usar modal-api/assets/js/modal-api.js:28–80, window.ModalAPI.create com id estável, title, body, footer, onOpen e onClose, e open/close conforme estado. Evitar abertura duplicada ao atualizar modal existente. Usar template controlado e textContent para dados dinâmicos. Não interpolar claims como HTML. Reutilizar foco e restauração da API. Ao fechar, cancelar no servidor salvo se a transição já foi confirmada.

**Título** “Vincular sua conta Google?”  
**Texto** “Você já tem uma conta na loja. Confirme seu acesso para continuar com os mesmos pedidos e endereços.”  
**Ações** “Confirmar acesso” e “Cancelar”. Exibir formulário local existente, recuperação, Turnstile onde aplicável e MFA. Exigir prova nova da conta exata, verificar novamente sub e conflito antes de gravar. Recuperação que ultrapasse o prazo exige reinício. Em Segurança, mostrar qual método será adicionado, exigir prova atual e confirmar resultado no mesmo contexto.

## Cadastro Google

|Etapa|Campos e comportamento|
|---|---|
|1 · Acesso|Mostrar e-mail verificado, sugerir usuário editável, validar unicidade no servidor sem enumerar clientes. Senha e confirmação com política local e gerenciador de senhas. Garantir credencial do motor e compatibilidade WP pela camada autorizada. Não abrir sessão de cliente.|
|2 · Perfil|Preencher somente dados realmente recebidos. Hoje apenas e-mail. Nome e foto Google exigem decisão de escopo profile, revisão de divulgação e nova leitura de claims. Sem foto, usar avatar padrão. Oferecer manter, substituir ou remover. Validar mídia, tamanho e tipo, remover metadados, evitar carregamento remoto rastreável. Persistir preferência explícita no perfil existente, inclusive remoção. Nunca repor no login.|
|3 · Dados pessoais|CPF e telefone opcionais com validação do checkout brasileiro. Confirmar e-mail atual ou propor novo. Só substituir após verificar posse e revalidar conflito. Pular mantém e-mail validado e não grava vazios.|
|4 · Endereço|CEP, rua, número, complemento, bairro, cidade e UF. Permitir pular e digitação manual em falha de CEP. Não exigir endereço para criar conta. Validar entrega no checkout. Concluir uma vez e retornar ao destino.|

Usar WC_Customer, setters e metadados já registrados no Woo, billing_cpf, billing_phone, billing_postcode, billing_address_1, billing_neighborhood, billing_city e billing_state conforme schema ativo. Não duplicar perfil no motor. Ver mundo-m-autocomplete-cep/assets/js/autocomplete.js:4–13, que seleciona billing_address_2 como número, enquanto woocommerce-extra-checkout-fields-for-brazil/includes/admin/class-extra-checkout-fields-for-brazil-customer.php:92 usa billing_number. Resolver pelo formulário efetivo e validar ida e volta de número e complemento distintos. Não sobrescrever shipping sem escolha. Reutilizar serviço de CEP, sem IDs DOM repetidos no checkout.

## Aceite visual obrigatório

Cada tela, ação, carregamento, erro, expiração e sucesso deve se integrar ao design vigente da loja e do ArchCore. Usar Commerce::auth, archgti-mundom-core/assets/frontend/auth.css, tokens --ag-*, moldura ac-auth, largura --ag-modal-width, controles, mensagens, respiros, ícones e tipografia existentes. Preservar o G oficial e contraste nos temas. Um único botão por contexto. Evitar novo sistema de estilos, modal aninhado ou controles sobre o resumo e a barra de compra.

Testar teclado, Escape, leitor de tela, foco inicial e devolvido, erros anunciados, zoom, teclado virtual, rolagem e redução de movimento. Comparar com telas atuais lado a lado em celular, tablet e desktop, temas e rotas reais. Inspecionar capturas e JSON DOM de geometria, distâncias entre campos, ações, bordas e blocos vizinhos. Corrigir na origem compartilhada e repetir a qualificação canônica até finalizar. Nenhuma aprovação visual nesta auditoria.
