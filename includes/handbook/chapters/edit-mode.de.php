<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>Solange du angemeldet bist, siehst du oben auf jeder Seite der Website eine Leiste. Damit bearbeitest du genau die Seite, auf der du gerade bist. Besucher sehen diese Leiste nicht.</p>
</div>
<?php echo $hb->shot('adminbar.webp', 'Startseite mit der Leiste für angemeldete Benutzer; Visueller Editor und Handbuch sind markiert', '<b>Die Leiste für angemeldete Benutzer.</b> Mittig schaltet „Visueller Editor“ den Bearbeitungsmodus ein, links führen Dashboard und Handbuch weiter.'); ?>

<div class="hb-prose"><p>Über <b>Seitenwerkzeuge</b> in der Leiste erreichst du außerdem Korrekturlesen, SEO-Einstellungen und das Beitragsbild mit Alternativtext. Speichere offene Änderungen im Editor zuerst. Mehr dazu unter <?php echo $hb->ref('ai'); ?>.</p></div>

<?php if ($hb->isAdmin && $hb->has('menus')): ?>
<h3>Das Menü von der Seite aus bearbeiten</h3>
<div class="hb-prose">
  <p>Wenn deine Website den visuellen Mega-Menü-Editor in der Leiste anbietet, findest du zwischen <b>+ Neu</b> und <b>Seitenwerkzeuge</b> ein Symbol mit drei Linien und einem Stift. Wenn du mit der Maus darüberfährst, erscheint <b>Menü bearbeiten</b>.</p>
</div>
<?php echo $hb->shot('mega-toolbar.webp', 'Markiertes Symbol für „Menü bearbeiten“ zwischen „+ Neu“ und „Seitenwerkzeuge“'); ?>
<div class="hb-prose">
  <p>Der Menü-Editor öffnet sich über der Seite. Deine ungespeicherten Seitenänderungen bleiben beim Öffnen und Schließen erhalten. Speichere Menü und Seite jeweils getrennt. Lade die Seite erst danach neu, um das geänderte Menü zu sehen. Die einzelnen Schritte findest du unter <?php echo $hb->ref('menus'); ?>.</p>
</div>
<?php endif; ?>

<h3>Einen Entwurf anlegen</h3>
<div class="hb-prose"><p>Wähle <b>+ Neu</b> neben <b>Inhaltseditor</b>, dann den Inhaltstyp. Gib die Startdaten ein und klicke auf <b>Entwurf anlegen</b>. Seiten und Beiträge öffnen sich im visuellen Editor. Dort kannst du den ersten Block hinzufügen, als Entwurf speichern und den fertigen Inhalt mit <b>Veröffentlichen</b> freigeben.</p>
<?php if ($hb->module('newsletter')): ?><p>Bei einem Newsletter öffnet sich nach der Eingabe des Betreffs der geschützte Kampagneneditor. Hier kannst du Blöcke einfügen und anordnen. Empfänger und Versand legst du anschließend im Dashboard fest.</p><?php endif; ?></div>

<h3>Bearbeitungsmodus einschalten</h3>
<ol class="hb-steps">
  <li><span>Geh auf der Website zur Seite, die du ändern möchtest, und klicke oben auf <?php echo $hb->bar('Visueller Editor', 'primary'); ?>.</span></li>
  <li><span>Fahr mit der Maus über die Seite. Alles, was sich bearbeiten lässt, bekommt einen Rahmen: Texte, Bilder, Links und ganze Abschnitte.</span></li>
  <li><span>Klick hinein und ändere, was du möchtest. Die folgenden Kapitel zeigen, wie das bei <?php echo $hb->ref('texts'); ?>, <?php echo $hb->ref('links'); ?> und <?php echo $hb->ref('images'); ?> geht.</span></li>
  <li><span>Zum Schluss <?php echo $hb->bar('Speichern & Beenden', 'primary', 'check'); ?>. Mehr dazu unter <?php echo $hb->ref('saving'); ?>.</span></li>
</ol>
<?php echo $hb->shot('edit-mode.webp', 'Bearbeitungsmodus mit umrandeten Texten; Speichern und Speichern & Beenden sind markiert', '<b>Bearbeitungsmodus.</b> Bearbeitbare Stellen sind umrandet, oben stehen Rückgängig, Abbrechen und die beiden Speichern-Buttons.'); ?>

<h3>Abschnitte</h3>
<div class="hb-prose">
  <p>Eine Seite besteht aus Abschnitten (Blöcken): einem Textblock, einem Bild, einer Kartenreihe und so weiter. Fährst du im Bearbeitungsmodus über einen Abschnitt, erscheint oben rechts eine kleine Werkzeugleiste:</p>
