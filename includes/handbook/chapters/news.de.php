<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>News sind datierte Beiträge, wie Beiträge in WordPress. Unter <?php echo $hb->nav('News', 'news'); ?> siehst du alle Beiträge; oben filterst du nach <?php echo $hb->ui('Veröffentlicht'); ?>, <?php echo $hb->ui('Geplant'); ?>, <?php echo $hb->ui('Entwurf'); ?> und <?php echo $hb->ui('Papierkorb'); ?>.</p>
</div>
<?php echo $hb->shot('news.webp', 'News-Liste mit Titel, Datum und Status der Beiträge', '<b>News-Liste.</b> Beim Darüberfahren erscheinen Bearbeiten, Ansehen, Veröffentlichen oder Zurückziehen und Papierkorb.'); ?>

<h3>Beitrag schreiben</h3>
<ol class="hb-steps">
  <li><span>Klick auf <?php echo $hb->btn('Neuer Beitrag', 'primary', 'plus'); ?>.</span></li>
  <li><span>Gib <b>Titel</b> und <b>Inhalt</b> ein. Der Inhalt besteht aus Blöcken: Text, Bild, Galerie, Video (YouTube / Vimeo), SoundCloud, Spotify / Mixcloud / Dailymotion, Audio, Trennlinie und Abstand. Die <b>Dachzeile</b> steht über dem Titel und erscheint auch in Übersichten, die <b>Kurzbeschreibung</b> in Übersichten und Vorschauen; sie kennt Fett, Kursiv und Links, aber keine Absätze; über <?php echo $hb->ui('Code'); ?> siehst du das HTML.</span></li>
  <li><span>Rechts unter <b>Beitragseinstellungen</b> stehen Slug, Datum, Uhrzeit, Autor, Kategorien und Schlagwörter sowie das <b>Titelbild</b>, das du über <?php echo $hb->ui('Mediathek'); ?> auswählst. Je nach Theme bestimmst du unter „Im Beitrag“, ob es schmal (vom Text umflossen), in voller Breite oder nur in Vorschauen gezeigt wird (bzw. anzeigen/ausblenden).</span></li>
  <li><span>Unter der Kurzbeschreibung steht der <b>Fotonachweis für den ganzen Beitrag</b>: Er gilt für das Titelbild und alle Galeriebilder ohne eigenen Nachweis und erscheint am Ende des Beitrags als „Foto:“ oder „Fotos:“, je nachdem, wie viele Bilder der Beitrag zeigt. Im Visuellen Editor bearbeitest du ihn direkt dort.</span></li>
  <li><span>Die <b>Seitenspalte</b> steht – sofern vom Layout unterstützt – neben dem Text: mit dem Häkchen <?php echo $hb->ui('Seitenspalte anzeigen'); ?> und eigenen Blöcken. Einzelne Websites können unter „Beitragseinstellungen“ zusätzliche eigene Felder anbieten.</span></li>
  <li><span>Solange das Häkchen <b>Entwurf</b> gesetzt ist, sehen Besucher den Beitrag nicht. Zum Veröffentlichen das Häkchen entfernen und <?php echo $hb->btn('Beitrag speichern', 'primary'); ?>. Direkt darunter steuerst du mit <?php echo $hb->ui('Kommentare erlauben'); ?>, ob Leser diesen Beitrag kommentieren dürfen.</span></li>
  <li><span>Mit <b>Planen</b> geht der Beitrag zum gewählten Datum und zur gewählten Uhrzeit online. <b>Als Entwurf speichern</b> hält einen zukünftigen Entwurf privat. Die Zeitzone stellst du unter <b>Einstellungen → Beitragseinstellungen</b> ein. Im visuellen Editor findest du Datum, Uhrzeit, Slug, Autor, Rubriken, Schlagwörter und interne Kennzeichen unter <b>Seitenwerkzeuge → Beitrag</b>.</span></li>
</ol>
<h3>Schlagwörter hinzufügen und entfernen</h3>
<div class="hb-prose">
  <p>Gib unter <b>Rubriken &amp; Schlagwörter</b> die ersten Buchstaben ein. Klicke auf einen Vorschlag oder wähle ihn mit den Pfeiltasten und <?php echo $hb->key('Enter'); ?> aus. Für ein neues Schlagwort gibst du den ganzen Begriff ein und bestätigst mit <?php echo $hb->key('Enter'); ?> oder einem Komma.</p>
  <p>Du kannst auch mehrere Schlagwörter auf einmal einfügen. Trenne sie durch Kommas, Semikolons oder Zeilenumbrüche. Doppelte Einträge überspringt nibbly.</p>
</div>
<?php echo $hb->pair(
    $hb->shot('post-tags-suggest.webp', 'Vorschläge Garten und Gartenfest für die Eingabe Gar', 'Mit <b>Esc</b> verwirfst du die angefangene Eingabe.'),
    $hb->shot('post-tags-selected.webp', 'Die Schlagwörter Sommer, Garten und Blumen mit je einem Kreuz', 'Mit <b>×</b> entfernst du ein Schlagwort nur aus diesem Beitrag. Die Änderung gilt, sobald du den Beitrag speicherst.')
); ?>
<h3>Beiträge verwalten</h3>
<div class="hb-prose">
  <p>In der Liste stellst du einen Beitrag auch direkt mit <?php echo $hb->ui('Veröffentlichen'); ?> online oder nimmst ihn mit <?php echo $hb->ui('Zurückziehen'); ?> wieder herunter. Bestehende Beiträge kannst du außerdem auf der Website im Visuellen Editor ändern: Dachzeile, Titel, Kurzbeschreibung, Autor und alle Blöcke. Ein Textblock bekommt dort über die Werkzeugleiste einen Stil, ein Bild lässt sich in eine Galerie umwandeln, Blöcke lassen sich teilen, zusammenführen und verschieben.</p>
  <p>Gelöschte Beiträge landen im Papierkorb und lassen sich von dort wiederherstellen. Bei jedem Speichern sichert nibbly den vorherigen Stand, siehe <?php echo $hb->ref('backups'); ?>. In der Liste filterst du nach Kategorie.</p>
  <p>Das Suchfeld über der Liste findet Beiträge nach Titel und Dachzeile, Umlaute in beiden Schreibweisen („Jörg“, „Joerg“). Mit dem Umschalter daneben auf <?php echo $hb->ui('Inhalt'); ?> sucht nibbly auch in Kurzbeschreibung, Blöcken, Seitenleiste, Bildunterschriften, Fotonachweis, Autor und Schlagwörtern.</p>
</div>
<?php if ($hb->module('ai')): ?>
<?php echo $hb->note('Übersetzen', 'Bei mehrsprachigen Websites legst du mit eingeschalteten KI-Funktionen über „Aus … übersetzen“ eine Übersetzung an. Neue Übersetzungen starten als Entwurf, damit du sie vor der Veröffentlichung prüfen kannst.'); ?>
<?php endif; ?>
