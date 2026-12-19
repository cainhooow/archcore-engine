<?php
namespace ArchGTi\MundoM\Core\Assets;
defined('ABSPATH') || exit;
/** MUNDO-234: proves what NORMAL cached URLs serve for a release. A purge hook returning (or even a purge header being emitted) proves nothing;
 *  only the served HTML marker (`<meta name="agm-release">`), the referenced CSS (`--agm-release`) and JS (`agmRelease`) do.
 *  `$fetch(url)` returns ['status'=>int,'body'=>string] or null (transport failure); it is injected so every failure mode is testable. */
final class ReleaseVerifier {
    private const MAX_ASSETS=24;private const BUDGET_SECONDS=45;private float $deadline=0.0;
    /** @param callable(string):?array $fetch */
    public function __construct(private $fetch) {}
    /** @param list<string> $urls @return array{ok:bool,rows:list<array{url:string,state:string,reason:string}>} */
    public function verify(array $urls,string $release): array {
        $rows=[];$ok=$urls!==[];$this->deadline=microtime(true)+self::BUDGET_SECONDS;
        foreach($urls as $url){$r=$this->check($url,$release);$rows[]=['url'=>$url]+$r;if($r['state']!=='ok')$ok=false;}
        return ['ok'=>$ok,'rows'=>$rows];
    }
    private function get(string $url): ?array { if(microtime(true)>$this->deadline)return null;$r=($this->fetch)($url);return is_array($r)&&(int)($r['status']??0)===200?['body'=>(string)($r['body']??'')]:null; }
    /** @return array{state:string,reason:string} state: ok | stale | error */
    private function check(string $url,string $release): array {
        $page=$this->get($url);
        if($page===null)return ['state'=>'error','reason'=>'HTML indisponível'];
        if(!preg_match('/<meta\s+name=["\']agm-release["\']\s+content=["\']([^"\']*)["\']/i',$page['body'],$m))return ['state'=>'stale','reason'=>'HTML sem marcador de release'];
        if($m[1]!==$release)return ['state'=>'stale','reason'=>'HTML da release '.$m[1]];
        [$css,$js]=$this->assets($page['body'],$url);
        $errors=0;
        foreach([['CSS',$css,'/--agm-release\s*:\s*["\']?'.preg_quote($release,'/').'["\']?(?![\w.\-])/'],['JS',$js,'/agmRelease\s*=\s*["\']'.preg_quote($release,'/').'["\']/']] as [$kind,$list,$rx]){
            $found=false;
            foreach($list as $asset){$a=$this->get($asset);if($a===null){$errors++;continue;}if(preg_match($rx,$a['body'])){$found=true;break;}}
            if(!$found)return ['state'=>$errors?'error':'stale','reason'=>$kind.' referenciado sem a release ('.count($list).' arquivos, '.$errors.' erros)'];
        }
        return ['state'=>'ok','reason'=>'HTML, CSS e JS na release'];
    }
    /** @return array{0:list<string>,1:list<string>} same-site stylesheet and script URLs the page references */
    private function assets(string $html,string $base): array {
        $host=wp_parse_url($base,PHP_URL_HOST);$css=[];$js=[];
        $norm=static function(string $u)use($base){$u=str_replace(['&#038;','&amp;'],'&',$u);if(str_starts_with($u,'//'))return (wp_parse_url($base,PHP_URL_SCHEME)?:'https').':'.$u;if(str_starts_with($u,'/'))return rtrim($base,'/').$u;return $u;};
        if(preg_match_all('/<link\b[^>]*>/i',$html,$tags))foreach($tags[0] as $tag)if(preg_match('/rel=["\'][^"\']*stylesheet/i',$tag)&&preg_match('/\bhref=["\']([^"\']+)["\']/i',$tag,$h))$css[]=$norm($h[1]);
        if(preg_match_all('/<script\b[^>]*\bsrc=["\']([^"\']+)["\']/i',$html,$s))foreach($s[1] as $src)$js[]=$norm($src);
        $same=static fn(string $u):bool=>wp_parse_url($u,PHP_URL_HOST)===$host&&preg_match('#^https?://#i',$u)===1;
        return [array_slice(array_values(array_unique(array_filter($css,$same))),0,self::MAX_ASSETS),array_slice(array_values(array_unique(array_filter($js,$same))),0,self::MAX_ASSETS)];
    }
}
