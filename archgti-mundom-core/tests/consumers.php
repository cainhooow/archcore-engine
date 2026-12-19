<?php
// Independent fixture manifest. Never infer expected registrations from the receipt.
return static function(string $profile, array $entries, array $receipt, int $revision): bool {
    $legacy=['account'=>'account','catalog'=>'catalog','commerce'=>'commerce','modal-api'=>'dialogs'];
    $panel=['archgti-reviews'=>['theme.*','button.*','field.*','card.*'],
            'archgti-wishlist'=>['theme.*','button.*','card.*']];
    $manifest=match($profile){
        'legacy'=>$legacy, 'panel'=>$panel, 'expanded'=>$legacy+$panel, default=>[]
    };
    if(!$manifest || ($receipt['revision']??null)!==$revision)return false;
    $ids=$receipt['integrations']??null;
    if(!is_array($ids) || !array_is_list($ids))return false;
    $expected=array_keys($manifest);
    $registered=array_keys($entries);
    sort($expected);sort($registered);sort($ids);
    if($registered!==$expected || $ids!==$expected)return false;
    foreach($manifest as $id=>$scope){
        $entry=$entries[$id];
        $settings=is_array($scope)?$scope:['theme.*','dark.*','light.*','font.*','layout.*','button.*','field.*','card.*','modal.*',$scope.'.*'];
        $actual=$entry['settings']??null;
        if(!is_array($actual) || !array_is_list($actual))return false;
        sort($actual);sort($settings);
        if($actual!==$settings || ($entry['compatible']??null)!==true
            || ($entry['requires_api']??null)!=='1.0.0'
            || ($entry['status']??null)!==(is_array($scope)?'registered':'token-adapter')
            || !is_callable($entry['active']??null) || !is_callable($entry['urls']??null))return false;
    }
    return true;
};
