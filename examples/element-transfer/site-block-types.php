<?php
$de = _nbAdminLang() === 'de';
return [
    'site-editions'=>[
        'label'=>$de ? 'Publikationsliste':'Publications', 'category'=>'cards','icon'=>'card','fields'=>[],
        'layoutFields'=>[[
            'key'=>'data.columns','type'=>'select','number'=>true,'label'=>$de?'Spalten':'Columns',
            'options'=>array_map(fn($n)=>['value'=>(string)$n,'label'=>(string)$n],[2,3,4])
        ]],
        'itemList'=>[
            'key'=>'items','type'=>'publication','allowWrap'=>true,'label'=>$de?'Publikation':'Publication','min'=>1,'max'=>6,
            'fields'=>[
                ['key'=>'cover','type'=>'image','required'=>true,'label'=>$de?'Titelbild':'Cover'],
                ['key'=>'coverAction','required'=>true,'type'=>'select','default'=>'pdf','label'=>$de?'Beim Klick aufs Bild':'Cover action',
                    'options'=>[['value'=>'pdf','label'=>$de?'PDF öffnen':'Open PDF'],['value'=>'lightbox','label'=>'Lightbox']]],
                ['key'=>'title','type'=>'text','label'=>$de?'Titel':'Title'],
                ['key'=>'description','type'=>'wysiwyg','label'=>'Text','autoGrow'=>true,'required'=>true],
                ['key'=>'pdf.href','required'=>true,'type'=>'url','label'=>'PDF','documentPicker'=>$de?'PDF auswählen':'Choose PDF'],
                ['key'=>'pdf.text','type'=>'text','label'=>$de?'Linktext':'Link text'],
            ]
        ],
        'defaults'=>['data'=>['columns'=>3,'items'=>[[
            'cover'=>['src'=>'','alt'=>''],'coverAction'=>'pdf','title'=>$de?'Neue Ausgabe':'New issue',
            'description'=>'','pdf'=>['href'=>'','text'=>$de?'Lesen':'Read']
        ]]]]
    ]
];
