<?php add_action('init', static function () { foreach (['motorista','motorista_regra'] as $t) if (!post_type_exists($t)) register_post_type($t, ['public' => false]); });
