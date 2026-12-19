<?php
// php tests/ink-canvas.php — canvas de tinta fixa (hero e cabeçalho): no tema claro os controles sobre ele usam o papel.
// Regressão: em 2026-12-18 o cabeçalho (fundo rgba(7,9,13,.86)) ficava com texto escuro no tema claro (contraste 1,14:1).
$css=file_get_contents(__DIR__.'/../assets/frontend/commerce.css');$fail=0;
function t($n,$ok){global $fail;echo ($ok?'PASS ':'FAIL ').$n."\n";if(!$ok)$fail++;}
t('cabeçalho mantém fundo escuro fixo',(bool)preg_match('/\.ac-hdr\{background:rgba\(7,9,13,/',$css));
preg_match('/html\[data-ag-theme="light"\]\s*:is\(([^)]*)\)\{([^}]*)\}/',$css,$m);
t('regra de tinta do cabeçalho no tema claro existe',!empty($m));
foreach(['.ac-hdr__act','.ac-hdr__burger','.ac-nav__list>li>a'] as $sel)t("cobre $sel",isset($m[1])&&str_contains($m[1],$sel));
t('define cor, --ac-text e --ac-muted como papel',isset($m[2])&&str_contains($m[2],'--ac-text:var(--ac-paper)')&&str_contains($m[2],'--ac-muted:var(--ac-paper)')&&str_contains($m[2],'color:var(--ac-paper)'));
t('não cobre busca nem submenus (têm superfície própria)',isset($m[1])&&!str_contains($m[1],'ac-search')&&!str_contains($m[1],'sub-menu'));
t('hero mantém a regra de tinta',str_contains($css,'html[data-ag-theme="light"] .ac-hero__copy{'));
exit($fail?1:0);
