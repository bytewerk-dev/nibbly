<?php
/** Copy to includes/site-block-types.php; the corresponding renderers belong to templates/blocks/. */
return [
    'site-download'=>[
        'label'=>_nbAdminLang()==='de'?'Downloadbox':'Download card', 'category'=>'cards', 'icon'=>'card',
        'defaults'=>['data'=>['title'=>'Download','description'=>'<p></p>','cover'=>['src'=>'','alt'=>''],'download'=>['text'=>'Download','href'=>'']]],
        'fields'=>[],
    ],
    'site-form'=>[
        'label'=>_nbAdminLang()==='de'?'Formular':'Form', 'category'=>'content', 'icon'=>'text',
        'defaults'=>['data'=>['formId'=>'contact']], 'fields'=>[],
    ],
];