</div>
<dl class="hb-fields">
  <div><dt><?php echo $hb->icon('edit', 'Bearbeiten'); ?> Bearbeiten</dt><dd>Öffnet alle Felder des Abschnitts in einem Formular, auch solche, die man auf der Seite nicht direkt anklicken kann.</dd></div>
  <div><dt><?php echo $hb->icon('eye', 'Ausblenden'); ?> Ausblenden</dt><dd>Versteckt den Abschnitt vor Besuchern, ohne ihn zu löschen. Ein zweiter Klick blendet ihn wieder ein. Einzelne Felder und Listeneinträge haben dasselbe Auge.</dd></div>
  <div><dt>↑ ↓ Pfeile</dt><dd>Setzen den Abschnitt einen Platz nach oben oder unten.</dd></div>
  <div><dt>Mit folgendem Block verbinden</dt><dd>Bei Textblöcken: hängt den nächsten Textblock samt Überschrift an diesen an. Teilen geht über die Werkzeugleiste im Text, siehe <?php echo $hb->ref('texts'); ?>.</dd></div>
  <div><dt>Bild- und Galeriewerkzeuge</dt><dd>Bild- und Galerieabschnitte bearbeitest du direkt auf der Seite: ein Klick auf das Bild öffnet die Mediathek, Bildunterschriften tippst du ein. Die Leiste bietet die Darstellung der Galerie (Bildspalte, Raster, Raster unbeschnitten, vollbreit), macht aus einem Bild eine Galerie und aus einer Galerie mit einem Bild wieder ein Bild.</dd></div>
  <div><dt><?php echo $hb->icon('trash', 'Löschen'); ?> Löschen</dt><dd>Entfernt den Abschnitt nach einer Rückfrage.</dd></div>
  <div><dt><?php echo $hb->icon('grip', 'Ziehen zum Umsortieren'); ?> Verschieben</dt><dd>Am Griff ziehen, um den Abschnitt weiter nach oben oder unten zu setzen.</dd></div>
  <div><dt><?php echo $hb->icon('plus', 'Block hinzufügen'); ?> Block hinzufügen</dt><dd>Das Plus unter einem Abschnitt fügt an dieser Stelle einen neuen Block ein. Du wählst den Typ aus einer Liste mit Suchfeld, etwa Text, Überschrift, Bild, Galerie, Video (YouTube / Vimeo), SoundCloud, Spotify / Mixcloud / Dailymotion, Liste oder Karte.</dd></div>
</dl>
<?php echo $hb->shot('sections.webp', 'Ein Bildabschnitt im Bearbeitungsmodus mit seiner Werkzeugleiste oben rechts', '<b>Werkzeugleiste eines Abschnitts.</b> Am Anfang der Leiste stehen der Typname und ein Kurzhinweis (bei Text der Titel oder die ersten Wörter, bei Bildern die Breite), dann Bearbeiten, Ausblenden, Pfeile, Verbinden oder Bildwerkzeuge, Löschen und der Griff zum Verschieben; Beitragsblöcke haben dieselbe Leiste.'); ?>
<?php echo $hb->note('Sofort gespeichert', 'Wenn du einen Abschnitt oder Listeneintrag hinzufügst oder löschst, einen Textblock teilst, verbindest oder seinen Stil wechselst oder die Bild- und Galeriewerkzeuge nutzt, speichert nibbly sofort, zusammen mit allen anderen offenen Änderungen, und lädt die Seite neu. Alles andere, auch Verschieben und Ausblenden, wartet auf Speichern.'); ?>

<h3>Listen und eigene Module</h3>
<div class="hb-prose"><p>Bei bearbeitbaren Kachellisten hat jeder Eintrag einen eigenen Griff zum Verschieben. Zieh ihn an die gewünschte Stelle; bei nebeneinander angeordneten Kacheln auch nach links oder rechts. Im Inhaltseditor kannst du dieselbe Reihenfolge über nummerierte Einträge und Pfeile ändern, siehe <?php echo $hb->ref('pages'); ?>. Vorlagen können für eine Liste eine Mindest- und Höchstzahl an Einträgen vorgeben: Ist das Maximum erreicht, lässt sich kein weiterer Eintrag hinzufügen; unter das Minimum lässt sich kein Eintrag löschen.</p><p>Individuell gestaltete Abschnitte können als eigene Module angeboten werden, etwa eine Downloadbox oder ein Formular. Ihre Werkzeugleiste funktioniert wie bei anderen Abschnitten. „Bearbeiten“ öffnet die dafür vorgesehenen Felder. Bei manchen eigenen Layouts lädt die Seite nach dem Speichern neu, damit die Darstellung zur Änderung passt.</p></div>

<h3>Inhaltseditor</h3>
<div class="hb-prose">
  <p>Neben dem Visuellen Editor steht <?php echo $hb->bar('Inhaltseditor'); ?>. Er zeigt dieselben Inhalte als Formular im Dashboard, Feld für Feld. Das ist praktisch für Felder, die auf der Seite nicht sichtbar sind, etwa die Beschreibung für Suchmaschinen. Für normale Änderungen ist die Bearbeitung direkt auf der Seite meist einfacher.</p>
</div>

<h3>Footer</h3>
<div class="hb-prose">
  <p>Der Footer ist auf allen Seiten gleich. Änderungen daran gelten deshalb für die ganze Website. Im Bearbeitungsmodus öffnet ein Klick auf einen Footer-Eintrag das Fenster <?php echo $hb->ui('Footer bearbeiten'); ?> mit Linktext und Adresse, je Sprache. Auch das wird erst mit Speichern übernommen.<?php if ($hb->module('menus') && $hb->isAdmin): ?> Die Links und Kontaktangaben im Footer verwaltest du außerdem gesammelt unter <?php echo $hb->ref('menus'); ?>.<?php endif; ?></p>
</div>

<h3>Externe Videos und Player</h3>
<div class="hb-prose"><p>Blöcke für Video (YouTube / Vimeo), SoundCloud sowie Spotify, Mixcloud und Dailymotion zeigen zunächst eine lokale Ladefläche. Erst mit einem Klick auf den Lade-Button wird eine Verbindung zum jeweiligen Anbieter hergestellt. Das gilt auch für die Vorschau im Visual Editor. Es werden vorher weder externe Vorschaubilder noch Player geladen. Die Freigabe gilt nur für den angeklickten Block und wird nicht gespeichert; nach einem Neuladen ist wieder ein Klick nötig. Ohne JavaScript führt ein Link direkt zum Inhalt beim Anbieter.</p></div>
