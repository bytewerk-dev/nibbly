<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>Ein Bild tauschst du im Bearbeitungsmodus mit einem Klick darauf. Es öffnet sich die <?php echo $hb->ui('Mediathek'); ?>, das aktuelle Bild ist schon ausgewählt.</p>
</div>
<ol class="hb-steps">
  <li><span>Klick im Bearbeitungsmodus auf das Bild, das du ersetzen möchtest.</span></li>
  <li><span>Wähl ein vorhandenes Bild aus oder lade ein neues hoch: Dateien in den Bereich unten ziehen oder auf <?php echo $hb->btn('Hochladen', 'primary', 'upload'); ?> klicken. Mehrere Dateien auf einmal gehen auch.</span></li>
  <li><span>Klick auf <?php echo $hb->btn('Bild auswählen', 'primary'); ?>.</span></li>
  <li><span>nibbly fragt nach dem <b>Alternativtext</b>: eine kurze Beschreibung des Bildes für Menschen, die es nicht sehen, und für Suchmaschinen, etwa „Team beim Sommerfest im Innenhof“.</span></li>
  <li><span>Wie alle Änderungen ist das neue Bild erst nach <?php echo $hb->bar('Speichern', 'save', 'check'); ?> online.</span></li>
</ol>
<?php echo $hb->shot('image-manager.webp', 'Mediathek mit Ordnern links, Bildvorschauen und dem Upload-Bereich unten', '<b>Mediathek.</b> Links die Ordner, in der Mitte die Bilder, unten der Upload-Bereich und rechts unten „Bild auswählen“.'); ?>

<h3>Ordnung in der Mediathek</h3>
<dl class="hb-fields">
  <div><dt>Ordner</dt><dd>Links legst du mit dem Ordner-Symbol neue Ordner an, etwa für ein Projekt oder ein Jahr. Ist ein Ordner ausgewählt, entsteht der neue darin; so baust du etwa „2026/Oktober“. Ordner mit Unterordnern klappst du mit dem Pfeil zu und auf. Leere Ordner lassen sich wieder löschen.</dd></div>
  <div><dt>Suche und Ansicht</dt><dd>Oben suchst du nach Dateinamen und wechselst zwischen Raster und Liste. Beide zeigen zu jedem Bild Dateigröße, Pixelmaße (Breite × Höhe) und Datum.</dd></div>
  <div><dt>Unter jedem Bild</dt><dd>Kleine Symbole für Herunterladen, Pfad kopieren, Verschieben in einen anderen Ordner, Umbenennen, Ersetzen und Löschen, dahinter <?php echo $hb->ui('Eigenschaften'); ?>. Fahr mit der Maus darüber, dann steht dort, was das Symbol tut. Ein Klick aufs Bild wählt es aus; die Lupe, die beim Überfahren oben links erscheint, zeigt es groß.</dd></div>
  <div><dt>Eigenschaften</dt><dd>Das Symbol mit den Schiebereglern öffnet ein kleines Feld mit den Eigenschaften der Datei, etwa der KI-Kennzeichnung (KI-generiert oder mit KI verändert). Jede Änderung ist sofort gespeichert, aktive Eigenschaften stehen als Kennzeichen oben links am Bild. Sie gelten für die Datei, also überall, wo das Bild verwendet wird, und bleiben beim Umbenennen und Verschieben erhalten. Je nach Website gibt es weitere Eigenschaften.</dd></div>
  <div><dt>Papierkorb</dt><dd>Gelöschte Bilder landen zuerst im <?php echo $hb->ui('Papierkorb'); ?> (oben neben <?php echo $hb->ui('Bibliothek'); ?>). Von dort holst du sie mit <?php echo $hb->ui('Wiederherstellen'); ?> zurück oder löschst sie endgültig.</dd></div>
  <div><dt>Gleicher Dateiname</dt><dd>Gibt es den Namen schon, fragt nibbly, ob die alte Datei überschrieben oder die neue unter anderem Namen gespeichert werden soll.</dd></div>
</dl>

<h3>Erlaubte Dateien und Größe</h3>
<div class="hb-prose">
  <p>Für Bilder sind JPG, PNG, WebP, GIF und SVG erlaubt. Die Höchstgröße pro Datei steht im Upload-Bereich. Große Fotos musst du nicht selbst verkleinern: nibbly rechnet sie beim Hochladen automatisch in eine <b>Webfassung</b> um, die schnell lädt (höchstens 2000 Pixel an der längsten Seite). Das Original bleibt gespeichert; das Kennzeichen <?php echo $hb->ui('Original'); ?> am Bild führt dorthin.</p>
  <p>Zusätzlich legt nibbly von jedem Foto zwei kleinere Fassungen an (640 und 1280 Pixel breit). Sie erscheinen nicht in der Bildverwaltung; Browser laden damit auf kleinen Bildschirmen automatisch die passende Größe.</p>
  <p>Zuschneiden oder einen Bildausschnitt wählen kannst du in nibbly nicht. Bereite das Bild dafür vorher in einem Bildprogramm vor.</p>
