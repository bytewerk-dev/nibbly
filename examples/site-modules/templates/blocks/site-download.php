<?php
$data=$section['data']??[];
$key='sections.'.(int)$index.'.data';
$title=(string)($data['title']??'');
$description=(string)($data['description']??'');
$cover=is_array($data['cover']??null)?$data['cover']:[];
$link=is_array($data['download']??null)?$data['download']:[];
$href=(string)($link['href']??'');
if(!preg_match('~^(?:/(?!/)|https?://)[^\s"<>]*$~i',$href))$href='';
$escape=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$html='<aside class="site-download">';
if($editable)$html.=editableImageSplit($page,$key.'.cover.src',$key.'.cover.alt',$cover['src']??'',$cover['alt']??'');
elseif(!empty($cover['src']))$html.=nibblyImageTag($cover['src'],$cover['alt']??'');
$html.='<div><h2>'.($editable?editableText($page,$key.'.title',$title):$escape($title)).'</h2>';
$html.=$editable?editableHtml($page,$key.'.description',$description):sanitizeHtml($description);
if($editable)$html.=editableLink($page,$key.'.download',$link['text']??'Download',$href,'site-download__link');
elseif($href!=='')$html.='<a class="site-download__link" href="'.$escape($href).'">'.$escape($link['text']??'Download').'</a>';
return $html.'</div></aside>';
