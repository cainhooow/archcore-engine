<?php
namespace ArchGTi\MundoM\Core\Config;
defined('ABSPATH') || exit;

final class Defaults {
    public static function register(Registry $r): void {
        $palettes = [
            'dark' => ['bg'=>'#242525','text'=>'#f4efeb','muted'=>'#c7bdb6','surface-start'=>'#382d2d','surface-end'=>'#38382e','field'=>'#49413d','border'=>'#8f8178','primary'=>'#d4c6b4','on-primary'=>'#2d2926','primary-hover'=>'#e3d6c5','focus'=>'#b8bbff','success'=>'#a5d6a7','warning'=>'#efd19a','error'=>'#e7b1a5'],
            'light' => ['bg'=>'#f5f1eb','text'=>'#2d2926','muted'=>'#665b53','surface-start'=>'#fffaf5','surface-end'=>'#f3eee5','field'=>'#ffffff','border'=>'#827267','primary'=>'#584436','on-primary'=>'#ffffff','primary-hover'=>'#443225','focus'=>'#5658a8','success'=>'#286438','warning'=>'#795300','error'=>'#a2322c'],
        ];
        $labels=['bg'=>'Fundo da página','text'=>'Texto principal','muted'=>'Texto secundário','surface-start'=>'Superfície — início','surface-end'=>'Superfície — final','field'=>'Fundo dos campos','border'=>'Bordas','primary'=>'Cor primária','on-primary'=>'Texto sobre a cor primária','primary-hover'=>'Cor primária ao passar o mouse','focus'=>'Indicador de foco','success'=>'Sucesso','warning'=>'Aviso','error'=>'Erro'];
        foreach ($palettes as $theme=>$colors) {
            $r->group('palette.'.$theme, $theme==='dark'?'Paleta escura':'Paleta clara', 'colors');
            foreach($colors as $name=>$color) $r->register($theme.'.'.$name, ['type'=>'color','default'=>$color,'group'=>'palette.'.$theme,'label'=>$labels[$name],'description'=>$name==='bg'?'Aplica-se ao tema nativo do Core. No modo de compatibilidade, o fundo geral continua sob responsabilidade do tema atual.':'','css'=>'--ag-'.$name,'theme'=>$theme]);
        }
        $r->group('theme','Preferência de tema','colors');
        $r->register('theme.engine',['type'=>'enum','default'=>'compatibility','choices'=>['compatibility'=>'Compatibilidade com o tema atual','native'=>'Tema nativo do Core'],'group'=>'theme','label'=>'Motor de tema','description'=>'O modo nativo exige que o WP Dark Mode esteja desativado e a migração visual esteja validada.']);
        $r->register('theme.default',['type'=>'enum','default'=>'dark','choices'=>['dark'=>'Escuro','light'=>'Claro','system'=>'Preferência do sistema'],'group'=>'theme','label'=>'Tema padrão']);
        $r->register('theme.remember',['type'=>'boolean','default'=>true,'group'=>'theme','label'=>'Lembrar a escolha do visitante']);
        $r->group('typography','Tipografia','typography');
        $r->register('font.family',['type'=>'enum','default'=>'inherit','choices'=>['inherit'=>'Herdar a fonte atual','system'=>'Fonte do sistema','serif'=>'Georgia / Serif','monospace'=>'Monospace'],'group'=>'typography','label'=>'Família tipográfica','css'=>'--ag-font-family','serialize'=>static fn($v)=>match($v){'system'=>'system-ui,sans-serif','serif'=>'Georgia,serif','monospace'=>'ui-monospace,monospace',default=>'inherit'}]);
        self::number($r,'font.size','Tamanho do texto',16,12,24,'px','typography','--ag-font-size');
        self::number($r,'font.line-height','Altura da linha',1.6,1.2,2.2,'','typography','--ag-line-height',0.1);
        self::number($r,'font.weight','Peso dos títulos',500,300,700,'','typography','--ag-heading-weight',100);
        foreach(['button'=>'Botões','card'=>'Cards','field'=>'Formulários','modal'=>'Modais','layout'=>'Layouts e responsividade'] as $id=>$label) $r->group($id,$label,$id==='layout'?'layout':'components');
        self::number($r,'button.radius','Arredondamento do botão',99,0,99,'px','button','--ag-button-radius');
        self::number($r,'button.height','Altura mínima do botão',48,44,72,'px','button','--ag-button-height');
        self::number($r,'button.padding-x','Espaço horizontal do botão',18,8,36,'px','button','--ag-button-padding-x');
        self::number($r,'card.radius','Arredondamento do card',24,0,48,'px','card','--ag-card-radius');
        self::number($r,'card.padding','Espaço interno do card',24,8,48,'px','card','--ag-card-padding');
        $r->register('card.shadow',['type'=>'enum','default'=>'none','choices'=>['none'=>'Sem sombra','subtle'=>'Suave','elevated'=>'Elevada'],'group'=>'card','label'=>'Sombra','css'=>'--ag-card-shadow','serialize'=>static fn($v)=>match($v){'subtle'=>'0 4px 16px #00000018','elevated'=>'0 16px 40px #00000026',default=>'none'}]);
        self::number($r,'field.radius','Arredondamento dos campos',12,0,32,'px','field','--ag-field-radius');
        self::number($r,'field.height','Altura mínima dos campos',48,44,72,'px','field','--ag-field-height');
        self::number($r,'modal.radius','Arredondamento do modal',28,0,48,'px','modal','--ag-modal-radius');
        self::number($r,'modal.width','Largura máxima do modal',600,320,1100,'px','modal','--ag-modal-width');
        self::number($r,'layout.width','Largura máxima do conteúdo',1280,960,1600,'px','layout','--ag-content-width',10);
        self::number($r,'layout.gap','Espaço entre componentes',20,8,48,'px','layout','--ag-gap');
        self::number($r,'layout.mobile-gutter','Margem lateral no celular',16,8,32,'px','layout','--ag-mobile-gutter');
        self::number($r,'layout.surface-angle','Ângulo das superfícies',110,0,360,'deg','layout','--ag-surface-angle');
    }
    public static function number(Registry $r,string $key,string $label,float|int $default,float|int $min,float|int $max,string $unit,string $group,string $css,float|int $step=1,string $owner='core'): void {
        $r->register($key,compact('label','default','min','max','unit','group','css','step','owner')+['type'=>'number']);
    }
}
