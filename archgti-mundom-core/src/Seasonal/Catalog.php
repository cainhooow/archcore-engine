<?php
namespace ArchGTi\MundoM\Core\Seasonal;
defined('ABSPATH') || exit;
/**
 * Presets sazonais (especificação de design 2026-12-13, palette.md). Dados puros: nenhum motor paralelo.
 * As cores valem SOMENTE dentro do banner de coleção registrado; a loja inteira não é recolorida.
 * Nada aqui toca preço, estoque, cupom, frete ou pagamento.
 */
final class Catalog {
    /** Efeito de tela por data: CSS puro, sem JS. */
    public const FX_KINDS=['none'=>'Nenhum','snow'=>'Neve caindo','confetti'=>'Confete','sparks'=>'Faíscas douradas','bubbles'=>'Bolhas de luz'];
    /** Enfeite dos cards de produto (CSS em season.css, classe no <body>). */
    public const ORN_KINDS=['none'=>'Nenhum','snowcap'=>'Neve acumulada escorrendo nos cards'];
    public const ORN=['natal'=>'snowcap'];
    public const FX=['natal'=>'snow','ano-novo'=>'confetti','black-friday'=>'sparks','verao'=>'bubbles','custom'=>'confetti'];
    public const COLOR_KEYS=['bg','surface','text','muted','accent','accent-fill','line'];
    public const ART=['none','natal','ano-novo','black-friday','verao'];
    /** Traços aprovados (viewBox 140x120, traço 5, pontas redondas). Texto confiável; nunca vem de upload. */
    public const PATHS=[
        'natal'=>'M14 105L73 16M34 75L30 39M34 75L71 62M51 49L49 24M51 49L85 38M101 53L106 70L123 75L106 80L101 97L96 80L79 75L96 70Z',
        'ano-novo'=>'M68 15V41M68 79V105M23 60H49M87 60H113M36 28L54 46M82 74L100 92M36 92L54 74M82 46L100 28M118 11V33M107 22H129',
        'black-friday'=>'M17 95L53 25M52 95L88 25M87 95L123 25',
        'verao'=>'M43 58A27 27 0 0 1 97 58M12 73Q41 58 70 73T128 73M12 92Q41 77 70 92T128 92',
    ];
    public static function baseline(): array {return ['id'=>'original','name'=>'Normal','blurb'=>'A aparência atual da loja, sem nenhum tema por cima.','builtin'=>true,'baseline'=>true,'colors'=>['dark'=>[],'light'=>[]],'banner'=>['on'=>false,'title'=>'','text'=>'','cta'=>'','url'=>'','art'=>'none'],'overlay'=>false,'motion'=>false,'fx'=>'none','ornament'=>'none'];}
    public static function all(): array {
        $mk=static fn(string $id,string $name,string $blurb,array $dark,array $light,array $banner)=>['id'=>$id,'name'=>$name,'blurb'=>$blurb,'builtin'=>true,'baseline'=>false,'colors'=>['dark'=>$dark,'light'=>$light],'banner'=>['on'=>false,'url'=>'']+$banner,'overlay'=>true,'motion'=>true,'fx'=>self::FX[$id]??'none','ornament'=>self::ORN[$id]??'none'];
        $all=['original'=>self::baseline(),
            'natal'=>$mk('natal','Natal','Verde pinheiro e dourado, com um ramo e uma estrela.',['bg'=>'#08171a','surface'=>'#102324','text'=>'#f1faf7','muted'=>'#b4cfc8','accent'=>'#81e4c1','accent-fill'=>'#14614f','line'=>'#e9bb73'],['bg'=>'#f3f7f5','surface'=>'#ffffff','text'=>'#101d26','muted'=>'#435862','accent'=>'#12604f','accent-fill'=>'#105243','line'=>'#a97c36'],['title'=>'Presentes de Natal','cta'=>'Ver coleção','art'=>'natal','text'=>'']),
            'ano-novo'=>$mk('ano-novo','Ano Novo','Azul-meia-noite e champanhe, com um brilho de fogos.',['bg'=>'#0b1123','surface'=>'#151f38','text'=>'#f7f9ff','muted'=>'#bec9e1','accent'=>'#a5caff','accent-fill'=>'#3356ab','line'=>'#f6d493'],['bg'=>'#f4f6fc','surface'=>'#ffffff','text'=>'#101a33','muted'=>'#485573','accent'=>'#294b9c','accent-fill'=>'#244490','line'=>'#ac813b'],['title'=>'Um novo ciclo','cta'=>'Explorar coleção','art'=>'ano-novo','text'=>'']),
            'black-friday'=>$mk('black-friday','Black Friday','Monocromático com três cortes em azul cobalto. Sem contagem regressiva.',['bg'=>'#080a0e','surface'=>'#13161e','text'=>'#ffffff','muted'=>'#c2cad8','accent'=>'#87b6ff','accent-fill'=>'#204ba8','line'=>'#578aff'],['bg'=>'#eff2f7','surface'=>'#ffffff','text'=>'#0b0d12','muted'=>'#454e61','accent'=>'#1646aa','accent-fill'=>'#123991','line'=>'#356fe5'],['title'=>'Black Friday','cta'=>'Ver seleção','art'=>'black-friday','text'=>'']),
            'verao'=>$mk('verao','Verão','Meio sol cor de damasco sobre duas ondas, em tons de oceano.',['bg'=>'#071b25','surface'=>'#102c36','text'=>'#f1fdff','muted'=>'#b3d4dc','accent'=>'#68e4eb','accent-fill'=>'#006070','line'=>'#ffb974'],['bg'=>'#eff9fb','surface'=>'#ffffff','text'=>'#0a2430','muted'=>'#3a5964','accent'=>'#006375','accent-fill'=>'#005366','line'=>'#e78b46'],['title'=>'Estilo de verão','cta'=>'Explorar peças','art'=>'verao','text'=>'']),
        ];
        // Personalizado: ponto de partida neutro para o lojista criar a própria data (duplica em rascunho com ID novo).
        $c=$all['ano-novo'];$c['id']='custom';$c['name']='Personalizado';$c['blurb']='Crie sua própria data: escolha cores, texto e ilustração.';$c['banner']=['on'=>false,'title'=>'Título da sua data','text'=>'Uma frase curta que explique a coleção.','cta'=>'Ver coleção','url'=>'','art'=>'none'];
        $all['custom']=$c;return $all;
    }
    public static function get(string $id): ?array {return self::all()[$id]??null;}
}
