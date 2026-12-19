<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

/** Contextual loading geometry only: never fixture data or fabricated progress. */
final class Loading {
    public static function html(string $kind, int $count=1): string {
        $line = '<span class="ap-skeleton-line" aria-hidden="true"></span>';
        if ($kind==='metric') return '<div class="ap-card ap-loading-shape ap-loading-metric" aria-hidden="true">'.$line.'<span class="ap-skeleton-line ap-skeleton-value"></span>'.$line.'</div>';
        if ($kind==='chart') return '<section class="ap-card ap-loading-shape ap-loading-chart" aria-hidden="true">'.$line.'<div class="ap-skeleton-chart"><i></i><i></i><i></i><i></i></div><div class="ap-skeleton-axis">'.$line.$line.$line.'</div></section>';
        if ($kind==='status') return '<section class="ap-card ap-loading-shape" aria-hidden="true">'.$line.str_repeat('<div class="ap-skeleton-status">'.$line.'<span class="ap-skeleton-line ap-skeleton-track"></span></div>',4).'</section>';
        if ($kind==='table') return '<section class="ap-card ap-loading-shape ap-loading-table" aria-hidden="true"><div class="ap-skeleton-table-head">'.$line.$line.$line.$line.'</div>'.str_repeat('<div class="ap-skeleton-table-row">'.$line.$line.$line.$line.'</div>',min(8,max(1,$count))).'</section>';
        if ($kind==='details') return '<div class="ap-detail-grid"><div class="ap-detail-main">'.self::html('rows',3).self::html('rows',4).'</div><div class="ap-detail-side">'.self::html('rows',3).'</div></div>';
        if ($kind==='notes') return '<div class="ap-loading-shape" aria-hidden="true">'.str_repeat('<div class="ap-skeleton-text">'.$line.$line.'</div>',3).'</div>';
        return '<section class="ap-card ap-loading-shape" aria-hidden="true">'.$line.str_repeat('<div class="ap-skeleton-text">'.$line.$line.'</div>',min(8,max(1,$count))).'</section>';
    }
}
