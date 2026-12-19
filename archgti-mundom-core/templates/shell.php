<?php
// ArchCore: documento público renderizado no servidor. Independente do editor, do tema e do Elementor.
defined('ABSPATH') || exit;
$s=$GLOBALS['archcore_shell'];$core=\ArchGTi\MundoM\Core\Runtime::instance();$r=$core->studio()->router;
$core->assets()->enqueue('ac-layout');$core->assets()->enqueue('ac-commerce');
if(in_array($s['ctx'],\ArchGTi\MundoM\Core\Layout\Isolation::FLOW,true)){$core->assets()->enqueue('ac-flow');$core->assets()->enqueue('ac-commerce-js');}
$hd=$r->out($s['header'],$s['preview']);$bd=$r->out($s['body'],$s['preview']);$ft=$r->out($s['footer'],$s['preview']);
?><!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head>
<body <?php body_class('archcore archcore--'.esc_attr($s['ctx'])); ?>>
<?php wp_body_open(); ?>
<a class="ac-skip" href="#ac-main">Ir para o conteúdo</a>
<?php if($hd)echo '<header class="ac-site-header">',$hd,'</header>'; ?>
<main id="ac-main" class="ac-site-main"><?php echo $bd; ?></main>
<?php if($ft)echo '<footer class="ac-site-footer">',$ft,'</footer>'; ?>
<?php wp_footer(); ?>
</body></html>
