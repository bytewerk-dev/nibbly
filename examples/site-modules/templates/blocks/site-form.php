<?php
require_once dirname(__DIR__,2).'/includes/forms.php';
$formId=(string)($section['data']['formId']??'');
if(!preg_match('/^[a-zA-Z0-9_-]+$/D',$formId))return '';
return nibblyForm($formId,['lang'=>$GLOBALS['currentLang']??SITE_LANG_DEFAULT,'basePath'=>$GLOBALS['basePath']??'/']);