</div>

<?php if ($hb->isAdmin): ?>
<h3>Die Mediathek</h3>
<div class="hb-prose">
  <p>Im Dashboard unter <?php echo $hb->nav('Mediathek', 'image'); ?> verwaltest du alle Dateien der Website an einem Ort: Bilder, Audio, Video und Dokumente wie PDFs. Oben filterst du nach Dateityp, sonst funktioniert alles wie in der Bildverwaltung.</p>
</div>
<dl class="hb-fields">
  <div><dt>PDF</dt><dd>Beim Hochladen eines PDFs erstellt die Mediathek ein WebP der ersten Seite. Über <b>PDF-Vorschau erstellen</b> kannst du das Titelblatt für ältere Dokumente nachholen. Mit <b>PDF-Vorschau neu erzeugen</b> aktualisierst du es. Ein Klick auf die Vorschau zeigt das Titelblatt größer und bietet einen Link zur PDF-Datei.</dd></div>
  <div><dt>Mehrfachauswahl</dt><dd>Klick auf den Auswahlkreis einer Datei. Er erscheint oben rechts, wenn du mit der Maus über die Vorschau fährst. Klick mit gedrückter Umschalttaste auf eine zweite Datei, um den ganzen Bereich zu markieren. Einzelne Dateien kannst du durch Anklicken zur Auswahl hinzufügen oder wieder herausnehmen.</dd></div>
  <div><dt>Alle Treffer auswählen</dt><dd><?php echo $hb->ui('Alle auf dieser Seite'); ?> markiert die aktuelle Ergebnisseite. Verteilen sich die Treffer auf mehrere Seiten, kannst du die Auswahl auf alle Treffer des aktuellen Filters erweitern. Bei 80 Treffern heißt die Schaltfläche zum Beispiel <?php echo $hb->ui('Alle 80 auswählen'); ?>. Über den Dateien siehst du die Anzahl der markierten Dateien. Mit <?php echo $hb->ui('Auswahl aufheben'); ?> oder der Esc-Taste leerst du die Auswahl.</dd></div>
  <div><dt>Auswahl verwalten</dt><dd>Mit <?php echo $hb->ui('Verschieben'); ?> legst du alle markierten Dateien in einen vorhandenen oder neuen Ordner. Mit <?php echo $hb->ui('ZIP'); ?> lädst du sie als ein Archiv herunter. Mit <?php echo $hb->ui('PDF-Vorschau'); ?> erstellst du die Titelbilder aller ausgewählten PDFs neu. <?php echo $hb->ui('Löschen'); ?> verschiebt die Auswahl in den Papierkorb. Dort kannst du mehrere Dateien zusammen wiederherstellen oder endgültig löschen.</dd></div>
  <div><dt>ZIP entpacken</dt><dd>Neben <?php echo $hb->ui('Hochladen'); ?> holt <?php echo $hb->ui('ZIP entpacken'); ?> ein ganzes Archiv in die Mediathek; ein ZIP, das du in den Upload-Bereich ziehst, öffnet denselben Dialog. Du wählst den Zielordner, ob die Ordner aus dem Archiv übernommen werden und ob alles in einen neuen Ordner mit dem Namen des Archivs kommt. Übernommen werden nur Bilder, Audio, Video und Dokumente, deren Inhalt wirklich zur Dateiendung passt. Programmdateien, Verknüpfungen, verschlüsselte und versteckte Einträge überspringt nibbly und sagt danach, was weggelassen wurde und warum. Vorhandene Dateien werden nie überschrieben.</dd></div>
</dl>
<?php echo $hb->note('Auf dem eigenen Rechner', 'Läuft nibbly lokal auf deinem Computer, zeigt die Mediathek hinter den Eigenschaften drei weitere Symbole: <b>Im Finder zeigen</b> (unter Windows „Im Explorer zeigen“), <b>Mit Standardprogramm öffnen</b>, etwa um ein Foto in der Bildbearbeitung zu öffnen, und <b>Lokalen Pfad kopieren</b>. Auf der Website im Internet erscheinen sie nie.'); ?>
<?php echo $hb->shot('media.webp', 'Die Mediathek im Dashboard mit Dateityp-Filter, Ordnern und Dateien', '<b>Mediathek.</b> Alle Dateien der Website, nach Typ gefiltert.'); ?>
<?php endif; ?>
<?php echo $hb->note('Alternativtext nicht vergessen', 'Er beschreibt das Bild für Screenreader und Suchmaschinen. Fehlt er, zeigt die SEO-Prüfung einer Seite das als Hinweis an.'); ?>
