# Temas sazonais — guia do lojista

Onde fica: **ArchPanel → Marketing → Temas sazonais**.

## O que é
Um tema sazonal muda só o **visual** da loja numa data especial: cores, faixa de aviso no topo e uma decoração leve ao fundo. Preços, estoque, cupons, frete e pagamento **nunca** são alterados. Nada aparece para o cliente até você ativar ou autorizar um período.

## Passo a passo
1. **Escolha um modelo**: Natal, Ano Novo, Black Friday, Verão ou Personalizado. "Loja original" é o visual de hoje e está sempre disponível.
2. **Ajuste** na aba *Visual*: nome, cores (modo escuro e modo claro), texto da faixa, decoração, movimento e intensidade.
   - **Faixa do topo**: mostra o nome da campanha e, se quiser, uma frase curta.
   - **Efeito de fundo**: neve, confete, faísticas ou bolhas, sempre leve e atrás do conteúdo. Pode ser desligado.
   - **Enfeite dos cards**: no Natal, uma camada de neve acumulada sobre os cards de produto. Escolha *Nenhum* para tirar.
   - **Banner de coleção**: vem **desligado**. Ao ligar, informe título, texto e a página de destino (uma coleção da loja); ele aparece só na loja e nas categorias.
3. **Confira** na aba *Prévia*: computador ou celular, escuro ou claro.
4. **Publique**. Publicar guarda a versão, mas ainda não muda a loja.
5. **Ative agora** (botão pede sua confirmação) **ou agende** na aba *Agenda*.

## Agenda
- Horários no fuso da loja. Informe início e fim e clique em *Autorizar e agendar*.
- Quando o período acaba, a loja volta sozinha ao tema anterior que ainda valha, ou ao visual original.
- Duas datas ao mesmo tempo: vence a de **maior prioridade**; no empate, a que **começou por último**.
- Se o site ficar sem visitas, nada se perde: na próxima visita a loja já mostra o tema certo.
- Um tema ativado por você fica no ar até você clicar em *Voltar ao visual original*.

## Segurança do visual
- O efeito de fundo fica **atrás** do conteúdo e some em carrinho, finalização e página do produto. O enfeite dos cards não cobre foto, preço nem botão de compra.
- Quem pediu menos movimento no aparelho não vê animação.
- O sistema recusa publicar cores com leitura ruim (contraste abaixo de 4,5:1), para o texto continuar legível.

## Dúvidas comuns
- **Publiquei e nada mudou.** Publicar não coloca no ar. Use *Ativar agora* ou agende.
- **Quero voltar atrás.** Aba *Histórico* → *Restaurar*. Ou *Voltar ao visual original* na tela principal.
- **Quero começar de novo.** *Redefinir ao modelo* devolve o rascunho às cores originais do modelo.
- **O banner não aparece.** Confira se está ligado e com página de destino. Ele só aparece na loja e nas categorias.
- **Mudei o tema e o site mostra o antigo.** O cache é limpo ao ativar, agendar ou expirar; recarregue com Ctrl+F5. Se persistir, avise a equipe técnica.
- **Quem pode usar?** Gerentes da loja e administradores. Clientes e editores não têm acesso.

## Para a equipe técnica
Dados: opções `archcore_seasons` e `archcore_season_state`. Cron: `archgti_mundom_season_tick` (de hora em hora, com recuperação a cada visita). Rotas: `archcore/v1/seasons*`. Tokens usados: os mesmos `--ac-*` e `--ag-*` do Core; não há motor paralelo. Testes: `php tests/seasonal.php`.
