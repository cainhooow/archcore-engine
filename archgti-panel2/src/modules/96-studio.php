<?php
/** Entrada do ArchCore Studio no menu: sem ela o editor só abria pelo endereço direto. */
defined('ABSPATH') || exit;
if (!class_exists('\\ArchGTi\\MundoM\\Core\\Layout\\Studio')) return;
archpanel2_view(['id' => 'studio', 'href' => \ArchGTi\Panel2\Studio::url('layout'), 'label' => 'Studio (editar a loja)', 'module' => 'Conteúdo', 'workspace' => 'loja',
    'icon' => 'layout', 'order' => 1, 'cap' => 'manage_archgti_mundom', 'help' => 'Editor visual das páginas, cabeçalho, rodapé e vitrines da loja.',
    'blocks' => static fn() => []]);
