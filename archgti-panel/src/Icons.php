<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;
final class Icons {
    public static function get(string $id): string {
        $paths = [
            'dashboard'=>'M3 10 12 3l9 7v10H3z M9 20v-7h6v7',
            'orders'=>'M7 3h10v4H7z M5 5H3v16h18V5h-2 M7 12h10 M7 16h6',
            'product'=>'m3 7 9-4 9 4v10l-9 4-9-4z M3 7l9 4 9-4 M12 11v10',
            'inventory'=>'M3 3h18v18H3z M3 9h18 M9 9v12 M15 9v12',
            'customers'=>'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M22 21v-2a4 4 0 0 0-3-4 M16 3a4 4 0 0 1 0 8',
            'media'=>'M3 3h18v18H3z M3 17l6-6 4 4 3-3 5 5 M15 7h.01',
            'coupon'=>'M3 3h8l10 10-8 8L3 11z M7 7h.01',
            'pages'=>'M5 3h10l4 4v14H5z M14 3v6h5 M8 13h8 M8 17h5',
            'post'=>'M5 3h14v18H5z M8 7h8 M8 11h8 M8 15h6',
            'reports'=>'M4 20V10 M10 20V4 M16 20v-8 M22 20H1',
            'tools'=>'M14 6a5 5 0 0 0-6 6l-6 6 4 4 6-6a5 5 0 0 0 6-6l-4 4-4-4z',
            'settings'=>'M9 3h6l1 4 4 1v8l-4 1-1 4H9l-1-4-4-1V8l4-1z M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6',
            'menu'=>'M4 6h16 M4 12h16 M4 18h16', 'plus'=>'M12 5v14 M5 12h14',
            'close'=>'m6 6 12 12 M6 18 18 6', 'search'=>'M10 3a7 7 0 1 0 0 14 7 7 0 0 0 0-14 M15 15l6 6',
            'bell'=>'M18 8a6 6 0 0 0-12 0c0 7-3 8-3 8h18s-3-1-3-8 M10 21h4',
            'arrow'=>'m9 5 7 7-7 7', 'external'=>'M14 3h7v7 M21 3 11 13 M10 3H3v18h18v-7',
            'star'=>'m12 3 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z',
        ];
        return '<svg class="ap-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.($paths[$id] ?? $paths['pages']).'"/></svg>';
    }
}
